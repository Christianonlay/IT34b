<?php
require_once(__DIR__ . '/../config/config.php');

// 1. Verify the state to prevent CSRF

if (empty($_GET['state']) || empty($_SESSION['oauth_state']) ||
    !hash_equals($_SESSION['oauth_state'], $_GET['state'])) {
    die('Invalid OAuth state.');
}
unset($_SESSION['oauth_state']);

if (empty($_GET['code'])) {
    header('Location: ' . BASE_URL . '/index.php?error=oauth');
    exit;
}

try {
    // 2. Exchange the code for a token

    $client = new Google\Client();
    $client->setClientId(GOOGLE_CLIENT_ID);
    $client->setClientSecret(GOOGLE_CLIENT_SECRET);
    $client->setRedirectUri(GOOGLE_REDIRECT_URI);

    $client->fetchAccessTokenWithAuthCode($_GET['code']);
    $payload = $client->verifyIdToken();

    if (!$payload || empty($payload['email_verified'])) {
        throw new Exception('Unverified Google account');
    }

    // 3. Extract user info

    $googleId = $payload['sub'];
    $email    = $payload['email'];
    $name     = $payload['name'] ?? 'google_user';
    $avatar   = $payload['picture'] ?? null;

    // 4. Find existing user or link local account

    $stmt = $pdo->prepare('SELECT * FROM users WHERE user_google_id = ? LIMIT 1');
    $stmt->execute([$googleId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE user_email = ? LIMIT 1');
        $stmt->execute([$email]);
        if ($user = $stmt->fetch(PDO::FETCH_ASSOC)) {
            
            // Prepare the default password just in case

            $defaultPassword = password_hash('password123', PASSWORD_DEFAULT);
            
            // If the existing user has no password, we update it alongside the Google ID

            if (empty($user['user_password'])) {
                $pdo->prepare('UPDATE users SET user_google_id = ?, user_auth_provider = ?, user_avatar_url = ?, user_password = ? WHERE user_id = ?')
                    ->execute([$googleId, 'google', $avatar, $defaultPassword, $user['user_id']]);
                
                // Update the $user array in memory so the session gets the new password

                $user['user_password'] = $defaultPassword;
            } else {
                // They already have a password, just link the Google ID

                $pdo->prepare('UPDATE users SET user_google_id = ?, user_auth_provider = ?, user_avatar_url = ? WHERE user_id = ?')
                    ->execute([$googleId, 'google', $avatar, $user['user_id']]);
            }
        }
    }

    // 5. Create a new user if they don't exist

    if (!$user) {
        $base = preg_replace('/[^a-z0-9_]/', '', strtolower($name)) ?: 'guser';
        $base = substr($base, 0, 14);
        $username = $base;
        for ($i = 1; ; $i++) {
            $chk = $pdo->prepare('SELECT 1 FROM users WHERE user_username = ? LIMIT 1');
            $chk->execute([$username]);
            if (!$chk->fetchColumn()) break;
            $username = $base . $i;
        }

        // Add default password hashed with BCRYPT

        $defaultPassword = password_hash('password123', PASSWORD_DEFAULT);
        
        $pdo->prepare(
            'INSERT INTO users (user_email, user_username, user_password, user_google_id, user_auth_provider, user_avatar_url, user_role)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$email, $username, $defaultPassword, $googleId, 'google', $avatar, 'user']);

        $stmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
        $stmt->execute([$pdo->lastInsertId()]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$user) throw new Exception('Failed to create user');

    // 6. Log the user in

    $_SESSION['user_id']       = (int)$user['user_id'];
    $_SESSION['user_email']    = $user['user_email'];
    $_SESSION['user_username'] = $user['user_username'];
    $_SESSION['user_role']     = $user['user_role'];
    session_regenerate_id(true);

    logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'], 'login', 'success_google');

    // 7. Redirect to the dashboard

    header('Location: ' . BASE_URL . '/app/' . $_SESSION['user_role'] . '/index.php');
    exit;

} catch (Throwable $e) {
    // TEMPORARY DEBUGGING: Show error on screen instead of redirecting.

    echo "<h1>OAuth Error</h1>";
    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
    exit;
}