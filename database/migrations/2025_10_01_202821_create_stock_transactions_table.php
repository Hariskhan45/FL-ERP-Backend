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
        Schema::create('stock_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_id')->constrained('productions')->onDelete('cascade');
            $table->foreignId('stage_id')->constrained('pipeline_stages')->onDelete('cascade');
            $table->enum('stock_type', ['raw_material', 'produced_good', 'finished_good']);
            $table->foreignId('product_id')->constrained('raw_products')->onDelete('cascade');
            $table->decimal('quantity_change', 15, 3); // Can be positive or negative
            $table->date('transaction_date');
            $table->text('narration')->nullable();
            $table->timestamps();

            // Index for performance
            $table->index(['production_id', 'stage_id']);
            $table->index(['stock_type', 'product_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_transactions');
    }
};
