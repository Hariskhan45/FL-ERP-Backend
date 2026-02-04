<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('version_costs', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->unsignedBigInteger('formulation_id');  // add formula id as requested
            $table->unsignedBigInteger('version_id');

            $table->decimal('material_cost', 12, 4)->default(0);
            $table->decimal('labor_cost', 12, 4)->default(0);
            $table->decimal('overhead_cost', 12, 4)->default(0);
            $table->decimal('total_cost', 12, 4)->default(0);

            $table->decimal('cost_per_unit', 12, 4)->nullable();
            $table->decimal('cost_per_kg', 12, 4)->nullable();
            $table->decimal('batch_size', 12, 4)->default(100);
            $table->timestamp('calculated_at')->nullable();
            $table->string('currency', 3)->default('USD');

            $table->timestamps();

            $table->foreign('formulation_id')->references('id')->on('formulations')->cascadeOnDelete();
            $table->foreign('version_id')->references('id')->on('formulation_versions')->cascadeOnDelete();

            $table->unique('version_id', 'unique_version_cost');
            $table->index(['formulation_id', 'version_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('version_costs');
    }
};