<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rkap_budget_item_realizations', function (Blueprint $table) {
            $table->index(['rkap_period_id', 'rkap_budget_item_id'], 'idx_realizations_period_item');
        });

        Schema::table('rkap_budget_item_projections', function (Blueprint $table) {
            $table->index(['rkap_period_id', 'rkap_budget_item_id'], 'idx_projections_period_item');
        });

        Schema::table('rkap_budget_item_projection_cash_outs', function (Blueprint $table) {
            $table->index(['rkap_period_id', 'rkap_budget_item_id'], 'idx_proj_cashouts_period_item');
        });

        Schema::table('coas', function (Blueprint $table) {
            $table->index(['cashflow_group_id', 'deleted_at'], 'idx_coas_cashflow_deleted');
            $table->index(['code', 'deleted_at'], 'idx_coas_code_deleted');
        });
    }

    public function down(): void
    {
        Schema::table('coas', function (Blueprint $table) {
            $table->dropIndex('idx_coas_code_deleted');
            $table->dropIndex('idx_coas_cashflow_deleted');
        });

        Schema::table('rkap_budget_item_projection_cash_outs', function (Blueprint $table) {
            $table->dropIndex('idx_proj_cashouts_period_item');
        });

        Schema::table('rkap_budget_item_projections', function (Blueprint $table) {
            $table->dropIndex('idx_projections_period_item');
        });

        Schema::table('rkap_budget_item_realizations', function (Blueprint $table) {
            $table->dropIndex('idx_realizations_period_item');
        });
    }
};
