<?php

use App\Services\TresorerieService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comptes_tresorerie', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('type');                       // especes | banque | mobile_money
            $table->json('modes')->nullable();            // modes de paiement encaissés sur ce compte
            $table->decimal('solde_initial', 14, 2)->default(0);
            $table->date('solde_initial_au')->nullable();
            $table->string('numero')->nullable();         // n° de compte bancaire / n° marchand
            $table->boolean('actif')->default(true);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
        });

        Schema::create('operations_tresorerie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compte_id')->constrained('comptes_tresorerie')->restrictOnDelete();
            $table->date('date_operation');
            $table->decimal('montant', 14, 2);            // + entrée, − sortie
            $table->string('categorie');
            $table->string('libelle');
            $table->string('reference')->nullable();      // n° de transaction, de chèque, de facture…
            $table->nullableMorphs('source');             // Paiement, Retour, SessionCaisse, CommandeAchat
            $table->foreignId('session_caisse_id')->nullable()->constrained('sessions_caisse')->restrictOnDelete(); // sortie du tiroir
            $table->foreignId('fournisseur_id')->nullable()->constrained()->restrictOnDelete();
            $table->uuid('transfert_id')->nullable()->index();
            $table->foreignId('annule_operation_id')->nullable()->constrained('operations_tresorerie')->restrictOnDelete();
            $table->string('justificatif')->nullable();   // photo du reçu
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->index(['compte_id', 'date_operation']);
            $table->index(['categorie', 'date_operation']);
        });

        $now = now();
        DB::table('comptes_tresorerie')->insert([
            ['nom' => 'Caisse du magasin', 'type' => 'especes', 'modes' => json_encode(['especes']), 'ordre' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['nom' => 'Banque', 'type' => 'banque', 'modes' => json_encode(['carte', 'virement', 'cheque']), 'ordre' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['nom' => 'Huri Money', 'type' => 'mobile_money', 'modes' => json_encode(['huri_money']), 'ordre' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['nom' => 'MVola', 'type' => 'mobile_money', 'modes' => json_encode(['mvola']), 'ordre' => 4, 'created_at' => $now, 'updated_at' => $now],
        ]);

        // Reprend l'historique déjà enregistré (paiements, remboursements, écarts de clôture)
        app(TresorerieService::class)->rattraperHistorique();
    }

    public function down(): void
    {
        Schema::dropIfExists('operations_tresorerie');
        Schema::dropIfExists('comptes_tresorerie');
    }
};
