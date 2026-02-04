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
        Schema::table('bill_of_quantities', function (Blueprint $table) {
            $table->unsignedBigInteger('client_contact_person_id')->nullable();
            $table->unsignedBigInteger('consultant_contact_person_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bill_of_quantities', function (Blueprint $table) {
            //
        });
    }
};
