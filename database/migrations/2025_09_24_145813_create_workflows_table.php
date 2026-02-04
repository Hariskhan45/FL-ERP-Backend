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
        Schema::create('workflows', function (Blueprint $table) {
            $table->id();
            $table->string('source_id'); // Will contain production_id
            $table->string('source_type')->default('production'); // Will be "production"
            $table->unsignedBigInteger('pipeline_stage_id');
            $table->string('status'); // Current status
            $table->unsignedBigInteger('assigned_to_id');
            $table->unsignedBigInteger('completed_by_id')->nullable();
            $table->integer('percentage_progress')->default(0)->comment('0-100');
            $table->boolean('is_quality_checked_completed')->default(false);
            $table->text('operator_note')->nullable();
            $table->timestamps();

            // Foreign key constraints
            $table->foreign('pipeline_stage_id')
                  ->references('id')
                  ->on('pipeline_stages')
                  ->onDelete('cascade');
                  
            $table->foreign('assigned_to_id')
                  ->references('id')
                  ->on('users')
                  ->onDelete('cascade');
                  
            $table->foreign('completed_by_id')
                  ->references('id')
                  ->on('users')
                  ->onDelete('set null');

            // Add indexes for better query performance
            $table->index(['source_id', 'source_type']);
            $table->index('pipeline_stage_id');
            $table->index('assigned_to_id');
            $table->index('completed_by_id');
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workflows');
    }
};
