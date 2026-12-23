<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Operator\Alert;
use App\Models\Operator\AlertRecipientRead;
use App\Models\Recipient\Report;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    public function summary(): JsonResponse
    {
        $payload = Cache::remember('admin:dashboard:summary:v1', 15, function () {
            $alertStatsRow = Alert::query()
                ->selectRaw('COUNT(*) as total')
                ->selectRaw("SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent")
                ->selectRaw("SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved")
                ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
                ->selectRaw("SUM(CASE WHEN JSON_CONTAINS(channels, '\"email\"') THEN 1 ELSE 0 END) as email_total")
                ->selectRaw("SUM(CASE WHEN JSON_CONTAINS(channels, '\"sms\"') THEN 1 ELSE 0 END) as sms_total")
                ->first();

            $ackCounts = AlertRecipientRead::query()
                ->selectRaw('acknowledged_via, COUNT(*) as total')
                ->groupBy('acknowledged_via')
                ->pluck('total', 'acknowledged_via');

            $emailAcked = (int) ($ackCounts['email'] ?? 0);
            $smsAcked = (int) ($ackCounts['sms'] ?? 0);
            $totalAcked = (int) $ackCounts->sum();

            $alertStats = [
                'total' => (int) ($alertStatsRow->total ?? 0),
                'sent' => (int) ($alertStatsRow->sent ?? 0),
                'resolved' => (int) ($alertStatsRow->resolved ?? 0),
                'cancelled' => (int) ($alertStatsRow->cancelled ?? 0),
                'acknowledged' => $totalAcked,
            ];

            $reportStatsRow = Report::query()
                ->selectRaw('COUNT(*) as total')
                ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending")
                ->selectRaw("SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved")
                ->selectRaw("SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected")
                ->selectRaw("SUM(CASE WHEN status = 'acknowledged' THEN 1 ELSE 0 END) as acknowledged")
                ->first();

            $reportStats = [
                'total' => (int) ($reportStatsRow->total ?? 0),
                'pending' => (int) ($reportStatsRow->pending ?? 0),
                'resolved' => (int) ($reportStatsRow->resolved ?? 0),
                'rejected' => (int) ($reportStatsRow->rejected ?? 0),
                'acknowledged' => (int) ($reportStatsRow->acknowledged ?? 0),
            ];

            $emailTotal = (int) ($alertStatsRow->email_total ?? 0);
            $smsTotal = (int) ($alertStatsRow->sms_total ?? 0);

            $dispatchStats = [
                'channels' => [
                    [
                        'key' => 'email',
                        'name' => 'Email',
                        'total' => $emailTotal,
                        'delivered' => $emailTotal,
                        'acked' => $emailAcked,
                        'queued' => 0,
                    ],
                    [
                        'key' => 'sms',
                        'name' => 'SMS',
                        'total' => $smsTotal,
                        'delivered' => $smsTotal,
                        'acked' => $smsAcked,
                        'queued' => 0,
                    ],
                ],
                'total_messages' => $emailTotal + $smsTotal,
                'total_acked' => $emailAcked + $smsAcked,
            ];

            $recentAlerts = Alert::with([
                'alertType:id,name,icon,color,emergency_category_id',
                'alertType.emergencyCategory:id,name',
                'operator:id,first_name,last_name',
            ])
                ->orderByDesc('sent_at')
                ->limit(2)
                ->get()
                ->map(function ($alert) {
                    return [
                        'id' => $alert->id,
                        'EmergencyType' => $alert->alertType->emergencyCategory->name ?? '',
                        'alert_type' => $alert->alertType->name ?? $alert->title,
                        'Description' => $alert->message ?? '',
                        'severity' => $alert->severity,
                        'status' => $alert->status,
                        'reportedBy' => trim(($alert->operator->first_name ?? '').' '.($alert->operator->last_name ?? '')),
                        'time' => $alert->sent_at->format('h:i A'),
                        'date' => $alert->sent_at->toDateString(),
                    ];
                })
                ->values();

            $recentReports = Report::with([
                'recipient:id,first_name,last_name,role,email',
                'handledByOperator:id,first_name,last_name,operator_id',
            ])
                ->orderByDesc('created_at')
                ->limit(2)
                ->get()
                ->map(function (Report $report) {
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
                })
                ->values();

            return [
                'alert_stats' => $alertStats,
                'report_stats' => $reportStats,
                'dispatch_stats' => $dispatchStats,
                'recent_alerts' => $recentAlerts,
                'recent_reports' => $recentReports,
            ];
        });

        return response()->json([
            'data' => $payload,
        ]);
    }
}
