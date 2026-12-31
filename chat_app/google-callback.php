<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/** Base64URL decode helper for JWT/JWKS. */
function google_base64url_decode(string $data): string {
    $remainder = strlen($data) % 4;
    if ($remainder !== 0) {
        $data .= str_repeat('=', 4 - $remainder);
    }
    $decoded = base64_decode(strtr($data, '-_', '+/'), true);
    return $decoded === false ? '' : $decoded;
}

/** Encode ASN.1 DER length. */
function google_der_length(int $length): string {
    if ($length <= 0x7F) {
        return chr($length);
    }
    $bytes = ltrim(pack('N', $length), "\x00");
    return chr(0x80 | strlen($bytes)) . $bytes;
}

/** Convert JWK RSA modulus (n) and exponent (e) into a PEM public key. */
function google_jwk_to_pem(array $jwk): ?string {
    if (($jwk['kty'] ?? '') !== 'RSA' || empty($jwk['n']) || empty($jwk['e'])) {
        return null;
    }
    $modulus  = google_base64url_decode((string)$jwk['n']);
    $exponent = google_base64url_decode((string)$jwk['e']);
    if ($modulus === '' || $exponent === '') {
        return null;
    }
    if (ord($modulus[0]) > 0x7F) {
        $modulus = "\x00" . $modulus;
    }
    if (ord($exponent[0]) > 0x7F) {
        $exponent = "\x00" . $exponent;
    }

    $modInt = "\x02" . google_der_length(strlen($modulus)) . $modulus;
    $expInt = "\x02" . google_der_length(strlen($exponent)) . $exponent;
    $rsaSeq = "\x30" . google_der_length(strlen($modInt . $expInt)) . $modInt . $expInt;

    // rsaEncryption OID (1.2.840.113549.1.1.1) + NULL
    $algId  = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
    $bitStr = "\x03" . google_der_length(strlen($rsaSeq) + 1) . "\x00" . $rsaSeq;
    $spki   = "\x30" . google_der_length(strlen($algId . $bitStr)) . $algId . $bitStr;

    return "-----BEGIN PUBLIC KEY-----\n"
        . chunk_split(base64_encode($spki), 64, "\n")
        . "-----END PUBLIC KEY-----\n";
}

/** cURL helper reusing app SSL CA bundle configuration. */
function make_curl_request(string $url, string $method = 'GET', $postFields = null, array $headers = []): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, GOOGLE_OAUTH_TIMEOUT);

    if (strtoupper($method) === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($postFields !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($postFields) ? http_build_query($postFields) : $postFields);
        }
    }
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }

    apply_curl_ssl($ch);

    $response = curl_exec($ch);
    if ($response === false) {
        $errorMsg = curl_error($ch);
        curl_close($ch);
        throw new Exception('cURL Error: ' . $errorMsg);
    }

    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['code' => $httpCode, 'data' => json_decode($response, true), 'raw' => $response];
}

/**
 * Verify Google ID token (JWT) server-side via JWKS RS256 signature,
 * issuer, audience, expiry, nonce, and email_verified.
 */
