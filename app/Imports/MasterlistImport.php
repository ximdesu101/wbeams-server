<?php

namespace App\Imports;

use App\Models\Admin\Masterlist;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\SkipsErrors;
use Maatwebsite\Excel\Concerns\SkipsFailures;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;

class MasterlistImport implements SkipsEmptyRows, SkipsOnError, SkipsOnFailure, ToCollection, WithHeadingRow, WithValidation
{
    use SkipsErrors, SkipsFailures;

    public int $importedCount = 0;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForValidation(array $data): array
    {
        $normalized = [];

        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
                $normalized[$key] = $value === '' ? null : $value;
            } else {
                $normalized[$key] = $value;
            }
        }

        if (isset($normalized['role']) && is_string($normalized['role'])) {
            $normalized['role'] = strtolower($normalized['role']);
        }

        if (isset($normalized['student_year']) && is_string($normalized['student_year'])) {
            $normalized['student_year'] = strtolower($normalized['student_year']);
        }

        return $normalized;
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    public function collection(Collection $rows): void
    {
        foreach ($rows as $row) {
            $role = strtolower(trim((string) ($row['role'] ?? '')));

            Masterlist::create([
                'id_number' => trim((string) ($row['id_number'] ?? '')),
                'first_name' => trim((string) ($row['first_name'] ?? '')),
                'middle_name' => $this->stringValue($row, 'middle_name'),
                'last_name' => trim((string) ($row['last_name'] ?? '')),
                'role' => $role,
                'student_program' => $role === 'student' ? $this->stringValue($row, 'student_program') : null,
                'student_year' => $role === 'student' && $this->stringValue($row, 'student_year')
                    ? strtolower((string) $this->stringValue($row, 'student_year'))
                    : null,
                'address' => $this->addressFromRow($row),
            ]);

            $this->importedCount++;
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'id_number' => ['required', 'unique:masterlists,id_number'],
            'first_name' => ['required'],
            'last_name' => ['required'],
            'role' => ['required', function ($attribute, $value, $fail) {
                if (! in_array(strtolower(trim((string) $value)), ['student', 'faculty', 'staff'])) {
                    $fail('The selected role is invalid.');
                }
            }],
            'student_program' => [
                'nullable',
                'required_if:role,student,Student,STUDENT',
                'in:BSIT,BSCrim,BEED,BTLED,BSABE,BSA,BSF,BAT',
            ],
            'student_year' => [
                'nullable',
                'required_if:role,student,Student,STUDENT',
                function ($attribute, $value, $fail) {
                    if ($value && ! in_array(strtolower(trim((string) $value)), ['1st year', '2nd year', '3rd year', '4th year'])) {
                        $fail('The selected student year is invalid.');
                    }
                },
            ],
            'middle_name' => ['nullable', 'max:255'],
            'region' => ['nullable', 'max:150'],
            'region_code' => ['nullable', 'string', 'regex:/^$|^\d{9}$/'],
            'province' => ['nullable', 'string', 'max:150'],
            'province_code' => ['nullable', 'string', 'regex:/^$|^\d{9}$/'],
            'city_municipality' => ['nullable', 'string', 'max:150'],
            'city_municipality_code' => ['nullable', 'string', 'regex:/^$|^\d{9}$/'],
            'barangay' => ['nullable', 'string', 'max:150'],
            'barangay_code' => ['nullable', 'string', 'regex:/^$|^\d{9}$/'],
            'street' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @param  array<string, mixed>|Collection<string, mixed>  $row
     */
    private function stringValue(array|Collection $row, string $column): ?string
    {
        $value = $row[$column] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * Assemble the address object only when at least one address column is
     * present, so spreadsheets without address columns import as before.
     *
     * @param  array<string, mixed>|Collection<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function addressFromRow(array|Collection $row): ?array
    {
        $addressColumns = ['region', 'province', 'city_municipality', 'barangay', 'street'];

        $hasAddress = false;
        foreach ($addressColumns as $column) {
            if ($this->stringValue($row, $column) !== null) {
                $hasAddress = true;

                break;
            }
        }

        if (! $hasAddress) {
            return null;
        }

        $emptySegment = ['code' => '', 'name' => ''];

        return [
            'region' => $this->addressSegment($row, 'region') ?? $emptySegment,
            'province' => $this->addressSegment($row, 'province'),
            'city_municipality' => $this->addressSegment($row, 'city_municipality') ?? $emptySegment,
            'barangay' => $this->addressSegment($row, 'barangay') ?? $emptySegment,
            'street' => $this->stringValue($row, 'street') ?? '',
        ];
    }

    /**
     * The plain column carries the PSGC name; a matching <column>_code column
     * (or a 9-digit cell value) supplies the code when available.
     *
     * @param  array<string, mixed>|Collection<string, mixed>  $row
     * @return array{code: string, name: string}|null
     */
    private function addressSegment(array|Collection $row, string $column): ?array
    {
        $name = $this->stringValue($row, $column);

        if ($name === null) {
            return null;
        }

        $code = $this->stringValue($row, $column.'_code');

        if ($code === null && preg_match('/^\d{9}$/', $name) === 1) {
            $code = $name;
        }

        return [
            'code' => $code ?? '',
            'name' => $name,
        ];
    }
}
