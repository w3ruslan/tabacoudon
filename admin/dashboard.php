<?php
require_once __DIR__ . '/../config.php';
session_start();
if (!isset($_SESSION['admin'])) { header('Location: index.php'); exit; }

$db         = getDB();
$products   = $db->query('SELECT p.*, c.name AS cat_name, c.icon AS cat_icon, c.color AS cat_color FROM products p LEFT JOIN categories c ON p.category_id = c.id ORDER BY c.display_order, p.display_order, p.name')->fetchAll();
$categories = $db->query('SELECT * FROM categories ORDER BY display_order')->fetchAll();
$total      = count($products);
$active     = count(array_filter($products, fn($p) => $p['active']));
$hiddenCnt  = $total - $active;
$newLimit   = time() - 45 * 86400;
$newCnt     = count(array_filter($products, fn($p) => !empty($p['nouveau'])));
$afficheCnt = count(array_filter($products, fn($p) => !empty($p['affiche'])));
function adminPrice($v): string {
    return ($v !== null && $v !== '' && (float)$v > 0) ? number_format((float)$v, 2, ',', ' ') . ' €' : '';
}

function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function adminCategoryColor($value): string {
    $color = trim((string)($value ?? ''));
    return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#22c55e';
}

function adminProductNotes(array $p): array {
    $raw = trim((string)($p['flavor'] ?? ''));
    if ($raw === '') {
        $raw = trim((string)($p['cat_name'] ?? ''));
    }
    if ($raw === '') return [];
    $parts = preg_split('/[,\/]+/', $raw) ?: [];
    $notes = array_values(array_filter(array_map('trim', $parts)));
    return array_slice($notes, 0, 3);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard — <?= SHOP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Abril+Fatface&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/admin.css?v=<?= filemtime(__DIR__.'/assets/admin.css') ?>">
  <link rel="stylesheet" href="assets/panel.css?v=<?= filemtime(__DIR__.'/assets/panel.css') ?>">
  <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
  <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
  <style>
    /* ── AI Step ── */
    .ai-input-row { display:flex; gap:10px; margin-bottom:14px; }
    .ai-input-row input { flex:1; padding:12px 16px; border:2px solid var(--border); border-radius:10px; font-size:15px; outline:none; transition:border-color .2s; }
    .ai-input-row input:focus { border-color:#8b5cf6; }
    .btn-ai {
      padding:12px 20px; background:linear-gradient(135deg,#8b5cf6,#6d28d9);
      color:white; border:none; border-radius:10px;
      font-size:14px; font-weight:700; cursor:pointer;
      white-space:nowrap; transition:opacity .2s;
    }
    .btn-ai:hover { opacity:.88; }
    .btn-ai:disabled { opacity:.5; cursor:not-allowed; }

    .ai-result {
      background:linear-gradient(135deg,#f5f3ff,#ede9fe);
      border:2px solid #c4b5fd; border-radius:14px;
      padding:16px 20px; margin-top:14px; display:none;
    }
    .ai-result-title { font-size:12px; font-weight:800; color:#7c3aed; text-transform:uppercase; letter-spacing:.5px; margin-bottom:10px; }
    .ai-tag { display:inline-block; background:#ede9fe; color:#6d28d9; padding:4px 10px; border-radius:20px; font-size:12px; font-weight:700; margin:3px 4px 3px 0; }
    .ai-desc-preview { font-size:13px; color:#555; margin-top:8px; line-height:1.5; font-style:italic; }
    .ai-cat-badge { background:#6d28d9; color:#fff; padding:4px 12px; border-radius:20px; font-size:12px; font-weight:700; }

    .btn-ai-confirm {
      width:100%; margin-top:14px; padding:13px;
      background:linear-gradient(135deg,#8b5cf6,#6d28d9);
      color:white; border:none; border-radius:10px;
      font-size:15px; font-weight:700; cursor:pointer; transition:opacity .2s;
    }
    .btn-ai-confirm:hover { opacity:.88; }

    .skip-ai { text-align:center; margin-top:8px; }
    .skip-ai button { background:none; border:none; color:var(--muted); font-size:13px; cursor:pointer; text-decoration:underline; }

    /* Sur commande badge on admin card */
    .sc-badge {
      display: inline-flex; align-items: center; gap: 4px;
      background: #fff3e0; color: #d97706;
      border: 1px solid #fcd34d;
      border-radius: 20px; padding: 2px 8px;
      font-size: 10px; font-weight: 700;
      margin-top: 4px; white-space: nowrap;
    }

    /* Description field */
    textarea#fDesc {
      width:100%; padding:11px 14px;
      border:2px solid var(--border); border-radius:9px;
      font-size:14px; outline:none; transition:border-color .2s;
      background:white; resize:vertical; min-height:72px; font-family:inherit;
    }
    textarea#fDesc:focus { border-color:var(--accent); }
    #zoomVal::-webkit-outer-spin-button,
    #zoomVal::-webkit-inner-spin-button { -webkit-appearance:none; margin:0; }

    /* Card zoom bar */
    .ac-zoom-bar {
      display: flex;
      align-items: center;
      gap: 6px;
      padding: 5px 10px;
      background: #f8fafc;
      border-top: 1px solid #e8edf2;
      border-radius: 0 0 4px 4px;
    }
    .ac-zoom-btn {
      width: 28px; height: 28px;
      border: 1.5px solid #cbd5e1;
      border-radius: 50%;
      background: #fff;
      font-size: 16px; font-weight: 700; line-height: 1;
      cursor: pointer;
      display: flex; align-items: center; justify-content: center;
      color: #374151;
      transition: background .15s, border-color .15s;
      flex-shrink: 0;
    }
    .ac-zoom-btn:hover { background: #e0e7ff; border-color: #6366f1; color: #4f46e5; }
    .ac-zoom-btn:active { transform: scale(.92); }
    .ac-zoom-center {
      flex: 1;
      display: flex; align-items: center; justify-content: center; gap: 4px;
      font-size: 12px; color: #64748b; font-weight: 600;
    }
    .ac-zoom-input {
      width: 54px;
      border: 1.5px solid #cbd5e1;
      border-radius: 6px;
      padding: 3px 5px;
      font-size: 13px; font-weight: 700;
      text-align: center;
      color: #1e293b;
      background: #fff;
      outline: none;
      -moz-appearance: textfield;
    }
    .ac-zoom-input::-webkit-outer-spin-button,
    .ac-zoom-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    .ac-zoom-input:focus { border-color: #6366f1; }
  </style>
  <style>
    .scanner-overlay {
      position:fixed; inset:0; background:rgba(0,0,0,.85);
      z-index:999; display:flex; flex-direction:column;
      align-items:center; justify-content:center; gap:16px;
    }
    .scanner-box { width:320px; max-width:90vw; }
    .scanner-title { color:#fff; font-size:18px; font-weight:700; }
    .scanner-hint  { color:rgba(255,255,255,.6); font-size:13px; }
    .btn-close-scanner {
      background:#e94560; color:#fff; border:none;
      padding:12px 32px; border-radius:10px; font-size:15px;
      font-weight:700; cursor:pointer;
    }
  </style>
</head>
<body>

<!-- SCANNER OVERLAY ADMIN -->
<div id="adminScannerOverlay" class="scanner-overlay" style="display:none">
  <div class="scanner-title">📷 Scanner le barkod</div>
  <div class="scanner-hint">Pointez la caméra vers le code-barres</div>
  <div id="adminScannerBox" class="scanner-box"></div>
  <button class="btn-close-scanner" onclick="closeAdminScanner()">✕ Fermer</button>
</div>

<?php $navActive = 'produits'; include __DIR__ . '/_nav.php'; ?>

<!-- MAIN -->
<div class="main">

  <!-- En-tête collant : titre, recherche, catégories -->
  <div class="p-head">
    <div class="topbar">
      <div>
        <h1>Produits</h1>
        <div class="p-stats">
          <span><b><?= $total ?></b> produits</span>
          <span><b><?= $active ?></b> visibles</span>
          <?php if ($hiddenCnt): ?><span><b><?= $hiddenCnt ?></b> masqués</span><?php endif; ?>
          <?php if ($newCnt): ?><span><b><?= $newCnt ?></b> nouveautés</span><?php endif; ?>
          <span><b><?= $afficheCnt ?></b> à l'affiche<?= $afficheCnt ? '' : ' (auto)' ?></span>
          <span><b><?= count($categories) ?></b> catégories</span>
        </div>
      </div>
      <button class="btn-primary" onclick="openAddModal()">+ Ajouter<span class="hide-sm"> un produit</span></button>
    </div>
    <div class="admin-filter-bar">
      <div class="p-tools">
        <input type="text" id="adminSearch" placeholder="Rechercher : nom, saveur, marque, code-barres…" oninput="filterAdminCards()" class="admin-search-input" autocomplete="off">
      </div>
      <div class="admin-cat-tabs" id="adminCatTabs">
        <button class="admin-cat-tab active" data-cat="0" onclick="filterAdminCat(0,this)">Tous <small><?= $total ?></small></button>
        <?php foreach ($categories as $c): ?>
          <?php $cnt = count(array_filter($products, fn($p) => $p['category_id'] == $c['id'])); if (!$cnt) continue; ?>
          <button class="admin-cat-tab" data-cat="<?= $c['id'] ?>" onclick="filterAdminCat(<?= $c['id'] ?>,this)">
            <?= h($c['name']) ?> <small><?= $cnt ?></small>
          </button>
        <?php endforeach; ?>
        <?php if ($newCnt): ?>
        <button class="admin-cat-tab tab-new" data-cat="new" onclick="filterAdminCat('new',this)">Nouveautés <small><?= $newCnt ?></small></button>
        <?php endif; ?>
        <?php if ($afficheCnt): ?>
        <button class="admin-cat-tab tab-affiche" data-cat="affiche" onclick="filterAdminCat('affiche',this)">📺 À l'affiche <small><?= $afficheCnt ?></small></button>
        <?php endif; ?>
        <?php if ($hiddenCnt): ?>
        <button class="admin-cat-tab tab-hidden" data-cat="hidden" onclick="filterAdminCat('hidden',this)">Masqués <small><?= $hiddenCnt ?></small></button>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Bulk actions bar -->
  <div class="bulk-bar" id="bulkBar" style="display:none">
    <span id="bulkCount">0 sélectionné(s)</span>
    <button class="bulk-btn bulk-show"  onclick="bulkSetActive(1)">👁️ Afficher</button>
    <button class="bulk-btn bulk-hide"  onclick="bulkSetActive(0)">🙈 Masquer</button>
    <button class="bulk-btn" onclick="bulkSetNouveau(1)">★ Nouveau</button>
    <button class="bulk-btn" onclick="bulkSetNouveau(0)">☆ Plus nouveau</button>
    <button class="bulk-btn bulk-affiche" onclick="bulkSetAffiche(1)">📺 À l'affiche</button>
    <button class="bulk-btn" onclick="bulkSetAffiche(0)">Retirer de l'affiche</button>
    <button class="bulk-btn bulk-price" onclick="bulkPricePrompt()">💶 Changer prix</button>
    <button class="bulk-btn" onclick="bulkBrandPrompt()">🔤 Changer marque</button>
    <button class="bulk-btn" style="background:#6d28d9;color:#fff;border-color:#6d28d9" onclick="bulkCatPrompt()">🏷️ Changer catégorie</button>
    <button class="bulk-btn bulk-del"   onclick="bulkDelete()">🗑️ Supprimer</button>
    <button class="bulk-btn" style="background:#1a1a2e;color:#fff;border-color:#1a1a2e" onclick="bulkExportPDF()">PDF</button>
    <button class="bulk-btn" style="background:#0f766e;color:#fff;border-color:#0f766e" onclick="bulkExportTV()">TV Export</button>
    <button class="bulk-btn bulk-clear" onclick="clearSelection()">✕ Désélectionner</button>
  </div>

  <!-- Hidden form for product label print page (opens new tab) -->
  <form id="pdfForm" action="print_cards.php" method="POST" target="_blank" style="display:none">
    <input type="hidden" id="pdfIds" name="ids">
    <input type="hidden" id="pdfPerPage" name="per_page" value="9">
  </form>

  <!-- Per-page picker popup -->
  <div id="pdfPicker" style="display:none;position:fixed;inset:0;z-index:9999;align-items:center;justify-content:center;background:rgba(0,0,0,.5)">
    <div style="background:#fff;border-radius:16px;padding:28px 32px;box-shadow:0 20px 60px rgba(0,0,0,.3);min-width:280px;text-align:center">
      <div style="font-size:17px;font-weight:800;color:#0f172a;margin-bottom:6px">Produits par page</div>
      <div style="font-size:13px;color:#6b7280;margin-bottom:20px">Choisissez la densité d'impression</div>
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:20px">
        <button onclick="submitPdf(9)"  style="padding:14px 0;border-radius:10px;border:2px solid #e5e7eb;background:#f9fafb;font-size:15px;font-weight:800;cursor:pointer">9<br><span style="font-size:10px;font-weight:500;color:#6b7280">3×3</span></button>
        <button onclick="submitPdf(16)" style="padding:14px 0;border-radius:10px;border:2px solid #e5e7eb;background:#f9fafb;font-size:15px;font-weight:800;cursor:pointer">16<br><span style="font-size:10px;font-weight:500;color:#6b7280">4×4</span></button>
        <button onclick="document.getElementById('pdfPicker').style.display='none'" style="padding:14px 0;border-radius:10px;border:2px solid #e5e7eb;background:#fff;font-size:13px;font-weight:700;color:#6b7280;cursor:pointer">Annuler</button>
      </div>
    </div>
  </div>
  <form id="tvForm" action="tv_export_native.php" method="POST" target="_blank" style="display:none">
    <input type="hidden" id="tvIds" name="ids">
  </form>

  <div class="p-selrow">
    <label><input type="checkbox" id="checkAll" onchange="toggleAll(this)"> Tout sélectionner</label>
    <span id="adminVisibleCount"></span>
  </div>

  <!-- Product card grid -->
  <div class="prod-grid" id="productTableBody">
    <?php $prevCatId = -1; ?>
    <?php foreach ($products as $p): ?>
    <?php
      $imgSrc = $p['image_url'] ?? '';
      if ($imgSrc && strpos($imgSrc, 'uploads/') === 0) $imgSrc = '../' . $imgSrc;
      $categoryColor = adminCategoryColor($p['cat_color'] ?? '');
      $notes = adminProductNotes($p);
      $price = !empty($p['price']) ? '€' . number_format((float)$p['price'], 2) : '';
      $name = trim((string)($p['name'] ?? '')) ?: 'Produit';
      $brand = trim((string)($p['brand'] ?? ''));
      $rayon = trim((string)($p['rayon'] ?? ''));
      $size = trim((string)($p['size'] ?? ''));
      $barcode = trim((string)($p['barcode'] ?? ''));
      $thisCatId = (int)($p['category_id'] ?? 0);
    ?>
    <?php if ($thisCatId !== $prevCatId): $prevCatId = $thisCatId; ?>
    <?php $catCnt = count(array_filter($products, fn($q) => (int)($q['category_id'] ?? 0) === $thisCatId)); ?>
    <div class="admin-cat-divider" data-divider-cat="<?= $thisCatId ?>">
      <span class="dv-name"><?= h($p['cat_name'] ?? 'Autres') ?></span>
      <span class="dv-count"><?= $catCnt ?> produits</span>
    </div>
    <?php endif; ?>
    <?php $isNew = !empty($p['nouveau']); $isAff = !empty($p['affiche']); $pj = json_encode($p, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP); ?>
    <div class="admin-card <?= $p['active'] ? '' : 'inactive' ?>" id="row-<?= (int)$p['id'] ?>" data-new="<?= $isNew ? 1 : 0 ?>" data-affiche="<?= $isAff ? 1 : 0 ?>" data-id="<?= (int)$p['id'] ?>" data-cat="<?= (int)($p['category_id'] ?? 0) ?>" data-name="<?= h(strtolower($name.' '.($p['flavor']??'').' '.$brand.' '.($p['cat_name']??'').' '.$barcode.($rayon !== '' ? ' n°'.$rayon.' '.$rayon : ''))) ?>">
      <article class="tc-card" style="--img-zoom: <?= number_format(max(1.0, (float)($p['image_zoom'] ?? 1)), 3) ?>">
        <label class="pc-check" title="Sélectionner"><input type="checkbox" class="row-check" value="<?= (int)$p['id'] ?>" onchange="updateBulkBar()"></label>
        <span class="drag-handle" title="Glisser pour changer l'ordre">⠿</span>
        <div class="pc-img" onclick="this.closest('.admin-card').querySelector('.btn-edit').click()" title="Modifier">
          <?php if ($imgSrc): ?>
            <img src="<?= h($imgSrc) ?>" alt="" loading="lazy" onerror="this.style.display='none'">
          <?php else: ?>
            <span class="pc-noimg">📷</span>
          <?php endif; ?>
          <div class="pc-badges">
            <?php if ($rayon !== ''): ?><span class="pc-badge ray">N° <?= h($rayon) ?></span><?php endif; ?>
            <?php if ($isAff): ?><span class="pc-badge aff">📺 Affiche</span><?php endif; ?>
            <?php if ($isNew): ?><span class="pc-badge new">Nouveau</span><?php endif; ?>
            <?php if (!empty($p['sur_commande'])): ?><span class="pc-badge sc">Sur commande</span><?php endif; ?>
          </div>
        </div>
      </article>
      <div class="pc-body">
        <div class="pc-name"><?= h($name) ?></div>
        <?php if (!empty($p['flavor'])): ?><div class="pc-flavor"><?= h(implode(', ', $notes)) ?></div><?php endif; ?>
        <div class="pc-foot">
          <span class="pc-meta"><?= h(implode(' · ', array_filter([$size, $barcode ? '▮▮ ' . $barcode : '']))) ?></span>
          <?php $pr = adminPrice($p['price'] ?? ''); ?>
          <span class="pc-price <?= $pr ? '' : 'none' ?>"><?= $pr ? h($pr) : 'Sans prix' ?></span>
        </div>
      </div>
      <div class="ac-zoom-bar">
        <button type="button" class="ac-zoom-btn" onclick="cardZoom(<?= (int)$p['id'] ?>, -0.005)" title="Réduire la photo">−</button>
        <div class="ac-zoom-center">
          Zoom
          <input type="number" class="ac-zoom-input" id="czoom-<?= (int)$p['id'] ?>"
            value="<?= round(max(1.0, (float)($p['image_zoom'] ?? 1)) * 100, 1) ?>"
            min="100" max="250" step="0.5"
            oninput="cardZoomLive(<?= (int)$p['id'] ?>, this.value)"
            onblur="cardZoomBlur(<?= (int)$p['id'] ?>, this)">
          <span>%</span>
        </div>
        <button type="button" class="ac-zoom-btn" onclick="cardZoom(<?= (int)$p['id'] ?>, 0.005)" title="Agrandir la photo">+</button>
      </div>
      <div class="pc-actions">
        <button class="ac-eye-btn <?= $p['active'] ? '' : 'eye-off' ?>"
          id="eye-<?= (int)$p['id'] ?>"
          onclick="toggleSingleActive(<?= (int)$p['id'] ?>, <?= (int)$p['active'] ?>)"
          title="<?= $p['active'] ? 'Masquer' : 'Afficher' ?>"><?= $p['active'] ? '👁️' : '🙈' ?></button>
        <button class="btn-edit" title="Modifier" onclick='editProduct(<?= $pj ?>)'>✏️ Modifier</button>
        <button class="btn-copy" title="Copier comme nouveau produit" onclick='copyProduct(<?= $pj ?>)'>📋</button>
        <button class="btn-del" title="Supprimer" onclick='deleteProduct(<?= (int)$p['id'] ?>, <?= json_encode($name, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>🗑️</button>
      </div>
    </div>
    <?php endforeach; ?>
    <?php if (!$products): ?>
    <div style="grid-column:1/-1;text-align:center;padding:40px;color:var(--muted)">Aucun produit.</div>
    <?php endif; ?>
  </div>
</div>

<!-- ══════════════ MODAL ══════════════ -->
<div id="modal" class="modal-overlay" style="display:none" onclick="closeModalOutside(event)">
  <div class="modal-box">
    <div class="modal-header">
      <h2 id="modalTitle">Ajouter un produit</h2>
      <button class="modal-close" onclick="closeModal()">✕</button>
    </div>

    <!-- ── STEP 2 : FORMULAIRE ── -->
    <div id="step2">
      <input type="hidden" id="editId">
      <div class="pm-grid">
        <div class="pm-photo">
          <div class="pm-section">Photo</div>
          <div class="img-preview-box">
            <img id="selectedImg" src="" alt="" style="display:none">
            <span id="imgPlaceholder">📷</span>
          </div>
          <div class="img-url-inputs">
            <label>Adresse de l'image (ou 📁 pour envoyer une photo)</label>
            <div style="display:flex;gap:8px">
              <input type="text" id="imgUrlInput" placeholder="Coller l'URL de l'image ici..." oninput="previewImageUrl(this.value)">
              <button type="button" class="btn-load-img" onclick="loadImageFromUrl()" title="Charger depuis URL">⬇️</button>
              <label class="btn-load-img btn-upload-local" title="Choisir une photo sur l'appareil" style="cursor:pointer;background:#141414;color:#fff;display:flex;align-items:center;justify-content:center;margin:0">
                📁
                <input type="file" id="localImageInput" accept="image/*" style="display:none" onchange="uploadLocalImage(this)">
              </label>
            </div>
            <div id="imgUrlStatus" style="font-size:11px;margin-top:4px;color:#888"></div>
          </div>
          <div class="pm-zoom">
          <div class="form-group" style="margin:0">
            <label>Zoom de la photo</label>
            <div style="display:flex;align-items:center;gap:12px;margin-top:8px">
              <button type="button" onclick="changeZoom(-0.005)"
                style="flex:0 0 40px;height:40px;border:2px solid #e2e8f0;border-radius:50%;background:#fff;font-size:22px;font-weight:700;color:#0f172a;cursor:pointer;display:flex;align-items:center;justify-content:center;line-height:1;padding:0;transition:border-color .15s,background .15s"
                onmouseenter="this.style.borderColor='#16a34a';this.style.background='#f0fdf4'"
                onmouseleave="this.style.borderColor='#e2e8f0';this.style.background='#fff'">−</button>
              <div style="flex:1;display:flex;align-items:center;justify-content:center;gap:3px">
                <input type="number" id="zoomVal" value="100" min="100" max="250" step="0.5"
                  oninput="applyZoomInput(this.value)"
                  onblur="normalizeZoomInput(this)"
                  style="width:72px;text-align:center;font-size:20px;font-weight:900;color:#16a34a;border:2px solid #e2e8f0;border-radius:10px;padding:5px 4px;outline:none;-moz-appearance:textfield;appearance:textfield"
                  onfocus="this.style.borderColor='#16a34a'"
                  onblur="this.style.borderColor='#e2e8f0';normalizeZoomInput(this)">
                <span style="font-size:18px;font-weight:900;color:#16a34a">%</span>
              </div>
              <button type="button" onclick="changeZoom(0.005)"
                style="flex:0 0 40px;height:40px;border:2px solid #e2e8f0;border-radius:50%;background:#fff;font-size:22px;font-weight:700;color:#0f172a;cursor:pointer;display:flex;align-items:center;justify-content:center;line-height:1;padding:0;transition:border-color .15s,background .15s"
                onmouseenter="this.style.borderColor='#16a34a';this.style.background='#f0fdf4'"
                onmouseleave="this.style.borderColor='#e2e8f0';this.style.background='#fff'">+</button>
            </div>
            <input type="hidden" id="fZoom" value="1">
            <div style="font-size:11px;color:#8a857b;margin-top:6px;text-align:center">Tapez un chiffre ou utilisez − / + · de 100 % à 250 %</div>
          </div>

          </div>
        </div>
        <div class="pm-fields">
          <div class="pm-section">Produit</div>
          <div class="form-row">
            <div class="form-group">
              <label>Nom du produit *</label>
              <input type="text" id="fName" placeholder="ex: Elfbar 600 Blueberry Ice">
            </div>
            <div class="form-group">
              <div class="brand-rayon">
                <div class="br-brand">
                  <label>Marque</label>
                  <input type="text" id="fBrand" placeholder="ex: Elfbar">
                </div>
                <div class="br-rayon">
                  <label>N° de rayon</label>
                  <input type="text" id="fRayon" inputmode="numeric" maxlength="10" placeholder="—" oninput="checkRayon()">
                </div>
              </div>
              <div class="rayon-info" id="rayonInfo"></div>
            </div>
          </div>

          <div class="form-row">
            <div class="form-group">
              <label>Parfum / Saveur</label>
              <input type="text" id="fFlavor" placeholder="ex: Blueberry Ice">
            </div>
            <div class="form-group">
              <label>Taille / Format</label>
              <input type="text" id="fSize" placeholder="ex: 600 puffs">
            </div>
          </div>

          <div class="form-row">
            <div class="form-group">
              <label>Prix (€)</label>
              <div class="price-wrap">
                <span>€</span>
                <input type="number" id="fPrice" placeholder="9.90" step="0.10" min="0">
              </div>
            </div>
            <div class="form-group">
              <label>Catégorie</label>
              <select id="fCategory">
                <option value="">— Choisir —</option>
                <?php foreach ($categories as $c): ?>
                <option value="<?= $c['id'] ?>"><?= h($c['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="form-group" style="margin-bottom:14px">
            <label>Description</label>
            <textarea id="fDesc" placeholder="Description du goût et accroche marketing..."></textarea>
          </div>

          <div class="pm-section" style="margin-top:6px">Vente</div>
          <div class="form-group" style="margin-bottom:14px">
            <label>Code-barres</label>
            <div id="barcodeDuplicateWarning" style="display:none;margin:0 0 8px;padding:10px 12px;border:1px solid #f59e0b;border-radius:10px;background:#fffbeb;color:#92400e;font-size:12px;font-weight:700;line-height:1.35"></div>
            <div style="display:flex;gap:8px">
              <input type="text" id="fBarcode" placeholder="ex: 3760246640108" style="flex:1">
              <button type="button" onclick="openAdminScanner()" style="padding:0 14px;height:44px;background:#141414;color:white;border:none;border-radius:9px;cursor:pointer;font-size:18px;" title="Scanner avec la caméra">📷</button>
            </div>
          </div>

          <div class="form-group" style="margin-bottom:6px">
            <label>Visible sur le site</label>
            <select id="fActive">
              <option value="1">Oui, visible</option>
              <option value="0">Non, masqué</option>
            </select>
          </div>

          <!-- Nouveau toggle -->
          <div class="form-group" style="margin:14px 0 0">
            <div style="display:flex;align-items:center;gap:12px;cursor:pointer;user-select:none" onclick="toggleNV()">
              <div style="position:relative;width:48px;height:26px;flex-shrink:0" onclick="event.stopPropagation();toggleNV()">
                <input type="checkbox" id="fNouveau" style="opacity:0;width:0;height:0;position:absolute" tabindex="-1">
                <span id="nvSlider" style="position:absolute;inset:0;border-radius:26px;background:#ddd;transition:.25s;pointer-events:none;">
                  <span id="nvKnob" style="position:absolute;width:20px;height:20px;border-radius:50%;background:white;top:3px;left:3px;transition:.25s;box-shadow:0 1px 4px rgba(0,0,0,.3);"></span>
                </span>
              </div>
              <div>
                <div style="font-size:14px;font-weight:700;color:#1a1a2e">★ Nouveau</div>
                <div style="font-size:11px;color:#888;margin-top:2px">Tampon « Nouveau ! » sur le site, la tablette et la TV, tant que c'est activé</div>
              </div>
            </div>
          </div>

          <!-- À l'affiche toggle -->
          <div class="form-group" style="margin:14px 0 0">
            <div style="display:flex;align-items:center;gap:12px;cursor:pointer;user-select:none" onclick="toggleAF()">
              <div style="position:relative;width:48px;height:26px;flex-shrink:0" onclick="event.stopPropagation();toggleAF()">
                <input type="checkbox" id="fAffiche" style="opacity:0;width:0;height:0;position:absolute" tabindex="-1">
                <span id="afSlider" style="position:absolute;inset:0;border-radius:26px;background:#ddd;transition:.25s;pointer-events:none;">
                  <span id="afKnob" style="position:absolute;width:20px;height:20px;border-radius:50%;background:white;top:3px;left:3px;transition:.25s;box-shadow:0 1px 4px rgba(0,0,0,.3);"></span>
                </span>
              </div>
              <div>
                <div style="font-size:14px;font-weight:700;color:#1a1a2e">📺 À l'affiche</div>
                <div style="font-size:11px;color:#888;margin-top:2px">Tourne en haut du site (« À la une »), sur la TV et la tablette. Aucun produit à l'affiche = tout tourne automatiquement</div>
              </div>
            </div>
          </div>

          <!-- Sur commande toggle -->
          <div class="form-group" style="margin:14px 0 0">
            <div style="display:flex;align-items:center;gap:12px;cursor:pointer;user-select:none" onclick="toggleSC()">
              <div style="position:relative;width:48px;height:26px;flex-shrink:0" onclick="event.stopPropagation();toggleSC()">
                <input type="checkbox" id="fSurCommande" style="opacity:0;width:0;height:0;position:absolute" tabindex="-1">
                <span id="scSlider" style="
                  position:absolute;inset:0;border-radius:26px;background:#ddd;
                  transition:.25s;pointer-events:none;
                ">
                  <span id="scKnob" style="
                    position:absolute;width:20px;height:20px;border-radius:50%;
                    background:white;top:3px;left:3px;transition:.25s;
                    box-shadow:0 1px 4px rgba(0,0,0,.3);
                  "></span>
                </span>
              </div>
              <div>
                <div style="font-size:14px;font-weight:700;color:#1a1a2e">📦 Sur commande uniquement</div>
                <div style="font-size:11px;color:#888;margin-top:2px">Le client verra « Sur commande » sur la fiche produit</div>
              </div>
            </div>
          </div>

        </div>
      </div>
      <div class="modal-actions">
          <button class="btn-cancel" onclick="closeModal()">Annuler</button>
          <button class="btn-save"   onclick="saveProduct()" id="saveBtn">💾 Enregistrer</button>
      </div>
    </div>
  </div>
</div>

<script>
// N° de rayon déjà utilisés (pour le dernier numéro et les doublons)
const RAYONS = <?= json_encode(array_values(array_map(fn($q) => ['id' => (int)$q['id'], 'name' => (string)$q['name'], 'rayon' => trim((string)($q['rayon'] ?? ''))], array_filter($products, fn($q) => trim((string)($q['rayon'] ?? '')) !== ''))), JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
function checkRayon() {
  const box = document.getElementById('rayonInfo');
  if (!box) return;
  const val = document.getElementById('fRayon').value.trim();
  const id  = parseInt(document.getElementById('editId').value || 0);
  const nums = RAYONS.map(r => parseInt(r.rayon)).filter(n => !isNaN(n));
  const last = nums.length ? Math.max.apply(null, nums) : 0;
  const dup  = val ? RAYONS.find(r => r.rayon.toLowerCase() === val.toLowerCase() && r.id !== id) : null;
  if (dup) {
    box.className = 'rayon-info warn';
    box.textContent = '⚠️ Le N° ' + val + ' est déjà utilisé par « ' + dup.name + ' »';
  } else {
    box.className = 'rayon-info';
    box.textContent = (last ? 'Dernier N° utilisé : ' + last + ' · ' : '') + 'vide = pas de numéro';
  }
}
const CSRF_TOKEN = <?= json_encode(csrfToken(), JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
const CATEGORIES = <?= json_encode($categories, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
async function adminFetch(url, options) {
  options = options || {};
  options.headers = Object.assign({}, options.headers || {}, { 'X-CSRF-Token': CSRF_TOKEN });
  return fetch(url, options);
}
function escapeHtml(value) {
  return String(value == null ? '' : value).replace(/[&<>"']/g, function(ch) {
    return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[ch];
  });
}
function safeImageUrl(value) {
  const url = String(value || '').trim();
  if (/^https?:\/\//i.test(url)) return url.replace(/"/g, '%22').replace(/</g, '%3C').replace(/>/g, '%3E');
  return '';
}

// ─── Admin search + category filter ─────────────
var adminActiveCat = 0;

function filterAdminCat(catId, btn) {
  adminActiveCat = catId;
  document.querySelectorAll('.admin-cat-tab').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  filterAdminCards();
}

function filterAdminCards() {
  var q    = (document.getElementById('adminSearch').value || '').toLowerCase().trim();
  var cards = document.querySelectorAll('#productTableBody .admin-card');
  var shown = 0;
  cards.forEach(function(card) {
    var catMatch  = adminActiveCat === 0
      || (adminActiveCat === 'hidden' ? card.classList.contains('inactive')
        : adminActiveCat === 'new' ? card.dataset.new === '1'
        : adminActiveCat === 'affiche' ? card.dataset.affiche === '1'
        : parseInt(card.dataset.cat) === adminActiveCat);
    var nameMatch = !q || (card.dataset.name || '').includes(q);
    var visible   = catMatch && nameMatch;
    card.style.setProperty('display', visible ? 'flex' : 'none', 'important');
    if (visible) shown++;
  });
  // Show dividers only when viewing all products with no search
  var showDividers = adminActiveCat === 0 && !q;
  document.querySelectorAll('.admin-cat-divider').forEach(function(div) {
    div.style.display = showDividers ? 'flex' : 'none';
  });
  var cnt = document.getElementById('adminVisibleCount');
  if (cnt) cnt.textContent = shown + ' produit' + (shown > 1 ? 's' : '') + ' affiché' + (shown > 1 ? 's' : '');
  updateBulkBar();
}

// ─── Drag-and-drop sort ───────────────────────────
document.addEventListener('DOMContentLoaded', function() {
  initAdminBarcodes();

  Sortable.create(document.getElementById('productTableBody'), {
    handle: '.drag-handle',
    filter: '.admin-cat-divider',
    animation: 150,
    ghostClass: 'sortable-ghost',
    onEnd: async function() {
      const ids = [...document.querySelectorAll('#productTableBody [data-id]')]
        .map(el => el.dataset.id);
      await adminFetch('../api/products.php?action=reorder', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ids })
      });
    }
  });
});

function initAdminBarcodes() {
  if (typeof JsBarcode === 'undefined') return;
  document.querySelectorAll('svg.tc-horizontal-barcode-svg[data-barcode]').forEach(function(svg) {
    const code = svg.getAttribute('data-barcode');
    if (!code || svg.getAttribute('data-bc-done')) return;
    svg.setAttribute('data-bc-done', '1');
    const digits = code.replace(/\D/g, '');
    const format = /^\d{13}$/.test(digits) ? 'EAN13' : 'CODE128';
    const opts = {
      width: 2,
      height: 45,
      displayValue: true,
      fontSize: 9,
      textMargin: 2,
      textPosition: 'bottom',
      margin: 8,
      background: '#ffffff',
      lineColor: '#111827'
    };
    try {
      JsBarcode(svg, format === 'EAN13' ? digits : code, Object.assign({}, opts, { format: format }));
    } catch (e) {
      try {
        JsBarcode(svg, code, Object.assign({}, opts, { format: 'CODE128' }));
      } catch (e2) {
        const wrap = svg.closest('.tc-horizontal-barcode-wrap');
        if (wrap) wrap.style.visibility = 'hidden';
      }
    }
  });
}

// ─── Toggle single product visibility ────────────
async function toggleSingleActive(id, currentActive) {
  const newVal = currentActive ? 0 : 1;
  await adminFetch('../api/products.php?action=bulk_active', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ids: [String(id)], active: newVal })
  });
  const card = document.getElementById('row-' + id);
  const btn  = document.getElementById('eye-' + id);
  if (newVal === 0) {
    card.classList.add('inactive');
    btn.textContent = '🙈';
    btn.classList.add('eye-off');
    btn.title = 'Afficher';
    btn.setAttribute('onclick', 'toggleSingleActive(' + id + ', 0)');
  } else {
    card.classList.remove('inactive');
    btn.textContent = '👁️';
    btn.classList.remove('eye-off');
    btn.title = 'Masquer';
    btn.setAttribute('onclick', 'toggleSingleActive(' + id + ', 1)');
  }
}
let selectedImgUrl = '';
let imgFormToken   = 0; // change à chaque ouverture du formulaire
let isEditing      = false;
let aiData         = null;
let barcodeCheckTimer = null;
let barcodeDuplicateProduct = null;

function setBarcodeWarning(product) {
  barcodeDuplicateProduct = product || null;
  const box = document.getElementById('barcodeDuplicateWarning');
  if (!box) return;
  if (!product) {
    box.style.display = 'none';
    box.innerHTML = '';
    return;
  }
  const bits = [
    product.name || 'Produit sans nom',
    product.brand ? 'Marque: ' + product.brand : '',
    product.size ? 'Format: ' + product.size : '',
    product.price ? 'Prix: €' + parseFloat(product.price).toFixed(2) : ''
  ].filter(Boolean);
  box.innerHTML = '⚠️ Ce code-barres est déjà enregistré sur un autre produit.<br>' + escapeHtml(bits.join(' · '));
  box.style.display = 'block';
}

async function checkBarcodeDuplicateNow() {
  const input = document.getElementById('fBarcode');
  if (!input) return null;
  const barcode = input.value.trim();
  const currentId = document.getElementById('editId').value || '';
  if (!barcode) {
    setBarcodeWarning(null);
    return null;
  }
  try {
    const res = await adminFetch('../api/products.php?action=check_barcode&barcode=' + encodeURIComponent(barcode) + '&exclude_id=' + encodeURIComponent(currentId));
    const product = await res.json();
    const duplicate = product && !product.error ? product : null;
    setBarcodeWarning(duplicate);
    return duplicate;
  } catch (e) {
    return null;
  }
}

function scheduleBarcodeDuplicateCheck() {
  clearTimeout(barcodeCheckTimer);
  barcodeCheckTimer = setTimeout(checkBarcodeDuplicateNow, 280);
}

// ─── Modal open/close ────────────────────────────
function openAddModal() {
  isEditing = false;
  aiData    = null;
  document.getElementById('modalTitle').textContent = 'Ajouter un produit';
  document.getElementById('editId').value = '';
  selectedImgUrl = '';
  imgFormToken++;
  clearForm();
  showStep('step2');
  document.getElementById('modal').style.display = 'flex';
  setTimeout(() => document.getElementById('fName').focus(), 100);
}

function closeModal() { document.getElementById('modal').style.display = 'none'; }
function closeModalOutside(e) { if (e.target.id === 'modal') closeModal(); }

function showStep(step) {
  const el = document.getElementById(step);
  if (el) el.style.display = 'block';
}

// ─── AI Analyse ──────────────────────────────────
async function analyzeWithAI() {
  const name = document.getElementById('aiName').value.trim();
  if (!name) { alert('Entrez le nom du produit.'); return; }

  const btn = document.getElementById('aiBtn');
  btn.disabled    = true;
  btn.textContent = '⏳ Analyse en cours...';
  document.getElementById('aiResult').style.display = 'none';

  try {
    const res  = await adminFetch('../api/ai_product.php', {
      method:  'POST',
      headers: { 'Content-Type': 'application/json' },
      body:    JSON.stringify({
        name: name,
        size: document.getElementById('aiSize').value.trim()
      })
    });
    const json = await res.json();

    if (json.error) {
      alert('Erreur IA : ' + json.error);
      btn.disabled = false;
      btn.textContent = '🤖 Analyser avec Gemini AI';
      return;
    }

    aiData = json.data;
    renderAIResult(aiData);
    document.getElementById('aiResult').style.display = 'block';

  } catch(e) {
    alert('Erreur réseau.');
  } finally {
    btn.disabled    = false;
    btn.textContent = '🤖 Analyser avec Gemini AI';
  }
}

function renderAIResult(d) {
  const catMatch = CATEGORIES.find(c => c.name === d.category);
  const catHtml  = catMatch
    ? `<span class="ai-cat-badge">${escapeHtml(catMatch.icon)} ${escapeHtml(catMatch.name)}</span>`
    : `<span class="ai-tag">${escapeHtml(d.category)}</span>`;

  document.getElementById('aiResultBody').innerHTML = `
    <div style="margin-bottom:8px">
      ${d.brand ? `<span class="ai-tag">🏷️ ${escapeHtml(d.brand)}</span>` : ''}
      ${d.flavor ? `<span class="ai-tag">🍓 ${escapeHtml(d.flavor)}</span>` : ''}
      ${catHtml}
    </div>
    <div class="ai-desc-preview">"${escapeHtml(d.card_description || '')}"</div>
    ${d.full_description ? `<div class="ai-desc-preview" style="margin-top:6px;font-style:normal;font-size:12px;color:#777">${escapeHtml(d.full_description)}</div>` : ''}
  `;
}

function confirmAI() {
  if (!aiData) return;

  // Pré-remplir le formulaire
  const name  = document.getElementById('aiName').value.trim();
  const size  = document.getElementById('aiSize').value.trim();
  const price = document.getElementById('aiPrice').value;

  document.getElementById('fName').value   = name;
  document.getElementById('fBrand').value  = aiData.brand   || '';
  document.getElementById('fFlavor').value = aiData.flavor  || '';
  document.getElementById('fSize').value   = size;
  document.getElementById('fPrice').value  = price;

  // Description : card_description (150 chars) + full_description
  let desc = '';
  if (aiData.card_description)  desc += aiData.card_description;
  if (aiData.full_description)  desc += (desc ? '\n\n' : '') + aiData.full_description;
  document.getElementById('fDesc').value = desc;

  // Catégorie auto
  const catMatch = CATEGORIES.find(c => c.name === aiData.category);
  if (catMatch) document.getElementById('fCategory').value = catMatch.id;

  // Préparer la recherche image
  document.getElementById('searchQuery').value = aiData.image_search_query || name;
  document.getElementById('searchStatus').textContent = '';
  document.getElementById('imgGrid').innerHTML = '';

  showStep('step1');
  searchImages();
}

function skipAI() {
  const name  = document.getElementById('aiName').value.trim();
  const size  = document.getElementById('aiSize').value.trim();
  const price = document.getElementById('aiPrice').value;

  document.getElementById('fName').value   = name;
  document.getElementById('fSize').value   = size;
  document.getElementById('fPrice').value  = price;
  document.getElementById('searchQuery').value = name;
  document.getElementById('searchStatus').textContent = '';
  document.getElementById('imgGrid').innerHTML = '';

  showStep('step1');
  if (name) searchImages();
}

// ─── Recherche images ────────────────────────────
async function searchImages() {
  const query  = document.getElementById('searchQuery').value.trim();
  if (!query) return;
  const btn    = document.getElementById('searchBtn');
  const status = document.getElementById('searchStatus');
  const grid   = document.getElementById('imgGrid');

  btn.disabled    = true;
  btn.textContent = '⏳ Recherche...';
  status.textContent = 'Recherche en cours...';
  status.className   = 'search-status loading';
  grid.innerHTML     = '';

  try {
    const fd = new FormData();
    fd.append('query', query);
    const res  = await adminFetch('../api/search.php', { method: 'POST', body: fd });
    const data = await res.json();

    if (!data.results || !data.results.length) {
      status.textContent = 'Aucune image trouvée. Entrez une URL manuellement.';
      status.className   = 'search-status error';
      showManualOption(query);
    } else {
      status.textContent = data.results.length + ' résultats — cliquez sur une image.';
      status.className   = 'search-status ok';
      renderImgGrid(data.results, query);
    }
  } catch(e) {
    status.textContent = 'Erreur réseau.';
    status.className   = 'search-status error';
  } finally {
    btn.disabled    = false;
    btn.textContent = '🔍 Chercher';
  }
}

function renderImgGrid(results, query) {
  const grid = document.getElementById('imgGrid');
  grid.innerHTML = '';
  results.forEach(r => {
    const d = document.createElement('div');
    d.className = 'img-option';
    d.innerHTML = `<img src="${safeImageUrl(r.thumbnail || r.imageUrl)}" loading="lazy" onerror="this.src='data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🌬️</text></svg>'">`;
    d.onclick = () => selectImg(r.imageUrl, query);
    grid.appendChild(d);
  });
  const m = document.createElement('div');
  m.className = 'img-option img-manual';
  m.innerHTML = '<span>🔗</span><small>URL manuelle</small>';
  m.onclick   = () => askManualUrl(query);
  grid.appendChild(m);
}

function showManualOption(query) {
  const grid = document.getElementById('imgGrid');
  const m = document.createElement('div');
  m.className = 'img-option img-manual';
  m.innerHTML = '<span>🔗</span><small>Coller URL image</small>';
  m.onclick   = () => askManualUrl(query);
  grid.appendChild(m);
}

function askManualUrl(query) {
  const url = prompt('Collez l\'URL de l\'image :');
  if (url && url.startsWith('http')) selectImg(url, query);
}

async function selectImg(url, query) {
  // Show preview immediately with external URL
  document.getElementById('selectedImg').src = url;
  selectedImgUrl = url;
  showStep('step2');
  document.getElementById('fPrice').focus();

  // Save image to server in background
  const token = imgFormToken;
  try {
    const res  = await adminFetch('../api/save_image.php', {
      method:  'POST',
      headers: { 'Content-Type': 'application/json' },
      body:    JSON.stringify({ url }),
    });
    const json = await res.json();
    if (token !== imgFormToken || selectedImgUrl !== url) return; // autre produit ouvert entre-temps
    if (json.path) {
      selectedImgUrl = json.path;
      document.getElementById('selectedImg').src = '../' + json.path;
    }
  } catch (e) {
    // Keep external URL as fallback
  }
}

// ─── Éditer produit ──────────────────────────────
function editProduct(p) {
  isEditing = true;
  aiData    = null;
  document.getElementById('modalTitle').textContent = 'Modifier le produit';
  document.getElementById('editId').value   = p.id;
  fillProductForm(p, true);
}

function copyProduct(p) {
  isEditing = false;
  aiData    = null;
  document.getElementById('modalTitle').textContent = 'Copier le produit';
  document.getElementById('editId').value = '';
  fillProductForm(p, false);
  var nvEl = document.getElementById('fNouveau');
  if (nvEl) { nvEl.checked = true; updateNvSlider(); }
  const st = document.getElementById('imgUrlStatus');
  if (st && p.image_url) {
    st.textContent = '⚠️ Photo copiée du produit d\'origine — changez-la si besoin.';
    st.style.color = '#d97706';
  }
  setTimeout(() => document.getElementById('fName').focus(), 100);
}

function fillProductForm(p, keepBarcode) {
  document.getElementById('fName').value    = p.name    || '';
  document.getElementById('fBrand').value   = p.brand   || '';
  document.getElementById('fRayon').value   = keepBarcode ? (p.rayon || '') : '';
  checkRayon();
  document.getElementById('fFlavor').value  = p.flavor  || '';
  document.getElementById('fSize').value    = p.size    || '';
  document.getElementById('fPrice').value   = p.price   || '';
  document.getElementById('fActive').value  = p.active;
  document.getElementById('fCategory').value = p.category_id || '';
  const descEl    = document.getElementById('fDesc');
  const barcodeEl = document.getElementById('fBarcode');
  if (descEl)    descEl.value    = p.description || '';
  if (barcodeEl) barcodeEl.value = keepBarcode ? (p.barcode || '') : '';
  setBarcodeWarning(null);
  if (barcodeEl && barcodeEl.value) scheduleBarcodeDuplicateCheck();
  var scEl = document.getElementById('fSurCommande');
  if (scEl) { scEl.checked = parseInt(p.sur_commande || 0) === 1; updateScSlider(); }
  var nvEl = document.getElementById('fNouveau');
  if (nvEl) { nvEl.checked = parseInt(p.nouveau || 0) === 1; updateNvSlider(); }
  var afEl = document.getElementById('fAffiche');
  if (afEl) { afEl.checked = keepBarcode && parseInt(p.affiche || 0) === 1; updateAfSlider(); }

  var zoomEl = document.getElementById('fZoom');
  if (zoomEl) { var zv = parseFloat(p.image_zoom) || 1; zoomEl.value = zv; updateZoomDisplay(zv); }

  imgFormToken++;
  selectedImgUrl = p.image_url || '';
  const imgEl = document.getElementById('selectedImg');
  const ph    = document.getElementById('imgPlaceholder');
  const urlInput  = document.getElementById('imgUrlInput');
  const urlStatus = document.getElementById('imgUrlStatus');
  if (selectedImgUrl) {
    imgEl.src           = selectedImgUrl.startsWith('uploads/') ? '../' + selectedImgUrl : selectedImgUrl;
    imgEl.style.display = 'block';
    ph.style.display    = 'none';
    if (urlInput) urlInput.value = selectedImgUrl;
  } else {
    imgEl.src           = '';
    imgEl.style.display = 'none';
    ph.style.display    = '';
    if (urlInput) urlInput.value = '';
  }
  if (urlStatus) urlStatus.textContent = '';

  showStep('step2');
  document.getElementById('modal').style.display = 'flex';
}

// ─── Enregistrer ─────────────────────────────────
async function saveProduct() {
  const name = document.getElementById('fName').value.trim();
  if (!name) { alert('Le nom est obligatoire.'); return; }

  const btn = document.getElementById('saveBtn');
  btn.disabled    = true;
  btn.textContent = '⏳ Enregistrement...';

  if (selectedImgUrl.startsWith('http')) {
    try {
      const r = await adminFetch('../api/save_image.php', {
        method:  'POST',
        headers: { 'Content-Type': 'application/json' },
        body:    JSON.stringify({ url: selectedImgUrl }),
      });
      const j = await r.json();
      if (j.path) selectedImgUrl = j.path;
    } catch (e) { /* URL externe conservée */ }
  }

  const id     = document.getElementById('editId').value;
  const method = id ? 'PUT' : 'POST';
  const action = id ? 'edit' : 'add';

  const payload = {
    id:          id || undefined,
    name,
    brand:       document.getElementById('fBrand').value.trim(),
    rayon:       document.getElementById('fRayon').value.trim(),
    flavor:      document.getElementById('fFlavor').value.trim(),
    size:        document.getElementById('fSize').value.trim(),
    description: document.getElementById('fDesc').value.trim(),
    barcode:     document.getElementById('fBarcode').value.trim(),
    category_id: document.getElementById('fCategory').value || null,
    price:       document.getElementById('fPrice').value || null,
    image_url:    selectedImgUrl,
    active:       parseInt(document.getElementById('fActive').value),
    sur_commande: document.getElementById('fSurCommande').checked ? 1 : 0,
    nouveau:      document.getElementById('fNouveau').checked ? 1 : 0,
    affiche:      document.getElementById('fAffiche').checked ? 1 : 0,
    image_zoom:   parseFloat(document.getElementById('fZoom').value) || 1,
  };

  const duplicate = await checkBarcodeDuplicateNow();
  if (duplicate) {
    alert('⚠️ Ce code-barres existe déjà sur : ' + (duplicate.name || 'Produit'));
    btn.disabled    = false;
    btn.textContent = '💾 Enregistrer';
    return;
  }

  try {
    const res  = await adminFetch(`../api/products.php?action=${action}`, {
      method,
      headers: { 'Content-Type': 'application/json' },
      body:    JSON.stringify(payload)
    });
    const json = await res.json();
    if (json.error) {
      alert('❌ Erreur : ' + json.error);
      btn.disabled    = false;
      btn.textContent = '💾 Enregistrer';
      return;
    }
    closeModal();
    window.location.reload();
  } catch(e) {
    alert('❌ Erreur réseau : ' + e.message);
    btn.disabled    = false;
    btn.textContent = '💾 Enregistrer';
  }
}

// ─── Supprimer ───────────────────────────────────
async function deleteProduct(id, name) {
  if (!confirm(`Supprimer "${name}" ?`)) return;
  await adminFetch(`../api/products.php?action=delete&id=${id}`, { method: 'DELETE' });
  document.getElementById('row-' + id)?.remove();
}

// ─── Bulk actions ────────────────────────────────
function getVisibleCards() {
  return [...document.querySelectorAll('#productTableBody .admin-card')]
    .filter(card => card.style.display !== 'none');
}

function getVisibleChecks() {
  return getVisibleCards()
    .map(card => card.querySelector('.row-check'))
    .filter(Boolean);
}

function getSelectedIds() {
  return [...new Set([...document.querySelectorAll('.row-check:checked')].map(c => c.value))];
}

function updateBulkBar() {
  const ids = getSelectedIds();
  const visibleChecks = getVisibleChecks();
  const visibleChecked = visibleChecks.filter(c => c.checked);
  const bar = document.getElementById('bulkBar');
  bar.style.display = ids.length ? 'flex' : 'none';
  document.getElementById('bulkCount').textContent = ids.length + ' sélectionné(s)';
  document.getElementById('checkAll').indeterminate =
    visibleChecked.length > 0 && visibleChecked.length < visibleChecks.length;
  document.getElementById('checkAll').checked =
    visibleChecks.length > 0 && visibleChecked.length === visibleChecks.length;
}

function toggleAll(cb) {
  getVisibleChecks().forEach(c => c.checked = cb.checked);
  updateBulkBar();
}

function clearSelection() {
  document.querySelectorAll('.row-check').forEach(c => c.checked = false);
  document.getElementById('checkAll').checked = false;
  updateBulkBar();
}

async function bulkSetActive(val) {
  const ids = getSelectedIds();
  if (!ids.length) return;
  const label = val ? 'afficher' : 'masquer';
  if (!confirm(`${label.charAt(0).toUpperCase()+label.slice(1)} ${ids.length} produit(s) ?`)) return;
  await adminFetch('../api/products.php?action=bulk_active', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ids, active: val })
  });
  location.reload();
}

async function bulkSetNouveau(val) {
  const ids = getSelectedIds();
  if (!ids.length) return;
  if (!confirm((val ? 'Marquer « Nouveau » ' : 'Retirer « Nouveau » de ') + ids.length + ' produit(s) ?')) return;
  await adminFetch('../api/products.php?action=bulk_nouveau', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ids, nouveau: val })
  });
  location.reload();
}

async function bulkSetAffiche(val) {
  const ids = getSelectedIds();
  if (!ids.length) return;
  if (!confirm((val ? 'Mettre à l\'affiche ' : 'Retirer de l\'affiche ') + ids.length + ' produit(s) ?'
      + (val ? '\n\nSeuls les produits à l\'affiche tourneront en haut du site, sur la TV et la tablette.' : ''))) return;
  await adminFetch('../api/products.php?action=bulk_affiche', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ids, affiche: val })
  });
  location.reload();
}

async function bulkBrandPrompt() {
  const ids = getSelectedIds();
  if (!ids.length) return;
  const brand = prompt('Marque pour ' + ids.length + ' produit(s) (ex : JNR) :');
  if (brand === null || !brand.trim()) return;
  await adminFetch('../api/products.php?action=bulk_brand', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ids, brand: brand.trim() })
  });
  location.reload();
}

