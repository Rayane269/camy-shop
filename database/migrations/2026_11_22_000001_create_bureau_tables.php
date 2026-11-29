<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---------------------------------------------------------------- ventes / factures
        // Lignes libres (main d'œuvre, transport, installation…) : pas de produit, pas de stock
        Schema::table('vente_lignes', function (Blueprint $table) {
            $table->foreignId('produit_id')->nullable()->change();
        });

        Schema::table('ventes', function (Blueprint $table) {
            $table->date('date_echeance')->nullable()->after('notes'); // factures : date limite de paiement
        });

        // ---------------------------------------------------------------- devis
        Schema::create('devis', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->nullable()->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('objet')->nullable();              // « Installation solaire 3 kVA — Mitsamiouli »
            $table->string('statut')->default('brouillon');
            $table->date('date_devis');
            $table->date('valable_jusqu_au');
            $table->decimal('sous_total', 14, 2)->default(0);
            $table->decimal('remise', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->text('conditions')->nullable();            // délais, garantie, acompte…
            $table->foreignId('vente_id')->nullable()->constrained()->nullOnDelete(); // facture issue du devis
            $table->timestamps();
        });

        Schema::create('devis_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('devis_id')->constrained('devis')->cascadeOnDelete();
            $table->foreignId('produit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('designation');
            $table->decimal('quantite', 12, 3);
            $table->decimal('prix_unitaire', 14, 2);
            $table->decimal('total', 14, 2)->default(0);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
        });

        // ---------------------------------------------------------------- achats fournisseurs
        Schema::create('commandes_achat', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->nullable()->unique();
            $table->foreignId('fournisseur_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('statut')->default('brouillon');
            $table->date('date_commande');
            $table->date('date_livraison_prevue')->nullable();
            $table->string('reference_fournisseur')->nullable(); // n° proforma / facture fournisseur
            $table->string('devise', 3)->default('KMF');
            $table->decimal('taux_change', 14, 4)->default(1);   // 1 unité de devise = x KMF
            // Frais d'approche en KMF, répartis sur les articles au prorata de leur valeur
            $table->decimal('frais_transport', 14, 2)->default(0);
            $table->decimal('frais_douane', 14, 2)->default(0);
            $table->decimal('frais_transit', 14, 2)->default(0);
            $table->decimal('frais_autres', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('commande_achat_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commande_achat_id')->constrained('commandes_achat')->cascadeOnDelete();
            $table->foreignId('produit_id')->constrained()->restrictOnDelete();
            $table->decimal('quantite', 12, 3);
            $table->decimal('prix_unitaire', 14, 4);             // en devise du fournisseur
            $table->decimal('quantite_recue', 12, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('receptions', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->nullable()->unique();
            $table->foreignId('commande_achat_id')->constrained('commandes_achat')->restrictOnDelete();
            $table->foreignId('depot_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('date_reception');
            $table->string('reference_bl')->nullable();
            $table->decimal('coefficient_approche', 10, 4);       // figé au moment de la réception
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('reception_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reception_id')->constrained()->cascadeOnDelete();
            $table->foreignId('commande_achat_ligne_id')->constrained('commande_achat_lignes')->restrictOnDelete();
            $table->foreignId('produit_id')->constrained()->restrictOnDelete();
            $table->decimal('quantite', 12, 3);
            $table->decimal('cout_unitaire', 14, 2);             // coût de revient en KMF
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reception_lignes');
        Schema::dropIfExists('receptions');
        Schema::dropIfExists('commande_achat_lignes');
        Schema::dropIfExists('commandes_achat');
        Schema::dropIfExists('devis_lignes');
        Schema::dropIfExists('devis');
        Schema::table('ventes', fn (Blueprint $table) => $table->dropColumn('date_echeance'));
    }
};
