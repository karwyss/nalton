<?php
/**
 * ================================================================
 *  NALTON WADOWICE – Panel administracyjny zapytań
 *  Plik: admin/index.php
 *  URL:  http://localhost/nalton-backend/admin/
 * ================================================================
 *  UWAGA: Przed wdrożeniem na produkcję ZABEZPIECZ ten plik!
 *  Opcje: Basic Auth w .htaccess lub własny login PHP
 * ================================================================
 */

declare(strict_types=1);
require_once __DIR__ . '/../config.php';

// ── Prosta ochrona hasłem (zmień przed wdrożeniem!) ─────────────
define('ADMIN_USER', 'admin');
define('ADMIN_PASS', 'nalton2025'); // ← ZMIEŃ przed wgraniem!

session_start();
$loggedIn = isset($_SESSION['nalton_admin']);

// Login
if (!$loggedIn) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
        if ($_POST['user'] === ADMIN_USER && $_POST['pass'] === ADMIN_PASS) {
            $_SESSION['nalton_admin'] = true;
            header('Location: ' . $_SERVER['PHP_SELF']); exit;
        }
        $loginErr = 'Błędny login lub hasło.';
    }
    showLoginPage($loginErr ?? null);
    exit;
}

// Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: ' . $_SERVER['PHP_SELF']); exit;
}

// ── Połączenie z bazą ─────────────────────────────────────────────
try {
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('<p style="color:red;font-family:monospace">Błąd bazy: ' . htmlspecialchars($e->getMessage()) . '</p>');
}

// ── Zmiana statusu ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_status'])) {
    $id     = (int)$_POST['id'];
    $status = in_array($_POST['status'], ['nowe','w_trakcie','zakonczone'])
              ? $_POST['status'] : 'nowe';
    $notatka = mb_substr(trim($_POST['notatka'] ?? ''), 0, 1000);
    $stmt = $pdo->prepare("UPDATE zapytania SET status=:s, notatka=:n WHERE id=:id");
    $stmt->execute([':s' => $status, ':n' => $notatka, ':id' => $id]);
    header('Location: ' . $_SERVER['PHP_SELF'] . '?updated=' . $id); exit;
}

// ── Usunięcie wpisu ───────────────────────────────────────────────
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $stmt = $pdo->prepare("DELETE FROM zapytania WHERE id=:id");
    $stmt->execute([':id' => (int)$_GET['delete']]);
    header('Location: ' . $_SERVER['PHP_SELF']); exit;
}

// ── Filtrowanie i paginacja ───────────────────────────────────────
$filterStatus = $_GET['status'] ?? '';
$page         = max(1, (int)($_GET['page'] ?? 1));
$perPage      = 20;
$offset       = ($page - 1) * $perPage;

$where  = $filterStatus ? "WHERE status = :status" : "";
$params = $filterStatus ? [':status' => $filterStatus] : [];

$total = $pdo->prepare("SELECT COUNT(*) FROM zapytania $where");
$total->execute($params);
$totalRows = (int)$total->fetchColumn();
$totalPages = (int)ceil($totalRows / $perPage);

