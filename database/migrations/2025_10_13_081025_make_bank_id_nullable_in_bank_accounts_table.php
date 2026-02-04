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
        Schema::table('bank_accounts', function (Blueprint $table) {
            // Drop the existing foreign key constraint
            $table->dropForeign(['bank_id']);
            
            // Modify bank_id to be nullable
            $table->unsignedBigInteger('bank_id')->nullable()->change();
            
            // Re-add the foreign key constraint
            $table->foreign('bank_id')->references('id')->on('banks');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            // Drop the foreign key constraint
            $table->dropForeign(['bank_id']);
            
            // Revert bank_id to NOT nullable
            $table->unsignedBigInteger('bank_id')->nullable(false)->change();
            
            // Re-add the foreign key constraint
            $table->foreign('bank_id')->references('id')->on('banks');
        });
    }
};