function verify_google_id_token(string $idToken, string $expectedNonce = ''): array {
    if (!function_exists('openssl_verify')) {
        throw new Exception('PHP OpenSSL extension is required for ID token verification.');
    }

    $parts = explode('.', $idToken);
    if (count($parts) !== 3) {
        throw new Exception('Malformed Google ID token.');
    }

    [$headerB64, $payloadB64, $sigB64] = $parts;
    $header    = json_decode(google_base64url_decode($headerB64), true);
    $payload   = json_decode(google_base64url_decode($payloadB64), true);
    $signature = google_base64url_decode($sigB64);

    if (!is_array($header) || !is_array($payload) || $signature === '') {
        throw new Exception('Invalid Google ID token encoding.');
    }
    if (($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) {
        throw new Exception('Unsupported Google ID token algorithm.');
    }

    $jwksRes = make_curl_request(GOOGLE_JWKS_URL, 'GET');
    if ($jwksRes['code'] !== 200 || !is_array($jwksRes['data']) || empty($jwksRes['data']['keys'])) {
        throw new Exception('Could not fetch Google signing keys.');
    }

    $matchedPem = null;
    foreach ($jwksRes['data']['keys'] as $jwk) {
        if (is_array($jwk) && ($jwk['kid'] ?? '') === $header['kid']) {
            $matchedPem = google_jwk_to_pem($jwk);
            break;
        }
    }
    if ($matchedPem === null) {
        throw new Exception('Google signing key not found.');
    }

    if (openssl_verify($headerB64 . '.' . $payloadB64, $signature, $matchedPem, OPENSSL_ALGO_SHA256) !== 1) {
        throw new Exception('Google ID token signature verification failed.');
    }

    $iss = (string)($payload['iss'] ?? '');
    if (!in_array($iss, ['https://accounts.google.com', 'accounts.google.com'], true)) {
        throw new Exception('Invalid Google token issuer.');
    }

    $aud = (string)($payload['aud'] ?? '');
    if ($aud === '' || !hash_equals(GOOGLE_CLIENT_ID, $aud)) {
        throw new Exception('Invalid Google token audience.');
    }

    $now = time();
    $exp = (int)($payload['exp'] ?? 0);
    $iat = (int)($payload['iat'] ?? 0);
    if ($exp <= ($now - 60) || $iat > ($now + 300)) {
        throw new Exception('Google authentication token has expired.');
    }

    if ($expectedNonce !== '') {
        $tokenNonce = (string)($payload['nonce'] ?? '');
        if ($tokenNonce === '' || !hash_equals($expectedNonce, $tokenNonce)) {
            throw new Exception('Invalid Google authentication nonce.');
        }
    }

    if (empty($payload['sub']) || empty($payload['email'])) {
        throw new Exception('Missing required profile information from Google.');
    }
    if (empty($payload['email_verified'])) {
        throw new Exception('Your Google email address is not verified.');
    }

    return $payload;
}

// 1. Handle user cancellation or errors from Google
if (isset($_GET['error'])) {
    $msg = $_GET['error'] === 'access_denied'
        ? 'Google Sign-In was cancelled.'
        : 'Google Sign-In failed. Please try again.';
    set_flash('warning', $msg);
    header('Location: index.php');
    exit;
}

// 2. Validate CSRF state token (and retrieve OIDC nonce)
$savedState    = (string)($_SESSION['oauth_state'] ?? '');
$expectedNonce = (string)($_SESSION['oauth_nonce'] ?? '');
$receivedState = (string)($_GET['state'] ?? '');
unset($_SESSION['oauth_state'], $_SESSION['oauth_nonce']);

if ($savedState === '' || $receivedState === '' || !hash_equals($savedState, $receivedState)) {
    set_flash('danger', 'Invalid or expired Google Sign-In session. Please try again.');
    header('Location: index.php');
    exit;
}

$authCode = (string)($_GET['code'] ?? '');
if ($authCode === '') {
    set_flash('danger', 'Missing authorization code from Google.');
    header('Location: index.php');
    exit;
}

try {
    // 3. Exchange authorization code for access token & ID token
    $tokenRes = make_curl_request(GOOGLE_TOKEN_URL, 'POST', [
        'code'          => $authCode,
        'client_id'     => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri'  => GOOGLE_REDIRECT_URI,
        'grant_type'    => 'authorization_code'
    ], ['Content-Type: application/x-www-form-urlencoded']);

    $tokenData = is_array($tokenRes['data']) ? $tokenRes['data'] : [];
    if ($tokenRes['code'] !== 200 || (empty($tokenData['access_token']) && empty($tokenData['id_token']))) {
        $desc = $tokenData['error_description'] ?? 'Unable to retrieve access token from Google.';
        throw new Exception((string)$desc);
    }

    $accessToken = (string)($tokenData['access_token'] ?? '');
    $idToken     = (string)($tokenData['id_token'] ?? '');

    // 4. Verify ID token server-side (RS256 via JWKS + nonce + email_verified)
    $profile = [];
    if ($idToken !== '') {
        $profile = verify_google_id_token($idToken, $expectedNonce);
    }

    // Fallback or enrich name/picture from UserInfo endpoint
    if (empty($profile) && $accessToken !== '') {
        $userRes = make_curl_request(GOOGLE_USERINFO_URL, 'GET', null, [
            'Authorization: Bearer ' . $accessToken
        ]);
        if ($userRes['code'] !== 200 || !is_array($userRes['data'])) {
            throw new Exception('Could not fetch Google user profile.');
        }
        $info = $userRes['data'];
        if (empty($info['sub']) || empty($info['email']) || empty($info['email_verified'])) {
            throw new Exception('Google profile information is incomplete or email is not verified.');
        }
        $profile = $info;
    } elseif ($accessToken !== '' && (empty($profile['name']) || empty($profile['picture']))) {
        $userRes = make_curl_request(GOOGLE_USERINFO_URL, 'GET', null, [
            'Authorization: Bearer ' . $accessToken
        ]);
        if ($userRes['code'] === 200 && is_array($userRes['data']) && ($userRes['data']['sub'] ?? '') === ($profile['sub'] ?? '')) {
            $profile['name']    = $profile['name'] ?? ($userRes['data']['name'] ?? '');
            $profile['picture'] = $profile['picture'] ?? ($userRes['data']['picture'] ?? '');
        }
    }

    if (empty($profile['sub']) || empty($profile['email'])) {
        throw new Exception('Google profile information is incomplete.');
    }

    $googleId = (string)$profile['sub'];
    $email    = strtolower(trim((string)$profile['email']));
    $name     = trim((string)($profile['name'] ?? ''));
    $picture  = (string)($profile['picture'] ?? '');

    if ($name === '') {
        $name = strstr($email, '@', true) ?: 'User';
    }

    // 5. Database Logic: Check if user already registered with Google ID or Email
    $stmt = $pdo->prepare("SELECT * FROM users WHERE google_id = ?");
    $stmt->execute([$googleId]);
    $user = $stmt->fetch();
    $isNew = false;

    if (!$user) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            $update = $pdo->prepare("UPDATE users SET google_id = ?, picture = COALESCE(NULLIF(?, ''), picture), last_login = NOW() WHERE id = ?");
            $update->execute([$googleId, $picture, $user['id']]);
        }
    }

    if ($user) {
        $userId = (int)$user['id'];
        $displayName = !empty($user['name']) ? $user['name'] : $name;
        $userAvatar = !empty($picture) ? $picture : ($user['picture'] ?? '');

        $update = $pdo->prepare("UPDATE users SET picture = COALESCE(NULLIF(?, ''), picture), last_login = NOW() WHERE id = ?");
        $update->execute([$picture, $userId]);
    } else {
        $insert = $pdo->prepare("INSERT INTO users (google_id, name, email, picture, last_login) VALUES (?, ?, ?, ?, NOW())");
        $insert->execute([$googleId, $name, $email, $picture]);
        $userId = (int)$pdo->lastInsertId();
        $displayName = $name;
        $userAvatar = $picture;
        $isNew = true;
    }

    // 6. Set user session
    session_regenerate_id(true);
    $_SESSION['user_id']         = $userId;
    $_SESSION['username']        = $displayName;
    $_SESSION['email']           = $email;
    $_SESSION['mobile']          = $user['mobile'] ?? '';
    $_SESSION['mobile_verified'] = (int)($user['mobile_verified'] ?? 0);
    $_SESSION['avatar']          = $userAvatar;

    set_flash('success', $isNew ? "Registration successful! Welcome to the chat, {$displayName}." : "Welcome back, {$displayName}!");
    header('Location: chat.php');
    exit;

} catch (Throwable $e) {
    error_log('Google authentication error: ' . $e->getMessage());
    set_flash('danger', 'Google sign-in could not be completed. Please try again.');
    header('Location: index.php');
    exit;
}
