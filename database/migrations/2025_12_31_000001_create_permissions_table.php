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
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(); // e.g., admin.user.create
            $table->string('display_name')->nullable(); // e.g., "Create User"
            $table->text('description')->nullable();
            $table->string('module'); // admin, finance, sales, etc.
            $table->string('entity'); // user, invoice, order, etc.
            $table->string('functionality'); // create, read, update, delete, approve, etc.
            $table->string('icon')->nullable();
            $table->boolean('requires_approval')->default(false);
            $table->enum('risk_level', ['low', 'medium', 'high'])->default('low');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            
            // Indexes
            $table->index('module');
            $table->index('entity');
            $table->index(['module', 'entity', 'functionality']);
            $table->index('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};
