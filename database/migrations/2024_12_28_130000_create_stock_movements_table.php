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
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('raw_product_id')->constrained('raw_products')->onDelete('cascade');
            $table->enum('movement_type', ['in', 'out'])->comment('in for receiving stock, out for consuming stock');
            $table->decimal('quantity', 10, 2);
            $table->string('reference_type', 50)->comment('grn, production, sale, filling, etc.');
            $table->unsignedBigInteger('reference_id')->comment('ID of the related record');
            $table->text('notes')->nullable();
            $table->timestamp('movement_date')->default(now());
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            
            // Add indexes for better performance
            $table->index(['raw_product_id', 'movement_type']);
            $table->index(['reference_type', 'reference_id']);
            $table->index('movement_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
}; 