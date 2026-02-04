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
        Schema::create('production_stage_consumptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_id')
                ->constrained('productions')
                ->cascadeOnDelete();
            $table->foreignId('stage_id')
                ->constrained('pipeline_stages')
                ->cascadeOnDelete();
            $table->foreignId('pipeline_id')
                ->constrained('pipelines')
                ->cascadeOnDelete();
            $table->foreignId('material_id')
                ->constrained('raw_products')
                ->cascadeOnDelete();
            $table->decimal('quantity', 10, 2);
            $table->string('unit')->default('kg');
            $table->boolean('is_consumed')->default(false);
            $table->timestamp('consumed_at')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            // Unique constraint to prevent duplicate entries for same production + stage + material
            $table->unique(['production_id', 'stage_id', 'material_id'], 'unique_production_stage_material');

            // Indexes for fast queries
            $table->index('production_id');
            $table->index('stage_id');
            $table->index(['production_id', 'stage_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('production_stage_consumptions');
    }
};
