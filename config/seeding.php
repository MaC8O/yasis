<?php

return [
    /*
     | An optional CSV of demo passwords for seeded accounts (columns: email, ..., password; the
     | password is the "password" column, or the last one). When it points to a readable file, the
     | seeders give each account listed there that password. Empty or missing: seeding is exactly as
     | it always was. Local use only: the file and its path are never committed.
     */
    'demo_passwords_file' => env('DEMO_PASSWORDS_FILE'),
];
