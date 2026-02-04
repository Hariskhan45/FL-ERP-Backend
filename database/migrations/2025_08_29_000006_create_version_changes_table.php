<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('version_changes', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->unsignedBigInteger('from_version_id');
            $table->unsignedBigInteger('to_version_id');

            $table->enum('change_type', [
                'ingredient_added',
                'ingredient_removed',
                'ingredient_modified',
                'cost_modified'
            ]);

            $table->unsignedBigInteger('material_id')->nullable();

            $table->decimal('old_quantity', 12, 4)->nullable();
            $table->decimal('new_quantity', 12, 4)->nullable();
            $table->string('old_unit', 20)->nullable();
            $table->string('new_unit', 20)->nullable();

            // Cost deltas (your note: "here make cost column as well")
            $table->decimal('old_unit_cost', 12, 4)->nullable();
            $table->decimal('new_unit_cost', 12, 4)->nullable();
            $table->decimal('old_line_cost', 14, 4)->nullable();
            $table->decimal('new_line_cost', 14, 4)->nullable();

            $table->text('change_description')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->foreign('from_version_id')->references('id')->on('formulation_versions')->cascadeOnDelete();
            $table->foreign('to_version_id')->references('id')->on('formulation_versions')->cascadeOnDelete();
            $table->foreign('material_id')->references('id')->on('raw_products')->cascadeOnDelete();

            $table->index(['from_version_id', 'to_version_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('version_changes');
    }
};
