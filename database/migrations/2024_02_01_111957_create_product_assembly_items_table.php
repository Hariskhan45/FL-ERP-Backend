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
        Schema::create('product_assembly_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('lab_reference');
            $table->foreignId('product_assembly_id')->constrained('product_assemblies')->cascadeOnDelete();
            $table->foreignId('raw_product_id')->constrained('raw_products')->cascadeOnDelete();
            $table->double('quantity')->nullable();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->double('cost')->nullable();
            $table->double('total')->nullable();
            $table->boolean('is_active')->default(true);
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
        Schema::dropIfExists('product_assembly_items');
    }
};