async function bulkDelete() {
  const ids = getSelectedIds();
  if (!ids.length) return;
  if (!confirm(`Supprimer définitivement ${ids.length} produit(s) ?`)) return;
  await adminFetch('../api/products.php?action=bulk_delete', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ids })
  });
  location.reload();
}

function bulkExportPDF() {
  var ids = getSelectedIds();
  if (!ids.length) { alert('Aucun produit sélectionné.'); return; }
  document.getElementById('pdfIds').value = JSON.stringify(ids);
  document.getElementById('pdfPicker').style.display = 'flex';
}

function submitPdf(perPage) {
  document.getElementById('pdfPicker').style.display = 'none';
  document.getElementById('pdfPerPage').value = perPage;
  document.getElementById('pdfForm').submit();
}

function bulkExportTV() {
  var ids = getSelectedIds();
  if (!ids.length) { alert('Aucun produit sélectionné.'); return; }
  document.getElementById('tvIds').value = JSON.stringify(ids);
  document.getElementById('tvForm').submit();
}

function bulkPricePrompt() {
  const ids = getSelectedIds();
  if (!ids.length) return;
  document.getElementById('bulkPriceModal').style.display = 'flex';
  document.getElementById('bulkPriceDesc').textContent = ids.length + ' produit(s) sélectionné(s)';
  document.getElementById('bulkPriceInput').value = '';
  document.getElementById('bulkPriceInput').focus();
}

