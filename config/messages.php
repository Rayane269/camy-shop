<?php

/*
 * Modèles des messages WhatsApp envoyés aux clients. Modifiables librement.
 * Variables : :client :boutique :telephone :numero :montant :reste :date :echeance :objet :validite :acompte
 */
return [
    'merci' => 'Bonjour :client, merci pour votre achat chez :boutique (n° :numero, :montant). '
        .'Gardez votre ticket pour tout échange. À bientôt ! :telephone',

    'relance_facture' => 'Bonjour :client, sauf erreur de notre part, il reste :reste à régler sur la facture :numero du :date:echeance. '
        .'Vous pouvez payer à la librairie ou par Huri Money / MVola. Merci ! :boutique — :telephone',

    'relance_client' => 'Bonjour :client, sauf erreur de notre part, votre compte chez :boutique présente un solde de :reste. '
        .'Merci de nous contacter pour le règlement. :telephone',

    'devis' => 'Bonjour :client, voici notre facture proforma :numero « :objet » d\'un montant de :montant, valable jusqu\'au :validite. '
        .'Nous restons à votre disposition. :boutique — :telephone',

    'commande_prete' => 'Bonjour :client, votre commande :numero est prête à la librairie (:montant, déjà versé : :acompte, reste : :reste). '
        .'Vous pouvez passer la récupérer. :boutique — :telephone',
];
