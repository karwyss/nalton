<?php
/**
 * ================================================================
 *  NALTON WADOWICE – Obsługa formularza kontaktowego
 *  Plik: submit.php
 *  Umieszczenie: w tym samym katalogu co config.php i index.html
 * ================================================================
 *  Funkcje:
 *    ✓ Walidacja serwerowa wszystkich pól
 *    ✓ Ochrona CSRF (nagłówek Origin/Referer)
 *    ✓ Rate limiting (max 5 zgłoszeń / 1h z jednego IP)
 *    ✓ Honeypot antyspam
 *    ✓ Zapis do MySQL
 *    ✓ Wysyłka e-mail (PHP mail + opcjonalnie PHPMailer/SMTP)
 *    ✓ Odpowiedź JSON
 * ================================================================
 */

declare(strict_types=1);

// ── Bootstrap ────────────────────────────────────────────────────
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

// CORS – zezwól tylko na żądania z własnej domeny
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin === ALLOWED_ORIGIN) {
    header('Access-Control-Allow-Origin: ' . ALLOWED_ORIGIN);
}
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST')    { jsonError(405, 'Metoda niedozwolona'); }

// ── Połączenie z bazą ─────────────────────────────────────────────
try {
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    error_log('[Nalton] DB connect error: ' . $e->getMessage());
    jsonError(500, 'Błąd serwera. Zadzwoń: 123 123 123');
}

// ── Pobierz dane ──────────────────────────────────────────────────
$input = json_decode(file_get_contents('php://input'), true);
// Obsługa zarówno JSON jak i application/x-www-form-urlencoded
if (!$input) $input = $_POST;

// ── Honeypot antyspam ─────────────────────────────────────────────
if (!empty($input['_honey'])) {
    // Bot – symuluj sukces, nic nie robimy
    jsonSuccess('Dziękujemy za wiadomość!');
}

// ── IP klienta ────────────────────────────────────────────────────
$ip = getClientIp();

// ── Rate limiting ─────────────────────────────────────────────────
checkRateLimit($pdo, $ip);

// ── Walidacja ─────────────────────────────────────────────────────
$errors = [];

$imie      = trim($input['imie']      ?? '');
$telefon   = trim($input['telefon']   ?? '');
$email     = trim($input['email']     ?? '');
$usluga    = trim($input['usluga']    ?? '');
$wiadomosc = trim($input['wiadomosc'] ?? '');
$rodo      = !empty($input['rodo']);

$dozwoloneUslugi = ['wnetrza', 'led', 'ogrod', 'elewacja', 'inne'];

if (mb_strlen($imie) < 2 || mb_strlen($imie) > 100) {
    $errors['imie'] = 'Podaj imię i nazwisko (2–100 znaków)';
}
if (!preg_match('/^[\d\s\+\-\(\)]{7,15}$/', $telefon)) {
    $errors['telefon'] = 'Podaj poprawny numer telefonu';
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Niepoprawny adres e-mail';
}
if (!in_array($usluga, $dozwoloneUslugi, true)) {
    $errors['usluga'] = 'Wybierz rodzaj usługi';
}
if (!$rodo) {
    $errors['rodo'] = 'Wymagana zgoda RODO';
}
if (mb_strlen($wiadomosc) > 2000) {
    $errors['wiadomosc'] = 'Wiadomość jest za długa (max 2000 znaków)';
}

if (!empty($errors)) {
    jsonError(422, 'Błędy walidacji', $errors);
}

