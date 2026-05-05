<?php
// Session configuration
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database Credentials
define('DB_HOST', 'localhost');
define('DB_NAME', 'u3502951_default');
define('DB_USER', 'u3502951_default');
define('DB_PASS', 'CbMYrplm127jH2Ou');

// Steam API Credentials
define('STEAM_API_KEY', '3E420E2CBE3E3C92742D5B692DCD24D8');
define('STEAM_RETURN_URL', 'http://' . $_SERVER['HTTP_HOST'] . '/auth_handler.php?type=steam');

// Faceit OAuth2 Credentials
define('FACEIT_CLIENT_ID', '0c8e20f8-a6b9-4484-87ca-46661760ff78');
define('FACEIT_CLIENT_SECRET', 'Key_GKHARbTlwu');
define('FACEIT_REDIRECT_URI', 'http://' . $_SERVER['HTTP_HOST'] . '/auth_handler.php?type=faceit');

// Faceit Data API Key (Server-side)
define('FACEIT_SERVER_KEY', '2cf47371-203f-42b4-9ecf-1be2e8114624');

// Application Settings
define('SITE_NAME', 'Elais Finder');
define('SITE_URL', 'http://' . $_SERVER['HTTP_HOST']);

// Security: CSRF Protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}