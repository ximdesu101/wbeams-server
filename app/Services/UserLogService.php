<?php

namespace App\Services;

use App\Models\UserLog;
use Illuminate\Database\Eloquent\Model;

class UserLogService
{
    /**
     * Record an activity for any actor (Admin, Operator or Recipient).
     *
     * @param  Model  $actor  The admin, operator or recipient performing the action.
     * @param  string  $activity  Human-readable activity label.
     */
    public static function log(Model $actor, string $activity): void
    {
        $morphClass = $actor->getMorphClass();
        $role = match (true) {
            str_contains($morphClass, 'Recipient') => 'Recipient',
            str_contains($morphClass, 'Admin') => 'Admin',
            default => 'Operator',
        };

        UserLog::create([
            'loggable_type' => $morphClass,
            'loggable_id' => $actor->getKey(),
            'actor_name' => trim(($actor->first_name ?? '').' '.($actor->last_name ?? '')),
            'actor_email' => $actor->email ?? '',
            'actor_contact' => $actor->contact_number ?? null,
            'actor_role' => $role,
            'activity' => mb_substr($activity, 0, 255),
            'logged_at' => now(),
        ]);
    }
}
