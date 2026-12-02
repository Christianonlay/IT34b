<?php
require_once(__DIR__ . '/../config/config.php');

$client = new Google\Client();
$client->setClientId(GOOGLE_CLIENT_ID);
$client->setClientSecret(GOOGLE_CLIENT_SECRET);
$client->setRedirectUri(GOOGLE_REDIRECT_URI);
$client->addScope('email');
$client->addScope('profile');

// Security: Generate a random state to prevent CSRF attacks

$_SESSION['oauth_state'] = bin2hex(random_bytes(16));
$client->setState($_SESSION['oauth_state']);

// Send the user to Google

header('Location: ' . $client->createAuthUrl());
exit;