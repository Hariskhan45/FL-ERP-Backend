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
        Schema::table('productions', function (Blueprint $table) {
            $table->decimal('batch_size', 10, 2)->nullable()->after('no_of_quantity');
            $table->enum('priority', ['low', 'medium', 'high', 'urgent'])->default('medium')->after('status');
            $table->date('scheduled_date')->nullable()->after('priority');
            $table->unsignedBigInteger('initiated_by')->nullable()->after('scheduled_date');
            $table->text('notes')->nullable()->after('initiated_by');
            
            // Add foreign key constraint for initiated_by
            $table->foreign('initiated_by')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('productions', function (Blueprint $table) {
            $table->dropForeign(['initiated_by']);
            $table->dropColumn(['priority', 'scheduled_date', 'initiated_by', 'notes']);
        });
    }
};
