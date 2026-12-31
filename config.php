<?php
// Copy this file to config.php and update values before running locally.
return [
    'app_name' => 'PawPath',
    'base_url' => 'http://localhost/pawpath',
    'db_dsn' => 'mysql:host=127.0.0.1;dbname=pawpath;charset=utf8mb4',
    'db_user' => 'root',
    'db_password' => '',
    // Create OAuth credentials at Google Cloud Console, then add this exact callback URL.
    'google_client_id' => 'YOUR_GOOGLE_CLIENT_ID',
    'google_client_secret' => 'YOUR_GOOGLE_CLIENT_SECRET',
    // Keep false outside local development. Demo access exists only to make marking possible without OAuth keys.
    'allow_demo_login' => true,
    'uploads_path' => __DIR__ . '/uploads',
    'max_upload_bytes' => 5 * 1024 * 1024,
    'admin_user' => 'admin',
    'admin_password' => 'PawPathAdmin!2026',
];
