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
        Schema::table('production_fillings', function (Blueprint $table) {
            $table->decimal('quantity_used', 10, 2)->default(0)->after('product_assembly_id');
            $table->decimal('remaining_before_use', 10, 2)->default(0)->after('quantity_used');
            $table->decimal('remaining_after_use', 10, 2)->default(0)->after('remaining_before_use');
            
            // Add indexes for better performance
            $table->index('quantity_used');
            $table->index('remaining_after_use');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('production_fillings', function (Blueprint $table) {
            $table->dropIndex(['quantity_used']);
            $table->dropIndex(['remaining_after_use']);
            $table->dropColumn(['quantity_used', 'remaining_before_use', 'remaining_after_use']);
        });
    }
};
