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
            $table->enum('customer_type', ['existing', 'walk-in'])->default('existing')->after('customer_id');
            $table->string('customer_name')->nullable()->after('customer_type');
            $table->string('customer_email')->nullable()->after('customer_name');
            $table->string('customer_phone')->nullable()->after('customer_email');
            $table->string('customer_trn')->nullable()->after('customer_phone');
            $table->text('customer_address')->nullable()->after('customer_trn');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('credit_notes', function (Blueprint $table) {
            $table->dropColumn([
                'customer_type', 
                'customer_name', 
                'customer_email', 
                'customer_phone', 
                'customer_trn', 
                'customer_address'
            ]);
        });
    }
};
