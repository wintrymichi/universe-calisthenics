<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Abbonamento di un cliente: a entrate (un numero di ingressi) o a tempo (dal… al…).
        // Il piano si sceglie dall'elenco «Abbonamenti» del sito (plan_id); il nome se ne copia,
        // così resta anche se il piano poi cambia nome o viene tolto. Nessun piano è fisso nel codice.
        Schema::create('memberships', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('client_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('plan_id', 40)->nullable();
            $table->string('name', 120);
            $table->unsignedSmallInteger('entries_total')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['client_id', 'starts_on']);
        });

        // Ogni entrata usata di un abbonamento a entrate, con il giorno.
        Schema::create('membership_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('membership_id')->constrained()->cascadeOnDelete();
            $table->date('used_on');
            $table->foreignUlid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['membership_id', 'used_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_entries');
        Schema::dropIfExists('memberships');
    }
};
