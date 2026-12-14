<?php
// Page TV : jamais gardée en mémoire par le navigateur, et les fichiers CSS/JS ont un numéro de version
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
?>
<!DOCTYPE html>
<html lang="fr" data-tv>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
<title>Tabacoudon — Vitrine TV</title>
<meta name="robots" content="noindex, nofollow">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Abril+Fatface&family=Libre+Baskerville:ital,wght@0,400;0,700;1,400&display=swap" rel="stylesheet">
<link rel="stylesheet" href="vitrine.css?v=<?= (int)@filemtime(__DIR__ . '/vitrine.css') ?>">
</head>
<body>

<!-- ══ MODE VITRINE (personne ne touche l'écran) ══ -->
<section id="attract" class="attract" aria-hidden="false">
  <header class="a-top">
    <div class="a-logo">Tabacoudon</div>
    <div class="a-ribbon">Le journal du vapoteur</div>
    <div class="a-clock" id="aClock"></div>
  </header>
  <div class="a-stage" id="aStage"></div>
  <div class="a-touch"><span class="a-hand">☝</span> Touchez l'écran pour découvrir nos <b id="aCount">produits</b></div>
  <footer class="a-ticker"><div class="a-ticker-track" id="aTicker"></div></footer>
</section>

<!-- ══ CATALOGUE ══ -->
<section id="catalog" class="catalog" hidden>
  <header class="c-top">
    <div class="c-brand" id="cBrand">
      <div class="c-logo">Tabacoudon</div>
      <div class="c-ribbon">Le journal du vapoteur</div>
    </div>
    <div class="c-dline">
      <span id="cDate"></span>
      <span class="c-count" id="cCount"></span>
    </div>
  </header>
  <div class="c-body">
    <nav class="c-rail" id="cRail" aria-label="Rubriques"></nav>
    <div class="c-main">
      <div class="c-flavors" id="cFlavors"></div>
      <div class="c-scroll" id="cScroll">
        <div id="cGrid"></div>
        <p class="c-foot">Tous ces articles sont en vente au comptoir · Demandez conseil à notre équipe · Vente interdite aux mineurs</p>
      </div>
    </div>
  </div>
</section>

<!-- ══ FICHE ARTICLE ══ -->
<div id="detail" class="detail" hidden></div>

<div id="loading" class="loading">
  <div class="c-logo">Tabacoudon</div>
  <p>Composition de l'édition du jour…</p>
</div>

<script src="vitrine.js?v=<?= (int)@filemtime(__DIR__ . '/vitrine.js') ?>"></script>
</body>
</html>
