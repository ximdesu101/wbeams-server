<?php

namespace App\Concerns;

/**
 * Shared validation for the PSGC-based address object used by masterlist
 * entries and recipient registrations. Keeping the rules in one place keeps
 * the accepted JSON shape identical across every request.
 */
trait AddressValidationRules
{
    /**
     * @return array<string, array<int, string>>
     */
    protected function addressRules(): array
    {
        return [
            'address' => ['required', 'array', 'size:5'],
            'address.region' => ['required', 'array', 'size:2'],
            'address.region.code' => ['required', 'string', 'regex:/^\d{9}$/'],
            'address.region.name' => ['required', 'string', 'max:150'],
            'address.province' => ['nullable', 'array', 'size:2'],
            'address.province.code' => ['sometimes', 'required', 'string', 'regex:/^\d{9}$/'],
            'address.province.name' => ['sometimes', 'required', 'string', 'max:150'],
            'address.city_municipality' => ['required', 'array', 'size:2'],
            'address.city_municipality.code' => ['required', 'string', 'regex:/^\d{9}$/'],
            'address.city_municipality.name' => ['required', 'string', 'max:150'],
            'address.barangay' => ['required', 'array', 'size:2'],
            'address.barangay.code' => ['required', 'string', 'regex:/^\d{9}$/'],
            'address.barangay.name' => ['required', 'string', 'max:150'],
            'address.street' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function addressMessages(): array
    {
        $messages = [
            'address.required' => 'The address is required.',
            'address.array' => 'The address must be an object.',
            'address.size' => 'The address must include region, province, city_municipality, barangay and street.',
            'address.street.required' => 'The street is required.',
            'address.street.string' => 'The street must be a string.',
            'address.street.max' => 'The street must not exceed 255 characters.',
        ];

        foreach (['region', 'province', 'city_municipality', 'barangay'] as $field) {
            $label = str_replace('_', ' ', $field);
            $messages["address.{$field}.required"] = "The {$label} is required.";
            $messages["address.{$field}.array"] = "The {$label} must be an object.";
            $messages["address.{$field}.size"] = "The {$label} must include a code and a name.";
            $messages["address.{$field}.code.required"] = "The {$label} code is required.";
            $messages["address.{$field}.code.string"] = "The {$label} code must be a string.";
            $messages["address.{$field}.code.regex"] = "The {$label} code must be a 9-digit PSGC code.";
            $messages["address.{$field}.name.required"] = "The {$label} name is required.";
            $messages["address.{$field}.name.string"] = "The {$label} name must be a string.";
            $messages["address.{$field}.name.max"] = "The {$label} name must not exceed 150 characters.";
        }

        return $messages;
    }
}
