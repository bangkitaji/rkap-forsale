<?php

use App\Helpers\OrgLabelHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_levels', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('depth')->unique();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->string('name_en', 100)->nullable();
            $table->boolean('can_submit_rkap')->default(false);
            $table->boolean('requires_approval')->default(false);
            $table->string('approval_role_name', 100)->nullable();
            $table->boolean('is_summary_level')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('organization_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_level_id')->constrained('organization_levels')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('organization_units')->cascadeOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->string('description', 500)->nullable();
            $table->string('path', 500)->default('/')->index();
            $table->unsignedSmallInteger('depth')->default(1)->index();
            $table->boolean('is_verifier')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('legacy_type', 20)->nullable()->index();
            $table->unsignedBigInteger('legacy_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
        });

        Schema::table('rkap_submissions', function (Blueprint $table) {
            $table->foreignId('bureau_id')->nullable()->change();
            $table->foreignId('organization_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
            $table->foreignId('current_approval_level_id')->nullable()->constrained('organization_levels')->nullOnDelete();
            $table->unique(['rkap_period_id', 'organization_unit_id'], 'rkap_sub_period_unit_unique');
        });

        Schema::table('rkap_approvals', function (Blueprint $table) {
            $table->foreignId('organization_level_id')->nullable()->constrained('organization_levels')->nullOnDelete();
            $table->foreignId('organization_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
        });

        Schema::create('rkap_submission_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rkap_submission_id')->constrained('rkap_submissions')->cascadeOnDelete();
            $table->unsignedSmallInteger('step_order');
            $table->string('step_type', 30); // org_level, verifikator, pdir
            $table->foreignId('organization_level_id')->nullable()->constrained('organization_levels')->nullOnDelete();
            $table->foreignId('organization_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
            $table->string('role_name', 100)->nullable();
            $table->string('status', 30)->default('pending'); // pending, approved, revision_requested
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acted_at')->nullable();
            $table->text('comments')->nullable();
            $table->timestamps();

            $table->index(['rkap_submission_id', 'step_order'], 'rkap_sub_steps_order_idx');
        });

        Schema::table('budget_transfers', function (Blueprint $table) {
            $table->foreignId('source_bureau_id')->nullable()->change();
            $table->foreignId('target_bureau_id')->nullable()->change();
            $table->foreignId('source_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
            $table->foreignId('target_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
        });

        $this->seedDefaultLevelsAndBackfillUnits();
    }

    private function seedDefaultLevelsAndBackfillUnits(): void
    {
        $now = now();
        $labels = OrgLabelHelper::all();

        $lvl1Id = DB::table('organization_levels')->insertGetId([
            'depth' => 1,
            'code' => 'level_1',
            'name' => $labels['level_1'] ?: 'Direktorat',
            'name_en' => 'Directorate',
            'can_submit_rkap' => false,
            'requires_approval' => true,
            'approval_role_name' => config('rkap.roles.direksi', 'direksi'),
            'is_summary_level' => false,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $lvl2Id = DB::table('organization_levels')->insertGetId([
            'depth' => 2,
            'code' => 'level_2',
            'name' => $labels['level_2'] ?: 'Departemen',
            'name_en' => 'Department',
            'can_submit_rkap' => false,
            'requires_approval' => true,
            'approval_role_name' => config('rkap.roles.kepala_departemen', 'kepala_departemen'),
            'is_summary_level' => true,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $lvl3Id = DB::table('organization_levels')->insertGetId([
            'depth' => 3,
            'code' => 'level_3',
            'name' => $labels['level_3'] ?: 'Biro',
            'name_en' => 'Bureau',
            'can_submit_rkap' => true,
            'requires_approval' => false,
            'approval_role_name' => config('rkap.roles.kepala_biro', 'kepala_biro'),
            'is_summary_level' => false,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $dirMap = [];
        foreach (DB::table('directorates')->orderBy('id')->get() as $dir) {
            $unitId = DB::table('organization_units')->insertGetId([
                'organization_level_id' => $lvl1Id,
                'parent_id' => null,
                'code' => $dir->code,
                'name' => $dir->name,
                'name_en' => $dir->name_en ?? null,
                'description' => $dir->description,
                'path' => '/',
                'depth' => 1,
                'is_verifier' => false,
                'is_active' => (bool) $dir->is_active,
                'legacy_type' => 'directorate',
                'legacy_id' => $dir->id,
                'created_at' => $dir->created_at ?? $now,
                'updated_at' => $dir->updated_at ?? $now,
            ]);
            DB::table('organization_units')->where('id', $unitId)->update(['path' => "/{$unitId}/"]);
            $dirMap[$dir->id] = $unitId;
        }

        $deptMap = [];
        foreach (DB::table('departments')->orderBy('id')->get() as $dept) {
            $parentUnitId = $dirMap[$dept->directorate_id] ?? null;
            $unitId = DB::table('organization_units')->insertGetId([
                'organization_level_id' => $lvl2Id,
                'parent_id' => $parentUnitId,
                'code' => $dept->code,
                'name' => $dept->name,
                'name_en' => $dept->name_en ?? null,
                'description' => $dept->description,
                'path' => '/',
                'depth' => 2,
                'is_verifier' => (bool) $dept->is_verifier,
                'is_active' => (bool) $dept->is_active,
                'legacy_type' => 'department',
                'legacy_id' => $dept->id,
                'created_at' => $dept->created_at ?? $now,
                'updated_at' => $dept->updated_at ?? $now,
            ]);
            $path = $parentUnitId ? "/{$parentUnitId}/{$unitId}/" : "/{$unitId}/";
            DB::table('organization_units')->where('id', $unitId)->update(['path' => $path]);
            $deptMap[$dept->id] = $unitId;
        }

        $bureauMap = [];
        foreach (DB::table('bureaus')->orderBy('id')->get() as $bureau) {
            $parentUnitId = $deptMap[$bureau->department_id] ?? null;
            $parentPath = $parentUnitId
                ? (DB::table('organization_units')->where('id', $parentUnitId)->value('path') ?? '/')
                : '/';
            $unitId = DB::table('organization_units')->insertGetId([
                'organization_level_id' => $lvl3Id,
                'parent_id' => $parentUnitId,
                'code' => $bureau->code,
                'name' => $bureau->name,
                'name_en' => $bureau->name_en ?? null,
                'description' => $bureau->description,
                'path' => '/',
                'depth' => 3,
                'is_verifier' => false,
                'is_active' => (bool) $bureau->is_active,
                'legacy_type' => 'bureau',
                'legacy_id' => $bureau->id,
                'created_at' => $bureau->created_at ?? $now,
                'updated_at' => $bureau->updated_at ?? $now,
            ]);
            DB::table('organization_units')->where('id', $unitId)->update(['path' => "{$parentPath}{$unitId}/"]);
            $bureauMap[$bureau->id] = $unitId;
        }

        // Backfill users
        foreach (DB::table('users')->get(['id', 'bureau_id', 'department_id', 'directorate_id']) as $u) {
            $unitId = $bureauMap[$u->bureau_id] ?? $deptMap[$u->department_id] ?? $dirMap[$u->directorate_id] ?? null;
            if ($unitId) {
                DB::table('users')->where('id', $u->id)->update(['organization_unit_id' => $unitId]);
            }
        }

        // Backfill rkap_submissions
        foreach (DB::table('rkap_submissions')->get(['id', 'bureau_id']) as $sub) {
            $unitId = $bureauMap[$sub->bureau_id] ?? null;
            if ($unitId) {
                DB::table('rkap_submissions')->where('id', $sub->id)->update(['organization_unit_id' => $unitId]);
            }
        }

        // Backfill budget_transfers
        foreach (DB::table('budget_transfers')->get(['id', 'source_bureau_id', 'target_bureau_id']) as $tr) {
            $srcUnit = $bureauMap[$tr->source_bureau_id] ?? null;
            $tgtUnit = $bureauMap[$tr->target_bureau_id] ?? null;
            if ($srcUnit || $tgtUnit) {
                DB::table('budget_transfers')->where('id', $tr->id)->update([
                    'source_unit_id' => $srcUnit,
                    'target_unit_id' => $tgtUnit,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('budget_transfers', function (Blueprint $table) {
            $table->dropForeign(['source_unit_id']);
            $table->dropForeign(['target_unit_id']);
            $table->dropColumn(['source_unit_id', 'target_unit_id']);
        });

        Schema::dropIfExists('rkap_submission_steps');

        Schema::table('rkap_approvals', function (Blueprint $table) {
            $table->dropForeign(['organization_level_id']);
            $table->dropForeign(['organization_unit_id']);
            $table->dropColumn(['organization_level_id', 'organization_unit_id']);
        });

        Schema::table('rkap_submissions', function (Blueprint $table) {
            $table->dropUnique('rkap_sub_period_unit_unique');
            $table->dropForeign(['organization_unit_id']);
            $table->dropForeign(['current_approval_level_id']);
            $table->dropColumn(['organization_unit_id', 'current_approval_level_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['organization_unit_id']);
            $table->dropColumn('organization_unit_id');
        });

        Schema::dropIfExists('organization_units');
        Schema::dropIfExists('organization_levels');
    }
};
