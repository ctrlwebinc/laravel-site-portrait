<?php

// Administration page (AdminController, resources/views/admin.blade.php).
return [
    'title' => 'Site Portrait',
    'menu' => 'Site Portrait',
    'menu_item' => 'Connection',
    'intro' => 'Connect this application to a service that monitors it (e.g. your web agency), choose the technical data it may read, and disconnect at any time. The service can never modify the application.',
    'back' => 'Back to :name',
    'back_office' => 'the back office',

    'connect' => [
        'title' => 'Connect to a service',
        'service_url' => 'Address of the service',
        'find' => 'Find the service',
        'origin' => 'Address',
        'description' => 'Description',
        'privacy' => 'Privacy policy',
        'terms' => 'Terms',
        'contact' => 'Contact',
        'scopes' => 'Data the service may read',
        'scopes_help' => 'Read-only, over signed HTTPS calls. Never secrets, credentials, host names, IP addresses, paths or user data.',
        'reason' => ':service: :reason',
        'next' => 'You will be sent to :service to sign in and approve the connection, then brought back here.',
        'button' => 'Connect',
    ],

    'pending' => [
        'title' => 'Connection in progress',
        'help' => 'An authorization with :service is waiting for approval (expires :time). If the approval page was closed, cancel and start again.',
        'cancel' => 'Cancel',
    ],

    'connected' => [
        'title' => 'Connected to :service',
        'service' => 'Service',
        'account' => 'Account',
        'since' => 'Connected on',
        'confirmation' => 'Confirmation',
        'confirmed' => 'Confirmed by the service',
        'not_confirmed' => 'Waiting for the service',
        'not_confirmed_help' => 'The service confirms the connection by calling :url, usually within a minute. If it does not, the service cannot reach the application: the address must be public, in HTTPS, without redirection, and not protected by a password (htpasswd) or a firewall. APP_URL must be this public address.',
        'last_request' => 'Last request',
    ],

    'scopes' => [
        'title' => 'Shared data',
        'save' => 'Save',
    ],

    'scope_descriptions' => [
        'laravel' => 'Laravel version, environment type, debug and maintenance flags, driver names (cache, queue, mail…), queue and scheduler counts',
        'packages' => 'Installed Composer packages with their versions (no repository URLs)',
        'server' => 'OS family, web server, PHP version, extensions and limits, OPcache, CPU, memory and disk space (no host names, IPs or paths)',
        'database' => 'Database engine and version, total size, number and size of the largest tables (no credentials, host or prefix)',
        'storage' => 'Sizes of the storage, public and vendor directories and of local disks (no paths, no file names)',
        'users_counts' => 'Number of users, per role when roles exist (never names, logins or e-mail addresses)',
    ],

    'errors' => [
        'title' => 'Application errors',
        'help' => 'Daily counts of the logged errors and deprecations: level, exception class, file relative to the project and line. Never the message, a stack trace or request data. Sent with the Laravel data.',
        'checkbox' => 'Also send the error counts to :service',
        'save' => 'Save',
        'shared' => 'Shared',
        'by_environment' => 'Enabled by SITE_PORTRAIT_ERROR_SERVICES in the environment of the application.',
        'collecting_since' => 'Counting since :date.',
        'not_started' => 'the next request',
        'needs_laravel_scope' => 'The counts are sent with the Laravel data: tick "laravel" in the shared data.',
    ],

    'disconnect' => [
        'title' => 'Disconnect',
        'help' => ':service will no longer be able to read anything. The keys of the connection are deleted.',
        'confirm' => 'Disconnect from :service?',
        'button' => 'Disconnect',
    ],

    'site' => [
        'url' => 'Address of this application',
        'status' => 'Address called by the service',
        'version' => 'Package version',
        'dev_mode' => 'Development mode is active: HTTP and local hosts are accepted. Never use it in production.',
        'not_https' => 'The address of this application is not HTTPS: set APP_URL (or SITE_PORTRAIT_URL) to the public HTTPS address.',
    ],

    'notices' => [
        'connected' => 'Connected. The service will confirm the connection within a minute.',
        'denied' => 'The service did not approve the connection.',
        'cancelled' => 'The connection in progress was cancelled.',
        'scopes_saved' => 'The shared data were saved.',
        'errors_on' => 'The error counts are now sent to the service, counting from now. Queue workers restart after their current job to count too.',
        'errors_off' => 'The error counts are no longer sent.',
        'disconnected' => 'Disconnected; the service was notified.',
        'disconnected_unnotified' => 'Disconnected, but the service could not be notified.',
    ],

    'failures' => [
        'error' => 'Something went wrong. Please try again.',
        'no_service' => 'Enter the address of the service.',
        'no_scope' => 'Select at least one category of data to share.',
        'already_paired' => 'This application is already connected to a service. Disconnect it first.',
        'state_mismatch' => 'The connection request expired or was not started from this application. Please start again.',
        'invalid_code' => 'The service returned an invalid authorization code. Please start again.',
        'invalid_token_response' => 'The service returned an invalid response. Please start again.',
        'not_paired' => 'This application is not connected to a service.',
        'invalid_service_url' => 'This address cannot be used: it must be a public HTTPS address.',
        'discovery_failed' => 'The service could not be reached at this address.',
        'discovery_invalid' => 'No Site Portrait service was found at this address.',
        'discovery_version' => 'This service uses a version of the protocol this package does not support.',
        'discovery_no_scope' => 'This service reads no data a Laravel application can share.',
        'response_too_large' => 'The service sent a response that is too large.',
        'http_error' => 'The service could not be reached.',
        'service_error' => 'The service refused the request.',
        'access_denied' => 'The connection was declined on the service.',
    ],
];
