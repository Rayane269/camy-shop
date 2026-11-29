<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une session = une journée (ou un service) d'un caissier, de l'ouverture à la clôture.
        Schema::create('sessions_caisse', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('depot_id')->constrained()->restrictOnDelete();
            $table->timestamp('ouverte_le');
            $table->timestamp('fermee_le')->nullable();
            $table->decimal('fond_initial', 14, 2)->default(0);
            // Remplis à la clôture
            $table->decimal('especes_attendues', 14, 2)->nullable();
            $table->decimal('especes_comptees', 14, 2)->nullable();
            $table->decimal('ecart', 14, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'fermee_le']);
        });

        Schema::create('ventes', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->nullable()->unique();
            $table->foreignId('session_caisse_id')->nullable()->constrained('sessions_caisse')->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('depot_id')->constrained()->restrictOnDelete();
            $table->decimal('sous_total', 14, 2)->default(0);  // somme des lignes
            $table->decimal('remise', 14, 2)->default(0);      // remise globale
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('total_retourne', 14, 2)->default(0);    // valeur des articles rendus
            $table->decimal('montant_paye', 14, 2)->default(0);       // somme des paiements reçus
            $table->decimal('montant_rembourse', 14, 2)->default(0);  // argent rendu lors des retours
            $table->decimal('monnaie_rendue', 14, 2)->default(0);     // monnaie rendue sur les espèces (info ticket)
            // Reste dû = total − total_retourne − (montant_paye − montant_rembourse)
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('vente_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vente_id')->constrained()->cascadeOnDelete();
            $table->foreignId('produit_id')->constrained()->restrictOnDelete();
            $table->string('designation');                  // copie du nom au moment de la vente
            $table->decimal('quantite', 12, 3);
            $table->decimal('quantite_retournee', 12, 3)->default(0);
            $table->decimal('prix_unitaire', 14, 2);
            $table->decimal('cout_unitaire', 14, 2)->default(0); // CUMP au moment de la vente (marges)
            $table->decimal('total', 14, 2);
            $table->timestamps();
        });

        // Paiements reçus. Une vente peut avoir plusieurs paiements (espèces + MVola, acomptes, crédit).
        Schema::create('paiements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vente_id')->constrained()->restrictOnDelete();
            $table->foreignId('session_caisse_id')->nullable()->constrained('sessions_caisse')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('mode');
            $table->decimal('montant', 14, 2);
            $table->string('reference')->nullable();       // n° de transaction mobile money, chèque…
            $table->timestamps();
        });

        Schema::create('retours', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->nullable()->unique();
            $table->foreignId('vente_id')->constrained()->restrictOnDelete();
            $table->foreignId('session_caisse_id')->nullable()->constrained('sessions_caisse')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('total', 14, 2);               // valeur des articles retournés
            $table->decimal('montant_rembourse', 14, 2)->default(0);
            $table->string('mode_remboursement')->nullable();
            $table->boolean('remis_en_stock')->default(true);
            $table->string('motif');
            $table->timestamps();
        });

        Schema::create('retour_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retour_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vente_ligne_id')->constrained()->restrictOnDelete();
            $table->decimal('quantite', 12, 3);
            $table->decimal('total', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retour_lignes');
        Schema::dropIfExists('retours');
        Schema::dropIfExists('paiements');
        Schema::dropIfExists('vente_lignes');
        Schema::dropIfExists('ventes');
        Schema::dropIfExists('sessions_caisse');
    }
};
