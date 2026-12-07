<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\I18nController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Analytics\BalanceSheetController;
use App\Http\Controllers\Analytics\CapexController;
use App\Http\Controllers\Analytics\CashflowController;
use App\Http\Controllers\Analytics\CdsReportController;
use App\Http\Controllers\Analytics\DashboardController;
use App\Http\Controllers\Analytics\DrilldownController;
use App\Http\Controllers\Analytics\ReconciliationController;
use App\Http\Controllers\Analytics\SummaryDeptController;
use App\Http\Controllers\Rkap\BudgetTransferController;
use App\Http\Controllers\Rkap\RkapCompilationController;
use App\Http\Controllers\Rkap\RkapDashboardController;
use App\Http\Controllers\Rkap\RkapPeriodController;
use App\Http\Controllers\Rkap\RkapProjectionController;
use App\Http\Controllers\Rkap\RkapRealizationController;
use App\Http\Controllers\Rkap\RkapRequestController;
use App\Http\Controllers\Rkap\RkapReviewController;
use App\Http\Controllers\Rkap\RkapSubmissionController;
use App\Http\Controllers\Rkap\RkapTrendController;
use App\Http\Controllers\dashboard\CashflowSyncController;

// Main Page Route
Route::middleware(['auth'])->group(function () {
  Route::get('/analytics', [DashboardController::class, 'index'])->name('dashboard-analytics');
  Route::get('/analytics/report', [DashboardController::class, 'report'])->name('analytics-report');
  Route::get('/analytics/cashflow', [CashflowController::class, 'cashflow'])->name('analytics-cashflow');
  Route::get('/analytics/cashflow-matrix', [CashflowController::class, 'cashflowMatrix'])->name('analytics-cashflow-matrix');
  Route::post('/analytics/cashflow-matrix/sync', [CashflowSyncController::class, 'sync'])->name('analytics-cashflow-matrix-sync');
  Route::get('/analytics/reconciliation', ReconciliationController::class)->name('analytics-reconciliation');
  Route::get('/analytics/capex', CapexController::class)->name('analytics-capex');
  Route::get('/analytics/cds-report', CdsReportController::class)->name('analytics-cds-report')->middleware('permission:analytics.cds.view');
  Route::get('/analytics/opening-balance-form', [BalanceSheetController::class, 'openingBalance'])->name('analytics-opening-balance-form')->middleware('permission:analytics.openingbalance.manage');
  Route::put('/analytics/opening-balance-form', [BalanceSheetController::class, 'saveOpeningBalance'])->name('analytics-opening-balance-save')->middleware('permission:analytics.openingbalance.manage');
  Route::get('/analytics/balance-sheet', [BalanceSheetController::class, 'show'])->name('analytics-balance-sheet')->middleware('permission:analytics.balancesheet.view');
  Route::get('/analytics/summary-dept/pl-capex', [SummaryDeptController::class, 'plCapex'])->name('analytics-summary-dept-pl-capex')->middleware('permission:analytics.summary.dept');
  Route::get('/analytics/summary-dept/cashflow', [SummaryDeptController::class, 'cashflow'])->name('analytics-summary-dept-cashflow')->middleware('permission:analytics.summary.dept');
  Route::get('/analytics/summary-dept/detail', [DrilldownController::class, 'summaryDeptDetail'])->name('analytics-summary-dept-detail')->middleware('permission:analytics.summary.dept');
  Route::get('/analytics/coa-group-detail', [DrilldownController::class, 'coaGroupDetail'])->name('analytics.coa-group-detail');
  Route::get('/analytics/coa-detail', [DrilldownController::class, 'coaDetail'])->name('analytics.coa-detail');
  Route::get('/analytics/cashflow-group-detail', [DrilldownController::class, 'cashflowGroupDetail'])->name('analytics.cashflow-group-detail');
  Route::get('/analytics/difference-group-detail', [DrilldownController::class, 'differenceGroupDetail'])->name('analytics.difference-group-detail');
  Route::get('/', RkapDashboardController::class)->name('rkap-dashboard');
  Route::get('/my-profile/{tab?}', [ProfileController::class, 'show'])->name('my-profile');
  Route::put('/my-profile', [ProfileController::class, 'updateProfile'])->name('my-profile.update');
  Route::put('/my-profile/password', [ProfileController::class, 'updatePassword'])->name('my-profile.password');
  Route::get('/change-password', function () {
    return redirect()->route('my-profile', ['tab' => 'security']);
  })->name('change-password');

  Route::post('/logout', function () {
    \Illuminate\Support\Facades\Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect('/login');
  })->name('logout');

  Route::middleware(['role:admin'])->group(function () {
    // User management (split into separate routes)
    Route::get('/settings/user-management', [\App\Http\Controllers\Settings\UserManagementController::class, 'users'])->name('settings-user-management');
    Route::get('/settings/user-management/users', [\App\Http\Controllers\Settings\UserManagementController::class, 'users'])->name('settings-user-management-users');
    Route::post('/settings/user-management/users', [\App\Http\Controllers\Settings\UserManagementController::class, 'storeUser']);
    Route::put('/settings/user-management/users/{id}', [\App\Http\Controllers\Settings\UserManagementController::class, 'updateUser']);
    Route::delete('/settings/user-management/users/{id}', [\App\Http\Controllers\Settings\UserManagementController::class, 'destroyUser']);

    Route::get('/settings/user-management/roles', [\App\Http\Controllers\Settings\UserManagementController::class, 'roles'])->name('settings-user-management-roles');
    Route::post('/settings/user-management/roles', [\App\Http\Controllers\Settings\UserManagementController::class, 'storeRole']);
    Route::put('/settings/user-management/roles/{id}', [\App\Http\Controllers\Settings\UserManagementController::class, 'updateRole']);
    Route::delete('/settings/user-management/roles/{id}', [\App\Http\Controllers\Settings\UserManagementController::class, 'destroyRole']);

    Route::get('/settings/user-management/permissions', [\App\Http\Controllers\Settings\UserManagementController::class, 'permissions'])->name('settings-user-management-permissions');
    Route::post('/settings/user-management/permissions', [\App\Http\Controllers\Settings\UserManagementController::class, 'storePermission']);
    Route::put('/settings/user-management/permissions/{id}', [\App\Http\Controllers\Settings\UserManagementController::class, 'updatePermission']);
    Route::delete('/settings/user-management/permissions/{id}', [\App\Http\Controllers\Settings\UserManagementController::class, 'destroyPermission']);

    // Organization hierarchy (N-level dynamic + legacy 3-level routes)
    Route::get('/settings/organization', [\App\Http\Controllers\Settings\OrganizationController::class, 'units'])->name('settings-organization');
    Route::get('/settings/organization/units', [\App\Http\Controllers\Settings\OrganizationController::class, 'units'])->name('settings-organization-units');
    Route::post('/settings/organization/units', [\App\Http\Controllers\Settings\OrganizationController::class, 'storeUnit']);
    Route::put('/settings/organization/units/{id}', [\App\Http\Controllers\Settings\OrganizationController::class, 'updateUnit']);
    Route::patch('/settings/organization/units/{id}/toggle', [\App\Http\Controllers\Settings\OrganizationController::class, 'toggleUnit']);
    Route::delete('/settings/organization/units/{id}', [\App\Http\Controllers\Settings\OrganizationController::class, 'destroyUnit']);

    Route::get('/settings/organization/levels', [\App\Http\Controllers\Settings\OrganizationController::class, 'levels'])->name('settings-organization-levels');
    Route::post('/settings/organization/levels', [\App\Http\Controllers\Settings\OrganizationController::class, 'storeLevel']);
    Route::put('/settings/organization/levels/{id}', [\App\Http\Controllers\Settings\OrganizationController::class, 'updateLevel']);
    Route::delete('/settings/organization/levels/{id}', [\App\Http\Controllers\Settings\OrganizationController::class, 'destroyLevel']);

    Route::get('/settings/organization/directorates', [\App\Http\Controllers\Settings\OrganizationController::class, 'directorates'])->name('settings-organization-directorates');
    Route::post('/settings/organization/directorates', [\App\Http\Controllers\Settings\OrganizationController::class, 'storeDirectorate']);
    Route::put('/settings/organization/directorates/{id}', [\App\Http\Controllers\Settings\OrganizationController::class, 'updateDirectorate']);
    Route::patch('/settings/organization/directorates/{id}/toggle', [\App\Http\Controllers\Settings\OrganizationController::class, 'toggleDirectorate']);
    Route::delete('/settings/organization/directorates/{id}', [\App\Http\Controllers\Settings\OrganizationController::class, 'destroyDirectorate']);

    Route::get('/settings/organization/departments', [\App\Http\Controllers\Settings\OrganizationController::class, 'departments'])->name('settings-organization-departments');
    Route::post('/settings/organization/departments', [\App\Http\Controllers\Settings\OrganizationController::class, 'storeDepartment']);
    Route::put('/settings/organization/departments/{id}', [\App\Http\Controllers\Settings\OrganizationController::class, 'updateDepartment']);
    Route::delete('/settings/organization/departments/{id}', [\App\Http\Controllers\Settings\OrganizationController::class, 'destroyDepartment']);

    Route::get('/settings/organization/bureaus', [\App\Http\Controllers\Settings\OrganizationController::class, 'bureaus'])->name('settings-organization-bureaus');
    Route::post('/settings/organization/bureaus', [\App\Http\Controllers\Settings\OrganizationController::class, 'storeBureau']);
    Route::put('/settings/organization/bureaus/{id}', [\App\Http\Controllers\Settings\OrganizationController::class, 'updateBureau']);
    Route::delete('/settings/organization/bureaus/{id}', [\App\Http\Controllers\Settings\OrganizationController::class, 'destroyBureau']);

    Route::put('/settings/organization/labels', [\App\Http\Controllers\Settings\OrganizationController::class, 'updateLabels']);
    Route::delete('/settings/organization/labels', [\App\Http\Controllers\Settings\OrganizationController::class, 'resetLabels']);

    // Satuans
    Route::get('/settings/satuans', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'satuans'])
      ->name('settings-satuans')
      ->middleware('permission:settings.satuan.manage');
    Route::post('/settings/satuans', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'storeSatuan'])
      ->middleware('permission:settings.satuan.manage');
    Route::put('/settings/satuans/{id}', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'updateSatuan'])
      ->middleware('permission:settings.satuan.manage');
    Route::delete('/settings/satuans/{id}', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'destroySatuan'])
      ->middleware('permission:settings.satuan.manage');

    // Data migration
    Route::get('/settings/data-migration-upload', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'dataMigration'])
      ->name('settings-data-migration-upload')
      ->middleware('permission:settings.show');
    Route::post('/settings/data-migration-upload', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'importDataMigration'])
      ->middleware('permission:settings.show');

    // Brand settings
    Route::get('/settings/brand', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'brand'])
      ->name('settings-brand')
      ->middleware('permission:settings.show');
    Route::post('/settings/brand/details', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'updateBrandDetails'])
      ->middleware('permission:settings.show');
    Route::post('/settings/brand/logo/{type}', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'uploadBrandLogo'])
      ->middleware('permission:settings.show');
    Route::delete('/settings/brand/logo/{type}', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'resetBrandLogo'])
      ->middleware('permission:settings.show');
    Route::post('/settings/brand/reset-all', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'resetAllBrand'])
      ->middleware('permission:settings.show');

    // Google Workspace SSO settings
    Route::get('/settings/sso', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'sso'])
      ->name('settings-sso')
      ->middleware('permission:settings.show');
    Route::put('/settings/sso/google', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'updateSso'])
      ->middleware('permission:settings.show');
    Route::delete('/settings/sso/google', [\App\Http\Controllers\Settings\SystemSettingsController::class, 'resetSso'])
      ->middleware('permission:settings.show');
  });

  // Report Groups
  Route::middleware('permission:settings.reportgroup.manage')->group(function () {
    Route::get('/settings/report-groups', [\App\Http\Controllers\Settings\ReportConfigController::class, 'reportGroups'])->name('settings-report-groups');
    Route::post('/settings/report-groups', [\App\Http\Controllers\Settings\ReportConfigController::class, 'storeReportGroup']);
    Route::put('/settings/report-groups/{id}', [\App\Http\Controllers\Settings\ReportConfigController::class, 'updateReportGroup']);
    Route::delete('/settings/report-groups/{id}', [\App\Http\Controllers\Settings\ReportConfigController::class, 'destroyReportGroup']);
    Route::post('/settings/report-groups/map-coa-groups', [\App\Http\Controllers\Settings\ReportConfigController::class, 'mapReportCoaGroups']);
    Route::post('/settings/report-groups/map-cashflow-groups', [\App\Http\Controllers\Settings\ReportConfigController::class, 'mapReportCashflowGroups']);
  });

  // Cashflow Groups
  Route::middleware('permission:settings.cashflowgroup.manage')->group(function () {
    Route::get('/settings/cashflow-groups', [\App\Http\Controllers\Settings\ReportConfigController::class, 'cashflowGroups'])->name('settings-cashflow-groups');
    Route::post('/settings/cashflow-groups', [\App\Http\Controllers\Settings\ReportConfigController::class, 'storeCashflowGroup']);
    Route::put('/settings/cashflow-groups/{id}', [\App\Http\Controllers\Settings\ReportConfigController::class, 'updateCashflowGroup']);
    Route::delete('/settings/cashflow-groups/{id}', [\App\Http\Controllers\Settings\ReportConfigController::class, 'destroyCashflowGroup']);
    Route::post('/settings/cashflow-groups/map', [\App\Http\Controllers\Settings\ReportConfigController::class, 'mapCoasToCashflowGroup']);
  });

  // Difference Groups
  Route::middleware('permission:settings.differencegroup.manage')->group(function () {
    Route::get('/settings/difference-groups', [\App\Http\Controllers\Settings\ReportConfigController::class, 'differenceGroups'])->name('settings-difference-groups');
    Route::post('/settings/difference-groups', [\App\Http\Controllers\Settings\ReportConfigController::class, 'storeDifferenceGroup']);
    Route::put('/settings/difference-groups/{id}', [\App\Http\Controllers\Settings\ReportConfigController::class, 'updateDifferenceGroup']);
    Route::delete('/settings/difference-groups/{id}', [\App\Http\Controllers\Settings\ReportConfigController::class, 'destroyDifferenceGroup']);
    Route::put('/settings/difference-groups/coa/{coaId}', [\App\Http\Controllers\Settings\ReportConfigController::class, 'syncCoaDifferenceGroups']);
    Route::post('/settings/difference-groups/bulk-map', [\App\Http\Controllers\Settings\ReportConfigController::class, 'bulkMapDifferenceGroups']);
  });

  // CDS Groups
  Route::middleware('permission:settings.cdsgroup.manage')->group(function () {
    Route::get('/settings/cds-groups', [\App\Http\Controllers\Settings\ReportConfigController::class, 'cdsGroups'])->name('settings-cds-groups');
    Route::post('/settings/cds-groups', [\App\Http\Controllers\Settings\ReportConfigController::class, 'storeCdsGroup']);
    Route::put('/settings/cds-groups/{id}', [\App\Http\Controllers\Settings\ReportConfigController::class, 'updateCdsGroup']);
    Route::delete('/settings/cds-groups/{id}', [\App\Http\Controllers\Settings\ReportConfigController::class, 'destroyCdsGroup']);
    Route::put('/settings/cds-groups/{id}/mapping', [\App\Http\Controllers\Settings\ReportConfigController::class, 'saveCdsMapping']);
  });

  // RKAP routes (Inertia + React 19)
  Route::prefix('rkap')->group(function () {
    Route::get('/dashboard-rkap', RkapDashboardController::class)->name('dashboard-rkap');

    Route::get('/periods', [RkapPeriodController::class, 'index'])
      ->middleware('permission:rkap.manage.period')
      ->name('rkap-periods');
    Route::post('/periods', [RkapPeriodController::class, 'store'])
      ->middleware('permission:rkap.manage.period')
      ->name('rkap-periods.store');
    Route::patch('/periods/{id}/status', [RkapPeriodController::class, 'updateStatus'])
      ->middleware('permission:rkap.manage.period')
      ->name('rkap-periods.status');
    Route::delete('/periods/{id}', [RkapPeriodController::class, 'destroy'])
      ->middleware('permission:rkap.manage.period')
      ->name('rkap-periods.destroy');
    Route::post('/periods/bulk-duplicate', [RkapPeriodController::class, 'bulkDuplicate'])
      ->middleware('permission:rkap.manage.period')
      ->name('rkap-periods.bulk-duplicate');

    Route::get('/closing-periods', [RkapPeriodController::class, 'closingIndex'])
      ->middleware('permission:rkap.closing.manage')
      ->name('rkap-closing-periods');
    Route::put('/closing-periods', [RkapPeriodController::class, 'closingSave'])
      ->middleware('permission:rkap.closing.manage')
      ->name('rkap-closing-periods.save');

    Route::get('/submissions', [RkapSubmissionController::class, 'index'])->name('rkap-submissions');
    Route::post('/submissions/save-draft', [RkapSubmissionController::class, 'saveDraft'])->name('rkap-submissions-save-draft');
    Route::post('/submissions/submit', [RkapSubmissionController::class, 'submitForReview'])->name('rkap-submissions-submit');
    Route::post('/submissions/upload-file', [RkapSubmissionController::class, 'uploadFile'])->name('rkap-submissions-upload-file');
    Route::post('/submissions/duplicate', [RkapSubmissionController::class, 'duplicate'])->name('rkap-submissions-duplicate');
    Route::get('/submissions/create/{periodId}', [RkapSubmissionController::class, 'create'])->name('rkap-submissions-create');
    Route::get('/submissions/bulk-upload/{periodId}', [RkapSubmissionController::class, 'bulkUpload'])->name('rkap-submissions-bulk-upload');
    Route::post('/submissions/bulk-upload/{periodId}/parse', [RkapSubmissionController::class, 'bulkUploadParse'])->name('rkap-submissions-bulk-upload-parse');
    Route::post('/submissions/bulk-upload/{periodId}/save', [RkapSubmissionController::class, 'bulkUploadSave'])->name('rkap-submissions-bulk-upload-save');

    Route::get('/trend', [RkapTrendController::class, 'index'])->name('rkap-trend');
    Route::post('/trend/justification', [RkapTrendController::class, 'saveJustification'])->name('rkap-trend.justification');
    Route::get('/trend/export', [RkapTrendController::class, 'exportExcel'])->name('rkap-trend.export');

    Route::get('/requests', [RkapRequestController::class, 'index'])->name('rkap-requests');
    Route::post('/requests', [RkapRequestController::class, 'store'])->name('rkap-requests.store');
    Route::post('/requests/approve', [RkapRequestController::class, 'approve'])->name('rkap-requests.approve');
    Route::post('/requests/reject', [RkapRequestController::class, 'reject'])->name('rkap-requests.reject');

    Route::get('/submission-template/download', function () {
      $periodId = request('period_id') ? (int) request('period_id') : null;
      $bureauId = auth()->user()?->bureau_id;
      $filename = 'template_upload_rkap_' . now()->format('YmdHis') . '.xlsx';
      return \Maatwebsite\Excel\Facades\Excel::download(
        new \App\Exports\RkapSubmissionTemplateExport($periodId, $bureauId),
        $filename
      );
    })->name('rkap-submission-template-download');

    Route::get('/submissions/{id}/edit', [RkapSubmissionController::class, 'edit'])->name('rkap-submissions-edit');
    Route::get('/submissions/{id}/export', [RkapSubmissionController::class, 'exportExcel'])->name('rkap-submissions-export');
    Route::get('/submissions/{id}/review', [RkapReviewController::class, 'showReview'])->name('rkap-submissions-review');
    Route::get('/submissions/{id}/approval-review', [RkapReviewController::class, 'showApprovalReview'])->name('rkap-submissions-approval-review');
    Route::post('/submissions/{id}/approve', [RkapReviewController::class, 'approve'])->name('rkap-submissions-approve');
    Route::post('/submissions/{id}/request-revision', [RkapReviewController::class, 'requestRevision'])->name('rkap-submissions-request-revision');
    Route::post('/submissions/{id}/comments', [RkapReviewController::class, 'addComment'])->name('rkap-submissions-comments');
    Route::patch('/submissions/{id}/activities/{workPlanId}/status', [RkapReviewController::class, 'setActivityStatus'])->name('rkap-submissions-activity-status');
    Route::post('/submissions/{id}/activities/bulk-status', [RkapReviewController::class, 'bulkActivityStatus'])->name('rkap-submissions-activities-bulk-status');
    Route::post('/submissions/{id}/verificator-edit', [RkapReviewController::class, 'saveVerificatorEdit'])->name('rkap-submissions-verificator-edit');
    Route::delete('/submissions/{id}/verificator-work-plans/{workPlanId}', [RkapReviewController::class, 'deleteWorkPlan'])->name('rkap-submissions-verificator-workplan-delete');
    Route::delete('/submissions/{id}/verificator-budget-items/{budgetItemId}', [RkapReviewController::class, 'deleteBudgetItem'])->name('rkap-submissions-verificator-budgetitem-delete');
    Route::get('/submissions/{id}/versions', [RkapReviewController::class, 'versionHistory'])->name('rkap-submissions-versions');

    Route::get('/budget-transfers', [BudgetTransferController::class, 'index'])
      ->middleware('permission:rkap.transfer.view')
      ->name('rkap-budget-transfers');
    Route::get('/budget-transfers/create', [BudgetTransferController::class, 'create'])
      ->middleware('permission:rkap.transfer.create')
      ->name('rkap-budget-transfers-create');
    Route::post('/budget-transfers', [BudgetTransferController::class, 'store'])
      ->middleware('permission:rkap.transfer.create')
      ->name('rkap-budget-transfers.store');
    Route::get('/budget-transfers/{id}/review', [BudgetTransferController::class, 'review'])
      ->middleware('permission:rkap.transfer.view|rkap.transfer.review')
      ->name('rkap-budget-transfers-review');
    Route::post('/budget-transfers/{id}/approve', [BudgetTransferController::class, 'approve'])
      ->middleware('permission:rkap.transfer.view|rkap.transfer.review')
      ->name('rkap-budget-transfers.approve');
    Route::post('/budget-transfers/{id}/reject', [BudgetTransferController::class, 'reject'])
      ->middleware('permission:rkap.transfer.view|rkap.transfer.review')
      ->name('rkap-budget-transfers.reject');
    Route::post('/budget-transfers/{id}/cancel', [BudgetTransferController::class, 'cancel'])
      ->middleware('permission:rkap.transfer.view|rkap.transfer.create')
      ->name('rkap-budget-transfers.cancel');
    Route::delete('/budget-transfers/items/{itemId}', [BudgetTransferController::class, 'destroyZeroBudgetItem'])
      ->middleware('permission:rkap.transfer.view|rkap.transfer.review')
      ->name('rkap-budget-transfers.items.destroy');

    Route::get('/files/{fileId}/download', [App\Http\Controllers\RkapFileController::class, 'download'])->name('rkap-files.download');
    Route::get('/files/{fileId}/view', [App\Http\Controllers\RkapFileController::class, 'view'])->name('rkap-files.view');

    Route::get('/compilation', [RkapCompilationController::class, 'index'])
      ->middleware('permission:rkap.compilation.dept')
      ->name('rkap-submissions-compilation');
    Route::get('/compilation/export', [RkapCompilationController::class, 'exportExcel'])
      ->middleware('permission:rkap.compilation.dept')
      ->name('rkap-submissions-compilation-export');

    Route::get('/realization-upload', [RkapRealizationController::class, 'index'])
      ->middleware('permission:rkap.realization.upload')
      ->name('rkap-realization-upload');
    Route::post('/realization-upload/import', [RkapRealizationController::class, 'import'])
      ->middleware('permission:rkap.realization.upload')
      ->name('rkap-realization-upload.import');
    Route::post('/realization-upload/mass-update', [RkapRealizationController::class, 'massUpdate'])
      ->middleware('permission:rkap.realization.upload')
      ->name('rkap-realization-upload.mass-update');
    Route::delete('/realization-upload/{id}', [RkapRealizationController::class, 'destroy'])
      ->middleware('permission:rkap.realization.upload')
      ->name('rkap-realization-upload.destroy');
    Route::get('/realization-upload/export', [RkapRealizationController::class, 'exportExcel'])
      ->middleware('permission:rkap.realization.upload')
      ->name('rkap-realization-upload.export');

    Route::get('/projections', [RkapProjectionController::class, 'index'])
      ->middleware('permission:rkap.projection.view')
      ->name('rkap-projections');
    Route::post('/projections/{budgetItemId}/save', [RkapProjectionController::class, 'save'])
      ->middleware('permission:rkap.projection.input')
      ->name('rkap-projections.save');
    Route::get('/projections/export', [RkapProjectionController::class, 'exportExcel'])
      ->middleware('permission:rkap.projection.view')
      ->name('rkap-projections.export');
    Route::get('/projections/upload', [RkapProjectionController::class, 'upload'])
      ->middleware('permission:rkap.projection.input')
      ->name('rkap-projection-upload');
    Route::post('/projections/upload', [RkapProjectionController::class, 'import'])
      ->middleware('permission:rkap.projection.input')
      ->name('rkap-projection-upload.import');
    Route::get('/projections/{budgetItemId}/history', [RkapProjectionController::class, 'history'])
      ->middleware('permission:rkap.projection.view')
      ->name('rkap-projection-history');
    Route::get('/projection-template/download', function () {
      $periodId = request('period_id') ? (int) request('period_id') : null;
      $filename = 'template_upload_projection_' . now()->format('YmdHis') . '.xlsx';
      return \Maatwebsite\Excel\Facades\Excel::download(
        new \App\Exports\RkapProjectionTemplateExport($periodId),
        $filename
      );
    })
      ->middleware('permission:rkap.projection.input')
      ->name('rkap-projection-template-download');
    Route::get('/realization-template/download', function () {
      \Illuminate\Support\Facades\Log::info('Realization template route hit', [
        'period_id' => request('period_id'),
        'month' => request('month'),
      ]);
      $periodId = request('period_id') ? (int) request('period_id') : null;
      $month = request('month') ? (int) request('month') : null;

      if ($periodId) {
        $period = \App\Models\RkapPeriod::find($periodId);
        if (!$period || $period->year !== (int) date('Y') || $period->status !== 'finalized') {
          abort(403, 'Realisasi hanya dapat diunggah untuk periode RKAP tahun berjalan dengan status Finalized.');
        }
        if ($month && $period->isMonthClosed($month)) {
          abort(403, 'Batas waktu penginputan realisasi untuk bulan ini telah ditutup.');
        }
      }

      $filename = 'template_upload_realization_' . now()->format('YmdHis') . '.xlsx';
      return \Maatwebsite\Excel\Facades\Excel::download(
        new \App\Exports\RkapRealizationTemplateExport($periodId, $month),
        $filename
      );
    })
      ->middleware('permission:rkap.realization.upload')
      ->name('rkap-realization-template-download');

    Route::get('/realization-template/download-csv', function () {
      $periodId = request('period_id') ? (int) request('period_id') : null;
      $month = request('month') ? (int) request('month') : null;

      if ($periodId) {
        $period = \App\Models\RkapPeriod::find($periodId);
        if (!$period || $period->year !== (int) date('Y') || $period->status !== 'finalized') {
          abort(403, 'Realisasi hanya dapat diunggah untuk periode RKAP tahun berjalan dengan status Finalized.');
        }
        if ($month && $period->isMonthClosed($month)) {
          abort(403, 'Batas waktu penginputan realisasi untuk bulan ini telah ditutup.');
        }
      }

      $filename = 'template_upload_realization_' . now()->format('YmdHis') . '.csv';
      return \Maatwebsite\Excel\Facades\Excel::download(
        new \App\Exports\RkapRealizationTemplateExport($periodId, $month),
        $filename,
        \Maatwebsite\Excel\Excel::CSV
      );
    })
      ->middleware('permission:rkap.realization.upload')
      ->name('rkap-realization-template-download-csv');

    // Mass-update template: Admin only — Jan s.d. last closed month, pre-filled with existing data
    Route::get('/realization-mass-update-template/download', function () {
      $user = auth()->user();
      $isAdmin = $user && ($user->isAdmin() || $user->hasRole(['admin', 'administrator', 'superadmin']) || $user->can('rkap.closing.manage'));
      if (! $isAdmin) {
        abort(403, 'Fitur ini hanya tersedia untuk Administrator.');
      }

      $periodId = request('period_id') ? (int) request('period_id') : null;
      $lastClosedMonth = request('last_closed_month') ? (int) request('last_closed_month') : 1;

      if ($periodId) {
        $period = \App\Models\RkapPeriod::find($periodId);
        if (!$period || $period->year !== (int) date('Y') || $period->status !== 'finalized') {
          abort(403, 'Mass update realisasi hanya dapat dilakukan untuk periode RKAP tahun berjalan dengan status Finalized.');
        }
      }

      $year = $periodId ? (\App\Models\RkapPeriod::find($periodId)?->year ?? date('Y')) : date('Y');
      $filename = 'template_mass_update_realisasi_' . $year . '_' . now()->format('YmdHis') . '.xlsx';

      return \Maatwebsite\Excel\Facades\Excel::download(
        new \App\Exports\RkapRealizationMassUpdateTemplateExport($periodId, $lastClosedMonth),
        $filename
      );
    })
      ->middleware('permission:rkap.realization.upload')
      ->name('rkap-realization-mass-update-template-download');
  });

  // Master Data Group
  Route::prefix('master-data')->name('master-data.')->group(function () {
    Route::get('work-plans', [\App\Http\Controllers\MasterData\WorkPlanController::class, 'index'])->name('work-plans')->middleware('can:masterdata.workplan.view');
    Route::post('work-plans', [\App\Http\Controllers\MasterData\WorkPlanController::class, 'store'])->middleware('can:masterdata.workplan.manage');
    Route::put('work-plans/{id}', [\App\Http\Controllers\MasterData\WorkPlanController::class, 'update'])->middleware('can:masterdata.workplan.manage');
    Route::delete('work-plans/{id}', [\App\Http\Controllers\MasterData\WorkPlanController::class, 'destroy'])->middleware('can:masterdata.workplan.manage');
    Route::post('work-plans/import', [\App\Http\Controllers\MasterData\WorkPlanController::class, 'import'])->middleware('can:masterdata.workplan.manage');

    Route::get('activities', [\App\Http\Controllers\MasterData\ActivityController::class, 'index'])->name('activities')->middleware('can:masterdata.activity.view');
    Route::post('activities', [\App\Http\Controllers\MasterData\ActivityController::class, 'store'])->middleware('can:masterdata.activity.manage');
    Route::put('activities/{id}', [\App\Http\Controllers\MasterData\ActivityController::class, 'update'])->middleware('can:masterdata.activity.manage');
    Route::delete('activities/{id}', [\App\Http\Controllers\MasterData\ActivityController::class, 'destroy'])->middleware('can:masterdata.activity.manage');
    Route::put('activities/{id}/coas', [\App\Http\Controllers\MasterData\ActivityController::class, 'syncCoas'])->middleware('can:masterdata.activity.manage');
    Route::post('activities/import', [\App\Http\Controllers\MasterData\ActivityController::class, 'import'])->middleware('can:masterdata.activity.manage');

    Route::get('coas', [\App\Http\Controllers\MasterData\CoaController::class, 'index'])->name('coa.coas')->middleware('can:masterdata.coa.manage');
    Route::post('coas', [\App\Http\Controllers\MasterData\CoaController::class, 'store'])->middleware('can:masterdata.coa.manage');
    Route::put('coas/{id}', [\App\Http\Controllers\MasterData\CoaController::class, 'update'])->middleware('can:masterdata.coa.manage');
    Route::delete('coas/{id}', [\App\Http\Controllers\MasterData\CoaController::class, 'destroy'])->middleware('can:masterdata.coa.manage');
    Route::post('coas/import', [\App\Http\Controllers\MasterData\CoaController::class, 'import'])->middleware('can:masterdata.coa.manage');

    Route::get('coa-groups', [\App\Http\Controllers\MasterData\CoaController::class, 'groupsIndex'])->name('coa.coa-groups')->middleware('can:masterdata.coagroup.manage');
    Route::post('coa-groups', [\App\Http\Controllers\MasterData\CoaController::class, 'storeGroup'])->middleware('can:masterdata.coagroup.manage');
    Route::put('coa-groups/{id}', [\App\Http\Controllers\MasterData\CoaController::class, 'updateGroup'])->middleware('can:masterdata.coagroup.manage');
    Route::delete('coa-groups/{id}', [\App\Http\Controllers\MasterData\CoaController::class, 'destroyGroup'])->middleware('can:masterdata.coagroup.manage');
    Route::post('coa-groups/map', [\App\Http\Controllers\MasterData\CoaController::class, 'mapCoasToGroup'])->middleware('can:masterdata.coagroup.manage');

    Route::get('coa-profit-loss-mapping', [\App\Http\Controllers\MasterData\CoaController::class, 'profitLossIndex'])->name('coa-profit-loss-mapping')->middleware('can:masterdata.coaprofitloss.manage');
    Route::patch('coa-profit-loss-mapping/{coaId}', [\App\Http\Controllers\MasterData\CoaController::class, 'updateProfitLoss'])->middleware('can:masterdata.coaprofitloss.manage');
    Route::post('coa-profit-loss-mapping/bulk', [\App\Http\Controllers\MasterData\CoaController::class, 'bulkUpdateProfitLoss'])->middleware('can:masterdata.coaprofitloss.manage');

    Route::get('activity-coa-mapping', [\App\Http\Controllers\MasterData\ActivityController::class, 'mappingIndex'])->name('coa.activity-coa-mapping')->middleware('can:masterdata.activity.manage');
    Route::post('activity-coa-mapping/{id}/attach', [\App\Http\Controllers\MasterData\ActivityController::class, 'attachCoas'])->middleware('can:masterdata.activity.manage');
    Route::delete('activity-coa-mapping/{id}/detach/{coaId}', [\App\Http\Controllers\MasterData\ActivityController::class, 'detachCoa'])->middleware('can:masterdata.activity.manage');
    Route::post('activity-coa-mapping/import', [\App\Http\Controllers\MasterData\ActivityController::class, 'importMapping'])->middleware('can:masterdata.activity.manage');
  });

  // Template downloads
  Route::get('templates/download/workplan', function () {
    return response()->download(
      public_path('templates/workplan_template.xlsx'),
      'workplan_template.xlsx'
    );
  })->name('download-workplan-template')->middleware('can:masterdata.workplan.manage');

  Route::get('templates/download/activity', function () {
    return response()->download(
      public_path('templates/activity_template.xlsx'),
      'activity_template.xlsx'
    );
  })->name('download-activity-template')->middleware('can:masterdata.activity.manage');

  Route::get('templates/download/coa', function () {
    return response()->download(
      public_path('templates/coa_template.xlsx'),
      'coa_template.xlsx'
    );
  })->name('download-coa-template')->middleware('can:masterdata.coa.manage');

  Route::get('templates/download/activity-coa-mapping', function () {
    return response()->download(
      public_path('templates/activity_coa_mapping_template.xlsx'),
      'activity_coa_mapping_template.xlsx'
    );
  })->name('download-activity-coa-mapping-template')->middleware('can:masterdata.activity.manage');
});


// authentication (Inertia + React 19)
Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->name('login.store');
Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');

// Cached i18n dictionary endpoint for React frontend
Route::get('/i18n/{locale}.json', I18nController::class)
    ->where('locale', 'id|en')
    ->name('i18n.dictionary');

// Language switcher route
Route::get('/lang/{locale}', function ($locale) {
    if (in_array($locale, ['id', 'en'])) {
        session(['locale' => $locale]);
    }
    return redirect()->back();
})->name('lang.switch');