$stmt = $pdo->prepare("SELECT * FROM zapytania $where ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$rows = $stmt->fetchAll();

// ── Statystyki ────────────────────────────────────────────────────
$stats = $pdo->query("
    SELECT
      COUNT(*) as total,
      SUM(status='nowe') as nowe,
      SUM(status='w_trakcie') as w_trakcie,
      SUM(status='zakonczone') as zakonczone,
      SUM(DATE(created_at) = CURDATE()) as dzisiaj
    FROM zapytania
")->fetch();

$uslugiMap = ['wnetrza'=>'Wnętrza','led'=>'LED','ogrod'=>'Ogród','elewacja'=>'Elewacja','inne'=>'Inne'];

// ── Widok szczegółowy ─────────────────────────────────────────────
$detail = null;
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $s = $pdo->prepare("SELECT * FROM zapytania WHERE id=:id");
    $s->execute([':id' => (int)$_GET['id']]);
    $detail = $s->fetch();
}

?><!DOCTYPE html>
<html lang="pl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Nalton Admin – Zapytania</title>
<meta name="robots" content="noindex,nofollow">
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  body{font-family:'Segoe UI',system-ui,sans-serif;font-size:14px;background:#f0f4fa;color:#1a2a40}
  a{color:#1A6EFA;text-decoration:none}
  a:hover{text-decoration:underline}

  /* Layout */
  .topbar{background:#0c1120;color:#fff;padding:0 24px;display:flex;align-items:center;justify-content:space-between;height:52px}
  .topbar h1{font-size:15px;font-weight:600;letter-spacing:.03em}
  .topbar span{font-size:12px;color:#8898b4}
  .topbar a.logout{color:#6aaaff;font-size:12px;margin-left:16px}
  .wrap{max-width:1200px;margin:24px auto;padding:0 20px}

  /* Stats */
  .stats{display:grid;grid-template-columns:repeat(5,1fr);gap:12px;margin-bottom:24px}
  .stat-box{background:#fff;border:1px solid #d4dbe8;padding:16px 18px}
  .stat-box .num{font-size:1.8rem;font-weight:700;color:#1A6EFA;line-height:1}
  .stat-box .lbl{font-size:11px;text-transform:uppercase;letter-spacing:.12em;color:#8898b4;margin-top:5px}

  /* Table */
  .card{background:#fff;border:1px solid #d4dbe8;overflow:hidden}
  .card-head{padding:14px 20px;border-bottom:1px solid #e3e8f2;display:flex;align-items:center;gap:12px;flex-wrap:wrap}
  .card-head h2{font-size:13px;font-weight:600;flex:1}
  table{width:100%;border-collapse:collapse}
  th{background:#f7f9fc;padding:10px 14px;text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.1em;color:#5a6880;border-bottom:1px solid #e3e8f2;white-space:nowrap}
  td{padding:10px 14px;border-bottom:1px solid #f0f4fa;vertical-align:top}
  tr:last-child td{border-bottom:none}
  tr:hover td{background:#fafbfe}

  /* Badges */
  .badge{display:inline-block;padding:2px 9px;font-size:11px;font-weight:600;letter-spacing:.04em}
  .badge-nowe      {background:#dbeafe;color:#1d4ed8}
  .badge-w_trakcie {background:#fef3c7;color:#d97706}
  .badge-zakonczone{background:#d1fae5;color:#059669}
  .badge-usluga    {background:#ede9fe;color:#7c3aed}

  /* Buttons */
  .btn{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;font-size:12px;cursor:pointer;border:none;font-family:inherit;font-weight:500}
  .btn-blue{background:#1A6EFA;color:#fff} .btn-blue:hover{background:#3a85ff}
  .btn-sm{padding:4px 10px;font-size:11px}
  .btn-danger{background:#fee2e2;color:#dc2626} .btn-danger:hover{background:#fecaca}
  .btn-outline{background:#fff;border:1px solid #d4dbe8;color:#1a2a40}

  /* Filter */
  select.filter-sel{padding:6px 10px;border:1px solid #d4dbe8;background:#fff;font-size:12px;color:#1a2a40;cursor:pointer}

  /* Detail modal */
  .modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:100;display:flex;align-items:center;justify-content:center}
  .modal{background:#fff;width:100%;max-width:560px;max-height:90vh;overflow-y:auto}
  .modal-head{padding:16px 20px;border-bottom:1px solid #e3e8f2;display:flex;justify-content:space-between;align-items:center}
  .modal-body{padding:20px}
  .field-row{display:grid;grid-template-columns:110px 1fr;gap:8px;padding:8px 0;border-bottom:1px solid #f0f4fa;font-size:13px}
  .field-row:last-child{border:none}
  .field-lbl{color:#8898b4;font-size:11px;text-transform:uppercase;letter-spacing:.1em;padding-top:2px}
  textarea.note-ta{width:100%;border:1px solid #d4dbe8;padding:8px;font-family:inherit;font-size:13px;resize:vertical;min-height:80px;margin-top:8px}

  /* Pagination */
  .pager{display:flex;gap:6px;align-items:center;margin-top:16px;justify-content:center}
  .pager a,.pager span{padding:5px 11px;border:1px solid #d4dbe8;font-size:12px;background:#fff}
  .pager span{background:#1A6EFA;color:#fff;border-color:#1A6EFA}

  /* Alert */
  .alert{padding:10px 14px;margin-bottom:16px;font-size:13px;display:flex;align-items:center;gap:8px}
  .alert-ok{background:#d1fae5;color:#065f46;border:1px solid #6ee7b7}

  @media(max-width:700px){.stats{grid-template-columns:1fr 1fr}.topbar h1{font-size:13px}}
</style>
</head>
<body>

<div class="topbar">
  <h1>🔦 Nalton Wadowice &nbsp;·&nbsp; Panel zapytań</h1>
  <div>
    <span><?= htmlspecialchars(ADMIN_USER) ?></span>
    <a href="?logout" class="logout">Wyloguj</a>
  </div>
</div>

<div class="wrap">

  <?php if (isset($_GET['updated'])): ?>
    <div class="alert alert-ok">✓ Zapytanie #<?= (int)$_GET['updated'] ?> zostało zaktualizowane.</div>
  <?php endif; ?>

  <!-- Statystyki -->
  <div class="stats">
    <div class="stat-box"><div class="num"><?= $stats['total'] ?></div><div class="lbl">Wszystkie</div></div>
    <div class="stat-box"><div class="num" style="color:#1d4ed8"><?= $stats['nowe'] ?></div><div class="lbl">Nowe</div></div>
    <div class="stat-box"><div class="num" style="color:#d97706"><?= $stats['w_trakcie'] ?></div><div class="lbl">W trakcie</div></div>
    <div class="stat-box"><div class="num" style="color:#059669"><?= $stats['zakonczone'] ?></div><div class="lbl">Zakończone</div></div>
    <div class="stat-box"><div class="num" style="color:#7c3aed"><?= $stats['dzisiaj'] ?></div><div class="lbl">Dziś</div></div>
  </div>

  <!-- Lista zapytań -->
  <div class="card">
    <div class="card-head">
      <h2>Zapytania (<?= $totalRows ?>)</h2>
      <form method="get" style="display:flex;gap:8px;align-items:center">
        <select name="status" class="filter-sel" onchange="this.form.submit()">
          <option value="">Wszystkie statusy</option>
          <option value="nowe"       <?= $filterStatus==='nowe'?'selected':'' ?>>Nowe</option>
          <option value="w_trakcie"  <?= $filterStatus==='w_trakcie'?'selected':'' ?>>W trakcie</option>
          <option value="zakonczone" <?= $filterStatus==='zakonczone'?'selected':'' ?>>Zakończone</option>
        </select>
      </form>
      <a href="export.php" class="btn btn-outline btn-sm">⬇ Eksport CSV</a>
    </div>
    <table>
      <thead>
        <tr>
          <th>#</th><th>Imię</th><th>Telefon</th><th>Usługa</th><th>Status</th><th>Data</th><th>Akcje</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr><td colspan="7" style="text-align:center;color:#8898b4;padding:32px">Brak zapytań</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
          <tr>
            <td style="color:#8898b4"><?= $r['id'] ?></td>
            <td><strong><?= htmlspecialchars($r['imie']) ?></strong>
              <?php if($r['email']): ?><br><small style="color:#8898b4"><?= htmlspecialchars($r['email']) ?></small><?php endif?>
            </td>
            <td><a href="tel:<?= htmlspecialchars($r['telefon']) ?>"><?= htmlspecialchars($r['telefon']) ?></a></td>
            <td><span class="badge badge-usluga"><?= htmlspecialchars($uslugiMap[$r['usluga']] ?? $r['usluga']) ?></span></td>
            <td><span class="badge badge-<?= $r['status'] ?>"><?= str_replace('_',' ',$r['status']) ?></span></td>
            <td style="white-space:nowrap;font-size:12px;color:#8898b4"><?= date('d.m.Y H:i', strtotime($r['created_at'])) ?></td>
            <td style="white-space:nowrap">
              <a href="?id=<?= $r['id'] ?>" class="btn btn-outline btn-sm">Szczegóły</a>
              <a href="?delete=<?= $r['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Usunąć zapytanie #<?= $r['id'] ?>?')">Usuń</a>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Paginacja -->
  <?php if ($totalPages > 1): ?>
    <div class="pager">
      <?php for($p=1;$p<=$totalPages;$p++): ?>
        <?php if($p===$page): ?>
          <span><?= $p ?></span>
        <?php else: ?>
          <a href="?page=<?=$p?>&status=<?=urlencode($filterStatus)?>"><?= $p ?></a>
        <?php endif; ?>
      <?php endfor; ?>
    </div>
  <?php endif; ?>

</div><!-- /wrap -->

<!-- Szczegóły / edycja -->
<?php if ($detail): ?>
<div class="modal-bg" onclick="if(event.target===this)location='?'">
  <div class="modal">
    <div class="modal-head">
      <strong>Zapytanie #<?= $detail['id'] ?></strong>
      <a href="?" style="color:#8898b4;font-size:20px;line-height:1">×</a>
    </div>
    <div class="modal-body">
      <div class="field-row"><div class="field-lbl">Imię</div><div><?= htmlspecialchars($detail['imie']) ?></div></div>
      <div class="field-row"><div class="field-lbl">Telefon</div><div><a href="tel:<?= htmlspecialchars($detail['telefon']) ?>"><?= htmlspecialchars($detail['telefon']) ?></a></div></div>
      <div class="field-row"><div class="field-lbl">E-mail</div><div><?= htmlspecialchars($detail['email'] ?? '–') ?></div></div>
      <div class="field-row"><div class="field-lbl">Usługa</div><div><?= htmlspecialchars($uslugiMap[$detail['usluga']] ?? $detail['usluga']) ?></div></div>
      <div class="field-row"><div class="field-lbl">Wiadomość</div><div><?= nl2br(htmlspecialchars($detail['wiadomosc'] ?? '–')) ?></div></div>
      <div class="field-row"><div class="field-lbl">IP</div><div style="font-family:monospace;font-size:12px"><?= htmlspecialchars($detail['ip_address']) ?></div></div>
      <div class="field-row"><div class="field-lbl">Data</div><div><?= date('d.m.Y H:i:s', strtotime($detail['created_at'])) ?></div></div>

      <form method="post" style="margin-top:16px">
        <input type="hidden" name="id" value="<?= $detail['id'] ?>">
        <input type="hidden" name="change_status" value="1">
        <div style="display:flex;gap:10px;align-items:center;margin-bottom:12px">
          <label style="font-size:12px;color:#5a6880;text-transform:uppercase;letter-spacing:.1em">Status:</label>
          <select name="status" class="filter-sel">
            <option value="nowe"       <?= $detail['status']==='nowe'?'selected':'' ?>>Nowe</option>
            <option value="w_trakcie"  <?= $detail['status']==='w_trakcie'?'selected':'' ?>>W trakcie</option>
            <option value="zakonczone" <?= $detail['status']==='zakonczone'?'selected':'' ?>>Zakończone</option>
          </select>
        </div>
        <label style="font-size:12px;color:#5a6880;text-transform:uppercase;letter-spacing:.1em">Notatka:</label>
        <textarea name="notatka" class="note-ta"><?= htmlspecialchars($detail['notatka'] ?? '') ?></textarea>
        <div style="margin-top:12px;display:flex;gap:8px">
          <button type="submit" class="btn btn-blue">Zapisz zmiany</button>
          <a href="?" class="btn btn-outline">Anuluj</a>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

</body>
</html>
<?php

// ── Strona logowania ──────────────────────────────────────────────
function showLoginPage(?string $err): void {
    echo <<<HTML
<!DOCTYPE html><html lang="pl"><head><meta charset="UTF-8">
<meta name="robots" content="noindex,nofollow">
<title>Nalton Admin – Logowanie</title>
<style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:'Segoe UI',sans-serif;background:#f0f4fa;display:flex;align-items:center;justify-content:center;min-height:100vh}.box{background:#fff;border:1px solid #d4dbe8;padding:40px 36px;width:320px}.box h1{font-size:16px;margin-bottom:24px;color:#0c1120}.box input{width:100%;border:1px solid #d4dbe8;padding:10px 12px;margin-bottom:14px;font-size:14px;font-family:inherit}.box button{width:100%;background:#1A6EFA;color:#fff;padding:11px;border:none;cursor:pointer;font-size:14px;font-weight:600}.err{color:#dc2626;font-size:12px;margin-bottom:12px}</style>
</head><body>
<div class="box">
  <h1>🔦 Nalton Admin</h1>
  HTML;
    if ($err) echo '<div class="err">' . htmlspecialchars($err) . '</div>';
    echo <<<HTML
  <form method="post">
    <input type="text"     name="user" placeholder="Login" autocomplete="username" required />
    <input type="password" name="pass" placeholder="Hasło" autocomplete="current-password" required />
    <input type="hidden"   name="login" value="1" />
    <button type="submit">Zaloguj się</button>
  </form>
</div></body></html>
HTML;
}
