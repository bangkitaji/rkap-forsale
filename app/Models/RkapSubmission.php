<?php

namespace App\Models;

use App\Enums\ApprovalAction;
use App\Enums\ApprovalRole;
use App\Enums\SubmissionStatus;
use App\Services\AnalyticsCacheService;
use App\Services\OrgTreeService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Traits\Searchable;
use Illuminate\Support\Facades\Log;

class RkapSubmission extends Model
{
  use Searchable;

  protected $fillable = [
    'rkap_period_id',
    'organization_unit_id',
    'bureau_id',
    'created_by',
    'current_version',
    'current_approval_level_id',
    'status',
    'total_budget',
    'notes',
  ];

  protected $attributes = [
    'current_version' => 1,
  ];

  protected function casts(): array
  {
    return [
      'current_version' => 'integer',
      'total_budget' => 'decimal:2',
    ];
  }

  // ── Relationships ──

  public function period(): BelongsTo
  {
    return $this->belongsTo(RkapPeriod::class, 'rkap_period_id');
  }

  public function organizationUnit(): BelongsTo
  {
    return $this->belongsTo(OrganizationUnit::class, 'organization_unit_id');
  }

  public function currentApprovalLevel(): BelongsTo
  {
    return $this->belongsTo(OrganizationLevel::class, 'current_approval_level_id');
  }

  public function bureau(): BelongsTo
  {
    return $this->belongsTo(Bureau::class);
  }

  public function steps(): HasMany
  {
    return $this->hasMany(RkapSubmissionStep::class)->orderBy('step_order');
  }

  public function resolvedUnit(): ?OrganizationUnit
  {
    if ($this->organization_unit_id) {
      return $this->organizationUnit;
    }

    if ($this->bureau_id) {
      return OrganizationUnit::where('legacy_type', 'bureau')->where('legacy_id', $this->bureau_id)->first();
    }

    return null;
  }

  public function creator(): BelongsTo
  {
    return $this->belongsTo(User::class, 'created_by');
  }

  public function workPlans(): HasMany
  {
    return $this->hasMany(RkapWorkPlan::class)->orderBy('sort_order');
  }

  public function versions(): HasMany
  {
    return $this->hasMany(RkapVersion::class)->orderByDesc('version_number');
  }

  public function approvals(): HasMany
  {
    return $this->hasMany(RkapApproval::class)->orderByDesc('created_at');
  }

  public function comments(): HasMany
  {
    return $this->hasMany(RkapComment::class)->orderByDesc('created_at');
  }

  public function getTotalBudgetAttribute(): float
  {
    if (!$this->relationLoaded('workPlans')) {
      $this->load('workPlans.budgetItems');
    } else {
      foreach ($this->workPlans as $workPlan) {
        if (!$workPlan->relationLoaded('budgetItems')) {
          $workPlan->load('budgetItems');
        }
      }
    }

    $total = 0;
    foreach ($this->workPlans as $workPlan) {
      $total += $workPlan->total_budget;
    }
    return $total;
  }

  public function calculateTotalBudget(): float
  {
    $total = $this->total_budget;
    $this->update(['total_budget' => $total]);
    return $total;
  }

  public function recalculateTotalBudget(): float
  {
    return $this->calculateTotalBudget();
  }

  // ── Version Control ──

  public function createVersion(string $changeType, ?string $changeReason = null): RkapVersion
  {
    $snapshotData = $this->workPlans->load(['budgetItems.monthlies', 'budgetItems.cashOuts'])->map(function ($wp) {
      return [
        'work_plan_id' => $wp->work_plan_id,
        'activity_id' => $wp->activity_id,
        'program_code' => $wp->program_code,
        'program_name' => $wp->program_name,
        'description' => $wp->description,
        'output_target' => $wp->output_target,
        'unit' => $wp->unit,
        'quantity' => $wp->quantity,
        'sort_order' => $wp->sort_order,
        'approval_status' => $wp->approval_status,
        'revision_notes' => $wp->revision_notes,
        'budget_items' => $wp->budgetItems->map(function ($bi) {
          return [
            'id' => $bi->id,
            'account_code' => $bi->account_code,
            'description' => $bi->description,
            'unit' => $bi->unit,
            'quantity' => $bi->quantity,
            'unit_price' => $bi->unit_price,
            'total_price' => $bi->total_price,
            'remarks' => $bi->remarks,
            'monthly_distribution' => $bi->monthlies->pluck('amount', 'month')->toArray(),
            'cash_out_distribution' => $bi->cashOuts->pluck('amount', 'month')->toArray(),
          ];
        })->toArray(),
      ];
    })->toArray();

    return RkapVersion::create([
      'rkap_submission_id' => $this->id,
      'version_number' => $this->current_version,
      'created_by' => auth()->id(),
      'change_type' => $changeType,
      'change_reason' => $changeReason,
      'total_budget' => $this->total_budget,
      'snapshot_data' => $snapshotData,
    ]);
  }

