<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Una scheda appartiene a un solo cliente. Il cliente vede solo la versione pubblicata.
        Schema::create('workout_plans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('client_id')->constrained('users')->cascadeOnDelete();
            $table->json('draft')->nullable();
            $table->json('published')->nullable();
            $table->timestamp('draft_updated_at')->nullable();
            $table->foreignUlid('draft_updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->foreignUlid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('workout_plan_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('workout_plan_id')->constrained()->cascadeOnDelete();
            $table->json('data');
            $table->foreignUlid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at');
        });

        // Allegati (PDF o foto) salvati nel disco privato, fuori dalla web root.
        Schema::create('workout_plan_files', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('workout_plan_id')->constrained()->cascadeOnDelete();
            $table->string('original_name');
            $table->string('path');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->foreignUlid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_plan_files');
        Schema::dropIfExists('workout_plan_revisions');
        Schema::dropIfExists('workout_plans');
    }
};