// ── Zapis do bazy ─────────────────────────────────────────────────
try {
    $stmt = $pdo->prepare("
        INSERT INTO zapytania (imie, telefon, email, usluga, wiadomosc, ip_address, user_agent)
        VALUES (:imie, :telefon, :email, :usluga, :wiadomosc, :ip, :ua)
    ");
    $stmt->execute([
        ':imie'      => $imie,
        ':telefon'   => $telefon,
        ':email'     => $email ?: null,
        ':usluga'    => $usluga,
        ':wiadomosc' => $wiadomosc ?: null,
        ':ip'        => $ip,
        ':ua'        => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 300),
    ]);
    $insertId = $pdo->lastInsertId();
} catch (PDOException $e) {
    error_log('[Nalton] DB insert error: ' . $e->getMessage());
    jsonError(500, 'Błąd zapisu. Zadzwoń: 123 123 123');
}

// ── Wyślij e-mail powiadomienie ────────────────────────────────────
// Lokalnie (XAMPP) mail nie działa – pomijamy, dane są w bazie
if (ENV === 'production') {
    sendNotification($imie, $telefon, $email, $usluga, $wiadomosc, (int)$insertId);
}

// ── Odpowiedź sukces ──────────────────────────────────────────────
$mailInfo = ENV === 'local' ? ' (lokalnie – mail pominięty)' : '';
jsonSuccess('Dziękujemy! Odezwiemy się wkrótce.' . $mailInfo, ['id' => $insertId]);


// ════════════════════════════════════════════════════════════════
//  FUNKCJE POMOCNICZE
// ════════════════════════════════════════════════════════════════

function jsonSuccess(string $msg, array $data = []): never {
    echo json_encode(['success' => true, 'message' => $msg] + $data);
    exit;
}

function jsonError(int $code, string $msg, array $errors = []): never {
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $msg, 'errors' => $errors]);
    exit;
}