  // ── Status Transitions ──

  public function submit(): void
  {
    $this->calculateTotalBudget();
    $this->createVersion('initial', 'Pengajuan awal');

    $unit = $this->resolvedUnit();
    if ($unit) {
      $this->buildApprovalPipeline($unit);
      $firstStep = $this->steps()->where('status', 'pending')->orderBy('step_order')->first();

      if ($firstStep && $firstStep->step_type === 'org_level') {
        $nextStatus = ((int) $firstStep->level?->depth === 1)
          ? SubmissionStatus::DirReview->value
          : SubmissionStatus::Submitted->value;
        $this->update([
          'status' => $nextStatus,
          'current_approval_level_id' => $firstStep->organization_level_id,
        ]);
      } else {
        $this->update([
          'status' => SubmissionStatus::FinalReview->value,
          'current_approval_level_id' => null,
        ]);
      }
    } else {
      $this->update(['status' => SubmissionStatus::Submitted->value]);
    }

    AnalyticsCacheService::flushPeriod($this->rkap_period_id);
    Log::info('RKAP Submission submitted', [
        'submission_id' => $this->id,
        'organization_unit_id' => $this->organization_unit_id,
        'bureau_id' => $this->bureau_id,
        'user_id' => auth()->id(),
        'period_id' => $this->rkap_period_id,
    ]);
  }

  public function buildApprovalPipeline(OrganizationUnit $unit): void
  {
    $this->steps()->delete();
    $order = 1;

    $ancestors = $unit->ancestors()->sortByDesc('depth');
    foreach ($ancestors as $anc) {
      if ($anc->level && $anc->level->requires_approval && $anc->level->is_active) {
        $this->steps()->create([
          'step_order' => $order++,
          'step_type' => 'org_level',
          'organization_level_id' => $anc->organization_level_id,
          'organization_unit_id' => $anc->id,
          'role_name' => $anc->level->approval_role_name,
          'status' => 'pending',
        ]);
      }
    }

    $this->steps()->create([
      'step_order' => $order++,
      'step_type' => 'verifikator',
      'role_name' => config('rkap.roles.verifikator', 'verifikator'),
      'status' => 'pending',
    ]);

    $this->steps()->create([
      'step_order' => $order++,
      'step_type' => 'pdir',
      'role_name' => null,
      'status' => 'pending',
    ]);
  }

  public function currentPendingStep(): ?RkapSubmissionStep
  {
    return $this->steps()
      ->with(['level', 'unit'])
      ->where('status', 'pending')
      ->orderBy('step_order')
      ->first();
  }

  public function approveCurrentStep(User $user, ?string $comments = null): bool
  {
    $step = $this->currentPendingStep();
    if (!$step || $step->step_type !== 'org_level') {
      return false;
    }

    $step->update([
      'status' => 'approved',
      'acted_by' => $user->id,
      'acted_at' => now(),
      'comments' => $comments,
    ]);

    $this->approvals()->create([
      'user_id' => $user->id,
      'version_number' => $this->current_version,
      'organization_level_id' => $step->organization_level_id,
      'organization_unit_id' => $step->organization_unit_id,
      'role' => $step->role_name ?: ('level_' . ($step->level?->depth ?? 0)),
      'action' => ApprovalAction::Approved->value,
      'comments' => $comments,
    ]);

    $next = $this->currentPendingStep();
    if ($next && $next->step_type === 'org_level') {
      $nextStatus = ((int) $next->level?->depth === 1)
        ? SubmissionStatus::DirReview->value
        : SubmissionStatus::Submitted->value;
      $this->update([
        'status' => $nextStatus,
        'current_approval_level_id' => $next->organization_level_id,
      ]);
    } elseif ($next && $next->step_type === 'verifikator') {
      $this->update([
        'status' => SubmissionStatus::FinalReview->value,
        'current_approval_level_id' => null,
      ]);
    } else {
      $this->update([
        'status' => SubmissionStatus::PdirReview->value,
        'current_approval_level_id' => null,
      ]);
    }

    AnalyticsCacheService::flushPeriod($this->rkap_period_id);

    return true;
  }

