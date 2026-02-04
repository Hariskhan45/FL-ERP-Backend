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
        Schema::create('filling_segregation_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('filling_id')->constrained('fillings')->cascadeOnDelete()->cascadeOnUpdate();
            $table->unsignedBigInteger('filling_calculation_id')->nullable();
            $table->unsignedBigInteger('product_assembly_id')->nullable();
            $table->unsignedBigInteger('production_id')->nullable();
            $table->string('batch_number')->nullable();
            $table->unsignedBigInteger('raw_product_id')->nullable();
            $table->double('quantity')->default(0);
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
        Schema::dropIfExists('filling_segregation_details');
    }
};
