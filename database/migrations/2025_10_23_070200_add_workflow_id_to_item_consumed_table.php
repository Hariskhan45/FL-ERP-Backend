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
        Schema::table('item_consumed', function (Blueprint $table) {
            // Add workflow_id field
            $table->foreignId('workflow_id')->nullable()->after('production_id')->constrained('workflows')->onDelete('cascade');
            
            // Add index for better query performance
            $table->index('workflow_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('item_consumed', function (Blueprint $table) {
            // Drop foreign key and column
            $table->dropForeign(['workflow_id']);
            $table->dropColumn('workflow_id');
        });
    }
};