  public function requestRevisionOnCurrentStep(User $user, ?string $comments = null): bool
  {
    $step = $this->currentPendingStep();
    if (!$step || $step->step_type !== 'org_level') {
      return false;
    }

    $step->update([
      'status' => 'revision_requested',
      'acted_by' => $user->id,
      'acted_at' => now(),
      'comments' => $comments,
    ]);

    $this->approvals()->create([
      'user_id' => $user->id,
      'version_number' => $this->current_version,
      'organization_level_id' => $step->organization_level_id,
      'organization_unit_id' => $step->organization_unit_id,
      'role' => $step->role_name ?: ('level_' . ($step->level?->depth ?? 0)),
      'action' => ApprovalAction::RevisionRequested->value,
      'comments' => $comments,
    ]);

    $this->update(['current_approval_level_id' => null]);

    return true;
  }

  public function approveByDept(User $user, ?string $comments = null): void
  {
    $this->approvals()->create([
      'user_id' => $user->id,
      'version_number' => $this->current_version,
      'role' => ApprovalRole::KepalaDepartemen->value,
      'action' => ApprovalAction::Approved->value,
      'comments' => $comments,
    ]);
    $this->update(['status' => SubmissionStatus::DeptApproved->value]);
    AnalyticsCacheService::flushPeriod($this->rkap_period_id);
    Log::info('RKAP Submission approved by Department Head', [
        'submission_id' => $this->id,
        'user_id' => $user->id,
        'comments' => $comments,
    ]);
  }

  public function requestRevisionByDept(User $user, ?string $comments = null): void
  {
    $this->approvals()->create([
      'user_id' => $user->id,
      'version_number' => $this->current_version,
      'role' => ApprovalRole::KepalaDepartemen->value,
      'action' => ApprovalAction::RevisionRequested->value,
      'comments' => $comments,
    ]);
    $this->update(['status' => SubmissionStatus::DeptRevision->value]);
    AnalyticsCacheService::flushPeriod($this->rkap_period_id);
    Log::info('RKAP Submission revision requested by Department Head', [
        'submission_id' => $this->id,
        'user_id' => $user->id,
        'comments' => $comments,
    ]);
  }

  public function approveByDir(User $user, ?string $comments = null): void
  {
    $this->approvals()->create([
      'user_id' => $user->id,
      'version_number' => $this->current_version,
      'role' => ApprovalRole::Direksi->value,
      'action' => ApprovalAction::Approved->value,
      'comments' => $comments,
    ]);
    $this->update(['status' => SubmissionStatus::DirApproved->value]);
    AnalyticsCacheService::flushPeriod($this->rkap_period_id);
    Log::info('RKAP Submission approved by Board of Directors', [
        'submission_id' => $this->id,
        'user_id' => $user->id,
        'comments' => $comments,
    ]);
  }

  public function requestRevisionByDir(User $user, ?string $comments = null): void
  {
    $this->approvals()->create([
      'user_id' => $user->id,
      'version_number' => $this->current_version,
      'role' => ApprovalRole::Direksi->value,
      'action' => ApprovalAction::RevisionRequested->value,
      'comments' => $comments,
    ]);
    $this->update(['status' => SubmissionStatus::DirRevision->value]);
    AnalyticsCacheService::flushPeriod($this->rkap_period_id);
    Log::info('RKAP Submission revision requested by Board of Directors', [
        'submission_id' => $this->id,
        'user_id' => $user->id,
        'comments' => $comments,
    ]);
  }

  public function approveFinal(User $user, ?string $comments = null): void
  {
    $this->approvals()->create([
      'user_id' => $user->id,
      'version_number' => $this->current_version,
      'role' => ApprovalRole::Verifikator->value,
      'action' => ApprovalAction::Approved->value,
      'comments' => $comments,
    ]);
    $this->update(['status' => SubmissionStatus::VerifikatorApproved->value]);
    AnalyticsCacheService::flushPeriod($this->rkap_period_id);
    Log::info('RKAP Submission verified by Verificator', [
        'submission_id' => $this->id,
        'user_id' => $user->id,
        'comments' => $comments,
    ]);
  }

