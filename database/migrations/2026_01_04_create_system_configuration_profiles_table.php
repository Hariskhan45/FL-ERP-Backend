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
        // Main configuration profiles table
        Schema::create('system_configuration_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->onDelete('cascade');
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        // Configuration settings key-value pairs for flexibility
        Schema::create('system_configuration_profile_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('system_configuration_profile_id')
                ->constrained('system_configuration_profiles')
                ->onDelete('cascade')
                ->name('scp_settings_profile_id_fk');
            $table->string('key'); // e.g., decimal_points, currency, email_host, etc.
            $table->longText('value')->nullable(); // Can store JSON for complex values
            $table->string('category'); // e.g., number_formatting, currency, email, address, regional, financial, document, tax
            $table->string('type')->default('string'); // string, integer, boolean, decimal, json, array
            $table->text('description')->nullable(); // Human readable description
            $table->timestamps();
            
            // Ensure unique key-profile combination
            $table->unique(['system_configuration_profile_id', 'key'], 'scp_settings_profile_key_unique');
            $table->index('category');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_configuration_profile_settings');
        Schema::dropIfExists('system_configuration_profiles');
    }
};
