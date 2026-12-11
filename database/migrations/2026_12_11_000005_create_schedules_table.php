<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('screen_id')->constrained()->cascadeOnDelete();
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('sync_status')->default('pending')->index();
            $table->unsignedInteger('sync_attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->string('xibo_layout_id')->nullable();
            $table->string('xibo_event_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['start_at', 'end_at']);
        });
        DB::statement("CREATE UNIQUE INDEX schedules_one_active_per_request ON schedules (content_request_id) WHERE sync_status IN ('pending','synced')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS schedules_one_active_per_request');
        Schema::dropIfExists('schedules');
    }
};
