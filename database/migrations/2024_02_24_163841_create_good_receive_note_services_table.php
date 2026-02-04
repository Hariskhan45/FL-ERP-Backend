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
        Schema::create('good_receive_note_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('purchase_requisition_id')->nullable()->constrained();
            $table->foreignId('local_purchase_order_id')->nullable()->constrained();
            $table->unsignedBigInteger('good_receive_note_id')->nullable();
            $table->string('service_name');
            $table->unsignedBigInteger('asset_id');
            $table->double('cost')->default(0);
            $table->unsignedBigInteger('tax_category_id')->nullable();
            $table->double('tax_rate')->nullable();
            $table->double('tax_amount')->nullable();
            $table->string('discount_type')->nullable()->comment('percentage or fixed');
            $table->double('discount_value')->nullable();
            $table->double('grand_total')->nullable();
            $table->text('description')->nullable();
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
        Schema::dropIfExists('good_receive_note_services');
    }
};
