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
        Schema::table('fillings', function (Blueprint $table) {
            $table->foreignId('formulation_id')->nullable()->after('product_assembly_id')->constrained('formulations')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fillings', function (Blueprint $table) {
            $table->dropForeign(['formulation_id']);
            $table->dropColumn('formulation_id');
        });
    }
};
