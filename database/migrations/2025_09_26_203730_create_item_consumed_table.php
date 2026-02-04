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
        Schema::create('item_consumed', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_id')->constrained('productions')->onDelete('cascade');
            $table->foreignId('material_id')->constrained('raw_products')->onDelete('cascade');
            $table->foreignId('stage_id')->constrained('pipeline_stages')->onDelete('cascade');
            $table->foreignId('consumed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->decimal('consumed_quantity', 10, 4);
            $table->string('unit', 50);
            $table->boolean('is_formula_item')->default(true);
            $table->timestamp('consumed_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            // Indexes
            $table->index(['production_id', 'stage_id']);
            $table->index('material_id');
            $table->index('consumed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_consumed');
    }
};
