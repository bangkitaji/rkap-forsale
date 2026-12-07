<?php

namespace App\Models;

use App\Models\Traits\Searchable;
use App\Models\Traits\Translatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrganizationUnit extends Model
{
    use Searchable, Translatable;

    protected $fillable = [
        'organization_level_id',
        'parent_id',
        'code',
        'name',
        'name_en',
        'description',
        'path',
        'depth',
        'is_verifier',
        'is_active',
        'legacy_type',
        'legacy_id',
    ];

    protected function casts(): array
    {
        return [
            'organization_level_id' => 'integer',
            'parent_id' => 'integer',
            'depth' => 'integer',
            'is_verifier' => 'boolean',
            'is_active' => 'boolean',
            'legacy_id' => 'integer',
        ];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(OrganizationLevel::class, 'organization_level_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('code');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function rkapSubmissions(): HasMany
    {
        return $this->hasMany(RkapSubmission::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeAtDepth(Builder $query, int $depth): Builder
    {
        return $query->where('depth', $depth);
    }

    /**
     * IDs parsed from materialized path, ordered root -> self.
     *
     * @return list<int>
     */
    public function pathIds(): array
    {
        $parts = array_filter(explode('/', (string) $this->path), fn (string $v) => $v !== '');

        return array_values(array_map('intval', $parts));
    }

    /**
     * All ancestor IDs (excluding self), ordered root -> closest parent.
     *
     * @return list<int>
     */
    public function ancestorIds(): array
    {
        return array_values(array_filter($this->pathIds(), fn (int $id) => $id !== (int) $this->id));
    }

    /**
     * Fetch all ancestor OrganizationUnit models ordered root -> closest parent.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, self>
     */
    public function ancestors()
    {
        $ids = $this->ancestorIds();
        if (empty($ids)) {
            return $this->newCollection();
        }

        return self::with('level')->whereIn('id', $ids)->orderBy('depth')->get();
    }

    /**
     * Fetch IDs of this unit and all its descendants using indexed materialized path.
     *
     * @return list<int>
     */
    public function subtreeIds(): array
    {
        $path = $this->path ?: "/{$this->id}/";

        return self::query()
            ->where('path', 'like', $path . '%')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Build/refresh materialized path and depth from parent.
     */
    public function refreshPathAndDescendantPaths(): void
    {
        $oldPath = $this->path ?: "/{$this->id}/";
        $parentPath = '/';
        $depth = 1;

        if ($this->parent_id) {
            $parent = self::find($this->parent_id);
            if ($parent) {
                $parentPath = $parent->path ?: "/{$parent->id}/";
            }
        }

        if ($this->organization_level_id) {
            $level = OrganizationLevel::find($this->organization_level_id);
            if ($level) {
                $depth = $level->depth;
            }
        }

        $newPath = "{$parentPath}{$this->id}/";
        $this->forceFill([
            'path' => $newPath,
            'depth' => $depth,
        ])->saveQuietly();

        if ($oldPath !== '/' && $oldPath !== $newPath) {
            $descendants = self::where('path', 'like', $oldPath . '%')
                ->where('id', '!=', $this->id)
                ->get();

            foreach ($descendants as $child) {
                $updatedChildPath = str_replace($oldPath, $newPath, $child->path);
                $child->forceFill(['path' => $updatedChildPath])->saveQuietly();
            }
        }
    }
}
