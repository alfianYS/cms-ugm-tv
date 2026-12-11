<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('round');
            $table->string('decision');
            $table->text('note')->nullable();
            $table->foreignId('decided_by')->constrained('users')->cascadeOnDelete();
            $table->dateTime('decided_at');
            $table->timestamps();
            $table->unique(['content_request_id', 'round']);
            $table->index(['content_request_id', 'round']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approvals');
    }
};
