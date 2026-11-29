<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---------------------------------------------------------------- listes scolaires
        // La liste de fournitures et de manuels d'une classe, telle que l'école la remet aux parents
        Schema::create('listes_scolaires', function (Blueprint $table) {
            $table->id();
            $table->string('ecole');                       // « École Fundi Said Mohamed — Moroni »
            $table->string('niveau');                      // CP, 6e, Tle D…
            $table->string('annee_scolaire', 9);           // 2026-2027
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete(); // l'école, si elle achète elle-même
            $table->text('notes')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['ecole', 'niveau', 'annee_scolaire']);
        });

        Schema::create('liste_scolaire_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('liste_scolaire_id')->constrained('listes_scolaires')->cascadeOnDelete();
            $table->foreignId('produit_id')->nullable()->constrained()->nullOnDelete(); // vide : article pas (encore) au catalogue
            $table->string('designation');                 // tel qu'écrit sur la liste de l'école
            $table->decimal('quantite', 12, 3)->default(1);
            $table->boolean('facultatif')->default(false);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
        });

        // ---------------------------------------------------------------- commandes clients
        // Réservation de manuels, colis de rentrée, commande spéciale : payée par acomptes, livrée plus tard
        Schema::create('commandes_clients', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->nullable()->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('liste_scolaire_id')->nullable()->constrained('listes_scolaires')->nullOnDelete();
            $table->string('statut')->default('en_cours');  // en_cours | prete | livree | annulee
            $table->date('date_prevue')->nullable();
            $table->decimal('total', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('vente_id')->nullable()->constrained()->nullOnDelete(); // vente de la livraison
            $table->timestamps();
        });

        Schema::create('commande_client_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commande_client_id')->constrained('commandes_clients')->cascadeOnDelete();
            $table->foreignId('produit_id')->constrained()->restrictOnDelete();
            $table->foreignId('conditionnement_id')->nullable()->constrained('conditionnements')->nullOnDelete();
            $table->string('designation');
            $table->decimal('quantite', 12, 3);
            $table->decimal('prix_unitaire', 14, 2);
            $table->decimal('total', 14, 2);
            $table->timestamps();
        });

        // ---------------------------------------------------------------- acomptes et avoirs
        // Compte d'avance du client : + versement / avoir, − utilisation sur une vente / remboursement.
        // Le solde (somme des montants) est ce que la librairie doit au client.
        Schema::create('acomptes', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->nullable()->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('commande_client_id')->nullable()->constrained('commandes_clients')->nullOnDelete();
            $table->foreignId('vente_id')->nullable()->constrained()->nullOnDelete();      // utilisation
            $table->foreignId('retour_id')->nullable()->constrained()->nullOnDelete();     // avoir
            $table->foreignId('session_caisse_id')->nullable()->constrained('sessions_caisse')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type');                         // versement | avoir | utilisation | remboursement
            $table->string('mode')->nullable();             // moyen de paiement (versement, remboursement)
            $table->decimal('montant', 14, 2);              // signé
            $table->string('reference')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acomptes');
        Schema::dropIfExists('commande_client_lignes');
        Schema::dropIfExists('commandes_clients');
        Schema::dropIfExists('liste_scolaire_lignes');
        Schema::dropIfExists('listes_scolaires');
    }
};
