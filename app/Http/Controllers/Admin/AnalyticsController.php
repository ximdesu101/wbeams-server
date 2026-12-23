<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendAlertEmailNotifications;
use App\Jobs\SendAlertSmsNotifications;
use App\Mail\AlertNotificationMail;
use App\Models\NotificationLog;
use App\Models\Operator\Alert;
use App\Models\Operator\AlertRecipientRead;
use App\Models\Operator\Operator;
use App\Models\Recipient\AlertFeedback;
use App\Models\Recipient\OperatorFeedback;
use App\Models\Recipient\Recipient;
use App\Models\Recipient\Report;
use App\Models\Recipient\SystemFeedback;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    private const MONTHS = [
        1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
        5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
        9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
    ];

    // ----------------------------------------------------------------
    // Alert Reports
    // ----------------------------------------------------------------

    /**
     * Consolidated payload for the Alert Reports analytics tab so the frontend
     * fetches all 9 widgets in a single cached HTTP request.
     */
    public function alertsSummary(): JsonResponse
    {
        return response()->json([
            'data' => [
                'alert_channel' => $this->alertChannelData(),
                'acknowledge_via' => $this->acknowledgeViaData(),
                'email_metrics' => $this->deliveryMetrics('email'),
                'email_delivery_performance' => $this->monthlyDeliveryPerformance('email'),
                'sms_metrics' => $this->deliveryMetrics('sms'),
                'sms_delivery_performance' => $this->monthlyDeliveryPerformance('sms'),
                'emergency_category' => $this->emergencyCategoryData(),
                'response_metrics' => $this->responseMetricsData(),
                'geographic_summary' => $this->geographicSummaryData(),
            ],
        ]);
    }

    /**
     * Alert delivery by channel (monthly, current year).
     * Returns: [{ month, inApp, sms, email }, ...]
     */
    public function alertChannel(): JsonResponse
    {
        return response()->json(['data' => $this->alertChannelData()]);
    }

    /**
     * @return array<int, array{month: string, inApp: int, sms: int, email: int}>
     */
    private function alertChannelData(): array
    {
        $year = now()->year;

        return Cache::remember("admin:analytics:alert-channel:{$year}:v1", 60, function () use ($year) {
            // Build zeroed scaffold
            $months = collect(self::MONTHS)->map(fn ($name, $num) => [
                'month' => $name,
                'inApp' => 0,
                'sms' => 0,
                'email' => 0,
            ])->values()->all();

            // Use DB-side JSON contains to count per channel per month instead of
            // loading every alert row into PHP.
            $channelMap = [
                'web_push' => 'inApp',
                'sms' => 'sms',
                'email' => 'email',
            ];

            foreach ($channelMap as $channelValue => $key) {
                $rows = DB::table('alerts')
                    ->selectRaw('MONTH(sent_at) as month, COUNT(*) as total')
                    ->whereYear('sent_at', $year)
                    ->whereJsonContains('channels', $channelValue)
                    ->groupByRaw('MONTH(sent_at)')
                    ->get();

                foreach ($rows as $row) {
                    $index = (int) $row->month - 1;
                    $months[$index][$key] = (int) $row->total;
                }
            }

            return $months;
        });
    }

    /**
     * Acknowledged alerts grouped by channel.
     * Returns: [{ channel, acknowledged, fill }, ...]
     */
    public function acknowledgeVia(): JsonResponse
    {
        return response()->json(['data' => $this->acknowledgeViaData()]);
    }

    /**
     * @return array<int, array{channel: string, acknowledged: int, fill: string}>
     */
    private function acknowledgeViaData(): array
    {
        return Cache::remember('admin:analytics:acknowledge-via:v1', 60, function () {
            $counts = AlertRecipientRead::query()
                ->selectRaw('acknowledged_via, COUNT(*) as total')
                ->groupBy('acknowledged_via')
                ->pluck('total', 'acknowledged_via');

            return [
                ['channel' => 'In-App', 'acknowledged' => (int) ($counts['in-app'] ?? 0), 'fill' => 'var(--chart-1)'],
                ['channel' => 'Email', 'acknowledged' => (int) ($counts['email'] ?? 0), 'fill' => 'var(--chart-2)'],
                ['channel' => 'SMS', 'acknowledged' => (int) ($counts['sms'] ?? 0), 'fill' => 'var(--chart-3)'],
            ];
        });
    }

    public function emailMetrics(): JsonResponse
    {
        return response()->json(['data' => $this->deliveryMetrics('email')]);
    }

    public function emailDeliveryPerformance(): JsonResponse
    {
        return response()->json(['data' => $this->monthlyDeliveryPerformance('email')]);
    }

    public function smsMetrics(): JsonResponse
    {
        return response()->json(['data' => $this->deliveryMetrics('sms')]);
    }

    public function smsDeliveryPerformance(): JsonResponse
    {
        return response()->json(['data' => $this->monthlyDeliveryPerformance('sms')]);
    }

    /**
     * Delivery outcomes come from per-recipient notification records.
     * A provider acceptance is "sent"; only a channel acknowledgment confirms delivery.
     *
     * @return array<string, int|float>
     */
    private function deliveryMetrics(string $channel): array
    {
        $year = now()->year;
        $totals = Cache::remember("admin:analytics:delivery-totals:{$channel}:{$year}:v1", 30, function () use ($channel, $year) {
            $row = NotificationLog::query()
                ->where('channel', $channel)
                ->whereYear('created_at', $year)
                ->selectRaw('SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as sent', [NotificationLog::STATUS_SENT, NotificationLog::STATUS_DELIVERED])
                ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as delivered', [NotificationLog::STATUS_DELIVERED])
                ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as failed', [NotificationLog::STATUS_FAILED])
                ->selectRaw('SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as pending', [NotificationLog::STATUS_QUEUED, NotificationLog::STATUS_PROCESSING])
                ->first();

            return [
                'sent' => (int) ($row->sent ?? 0),
                'delivered' => (int) ($row->delivered ?? 0),
                'failed' => (int) ($row->failed ?? 0),
                'pending' => (int) ($row->pending ?? 0),
            ];
        });

        $jobClasses = [$channel === 'email' ? SendAlertEmailNotifications::class : SendAlertSmsNotifications::class];
        if ($channel === 'email') {
            $jobClasses[] = AlertNotificationMail::class;
        }
        $queue = $this->queueJobMetrics($jobClasses);
        $completedOrFailed = $totals['sent'] + $totals['failed'];

        return [
            'sent' => $totals['sent'],
            'delivered' => $totals['delivered'],
            'jobs' => $queue['pending'],
            'failed' => $totals['failed'],
            'pending' => $totals['pending'],
            'processing_jobs' => $queue['processing'],
            'failed_jobs' => $queue['failed'],
            'delivery_rate' => $completedOrFailed > 0 ? round(($totals['delivered'] / $completedOrFailed) * 100, 1) : 0,
            'failure_rate' => $completedOrFailed > 0 ? round(($totals['failed'] / $completedOrFailed) * 100, 1) : 0,
        ];
    }

    /**
     * @return array<int, array{month: string, sent: int, delivered: int, failed: int}>
     */
    private function monthlyDeliveryPerformance(string $channel): array
    {
        $year = now()->year;

        return Cache::remember("admin:analytics:delivery-monthly:{$channel}:{$year}:v1", 60, function () use ($channel, $year) {
            $months = [];
            foreach (self::MONTHS as $name) {
                $months[] = [
                    'month' => $name,
                    'sent' => 0,
                    'delivered' => 0,
                    'failed' => 0,
                ];
            }

            // Group by month and status at the DB level instead of loading all rows.
            $rows = NotificationLog::query()
                ->where('channel', $channel)
                ->whereYear('created_at', $year)
                ->selectRaw('MONTH(created_at) as month, status, COUNT(*) as total')
                ->groupByRaw('MONTH(created_at), status')
                ->get();

            foreach ($rows as $row) {
                $index = (int) $row->month - 1;

                if (in_array($row->status, [
                    NotificationLog::STATUS_SENT,
                    NotificationLog::STATUS_DELIVERED,
                ], true)) {
                    $months[$index]['sent'] += (int) $row->total;
                }

                if ($row->status === NotificationLog::STATUS_DELIVERED) {
                    $months[$index]['delivered'] += (int) $row->total;
                } elseif ($row->status === NotificationLog::STATUS_FAILED) {
                    $months[$index]['failed'] += (int) $row->total;
                }
            }

            return $months;
        });
    }

    /**
     * @param  array<int, class-string>  $jobClasses
     * @return array{pending: int, processing: int, failed: int}
     */
    private function queueJobMetrics(array $jobClasses): array
    {
        $connectionName = config('queue.default');
        $queueConfig = config("queue.connections.{$connectionName}");

        abort_unless(
            ($queueConfig['driver'] ?? null) === 'database',
            503,
            'Per-channel queue metrics require Laravel\'s database queue driver.'
        );

        $jobNames = array_map(fn (string $jobClass): string => class_basename($jobClass), $jobClasses);
        $cacheKey = 'admin:analytics:queue-metrics:'.md5(implode(',', $jobNames).'|'.($queueConfig['queue'] ?? 'default')).':v1';

        return Cache::remember($cacheKey, 15, function () use ($queueConfig, $jobNames) {
            $queue = $queueConfig['queue'] ?? 'default';
            $queueDatabase = DB::connection($queueConfig['connection'] ?: config('database.default'));
            $expiredBefore = (int) now()->timestamp - (int) ($queueConfig['retry_after'] ?? 90);

            $jobCounts = $queueDatabase->table($queueConfig['table'] ?? 'jobs')
                ->where('queue', $queue)
                ->where(function ($query) use ($jobNames) {
                    foreach ($jobNames as $jobName) {
                        $query->orWhere('payload', 'like', '%'.$jobName.'%');
                    }
                })
                ->selectRaw('SUM(CASE WHEN reserved_at IS NULL OR reserved_at <= ? THEN 1 ELSE 0 END) as pending', [$expiredBefore])
                ->selectRaw('SUM(CASE WHEN reserved_at > ? THEN 1 ELSE 0 END) as processing', [$expiredBefore])
                ->first();

            $failedConfig = config('queue.failed');
            $failedDatabase = DB::connection($failedConfig['database'] ?? config('database.default'));
            $failed = $failedDatabase->table($failedConfig['table'] ?? 'failed_jobs')
                ->where('queue', $queue)
                ->where(function ($query) use ($jobNames) {
                    foreach ($jobNames as $jobName) {
                        $query->orWhere('payload', 'like', '%'.$jobName.'%');
                    }
                })
                ->count();

            return [
                'pending' => (int) ($jobCounts->pending ?? 0),
                'processing' => (int) ($jobCounts->processing ?? 0),
                'failed' => $failed,
            ];
        });
    }

    /**
     * Emergency alerts grouped by category (pie chart).
     * Returns: [{ category, alerts, fill }, ...]
     */
    public function emergencyCategory(): JsonResponse
    {
        return response()->json(['data' => $this->emergencyCategoryData()]);
    }

    /**
     * @return array<int, array{category: string, alerts: int, fill: string}>
     */
    private function emergencyCategoryData(): array
    {
        return Cache::remember('admin:analytics:emergency-category:v1', 60, function () {
            $chartColors = [
                'var(--chart-1)',
                'var(--chart-2)',
                'var(--chart-3)',
                'var(--chart-4)',
                'var(--chart-5)',
            ];

            // Count alerts per emergency category via the alert_types join
            $rows = Alert::query()
                ->join('alert_types', 'alerts.alert_type_id', '=', 'alert_types.id')
                ->join('emergency_categories', 'alert_types.emergency_category_id', '=', 'emergency_categories.id')
                ->selectRaw('emergency_categories.name as category_name, COUNT(alerts.id) as alerts_count')
                ->groupBy('emergency_categories.id', 'emergency_categories.name')
                ->orderByDesc('alerts_count')
                ->get();

            // Alerts whose alert_type is uncategorised
            $uncategorised = Alert::query()
                ->join('alert_types', 'alerts.alert_type_id', '=', 'alert_types.id')
                ->whereNull('alert_types.emergency_category_id')
                ->count();

            $data = $rows->values()->map(function ($row, $index) use ($chartColors) {
                return [
                    'category' => $row->category_name,
                    'alerts' => (int) $row->alerts_count,
                    'fill' => $chartColors[$index % count($chartColors)],
                ];
            })->all();

            if ($uncategorised > 0) {
                $data[] = [
                    'category' => 'Other',
                    'alerts' => $uncategorised,
                    'fill' => $chartColors[count($data) % count($chartColors)],
                ];
            }

            return $data;
        });
    }

    /**
     * Response & delivery performance metrics.
     * - Avg response time: sent_at → first acknowledgement (in-app)
     * - Avg resolution time: sent_at → resolved_at
     * - Peak concurrent alerts: max simultaneous active alerts
     * - Avg alert delivery time: sent_at → any read_at (all channels)
     */
    public function responseMetrics(): JsonResponse
    {
        return response()->json(['data' => $this->responseMetricsData()]);
    }

    /**
     * @return array{avg_response_time: string, avg_resolution_time: string, peak_concurrent_alerts: int, avg_delivery_time: string}
     */
    private function responseMetricsData(): array
    {
        return Cache::remember('admin:analytics:response-metrics:v1', 60, function () {
            // Average response time (seconds): alert sent_at → first in-app acknowledgement
            $avgResponseSeconds = AlertRecipientRead::query()
                ->join('alerts', 'alerts.id', '=', 'alert_recipient_reads.alert_id')
                ->where('alert_recipient_reads.acknowledged_via', 'in-app')
                ->selectRaw('AVG(TIMESTAMPDIFF(SECOND, alerts.sent_at, alert_recipient_reads.read_at)) as avg_seconds')
                ->value('avg_seconds');

            // Average resolution time (seconds): alert sent_at → resolved_at
            $avgResolutionSeconds = Alert::query()
                ->whereNotNull('resolved_at')
                ->selectRaw('AVG(TIMESTAMPDIFF(SECOND, sent_at, resolved_at)) as avg_seconds')
                ->value('avg_seconds');

            // Peak concurrent alerts (sweep-line over sent/resolved timestamps)
            $peakConcurrent = $this->calculatePeakConcurrentAlerts();

            // Avg delivery time: alert sent_at → any read_at (proxy for all channels)
            $avgDeliverySeconds = AlertRecipientRead::query()
                ->join('alerts', 'alerts.id', '=', 'alert_recipient_reads.alert_id')
                ->selectRaw('AVG(TIMESTAMPDIFF(SECOND, alerts.sent_at, alert_recipient_reads.read_at)) as avg_seconds')
                ->value('avg_seconds');

            return [
                'avg_response_time' => $this->formatSeconds((float) $avgResponseSeconds),
                'avg_resolution_time' => $this->formatSeconds((float) $avgResolutionSeconds),
                'peak_concurrent_alerts' => $peakConcurrent,
                'avg_delivery_time' => $this->formatSeconds((float) $avgDeliverySeconds),
            ];
        });
    }

    /**
     * Geographic/area summary — report counts grouped by location.
     * Returns: [{ id, area, totalAlerts, activeAlerts, resolved, responseTime, resolutionTime, deliveryRate }, ...]
     */
    public function geographicSummary(): JsonResponse
    {
        return response()->json(['data' => $this->geographicSummaryData()]);
    }

    /**
     * @return array<int, array<string, int|string>>
     */
    private function geographicSummaryData(): array
    {
        return Cache::remember('admin:analytics:geographic-summary:v1', 60, function () {
            $areas = Report::query()
                ->selectRaw('location')
                ->selectRaw('COUNT(*) as total_alerts')
                ->selectRaw("SUM(CASE WHEN status IN ('pending', 'acknowledged') THEN 1 ELSE 0 END) as active_alerts")
                ->selectRaw("SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved_alerts")
                ->selectRaw('AVG(CASE WHEN status_updated_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, created_at, status_updated_at) ELSE NULL END) as avg_response_seconds')
                ->selectRaw("AVG(CASE WHEN status = 'resolved' AND status_updated_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, created_at, status_updated_at) ELSE NULL END) as avg_resolution_seconds")
                ->whereNotNull('location')
                ->where('location', '!=', '')
                ->groupBy('location')
                ->orderByDesc('total_alerts')
                ->get();

            return $areas->values()->map(function ($area, $index) {
                $totalAlerts = (int) $area->total_alerts;
                $resolved = (int) $area->resolved_alerts;
                $deliveryRate = $totalAlerts > 0
                    ? round(($resolved / $totalAlerts) * 100, 1).'%'
                    : 'N/A';

                return [
                    'id' => 'AREA-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
                    'area' => $area->location,
                    'totalAlerts' => $totalAlerts,
                    'activeAlerts' => (int) $area->active_alerts,
                    'resolved' => $resolved,
                    'responseTime' => $this->formatSeconds((float) $area->avg_response_seconds),
                    'resolutionTime' => $this->formatSeconds((float) $area->avg_resolution_seconds),
                    'deliveryRate' => $deliveryRate,
                ];
            })->all();
        });
    }

    // ----------------------------------------------------------------
    // Role performance (admin Reports & Analytics tabs)
    // ----------------------------------------------------------------

    /**
     * Operator leaderboard: who sends the most alerts, who handles the most
     * reports, and how quickly each operator's alerts are acknowledged.
     */
    public function operatorPerformance(Request $request): JsonResponse
    {
        [$from, $to, $days] = $this->analyticsDateRange($request);
        $cacheKey = 'admin:analytics:operator-performance:'.md5($from->toDateString().'|'.$to->toDateString().'|'.$days).':v1';

        $data = Cache::remember($cacheKey, 60, function () use ($from, $to, $days) {
            $operators = Operator::query()
                ->select('id', 'operator_id', 'first_name', 'last_name', 'status')
                ->get();

            $alertsSent = Alert::query()
                ->when($from, fn ($q) => $q->whereBetween('sent_at', [$from, $to]))
                ->selectRaw('operator_id, COUNT(*) as total')
                ->groupBy('operator_id')
                ->pluck('total', 'operator_id');

            $reportsHandled = Report::query()
                ->when($from, fn ($q) => $q->whereBetween('created_at', [$from, $to]))
                ->whereNotNull('handled_by_operator_id')
                ->selectRaw('handled_by_operator_id, COUNT(*) as total')
                ->groupBy('handled_by_operator_id')
                ->pluck('total', 'handled_by_operator_id');

            $reportsAcknowledged = Report::query()
                ->when($from, fn ($q) => $q->whereBetween('created_at', [$from, $to]))
                ->where('status', 'acknowledged')
                ->whereNotNull('handled_by_operator_id')
                ->selectRaw('handled_by_operator_id, COUNT(*) as total')
                ->groupBy('handled_by_operator_id')
                ->pluck('total', 'handled_by_operator_id');

            $reportsResolved = Report::query()
                ->when($from, fn ($q) => $q->whereBetween('created_at', [$from, $to]))
                ->where('status', 'resolved')
                ->whereNotNull('handled_by_operator_id')
                ->selectRaw('handled_by_operator_id, COUNT(*) as total')
                ->groupBy('handled_by_operator_id')
                ->pluck('total', 'handled_by_operator_id');

            $alertAcknowledgements = AlertRecipientRead::query()
                ->join('alerts', 'alerts.id', '=', 'alert_recipient_reads.alert_id')
                ->when($from, fn ($q) => $q->whereBetween('alerts.sent_at', [$from, $to]))
                ->selectRaw('alerts.operator_id, COUNT(*) as total')
                ->groupBy('alerts.operator_id')
                ->pluck('total', 'alerts.operator_id');

            $avgAcknowledgementSeconds = AlertRecipientRead::query()
                ->join('alerts', 'alerts.id', '=', 'alert_recipient_reads.alert_id')
                ->when($from, fn ($q) => $q->whereBetween('alerts.sent_at', [$from, $to]))
                ->selectRaw('alerts.operator_id, AVG(TIMESTAMPDIFF(SECOND, alerts.sent_at, alert_recipient_reads.read_at)) as avg_seconds')
                ->groupBy('alerts.operator_id')
                ->pluck('avg_seconds', 'alerts.operator_id');

            $avgResolutionSeconds = Alert::query()
                ->whereNotNull('resolved_at')
                ->when($from, fn ($q) => $q->whereBetween('sent_at', [$from, $to]))
                ->selectRaw('operator_id, AVG(TIMESTAMPDIFF(SECOND, sent_at, resolved_at)) as avg_seconds')
                ->groupBy('operator_id')
                ->pluck('avg_seconds', 'operator_id');

            $reportStatusCounts = Report::query()
                ->when($from, fn ($q) => $q->whereBetween('created_at', [$from, $to]))
                ->whereNotNull('handled_by_operator_id')
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

            $resolvedAlerts = Alert::query()
                ->whereNotNull('resolved_at')
                ->when($from, fn ($q) => $q->whereBetween('sent_at', [$from, $to]))
                ->selectRaw('operator_id, COUNT(*) as total')
                ->groupBy('operator_id')
                ->pluck('total', 'operator_id');

            $alertsByDay = Alert::query()
                ->when($from, fn ($q) => $q->whereBetween('sent_at', [$from, $to]))
                ->selectRaw('DATE(sent_at) as day, COUNT(*) as total')
                ->groupBy('day')
                ->pluck('total', 'day');

            $operators = $operators->map(function (Operator $operator) use (
                $alertsSent,
                $reportsHandled,
                $reportsAcknowledged,
                $reportsResolved,
                $alertAcknowledgements,
                $avgAcknowledgementSeconds,
                $avgResolutionSeconds
            ) {
                $sent = (int) ($alertsSent[$operator->id] ?? 0);
                $acknowledged = (int) ($reportsAcknowledged[$operator->id] ?? 0);

                return [
                    'id' => $operator->id,
                    'operatorId' => $operator->operator_id,
                    'name' => trim($operator->first_name.' '.$operator->last_name),
                    'statusKey' => $operator->status->value,
                    'status' => $operator->status->label(),
                    'alertsSent' => $sent,
                    'reportsHandled' => (int) ($reportsHandled[$operator->id] ?? 0),
                    'reportsAcknowledged' => $acknowledged,
                    'reportsResolved' => (int) ($reportsResolved[$operator->id] ?? 0),
                    'alertAcknowledgements' => (int) ($alertAcknowledgements[$operator->id] ?? 0),
                    'avgAcknowledgementTime' => $this->formatSeconds((float) ($avgAcknowledgementSeconds[$operator->id] ?? 0)),
                    'avgResolutionTime' => $this->formatSeconds((float) ($avgResolutionSeconds[$operator->id] ?? 0)),
                    'alertAcknowledgementRate' => $sent > 0
                        ? round(((int) ($alertAcknowledgements[$operator->id] ?? 0) / $sent) * 100, 1)
                        : 0,
                ];
            });

            $rows = $operators->sortByDesc('alertsSent')->values()->all();
            $operatorCount = count($rows);
            $totalAlertsSent = array_sum(array_column($rows, 'alertsSent'));
            $totalAlertAcknowledgements = array_sum(array_column($rows, 'alertAcknowledgements'));

            $acknowledgementSeconds = 0;
            foreach ($avgAcknowledgementSeconds as $operatorId => $average) {
                $acknowledgementSeconds += (float) $average * (int) ($alertAcknowledgements[$operatorId] ?? 0);
            }

            $resolutionSeconds = 0;
            foreach ($avgResolutionSeconds as $operatorId => $average) {
                $resolutionSeconds += (float) $average * (int) ($resolvedAlerts[$operatorId] ?? 0);
            }

            $reportStatusCountsForUi = collect(['pending', 'acknowledged', 'resolved', 'rejected'])
                ->mapWithKeys(fn (string $status) => [$status => (int) ($reportStatusCounts[$status] ?? 0)])
                ->all();

            $operatorStatusCounts = collect(['active', 'inactive', 'expired', 'deactivated'])
                ->mapWithKeys(fn (string $status) => [$status => $operators->where('statusKey', $status)->count()])
                ->all();

            return [
                'summary' => [
                    'totalOperators' => $operatorCount,
                    'activeOperators' => $operators->where('statusKey', 'active')->count(),
                    'totalAlertsSent' => $totalAlertsSent,
                    'totalReportsHandled' => array_sum(array_column($rows, 'reportsHandled')),
                    'totalAcknowledgedReports' => array_sum(array_column($rows, 'reportsAcknowledged')),
                    'totalResolvedReports' => array_sum(array_column($rows, 'reportsResolved')),
                    'totalAlertAcknowledgements' => $totalAlertAcknowledgements,
                    'alertAcknowledgementRate' => $totalAlertsSent > 0
                        ? round(($totalAlertAcknowledgements / $totalAlertsSent) * 100, 1)
                        : 0,
                    'avgAcknowledgementTime' => $this->formatSeconds(
                        $totalAlertAcknowledgements > 0 ? $acknowledgementSeconds / $totalAlertAcknowledgements : 0
                    ),
                    'avgResolutionTime' => $this->formatSeconds(
                        array_sum($resolvedAlerts->all()) > 0
                            ? $resolutionSeconds / array_sum($resolvedAlerts->all())
                            : 0
                    ),
                    'reportStatusCounts' => $reportStatusCountsForUi,
                    'operatorStatusCounts' => $operatorStatusCounts,
                    'avgAlertsPerOperator' => $operatorCount > 0
                        ? round($totalAlertsSent / $operatorCount, 1)
                        : 0,
                    'avgReportsPerOperator' => $operatorCount > 0
                        ? round(array_sum(array_column($rows, 'reportsHandled')) / $operatorCount, 1)
                        : 0,
                ],
                'trend' => $this->dailyTrend($alertsByDay->all(), $days, $from),
                'operators' => $rows,
                'topByAlerts' => $operators->sortByDesc('alertsSent')->take(10)->values()->all(),
                'topByReports' => $operators->sortByDesc('reportsAcknowledged')->take(10)->values()->all(),
            ];
        });

        return response()->json(['data' => $data]);
    }

    /**
     * Recipient leaderboard: who receives the most alerts, who acknowledges
     * the most, and who still has the largest unacknowledged backlog.
     */
    public function recipientPerformance(Request $request): JsonResponse
    {
        [$from, $to, $days] = $this->analyticsDateRange($request);
        $cacheKey = 'admin:analytics:recipient-performance:'.md5($from->toDateString().'|'.$to->toDateString().'|'.$days).':v1';

        $data = Cache::remember($cacheKey, 60, function () use ($from, $to, $days) {
            $roles = ['student', 'faculty', 'staff'];

            $alertsByRole = collect($roles)->mapWithKeys(function (string $role) use ($from, $to) {
                return [$role => Alert::whereJsonContains('target_roles', $role)
                    ->when($from, fn ($q) => $q->whereBetween('sent_at', [$from, $to]))
                    ->count()];
            })->all();

            $recipients = Recipient::query()
                ->select('id', 'first_name', 'middle_name', 'last_name', 'role', 'status')
                ->get();

            $reads = AlertRecipientRead::query()
                ->join('alerts', 'alerts.id', '=', 'alert_recipient_reads.alert_id')
                ->when($from, fn ($q) => $q->whereBetween('alerts.sent_at', [$from, $to]))
                ->selectRaw('alert_recipient_reads.recipient_id, COUNT(DISTINCT alert_recipient_reads.alert_id) as total, AVG(TIMESTAMPDIFF(SECOND, alerts.sent_at, alert_recipient_reads.read_at)) as avg_seconds')
                ->groupBy('alert_recipient_reads.recipient_id')
                ->get()
                ->keyBy('recipient_id');

            $reportsSubmitted = Report::query()
                ->when($from, fn ($q) => $q->whereBetween('created_at', [$from, $to]))
                ->selectRaw('recipient_id, COUNT(*) as total')
                ->groupBy('recipient_id')
                ->pluck('total', 'recipient_id');

            $feedbackSubmitted = collect();
            foreach ([AlertFeedback::class, OperatorFeedback::class, SystemFeedback::class] as $feedbackModel) {
                $feedbackModel::query()
                    ->when($from, fn ($q) => $q->whereBetween('created_at', [$from, $to]))
                    ->selectRaw('recipient_id, COUNT(*) as total')
                    ->groupBy('recipient_id')
                    ->pluck('total', 'recipient_id')
                    ->each(function ($total, $recipientId) use ($feedbackSubmitted) {
                        $feedbackSubmitted->put($recipientId, $feedbackSubmitted->get($recipientId, 0) + (int) $total);
                    });
            }

            $channelCounts = AlertRecipientRead::query()
                ->join('alerts', 'alerts.id', '=', 'alert_recipient_reads.alert_id')
                ->when($from, fn ($q) => $q->whereBetween('alerts.sent_at', [$from, $to]))
                ->selectRaw('alert_recipient_reads.acknowledged_via, COUNT(*) as total')
                ->groupBy('alert_recipient_reads.acknowledged_via')
                ->pluck('total', 'acknowledged_via');

            $channelLabels = [
                'in-app' => 'In-App',
                'email' => 'Email',
                'sms' => 'SMS',
            ];

            $acksByDay = AlertRecipientRead::query()
                ->join('alerts', 'alerts.id', '=', 'alert_recipient_reads.alert_id')
                ->when($from, fn ($q) => $q->whereBetween('alerts.sent_at', [$from, $to]))
                ->selectRaw('DATE(alert_recipient_reads.read_at) as day, COUNT(*) as total')
                ->groupBy('day')
                ->pluck('total', 'day');

            $rows = $recipients->map(function (Recipient $recipient) use ($alertsByRole, $reads, $reportsSubmitted, $feedbackSubmitted) {
                $received = (int) ($alertsByRole[$recipient->role] ?? 0);
                $acknowledged = (int) ($reads[$recipient->id]->total ?? 0);

                return [
                    'id' => $recipient->id,
                    'name' => trim(($recipient->first_name ?? '').' '.($recipient->middle_name ?? '').' '.($recipient->last_name ?? '')),
                    'role' => ucfirst($recipient->role),
                    'statusKey' => (string) $recipient->status,
                    'status' => ucfirst(str_replace('_', ' ', (string) $recipient->status)),
                    'alertsReceived' => $received,
                    'alertsAcknowledged' => $acknowledged,
                    'pendingAlerts' => max(0, $received - $acknowledged),
                    'acknowledgementRate' => $received > 0 ? round(($acknowledged / $received) * 100, 1) : 0,
                    'avgAcknowledgementTime' => $this->formatSeconds((float) ($reads[$recipient->id]->avg_seconds ?? 0)),
                    'reportsSubmitted' => (int) ($reportsSubmitted[$recipient->id] ?? 0),
                    'feedbackSubmitted' => (int) ($feedbackSubmitted->get($recipient->id, 0)),
                ];
            });

            $all = $rows->sortByDesc('alertsReceived')->values()->all();
            $recipientCount = count($all);
            $totalReceived = array_sum(array_column($all, 'alertsReceived'));
            $totalAcknowledged = array_sum(array_column($all, 'alertsAcknowledged'));
            $totalPending = array_sum(array_column($all, 'pendingAlerts'));
            $knownRoles = array_sum(collect($roles)->map(fn (string $role) => $recipients->where('role', $role)->count())->all());

            $acknowledgementSeconds = 0;
            foreach ($reads as $read) {
                $acknowledgementSeconds += (float) $read->avg_seconds * (int) $read->total;
            }

            return [
                'summary' => [
                    'totalRecipients' => $recipientCount,
                    'totalAlertsReceived' => $totalReceived,
                    'totalAlertsAcknowledged' => $totalAcknowledged,
                    'totalPendingAlerts' => $totalPending,
                    'overallAcknowledgementRate' => $totalReceived > 0
                        ? round(($totalAcknowledged / $totalReceived) * 100, 1)
                        : 0,
                    'avgAcknowledgementTime' => $this->formatSeconds(
                        $totalAcknowledged > 0 ? $acknowledgementSeconds / $totalAcknowledged : 0
                    ),
                    'acknowledgementStatusCounts' => [
                        'acknowledged' => $totalAcknowledged,
                        'pending' => $totalPending,
                    ],
                    'roleCounts' => collect($roles)
                        ->mapWithKeys(fn (string $role) => [$role => $recipients->where('role', $role)->count()])
                        ->put('other', max(0, $recipientCount - $knownRoles))
                        ->all(),
                    'totalReportsSubmitted' => array_sum(array_column($all, 'reportsSubmitted')),
                    'totalFeedbackSubmitted' => array_sum(array_column($all, 'feedbackSubmitted')),
                ],
                'trend' => $this->dailyTrend($acksByDay->all(), $days, $from),
                'recipients' => $all,
                'topByAcknowledged' => $rows->sortByDesc('alertsAcknowledged')->take(10)->values()->all(),
                'topByPending' => $rows->sortByDesc('pendingAlerts')->take(10)->values()->all(),
                'acknowledgementChannels' => collect($channelLabels)->map(fn (string $label, string $key) => [
                    'key' => $key,
                    'channel' => $label,
                    'count' => (int) ($channelCounts[$key] ?? 0),
                ])->values()->all(),
            ];
        });

        return response()->json(['data' => $data]);
    }

    // ----------------------------------------------------------------
    // Helpers
    // ----------------------------------------------------------------

    /**
     * @return array<int, array{key: string, label: string, count: int}>
     */
    private function dailyTrend(array $countsByDay, int $days, ?CarbonInterface $start = null): array
    {
        $trend = [];

        for ($offset = $days - 1; $offset >= 0; $offset--) {
            $date = $start
                ? $start->copy()->startOfDay()->addDays($offset)->toDateString()
                : now()->subDays($offset)->toDateString();
            $trend[] = [
                'key' => $date,
                'label' => Carbon::parse($date)->format('M j'),
                'count' => (int) ($countsByDay[$date] ?? 0),
            ];
        }

        return $trend;
    }

    private function analyticsDays(Request $request): int
    {
        $days = (int) $request->input('days', 30);

        return in_array($days, [7, 14, 30, 90, 365], true) ? $days : 30;
    }

    /**
     * Resolves the inclusive date window used by the performance endpoints.
     * Explicit from/to dates take precedence over the legacy days parameter.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface, 2: int}
     */
    private function analyticsDateRange(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $hasFrom = $request->filled('from');
        $hasTo = $request->filled('to');

        $from = $hasFrom
            ? Carbon::parse($validated['from'])->startOfDay()
            : now()->subDays($this->analyticsDays($request));
        $to = $hasTo
            ? Carbon::parse($validated['to'])->endOfDay()
            : now();

        $days = $hasFrom
            ? min(365, max(1, $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1))
            : $this->analyticsDays($request);

        return [$from, $to, $days];
    }

    private function formatSeconds(float $seconds): string
    {
        if ($seconds <= 0) {
            return '—';
        }

        // Round once before splitting so a value like 59.6 never renders as "60s".
        $totalSeconds = (int) round($seconds);
        $minutes = intdiv($totalSeconds, 60);
        $secs = $totalSeconds % 60;

        if ($minutes === 0) {
            return "{$secs}s";
        }

        return "{$minutes}m {$secs}s";
    }

    private function calculatePeakConcurrentAlerts(): int
    {
        // Build a union of +1 events (sent_at) and -1 events (resolved_at or NOW())
        // entirely in SQL, then walk the ordered events to find the maximum
        // simultaneous count — without loading every alert row into PHP.
        $sent = DB::table('alerts')
            ->where('status', '!=', 'cancelled')
            ->selectRaw('sent_at as event_time, 1 as delta');

        $resolved = DB::table('alerts')
            ->where('status', '!=', 'cancelled')
            ->selectRaw('COALESCE(resolved_at, NOW()) as event_time, -1 as delta');

        $events = DB::table(
            DB::raw('('.$sent->toSql().' UNION ALL '.$resolved->toSql().') as events')
        )
            ->mergeBindings($sent)
            ->mergeBindings($resolved)
            ->orderBy('event_time')
            ->orderBy('delta')
            ->get(['event_time', 'delta']);

        if ($events->isEmpty()) {
            return 0;
        }

        $peak = 0;
        $current = 0;
        foreach ($events as $event) {
            $current += (int) $event->delta;
            $peak = max($peak, $current);
        }

        return $peak;
    }
}
