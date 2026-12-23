<?php

namespace App\Http\Controllers;

use App\Models\Admin\AlertType;
use App\Models\NotificationLog;
use App\Models\Operator\AlertRecipientRead;
use App\Models\Recipient\OperatorFeedback;
use App\Models\Recipient\SystemFeedback;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class LandingStatsController extends Controller
{
    /**
     * Public platform metrics shown on the recipient landing page.
     */
    public function index(): JsonResponse
    {
        $data = Cache::remember('public:landing-stats:v1', 60, function () {
            return [
                'alert_types' => AlertType::where('is_active', true)->count(),
                'avg_dispatch_seconds' => $this->averageDispatchSeconds(),
                'delivery_rate' => $this->deliveryRate(),
            ];
        });

        return response()->json([
            'data' => $data,
        ]);
    }

    /**
     * Rated feedback selected by an admin for display on the public landing page.
     */
    public function testimonials(): JsonResponse
    {
        $data = Cache::remember('public:testimonials:v1', 120, function () {
            $testimonials = collect();

            foreach ([OperatorFeedback::class, SystemFeedback::class] as $model) {
                $testimonials = $testimonials->merge(
                    $model::query()
                        ->where('is_featured', true)
                        ->whereBetween('rating', [1, 5])
                        ->whereNotNull('comment')
                        ->where('comment', '!=', '')
                        ->with('recipient:id,role')
                        ->get()
                        ->map(fn (OperatorFeedback|SystemFeedback $feedback) => $this->formatTestimonial($feedback))
                );
            }

            return $testimonials
                ->sortByDesc('submittedAt')
                ->values()
                ->take(6)
                ->all();
        });

        return response()->json([
            'data' => $data,
        ]);
    }

    /** @return array<string, mixed> */
    private function formatTestimonial(OperatorFeedback|SystemFeedback $feedback): array
    {
        return [
            'id' => $feedback->id,
            'type' => $feedback instanceof OperatorFeedback ? 'operator' : 'system',
            'rating' => (int) $feedback->rating,
            'comment' => trim((string) $feedback->comment),
            'role' => $feedback->recipient?->role,
            'submittedAt' => $feedback->created_at?->toIso8601String(),
        ];
    }

    /**
     * Average seconds between an alert being sent and its first notification being dispatched.
     * Falls back to recipient acknowledgements for alerts logged before notification logging existed.
     */
    private function averageDispatchSeconds(): ?float
    {
        $seconds = NotificationLog::query()
            ->join('alerts', 'alerts.id', '=', 'notification_logs.alert_id')
            ->whereNotNull('notification_logs.sent_at')
            ->whereColumn('notification_logs.sent_at', '>=', 'alerts.sent_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(SECOND, alerts.sent_at, notification_logs.sent_at)) as avg_seconds')
            ->value('avg_seconds');

        if ($seconds !== null) {
            return round((float) $seconds, 1);
        }

        $seconds = AlertRecipientRead::query()
            ->join('alerts', 'alerts.id', '=', 'alert_recipient_reads.alert_id')
            ->whereColumn('alert_recipient_reads.read_at', '>=', 'alerts.sent_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(SECOND, alerts.sent_at, alert_recipient_reads.read_at)) as avg_seconds')
            ->value('avg_seconds');

        return $seconds !== null ? round((float) $seconds, 1) : null;
    }

    /**
     * Share of completed notification attempts that were accepted by a delivery channel.
     */
    private function deliveryRate(): ?float
    {
        $successful = NotificationLog::query()
            ->whereIn('status', [NotificationLog::STATUS_SENT, NotificationLog::STATUS_DELIVERED])
            ->count();
        $failed = NotificationLog::query()
            ->where('status', NotificationLog::STATUS_FAILED)
            ->count();
        $total = $successful + $failed;

        return $total > 0 ? round(($successful / $total) * 100, 1) : null;
    }
}
