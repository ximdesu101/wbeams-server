<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AccessRequestApprovedMail;
use App\Mail\AccessRequestRejectedMail;
use App\Models\Admin\Masterlist;
use App\Models\Recipient\AccessRequest;
use App\Support\LikeSearch;
use App\Support\SseNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class AccessRequestController extends Controller
{
    // ============================================================
    // 1. READ / LIST - Display all access requests with filters
    // ============================================================
    public function index(Request $request): JsonResponse
    {
        $query = AccessRequest::query();

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', LikeSearch::wrap($search))
                    ->orWhere('last_name', 'like', LikeSearch::wrap($search))
                    ->orWhere('id_number', 'like', LikeSearch::wrap($search))
                    ->orWhere('email', 'like', LikeSearch::wrap($search));
            });
        }

        $requests = $query->latest()->paginate(20);

        return response()->json([
            'data' => $requests->items(),
            'meta' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'total' => $requests->total(),
                'pending_count' => AccessRequest::where('status', 'pending')->count(),
            ],
        ]);
    }

    // ============================================================
    // 2. READ / SHOW - Get specific statistics (pending count)
    // ============================================================
    public function pendingCount(): JsonResponse
    {
        return response()->json([
            'pending_count' => AccessRequest::where('status', 'pending')->count(),
        ]);
    }

    // ============================================================
    // 3. UPDATE - Approve an access request and add to masterlist
    // ============================================================
    public function approve(Request $request, AccessRequest $accessRequest): JsonResponse
    {
        if ($accessRequest->status !== 'pending') {
            return response()->json([
                'message' => 'Only pending access requests can be approved.',
            ], 409);
        }

        $validated = $request->validate([
            'role' => ['required', Rule::in(['student', 'faculty', 'staff'])],
            'student_program' => [
                'nullable',
                'required_if:role,student',
                Rule::in(['BSIT', 'BSCrim', 'BEED', 'BTLED', 'BSABE', 'BSA', 'BSF', 'BAT']),
            ],
            'student_year' => [
                'nullable',
                'required_if:role,student',
                Rule::in(['1st year', '2nd year', '3rd year', '4th year']),
            ],
        ]);

        if (Masterlist::where('id_number', $accessRequest->id_number)->exists()) {
            return response()->json([
                'message' => 'This ID number already exists in the masterlist.',
            ], 409);
        }

        $approved = false;

        DB::transaction(function () use ($accessRequest, $validated, &$approved) {
            $locked = AccessRequest::query()
                ->whereKey($accessRequest->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || $locked->status !== 'pending') {
                return;
            }

            if (Masterlist::where('id_number', $locked->id_number)->exists()) {
                return;
            }

            Masterlist::create([
                'id_number' => $locked->id_number,
                'first_name' => $locked->first_name,
                'last_name' => $locked->last_name,
                'role' => $validated['role'],
                'student_program' => $validated['role'] === 'student' ? $validated['student_program'] : null,
                'student_year' => $validated['role'] === 'student' ? $validated['student_year'] : null,
            ]);

            $locked->update(['status' => 'approved']);
            $accessRequest->setRawAttributes($locked->getAttributes(), true);
            $approved = true;

            DB::afterCommit(function () use ($locked) {
                try {
                    Mail::to($locked->email)->queue(new AccessRequestApprovedMail($locked));
                } catch (\Throwable $e) {
                    report($e);
                }

                SseNotifier::touch('access-requests');
                SseNotifier::touch('masterlist');
            });
        });

        if (! $approved) {
            return response()->json([
                'message' => 'Access request could not be approved. It may have already been processed or the ID number already exists in the masterlist.',
            ], 409);
        }

        return response()->json([
            'message' => 'Access request approved and added to the masterlist. Notification email sent.',
            'data' => $accessRequest->fresh(),
        ]);
    }

    // ============================================================
    // 4. UPDATE - Reject an access request
    // ============================================================
    public function reject(AccessRequest $accessRequest): JsonResponse
    {
        if ($accessRequest->status !== 'pending') {
            return response()->json([
                'message' => 'Only pending access requests can be rejected.',
            ], 409);
        }

        $rejected = false;

        DB::transaction(function () use ($accessRequest, &$rejected) {
            $locked = AccessRequest::query()
                ->whereKey($accessRequest->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || $locked->status !== 'pending') {
                return;
            }

            $locked->update(['status' => 'rejected']);
            $accessRequest->setRawAttributes($locked->getAttributes(), true);
            $rejected = true;

            DB::afterCommit(function () use ($locked) {
                try {
                    Mail::to($locked->email)->queue(new AccessRequestRejectedMail($locked));
                } catch (\Throwable $e) {
                    report($e);
                }

                SseNotifier::touch('access-requests');
            });
        });

        if (! $rejected) {
            return response()->json([
                'message' => 'Access request could not be rejected. It may have already been processed.',
            ], 409);
        }

        return response()->json([
            'message' => 'Access request rejected. Notification email sent.',
            'data' => $accessRequest->fresh(),
        ]);
    }
}
