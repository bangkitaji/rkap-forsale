<?php

namespace App\Actions\MasterData;

use App\Imports\ActivityCoaMappingImport;
use App\Imports\ActivityImport;
use App\Imports\CoaImport;
use App\Imports\WorkPlanImport;
use App\Models\Activity;
use App\Models\Coa;
use App\Models\CoaGroup;
use App\Models\WorkPlan;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;

class MasterDataActions
{
    public function nextWorkPlanCode(): string
    {
        $numericCodes = WorkPlan::pluck('code')
            ->filter(fn ($code) => is_string($code) && preg_match('/^[0-9]+$/', $code))
            ->map(fn ($code) => (int) $code);

        $max = $numericCodes->max();

        return $max ? (string) ($max + 1) : '1000000001';
    }

    public function saveWorkPlan(?int $id, array $data): WorkPlan
    {
        return WorkPlan::updateOrCreate(
            ['id' => $id],
            [
                'code' => trim((string) $data['code']),
                'title' => trim((string) $data['title']),
            ]
        );
    }

    public function deleteWorkPlan(int $id): void
    {
        WorkPlan::findOrFail($id)->delete();
    }

    public function nextActivityCode(): string
    {
        $numericCodes = Activity::pluck('code')
            ->filter(fn ($code) => is_string($code) && preg_match('/^[0-9]+$/', $code))
            ->map(fn ($code) => (int) $code);

        $max = $numericCodes->max();

        return $max ? (string) ($max + 1) : '2000000001';
    }

    public function saveActivity(?int $id, array $data): Activity
    {
        $code = trim((string) ($data['code'] ?? ''));
        if ($code === '') {
            $code = $this->nextActivityCode();
        }

        return Activity::updateOrCreate(
            ['id' => $id],
            [
                'work_plan_id' => (int) $data['work_plan_id'],
                'code' => $code,
                'title' => trim((string) $data['title']),
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
            ]
        );
    }

    public function deleteActivity(int $id): void
    {
        Activity::findOrFail($id)->delete();
    }

    public function syncActivityCoas(int $activityId, array $coaIds): Activity
    {
        $activity = Activity::findOrFail($activityId);
        $activity->coas()->sync(array_values(array_unique(array_map('intval', $coaIds))));

        return $activity;
    }

    public function attachActivityCoas(int $activityId, array $coaIds): Activity
    {
        $activity = Activity::findOrFail($activityId);
        $activity->coas()->syncWithoutDetaching(array_values(array_unique(array_map('intval', $coaIds))));

        return $activity;
    }

    public function detachActivityCoa(int $activityId, int $coaId): Activity
    {
        $activity = Activity::findOrFail($activityId);
        $activity->coas()->detach($coaId);

        return $activity;
    }

    public function saveCoa(?int $id, array $data): Coa
    {
        $coa = Coa::updateOrCreate(
            ['id' => $id],
            [
                'code' => trim((string) $data['code']),
                'title' => trim((string) $data['title']),
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
                'coa_group_id' => !empty($data['coa_group_id']) ? (int) $data['coa_group_id'] : null,
                'cf_type' => !empty($data['cf_type']) ? $data['cf_type'] : null,
            ]
        );

        cache()->forget('rkap_forex_coa_codes');

        return $coa;
    }

    public function deleteCoa(int $id): void
    {
        Coa::findOrFail($id)->delete();
        cache()->forget('rkap_forex_coa_codes');
    }

    public function saveCoaGroup(?int $id, array $data): CoaGroup
    {
        return CoaGroup::updateOrCreate(
            ['id' => $id],
            [
                'code' => trim((string) $data['code']),
                'name' => trim((string) $data['name']),
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
            ]
        );
    }

    /**
     * @throws \RuntimeException when COA Group still has COAs mapped.
     */
    public function deleteCoaGroup(int $id): void
    {
        $group = CoaGroup::findOrFail($id);
        if ($group->coas()->exists()) {
            throw new \RuntimeException(__('Tidak dapat menghapus COA Group karena masih memiliki COA terpetakan.'));
        }

        $group->delete();
    }

    public function mapCoasToGroup(array $coaIds, ?int $coaGroupId): int
    {
        $ids = array_values(array_unique(array_map('intval', $coaIds)));
        if (empty($ids)) {
            return 0;
        }

        return Coa::whereIn('id', $ids)->update(['coa_group_id' => $coaGroupId]);
    }

    public function updateCoaCategory(int $coaId, ?int $coaCategoryId): Coa
    {
        $coa = Coa::findOrFail($coaId);
        $coa->update(['coa_category_id' => $coaCategoryId]);

        return $coa;
    }

    public function bulkUpdateCoaCategory(array $coaIds, mixed $targetCategory): int
    {
        $ids = array_values(array_unique(array_map('intval', $coaIds)));
        if (empty($ids)) {
            return 0;
        }

        $categoryId = ($targetCategory === '__reset__' || $targetCategory === '' || $targetCategory === null)
            ? null
            : (int) $targetCategory;

        return Coa::whereIn('id', $ids)->update(['coa_category_id' => $categoryId]);
    }

    public function runExcelImport(string $type, UploadedFile $file): array
    {
        $importer = match ($type) {
            'work-plans' => new WorkPlanImport(),
            'activities' => new ActivityImport(),
            'activity-coa' => new ActivityCoaMappingImport(),
            'coas' => new CoaImport(),
            default => throw new \InvalidArgumentException("Unsupported import type: {$type}"),
        };

        Excel::import($importer, $file);

        return $importer->getResults();
    }
}
