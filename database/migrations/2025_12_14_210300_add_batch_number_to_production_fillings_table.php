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
        Schema::table('production_fillings', function (Blueprint $table) {
            $table->string('batch_number')->nullable()->after('product_assembly_id');
            $table->unsignedBigInteger('raw_product_id')->nullable()->after('batch_number');
            $table->unsignedBigInteger('unit_id')->nullable()->after('raw_product_id');
            $table->decimal('capacity', 15, 4)->default(0)->after('unit_id');
            $table->decimal('filling_quantity', 15, 4)->default(0)->after('capacity');
            $table->decimal('required_quantity', 15, 4)->default(0)->after('filling_quantity');
            $table->decimal('unit_price', 15, 4)->default(0)->after('required_quantity');
            $table->decimal('retail_price', 15, 4)->default(0)->after('unit_price');
            $table->decimal('total_cost', 15, 4)->default(0)->after('retail_price');
            $table->boolean('has_segregation')->default(false)->after('total_cost');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('production_fillings', function (Blueprint $table) {
            $table->dropColumn([
                'batch_number',
                'raw_product_id',
                'unit_id',
                'capacity',
                'filling_quantity',
                'required_quantity',
                'unit_price',
                'retail_price',
                'total_cost',
                'has_segregation'
            ]);
        });
    }
};
