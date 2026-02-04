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
        Schema::table('version_changes', function (Blueprint $table) {
            $table->softDeletes();
            $table->unsignedBigInteger('company_id')->nullable()->after('change_description');
            $table->unsignedBigInteger('branch_id')->nullable()->after('company_id');
            $table->unsignedBigInteger('created_by')->nullable()->after('branch_id');
            $table->unsignedBigInteger('updated_by')->nullable()->after('created_by');
            $table->timestamp('updated_at')->nullable()->after('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('version_changes', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['company_id', 'branch_id', 'created_by', 'updated_by', 'updated_at']);
        });
    }
};