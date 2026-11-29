<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Messages WhatsApp ouverts depuis l'application (remerciements, relances, proformas, commandes prêtes…)
        Schema::create('messages_envoyes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('canal')->default('whatsapp');
            $table->string('modele');
            $table->string('telephone');
            $table->text('texte');
            $table->nullableMorphs('sujet');   // vente, devis, commande client
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->index(['client_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages_envoyes');
    }
};
