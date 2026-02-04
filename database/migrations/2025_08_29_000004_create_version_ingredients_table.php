<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('version_ingredients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('lab_reference')->nullable();
            $table->foreignId('formulation_id')->constrained('formulations')->cascadeOnDelete();
            $table->foreignId('version_id')->constrained('formulation_versions')->cascadeOnDelete();
            $table->foreignId('raw_product_id')->constrained('raw_products')->cascadeOnDelete();
            $table->double('quantity')->nullable();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('subunit_id')->nullable()->constrained('units')->onDelete('set null');
            $table->decimal('percentage', 8, 4)->nullable()->comment('Calculated percentage, disabled input in frontend');
            $table->double('cost')->nullable();
            $table->double('total')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }
    
    public function down(): void
    {
        Schema::dropIfExists('version_ingredients');
    }
};