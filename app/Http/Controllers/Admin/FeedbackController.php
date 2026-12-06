<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Recipient\AlertFeedback;
use App\Models\Recipient\OperatorFeedback;
use App\Models\Recipient\SystemFeedback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeedbackController extends Controller
{
    /**
     * List all feedback with search, type, rating, and date filters.
     * When type is 'all', each model is queried independently and results are
     * merged. Pagination is applied per-type (not across types) to keep queries
     * bounded; the total reflects the filtered count per type.
     */
    public function index(Request $request): JsonResponse
    {
        $type = $request->input('type', 'all'); // all | alert | operator | system
        $search = $request->input('search');
        $rating = $request->input('rating'); // like|dislike or 1-5
        $from = $request->input('from');
        $to = $request->input('to');
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        $items = collect();
        $total = 0;

        if ($type === 'all' || $type === 'alert') {
            $query = AlertFeedback::with([
                'recipient:id,first_name,last_name,email,role',
                'alert:id,title,severity,operator_id,sent_at',
                'alert.operator:id,first_name,last_name',
            ])->orderByDesc('updated_at');

            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('comment', 'like', LikeSearch::wrap($search))
                        ->orWhereHas('recipient', function ($rq) use ($search) {
                            $rq->where('first_name', 'like', LikeSearch::wrap($search))
                                ->orWhere('last_name', 'like', LikeSearch::wrap($search))
                                ->orWhere('email', 'like', LikeSearch::wrap($search));
                        })
                        ->orWhereHas('alert', function ($aq) use ($search) {
                            $aq->where('title', 'like', LikeSearch::wrap($search));
                        });
                });
            }

            if ($rating === 'like' || $rating === 'dislike') {
                $query->where('rating', $rating);
            }

            if ($from) {
                $query->whereDate('created_at', '>=', $from);
            }
            if ($to) {
                $query->whereDate('created_at', '<=', $to);
            }

            if ($type === 'alert') {
                $paginated = $query->paginate($perPage);
                $items = $items->merge($paginated->getCollection()->map(fn (AlertFeedback $f) => $this->formatAlert($f)));
                $total = $paginated->total();
            } else {
                $items = $items->merge($query->get()->map(fn (AlertFeedback $f) => $this->formatAlert($f)));
                $total += $query->count();
            }
        }

        if ($type === 'all' || $type === 'operator') {
            $query = OperatorFeedback::with([
                'recipient:id,first_name,last_name,email,role',
                'operator:id,first_name,last_name',
            ])->orderByDesc('updated_at');

            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('comment', 'like', LikeSearch::wrap($search))
                        ->orWhereHas('recipient', function ($rq) use ($search) {
                            $rq->where('first_name', 'like', LikeSearch::wrap($search))
                                ->orWhere('last_name', 'like', LikeSearch::wrap($search))
                                ->orWhere('email', 'like', LikeSearch::wrap($search));
                        });
                });
            }

            if ($rating !== null && $rating !== '' && is_numeric($rating)) {
                $query->where('rating', (int) $rating);
            }

            if ($from) {
                $query->whereDate('created_at', '>=', $from);
            }
            if ($to) {
                $query->whereDate('created_at', '<=', $to);
            }

            if ($type === 'operator') {
                $paginated = $query->paginate($perPage);
                $items = $items->merge($paginated->getCollection()->map(fn (OperatorFeedback $f) => $this->formatOperator($f)));
                $total = $paginated->total();
            } else {
                $items = $items->merge($query->get()->map(fn (OperatorFeedback $f) => $this->formatOperator($f)));
                $total += $query->count();
            }
        }

        if ($type === 'all' || $type === 'system') {
            $query = SystemFeedback::with([
                'recipient:id,first_name,last_name,email,role',
            ])->orderByDesc('updated_at');

            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('comment', 'like', LikeSearch::wrap($search))
                        ->orWhereHas('recipient', function ($rq) use ($search) {
                            $rq->where('first_name', 'like', LikeSearch::wrap($search))
                                ->orWhere('last_name', 'like', LikeSearch::wrap($search))
                                ->orWhere('email', 'like', LikeSearch::wrap($search));
                        });
                });
            }

            if ($rating !== null && $rating !== '' && is_numeric($rating)) {
                $query->where('rating', (int) $rating);
            }

            if ($from) {
                $query->whereDate('created_at', '>=', $from);
            }
            if ($to) {
                $query->whereDate('created_at', '<=', $to);
            }

            if ($type === 'system') {
                $paginated = $query->paginate($perPage);
                $items = $items->merge($paginated->getCollection()->map(fn (SystemFeedback $f) => $this->formatSystem($f)));
                $total = $paginated->total();
            } else {
                $items = $items->merge($query->get()->map(fn (SystemFeedback $f) => $this->formatSystem($f)));
                $total += $query->count();
            }
        }

        // When type=all, sort the merged collection in PHP (unavoidable with
        // separate tables), then return all items without further pagination.
        if ($type === 'all') {
            $items = $items->sortByDesc(function ($item) {
                return $item['updatedAt'] ?? $item['submittedAt'] ?? '';
            })->values();
            $total = $items->count();
        }

        return response()->json([
            'data' => $items,
            'meta' => [
                'total' => $total,
            ],
        ]);
    }

    /**
     * Summary statistics calculated from all feedback.
     * Uses one query per model instead of one query per rating value.
     */
    public function stats(): JsonResponse
    {
        $alertTotal = AlertFeedback::count();
        $helpful = AlertFeedback::where('rating', 'like')->count();
        $notHelpful = AlertFeedback::where('rating', 'dislike')->count();

        $operatorTotal = OperatorFeedback::count();
        $systemTotal = SystemFeedback::count();

        $avgOperator = OperatorFeedback::avg('rating');
        $avgSystem = SystemFeedback::avg('rating');

        // Single query per model — group by rating and pivot in PHP.
        $operatorDist = OperatorFeedback::selectRaw('rating, COUNT(*) as reviews')
            ->groupBy('rating')
            ->pluck('reviews', 'rating');

        $systemDist = SystemFeedback::selectRaw('rating, COUNT(*) as reviews')
            ->groupBy('rating')
            ->pluck('reviews', 'rating');

        $operatorDistribution = [];
        $systemDistribution = [];
        for ($i = 5; $i >= 1; $i--) {
            $operatorDistribution[] = [
                'rating' => $i,
                'reviews' => (int) ($operatorDist[$i] ?? 0),
            ];
            $systemDistribution[] = [
                'rating' => $i,
                'reviews' => (int) ($systemDist[$i] ?? 0),
            ];
        }

        $helpfulPercent = $alertTotal > 0
            ? round(($helpful / $alertTotal) * 100)
            : 0;
        $notHelpfulPercent = $alertTotal > 0
            ? round(($notHelpful / $alertTotal) * 100)
            : 0;

        return response()->json([
            'data' => [
                'totalFeedback' => $alertTotal + $operatorTotal + $systemTotal,
                'helpfulAlerts' => $helpful,
                'notHelpfulAlerts' => $notHelpful,
                'helpfulPercent' => $helpfulPercent,
                'notHelpfulPercent' => $notHelpfulPercent,
                'alertFeedbackCount' => $alertTotal,
                'operatorFeedbackCount' => $operatorTotal,
                'systemFeedbackCount' => $systemTotal,
                'averageOperatorRating' => $avgOperator !== null
                    ? round((float) $avgOperator, 1)
                    : 0,
                'averageSystemRating' => $avgSystem !== null
                    ? round((float) $avgSystem, 1)
                    : 0,
                'operatorRatingDistribution' => $operatorDistribution,
                'systemRatingDistribution' => $systemDistribution,
            ],
        ]);
    }

    /**
     * Single feedback record detail (type + id).
     */
    public function show(Request $request, string $type, int $id): JsonResponse
    {
        $record = match ($type) {
            'alert' => AlertFeedback::with([
                'recipient:id,first_name,last_name,email,role',
                'alert:id,title,message,severity,operator_id,sent_at',
                'alert.operator:id,first_name,last_name',
            ])->find($id),
            'operator' => OperatorFeedback::with([
                'recipient:id,first_name,last_name,email,role',
                'operator:id,first_name,last_name',
            ])->find($id),
            'system' => SystemFeedback::with([
                'recipient:id,first_name,last_name,email,role',
            ])->find($id),
            default => null,
        };

        if (! $record) {
            return response()->json(['message' => 'Feedback not found.'], 404);
        }

        $data = match ($type) {
            'alert' => $this->formatAlert($record),
            'operator' => $this->formatOperator($record),
            'system' => $this->formatSystem($record),
        };

        return response()->json(['data' => $data]);
    }

    /**
     * Select or unselect a rated feedback item for the public testimonials.
     */
    public function toggleFeatured(string $type, int $id): JsonResponse
    {
        if (! in_array($type, ['operator', 'system'], true)) {
            return response()->json(['message' => 'Only rated feedback can be featured.'], 422);
        }

        $feedback = match ($type) {
            'operator' => OperatorFeedback::findOrFail($id),
            'system' => SystemFeedback::findOrFail($id),
        };

        if ($feedback->rating < 1 || $feedback->rating > 5 || trim((string) $feedback->comment) === '') {
            return response()->json(['message' => 'Feedback needs a 1-5 rating and a comment to be featured.'], 422);
        }

        $feedback->update(['is_featured' => ! $feedback->is_featured]);

        $data = $type === 'operator'
            ? $this->formatOperator($feedback)
            : $this->formatSystem($feedback);

        return response()->json([
            'message' => $feedback->is_featured
                ? 'Feedback added to testimonials.'
                : 'Feedback removed from testimonials.',
            'data' => $data,
        ]);
    }

    /** @return array<string, mixed> */
    private function formatAlert(AlertFeedback $f): array
    {
        $recipient = $f->recipient;
        $alert = $f->alert;
        $operator = $alert?->operator;

        return [
            'id' => $f->id,
            'type' => 'alert',
            'rating' => $f->rating,
            'displayRating' => $f->rating === 'like' ? 'Helpful' : 'Not Helpful',
            'comment' => $f->comment,
            'submittedAt' => $f->created_at?->toIso8601String(),
            'updatedAt' => $f->updated_at?->toIso8601String(),
            'recipient' => $recipient ? [
                'id' => $recipient->id,
                'name' => trim(($recipient->first_name ?? '').' '.($recipient->last_name ?? '')),
                'email' => $recipient->email,
                'role' => $recipient->role,
            ] : null,
            'alert' => $alert ? [
                'id' => $alert->id,
                'title' => $alert->title,
                'severity' => $alert->severity,
                'sentAt' => $alert->sent_at?->toIso8601String(),
            ] : null,
            'operator' => $operator ? [
                'id' => $operator->id,
                'name' => trim(($operator->first_name ?? '').' '.($operator->last_name ?? '')),
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function formatOperator(OperatorFeedback $f): array
    {
        $recipient = $f->recipient;
        $operator = $f->operator;

        return [
            'id' => $f->id,
            'type' => 'operator',
            'rating' => $f->rating,
            'displayRating' => $f->rating.'/5',
            'isFeatured' => (bool) $f->is_featured,
            'comment' => $f->comment,
            'submittedAt' => $f->created_at?->toIso8601String(),
            'updatedAt' => $f->updated_at?->toIso8601String(),
            'recipient' => $recipient ? [
                'id' => $recipient->id,
                'name' => trim(($recipient->first_name ?? '').' '.($recipient->last_name ?? '')),
                'email' => $recipient->email,
                'role' => $recipient->role,
            ] : null,
            'operator' => $operator ? [
                'id' => $operator->id,
                'name' => trim(($operator->first_name ?? '').' '.($operator->last_name ?? '')),
            ] : null,
            'alert' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function formatSystem(SystemFeedback $f): array
    {
        $recipient = $f->recipient;

        return [
            'id' => $f->id,
            'type' => 'system',
            'rating' => $f->rating,
            'displayRating' => $f->rating.'/5',
            'isFeatured' => (bool) $f->is_featured,
            'comment' => $f->comment,
            'submittedAt' => $f->created_at?->toIso8601String(),
            'updatedAt' => $f->updated_at?->toIso8601String(),
            'recipient' => $recipient ? [
                'id' => $recipient->id,
                'name' => trim(($recipient->first_name ?? '').' '.($recipient->last_name ?? '')),
                'email' => $recipient->email,
                'role' => $recipient->role,
            ] : null,
            'operator' => null,
            'alert' => null,
        ];
    }
}
