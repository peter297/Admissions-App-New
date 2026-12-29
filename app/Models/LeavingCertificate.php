<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeavingCertificate extends Model
{
    protected $fillable = ['learner_id', 'enrollment_id', 'issued_on', 'left_on', 'issued_by', 'details'];

    protected $casts = [
        'issued_on' => 'date',
        'left_on' => 'date',
        'details' => 'array',
    ];

    public function learner(): BelongsTo
    {
        return $this->belongsTo(Learner::class);
    }
}
