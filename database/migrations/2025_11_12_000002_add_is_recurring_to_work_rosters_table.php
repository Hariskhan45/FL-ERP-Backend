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
        Schema::table('work_rosters', function (Blueprint $table) {
            $table->boolean('is_recurring')->default(false)->after('is_holiday');
            $table->index(['is_recurring', 'working_shift_id'], 'idx_recurring_shift');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('work_rosters', function (Blueprint $table) {
            $table->dropIndex('idx_recurring_shift');
            $table->dropColumn('is_recurring');
        });
    }
};