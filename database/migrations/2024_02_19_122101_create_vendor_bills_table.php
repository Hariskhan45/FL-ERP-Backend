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
        Schema::create('vendor_bills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('bill_number')->nullable();
            $table->string('bill_reference')->nullable();
            $table->string('bill_type')->nullable();
            $table->string('bill_date')->nullable();
            $table->string('due_date')->nullable();
            $table->integer('payment_terms')->nullable();
            $table->double('bill_amount')->default(0);
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('vendor_representative_id')->nullable();
            $table->text('terms_conditions')->nullable();
            $table->string('status')->default(StatusEnum::Pending->value);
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
        Schema::dropIfExists('vendor_bills');
    }
};
