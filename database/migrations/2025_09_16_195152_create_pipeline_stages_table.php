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
        Schema::create('pipeline_stages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('order')->default(0);
            $table->foreignId('pipeline_id')->constrained('pipelines')->onDelete('cascade');
            $table->decimal('probability', 5, 2)->default(0.00); // 0.00 to 100.00
            $table->integer('default_follow_up_days')->nullable();
            $table->boolean('is_follow_up_required')->default(false);
            $table->integer('max_days_in_stage')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pipeline_stages');
    }
};
