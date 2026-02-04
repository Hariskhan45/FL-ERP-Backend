<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Purpose: Add tracking for production completion stages and reserve status.
     * This enables proper tracking of production lifecycle for reporting and accounting.
     */
    public function up(): void
    {
        Schema::table('productions', function (Blueprint $table) {
            // Stock reservation tracking
            $table->boolean('is_stock_reserved')->default(false)
                  ->after('status')
                  ->comment('Whether materials have been reserved for this production');
            
            $table->timestamp('stock_reserved_at')->nullable()
                  ->after('is_stock_reserved')
                  ->comment('When stock was reserved');
            
            // Stage completion tracking
            $table->timestamp('produced_goods_completed_at')->nullable()
                  ->after('stock_reserved_at')
                  ->comment('When Produced Goods stage was completed');
            
            $table->timestamp('filling_completed_at')->nullable()
                  ->after('produced_goods_completed_at')
                  ->comment('When Filling stage was completed');
            
            // Visibility control for finished goods
            $table->boolean('show_in_finished_goods')->default(false)
                  ->after('filling_completed_at')
                  ->comment('Only true after Produced Goods stage is complete');
            
            // Index for finished goods visibility
            $table->index('show_in_finished_goods');
            $table->index('is_stock_reserved');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('productions', function (Blueprint $table) {
            $table->dropIndex(['show_in_finished_goods']);
            $table->dropIndex(['is_stock_reserved']);
            
            $table->dropColumn([
                'is_stock_reserved',
                'stock_reserved_at',
                'produced_goods_completed_at',
                'filling_completed_at',
                'show_in_finished_goods'
            ]);
        });
    }
};
