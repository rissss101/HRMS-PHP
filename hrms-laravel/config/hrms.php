<?php

// Application settings for the HRMS port.
// Replaces: hrms-java/HRMS/src/java/com/glosev/hrs/controller/AuthController.java (hard-coded email domains)

return [

    /*
    |--------------------------------------------------------------------------
    | Allowed registration email domains
    |--------------------------------------------------------------------------
    |
    | Only addresses on these domains may register. Set ALLOWED_EMAIL_DOMAINS
    | in .env as a comma-separated list, e.g. "glosev.com,gmail.com".
    | This applies to registration only, not to logging in. A new registration
    | also needs the Superadmin's approval before its activation code is sent.
    |
    */

    'allowed_email_domains' => array_values(array_filter(array_map(
        fn (string $domain) => strtolower(ltrim(trim($domain), '@')),
        explode(',', (string) env('ALLOWED_EMAIL_DOMAINS', 'glosev.com'))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Upgrade old password hashes
    |--------------------------------------------------------------------------
    |
    | When true, SHA-256 hashes are replaced with bcrypt on login and new
    | accounts are stored as bcrypt. The Java app cannot read bcrypt: set this
    | to false only if it ever uses the same database as this app.
    |
    */

    'rehash_passwords' => (bool) env('HRMS_REHASH_PASSWORDS', true),

];
