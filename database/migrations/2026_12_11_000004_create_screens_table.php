<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('screens', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('xibo_display_id')->nullable();
            $table->string('xibo_display_group_id')->nullable();
            $table->string('location')->nullable();
            $table->unsignedInteger('resolution_width')->nullable();
            $table->unsignedInteger('resolution_height')->nullable();
            $table->string('orientation')->default('landscape');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('screens');
    }
};
