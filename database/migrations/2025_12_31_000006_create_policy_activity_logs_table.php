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
        Schema::create('policy_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->string('action')->index(); // create, update, delete, assign, expire, etc.
            $table->string('subject_type'); // Policy, Permission, Assignment, etc.
            $table->unsignedBigInteger('subject_id')->index();
            $table->foreignId('actor_id')->constrained('users');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('changes')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->char('batch_uuid', 36)->nullable()->index();
            $table->timestamps();
            
            // Indexes
            $table->index(['action', 'subject_id']);
            $table->index('actor_id');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('policy_activity_logs');
    }
};
