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
        Schema::create('policy_assignment_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('user_policy_assignments');
            $table->foreignId('requested_by')->constrained('users');
            $table->integer('approval_level')->default(1);
            $table->enum('status', ['pending', 'approved', 'rejected', 'revoked'])->default('pending')->index();
            $table->foreignId('approver_id')->nullable()->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('policy_assignment_approvals');
    }
};
