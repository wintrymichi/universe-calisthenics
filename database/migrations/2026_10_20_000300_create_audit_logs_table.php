<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Registro di accessi e azioni degli amministratori. Mai password, token o contenuto delle schede.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 60)->index();
            $table->string('subject_type', 60)->nullable();
            $table->string('subject_id', 60)->nullable()->index();
            $table->string('subject_label', 160)->nullable();
            // Il cliente a cui si riferisce l'evento, anche quando la scheda non esiste più:
            // serve a togliere il nome dal registro quando il cliente viene cancellato.
            $table->foreignUlid('client_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
