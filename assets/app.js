const API = 'api/products.php';
let currentCat   = 0;
let productsCache = [];

function escapeHtml(value) {
  return String(value == null ? '' : value).replace(/[&<>"']/g, function(ch) {
    return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[ch];
  });
}

function safeColor(value) {
  var color = String(value || '');
  return /^#[0-9a-f]{3,8}$/i.test(color) ? color : '#e30613';
}

function euro(v) {
  return (parseFloat(v) || 0).toFixed(2).replace('.', ',') + ' €';
}

function safeImageUrl(value) {
  var url = String(value || '').trim();
  if (!url) return '';
  if (/^uploads\/[A-Za-z0-9._/-]+\.(jpe?g|png|gif|webp)$/i.test(url)) return url;
  if (/^https?:\/\//i.test(url)) return url.replace(/"/g, '%22').replace(/</g, '%3C').replace(/>/g, '%3E');
  return '';
}

const catColors = {}; // DB'den doldurulur

window.addEventListener('DOMContentLoaded', function() {
  // Önce kategorileri yükle, sonra ürünleri — renk eşleşmesi için
  loadCategories().then(function() { loadProducts(0); });

  var dl = document.getElementById('dateLine');
  if (dl) {
    try {
      var d = new Date().toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
      dl.textContent = d.charAt(0).toUpperCase() + d.slice(1);
    } catch (e) {}
  }

  document.getElementById('une').addEventListener('click', function(e) {
    var el = e.target;
    while (el && el !== this) {
      if (el.classList && (el.classList.contains('une-more') || el.classList.contains('plate'))) {
        showDetail(el.getAttribute('data-id'));
        return;
      }
      el = el.parentElement;
    }
  });

  // Event delegation — kart tıklamaları
  document.getElementById('productGrid').addEventListener('click', function(e) {
    var el = e.target;
    while (el && el !== this) {
      if (el.classList && el.classList.contains('tc-card')) {
        showDetail(el.getAttribute('data-id'), el);
        return;
      }
      el = el.parentElement;
    }
  });
});

function loadCategories() {
  return fetch('api/categories.php?action=list')
    .then(function(r){ return r.json(); })
    .then(function(cats){
      cats.forEach(function(c){
        catColors[c.name] = safeColor(c.color);
      });
      var wrap = document.getElementById('catButtons');
      cats.forEach(function(c){
        var btn = document.createElement('button');
        btn.className   = 'cat-btn';
        btn.dataset.cat = c.id;
        btn.textContent = c.name;
        btn.addEventListener('click', function(){ switchCat(c.id, btn); });
        wrap.appendChild(btn);
      });
    });
}

function switchCat(catId, btn) {
  document.querySelectorAll('.cat-btn').forEach(function(b){ b.classList.remove('active'); });
  btn.classList.add('active');
  if (btn.scrollIntoView) btn.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
  currentCat = catId;
  loadProducts(catId);
}

var currentSort = '';

function getSortedProducts(arr) {
  var s = arr.slice();
  if (currentSort === 'name') {
    s.sort(function(a, b){ return (a.name||'').localeCompare(b.name||''); });
  } else if (currentSort === 'price-asc') {
    s.sort(function(a, b){ return parseFloat(a.price||0) - parseFloat(b.price||0); });
  } else if (currentSort === 'price-desc') {
    s.sort(function(a, b){ return parseFloat(b.price||0) - parseFloat(a.price||0); });
  }
  return s;
}

// ─── Recherche (la même que sur la tablette) ───
// Sans accents ni majuscules ; chaque mot tapé doit se retrouver ; « 12 » ou « n°12 » = N° de rayon d'abord
function norm(s) {
  return String(s == null ? '' : s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/œ/g, 'oe').replace(/[’`]/g, "'").trim();
}
function searchText(p) {
  if (!p._s) p._s = norm([p.name, brandOf(p), p.flavor, p.size, p.category_name, String(p.description || '').replace(/https?:\/\/\S+/g, ''), 'n' + refOf(p)].join(' '));
  return p._s;
}
function searchProducts(query) {
  var q = norm(query).replace(/n\s*[°o]\s*(\d)/g, 'n$1');
  if (!q) return productsCache;
  var words = q.split(/\s+/);
  var byRef = function(p) { return words.some(function(w) { return refOf(p) && w.replace(/^n(?=\d)/, '') === refOf(p); }) ? 0 : 1; };
  return productsCache.filter(function(p) {
    var txt = searchText(p);
    return words.every(function(w) { return (/^\d+$/.test(w) && refOf(p) === w) || txt.indexOf(w) !== -1; });
  }).sort(function(a, b) { return byRef(a) - byRef(b); });
}

function updateProductCount(n) {
  var el = document.getElementById('productCount');
  if (el) el.textContent = n + ' article' + (n !== 1 ? 's' : '');
}

function applySort() {
  var sel = document.getElementById('sortSelect');
  currentSort = sel ? sel.value : '';
  var ql = ((document.getElementById('searchInput')||{}).value || '').trim();
  var sorted = getSortedProducts(searchProducts(ql));
  var grid  = document.getElementById('productGrid');
  var empty = document.getElementById('emptyState');
  updateProductCount(sorted.length);
  if (!sorted.length) { grid.style.display='none'; empty.style.display='block'; return; }
  grid.innerHTML = (currentCat === 0 && !currentSort && !ql) ? renderWithGroups(sorted) : sorted.map(renderCard).join('');
  renderUne(currentCat === 0 && !ql);
  grid.style.display = 'grid';
  empty.style.display = 'none';
}


function loadProducts(catId) {
  var loading = document.getElementById('loading');
  var grid    = document.getElementById('productGrid');
  var empty   = document.getElementById('emptyState');
  loading.style.display = 'block';
  grid.style.display    = 'none';
  renderUne(false);
  empty.style.display   = 'none';

  // Clear search on category switch
  var searchInput = document.getElementById('searchInput');
  if (searchInput) { searchInput.value = ''; document.getElementById('searchClear').style.display = 'none'; }

  var url = API + '?action=list' + (catId > 0 ? '&category=' + catId : '');
  fetch(url)
    .then(function(r){ return r.json(); })
    .then(function(products){
      loading.style.display = 'none';
      productsCache = products;
      var sorted = getSortedProducts(products);
      updateProductCount(sorted.length);
      if (!sorted.length) { empty.style.display = 'block'; return; }
      grid.innerHTML     = (catId === 0 && !currentSort) ? renderWithGroups(sorted) : sorted.map(renderCard).join('');
      renderUne(catId === 0);
      grid.style.display = 'grid';
    });
}

function filterProducts(query) {
  var clear = document.getElementById('searchClear');
  var grid  = document.getElementById('productGrid');
  var empty = document.getElementById('emptyState');
  clear.style.display = query ? 'flex' : 'none';
  renderUne(currentCat === 0 && !query.trim());

  var q = query.trim();
  var sorted = getSortedProducts(searchProducts(q));
  updateProductCount(sorted.length);

  if (!sorted.length) {
    grid.style.display  = 'none';
    empty.style.display = 'block';
  } else {
    grid.innerHTML      = (currentCat === 0 && !currentSort && !q) ? renderWithGroups(sorted) : sorted.map(renderCard).join('');
    grid.style.display  = 'grid';
    empty.style.display = 'none';
  }
}

function clearSearch() {
  var input = document.getElementById('searchInput');
  input.value = '';
  filterProducts('');
  input.focus();
}

function renderWithGroups(products) {
  var groupMap = {};
  var groupOrder = [];
  products.forEach(function(p) {
    var key = p.category_id || 0;
    if (!groupMap[key]) {
      groupMap[key] = {
        name:  p.category_name || 'Autres',
        icon:  p.category_icon || '',
        color: safeColor(catColors[p.category_name]),
        items: []
      };
      groupOrder.push(key);
    }
    groupMap[key].items.push(p);
  });
  var html = '';
  groupOrder.forEach(function(key) {
    var g = groupMap[key];
    html += '<div class="cat-divider">'
      + '<h2 class="cat-divider-name">' + escapeHtml(g.name)
      + '<small> · ' + g.items.length + ' article' + (g.items.length !== 1 ? 's' : '') + '</small></h2>'
      + '</div>';
    html += g.items.map(renderCard).join('');
  });
  return html;
}

function isNew(p) {
  // « Nouveau » est choisi à la main dans l'admin
  return String(p.nouveau) === '1';
}

// Marque du produit (un simple numéro n'est pas une marque : on l'ignore)
function brandOf(p) {
  var b = String(p.brand || '').trim();
  return /^\d*$/.test(b) ? '' : b;
}
// Numéro de rayon (champ « N° de rayon » de l'admin ; ancien : un nombre seul dans « Marque »)
function refOf(p) {
  var r = String(p.rayon || '').trim();
  if (r) return r;
  var b = String(p.brand || '').trim();
  return /^\d+$/.test(b) ? b : '';
}

// Marque affichée seulement si elle ne répète pas la rubrique juste à côté (« JNR · JNR »)
function brandUnlessCat(p) {
  var b = brandOf(p);
  return norm(b) === norm(p.category_name) ? '' : b;
}
// Contenance affichée seulement si elle ne répète pas la saveur (« 25 TIR » deux fois)
function sizeOf(p) {
  var s = String(p.size || '').trim();
  return norm(s) === norm(p.flavor) ? '' : s;
}

function renderCard(p) {
  var imageUrl = safeImageUrl(p.image_url);
  var name     = escapeHtml(p.name || '');
  var size     = escapeHtml(sizeOf(p));
  var zoom     = parseFloat(p.image_zoom) || 1;
  var flavor   = escapeHtml((p.flavor || '').split(/[,\/]+/).map(function(f){ return f.trim(); }).filter(Boolean).join(', '));

  var imgHtml = imageUrl
    ? '<img src="' + imageUrl + '" alt="' + name + '" loading="lazy" onerror="this.style.display=\'none\'">'
    : '<span class="tc-no-img">❦</span>';

  var meta = [];
  if (size) meta.push(size);
  if (!flavor && p.category_name && norm(p.category_name) !== norm(brandOf(p))) meta.push(escapeHtml(p.category_name));

  return '<article class="tc-card" data-id="' + escapeHtml(p.id) + '" style="--img-zoom:' + zoom + '">'
    + (p.sur_commande ? '<span class="tc-pin">Sur commande</span>' : '')
    + (refOf(p) ? '<span class="tc-ref">N° ' + escapeHtml(refOf(p)) + '</span>' : '')
    + '<div class="tc-product-visual">' + imgHtml + '</div>'
    + (brandOf(p) || isNew(p) ? '<div class="tc-line"><span class="tc-brand">' + escapeHtml(brandOf(p)) + '</span>' + (isNew(p) ? '<span class="tc-new">Nouveau !</span>' : '') + '</div>' : '')
    + '<h3 class="tc-card-name">' + name + '</h3>'
    + (flavor ? '<div class="tc-flavor">' + flavor + '</div>' : '')
    + (meta.length ? '<div class="tc-meta">' + meta.join(' · ') + '</div>' : '')
    + '<div class="tc-row">'
    + '<span class="tc-price">' + (p.price ? euro(p.price) : '') + '</span>'
    + '<span class="tc-more">Lire ›</span>'
    + '</div>'
    + '</article>';
}

// ─── À la une : tourne comme la page TV (toutes les 10 s, « Nouveau » plus souvent) ───
var UNE_MS = 10000;
var une = { timer: null, cur: null, hover: false, pauseUntil: 0, news: [], rest: [], ni: 0, ri: 0, turn: 0, sig: '' };

function shuffleArr(a) {
  a = a.slice();
  for (var i = a.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)); var t = a[i]; a[i] = a[j]; a[j] = t; }
  return a;
}

// Produits avec photo et prix ; nouvelle donne quand la liste change ou qu'un tour est fini
// Produits « À l'affiche » choisis dans l'admin ; s'il n'y en a aucun, tous les produits
function unePool() {
  var ok = productsCache.filter(function(p){ return safeImageUrl(p.image_url) && parseFloat(p.price) > 0; });
  var aff = ok.filter(function(p){ return String(p.affiche) === '1'; });
  return aff.length ? { list: aff, affiche: true } : { list: ok, affiche: false };
}

function uneDeal() {
  var pool = unePool();
  if (pool.affiche) {
    une.news = [];
    une.rest = shuffleArr(pool.list);
  } else {
    une.news = shuffleArr(pool.list.filter(isNew));
    une.rest = shuffleArr(pool.list.filter(function(p){ return !isNew(p); }));
  }
  une.ni = 0; une.ri = 0;
  une.sig = productsCache.length + ':' + pool.list.length + ':' + pool.affiche;
}

// Un sur deux est une nouveauté (s'il y en a), sinon le suivant du paquet mélangé ; jamais deux fois de suite le même
function uneNext() {
  var pool = unePool();
  var sig = productsCache.length + ':' + pool.list.length + ':' + pool.affiche;
  if (sig !== une.sig) uneDeal();
  if (!une.news.length && !une.rest.length) return null;
  for (var tries = 0; tries < 4; tries++) {
    var p;
    une.turn++;
    if (une.news.length && (une.turn % 2 === 0 || !une.rest.length)) {
      if (une.ni >= une.news.length) { une.news = shuffleArr(une.news); une.ni = 0; }
      p = une.news[une.ni++];
    } else {
      if (une.ri >= une.rest.length) { une.rest = shuffleArr(une.rest); une.ri = 0; }
      p = une.rest[une.ri++];
    }
    if (!une.cur || String(p.id) !== String(une.cur.id) || une.news.length + une.rest.length < 2) return p;
  }
  return p;
}

function uneHtml(p) {
  var desc = String(p.description || '').replace(/https?:\/\/\S+/g, '').split('\n\n')[0].trim();
  var words = desc.split(/\s+/);
  if (words.length > 45) desc = words.slice(0, 45).join(' ') + '…';
  var flavor = (p.flavor || '').split(/[,\/]+/).map(function(f){ return f.trim(); }).filter(Boolean).join(', ');
  return '<figure class="plate" data-id="' + escapeHtml(p.id) + '" style="--img-zoom:' + (parseFloat(p.image_zoom) || 1) + '">'
    + (refOf(p) ? '<span class="tc-ref">N° ' + escapeHtml(refOf(p)) + '</span>' : '')
    + '<div class="plate-img"><img src="' + safeImageUrl(p.image_url) + '" alt="' + escapeHtml(p.name || '') + '"></div>'
    + '<figcaption>Gravure : ' + escapeHtml(p.name || '') + '</figcaption>'
    + '</figure>'
    + '<div class="une-text">'
    + '<div class="une-kicker">À la une · ' + escapeHtml(p.category_name || '') + (isNew(p) ? ' <span class="une-new">Nouveau !</span>' : '') + '</div>'
    + (brandUnlessCat(p) ? '<div class="une-brand">' + escapeHtml(brandUnlessCat(p)) + '</div>' : '')
    + '<h2 class="une-title">' + escapeHtml(p.name || '') + '</h2>'
    + (flavor ? '<div class="une-deck">' + escapeHtml(flavor) + '</div>' : '')
    + (desc ? '<p class="une-body">' + escapeHtml(desc) + '</p>' : '')
    + '<div class="une-foot">'
    + '<span class="stamp">' + euro(p.price).replace(' €', '') + '<small>€</small></span>'
    + '<button class="btn btn-fill une-more" data-id="' + escapeHtml(p.id) + '">Lire la suite</button>'
    + '</div>'
    + '</div>';
}

// Hauteur fixe = le plus grand article : la page ne saute pas quand l'article change
function uneFixHeight() {
  var box = document.getElementById('une');
  if (!box || box.style.display === 'none' || !une.cur) return;
  var keep = box.innerHTML, max = 0;
  box.style.minHeight = '';
  une.news.concat(une.rest).forEach(function(p){
    box.innerHTML = uneHtml(p);
    if (box.offsetHeight > max) max = box.offsetHeight;
  });
  box.innerHTML = keep;
  if (max) box.style.minHeight = max + 'px';
}

function uneShow(p, animate) {
  var box = document.getElementById('une');
  if (!box || !p) return;
  if (animate && une.cur && String(une.cur.id) === String(p.id)) return; // un seul produit à l'affiche : on ne le recharge pas
  une.cur = p;
  if (!animate) { box.innerHTML = uneHtml(p); return; }
  // photo chargée d'abord, puis fondu
  var img = new Image();
  var go = function() {
    if (une.cur !== p) return;
    box.classList.add('une-fade');
    setTimeout(function(){
      if (une.cur !== p) return;
      box.innerHTML = uneHtml(p);
      box.classList.remove('une-fade');
    }, 350);
  };
  img.onload = img.onerror = go;
  img.src = safeImageUrl(p.image_url);
}

function uneTick() {
  var box = document.getElementById('une');
  var ov = document.getElementById('detailOverlay');
  if (!box || box.style.display === 'none') return;
  if (une.hover || Date.now() < une.pauseUntil || document.hidden) return;
  if (ov && ov.style.display !== 'none') return;
  uneShow(uneNext(), true);
}

function renderUne(show) {
  var box = document.getElementById('une');
  if (!box) return;
  if (!show) {
    box.style.display = 'none'; box.innerHTML = ''; une.cur = null;
    if (une.timer) { clearInterval(une.timer); une.timer = null; }
    return;
  }
  if (!une.cur || box.style.display === 'none' || !box.innerHTML) {
    var p = uneNext();
    if (!p) { box.style.display = 'none'; box.innerHTML = ''; return; }
    uneShow(p, false);
  }
  box.style.display = 'grid';
  if (une.fixedFor !== une.sig + ':' + window.innerWidth) { une.fixedFor = une.sig + ':' + window.innerWidth; uneFixHeight(); }
  if (!une.timer) une.timer = setInterval(uneTick, UNE_MS);
  if (!box.dataset.uneBound) {
    box.dataset.uneBound = '1';
    box.addEventListener('mouseenter', function(){ une.hover = true; });
    box.addEventListener('mouseleave', function(){ une.hover = false; });
    // sur téléphone : un toucher arrête la rotation 30 s pour laisser lire
    box.addEventListener('touchstart', function(){ une.pauseUntil = Date.now() + 30000; }, { passive: true });
    var rt = null;
    window.addEventListener('resize', function(){
      clearTimeout(rt);
      rt = setTimeout(function(){ une.fixedFor = une.sig + ':' + window.innerWidth; uneFixHeight(); }, 300);
    });
  }
}


function showDetail(id, sourceCard) {
  var p = null;
  for (var i = 0; i < productsCache.length; i++) {
    if (String(productsCache[i].id) === String(id)) { p = productsCache[i]; break; }
  }
  if (!p) { alert('Erreur: produit introuvable'); return; }

  var desc      = p.description || '';

  // ── YouTube embed detection ──────────────────────
  function getYoutubeId(text) {
    var m = text.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([\w-]{11})/);
    return m ? m[1] : null;
  }
  var ytId      = getYoutubeId(desc);
  var cleanDesc = desc.replace(/https?:\/\/[^\s]*(youtube\.com|youtu\.be)[^\s]*/g, '').trim();
  var parts     = cleanDesc.split('\n\n');
  var shortDesc = parts[0] || '';
  var fullDesc  = parts[1] || '';

  var flavorTags = '';
  if (p.flavor) {
    p.flavor.split(/[,\/]+/).forEach(function(f){
      flavorTags += '<span class="dt-tag">' + escapeHtml(f.trim()) + '</span>';
    });
  }

  var detailImg = safeImageUrl(p.image_url);
  var detailZoom = parseFloat(p.image_zoom) || 1;
  var imgHtml = detailImg
    ? '<div class="dt-img-wrap" style="--dt-zoom:' + detailZoom + '"><img class="dt-img" src="' + detailImg + '" alt="' + escapeHtml(p.name || '') + '"></div>'
    : '';

  // If there's a YouTube video, hide the product image and show the embed instead
  var ytHtml = '';
  if (ytId) {
    imgHtml = ''; // hide static image when video present
    ytHtml  = '<div class="dt-yt-wrap">'
            + '<iframe class="dt-yt-frame" src="https://www.youtube.com/embed/' + ytId + '?rel=0&playsinline=1" '
            + 'frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>'
            + '</div>';
  }

  var overlay = document.getElementById('detailOverlay');
  overlay.innerHTML =
    '<div class="dt-bg" onclick="closeDetail()"></div>'
  + '<div class="dt-flip-stage" id="dtFlipStage">'
  + '<div class="dt-panel" id="dtPanel">'
  + '  <button class="dt-close" onclick="closeDetail()" aria-label="Fermer">✕</button>'
  + (p.category_name ? '<div class="dt-cat">' + escapeHtml(p.category_name) + '</div>' : '')
  + '  <h2 class="dt-hname">' + escapeHtml(p.name || '') + '</h2>'
  + (brandUnlessCat(p) || refOf(p) || sizeOf(p) ? '<div class="dt-hbrand">' + [refOf(p) ? '<span class="dt-ref">N° ' + escapeHtml(refOf(p)) + '</span>' : '', brandUnlessCat(p) ? '<b>' + escapeHtml(brandUnlessCat(p)) + '</b>' : '', escapeHtml(sizeOf(p))].filter(Boolean).join(' · ') + '</div>' : '')
  +    imgHtml
  + (flavorTags ? '<div class="dt-tags">' + flavorTags + '</div>' : '')
  +    ytHtml
  + (shortDesc ? '<p class="dt-short">' + escapeHtml(shortDesc) + '</p>' : '')
  + (fullDesc  ? '<p class="dt-full">' + escapeHtml(fullDesc) + '</p>'  : '')
  + '  <div class="dt-foot">'
  + '    <div class="dt-price">' + (p.price ? euro(p.price) : 'Prix en boutique') + '</div>'
  + '    <div class="dt-where">En vente au comptoir</div>'
  + '  </div>'
  + '</div>'
  + '</div>';

  overlay.style.display = 'flex';
  setTimeout(function(){
    var activeStage = document.getElementById('dtFlipStage');
    if (activeStage) activeStage.classList.add('dt-in');
  }, 10);
}

function closeDetail() {
  var stage = document.getElementById('dtFlipStage');
  if (!stage) return;
  stage.classList.remove('dt-in');
  stage.classList.add('dt-out');
  setTimeout(function(){
    var ov = document.getElementById('detailOverlay');
    ov.style.display = 'none';
    ov.innerHTML = '';
  }, 360);
}

