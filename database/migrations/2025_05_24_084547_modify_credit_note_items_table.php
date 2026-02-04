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
        Schema::table('credit_note_items', function (Blueprint $table) {
            // First, check if the description column exists and add it if it doesn't
            if (!Schema::hasColumn('credit_note_items', 'description')) {
                $table->text('description')->nullable();
            }
            
            // Modify columns to be nullable if they're not already
            $table->foreignId('product_assembly_id')->nullable()->change();
            $table->foreignId('raw_product_id')->nullable()->change();
            $table->string('batch_number')->nullable()->change();
            $table->decimal('capacity', 10, 2)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('credit_note_items', function (Blueprint $table) {
            // We can't restore the NOT NULL constraints here since it might break existing data
            // If the description column was added, we can remove it
            if (Schema::hasColumn('credit_note_items', 'description')) {
                $table->dropColumn('description');
            }
        });
    }
};
