<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('formulation_versions', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')->nullable()->after('approved_at');
            $table->unsignedBigInteger('branch_id')->nullable()->after('company_id');
            $table->unsignedBigInteger('updated_by')->nullable()->after('branch_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('formulation_versions', function (Blueprint $table) {
            $table->dropColumn(['company_id', 'branch_id', 'updated_by']);
        });
    }
};
