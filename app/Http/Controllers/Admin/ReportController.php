<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Recipient\Report;
use App\Support\LikeSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Report::with([
            'recipient:id,first_name,last_name,role,email',
            'handledByOperator:id,first_name,last_name,operator_id',
        ])
            ->orderByDesc('created_at');

        // Search
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', LikeSearch::wrap($search))
                    ->orWhere('details', 'like', LikeSearch::wrap($search))
                    ->orWhere('location', 'like', LikeSearch::wrap($search))
                    ->orWhereHas('recipient', function ($rq) use ($search) {
                        $rq->where('first_name', 'like', LikeSearch::wrap($search))
                            ->orWhere('last_name', 'like', LikeSearch::wrap($search));
                    })
                    ->orWhereHas('handledByOperator', function ($oq) use ($search) {
                        $oq->where('first_name', 'like', LikeSearch::wrap($search))
                            ->orWhere('last_name', 'like', LikeSearch::wrap($search))
                            ->orWhere('operator_id', 'like', LikeSearch::wrap($search));
                    });
            });
        }

        // Status filter
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 50);
        $reports = $query->paginate($perPage);

        $mapped = $reports->getCollection()->map(function (Report $report) {
            $operator = $report->handledByOperator;

            return [
                'id' => $report->id,
                'EmergencyType' => $report->title ?? '',
                'Description' => $report->details ?? $report->title ?? '',
                'location' => $report->location ?? '',
                'latitude' => $report->latitude,
                'longitude' => $report->longitude,
                'profile' => $report->profile,
                'ReportedBy' => trim(($report->recipient->first_name ?? '').' '.($report->recipient->last_name ?? '')),
                'DateReported' => $report->created_at->toDateString(),
                'status' => $report->status ?? '',
                'AssignedOperator' => $operator
                    ? trim(($operator->first_name ?? '').' '.($operator->last_name ?? ''))
                    : '',
                'ReviewAt' => $report->status_updated_at?->format('Y-m-d H:i') ?? '',
            ];
        });

        return response()->json([
            'data' => $mapped,
            'meta' => [
                'current_page' => $reports->currentPage(),
                'last_page' => $reports->lastPage(),
                'per_page' => $reports->perPage(),
                'total' => $reports->total(),
            ],
        ]);
    }

    /**
     * Lightweight counts – never loads the full table.
     */
    public function stats(): JsonResponse
    {
        $total = Report::count();

        $byStatus = Report::selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        return response()->json([
            'data' => [
                'total' => $total,
                'pending' => (int) ($byStatus['pending'] ?? 0),
                'resolved' => (int) ($byStatus['resolved'] ?? 0),
                'rejected' => (int) ($byStatus['rejected'] ?? 0),
                'acknowledged' => (int) ($byStatus['acknowledged'] ?? 0),
            ],
        ]);
    }

    /**
     * Report feed for the admin analytics tabs.
     *
     * Returns only the fields the dashboards render. Free-text details,
     * recipient email addresses and internal foreign keys are intentionally
     * omitted so analytics data carries no unnecessary personal information.
     * Timestamps are ISO-8601 (UTC) so the browser can localise them.
     *
     * Accepts an optional ?days=N parameter (7, 14, 30, 90, 365; default 30)
     * so callers can limit the window rather than fetching all history.
     */
    public function analytics(Request $request): JsonResponse
    {
        $days = (int) $request->input('days', 30);
        if (! in_array($days, [7, 14, 30, 90, 365], true)) {
            $days = 30;
        }

        $reports = Report::with([
            'recipient:id,first_name,last_name,role',
            'handledByOperator:id,first_name,last_name',
        ])
            ->where('created_at', '>=', now()->subDays($days)->startOfDay())
            ->orderByDesc('created_at')
            ->get(['id', 'title', 'location', 'urgency', 'status', 'created_at', 'status_updated_at', 'recipient_id', 'handled_by_operator_id'])
            ->map(function (Report $report) {
                $recipient = $report->recipient;
                $operator = $report->handledByOperator;

                return [
                    'id' => $report->id,
                    'title' => $report->title ?? '',
                    'location' => $report->location ?? '',
                    'urgency' => $report->urgency ?? '',
                    'status' => $report->status ?? '',
                    'created_at' => $report->created_at?->toISOString(),
                    'status_updated_at' => $report->status_updated_at?->toISOString(),
                    'recipient_name' => trim(($recipient->first_name ?? '').' '.($recipient->last_name ?? '')),
                    'recipient_role' => $recipient->role ?? '',
                    'operator_name' => $operator
                        ? trim(($operator->first_name ?? '').' '.($operator->last_name ?? ''))
                        : '',
                ];
            });

        return response()->json(['data' => $reports]);
    }
}
