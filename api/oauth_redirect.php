<?php
// api/oauth_redirect.php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/oauth.php';

$provider = $_GET['provider'] ?? '';

if ($provider === 'google' && isGoogleOAuthEnabled()) {
    // Sinh mã ngẫu nhiên để chống tấn công CSRF thông qua luồng OAuth
    $state = bin2hex(random_bytes(16));
    $_SESSION['oauth_state'] = $state;
    
    $authUrl = "https://accounts.google.com/o/oauth2/v2/auth?" . http_build_query([
        'client_id' => GOOGLE_CLIENT_ID,
        'redirect_uri' => OAUTH_REDIRECT_BASE . '/api/oauth_callback.php',
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => 'google_' . $state,
        'prompt' => 'select_account'
    ]);
    header("Location: $authUrl");
    exit;
}

if ($provider === 'facebook' && isFacebookOAuthEnabled()) {
    // Sinh mã ngẫu nhiên để chống tấn công CSRF thông qua luồng OAuth
    $state = bin2hex(random_bytes(16));
    $_SESSION['oauth_state'] = $state;
    
    $authUrl = "https://www.facebook.com/v12.0/dialog/oauth?" . http_build_query([
        'client_id' => FB_APP_ID,
        'redirect_uri' => OAUTH_REDIRECT_BASE . '/api/oauth_callback.php',
        'state' => 'facebook_' . $state,
        'scope' => 'email,public_profile'
    ]);
    header("Location: $authUrl");
    exit;
}

header("Location: ../index.php");
exit;
?>
