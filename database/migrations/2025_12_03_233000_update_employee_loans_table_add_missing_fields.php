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
        Schema::table('employee_loans', function (Blueprint $table) {
            if (!Schema::hasColumn('employee_loans', 'paying_method')) {
                $table->string('paying_method')->nullable()->after('amount');
            }
            if (!Schema::hasColumn('employee_loans', 'description')) {
                $table->text('description')->nullable()->after('paying_method');
            }
            if (!Schema::hasColumn('employee_loans', 'deadline')) {
                $table->date('deadline')->nullable()->after('installment_count');
            }
            
            // Make installment fields nullable
            $table->double('installment')->nullable()->change();
            $table->integer('installment_count')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employee_loans', function (Blueprint $table) {
            if (Schema::hasColumn('employee_loans', 'paying_method')) {
                $table->dropColumn('paying_method');
            }
            if (Schema::hasColumn('employee_loans', 'description')) {
                $table->dropColumn('description');
            }
            if (Schema::hasColumn('employee_loans', 'deadline')) {
                $table->dropColumn('deadline');
            }
            
            // Reverting nullable change is risky if nulls exist, so we skip that or handle with care.
            // Ideally we would set them back to not null but that requires data cleanup.
        });
    }
};
