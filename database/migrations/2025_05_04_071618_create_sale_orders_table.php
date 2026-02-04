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
        Schema::create('sale_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('sale_order_code')->nullable();
            $table->integer('order_for')->nullable()->comment('1=finish goods, 2=raw material, 3=miscellaneous');
            $table->string('po_number')->nullable();
            $table->date('order_date')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('contact_person_id')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_phone')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_trn')->nullable();
            $table->string('customer_address')->nullable();
            $table->enum('customer_type', ["walk-in", "existing"]);
            $table->unsignedBigInteger('salesperson_id')->nullable();
            $table->unsignedBigInteger('quotation_id')->nullable();
            $table->unsignedBigInteger('sale_invoice_id')->nullable();
            $table->json('batch_numbers')->nullable();
            $table->text('terms_conditions')->nullable();
            $table->string('status')->default(StatusEnum::Pending->value);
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
        Schema::dropIfExists('sale_orders');
    }
};
