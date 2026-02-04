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
        Schema::create('pipeline_stage_transitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pipeline_id')->constrained('pipelines')->onDelete('cascade');
            $table->foreignId('from_stage_id')->constrained('pipeline_stages')->onDelete('cascade');
            $table->foreignId('to_stage_id')->constrained('pipeline_stages')->onDelete('cascade');
            $table->boolean('is_allowed')->default(true);
            $table->timestamps();
            
            // Ensure unique transitions per pipeline
            $table->unique(['pipeline_id', 'from_stage_id', 'to_stage_id'], 'unique_transition');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pipeline_stage_transitions');
    }
};
