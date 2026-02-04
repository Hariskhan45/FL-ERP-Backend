<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('production_stage_consumptions', function (Blueprint $table) {
            // Add polymorphic columns
            $table->unsignedBigInteger('consumable_id')->nullable()->after('pipeline_id');
            $table->string('consumable_type')->nullable()->after('consumable_id');
            
            // Add index for better performance
            $table->index(['consumable_id', 'consumable_type'], 'consumable_index');
        });

        // Migrate existing data: Copy material_id to consumable_id and set consumable_type
        DB::statement("
            UPDATE production_stage_consumptions 
            SET consumable_id = material_id,
                consumable_type = 'App\\\\Models\\\\Inventory\\\\RawProduct'
            WHERE material_id IS NOT NULL
        ");

        Schema::table('production_stage_consumptions', function (Blueprint $table) {
            // Drop the old foreign key constraint
            $table->dropForeign(['material_id']);
            
            // Make material_id nullable for backward compatibility
            $table->unsignedBigInteger('material_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('production_stage_consumptions', function (Blueprint $table) {
            // Restore the foreign key
            $table->foreign('material_id')
                ->references('id')
                ->on('raw_products')
                ->cascadeOnDelete();
            
            // Drop polymorphic columns
            $table->dropIndex('consumable_index');
            $table->dropColumn(['consumable_id', 'consumable_type']);
        });
    }
};
