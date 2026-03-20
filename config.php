<?php
/**
 * ================================================================
 *  NALTON WADOWICE – Konfiguracja
 *  Plik: config.php
 * ================================================================
 *  LOKALNIE (XAMPP):  ustaw środowisko na 'local'
 *  NA HOSTINGER:      ustaw środowisko na 'production'
 *  Nigdy nie wgrywaj tego pliku publicznie – dodaj do .htaccess!
 * ================================================================
 */

define('ENV', 'local'); // 'local' | 'production'

// ----------------------------------------------------------------
//  BAZA DANYCH
// ----------------------------------------------------------------
if (ENV === 'local') {
    // XAMPP – domyślne ustawienia
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'nalton_db');
    define('DB_USER', 'root');
    define('DB_PASS', '');          // XAMPP domyślnie puste hasło
    define('DB_CHARSET', 'utf8mb4');
} else {
    // HOSTINGER – uzupełnij po założeniu bazy w panelu hPanel
    define('DB_HOST', 'localhost');              // na Hostinger zawsze localhost
    define('DB_NAME', 'u123456789_nalton');      // ← zmień na swoją nazwę bazy
    define('DB_USER', 'u123456789_nalton_user'); // ← zmień na swój login MySQL
    define('DB_PASS', 'TwojeHasloMySQL');        // ← zmień na swoje hasło MySQL
    define('DB_CHARSET', 'utf8mb4');
}

// ----------------------------------------------------------------
//  MAIL – adres na który trafiają zgłoszenia z formularza
// ----------------------------------------------------------------
define('MAIL_TO',      'twoj@email.pl');          // ← zmień na swój e-mail
define('MAIL_FROM',    'noreply@nalton-wadowice.pl');
define('MAIL_SUBJECT', 'Nowe zapytanie – Nalton Wadowice');

// ----------------------------------------------------------------
//  BEZPIECZEŃSTWO
// ----------------------------------------------------------------
define('ALLOWED_ORIGIN', ENV === 'local'
    ? 'http://localhost'                          // adres lokalny (działa dla dowolnego podfolderu)
    : 'https://nalton-wadowice.pl'               // ← zmień na swoją domenę
);
define('RATE_LIMIT_MAX',     5);   // max zgłoszeń z jednego IP
define('RATE_LIMIT_WINDOW', 3600); // w ciągu ilu sekund (1h)
