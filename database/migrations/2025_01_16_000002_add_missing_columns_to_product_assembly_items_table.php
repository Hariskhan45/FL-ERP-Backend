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
        Schema::table('product_assembly_items', function (Blueprint $table) {
            // Add missing columns based on requirements
            $table->foreignId('subunit_id')->nullable()->after('unit_id')->constrained('units')->onDelete('set null');
            $table->decimal('percentage', 8, 4)->nullable()->after('subunit_id')->comment('Calculated percentage, disabled input in frontend');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_assembly_items', function (Blueprint $table) {
            // Drop foreign key first
            $table->dropForeign(['subunit_id']);
            
            // Drop added columns
            $table->dropColumn([
                'subunit_id',
                'percentage'
            ]);
        });
    }
};