function closeBulkPrice() {
  document.getElementById('bulkPriceModal').style.display = 'none';
}

async function applyBulkPrice() {
  const ids   = getSelectedIds();
  const price = parseFloat(document.getElementById('bulkPriceInput').value);
  if (!ids.length || isNaN(price) || price < 0) return;
  await adminFetch('../api/products.php?action=bulk_price', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ids, price })
  });
  closeBulkPrice();
  location.reload();
}

// ─── Bulk Category ───────────────────────────────
function bulkCatPrompt() {
  const ids = getSelectedIds();
  if (!ids.length) return;
  document.getElementById('bulkCatModal').style.display = 'flex';
  document.getElementById('bulkCatDesc').textContent = ids.length + ' produit(s) sélectionné(s)';
}

function closeBulkCat() {
  document.getElementById('bulkCatModal').style.display = 'none';
}

async function applyBulkCat() {
  const ids   = getSelectedIds();
  const catId = parseInt(document.getElementById('bulkCatSelect').value);
  if (!ids.length || isNaN(catId)) return;
  await adminFetch('../api/products.php?action=bulk_category', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ids, category_id: catId })
  });
  closeBulkCat();
  location.reload();
}

// ─── Admin Barcode Scanner ───────────────────────
let adminScanner = null;

function openAdminScanner() {
  document.getElementById('adminScannerOverlay').style.display = 'flex';
  adminScanner = new Html5Qrcode('adminScannerBox');
  adminScanner.start(
    { facingMode: 'environment' },
    { fps: 10, qrbox: { width: 280, height: 140 } },
    (decodedText) => {
      document.getElementById('fBarcode').value = decodedText;
      checkBarcodeDuplicateNow();
      closeAdminScanner();
    },
    () => {}
  ).catch(err => {
    alert('Caméra inaccessible : ' + err);
    closeAdminScanner();
  });
}

