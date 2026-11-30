<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

class Masterlist extends Model
{
    protected $table = 'masterlists';

    protected $fillable = [
        'id_number',
        'first_name',
        'middle_name',
        'last_name',
        'role',
        'student_program',
        'student_year',
        'address',
        'claimed_at',
        'registered_recipient_id',
    ];

    protected $casts = [
        'address' => 'array',
        'claimed_at' => 'datetime',
    ];
}