  public function requestRevisionByVerificator(User $user, ?string $comments = null): void
  {
    $this->approvals()->create([
      'user_id' => $user->id,
      'version_number' => $this->current_version,
      'role' => ApprovalRole::Verifikator->value,
      'action' => ApprovalAction::RevisionRequested->value,
      'comments' => $comments,
    ]);
    $this->update(['status' => SubmissionStatus::FinalRevision->value]);
    AnalyticsCacheService::flushPeriod($this->rkap_period_id);
    Log::info('RKAP Submission revision requested by Verificator', [
        'submission_id' => $this->id,
        'user_id' => $user->id,
        'comments' => $comments,
    ]);
  }

  public function hasApprovedCurrentVersion(User $user): bool
  {
    $role = null;
    if ($user->isPresidentDirector()) {
      $role = ApprovalRole::DirekturUtama;
    } elseif ($user->isDirekturFinance()) {
      $role = ApprovalRole::DirekturKeuangan;
    }

    if (!$role) {
      return false;
    }

    return $this->approvals()
      ->where('version_number', $this->current_version)
      ->where('role', $role->value)
      ->where('action', ApprovalAction::Approved->value)
      ->exists();
  }

  public function approveByPresident(User $user, ?string $comments = null): void
  {
    $this->approvals()->create([
      'user_id' => $user->id,
      'version_number' => $this->current_version,
      'role' => ApprovalRole::DirekturUtama->value,
      'action' => ApprovalAction::Approved->value,
      'comments' => $comments,
    ]);
    Log::info('RKAP Submission approved by President Director', [
        'submission_id' => $this->id,
        'user_id' => $user->id,
        'comments' => $comments,
    ]);
    $this->checkParallelApprovalAndFinalize();
  }

  public function requestRevisionByPresident(User $user, ?string $comments = null): void
  {
    $this->approvals()->create([
      'user_id' => $user->id,
      'version_number' => $this->current_version,
      'role' => ApprovalRole::DirekturUtama->value,
      'action' => ApprovalAction::RevisionRequested->value,
      'comments' => $comments,
    ]);
    $this->update(['status' => SubmissionStatus::PdirRevision->value]);
    AnalyticsCacheService::flushPeriod($this->rkap_period_id);
    Log::info('RKAP Submission revision requested by President Director', [
        'submission_id' => $this->id,
        'user_id' => $user->id,
        'comments' => $comments,
    ]);
  }

  public function approveByFinance(User $user, ?string $comments = null): void
  {
    $this->approvals()->create([
      'user_id' => $user->id,
      'version_number' => $this->current_version,
      'role' => ApprovalRole::DirekturKeuangan->value,
      'action' => ApprovalAction::Approved->value,
      'comments' => $comments,
    ]);
    Log::info('RKAP Submission approved by Finance Director', [
        'submission_id' => $this->id,
        'user_id' => $user->id,
        'comments' => $comments,
    ]);
    $this->checkParallelApprovalAndFinalize();
  }

  public function requestRevisionByFinance(User $user, ?string $comments = null): void
  {
    $this->approvals()->create([
      'user_id' => $user->id,
      'version_number' => $this->current_version,
      'role' => ApprovalRole::DirekturKeuangan->value,
      'action' => ApprovalAction::RevisionRequested->value,
      'comments' => $comments,
    ]);
    $this->update(['status' => SubmissionStatus::PdirRevision->value]);
    AnalyticsCacheService::flushPeriod($this->rkap_period_id);
    Log::info('RKAP Submission revision requested by Finance Director', [
        'submission_id' => $this->id,
        'user_id' => $user->id,
        'comments' => $comments,
    ]);
  }

