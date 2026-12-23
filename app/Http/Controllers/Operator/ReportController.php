<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Recipient\Report;
use App\Models\Recipient\ReportActivity;
use App\Services\UserLogService;
use App\Support\SseNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class ReportController extends Controller
{
    private function mediaUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        // MediaController::show() falls back to the public disk for legacy files,
        // so skip per-row filesystem exists() checks here.
        return URL::temporarySignedRoute('media.show', now()->addMinutes(60), [
            'path' => $path,
            'disk' => 'local',
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 50), 1), 200);

        $query = Report::with([
            'recipient:id,first_name,last_name,role,email',
            'handledByOperator:id,first_name,last_name,operator_id',
        ])->orderByDesc('created_at');

        // Allow callers to filter by one or more comma-separated statuses,
        // e.g. ?status=pending,acknowledged (map view only needs active ones)
        if ($request->filled('status')) {
            $statuses = array_filter(array_map('trim', explode(',', (string) $request->input('status'))));
            $allowed = ['pending', 'acknowledged', 'resolved', 'rejected'];
            $statuses = array_values(array_intersect($statuses, $allowed));
            if ($statuses !== []) {
                $query->whereIn('status', $statuses);
            }
        }

        $reports = $query->paginate($perPage)
            ->through(function (Report $report) {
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
                    'rejection_reason' => $report->rejection_reason,
                    'has_video' => $report->video_path !== null,
                    'has_voice' => $report->voice_path !== null,
                    'video_url' => $this->mediaUrl($report->video_path),
                    'voice_url' => $this->mediaUrl($report->voice_path),
                ];
            });

        return response()->json($reports);
    }

    public function show(int $report): JsonResponse
    {
        $model = Report::with([
            'recipient:id,first_name,last_name,role,email',
            'handledByOperator:id,first_name,last_name,operator_id',
            'activities',
        ])->find($report);

        if (! $model) {
            return response()->json(['message' => 'Report not found.'], 404);
        }

        $operator = $model->handledByOperator;

        return response()->json([
            'data' => [
                'id' => $model->id,
                'EmergencyType' => $model->title ?? '',
                'Description' => $model->details ?? $model->title ?? '',
                'location' => $model->location ?? '',
                'latitude' => $model->latitude,
                'longitude' => $model->longitude,
                'profile' => $model->profile,
                'ReportedBy' => trim(($model->recipient->first_name ?? '').' '.($model->recipient->last_name ?? '')),
                'DateReported' => $model->created_at?->toDateString(),
                'status' => $model->status ?? '',
                'AssignedOperator' => $operator
                    ? trim(($operator->first_name ?? '').' '.($operator->last_name ?? ''))
                    : '',
                'ReviewAt' => $model->status_updated_at?->format('Y-m-d H:i') ?? '',
                'rejection_reason' => $model->rejection_reason,
                'has_video' => $model->video_path !== null,
                'has_voice' => $model->voice_path !== null,
                'video_url' => $this->mediaUrl($model->video_path),
                'voice_url' => $this->mediaUrl($model->voice_path),
                'activities' => $model->activities->map(fn (ReportActivity $activity) => [
                    'id' => $activity->id,
                    'action' => $activity->action,
                    'actor_type' => $activity->actor_type,
                    'actor_name' => $activity->actor_name,
                    'notes' => $activity->notes,
                    'created_at' => $activity->created_at?->format('Y-m-d H:i:s'),
                ])->values(),
            ],
        ]);
    }

    public function updateStatus(Request $request, int $report): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,acknowledged,rejected,resolved'],
            'reason' => ['nullable', 'string', 'max:1000', 'required_if:status,rejected'],
        ]);

        $model = Report::find($report);

        if (! $model) {
            return response()->json(['message' => 'Report not found.'], 404);
        }

        $operator = $request->user();
        $reason = isset($validated['reason']) ? trim((string) $validated['reason']) : null;
        $reason = $reason !== '' ? $reason : null;

        $model->update([
            'status' => $validated['status'],
            'handled_by_operator_id' => $operator?->id,
            'status_updated_at' => now(),
            'rejection_reason' => $validated['status'] === 'rejected' ? $reason : null,
        ]);

        $actorName = $operator
            ? trim(($operator->first_name ?? '').' '.($operator->last_name ?? ''))
            : 'Operator';

        ReportActivity::create([
            'report_id' => $model->id,
            'action' => $validated['status'],
            'actor_type' => 'operator',
            'actor_id' => $operator?->id,
            'actor_name' => $actorName !== '' ? $actorName : 'Operator',
            'notes' => match ($validated['status']) {
                'acknowledged' => 'Report acknowledged.',
                'resolved' => 'Report resolved.',
                'rejected' => $reason ? "Report rejected. Reason: {$reason}" : 'Report rejected.',
                default => 'Report status updated.',
            },
        ]);

        if ($operator && in_array($validated['status'], ['resolved', 'rejected'], true)) {
            $activityMap = [
                'resolved' => 'Resolved a reported incident',
                'rejected' => 'Rejected a reported incident',
            ];
            UserLogService::log($operator, $activityMap[$validated['status']]);
        }

        $model->load('handledByOperator:id,first_name,last_name,operator_id');

        $op = $model->handledByOperator;

        SseNotifier::touch('reports');

        return response()->json([
            'message' => 'Report status updated successfully.',
            'data' => [
                'id' => $model->id,
                'status' => $model->status,
                'AssignedOperator' => $op
                    ? trim(($op->first_name ?? '').' '.($op->last_name ?? ''))
                    : '',
                'ReviewAt' => $model->status_updated_at?->format('Y-m-d H:i') ?? '',
                'rejection_reason' => $model->rejection_reason,
            ],
        ]);
    }
}
