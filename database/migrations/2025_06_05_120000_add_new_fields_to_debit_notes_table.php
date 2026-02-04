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
        Schema::table('debit_notes', function (Blueprint $table) {
            $table->tinyInteger('debit_note_for')->default(1)->comment('1=Finished Goods, 2=Raw Material, 3=Miscellaneous')->after('debit_note_code');
            $table->enum('vendor_type', ['walk-in', 'existing'])->default('existing')->after('debit_note_for');
            $table->string('vendor_name')->nullable()->after('vendor_type');
            $table->string('vendor_email')->nullable()->after('vendor_name');
            $table->string('vendor_phone', 20)->nullable()->after('vendor_email');
            $table->string('vendor_trn', 50)->nullable()->after('vendor_phone');
            $table->text('vendor_address')->nullable()->after('vendor_trn');
            
            // Make vendor_id nullable to support walk-in vendors
            $table->unsignedBigInteger('vendor_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('debit_notes', function (Blueprint $table) {
            $table->dropColumn([
                'debit_note_for',
                'vendor_type',
                'vendor_name',
                'vendor_email',
                'vendor_phone',
                'vendor_trn',
                'vendor_address'
            ]);
        });
    }
}; 