  public function checkParallelApprovalAndFinalize(): void
  {
    $hasDirut = $this->approvals()
      ->where('version_number', $this->current_version)
      ->where('role', ApprovalRole::DirekturUtama->value)
      ->where('action', ApprovalAction::Approved->value)
      ->exists();

    $hasFinance = $this->approvals()
      ->where('version_number', $this->current_version)
      ->where('role', ApprovalRole::DirekturKeuangan->value)
      ->where('action', ApprovalAction::Approved->value)
      ->exists();

    if ($hasDirut && $hasFinance) {
      $this->update(['status' => SubmissionStatus::Approved->value]);
      AnalyticsCacheService::flushPeriod($this->rkap_period_id);
      Log::info('RKAP Submission finalized and fully approved', [
          'submission_id' => $this->id,
      ]);
    } else {
      $this->update(['status' => SubmissionStatus::PdirReview->value]);
      AnalyticsCacheService::flushPeriod($this->rkap_period_id);
    }
  }

  public function revise(): void
  {
    Log::info('RKAP Submission incremented for revision', [
        'submission_id' => $this->id,
        'new_version' => $this->current_version + 1,
    ]);
    $this->increment('current_version');
    $this->update([
      'status' => SubmissionStatus::Draft->value,
      'current_approval_level_id' => null,
    ]);
    AnalyticsCacheService::flushPeriod($this->rkap_period_id);
  }

  // ── Authorization Helpers ──

  /**
   * Check if the associated period is open for modifications.
   */
  public function isPeriodOpen(): bool
  {
    $period = $this->relationLoaded('period') ? $this->period : $this->period()->first();
    return $period && $period->isOpen();
  }

  public function canBeEditedBy(User $user): bool
  {
    if (!$this->isPeriodOpen()) {
      return false;
    }
    if (!in_array($this->status, SubmissionStatus::values(SubmissionStatus::editableStatuses()))) {
      return false;
    }
    if ($this->organization_unit_id) {
      $userUnit = $user->resolvedOrganizationUnit();
      if ($userUnit) {
        return (int) $userUnit->id === (int) $this->organization_unit_id;
      }
    }
    return $this->bureau_id && (int) $user->bureau_id === (int) $this->bureau_id;
  }

  public function canBeReviewedBy(User $user): bool
  {
    if (!$this->isPeriodOpen()) {
      return false;
    }

    // Dynamic N-level pending step check when pipeline exists
    $pendingStep = $this->currentPendingStep();
    if ($pendingStep && $pendingStep->step_type === 'org_level' && in_array($this->status, [
      SubmissionStatus::Submitted->value,
      SubmissionStatus::DirReview->value,
      SubmissionStatus::DeptApproved->value,
    ], true)) {
      if ($pendingStep->role_name && !$user->hasRole($pendingStep->role_name) && !$user->isAdmin()) {
        return false;
      }
      if ($user->isAdmin()) {
        return true;
      }
      $accessible = $user->accessibleUnitIds();

      return $accessible === null || in_array((int) $pendingStep->organization_unit_id, $accessible, true);
    }

    // Kepala Departemen (legacy fallback when no steps)
    if ($this->status === SubmissionStatus::Submitted->value && $user->isKepalaDepartemen()) {
      return $user->department_id === $this->bureau?->department_id;
    }
    // Direksi (legacy fallback)
    if ($this->status === SubmissionStatus::DirReview->value && $user->isDireksi()) {
      return $user->directorate_id === $this->bureau?->department?->directorate_id;
    }
    // Verifikator
    if ($this->status === SubmissionStatus::FinalReview->value && $user->isVerifikator()) {
      return true;
    }
    // President Director & Direktur Finance
    if ($this->status === SubmissionStatus::PdirReview->value) {
      if ($user->isPresidentDirector() || $user->isDirekturFinance()) {
        return !$this->hasApprovedCurrentVersion($user);
      }
    }
    return false;
  }

  // ── Status Helpers ──

  public function getStatusLabelAttribute(): string
  {
    if ($this->status === SubmissionStatus::Submitted->value && $this->current_approval_level_id) {
      $lvl = $this->relationLoaded('currentApprovalLevel')
        ? $this->currentApprovalLevel
        : $this->currentApprovalLevel()->first();
      if ($lvl && (int) $lvl->depth !== 2) {
        return __('Review :level', ['level' => $lvl->name]);
      }
    }

    $enum = SubmissionStatus::tryFrom($this->status);
    return $enum ? $enum->label() : $this->status;
  }

  public function getStatusColorAttribute(): string
  {
    $enum = SubmissionStatus::tryFrom($this->status);
    return $enum ? $enum->color() : 'secondary';
  }
}
