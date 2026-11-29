<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('marques', function (Blueprint $table) {
            $table->id();
            $table->string('nom')->unique();
            $table->timestamps();
        });

        Schema::create('depots', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('code', 20)->unique();
            $table->string('adresse')->nullable();
            $table->boolean('principal')->default(false); // dépôt utilisé par défaut à la caisse
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('produits', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->string('code_barre')->nullable()->unique();
            $table->string('nom');
            $table->text('description')->nullable();
            $table->foreignId('categorie_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('marque_id')->nullable()->constrained('marques')->nullOnDelete();
            $table->string('unite')->default('piece');

            // Fourniture scolaire, manuel / livre, bureautique (papier, cartouches, matériel de bureau)
            $table->string('type')->default('fourniture')->index();

            // Livres et manuels
            $table->string('isbn', 20)->nullable()->index();
            $table->string('auteur')->nullable();
            $table->string('editeur')->nullable();
            $table->string('niveau')->nullable();   // CP, CE1… 6e… Terminale, Université
            $table->string('matiere')->nullable();  // Français, Mathématiques, Arabe…
            $table->unsignedSmallInteger('annee_edition')->nullable();

            // Prix en KMF. prix_achat = coût unitaire moyen pondéré (CUMP), mis à jour à chaque entrée.
            $table->decimal('prix_achat', 14, 2)->default(0);
            $table->decimal('prix_vente', 14, 2)->default(0);   // prix détail
            $table->decimal('prix_gros', 14, 2)->nullable();    // revendeurs, écoles, et tout client à partir de qte_gros
            $table->decimal('qte_gros', 12, 3)->nullable();     // quantité à partir de laquelle le prix gros s'applique

            $table->decimal('seuil_alerte', 12, 3)->default(0);

            $table->string('image')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        // Conditionnements : paquet de 10 cahiers, rame de 500 feuilles, carton de 50 stylos…
        // Chacun peut avoir son code-barre et son prix ; le stock reste compté à l'unité.
        Schema::create('conditionnements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produit_id')->constrained()->cascadeOnDelete();
            $table->string('nom');                              // « Paquet de 10 »
            $table->decimal('quantite', 12, 3);                 // nombre d'unités dans le conditionnement
            $table->string('code_barre')->nullable()->unique();
            $table->decimal('prix_vente', 14, 2);
            $table->decimal('prix_gros', 14, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('fournisseurs', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('pays')->nullable();
            $table->string('contact')->nullable();
            $table->string('telephone')->nullable();
            $table->string('email')->nullable();
            $table->text('adresse')->nullable();
            $table->string('devise', 3)->default('KMF'); // EUR, USD, CNY, AED…
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('type')->default('particulier');
            $table->string('nom');
            $table->string('telephone')->nullable()->index();
            $table->string('email')->nullable();
            $table->string('ile')->nullable();
            $table->string('localite')->nullable(); // ville / village
            $table->text('adresse')->nullable();
            $table->string('nif')->nullable(); // numéro d'identification fiscale (entreprises, administrations)
            $table->string('contact')->nullable(); // personne à contacter (intendant, comptable, directeur…)
            $table->decimal('plafond_credit', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clients');
        Schema::dropIfExists('fournisseurs');
        Schema::dropIfExists('conditionnements');
        Schema::dropIfExists('produits');
        Schema::dropIfExists('depots');
        Schema::dropIfExists('marques');
        Schema::dropIfExists('categories');
    }
};
