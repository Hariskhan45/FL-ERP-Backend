<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('filling_calculations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('product_assembly_id')->nullable();
            $table->unsignedBigInteger('production_id')->nullable();
            $table->string('batch_number')->nullable();
            $table->foreignId('filling_id')->constrained('fillings')->cascadeOnDelete();
            $table->foreignId('raw_product_id')->constrained('raw_products')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->double('unit_price')->default(0);
            $table->double('retail_price')->default(0);
            $table->double('quantity')->default(0);
            $table->double('capacity')->default(0);
            $table->double('filling_quantity')->default(0);
            $table->double('required_quantity')->default(0);
            $table->double('total_cost')->default(0);
            $table->boolean('has_segregation')->default(false);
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
        Schema::dropIfExists('filling_calculations');
    }
};
