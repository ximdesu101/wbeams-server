<?php

namespace App\Http\Controllers\Recipient;

use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use App\Models\Operator\Alert;
use App\Models\Operator\AlertRecipientRead;
use App\Models\Recipient\Recipient;
use App\Services\UserLogService;
use App\Support\SseNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class AlertController extends Controller
{
    // ============================================================
    // 1. LIST - Alerts targeted to the recipient's role, with read
    //    state and acknowledged_via channel
    // ============================================================
    public function index(Request $request): JsonResponse
    {
        /** @var Recipient $recipient */
        $recipient = $request->user();

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        // Paginate first, then fetch only the reads for this page's alerts.
        $paginator = $this->visibleAlerts($recipient)
            ->with([
                'alertType:id,name,icon,color',
                'operator:id,first_name,last_name',
            ])
            ->orderByDesc('sent_at')
            ->paginate($perPage);

        $pageAlertIds = $paginator->pluck('id');

        $reads = AlertRecipientRead::where('recipient_id', $recipient->id)
            ->whereIn('alert_id', $pageAlertIds)
            ->get(['alert_id', 'acknowledged_via'])
            ->keyBy('alert_id');

        $paginator->through(function ($alert) use ($reads) {
            $read = $reads->get($alert->id);
            $alert->is_read = $read !== null;
            $alert->acknowledged_via = $alert->status === 'resolved'
                ? 'Resolved'
                : $read?->acknowledged_via;

            return $alert;
        });

        return response()->json($paginator);
    }

    // ============================================================
    // 2. PENDING - Unread alerts only, for the blocking
    //    acknowledgment dialog shown when a recipient enters
    // ============================================================
    public function pending(Request $request): JsonResponse
    {
        /** @var Recipient $recipient */
        $recipient = $request->user();

        $alerts = $this->visibleAlerts($recipient)
            ->where('status', '!=', 'resolved')
            ->whereDoesntHave('reads', function ($query) use ($recipient) {
                $query->where('recipient_id', $recipient->id);
            })
            ->with([
                'alertType:id,name,icon,color',
                'operator:id,first_name,last_name',
            ])
            ->orderByDesc('sent_at')
            ->get();

        return response()->json(['data' => $alerts]);
    }

    // ============================================================
    // 3. UNREAD COUNT - For the notification bell badge
    // ============================================================
    public function unreadCount(Request $request): JsonResponse
    {
        /** @var Recipient $recipient */
        $recipient = $request->user();

        $count = $this->visibleAlerts($recipient)
            ->whereDoesntHave('reads', function ($query) use ($recipient) {
                $query->where('recipient_id', $recipient->id);
            })
            ->count();

        return response()->json(['count' => $count]);
    }

    // ============================================================
    // 4. MARK ONE AS READ — in-app acknowledgment
    // ============================================================
    public function markRead(Request $request, Alert $alert): Response
    {
        /** @var Recipient $recipient */
        $recipient = $request->user();

        $isVisible = $this->visibleAlerts($recipient)
            ->whereKey($alert->id)
            ->exists();

        abort_unless($isVisible, 404);

        AlertRecipientRead::firstOrCreate(
            [
                'alert_id' => $alert->id,
                'recipient_id' => $recipient->id,
            ],
            [
                'read_at' => now(),
                'acknowledged_via' => 'in-app',
            ]
        );

        UserLogService::log($recipient, 'Acknowledged an alert');

        SseNotifier::touch('recipient-alerts');

        return response()->noContent();
    }

    // ============================================================
    // 5. MARK ALL AS READ — in-app bulk acknowledgment
    // ============================================================
    public function markAllRead(Request $request): Response
    {
        /** @var Recipient $recipient */
        $recipient = $request->user();

        $unreadAlertIds = $this->visibleAlerts($recipient)
            ->whereDoesntHave('reads', function ($query) use ($recipient) {
                $query->where('recipient_id', $recipient->id);
            })
            ->pluck('id');

        $rows = $unreadAlertIds->map(fn ($id) => [
            'alert_id' => $id,
            'recipient_id' => $recipient->id,
            'read_at' => now(),
            'acknowledged_via' => 'in-app',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($rows->isNotEmpty()) {
            AlertRecipientRead::insertOrIgnore($rows->toArray());
            UserLogService::log($recipient, 'Acknowledged an alert');
        }

        SseNotifier::touch('recipient-alerts');

        return response()->noContent();
    }

    // ============================================================
    // 6. ACKNOWLEDGE VIA EMAIL — called from the signed link in the
    //    email notification; marks as read and records the channel
    // ============================================================
    public function acknowledgeViaEmail(Request $request, Alert $alert, Recipient $recipient): View|Response
    {
        if (! $request->hasValidSignature()) {
            abort(403, 'This acknowledgment link is invalid or has expired.');
        }

        $isVisible = $this->visibleAlerts($recipient)
            ->whereKey($alert->id)
            ->exists();

        abort_unless($isVisible, 404);

        AlertRecipientRead::firstOrCreate(
            [
                'alert_id' => $alert->id,
                'recipient_id' => $recipient->id,
            ],
            [
                'read_at' => now(),
                'acknowledged_via' => 'email',
            ]
        );

        $this->markDeliveryConfirmed($alert, $recipient, 'email');

        UserLogService::log($recipient, 'Acknowledged an alert');

        SseNotifier::touch('recipient-alerts');

        return response()->view('emails.alert-acknowledged', [
            'alert' => $alert,
            'recipient' => $recipient,
        ]);
    }

    // ============================================================
    // 7. ACKNOWLEDGE VIA SMS — called from the signed link in the
    //    SMS notification; marks as read and records the channel
    // ============================================================
    public function acknowledgeViaSms(Request $request, Alert $alert, Recipient $recipient): View|Response
    {
        if (! $request->hasValidSignature()) {
            abort(403, 'This acknowledgment link is invalid or has expired.');
        }

        $isVisible = $this->visibleAlerts($recipient)
            ->whereKey($alert->id)
            ->exists();

        abort_unless($isVisible, 404);

        AlertRecipientRead::firstOrCreate(
            [
                'alert_id' => $alert->id,
                'recipient_id' => $recipient->id,
            ],
            [
                'read_at' => now(),
                'acknowledged_via' => 'sms',
            ]
        );

        $this->markDeliveryConfirmed($alert, $recipient, 'sms');

        UserLogService::log($recipient, 'Acknowledged an alert');

        SseNotifier::touch('recipient-alerts');

        return response()->view('emails.alert-acknowledged', [
            'alert' => $alert,
            'recipient' => $recipient,
        ]);
    }

    private function markDeliveryConfirmed(Alert $alert, Recipient $recipient, string $channel): void
    {
        $delivery = NotificationLog::query()
            ->where('alert_id', $alert->id)
            ->where('recipient_id', $recipient->id)
            ->where('channel', $channel)
            ->first();

        if ($delivery && $delivery->status !== NotificationLog::STATUS_DELIVERED) {
            $delivery->update([
                'status' => NotificationLog::STATUS_DELIVERED,
                'sent_at' => $delivery->sent_at ?? now(),
                'delivered_at' => now(),
                'failed_at' => null,
            ]);
        }
    }

    /**
     * Alerts visible to a recipient. Newly registered accounts only see
     * notifications generated on or after their registration date.
     *
     * @return Builder<Alert>
     */
    private function visibleAlerts(Recipient $recipient): Builder
    {
        return Alert::query()
            ->whereJsonContains('target_roles', $recipient->role)
            ->when($recipient->created_at, function (Builder $query) use ($recipient): void {
                $query->where('sent_at', '>=', $recipient->created_at);
            });
    }
}
