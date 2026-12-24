<?php
#**************************************************************************
#  openSIS is a free student information system for public and non-public
#  schools from Open Solutions for Education, Inc. web: www.os4ed.com
#
#  CADO: "Forgot password?" from the authentik sign-in page.
#
#  Three steps, so that nobody can change someone else's password just by knowing
#  their email address:
#   1. authentik shows the link only after a wrong password for a username that is
#      an email address, signed (HMAC-SHA256 over "host|username|expiry") with the
#      secret shared with this server (/etc/opensis/reset-secret). This page then
#      only EMAILS a confirmation link to that address; the password is unchanged.
#   2. The confirmation link (GET) shows a button. Nothing changes on GET, because
#      mail scanners open links on their own.
#   3. The button (POST) sets a new random password and shows it on the page.
#  The confirmation link is signed over "confirm|host|username|expiry|current
#  password hash": it expires after 30 minutes and dies as soon as the password
#  changes (single use).
#
#  Reachable without signing in (outpost skip_path_regex), so it trusts nothing but
#  valid, unexpired signatures for THIS host, and step 1 answers the same way
#  whether or not the account exists.
#
#  This program is released under the terms of the GNU General Public License as
#  published by the Free Software Foundation, version 2 of the License.
#**************************************************************************
error_reporting(0);
session_start();
include 'Data.php';
include_once 'functions/PasswordHashFnc.php';
include 'lang/language.php';

const SSO_RESET_SECRET_FILE = '/etc/opensis/reset-secret';
const SSO_RESET_MAX_AGE = 900;      // link lifetime (seconds), set by authentik
const SSO_RESET_COOLDOWN = 180;     // at most one confirmation email per account every 3 minutes
const SSO_RESET_CONFIRM_AGE = 1800; // confirmation link lifetime (seconds)
// Instant authentik update: a root service on this server (opensis-authentik-push.path)
// watches this folder and pushes the user's new password hash to authentik.
// Without the folder, the per-minute sync still picks it up (about 2 minutes).
const SSO_RESET_PUSH_DIR = '/var/spool/opensis-authentik-push';

function SsoResetPage($title, $body, $allowForm = false)
{
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; base-uri 'none'; form-action " . ($allowForm ? "'self'" : "'none'") . "; frame-ancestors 'none'");
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex');
    // Same look as the openSIS login page and the authentik sign-in card (450 x 560).
    // Images are embedded: this page is reachable without signing in, and nothing
    // else on the site is.
    $img = function ($path, $mime) {
        $data = @file_get_contents(__DIR__ . '/' . $path);
        return $data === false ? '' : 'data:' . $mime . ';base64,' . base64_encode($data);
    };
    $logo = $img('assets/images/opensis_logo.png', 'image/png');
    $bg = $img('assets/images/login_bg.jpg', 'image/jpeg');
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . htmlspecialchars($title, ENT_QUOTES) . '</title>'
        . '<style>'
        . 'html,body{height:100%}'
        . 'body{margin:0;font-family:Roboto,"Helvetica Neue",Helvetica,Arial,sans-serif;font-size:14px;color:#333;'
        . 'background:#51afc9 ' . ($bg ? 'url(' . $bg . ')' : 'none') . ' center/cover no-repeat fixed;'
        . 'display:flex;align-items:flex-start;justify-content:center}'
        . 'main{width:450px;max-width:calc(100vw - 32px);min-height:560px;margin:64px auto 32px;background:#fff;'
        . 'border-radius:4px;box-shadow:0 0 40px rgba(0,0,0,.3);overflow:hidden;display:flex;flex-direction:column}'
        . '.logo{background:#f4f6f6;padding:16px 0;text-align:center}.logo img{width:168px;height:128px;object-fit:contain}'
        . '.band{background:#dee0e1;color:#3b2c2c;font-size:14px;font-weight:600;line-height:20px;padding:10px 16px;text-align:center}'
        . '.content{padding:24px 40px;flex:1;display:flex;flex-direction:column}'
        . 'h1{font-size:18px;margin:0 0 12px;color:#333}p{line-height:1.5;margin:0 0 12px}.en{color:#6b7280;font-size:13px}'
        . 'a.btn{display:block;margin-top:auto;padding:12px;background:#54be2a;color:#fff;border-radius:40px;'
        . 'text-decoration:none;text-align:center;font-size:16px}a.btn:hover{background:#48a524}'
        . 'form{margin:8px 0 16px}button{width:100%;padding:12px;background:#54be2a;color:#fff;border:0;border-radius:40px;'
        . 'font-size:16px;font-family:inherit;cursor:pointer}button:hover{background:#48a524}'
        . '.pw{font-family:Menlo,Consolas,monospace;font-size:24px;letter-spacing:2px;text-align:center;background:#f4f6f6;'
        . 'border:1px solid #dee0e1;border-radius:4px;padding:14px;margin:0 0 16px;user-select:all}'
        . '</style>'
        . '</head><body><main>'
        . '<div class="logo">' . ($logo ? '<img src="' . $logo . '" alt="CADO">' : '') . '</div>'
        . '<div class="band">Le Centre académique de l\'Outaouais</div>'
        . '<div class="content">' . $body
        . '<a class="btn" href="/">Retour à la connexion</a>'
        . '</div></main></body></html>';
    exit;
}

