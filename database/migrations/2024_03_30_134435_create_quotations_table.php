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
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('quotation_code')->unique();
            $table->integer('quotation_for')->default(0)->comment('1: finished goods, 1: material');
            $table->string('generation_type')->default('manual');
            $table->integer('receipt_delivery_due_days')->default(1);
            $table->integer('delivery_due_in_days')->default(1);
            $table->date('delivery_due_date')->nullable();
            $table->unsignedBigInteger('salesman_id')->nullable();
            $table->boolean('skip_delivery_note')->default(false);
            $table->boolean('print_as_performa')->nullable()->default(false);
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('contact_person_id')->nullable();
            $table->double('discount_amount')->nullable();
            $table->text('terms_conditions')->nullable();
            $table->string('status')->default(\App\Enums\StatusEnum::Pending->value);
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
        Schema::dropIfExists('quotations');
    }
};
