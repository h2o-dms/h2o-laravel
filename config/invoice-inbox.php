<?php

return [
    'imap_host' => env('H2O_INVOICE_IMAP_HOST'),
    'imap_user' => env('H2O_INVOICE_IMAP_USER'),
    'imap_password' => env('H2O_INVOICE_IMAP_PASSWORD'),
    'google_client_id' => env('H2O_INVOICE_GOOGLE_CLIENT_ID'),
    'google_client_secret' => env('H2O_INVOICE_GOOGLE_CLIENT_SECRET'),
    'google_refresh_token' => env('H2O_INVOICE_GOOGLE_REFRESH_TOKEN'),
    'route_token' => env('H2O_INVOICE_ROUTE_TOKEN'),
    'openai_key' => env('OPENAI_API_KEY'),
    'model' => env('H2O_INVOICE_MODEL', 'gpt-5.4-mini'),
];
