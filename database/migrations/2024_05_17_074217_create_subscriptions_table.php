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
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->double('monthly_price')->default(0)->comment('0 for free');
            $table->double('yearly_price')->default(0)->comment('0 for free');
            $table->integer('max_users')->default(1)->comment('0 for unlimited');
            $table->integer('max_branches')->default(1)->comment('0 for unlimited');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
