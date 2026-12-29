<?php

// Application settings for the HRMS port.
// Replaces: hrms-java/HRMS/src/java/com/glosev/hrs/controller/AuthController.java (hard-coded email domains)

return [

    /*
    |--------------------------------------------------------------------------
    | Allowed registration email domains
    |--------------------------------------------------------------------------
    |
    | Only addresses on these domains may register: glosev.com and gmail.com
    | (28 Dec 2026, on request). To change it, set ALLOWED_EMAIL_DOMAINS in .env
    | as a comma-separated list; a value there replaces this one.
    | This applies to registration only, not to logging in. A new registration
    | also needs the Superadmin's approval before its activation link is sent.
    |
    */

    'allowed_email_domains' => array_values(array_filter(array_map(
        fn (string $domain) => strtolower(ltrim(trim($domain), '@')),
        explode(',', (string) env('ALLOWED_EMAIL_DOMAINS', 'glosev.com,gmail.com'))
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

    /*
    |--------------------------------------------------------------------------
    | User manual
    |--------------------------------------------------------------------------
    |
    | The staff user manual (29 Dec 2026, on request), linked from My Profile.
    | Path inside storage/app/private/uploads. Media files open for every
    | signed-in user. To publish a new edition, replace the file on the server
    | under the same name. When the file is missing, My Profile shows no link.
    |
    */

    'user_manual' => 'Media/Glosev HRMS User Manual.pdf',

];
