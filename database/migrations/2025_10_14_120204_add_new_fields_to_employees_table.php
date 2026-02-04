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
        Schema::table('employees', function (Blueprint $table) {
            // Basic Information
            $table->string('gender')->nullable()->after('phone');
            $table->string('first_name')->nullable()->after('gender');
            $table->string('last_name')->nullable()->after('first_name');
            $table->text('description')->nullable()->after('last_name');
            
            // Official Information
            $table->string('host_country_phone')->nullable()->after('description');
            $table->string('origin_country_phone')->nullable()->after('host_country_phone');
            $table->date('date_of_birth')->nullable()->after('origin_country_phone');
            $table->string('host_country_id_number')->nullable()->after('date_of_birth');
            $table->date('host_country_identity_expiry')->nullable()->after('host_country_id_number');
            $table->string('origin_country_id_number')->nullable()->after('host_country_identity_expiry');
            $table->date('origin_country_identity_expiry')->nullable()->after('origin_country_id_number');
            $table->string('nationality')->nullable()->after('origin_country_identity_expiry');
            $table->date('passport_expiry')->nullable()->after('passport_number');
            $table->string('visa_type')->nullable()->after('passport_expiry');
            $table->date('visa_expiry')->nullable()->after('visa_type');
            $table->string('labour_card_number')->nullable()->after('visa_expiry');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn([
                'gender',
                'first_name',
                'last_name',
                'description',
                'host_country_phone',
                'origin_country_phone',
                'date_of_birth',
                'host_country_id_number',
                'host_country_identity_expiry',
                'origin_country_id_number',
                'origin_country_identity_expiry',
                'nationality',
                'passport_expiry',
                'visa_type',
                'visa_expiry',
                'labour_card_number'
            ]);
        });
    }
};
