<?php

use App\Enums\StatusEnum;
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
        Schema::create('productions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('generation_type')->default('manual');
            $table->string('batch_number')->unique();
            $table->integer('no_of_quantity')->default(0);
            $table->foreignId('product_assembly_id')->constrained('product_assemblies')->cascadeOnDelete();
            $table->string('lab_reference')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('status')->default(StatusEnum::Partial->value);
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
        Schema::dropIfExists('productions');
    }
};
