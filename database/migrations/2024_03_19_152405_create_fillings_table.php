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
        Schema::create('fillings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('generation_type')->default('manual');
            $table->string('filling_code')->unique();
            $table->string('filling_date')->nullable();
            $table->string('filling_time')->nullable();
            $table->double('filling_quantity')->default(0);
            $table->unsignedBigInteger('filling_shift_id')->nullable();
//            $table->foreignId('production_id')->nullable()->constrained('productions')->cascadeOnDelete();
            $table->foreignId('product_assembly_id')->nullable()->constrained('product_assemblies')->cascadeOnDelete();
            $table->string('batch_usage_order')->default('first-in-first-out');
            $table->boolean('has_wastage')->default(0);
            $table->boolean('is_active')->default(0);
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
        Schema::dropIfExists('fillings');
    }
};
