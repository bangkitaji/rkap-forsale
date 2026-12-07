<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RkapSubmissionStep extends Model
{
    protected $fillable = [
        'rkap_submission_id',
        'step_order',
        'step_type',
        'organization_level_id',
        'organization_unit_id',
        'role_name',
        'status',
        'acted_by',
        'acted_at',
        'comments',
    ];

    protected function casts(): array
    {
        return [
            'step_order' => 'integer',
            'acted_at' => 'datetime',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(RkapSubmission::class, 'rkap_submission_id');
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(OrganizationLevel::class, 'organization_level_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class, 'organization_unit_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }
}
