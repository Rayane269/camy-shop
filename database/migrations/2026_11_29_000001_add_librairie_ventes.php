<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une ligne peut être un conditionnement (paquet de 10, rame, carton) : le stock sort quantité × facteur unités
        Schema::table('vente_lignes', function (Blueprint $table) {
            $table->foreignId('conditionnement_id')->nullable()->after('produit_id')->constrained('conditionnements')->nullOnDelete();
            $table->decimal('facteur', 12, 3)->default(1)->after('conditionnement_id');
        });

        // N° de bon de commande / d'engagement de l'administration ou de l'école, imprimé sur la facture
        Schema::table('ventes', function (Blueprint $table) {
            $table->string('reference_client')->nullable()->after('notes');
            $table->decimal('remise_pourcentage', 5, 2)->nullable()->after('remise'); // remise choisie à la caisse (5, 10… %)
        });
        Schema::table('devis', function (Blueprint $table) {
            $table->string('reference_client')->nullable()->after('objet');
        });
    }

    public function down(): void
    {
        Schema::table('devis', fn (Blueprint $table) => $table->dropColumn('reference_client'));
        Schema::table('ventes', fn (Blueprint $table) => $table->dropColumn(['reference_client', 'remise_pourcentage']));
        Schema::table('vente_lignes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conditionnement_id');
            $table->dropColumn('facteur');
        });
    }
};
