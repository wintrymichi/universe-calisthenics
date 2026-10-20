<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ogni contenuto modificabile (una pagina, gli abbonamenti, gli orari...) è un documento JSON
        // con una bozza e una versione pubblicata. Ogni pubblicazione salva una revisione.
        Schema::create('content_entries', function (Blueprint $table) {
            $table->id();
            $table->string('key', 120)->unique();
            $table->string('type', 40)->index();
            $table->json('draft')->nullable();
            $table->json('published')->nullable();
            $table->timestamp('draft_updated_at')->nullable();
            $table->foreignUlid('draft_updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->foreignUlid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('content_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_entry_id')->constrained()->cascadeOnDelete();
            $table->json('data');
            $table->foreignUlid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at');
        });

        Schema::create('media', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('original_name');
            $table->string('alt')->default('');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->json('variants');
            $table->foreignUlid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
        Schema::dropIfExists('content_revisions');
        Schema::dropIfExists('content_entries');
    }
};
