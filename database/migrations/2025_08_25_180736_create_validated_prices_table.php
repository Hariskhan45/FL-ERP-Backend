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
        Schema::create('validated_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('item_id');
            $table->decimal('validated_price', 10, 2);
            $table->timestamp('validation_date')->useCurrent();
            $table->unsignedBigInteger('validator_id')->nullable();
            $table->string('source', 100)->comment('supplier, market, grn, manual');
            $table->enum('status', ['active', 'expired'])->default('active');
            $table->timestamps();
            
            $table->foreign('item_id')->references('id')->on('raw_products')->onDelete('cascade');
            $table->foreign('validator_id')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('validated_prices');
    }
};