function closeAdminScanner() {
  if (adminScanner) {
    adminScanner.stop().catch(() => {});
    adminScanner = null;
  }
  document.getElementById('adminScannerOverlay').style.display = 'none';
}

// ─── Nouveau toggle ───────────────────────────
function toggleNV() {
  var cb = document.getElementById('fNouveau');
  cb.checked = !cb.checked;
  updateNvSlider();
}
function updateNvSlider() {
  var checked = document.getElementById('fNouveau').checked;
  var slider  = document.getElementById('nvSlider');
  var knob    = document.getElementById('nvKnob');
  if (slider) slider.style.background = checked ? '#e30613' : '#ddd';
  if (knob)   knob.style.left         = checked ? '25px'    : '3px';
}

// ─── À l'affiche toggle ────────────────────────
function toggleAF() {
  var cb = document.getElementById('fAffiche');
  cb.checked = !cb.checked;
  updateAfSlider();
}
function updateAfSlider() {
  var checked = document.getElementById('fAffiche').checked;
  var slider  = document.getElementById('afSlider');
  var knob    = document.getElementById('afKnob');
  if (slider) slider.style.background = checked ? '#0f766e' : '#ddd';
  if (knob)   knob.style.left         = checked ? '25px'    : '3px';
}

// ─── Sur commande toggle ──────────────────────
function toggleSC() {
  var cb = document.getElementById('fSurCommande');
  cb.checked = !cb.checked;
  updateScSlider();
}
function updateScSlider() {
  var checked = document.getElementById('fSurCommande').checked;
  var slider  = document.getElementById('scSlider');
  var knob    = document.getElementById('scKnob');
  if (slider) slider.style.background = checked ? '#e94560' : '#ddd';
  if (knob)   knob.style.left         = checked ? '25px'    : '3px';
}

