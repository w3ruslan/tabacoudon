<?php
require_once __DIR__ . '/../config.php';
session_start();
if (!isset($_SESSION['admin'])) { header('Location: index.php'); exit; }
define('PROCURATION', true);
require_once __DIR__ . '/_procuration.php';
header('Cache-Control: private, no-store');

$modele = procModele();

// ── Téléchargement : les dates sont calculées à cet instant ──
if (isset($_GET['pdf'])) {
    $jpg = is_file($modele) ? file_get_contents($modele) : false;
    if (!$jpg) { header('Location: procuration.php'); exit; }
    $debut = procDebut((string)($_GET['debut'] ?? ''));
    $pdf = procPdf($jpg, $debut, procFin($debut), procAujourdhui());
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="Procuration_Logista_' . $debut->format('Y-m-d') . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
    exit;
}

// ── Envoi du modèle signé ──
$erreur = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $f = $_FILES['modele'] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) $erreur = 'Choisissez d’abord un fichier.';
    elseif ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 10 * 1024 * 1024) $erreur = 'Fichier trop volumineux ou envoi interrompu (10 Mo maximum).';
    else {
        $scan = procExtraireScan((string)file_get_contents($f['tmp_name']));
        if ($scan === null) $erreur = 'Ce fichier n’est pas un scan A4 lisible. Envoyez le document scanné, en PDF ou en JPG.';
        else {
            $dossier = dirname($modele);
            if (!is_dir($dossier)) @mkdir($dossier, 0700, true);
            if (@file_put_contents($modele . '.tmp', $scan, LOCK_EX) === strlen($scan) && @rename($modele . '.tmp', $modele)) {
                @chmod($modele, 0600);
                header('Location: procuration.php?ok=1'); exit;
            }
            $erreur = 'Impossible d’enregistrer le modèle sur le serveur.';
        }
    }
}

$pret = is_file($modele);
$auj  = procAujourdhui();
$fins = [];
for ($i = 0; $i <= 30; $i++) { $j = $auj->modify("+$i days"); $fins[$j->format('Y-m-d')] = procFin($j)->format('d/m/Y'); }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Procuration Logista — <?= SHOP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Abril+Fatface&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/admin.css?v=<?= filemtime(__DIR__.'/assets/admin.css') ?>">
  <link rel="stylesheet" href="assets/panel.css?v=<?= filemtime(__DIR__.'/assets/panel.css') ?>">
  <style>
    .pr-card { background:#fff; border:1.5px solid var(--border); border-radius:var(--radius); padding:24px; max-width:560px; margin-bottom:18px; }
    .pr-card h2 { font-family:var(--head); font-weight:400; font-size:23px; margin-bottom:14px; }
    .pr-dates { border-top:1px solid var(--border); margin:18px 0; }
    .pr-dates div { display:flex; justify-content:space-between; gap:12px; padding:11px 0; border-bottom:1px solid var(--border); }
    .pr-dates span { color:var(--muted); }
    .pr-dates b { font-variant-numeric:tabular-nums; }
    .pr-card input[type=date] { border:1.5px solid var(--border); border-radius:9px; height:46px; font-size:16px; padding:0 12px; background:#fff; width:100%; font-family:inherit; }
    .pr-card input[type=file] { width:100%; font-size:15px; margin:4px 0 16px; }
    .pr-go { width:100%; padding:15px 20px; font-size:17px; }
    .pr-note { font-size:13.5px; line-height:1.5; color:var(--muted); margin-top:14px; }
    .pr-msg { max-width:560px; border-radius:10px; padding:12px 16px; margin-bottom:16px; font-weight:600; }
    .pr-msg.ok { background:#e8f5ee; color:#0d6b38; }
    .pr-msg.ko { background:#fdecec; color:var(--accent-dark); }
    details.pr-card summary { cursor:pointer; font-weight:700; }
    details.pr-card[open] summary { margin-bottom:14px; }
  </style>
</head>
<body>

<?php $navActive = 'procuration'; include __DIR__ . '/_nav.php'; ?>

<div class="main">
  <div class="topbar"><h1>Procuration Logista</h1></div>

  <?php if ($erreur !== ''): ?><div class="pr-msg ko" role="alert"><?= htmlspecialchars($erreur) ?></div>
  <?php elseif (isset($_GET['ok']) && $pret): ?><div class="pr-msg ok" role="status">Modèle enregistré.</div><?php endif; ?>

  <?php if ($pret): ?>
  <form class="pr-card" method="get" action="procuration.php">
    <h2>Télécharger pour un dépannage</h2>
    <input type="hidden" name="pdf" value="1">
    <label for="debut">Premier jour du retrait</label>
    <input type="date" id="debut" name="debut" required value="<?= $auj->format('Y-m-d') ?>" min="<?= $auj->format('Y-m-d') ?>" max="<?= $auj->modify('+30 days')->format('Y-m-d') ?>">
    <div class="pr-dates">
      <div><span>Entre le</span><b id="dDebut"><?= $auj->format('d/m/Y') ?></b></div>
      <div><span>Et le</span><b id="dFin"><?= $fins[$auj->format('Y-m-d')] ?></b></div>
      <div><span>Fait à Oudon, le</span><b><?= $auj->format('d/m/Y') ?></b></div>
    </div>
    <button class="btn-primary pr-go" type="submit">Télécharger la procuration</button>
    <p class="pr-note">Valable 3 jours ouvrés : samedis, dimanches et jours fériés ne comptent pas. La pièce d’identité de la personne mandatée est à présenter en caisse.</p>
  </form>
  <?php endif; ?>

  <details class="pr-card" <?= $pret ? '' : 'open' ?>>
    <summary><?= $pret ? 'Remplacer le modèle signé' : 'Ajouter le modèle signé' ?></summary>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
      <label for="modele">Document scanné, signé et cacheté, dates vides (PDF ou JPG)</label>
      <input type="file" id="modele" name="modele" accept="application/pdf,image/jpeg" required>
      <button class="btn-primary" type="submit">Enregistrer le modèle</button>
      <p class="pr-note">Le modèle reste privé : il n’est accessible qu’après connexion à l’administration.</p>
    </form>
  </details>
</div>

<script>
const FINS = <?= json_encode($fins) ?>;
const champ = document.getElementById('debut');
if (champ) champ.addEventListener('input', () => {
  const v = champ.value;
  document.getElementById('dDebut').textContent = FINS[v] ? v.split('-').reverse().join('/') : '—';
  document.getElementById('dFin').textContent = FINS[v] || '—';
});
</script>
</body>
</html>