function SsoResetInvalid()
{
    SsoResetPage('Lien expiré',
        '<h1>Lien invalide ou expiré</h1>'
        . '<p>Retournez à la page de connexion, entrez votre nom d\'utilisateur et votre mot de passe, puis cliquez de nouveau sur « Mot de passe oublié ».</p>');
}

function SsoResetGeneratePassword()
{
    // No look-alike characters (0/O, 1/l/I); random_int is cryptographically secure.
    $alphabet = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $pass = '';
    for ($i = 0; $i < 10; $i++) {
        $pass .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $pass;
}

$secret = is_readable(SSO_RESET_SECRET_FILE) ? trim((string)file_get_contents(SSO_RESET_SECRET_FILE)) : '';
$host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
$now = time();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (strlen($secret) < 32 || !preg_match('/^[a-z0-9.-]+$/', $host)) {
    SsoResetInvalid();
}

function SsoResetDb()
{
    global $DatabaseServer, $DatabaseUsername, $DatabasePassword, $DatabaseName, $DatabasePort;
    mysqli_report(MYSQLI_REPORT_OFF);
    $db = mysqli_connect($DatabaseServer, $DatabaseUsername, $DatabasePassword, $DatabaseName, (int)($DatabasePort ?: 3306));
    if (!$db) {
        SsoResetPage('Erreur', '<h1>Erreur temporaire</h1><p>Veuillez réessayer dans quelques minutes.</p>');
    }
    mysqli_set_charset($db, 'utf8mb4');
    return $db;
}

/** The current password hash of the ONE account with this username, or null. */
function SsoResetCurrentHash($db, $u)
{
    $q = mysqli_prepare($db, 'SELECT PASSWORD FROM login_authentication WHERE USERNAME = ? LIMIT 2');
    mysqli_stmt_bind_param($q, 's', $u);
    mysqli_stmt_execute($q);
    mysqli_stmt_bind_result($q, $hash);
    $hashes = array();
    while (mysqli_stmt_fetch($q)) {
        $hashes[] = (string)$hash;
    }
    mysqli_stmt_close($q);
    return count($hashes) === 1 ? $hashes[0] : null;
}

function SsoResetConfirmSig($secret, $host, $u, $e, $hash)
{
    return hash_hmac('sha256', 'confirm|' . $host . '|' . $u . '|' . $e . '|' . $hash, $secret);
}

function SsoResetValidEmail($u)
{
    return strlen($u) <= 100 && filter_var($u, FILTER_VALIDATE_EMAIL);
}

// ======================= Steps 2 and 3: confirmation link ======================
if (isset($_REQUEST['c'])) {
    $src = ($method === 'POST') ? $_POST : $_GET;
    $u = isset($src['u']) ? (string)$src['u'] : '';
    $e = isset($src['e']) ? (string)$src['e'] : '';
    $c = isset($src['c']) ? strtolower((string)$src['c']) : '';
    if (!in_array($method, array('GET', 'POST'), true) || !SsoResetValidEmail($u)
        || !ctype_digit($e) || strlen($e) > 12 || (int)$e < $now || (int)$e > $now + SSO_RESET_CONFIRM_AGE
        || !preg_match('/^[0-9a-f]{64}$/', $c)) {
        SsoResetInvalid();
    }
    $db = SsoResetDb();
    $current = SsoResetCurrentHash($db, $u);
    // Signed over the CURRENT hash: once the password has changed, the link is dead.
    if ($current === null || !hash_equals(SsoResetConfirmSig($secret, $host, $u, $e, $current), $c)) {
        mysqli_close($db);
        SsoResetInvalid();
    }
    $shown = '<!--email_off-->' . htmlspecialchars($u, ENT_QUOTES) . '<!--/email_off-->';

    if ($method === 'GET') {
        mysqli_close($db);
        SsoResetPage('Nouveau mot de passe',
            '<h1>Nouveau mot de passe</h1>'
            . '<p>Compte : <strong>' . $shown . '</strong></p>'
            . '<p>Cliquez ci-dessous pour obtenir un nouveau mot de passe. Il remplacera votre mot de passe actuel.</p>'
            . '<form method="post" action="SsoPasswordReset.php">'
            . '<input type="hidden" name="u" value="' . htmlspecialchars($u, ENT_QUOTES) . '">'
            . '<input type="hidden" name="e" value="' . htmlspecialchars($e, ENT_QUOTES) . '">'
            . '<input type="hidden" name="c" value="' . htmlspecialchars($c, ENT_QUOTES) . '">'
            . '<button type="submit">Obtenir un nouveau mot de passe</button></form>'
            . '<p>Si vous n\'avez rien demandé, fermez simplement cette page : votre mot de passe actuel reste valide.</p>',
            true);
    }

    // POST: set the new password, only if it is still the hash the link was made for.
    $pass = SsoResetGeneratePassword();
    $hash = GenerateNewHash($pass);
    $q = mysqli_prepare($db, 'UPDATE login_authentication SET PASSWORD = ? WHERE USERNAME = ? AND PASSWORD = ?');
    mysqli_stmt_bind_param($q, 'sss', $hash, $u, $current);
    $ok = mysqli_stmt_execute($q) && mysqli_stmt_affected_rows($q) === 1;
    mysqli_stmt_close($q);
    mysqli_close($db);
    if (!$ok) {
        SsoResetInvalid();
    }
    if (is_dir(SSO_RESET_PUSH_DIR)) {
        @file_put_contents(SSO_RESET_PUSH_DIR . '/' . bin2hex(random_bytes(8)), $u);
    }
    SsoResetPage('Nouveau mot de passe',
        '<h1>Votre nouveau mot de passe</h1>'
        . '<p>Compte : <strong>' . $shown . '</strong></p>'
        . '<div class="pw">' . htmlspecialchars($pass, ENT_QUOTES) . '</div>'
        . '<p>Notez-le maintenant : il ne sera plus affiché. Il fonctionnera dans <strong>quelques secondes</strong>. '
        . 'Vous pourrez ensuite le changer dans le Portail.</p>');
}

// ======================= Step 1: link from the authentik sign-in page ==========
$u = isset($_GET['u']) ? (string)$_GET['u'] : '';
$t = isset($_GET['t']) ? (string)$_GET['t'] : '';
$s = isset($_GET['s']) ? strtolower((string)$_GET['s']) : '';
if ($method !== 'GET' || !ctype_digit($t) || strlen($t) > 12 || !preg_match('/^[0-9a-f]{64}$/', $s)
    || !SsoResetValidEmail($u)) {
    SsoResetInvalid();
}
if ((int)$t < $now || (int)$t > $now + SSO_RESET_MAX_AGE) {
    SsoResetInvalid();
}
if (!hash_equals(hash_hmac('sha256', $host . '|' . $u . '|' . $t, $secret), $s)) {
    SsoResetInvalid();
}

// email_off: stop Cloudflare's email obfuscation (its decoder script is blocked by the CSP)
$shown = '<!--email_off-->' . htmlspecialchars($u, ENT_QUOTES) . '<!--/email_off-->';
$done = '<h1>Courriel envoyé</h1>'
    . '<p>Si ce compte existe, un courriel a été envoyé à <strong>' . $shown . '</strong>.</p>'
    . '<p>Ouvrez-le et cliquez sur le lien pour obtenir un nouveau mot de passe (lien valide 30 minutes). '
    . 'Vérifiez aussi vos courriels indésirables.</p>'
    . '<p>Votre mot de passe actuel reste valide jusque-là.</p>';

// Cooldown per account (also stops a reload from sending again)
$mark = rtrim(sys_get_temp_dir(), '/') . '/opensis-sso-reset-' . hash('sha256', $host . '|' . strtolower($u));
if (is_file($mark) && ($now - (int)filemtime($mark)) < SSO_RESET_COOLDOWN) {
    SsoResetPage('Mot de passe', $done);
}
@touch($mark);

$db = SsoResetDb();
$current = SsoResetCurrentHash($db, $u);
mysqli_close($db);
if ($current !== null) {
    $e = (string)($now + SSO_RESET_CONFIRM_AGE);
    $link = 'https://' . $host . '/SsoPasswordReset.php?' . http_build_query(array(
        'u' => $u, 'e' => $e, 'c' => SsoResetConfirmSig($secret, $host, $u, $e, $current)));
    $body = "Bonjour,\n\n"
        . "Une demande de nouveau mot de passe a été faite pour votre compte du Portail (" . $u . ").\n\n"
        . "Pour obtenir un nouveau mot de passe, ouvrez ce lien (valide 30 minutes) :\n"
        . $link . "\n\n"
        . "Si vous n'avez rien demandé, ignorez ce courriel : votre mot de passe actuel reste valide.\n\n"
        . "Le Centre académique de l'Outaouais\n";
    $headers = "From: Portail CADO <no-reply@cado.ca>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
    mail($u, mb_encode_mimeheader('Nouveau mot de passe du Portail', 'UTF-8'), $body, $headers);
}

SsoResetPage('Mot de passe', $done);