function changeZoom(delta) {
  var el = document.getElementById('fZoom');
  var v = Math.round((parseFloat(el.value) + delta) * 1000) / 1000;
  v = Math.max(1.0, Math.min(2.5, v));
  el.value = v;
  updateZoomDisplay(v);
}

function applyZoomInput(pctStr) {
  var pct = parseFloat(pctStr);
  if (isNaN(pct)) return;
  pct = Math.max(100, Math.min(250, pct));
  document.getElementById('fZoom').value = (Math.round(pct * 10) / 1000).toFixed(3);
  previewZoom(pct / 100);
}
// Aperçu du zoom directement sur la photo de la fenêtre
function previewZoom(z) {
  var img = document.getElementById('selectedImg');
  if (img) img.style.transform = 'scale(' + Math.max(1, Math.min(2.5, parseFloat(z) || 1)) + ')';
}

function normalizeZoomInput(inputEl) {
  var pct = parseFloat(inputEl.value);
  if (isNaN(pct)) pct = 100;
  pct = Math.max(100, Math.min(250, pct));
  inputEl.value = pct.toFixed(1);
  document.getElementById('fZoom').value = (pct / 100).toFixed(3);
}

function updateZoomDisplay(val) {
  var pct = Math.round(parseFloat(val) * 1000) / 10;
  var el = document.getElementById('zoomVal');
  if (el) el.value = pct.toFixed(1);
  previewZoom(val);
}

