<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employes', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('telephone')->nullable();
            $table->string('poste')->nullable();                 // vendeur, technicien, magasinier, gardien…
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete(); // compte dans l'application
            $table->decimal('salaire_base', 14, 2)->default(0);   // mensuel, en KMF
            $table->date('date_embauche')->nullable();
            $table->boolean('actif')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('pointages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employe_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('statut');
            $table->time('arrivee')->nullable();
            $table->time('depart')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('saisi_par')->nullable()->constrained('users')->nullOnDelete(); // null = automatique (connexion)
            $table->timestamps();
            $table->unique(['employe_id', 'date']);
            $table->index('date');
        });

        Schema::create('paies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employe_id')->constrained()->restrictOnDelete();
            $table->char('mois', 7);                              // 2026-11
            $table->decimal('salaire_base', 14, 2);
            $table->decimal('jours_absence', 5, 1)->default(0);
            $table->decimal('retenue_absences', 14, 2)->default(0);
            $table->decimal('primes', 14, 2)->default(0);
            $table->string('motif_primes')->nullable();
            $table->decimal('avances', 14, 2)->default(0);
            $table->decimal('net', 14, 2)->default(0);
            $table->string('statut')->default('brouillon');       // brouillon | payee
            $table->date('payee_le')->nullable();
            $table->foreignId('compte_id')->nullable()->constrained('comptes_tresorerie')->restrictOnDelete();
            $table->foreignId('operation_id')->nullable()->constrained('operations_tresorerie')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['employe_id', 'mois']);
        });

        Schema::create('avances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employe_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->decimal('montant', 14, 2);
            $table->string('motif')->nullable();
            $table->foreignId('compte_id')->constrained('comptes_tresorerie')->restrictOnDelete();
            $table->foreignId('operation_id')->nullable()->constrained('operations_tresorerie')->nullOnDelete();
            $table->foreignId('paie_id')->nullable()->constrained('paies')->nullOnDelete(); // déduite sur ce salaire
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avances');
        Schema::dropIfExists('paies');
        Schema::dropIfExists('pointages');
        Schema::dropIfExists('employes');
    }
};
