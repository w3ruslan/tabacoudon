<?php
// Menu latéral commun aux pages d'administration. Utilisation : $navActive = 'produits' | 'categories' | 'procuration' | 'parametres'
if (!isset($navActive)) { http_response_code(404); exit; }
$jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
$mois  = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$navDate = ucfirst($jours[(int)date('w')]) . ' ' . date('j') . ' ' . $mois[(int)date('n') - 1] . ' ' . date('Y');
$navLink = function (string $key, string $href, string $label, string $icon) use ($navActive) {
    $on = $navActive === $key ? ' active' : '';
    return '<a href="' . $href . '" class="nav-item' . $on . '"' . ($on ? ' aria-current="page"' : '') . '>' . $icon . '<span>' . $label . '</span></a>';
};
$ico = [
  'produits'   => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3.5 7.5 12 3l8.5 4.5v9L12 21l-8.5-4.5z"/><path d="M3.5 7.5 12 12l8.5-4.5M12 12v9"/></svg>',
  'categories' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.4"/></svg>',
  'parametres' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/></svg>',
  'procuration' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 11h6M9 14h6"/><path d="M9 18c1-1.5 2-1.5 2.5 0s1.5 0 3.5-.5"/></svg>',
  'site'       => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>',
  'sortie'     => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 8l-4 4 4 4M6 12h10"/></svg>',
];
?>
<aside class="sidebar">
  <div class="sidebar-logo">
    <div class="s-kick">L'édition du gérant</div>
    <div class="s-name"><?= htmlspecialchars(SHOP_NAME) ?></div>
    <div class="s-role">Administration</div>
  </div>
  <nav class="sidebar-nav">
    <div class="nav-label">Gérer</div>
    <?= $navLink('produits', 'dashboard.php', 'Produits', $ico['produits']) ?>
    <?= $navLink('categories', 'categories.php', 'Catégories', $ico['categories']) ?>
    <?= $navLink('procuration', 'procuration.php', 'Procuration', $ico['procuration']) ?>
    <?= $navLink('parametres', 'settings.php', 'Paramètres', $ico['parametres']) ?>
    <div class="nav-label">Consulter</div>
    <a href="../index.php" class="nav-item" target="_blank" rel="noopener"><?= $ico['site'] ?><span>Voir le site</span></a>
  </nav>
  <div class="s-foot">
    <div class="s-date"><?= htmlspecialchars($navDate) ?></div>
    <a href="logout.php" class="nav-item logout"><?= $ico['sortie'] ?><span>Déconnexion</span></a>
  </div>
</aside>
