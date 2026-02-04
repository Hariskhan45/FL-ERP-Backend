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
        Schema::create('work_rosters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('name')->nullable(); // Name of the roster
            $table->date('date'); // Date of the roster
            $table->time('start_time'); // Shift start time
            $table->time('end_time'); // Shift end time
            $table->unsignedBigInteger('working_shift_id'); // Working shift id
            $table->boolean('is_holiday')->default(false); // Mark if it's a holiday
            $table->text('notes')->nullable(); // Additional notes if needed
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_rosters');
    }
};
