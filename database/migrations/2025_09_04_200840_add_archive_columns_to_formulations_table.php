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
        Schema::table('formulations', function (Blueprint $table) {
            $table->string('archive_reason')->nullable();
            $table->text('archive_notes')->nullable();
            $table->timestamp('archived_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('formulations', function (Blueprint $table) {
            $table->dropColumn(['archive_reason', 'archive_notes', 'archived_at']);
        });
    }
};
