<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quantité actuelle par produit et par dépôt. Ne jamais modifier directement :
        // toujours passer par App\Services\StockService pour garder l'historique.
        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('depot_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantite', 12, 3)->default(0);
            $table->timestamps();
            $table->unique(['produit_id', 'depot_id']);
        });

        // Journal de tous les mouvements : c'est la source de vérité du stock.
        Schema::create('mouvements_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produit_id')->constrained()->restrictOnDelete();
            $table->foreignId('depot_id')->constrained()->restrictOnDelete();
            $table->string('type');
            $table->decimal('quantite', 12, 3);       // signée : + entrée, − sortie
            $table->decimal('cout_unitaire', 14, 2)->nullable();
            $table->decimal('stock_apres', 12, 3);
            $table->nullableMorphs('source');           // vente, réception, retour, inventaire…
            $table->string('motif')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['produit_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mouvements_stock');
        Schema::dropIfExists('stocks');
    }
};
