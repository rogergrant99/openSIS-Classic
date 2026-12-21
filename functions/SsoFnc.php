<?php
#**************************************************************************
#  authentik single sign-on (CADO)
#
#  openSIS sits behind the authentik proxy outpost. After authentik signs a
#  user in, the outpost forwards every request with these headers:
#    X-authentik-username  the authentik username (= openSIS username, set by
#                          the nightly openSIS -> authentik sync)
#    X-Opensis-Key         "staff:<id>", "parent:<id>" or "student:<id>"
#                          (user attribute additionalHeaders, set by the sync)
#
#  SSO is active ONLY when the web server sets OPENSIS_SSO=1, which is done
#  solely in the Apache vhost that is reachable through the outpost
#  (127.0.0.1:8081). Any other vhost ignores these headers completely.
#
#  A client cannot pick another account by sending these headers itself:
#  each header must hold exactly one well-formed value (a value the outpost
#  appended to would contain ", " and is rejected), and the openSIS username
#  of the selected account must equal the authentik username.
#**************************************************************************

function SsoEnabled()
{
    return (isset($_SERVER['OPENSIS_SSO']) && $_SERVER['OPENSIS_SSO'] === '1')
        || getenv('OPENSIS_SSO') === '1';
}

/**
 * The openSIS account authentik signed in, or null.
 * @return array|null ['username', 'role', 'user_id', 'profile_id']
 */
function SsoIdentity()
{
    static $resolved = false, $identity = null;
    if ($resolved)
        return $identity;
    $resolved = true;

    if (!SsoEnabled())
        return null;

    $ak_user = isset($_SERVER['HTTP_X_AUTHENTIK_USERNAME']) ? $_SERVER['HTTP_X_AUTHENTIK_USERNAME'] : '';
    $key = isset($_SERVER['HTTP_X_OPENSIS_KEY']) ? $_SERVER['HTTP_X_OPENSIS_KEY'] : '';

    if ($ak_user === '' || strlen($ak_user) > 150 || strpos($ak_user, ', ') !== false
        || preg_match('/[\x00-\x1f\x7f]/', $ak_user))
        return null;
    if (!preg_match('/^(staff|parent|student):([0-9]{1,10})$/', $key, $m))
        return null;

    $role = $m[1];
    $user_id = (int) $m[2];
    if ($role == 'student')
        $profile_cond = 'PROFILE_ID=3';
    elseif ($role == 'parent')
        $profile_cond = 'PROFILE_ID=4';
    else
        $profile_cond = 'PROFILE_ID NOT IN (3,4)';

    $rows = DBGet(DBQuery('SELECT USER_ID,PROFILE_ID,USERNAME FROM login_authentication WHERE USER_ID=' . $user_id . ' AND ' . $profile_cond));
    if (count($rows) != 1)
        return null;
    $row = $rows[1];
    if (strcasecmp(trim($row['USERNAME']), trim($ak_user)) !== 0)
        return null;

    $identity = array(
        'username' => $row['USERNAME'],
        'role' => $role,
        'user_id' => $user_id,
        'profile_id' => $row['PROFILE_ID'],
    );
    return $identity;
}

/**
 * When the outpost's current token was issued (the "iat" of the X-authentik-jwt
 * header the outpost adds), or 0. The outpost sets this header itself; a value
 * a client tried to add would come out combined (", ") and is rejected.
 */
function SsoTokenIssuedAt()
{
    $jwt = isset($_SERVER['HTTP_X_AUTHENTIK_JWT']) ? $_SERVER['HTTP_X_AUTHENTIK_JWT'] : '';
    if ($jwt === '' || strlen($jwt) > 16384 || strpos($jwt, ',') !== false)
        return 0;
    $parts = explode('.', $jwt);
    if (count($parts) != 3)
        return 0;
    $b64 = strtr($parts[1], '-_', '+/');
    $b64 .= str_repeat('=', (4 - strlen($b64) % 4) % 4);
    $claims = json_decode((string) base64_decode($b64, true), true);
    return (is_array($claims) && isset($claims['iat']) && is_numeric($claims['iat'])) ? (int) $claims['iat'] : 0;
}

/**
 * Send the whole window back through authentik (proxy outpost start endpoint),
 * then return to index.php. authentik answers silently if its own session is
 * still alive ("stay signed in"), otherwise it shows the sign-in page.
 */
function SsoReauthenticate()
{
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
    if (!preg_match('/^[a-z0-9.-]+$/i', $host))
        $host = '';
    $url = '/outpost.goauthentik.io/start?rd=' . rawurlencode('https://' . $host . '/index.php');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>openSIS</title></head><body>';
    echo '<script>window.top.location.href = ' . json_encode($url) . ';</script>';
    echo '<noscript><a href="' . htmlspecialchars($url, ENT_QUOTES) . '" target="_top">Se connecter</a></noscript>';
    echo '</body></html>';
    exit;
}

/** Ends the authentik session too (proxy outpost endpoint). */
function SsoSignOutUrl()
{
    return '/outpost.goauthentik.io/sign_out';
}

/** Shown instead of the openSIS login form when SSO is on but no account matches. */
function SsoNoAccountPage($errors)
{
    $title = function_exists('Config') ? Config('TITLE') : 'openSIS';
    echo '<!DOCTYPE html><html><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>' . htmlspecialchars($title) . '</title></head>';
    echo '<body style="font-family:Arial,sans-serif;max-width:560px;margin:80px auto;padding:0 20px;color:#222">';
    echo '<h2>' . htmlspecialchars($title) . '</h2>';
    if (!empty($errors)) {
        foreach ($errors as $e)
            echo '<p style="color:#b00020">' . strip_tags($e) . '</p>';
    } else {
        echo "<p>Aucun compte openSIS actif n'est associé à cette connexion.</p>";
        echo '<p>No active openSIS account is linked to this sign-in.</p>';
    }
    echo '<p><a href="' . SsoSignOutUrl() . '" target="_top" style="display:inline-block;padding:10px 18px;background:#1e88e5;color:#fff;text-decoration:none;border-radius:4px">';
    echo 'Se déconnecter / Sign out</a></p>';
    echo '</body></html>';
}

/** Real client IP: the tunnel vhost sets REMOTE_ADDR from CF-Connecting-IP. */
function ClientIp()
{
    return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
}