/* ── Card-level inline zoom controls ───────────────────────────── */
var _cardZoomTimers = {};

function _cardApplyZoom(productId, pct) {
  pct = Math.max(100, Math.min(250, pct));
  var zoom = Math.round(pct * 10) / 1000;
  var card = document.querySelector('[data-id="' + productId + '"] .tc-card');
  if (card) card.style.setProperty('--img-zoom', zoom.toFixed(3));
  var inp = document.getElementById('czoom-' + productId);
  if (inp) inp.value = pct.toFixed(1);
  clearTimeout(_cardZoomTimers[productId]);
  _cardZoomTimers[productId] = setTimeout(function () {
    adminFetch('save_zoom.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: productId, image_zoom: zoom })
    }).catch(function (e) { console.warn('zoom save failed', e); });
  }, 400);
}

function cardZoom(productId, delta) {
  var inp = document.getElementById('czoom-' + productId);
  var pct = parseFloat(inp ? inp.value : 100) || 100;
  _cardApplyZoom(productId, Math.round((pct + delta * 100) * 10) / 10);
}

function cardZoomLive(productId, value) {
  var pct = parseFloat(value);
  if (isNaN(pct)) return;
  var zoom = Math.max(1.0, Math.min(2.5, pct / 100));
  var card = document.querySelector('[data-id="' + productId + '"] .tc-card');
  if (card) card.style.setProperty('--img-zoom', zoom.toFixed(3));
}

