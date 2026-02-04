<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('plugins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('translation_key');
            $table->string('slug')->unique();
            $table->string('icon')->nullable();
            $table->unsignedBigInteger('plugin_type_id')->nullable();
            $table->string('dependent_plugin_ids')->nullable();
            $table->string('description')->nullable();
            $table->string('version')->nullable();
            $table->string('author')->nullable();
            $table->string('author_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plugins');
    }
};
