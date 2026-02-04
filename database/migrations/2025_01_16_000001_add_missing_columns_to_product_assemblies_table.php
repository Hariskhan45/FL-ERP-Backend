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
        Schema::table('product_assemblies', function (Blueprint $table) {
            // Add missing columns based on requirements
            $table->string('type')->nullable()->after('category_id');
            $table->string('base_color')->nullable()->after('type');
            $table->string('version')->default('1')->after('base_color');
            $table->string('lab_reference')->nullable()->after('version');
            $table->unsignedBigInteger('approved_by_id')->nullable()->after('lab_reference');
            $table->timestamp('approved_at')->nullable()->after('approved_by_id');
            $table->string('current_state')->default('pending')->after('approved_at')->comment('pending, need_review, approved, rejected, etc.');
            $table->string('status')->default('active')->after('current_state')->comment('active, archived, not-active');
            
            // Add foreign key for approved_by_id
            $table->foreign('approved_by_id')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_assemblies', function (Blueprint $table) {
            // Drop foreign key first
            $table->dropForeign(['approved_by_id']);
            
            // Drop added columns
            $table->dropColumn([
                'type',
                'base_color', 
                'version',
                'lab_reference',
                'approved_by_id',
                'approved_at',
                'current_state',
                'status'
            ]);
        });
    }
};