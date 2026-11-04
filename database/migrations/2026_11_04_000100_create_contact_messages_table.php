<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Messaggi scritti dai visitatori con il modulo di contatto. Non si salva l'indirizzo IP:
        // serve solo al limite di invii, che lo tiene in cache per al massimo un giorno.
        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('email', 254);
            $table->string('phone', 40)->nullable();
            $table->string('interest', 20);
            $table->string('subject', 150)->nullable();
            $table->text('message');
            $table->timestamp('read_at')->nullable();
            $table->foreignUlid('read_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('created_at');
            $table->index('read_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
    }
};
