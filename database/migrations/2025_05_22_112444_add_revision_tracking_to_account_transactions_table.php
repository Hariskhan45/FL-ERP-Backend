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
        Schema::table('account_transactions', function (Blueprint $table) {
            $table->integer('no_of_revision')->default(0)->after('deleted_by')->comment('Number of times the record has been updated');
            $table->boolean('is_revised')->default(false)->after('no_of_revision')->comment('Flag to identify if the record has been updated');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('account_transactions', function (Blueprint $table) {
            $table->dropColumn('no_of_revision');
            $table->dropColumn('is_revised');
        });
    }
};
