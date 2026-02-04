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
        Schema::create('user_favourite_plugins', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable()->comment('Company ID, if the plugin is added to a company');
            $table->unsignedBigInteger('branch_id')->nullable()->comment('Branch ID, if the plugin is added to a branch');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plugin_id')->constrained()->cascadeOnDelete();
            $table->unique(['user_id', 'plugin_id']);
            $table->unsignedBigInteger('created_by')->nullable()->comment('User ID who added the plugin to the favourite list');
            $table->unsignedBigInteger('updated_by')->nullable()->comment('User ID who updated the plugin in the favourite list');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_favourite_plugins');
    }
};
