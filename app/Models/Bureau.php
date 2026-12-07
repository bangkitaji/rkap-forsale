<?php

namespace App\Models;

use App\Services\OrgTreeService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use App\Models\Traits\Searchable;
use App\Models\Traits\Translatable;

class Bureau extends Model
{
    use Searchable, Translatable;

    protected static function booted(): void
    {
        static::saved(function (self $bureau) {
            if (Schema::hasTable('organization_units')) {
                OrgTreeService::syncLegacyBureau($bureau);
            }
        });
    }

    protected $fillable = [
        'department_id',
        'code',
        'name',
        'name_en',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function rkapSubmissions(): HasMany
    {
        return $this->hasMany(RkapSubmission::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
