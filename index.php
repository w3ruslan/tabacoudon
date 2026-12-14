<?php
require_once 'config.php';
$assetV = function (string $f): int { return (int)@filemtime(__DIR__ . '/assets/' . $f); };
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#ffffff">
  <title><?= SHOP_NAME ?> — Catalogue E-Liquid</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Abril+Fatface&family=Libre+Baskerville:ital,wght@0,400;0,700;1,400&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/journal.css?v=<?= $assetV('journal.css') ?>">
</head>
<body class="storefront-page">

<!-- ══ AVIS AU LECTEUR (vérification d'âge) ══ -->
<div id="ageGate" class="age-gate-overlay">
  <div class="age-gate-box">
    <div class="age-gate-kicker">Avis au lecteur</div>
    <div class="age-gate-brand"><?= SHOP_NAME ?></div>
    <div class="age-gate-title">Vérification d'âge</div>
    <p class="age-gate-text">
      Ce site présente des produits à base de nicotine.<br>
      L'accès est <strong>strictement réservé aux personnes majeures</strong>.
    </p>
    <p class="age-gate-question">Avez-vous <strong>18 ans ou plus</strong> ?</p>
    <div class="age-gate-btns">
      <button class="age-gate-yes" onclick="ageAccept()">Oui, j'ai 18 ans ou plus</button>
      <button class="age-gate-no"  onclick="ageDecline()">Non, j'ai moins de 18 ans</button>
    </div>
    <p class="age-gate-legal">En entrant sur ce site, vous confirmez avoir l'âge légal requis et acceptez nos conditions d'utilisation.</p>
  </div>
</div>

<script>
(function() {
  if (!sessionStorage.getItem('age_ok')) {
    document.getElementById('ageGate').style.display = 'flex';
    document.body.style.overflow = 'hidden';
  }
})();
function ageAccept() {
  sessionStorage.setItem('age_ok', '1');
  var g = document.getElementById('ageGate');
  g.classList.add('age-gate-hide');
  setTimeout(function(){ g.style.display = 'none'; document.body.style.overflow = ''; }, 400);
}
function ageDecline() {
  document.getElementById('ageGate').innerHTML =
    '<div class="age-gate-box">' +
    '<div class="age-gate-kicker">Avis au lecteur</div>' +
    '<div class="age-gate-title">Accès refusé</div>' +
    '<p class="age-gate-text">Désolé, ce site est réservé aux personnes majeures.<br>Vous allez être redirigé(e).</p>' +
    '</div>';
  setTimeout(function(){ window.location.href = 'https://www.google.fr'; }, 2500);
}
</script>

<div class="page">

<!-- ══ EN-TÊTE DU JOURNAL ══ -->
<header class="mast">
  <div class="mast-kick"><span>Supplément illustré</span><span>Paraît chaque jour · Oudon</span></div>
  <h1 class="mast-name"><?= htmlspecialchars(SHOP_NAME) ?></h1>
  <div class="mast-ribbon">Le journal du vapoteur</div>
  <div class="mast-dline">
    <span id="dateLine">Oudon</span>
    <span class="mast-tag"><?= htmlspecialchars(SHOP_TAGLINE) ?></span>
    <span id="productCount" class="product-count"></span>
  </div>
</header>

<!-- ══ OUTILS : recherche, catégories, tri ══ -->
<div class="tools no-print">
  <div class="search-box">
    <input type="text" id="searchInput" placeholder="Que cherchez-vous aujourd'hui ?" oninput="filterProducts(this.value)" autocomplete="off" aria-label="Rechercher un arôme, un produit">
    <button class="search-clear" id="searchClear" onclick="clearSearch()" style="display:none" aria-label="Effacer">✕</button>
  </div>
  <div class="tools-btns">
    <a class="btn" href="#boutique">Horaires &amp; adresse</a>
    <select id="sortSelect" class="btn sort-select" onchange="applySort()" aria-label="Trier">
      <option value="">Tri : par défaut</option>
      <option value="name">Nom A→Z</option>
      <option value="price-asc">Prix croissant</option>
      <option value="price-desc">Prix décroissant</option>
    </select>
  </div>
</div>

<!-- ══ RUBRIQUES (catégories) ══ -->
<nav class="cat-chips no-print" id="catButtons" aria-label="Catégories">
  <button class="cat-btn active" data-cat="0" onclick="switchCat(0, this)">Tout</button>
</nav>

<!-- ══ À LA UNE ══ -->
<section id="une" class="une" style="display:none"></section>

<!-- ══ CATALOGUE ══ -->
<main class="catalog-main">
  <div id="loading" class="loading-state">
    <p>Composition de l'édition du jour…</p>
  </div>
  <div id="emptyState" class="empty-state" style="display:none">
    <p>Aucun article ne correspond à votre recherche.</p>
  </div>
  <div id="productGrid" class="product-grid" style="display:none"></div>
</main>

<!-- ══ LA BOUTIQUE ══ -->
<section class="boutique" id="boutique">
  <h2 class="boutique-title">Où nous trouver</h2>
  <div class="boutique-grid">
    <div class="boutique-col">
      <div class="boutique-kick">L'adresse</div>
      <p class="boutique-big">57 rue Alphonse Fouschard<br>44521 Oudon</p>
      <a class="btn btn-fill" id="mapsBtn" href="https://www.google.com/maps/search/?api=1&amp;query=57+rue+Alphonse+Fouschard+44521+Oudon" target="_blank" rel="noopener">Itinéraire ›</a>
    </div>
    <div class="boutique-col">
      <div class="boutique-kick">Horaires d'ouverture</div>
      <table class="hours">
        <tr><td>Lundi – Vendredi</td><td>7h – 21h</td></tr>
        <tr><td>Samedi</td><td>8h30 – 21h</td></tr>
        <tr><td>Dimanche</td><td>8h30 – 21h</td></tr>
        <tr><td>Jours fériés</td><td>8h30 – 21h</td></tr>
      </table>
    </div>
    <div class="boutique-col">
      <div class="boutique-kick">Une question ?</div>
      <p class="boutique-big"><a href="tel:+33753753545">07 53 75 35 45</a></p>
      <p class="boutique-note">Tous les articles sont en vente au comptoir. Un produit manque ? Nous le commandons pour vous.</p>
    </div>
  </div>
</section>

<footer class="site-footer no-print">
  <p><?= htmlspecialchars(SHOP_NAME) ?> · Oudon · © <?= date('Y') ?> — Vente réservée aux personnes majeures</p>
</footer>

</div>

<!-- ══ FICHE ARTICLE ══ -->
<div id="detailOverlay" style="display:none"></div>

<script src="assets/app.js?v=<?= $assetV('app.js') ?>"></script>
</body>
</html>