function cardZoomBlur(productId, inputEl) {
  var pct = parseFloat(inputEl.value) || 100;
  _cardApplyZoom(productId, pct);
}

function clearForm() {
  ['fName','fBrand','fRayon','fFlavor','fSize','fBarcode','fPrice'].forEach(id => document.getElementById(id).value = '');
  checkRayon();
  setBarcodeWarning(null);
  document.getElementById('fDesc').value     = '';
  document.getElementById('fCategory').value = '';
  document.getElementById('fActive').value   = '1';
  var scEl = document.getElementById('fSurCommande');
  if (scEl) { scEl.checked = false; updateScSlider(); }
  // Un produit qu'on ajoute est « Nouveau » par défaut
  var nvEl = document.getElementById('fNouveau');
  if (nvEl) { nvEl.checked = true; updateNvSlider(); }
  var afEl = document.getElementById('fAffiche');
  if (afEl) { afEl.checked = false; updateAfSlider(); }
  var zoomEl = document.getElementById('fZoom');
  if (zoomEl) { zoomEl.value = 1; updateZoomDisplay(1); }
  const imgEl = document.getElementById('selectedImg');
  imgEl.src = '';
  imgEl.style.display = 'none';
  document.getElementById('imgPlaceholder').style.display = '';
  const urlInput = document.getElementById('imgUrlInput');
  if (urlInput) urlInput.value = '';
  const urlStatus = document.getElementById('imgUrlStatus');
  if (urlStatus) urlStatus.textContent = '';
}

