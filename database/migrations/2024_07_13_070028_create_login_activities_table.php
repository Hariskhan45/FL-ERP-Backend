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
        Schema::create('login_activities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable()->comment('browser, platform, device');
            $table->string('browser')->nullable()->comment('name, version');
            $table->string('platform')->nullable()->comment('name, version');
            $table->string('device')->nullable()->comment('name, version');
            $table->string('device_type')->nullable();
            $table->string('is_mobile')->nullable();
            $table->string('is_tablet')->nullable();
            $table->string('is_desktop')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('login_activities');
    }
};
