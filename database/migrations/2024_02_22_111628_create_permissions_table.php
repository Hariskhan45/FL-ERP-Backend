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
        Schema::create('old_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('module_id');
            $table->unsignedBigInteger('menu_id');
            $table->unsignedBigInteger('page_section_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable(); // Assuming you have a users table
            $table->unsignedBigInteger('designation_id')->nullable(); // Assuming you have a users table
            $table->unsignedBigInteger('user_id')->nullable(); // Assuming you have a users table
            $table->string('permission_type'); // E.g., 'view', 'edit', etc.
            $table->foreign('department_id')->references('id')->on('departments')->onDelete('cascade');
            $table->foreign('designation_id')->references('id')->on('designations')->onDelete('cascade');
            $table->foreign('page_section_id')->references('id')->on('page_sections')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
//            $table->foreign('menu_id')->references('id')->on('menus')->onDelete('cascade');
//            $table->foreign('module_id')->references('id')->on('modules')->onDelete('cascade');
            $table->timestamps();
            $table->softDeletes();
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
