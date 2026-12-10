<?php

namespace App\Models\Recipient;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportActivity extends Model
{
    protected $table = 'report_activities';

    protected $fillable = [
        'report_id',
        'action',
        'actor_type',
        'actor_id',
        'actor_name',
        'notes',
    ];

    /**
     * @return BelongsTo<Report, $this>
     */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }
}
