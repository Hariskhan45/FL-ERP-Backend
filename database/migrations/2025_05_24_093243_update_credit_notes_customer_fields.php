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
        Schema::table('credit_notes', function (Blueprint $table) {
            // Ensure all customer walk-in fields are nullable
            if (Schema::hasColumn('credit_notes', 'customer_name')) {
                $table->string('customer_name')->nullable()->change();
            } else {
                $table->string('customer_name')->nullable();
            }
            
            if (Schema::hasColumn('credit_notes', 'customer_email')) {
                $table->string('customer_email')->nullable()->change();
            } else {
                $table->string('customer_email')->nullable();
            }
            
            if (Schema::hasColumn('credit_notes', 'customer_phone')) {
                $table->string('customer_phone')->nullable()->change();
            } else {
                $table->string('customer_phone')->nullable();
            }
            
            if (Schema::hasColumn('credit_notes', 'customer_trn')) {
                $table->string('customer_trn')->nullable()->change();
            } else {
                $table->string('customer_trn')->nullable();
            }
            
            if (Schema::hasColumn('credit_notes', 'customer_address')) {
                $table->text('customer_address')->nullable()->change();
            } else {
                $table->text('customer_address')->nullable();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No changes needed for down migration since we're just making fields nullable
    }
};