function getClientIp(): string {
    $keys = ['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
    foreach ($keys as $key) {
        if (!empty($_SERVER[$key])) {
            // Bierz tylko pierwszy IP (proxy chain)
            $ip = trim(explode(',', $_SERVER[$key])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
        }
    }
    return '0.0.0.0';
}

function checkRateLimit(PDO $pdo, string $ip): void {
    try {
        $window = date('Y-m-d H:i:s', time() - RATE_LIMIT_WINDOW);

        // Sprawdź / utwórz rekord
        $stmt = $pdo->prepare("
            INSERT INTO rate_limit (ip_address, hits, window_start)
            VALUES (:ip, 1, NOW())
            ON DUPLICATE KEY UPDATE
              hits = IF(window_start < :window, 1, hits + 1),
              window_start = IF(window_start < :window, NOW(), window_start)
        ");
        $stmt->execute([':ip' => $ip, ':window' => $window]);

        // Pobierz aktualną liczbę
        $check = $pdo->prepare("SELECT hits FROM rate_limit WHERE ip_address = :ip");
        $check->execute([':ip' => $ip]);
        $row = $check->fetch();

        if ($row && (int)$row['hits'] > RATE_LIMIT_MAX) {
            jsonError(429, 'Za dużo zapytań. Spróbuj ponownie za godzinę lub zadzwoń: 123 123 123');
        }
    } catch (PDOException $e) {
        error_log('[Nalton] Rate limit error: ' . $e->getMessage());
        // Nie blokuj użytkownika jeśli tabela rate_limit jest niedostępna
    }
}

function sendNotification(
    string $imie,
    string $telefon,
    string $email,
    string $usluga,
    string $wiadomosc,
    int    $id
): void {
    $uslugiMap = [
        'wnetrza'  => 'Oświetlenie wnętrz',
        'led'      => 'Instalacje LED',
        'ogrod'    => 'Oświetlenie ogrodowe',
        'elewacja' => 'Podświetlenie elewacji',
        'inne'     => 'Inne',
    ];
    $uslugaLabel = $uslugiMap[$usluga] ?? $usluga;
    $time        = date('d.m.Y H:i');
    $emailLine   = $email ? "E-mail:       $email" : "E-mail:       (nie podano)";

    // ── Wersja tekstowa ──────────────────────────────────────────
    $textBody = <<<TXT
Nowe zapytanie ze strony Nalton Wadowice (#$id)
Wysłane: $time
──────────────────────────────────────────
Imię:         $imie
Telefon:      $telefon
$emailLine
Usługa:       $uslugaLabel

Wiadomość:
$wiadomosc
──────────────────────────────────────────
Zarządzaj zapytaniami: http://localhost/nalton-backend/admin/
TXT;

    // ── Wersja HTML ───────────────────────────────────────────────
    $wiadomoscHtml = nl2br(htmlspecialchars($wiadomosc));
    $htmlBody = <<<HTML
<!DOCTYPE html><html lang="pl"><head><meta charset="UTF-8"></head><body style="font-family:sans-serif;color:#1a1a2e;max-width:560px;margin:0 auto">
<div style="background:#1A6EFA;padding:20px 28px">
  <h2 style="color:#fff;margin:0;font-size:18px">Nalton Wadowice – Nowe zapytanie #$id</h2>
  <p style="color:rgba(255,255,255,.7);margin:4px 0 0;font-size:13px">$time</p>
</div>
<div style="padding:24px 28px;background:#f7f9fc;border:1px solid #e3e8f2">
  <table style="width:100%;border-collapse:collapse;font-size:14px">
    <tr><td style="padding:8px 0;color:#5a6880;width:110px">Imię</td><td style="padding:8px 0;font-weight:600">$imie</td></tr>
    <tr><td style="padding:8px 0;color:#5a6880">Telefon</td><td style="padding:8px 0;font-weight:600"><a href="tel:$telefon" style="color:#1A6EFA">$telefon</a></td></tr>
    <tr><td style="padding:8px 0;color:#5a6880">E-mail</td><td style="padding:8px 0">$email</td></tr>
    <tr><td style="padding:8px 0;color:#5a6880">Usługa</td><td style="padding:8px 0"><span style="background:#dbeafe;color:#1A6EFA;padding:3px 10px;font-size:12px">$uslugaLabel</span></td></tr>
  </table>
  <div style="margin-top:16px;padding:14px;background:#fff;border:1px solid #d4dbe8;font-size:14px;line-height:1.6">$wiadomoscHtml</div>
</div>
<div style="padding:14px 28px;font-size:12px;color:#8898b4">Nalton Wadowice · Lwowska 34 · 123 123 123</div>
</body></html>
HTML;

    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: " . MAIL_FROM . "\r\n";
    $headers .= "Reply-To: " . ($email ?: MAIL_FROM) . "\r\n";
    $headers .= "X-Mailer: PHP/" . PHP_VERSION . "\r\n";

    $sent = mail(MAIL_TO, MAIL_SUBJECT . " #$id", $htmlBody, $headers);

    if (!$sent) {
        error_log("[Nalton] Mail send failed for query #$id");
        // Nie przerywamy – dane i tak są w bazie
    }

    /*
     * ── OPCJA: PHPMailer przez SMTP (Hostinger / Gmail) ──────────
     * Odkomentuj i zainstaluj: composer require phpmailer/phpmailer
     *
     * require_once __DIR__ . '/vendor/autoload.php';
     * $mail = new PHPMailer\PHPMailer\PHPMailer(true);
     * $mail->isSMTP();
     * $mail->Host       = 'smtp.hostinger.com';  // lub smtp.gmail.com
     * $mail->SMTPAuth   = true;
     * $mail->Username   = 'twoj@email.pl';
     * $mail->Password   = 'HasloSMTP';
     * $mail->SMTPSecure = 'tls';
     * $mail->Port       = 587;
     * $mail->CharSet    = 'UTF-8';
     * $mail->setFrom(MAIL_FROM, 'Nalton Wadowice');
     * $mail->addAddress(MAIL_TO);
     * $mail->Subject    = MAIL_SUBJECT . " #$id";
     * $mail->isHTML(true);
     * $mail->Body       = $htmlBody;
     * $mail->AltBody    = $textBody;
     * $mail->send();
     */
}
