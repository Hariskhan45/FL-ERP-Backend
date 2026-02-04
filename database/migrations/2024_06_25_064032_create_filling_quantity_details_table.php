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
        Schema::create('filling_quantity_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('filling_id')->nullable();
            $table->unsignedBigInteger('raw_product_id')->nullable();
            $table->unsignedBigInteger('production_id')->nullable();
            $table->string('batch_number')->nullable();
            $table->double('no_of_quantity')->nullable();
            $table->string('fill_status')->default(StatusEnum::Completed)->comment('Completed, Pending');
//            $table->double('unit_price')->nullable();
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
        Schema::dropIfExists('filling_quantity_details');
    }
};
