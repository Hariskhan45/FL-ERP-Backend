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
        // Initialize remaining_quantity for existing productions
        // Set remaining_quantity = no_of_quantity for productions where remaining_quantity is null or 0
        // and status is 'completed' or 'partial' (productions that can be used for filling)
        
        DB::statement("
            UPDATE productions 
            SET remaining_quantity = no_of_quantity 
            WHERE (remaining_quantity IS NULL OR remaining_quantity = 0) 
            AND status IN ('completed', 'partial')
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Cannot reverse data migration reliably
        // This would require tracking which records were updated
    }
};
