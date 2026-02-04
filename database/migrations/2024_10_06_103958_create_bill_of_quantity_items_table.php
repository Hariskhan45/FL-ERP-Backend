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
        Schema::create('bill_of_quantity_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('bill_of_quantity_id')->nullable();
            $table->unsignedBigInteger('bill_of_quantity_item_type_id')->nullable();
//            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->double('unit_price')->default(0);
            $table->double('quantity')->default(0);
            $table->double('total_price')->default(0);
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
        Schema::dropIfExists('bill_of_quantity_items');
    }
};
