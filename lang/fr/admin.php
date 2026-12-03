<?php

// Page d'administration (AdminController, resources/views/admin.blade.php).
return [
    'title' => 'Site Portrait',
    'menu' => 'Site Portrait',
    'menu_item' => 'Connexion',
    'intro' => 'Connectez cette application à un service qui en assure le suivi (par exemple votre agence web), choisissez les données techniques qu’il peut lire, et déconnectez-la quand vous voulez. Le service ne peut jamais modifier l’application.',
    'back' => 'Retour à :name',
    'back_office' => 'l’administration',

    'connect' => [
        'title' => 'Se connecter à un service',
        'service_url' => 'Adresse du service',
        'find' => 'Rechercher le service',
        'origin' => 'Adresse',
        'description' => 'Description',
        'privacy' => 'Politique de confidentialité',
        'terms' => 'Conditions',
        'contact' => 'Contact',
        'scopes' => 'Données que le service peut lire',
        'scopes_help' => 'En lecture seule, par des appels HTTPS signés. Jamais de secret, d’identifiant, de nom d’hôte, d’adresse IP, de chemin ni de donnée d’utilisateur.',
        'reason' => ':service : :reason',
        'next' => 'Vous serez dirigé vers :service pour vous connecter et approuver la connexion, puis ramené ici.',
        'button' => 'Connecter',
    ],

    'pending' => [
        'title' => 'Connexion en cours',
        'help' => 'Une autorisation auprès de :service attend d’être approuvée (expire :time). Si la page d’approbation a été fermée, annulez et recommencez.',
        'cancel' => 'Annuler',
    ],

    'connected' => [
        'title' => 'Connecté à :service',
        'service' => 'Service',
        'account' => 'Compte',
        'since' => 'Connecté le',
        'confirmation' => 'Confirmation',
        'confirmed' => 'Confirmée par le service',
        'not_confirmed' => 'En attente du service',
        'not_confirmed_help' => 'Le service confirme la connexion en appelant :url, en général dans la minute. Sinon, c’est qu’il ne joint pas l’application : l’adresse doit être publique, en HTTPS, sans redirection, et ne pas être protégée par un mot de passe (htpasswd) ni par un pare-feu. APP_URL doit être cette adresse publique.',
        'last_request' => 'Dernière requête',
    ],

    'scopes' => [
        'title' => 'Données transmises',
        'save' => 'Enregistrer',
    ],

    'scope_descriptions' => [
        'laravel' => 'Version de Laravel, type d’environnement, modes débogage et maintenance, noms des pilotes (cache, files, courriel…), décomptes des files et des tâches planifiées',
        'packages' => 'Paquets Composer installés et leurs versions (sans adresse de dépôt)',
        'server' => 'Famille de système, serveur web, version, extensions et limites de PHP, OPcache, processeur, mémoire et espace disque (sans nom d’hôte, IP ni chemin)',
        'database' => 'Moteur et version de la base, taille totale, nombre et taille des plus grosses tables (sans identifiant, hôte ni préfixe)',
        'storage' => 'Taille des dossiers storage, public et vendor, et des disques locaux (sans chemin ni nom de fichier)',
        'users_counts' => 'Nombre d’utilisateurs, par rôle s’il y en a (jamais de nom, d’identifiant ni de courriel)',
    ],

    'errors' => [
        'title' => 'Erreurs applicatives',
        'help' => 'Décompte quotidien des erreurs et dépréciations journalisées : niveau, classe de l’exception, fichier relatif au projet et ligne. Jamais le message, la trace ni les données de la requête. Envoyé avec les données Laravel.',
        'checkbox' => 'Envoyer aussi le décompte des erreurs à :service',
        'save' => 'Enregistrer',
        'shared' => 'Transmis',
        'by_environment' => 'Activé par SITE_PORTRAIT_ERROR_SERVICES dans l’environnement de l’application.',
        'collecting_since' => 'Décompte depuis le :date.',
        'not_started' => 'la prochaine requête',
        'needs_laravel_scope' => 'Le décompte est envoyé avec les données Laravel : cochez « laravel » dans les données transmises.',
    ],

    'disconnect' => [
        'title' => 'Déconnecter',
        'help' => ':service ne pourra plus rien lire. Les clés de la connexion sont supprimées.',
        'confirm' => 'Se déconnecter de :service ?',
        'button' => 'Déconnecter',
    ],

    'site' => [
        'url' => 'Adresse de cette application',
        'status' => 'Adresse appelée par le service',
        'version' => 'Version du paquet',
        'dev_mode' => 'Le mode développement est actif : HTTP et les hôtes locaux sont acceptés. Ne l’utilisez jamais en production.',
        'not_https' => 'L’adresse de cette application n’est pas en HTTPS : réglez APP_URL (ou SITE_PORTRAIT_URL) sur l’adresse publique en HTTPS.',
    ],

    'notices' => [
        'connected' => 'Connecté. Le service confirmera la connexion dans la minute.',
        'denied' => 'Le service n’a pas approuvé la connexion.',
        'cancelled' => 'La connexion en cours a été annulée.',
        'scopes_saved' => 'Les données transmises sont enregistrées.',
        'errors_on' => 'Le décompte des erreurs est maintenant envoyé au service, à partir de maintenant. Les workers de file redémarrent après leur tâche en cours pour compter aussi.',
        'errors_off' => 'Le décompte des erreurs n’est plus envoyé.',
        'disconnected' => 'Déconnecté ; le service a été prévenu.',
        'disconnected_unnotified' => 'Déconnecté, mais le service n’a pas pu être prévenu.',
    ],

    'failures' => [
        'error' => 'Une erreur s’est produite. Réessayez.',
        'no_service' => 'Entrez l’adresse du service.',
        'no_scope' => 'Choisissez au moins une catégorie de données à transmettre.',
        'already_paired' => 'Cette application est déjà connectée à un service. Déconnectez-la d’abord.',
        'state_mismatch' => 'La demande de connexion a expiré ou n’a pas été lancée depuis cette application. Recommencez.',
        'invalid_code' => 'Le service a renvoyé un code d’autorisation invalide. Recommencez.',
        'invalid_token_response' => 'Le service a renvoyé une réponse invalide. Recommencez.',
        'not_paired' => 'Cette application n’est connectée à aucun service.',
        'invalid_service_url' => 'Cette adresse n’est pas utilisable : il faut une adresse publique en HTTPS.',
        'discovery_failed' => 'Le service est injoignable à cette adresse.',
        'discovery_invalid' => 'Aucun service Site Portrait n’a été trouvé à cette adresse.',
        'discovery_version' => 'Ce service utilise une version du protocole que ce paquet ne prend pas en charge.',
        'discovery_no_scope' => 'Ce service ne lit aucune donnée qu’une application Laravel peut transmettre.',
        'response_too_large' => 'Le service a envoyé une réponse trop volumineuse.',
        'http_error' => 'Le service est injoignable.',
        'service_error' => 'Le service a refusé la demande.',
        'access_denied' => 'La connexion a été refusée sur le service.',
    ],
];
