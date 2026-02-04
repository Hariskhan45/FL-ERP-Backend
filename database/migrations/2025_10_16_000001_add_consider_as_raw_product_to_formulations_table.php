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
        Schema::table('formulations', function (Blueprint $table) {
            $table->boolean('consider_as_raw_product')
                ->default(false)
                ->after('status')
                ->comment('TRUE = Finished goods from this formula can be used as raw materials in other productions, FALSE = regular formula');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('formulations', function (Blueprint $table) {
            $table->dropColumn('consider_as_raw_product');
        });
    }
};

