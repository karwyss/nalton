<?php
/**
 * Eksport zapytań do CSV
 * Plik: admin/export.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../config.php';

session_start();
if (!isset($_SESSION['nalton_admin'])) {
    header('Location: ' . dirname($_SERVER['PHP_SELF'])); exit;
}

try {
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) { die('DB error'); }

$rows = $pdo->query("SELECT id,imie,telefon,email,usluga,wiadomosc,status,notatka,created_at FROM zapytania ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

$filename = 'nalton_zapytania_' . date('Y-m-d') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');

$out = fopen('php://output', 'w');
// BOM dla Excel (polskie znaki)
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['ID','Imię','Telefon','Email','Usługa','Wiadomość','Status','Notatka','Data'], ';');

foreach ($rows as $r) {
    fputcsv($out, [
        $r['id'], $r['imie'], $r['telefon'], $r['email'] ?? '',
        $r['usluga'], $r['wiadomosc'] ?? '', $r['status'],
        $r['notatka'] ?? '', $r['created_at']
    ], ';');
}
fclose($out);
