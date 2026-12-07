<?php

namespace App\Models;

use App\Models\Traits\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrganizationLevel extends Model
{
    use Translatable;

    protected $fillable = [
        'depth',
        'code',
        'name',
        'name_en',
        'can_submit_rkap',
        'requires_approval',
        'approval_role_name',
        'is_summary_level',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'depth' => 'integer',
            'can_submit_rkap' => 'boolean',
            'requires_approval' => 'boolean',
            'is_summary_level' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function units(): HasMany
    {
        return $this->hasMany(OrganizationUnit::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('depth');
    }
}
