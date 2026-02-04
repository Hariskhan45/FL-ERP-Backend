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
        Schema::table('local_purchase_orders', function (Blueprint $table) {
            // Add basic columns that might be missing
            if (!Schema::hasColumn('local_purchase_orders', 'user_id')) {
                $table->unsignedBigInteger('user_id')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
            }
            
            if (!Schema::hasColumn('local_purchase_orders', 'department_id')) {
                $table->unsignedBigInteger('department_id')->nullable();
                $table->foreign('department_id')->references('id')->on('departments')->onDelete('set null');
            }
            
            if (!Schema::hasColumn('local_purchase_orders', 'designation_id')) {
                $table->unsignedBigInteger('designation_id')->nullable();
                $table->foreign('designation_id')->references('id')->on('designations')->onDelete('set null');
            }
            
            if (!Schema::hasColumn('local_purchase_orders', 'description')) {
                $table->text('description')->nullable();
            }
            
            if (!Schema::hasColumn('local_purchase_orders', 'delivery_due_in_days')) {
                $table->integer('delivery_due_in_days')->nullable();
            }
            
            if (!Schema::hasColumn('local_purchase_orders', 'delivery_due_date')) {
                $table->date('delivery_due_date')->nullable();
            }
            
            if (!Schema::hasColumn('local_purchase_orders', 'type')) {
                $table->string('type', 50)->nullable();
            }
            
            if (!Schema::hasColumn('local_purchase_orders', 'generation_type')) {
                $table->string('generation_type', 50)->nullable();
            }
            
            if (!Schema::hasColumn('local_purchase_orders', 'terms_conditions')) {
                $table->text('terms_conditions')->nullable();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('local_purchase_orders', function (Blueprint $table) {
            // Drop foreign keys first
            $table->dropForeign(['user_id']);
            $table->dropForeign(['department_id']);
            $table->dropForeign(['designation_id']);
            
            // Drop columns
            $table->dropColumn([
                'user_id', 'department_id', 'designation_id', 'description',
                'delivery_due_in_days', 'delivery_due_date', 'type', 
                'generation_type', 'terms_conditions'
            ]);
        });
    }
};
