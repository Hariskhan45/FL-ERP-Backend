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
        Schema::create('branch_configuration_profile', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('company_branches')->onDelete('cascade');
            $table->foreignId('configuration_profile_id')->constrained('system_configuration_profiles')->onDelete('cascade');
            $table->timestamps();
            
            // Ensure only one profile per branch
            $table->unique('branch_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('branch_configuration_profile');
    }
};
