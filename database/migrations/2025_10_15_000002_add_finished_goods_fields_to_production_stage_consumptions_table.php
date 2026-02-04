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
        Schema::table('production_stage_consumptions', function (Blueprint $table) {
            // Add consumed_from_type enum
            $table->enum('consumed_from_type', ['raw_material', 'finished_good'])
                ->default('raw_material')
                ->after('unit')
                ->comment('Indicates whether material was consumed from raw materials or finished goods');
            
            // Add finished_good_batch_id foreign key
            $table->foreignId('finished_good_batch_id')
                ->nullable()
                ->after('consumed_from_type')
                ->constrained('productions')
                ->onDelete('set null')
                ->comment('Reference to the production batch ID if consumed from finished goods');
            
            // Add finished_good_batch_number for traceability
            $table->string('finished_good_batch_number', 50)
                ->nullable()
                ->after('finished_good_batch_id')
                ->comment('Batch number for traceability');
            
            // Add index for better query performance
            $table->index('finished_good_batch_id');
            $table->index('consumed_from_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('production_stage_consumptions', function (Blueprint $table) {
            // Drop foreign key first
            $table->dropForeign(['finished_good_batch_id']);
            
            // Drop indexes
            $table->dropIndex(['finished_good_batch_id']);
            $table->dropIndex(['consumed_from_type']);
            
            // Drop columns
            $table->dropColumn([
                'consumed_from_type',
                'finished_good_batch_id',
                'finished_good_batch_number'
            ]);
        });
    }
};

