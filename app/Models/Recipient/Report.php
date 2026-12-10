<?php

namespace App\Models\Recipient;

use App\Models\Operator\Operator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $status_updated_at
 */
class Report extends Model
{
    protected $table = 'reports';

    protected $fillable = [
        'recipient_id',
        'title',
        'location',
        'urgency',
        'video_path',
        'voice_path',
        'status',
        'handled_by_operator_id',
        'status_updated_at',
        'rejection_reason',
        'latitude',
        'longitude',
        'profile',
        'details',
    ];

    protected function casts(): array
    {
        return [
            'urgency' => 'string',
            'status' => 'string',
            'latitude' => 'float',
            'longitude' => 'float',
            'status_updated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Recipient, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }

    /**
     * @return BelongsTo<Operator, $this>
     */
    public function handledByOperator(): BelongsTo
    {
        return $this->belongsTo(Operator::class, 'handled_by_operator_id');
    }

    /**
     * @return HasMany<ReportActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(ReportActivity::class)->orderBy('created_at');
    }
}
