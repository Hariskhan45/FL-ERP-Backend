<?php

use App\Enums\StatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sale_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('sale_invoice_code')->unique();
            $table->integer('invoice_for')->nullable()->comment('1=finish goods, 2=raw material');
//            $table->foreignId('quotation_id')->nullable()->constrained('quotations');
//            $table->string('delivery_note_ids')->nullable();
            $table->date('invoice_date')->nullable();
            $table->boolean('is_credit_invoice')->nullable()->default(false);
            $table->string('po_number')->nullable();
            $table->string('payment_reference')->nullable();
            $table->string('due_date')->nullable();
            $table->integer('payment_terms')->nullable();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('contact_person_id');
            $table->unsignedBigInteger('salesman_id');
            $table->double('total_amount')->default(0);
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
        Schema::dropIfExists('sale_invoices');
    }
};
