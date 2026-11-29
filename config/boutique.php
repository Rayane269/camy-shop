<?php

// Informations imprimées sur les tickets, factures et rapports.
// Modifiables dans le fichier .env sans toucher au code.
return [
    'nom' => env('BOUTIQUE_NOM', 'LIBRAIRIE CAMY'),
    'activite' => env('BOUTIQUE_ACTIVITE', 'Livres · Fournitures scolaires · Bureautique'),
    'adresse' => env('BOUTIQUE_ADRESSE', 'Moroni Iroungoudjani, Comores'),
    'telephone' => env('BOUTIQUE_TELEPHONE', '+269 773 01 69 / 333 01 69 / 334 57 53'),
    'email' => env('BOUTIQUE_EMAIL', 'librairiecamy@yahoo.fr'),
    'site' => env('BOUTIQUE_SITE'),
    'nif' => env('BOUTIQUE_NIF'),
    'pied_ticket' => env('BOUTIQUE_PIED_TICKET', 'Merci de votre visite ! Échange sous 48 h sur présentation du ticket.'),
    'devise' => 'KMF',

    // Documents du bureau
    'validite_devis' => (int) env('BOUTIQUE_VALIDITE_DEVIS', 30),       // jours
    'echeance_facture' => (int) env('BOUTIQUE_ECHEANCE_FACTURE', 30),   // jours
    'conditions_devis' => env('BOUTIQUE_CONDITIONS_DEVIS', "Prix en francs comoriens (KMF), sous réserve de disponibilité du stock.\nLivraison sur bon de commande. Paiement à réception de la facture."),
    'banque' => env('BOUTIQUE_BANQUE'),

    // Personnel : jours travaillés par mois (retenue d'une journée d'absence = salaire / jours_par_mois),
    // heure d'ouverture et tolérance pour le pointage automatique à la première connexion du jour.
    'personnel' => [
        'jours_par_mois' => (int) env('PERSONNEL_JOURS_PAR_MOIS', 26),
        'heure_debut' => env('PERSONNEL_HEURE_DEBUT', '08:00'),
        'tolerance_minutes' => (int) env('PERSONNEL_TOLERANCE_MINUTES', 15),
    ],

    // Taux de change proposés par défaut sur les commandes fournisseurs (1 unité = x KMF).
    // L'euro est à parité fixe ; les autres sont indicatifs : ajustez-les sur chaque commande.
    'taux_change' => [
        'KMF' => 1,
        'EUR' => 491.96775,
        'USD' => (float) env('BOUTIQUE_TAUX_USD', 455),
        'MGA' => (float) env('BOUTIQUE_TAUX_MGA', 0.1),   // ariary (Madagascar)
        'TZS' => (float) env('BOUTIQUE_TAUX_TZS', 0.18),  // shilling (Tanzanie)
        'AED' => (float) env('BOUTIQUE_TAUX_AED', 124),
        'CNY' => (float) env('BOUTIQUE_TAUX_CNY', 63),
    ],

    // Adresse qui reçoit le rapport de chaque clôture de caisse (vide = pas d'email)
    'email_rapport' => env('BOUTIQUE_EMAIL_RAPPORT'),

    // Remises proposées à la caisse (pourcentages à choisir, sur le total de la vente)
    'remises' => array_values(array_filter(array_map('floatval', explode(',', env('BOUTIQUE_REMISES', '5,10,15,20,25,30'))))),

    // Remise globale maximale autorisée pour un caissier (en %). Admin et gérant : sans limite.
    'remise_max_caissier' => (float) env('BOUTIQUE_REMISE_MAX_CAISSIER', 30),

    // Retours à la caisse : délai maximal après la vente (heures). Admin et gérant : sans limite.
    'delai_retour_heures' => (int) env('BOUTIQUE_DELAI_RETOUR_HEURES', 48),

    // Année scolaire en cours (listes scolaires) : de septembre à juillet
    'annee_scolaire' => env('BOUTIQUE_ANNEE_SCOLAIRE'),
];
