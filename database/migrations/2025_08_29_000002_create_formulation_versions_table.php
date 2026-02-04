<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('formulation_versions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('formulation_id');
            $table->string('version_number', 20); // e.g., "1.0.0"
            $table->enum('version_type', ['major', 'minor', 'patch'])->default('minor');

            // Keep for convenience; don't enforce uniqueness at DB level
            $table->boolean('is_current')->default(false);

            $table->boolean('is_approved')->default(false);
            $table->string('change_summary', 500)->nullable(); // auto-generated default; editable
            $table->text('change_notes')->nullable();          // user-entered
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->foreign('formulation_id')->references('id')->on('formulations')->cascadeOnDelete();

            $table->unique(['formulation_id', 'version_number'], 'unique_version_number');
            $table->index(['formulation_id', 'version_number'], 'idx_formulation_version');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('formulation_versions');
    }
};