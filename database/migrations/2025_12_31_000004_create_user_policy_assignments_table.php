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
        Schema::create('user_policy_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('policy_id')->constrained('policies');
            $table->foreignId('assigned_by')->constrained('users');
            $table->boolean('is_active')->default(true)->index();
            $table->enum('status', ['active', 'expired', 'pending', 'revoked'])->default('active')->index();
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('expired_at')->nullable();
            $table->integer('renewal_count')->default(0);
            $table->timestamp('last_renewed_at')->nullable();
            $table->timestamp('renewal_requested_at')->nullable();
            $table->foreignId('supervisor_id')->nullable()->constrained('users');
            $table->text('notes')->nullable();
            $table->softDeletes();
            $table->timestamps();
            
            // Unique constraint (user + policy per company)
            $table->unique(['user_id', 'policy_id', 'deleted_at']);
            
            // Indexes
            $table->index('user_id');
            $table->index('policy_id');
            $table->index('deleted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_policy_assignments');
    }
};