document.addEventListener('DOMContentLoaded', function() {
  const barcodeInput = document.getElementById('fBarcode');
  if (!barcodeInput) return;
  barcodeInput.addEventListener('input', scheduleBarcodeDuplicateCheck);
  barcodeInput.addEventListener('blur', checkBarcodeDuplicateNow);
});

function previewImageUrl(val) {
  const imgEl = document.getElementById('selectedImg');
  const ph    = document.getElementById('imgPlaceholder');
  val = (val || '').trim();
  if (val && val.startsWith('http')) {
    imgEl.src           = val;
    imgEl.style.display = 'block';
    ph.style.display    = 'none';
    selectedImgUrl      = val; // l'image affichée = l'image enregistrée
  } else if (val && val.startsWith('uploads/')) {
    imgEl.src           = '../' + val;
    imgEl.style.display = 'block';
    ph.style.display    = 'none';
    selectedImgUrl      = val;
  } else {
    imgEl.src           = '';
    imgEl.style.display = 'none';
    ph.style.display    = '';
    if (!val) selectedImgUrl = '';
  }
}

async function uploadLocalImage(input) {
  const file   = input.files[0];
  const status = document.getElementById('imgUrlStatus');
  if (!file) return;
  status.textContent = '⏳ Yükleniyor...';
  status.style.color = '#888';

  const fd = new FormData();
  fd.append('image', file);
  const token = imgFormToken;

  try {
    const res  = await adminFetch('../api/upload_image.php', { method: 'POST', body: fd });
    const json = await res.json();
    if (token !== imgFormToken) { input.value = ''; return; } // autre produit ouvert entre-temps
    if (json.path) {
      const imgEl = document.getElementById('selectedImg');
      const ph    = document.getElementById('imgPlaceholder');
      selectedImgUrl      = json.path;
      imgEl.src           = '../' + json.path;
      imgEl.style.display = 'block';
      ph.style.display    = 'none';
      document.getElementById('imgUrlInput').value = json.path;
      status.textContent = '✅ Fotoğraf yüklendi.';
      status.style.color = '#16a34a';
    } else {
      status.textContent = '❌ ' + (json.error || 'Hata');
      status.style.color = '#e94560';
    }
  } catch (e) {
    status.textContent = '❌ Bağlantı hatası';
    status.style.color = '#e94560';
  }
  input.value = '';
}

async function loadImageFromUrl() {
  const url    = document.getElementById('imgUrlInput').value.trim();
  const status = document.getElementById('imgUrlStatus');
  if (url && url.startsWith('uploads/')) {
    const imgEl = document.getElementById('selectedImg');
    const ph    = document.getElementById('imgPlaceholder');
    imgEl.src           = '../' + url;
    imgEl.style.display = 'block';
    ph.style.display    = 'none';
    selectedImgUrl      = url;
    status.textContent  = '✅ Image locale.';
    status.style.color  = '#16a34a';
    return;
  }
  if (!url || !url.startsWith('http')) {
    status.textContent = 'Veuillez saisir une URL valide.';
    status.style.color = '#e94560';
    return;
  }
  status.textContent = '⏳ Chargement...';
  status.style.color = '#888';

  // Show preview immediately
  const imgEl = document.getElementById('selectedImg');
  const ph    = document.getElementById('imgPlaceholder');
  imgEl.src           = url;
  imgEl.style.display = 'block';
  ph.style.display    = 'none';
  selectedImgUrl      = url;

  // Save to server in background
  const token = imgFormToken;
  try {
    const res  = await adminFetch('../api/save_image.php', {
      method:  'POST',
      headers: { 'Content-Type': 'application/json' },
      body:    JSON.stringify({ url }),
    });
    const json = await res.json();
    if (token !== imgFormToken || selectedImgUrl !== url) return; // autre produit ouvert entre-temps
    if (json.path) {
      selectedImgUrl      = json.path;
      imgEl.src           = '../' + json.path;
      status.textContent  = '✅ Image enregistrée.';
      status.style.color  = '#16a34a';
    } else {
      status.textContent = '⚠️ Image utilisée telle quelle (URL externe).';
      status.style.color = '#d97706';
    }
  } catch (e) {
    status.textContent = '⚠️ Erreur réseau — URL externe conservée.';
    status.style.color = '#d97706';
  }
}
</script>

<!-- Bulk Price Modal -->
<div id="bulkCatModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:16px;padding:28px;width:340px;box-shadow:0 20px 60px rgba(0,0,0,.3);">
    <h3 style="margin:0 0 16px;font-size:18px;">🏷️ Changer la catégorie</h3>
    <p style="margin:0 0 16px;font-size:13px;color:#666;" id="bulkCatDesc"></p>
    <select id="bulkCatSelect" style="width:100%;padding:12px;border:2px solid #e8e8e8;border-radius:10px;font-size:15px;font-weight:600;margin-bottom:20px;outline:none;">
      <?php foreach ($categories as $cat): ?>
      <option value="<?= (int)$cat['id'] ?>"><?= h($cat['icon'] ?? '') ?> <?= h($cat['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <div style="display:flex;gap:10px;justify-content:flex-end;">
      <button onclick="closeBulkCat()" style="padding:10px 20px;background:#f5f5f5;border:none;border-radius:8px;cursor:pointer;font-weight:600;">Annuler</button>
      <button onclick="applyBulkCat()" style="padding:10px 20px;background:#6d28d9;color:#fff;border:none;border-radius:8px;cursor:pointer;font-weight:700;">Appliquer</button>
    </div>
  </div>
</div>

<div id="bulkPriceModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:16px;padding:28px;width:320px;box-shadow:0 20px 60px rgba(0,0,0,.3);">
    <h3 style="margin:0 0 16px;font-size:18px;">💶 Changer le prix</h3>
    <p style="margin:0 0 16px;font-size:13px;color:#666;" id="bulkPriceDesc"></p>
    <div style="display:flex;align-items:center;border:2px solid #e8e8e8;border-radius:10px;overflow:hidden;margin-bottom:20px;">
      <span style="padding:12px 14px;background:#f5f5f5;font-weight:700;font-size:16px;">€</span>
      <input type="number" id="bulkPriceInput" placeholder="14.90" step="0.10" min="0"
        style="flex:1;border:none;outline:none;padding:12px;font-size:16px;"
        onkeydown="if(event.key==='Enter')applyBulkPrice()">
    </div>
    <div style="display:flex;gap:10px;justify-content:flex-end;">
      <button onclick="closeBulkPrice()" style="padding:10px 20px;background:#f5f5f5;border:none;border-radius:8px;cursor:pointer;font-weight:600;">Annuler</button>
      <button onclick="applyBulkPrice()" style="padding:10px 20px;background:#00C896;color:#fff;border:none;border-radius:8px;cursor:pointer;font-weight:700;">Appliquer</button>
    </div>
  </div>
</div>
</body>
</html>
