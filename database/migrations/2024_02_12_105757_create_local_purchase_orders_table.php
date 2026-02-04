<?php

use App\Enums\GenerationTypeEnum;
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
        Schema::create('local_purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('lpo_number')->nullable();
            $table->foreignId('vendor_id')->constrained();
            $table->text('description')->nullable();
            $table->string('type');
            $table->string('generation_type')->default(GenerationTypeEnum::MANUAL);
            $table->foreignId('department_id')->nullable()->constrained();
            $table->foreignId('designation_id')->nullable()->constrained();
            $table->string('internal_document_number')->nullable();
            $table->foreignId('vendor_representative_id')->constrained();
            $table->unsignedBigInteger('vehicle_id')->nullable();
            $table->integer('delivery_due_in_days')->nullable();
            $table->date('delivery_due_date')->nullable();
            $table->text('term_and_conditions')->nullable();
            $table->integer('payment_terms_in_days')->nullable();
            $table->foreignId('currency_id')->constrained();
            $table->string('status')->default(StatusEnum::Draft);
            $table->text('terms_conditions')->nullable();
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
        Schema::dropIfExists('local_purchase_orders');
    }
};
