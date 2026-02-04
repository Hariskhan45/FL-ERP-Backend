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
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('credit_note_code')->unique();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('contact_person_id')->nullable();
            $table->integer('credit_note_for')->default(1)->comment('1: Finish Goods, 2: Raw Materials');
            $table->string('sale_invoice_ids')->nullable();
            $table->date('credit_note_date')->default(now());
            $table->string('return_type')->nullable();
            $table->text('description')->nullable();
            $table->text('terms_and_conditions')->nullable();
            $table->string('status')->default(\App\Enums\StatusEnum::Pending->value);
            $table->unsignedBigInteger('returned_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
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
        Schema::dropIfExists('credit_notes');
    }
};
