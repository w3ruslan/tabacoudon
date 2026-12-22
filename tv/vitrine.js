/* ════════════════════════════════════════════════════════════
   Tabacoudon — Vitrine
   Produits lus en direct sur tabacoudon.com (API publique), gardés
   en mémoire sur la tablette si Internet coupe.
   ════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  var API        = '/api/';
  var IDLE_MS    = 60 * 1000;      // retour en mode vitrine après 1 min sans toucher
  var SLIDE_MS   = 7500;           // durée d'une diapositive
  var REFRESH_MS = 5 * 60 * 1000;  // mise à jour des produits
  var NEW_DAYS   = 45;
  var CACHE_KEY  = 'vitrine.cache.v1';
  // Mode TV (écran sans tactile) : uniquement le mode vitrine, jamais le catalogue
  var TV = document.documentElement.hasAttribute('data-tv') || /[?&]tv\b/.test(location.search);

  var products = [], cats = [], flavorIndex = [];
  var view = 'attract', curCat = 'all', curFlavor = null;
  var lastTouch = Date.now();
  var slideTimer = null, deck = [], deckPos = 0, slideEls = [];
  var tintCache = {};
  var pendingRender = false;

  function $(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function euro(v) {
    var n = parseFloat(v);
    return isNaN(n) || n <= 0 ? '' : n.toFixed(2).replace('.', ',') + ' €';
  }
  function imgUrl(p) {
    var u = String(p.image_url || '').trim();
    if (/^uploads\/[\w.\-]+$/i.test(u)) return '/' + u;
    if (/^https:\/\/[^\s"'<>]+$/i.test(u)) return u;
    return '';
  }
  // Marque du produit (un simple numéro n'est pas une marque : on l'ignore)
  function brand(p) { var b = String(p.brand || '').trim(); return /^\d*$/.test(b) ? '' : b; }
  // Numéro de rayon (champ « N° de rayon » de l'admin) : aide à trouver l'article en boutique
  function ref(p) {
    var r = String(p.rayon || '').trim(); if (r) return r;
    var b = String(p.brand || '').trim(); return /^\d+$/.test(b) ? b : '';
  }
  function refTag(p, cls) { return ref(p) ? '<span class="' + cls + '">N° ' + esc(ref(p)) + '</span>' : ''; }
  function nm(p) { return String(p.name || '').replace(/[\s\-–·,]+$/, ''); }
  function zoom(p) { var z = parseFloat(p.image_zoom); return z > 0 && z < 4 ? z : 1; }
  function isNew(p) {
    if (p.nouveau !== undefined && p.nouveau !== null) return String(p.nouveau) === '1';
    var t = Date.parse(String(p.created_at || '').replace(' ', 'T'));
    return !isNaN(t) && Date.now() - t < NEW_DAYS * 86400000;
  }
  function norm(s) { return String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim(); }
  function cap(s) { s = String(s).trim(); return s.charAt(0).toUpperCase() + s.slice(1); }
  function flavorsOf(p) {
    return String(p.flavor || '').split(/[,\/+&;]|\s+et\s+/i)
      .map(function (f) { return f.trim(); }).filter(function (f) { return f.length > 1; });
  }
  function shuffle(a) {
    a = a.slice();
    for (var i = a.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)); var t = a[i]; a[i] = a[j]; a[j] = t; }
    return a;
  }
  function clean(s) { return String(s || '').replace(/https?:\/\/\S+/gi, '').replace(/\s+/g, ' ').trim(); }
  function words(s, n) {
    var w = clean(s).replace(/\s+/g, ' ').trim().split(' ');
    return w.length > n ? w.slice(0, n).join(' ') + '…' : w.join(' ');
  }

  // ─── Données ───
  function getJSON(url) {
    return new Promise(function (ok, ko) {
      var x = new XMLHttpRequest();
      x.open('GET', url + (url.indexOf('?') < 0 ? '?' : '&') + '_=' + Date.now());
      x.timeout = 15000;
      x.onload = function () {
        if (x.status !== 200) return ko(new Error('HTTP ' + x.status));
        try { ok(JSON.parse(x.responseText)); } catch (e) { ko(e); }
      };
      x.onerror = x.ontimeout = function () { ko(new Error('réseau')); };
      x.send();
    });
  }

  function load() {
    return Promise.all([getJSON(API + 'products.php?action=list'), getJSON(API + 'categories.php?action=list')])
      .then(function (r) {
        if (!Array.isArray(r[0]) || !Array.isArray(r[1])) throw new Error('format');
        var ps = r[0].filter(function (p) { return String(p.active) !== '0'; });
        try { localStorage.setItem(CACHE_KEY, JSON.stringify({ t: Date.now(), p: ps, c: r[1] })); } catch (e) { }
        apply(ps, r[1]);
      })
      .catch(function () {
        if (products.length) return;
        try {
          var c = JSON.parse(localStorage.getItem(CACHE_KEY) || 'null');
          if (c && c.p) apply(c.p, c.c || []);
        } catch (e) { }
      });
  }

  function apply(ps, cs) {
    var sig = JSON.stringify(ps) + JSON.stringify(cs);
    if (sig === apply.sig) return;
    apply.sig = sig;
    products = ps;
    cats = cs.slice().sort(function (a, b) { return (a.display_order - b.display_order) || String(a.name).localeCompare(b.name); });
    buildFlavorIndex();
    $('loading').hidden = true;
    var n = products.length;
    if ($('aCount')) $('aCount').textContent = n + ' produits';
    $('cCount').textContent = n + ' articles';
    buildTicker();
    if (view === 'catalog' && !$('detail').hidden) pendingRender = true;
    else renderCatalog();
    buildDeck();
    if (!slideTimer && view === 'attract') startAttract();
  }

  // Saveurs les plus fréquentes → boutons de filtre
  function buildFlavorIndex() {
    var m = {};
    products.forEach(function (p) {
      var seen = {};
      flavorsOf(p).forEach(function (f) {
        var k = norm(f);
        if (!k || seen[k]) return;
        seen[k] = 1;
        if (!m[k]) m[k] = { key: k, label: cap(f), n: 0 };
        m[k].n++;
      });
    });
    flavorIndex = Object.keys(m).map(function (k) { return m[k]; })
      .filter(function (f) { return f.n >= 3; })
      .sort(function (a, b) { return b.n - a.n; })
      .slice(0, 14);
  }
  function hasFlavor(p, key) {
    return flavorsOf(p).some(function (f) { return norm(f) === key; });
  }

  // ─── Catalogue ───
  function catCount(id) { return products.filter(function (p) { return String(p.category_id) === String(id); }).length; }

  function renderRail() {
    var newCount = products.filter(isNew).length;
    var h = '<button data-cat="all" class="' + (curCat === 'all' ? 'on' : '') + '">Tout <small>' + products.length + '</small></button>';
    if (newCount) h += '<button data-cat="new" class="new-cat ' + (curCat === 'new' ? 'on' : '') + '">Nouveautés ! <small>' + newCount + '</small></button>';
    cats.forEach(function (c) {
      var n = catCount(c.id);
      if (!n) return;
      h += '<button data-cat="' + esc(c.id) + '" class="' + (String(curCat) === String(c.id) ? 'on' : '') + '">' + esc(c.name) + ' <small>' + n + '</small></button>';
    });
    $('cRail').innerHTML = h;
  }

  function renderFlavors() {
    var h = '<span class="lab">Par saveur</span>';
    flavorIndex.forEach(function (f) {
      h += '<button data-fl="' + esc(f.key) + '" class="' + (curFlavor === f.key ? 'on' : '') + '">' + esc(f.label) + '</button>';
    });
    $('cFlavors').innerHTML = h;
  }

  function card(p) {
    var u = imgUrl(p), fl = flavorsOf(p).join(', '), meta = [];
    if (p.size) meta.push(esc(p.size));
    return '<article class="card" data-id="' + esc(p.id) + '">'
      + (isNew(p) ? '<span class="stamp-new">Nouveau !</span>' : '')
      + refTag(p, 'ref')
      + '<div class="card-img">' + (u ? '<img src="' + esc(u) + '" alt="" loading="lazy" style="--z:' + zoom(p) + '" onerror="this.remove()">' : '<span class="card-noimg">❦</span>') + '</div>'
      + (brand(p) ? '<div class="br">' + esc(brand(p)) + '</div>' : '')
      + '<h3>' + esc(nm(p)) + '</h3>'
      + (fl ? '<div class="fl">' + esc(fl) + '</div>' : '')
      + '<div class="gap"></div>'
      + '<div class="row"><span class="meta">' + meta.join(' · ') + '</span><span class="pr">' + euro(p.price) + '</span></div>'
      + '</article>';
  }

  function filtered() {
    return products.filter(function (p) {
      if (curCat === 'new' && !isNew(p)) return false;
      if (curCat !== 'all' && curCat !== 'new' && String(p.category_id) !== String(curCat)) return false;
      if (curFlavor && !hasFlavor(p, curFlavor)) return false;
      return true;
    });
  }

  function renderCatalog() {
    pendingRender = false;
    renderRail();
    renderFlavors();
    var list = filtered(), h = '';
    if (!list.length) h = '<p class="c-empty">Aucun article ne correspond.</p>';
    else if (curCat === 'all' && !curFlavor) {
      cats.forEach(function (c) {
        var g = list.filter(function (p) { return String(p.category_id) === String(c.id); });
        if (!g.length) return;
        h += '<div class="c-section"><h2>' + esc(c.name) + ' <small>· ' + g.length + ' articles</small></h2></div>'
          + '<div class="c-grid">' + g.map(card).join('') + '</div>';
      });
      var rest = list.filter(function (p) { return !cats.some(function (c) { return String(c.id) === String(p.category_id); }); });
      if (rest.length) h += '<div class="c-section"><h2>Divers</h2></div><div class="c-grid">' + rest.map(card).join('') + '</div>';
    } else h = '<div class="c-grid first">' + list.map(card).join('') + '</div>';
    $('cGrid').innerHTML = h;
  }

  function setCat(c) { curCat = c; renderCatalog(); $('cScroll').scrollTop = 0; }
  function setFlavor(f) { curFlavor = curFlavor === f ? null : f; renderCatalog(); $('cScroll').scrollTop = 0; }

  // ─── Fiche article ───
  function byId(id) { for (var i = 0; i < products.length; i++) if (String(products[i].id) === String(id)) return products[i]; return null; }

  function similar(p) {
    var mine = flavorsOf(p).map(norm);
    var same = products.filter(function (q) { return q !== p && String(q.category_id) === String(p.category_id) && imgUrl(q); });
    var score = function (q) { return flavorsOf(q).map(norm).filter(function (f) { return mine.indexOf(f) >= 0; }).length; };
    return shuffle(same).sort(function (a, b) { return score(b) - score(a); }).slice(0, 4);
  }

  function openDetail(id) {
    var p = byId(id);
    if (!p) return;
    var u = imgUrl(p), fl = flavorsOf(p), meta = [];
    if (p.size) meta.push(esc(p.size));
    if (p.category_name) meta.push(esc(p.category_name));
    var also = similar(p);
    var d = $('detail');
    d.innerHTML = '<div class="d-panel" style="--tint:' + (tintCache[p.id] || 'var(--tint)') + '">'
      + '<button class="d-close" data-close>✕</button>'
      + '<div class="d-grid">'
      + '<div class="d-img">' + (u ? '<img src="' + esc(u) + '" alt="" style="--z:' + zoom(p) + '">' : '<span class="card-noimg">❦</span>') + '</div>'
      + '<div>'
      + '<div class="d-kick">' + esc(p.category_name || 'Article') + (isNew(p) ? ' · Nouveauté' : '') + '</div>'
      + refTag(p, 'd-ref')
      + (brand(p) ? '<div class="d-brand">' + esc(brand(p)) + '</div>' : '')
      + '<h2 class="d-name">' + esc(nm(p)) + '</h2>'
      + (fl.length ? '<div class="d-tags">' + fl.map(function (f) { return '<span>' + esc(cap(f)) + '</span>'; }).join('') + '</div>' : '')
      + (clean(p.description) ? '<p class="d-desc">' + esc(clean(p.description)) + '</p>' : '')
      + (meta.length ? '<div class="d-meta">' + meta.join(' · ') + '</div>' : '')
      + '<div class="d-foot"><span class="d-price">' + euro(p.price) + '</span>'
      + '<span class="d-where"><b>En vente au comptoir</b>Demandez-le à notre équipe' + (p.sur_commande && String(p.sur_commande) !== '0' ? ' · sur commande' : '') + '</span></div>'
      + '</div></div>'
      + (also.length ? '<div class="d-also"><h4>Vous aimerez aussi</h4><div class="c-grid">' + also.map(card).join('') + '</div></div>' : '')
      + '</div>';
    d.hidden = false;
    d.querySelector('.d-panel').scrollTop = 0;
  }
  function closeDetail() {
    $('detail').hidden = true;
    $('detail').innerHTML = '';
    if (pendingRender) renderCatalog();
  }

  // ─── Mode vitrine ───
  function buildTicker() {
    var n = products.length;
    var items = [
      n + ' produits en boutique',
      TV ? 'Tout le catalogue sur tabacoudon.com' : 'Touchez l’écran pour tout voir',
      'Nouveautés chaque mois',
      'Demandez conseil au comptoir',
      'Ouvert 7 jours sur 7',
      'Lun.–ven. 7h–21h · sam., dim. et fériés 8h30–21h',
      'Vente interdite aux mineurs'
    ];
    var one = items.map(function (t) { return '<span>' + esc(t) + '</span><i>★</i>'; }).join('');
    $('aTicker').innerHTML = one + one;
  }

  // Produits « À l'affiche » choisis dans l'admin (aucun = tout tourne comme avant)
  function isAffiche(p) { return String(p.affiche) === '1'; }
  function affichePool() { return products.filter(function (p) { return isAffiche(p) && imgUrl(p) && parseFloat(p.price) > 0; }); }

  function buildDeck() {
    var aff = affichePool();
    if (aff.length) {
      // Seulement les produits à l'affiche ; après chaque série : sélection groupée ou infos boutique
      var amix = shuffle(aff), n = Math.min(5, amix.length);
      var agroups = aff.length >= 3 ? ['aff5', 'info'] : ['info'];
      var ainfos = ['hours', 'count', 'cats'], ag = 0, ai = 0;
      deck = [];
      amix.forEach(function (p, k) {
        deck.push({ t: 'p', p: p });
        if (k % n === n - 1) {
          var t = agroups[ag++ % agroups.length];
          deck.push({ t: t === 'info' ? ainfos[ai++ % ainfos.length] : t });
        }
      });
      deckPos = 0;
      return;
    }
    var pool = products.filter(function (p) { return imgUrl(p) && parseFloat(p.price) > 0; });
    var fresh = shuffle(pool.filter(isNew));
    var others = shuffle(pool.filter(function (p) { return !isNew(p); }));
    // Chaque tour montre TOUS les produits une fois ; une nouveauté revient après chaque 6 produits
    var mix = [], i = 0;
    if (!others.length) mix = fresh.slice();
    others.forEach(function (p, j) {
      mix.push(p);
      if (fresh.length && j % 6 === 5) mix.push(fresh[i++ % fresh.length]);
    });
    for (; i < fresh.length; i++) mix.splice(Math.floor(Math.random() * (mix.length + 1)), 0, fresh[i]);
    // Après chaque 5 produits : une page « groupe »
    var groups = fresh.length ? ['cat5', 'new', 'cat5', 'info'] : ['cat5', 'cat5', 'info'];
    var infos = ['count', 'hours', 'cats'], g = 0, inf = 0;
    deck = [];
    mix.forEach(function (p, k) {
      deck.push({ t: 'p', p: p });
      if (k % 5 === 4) {
        var t = groups[g++ % groups.length];
        deck.push({ t: t === 'info' ? infos[inf++ % infos.length] : t });
      }
    });
    if (!deck.length) deck = [{ t: 'count' }, { t: 'hours' }];
    deckPos = 0;
  }

  // Une vignette de page « groupe » : photo, nom, prix
  function groupItem(p) {
    return '<div class="i-item' + (isNew(p) ? ' is-new' : '') + '">' + refTag(p, 'ref')
      + '<div class="i-img"><img src="' + esc(imgUrl(p)) + '" alt="" style="--z:' + zoom(p) + '"></div>'
      + '<span class="i-brand">' + esc(brand(p)) + '</span>'
      + '<span class="i-name">' + esc(nm(p)) + '</span>'
      + '<b class="i-price">' + euro(p.price) + '</b></div>';
  }

  // Une rubrique au hasard (jamais deux fois de suite) et 5 de ses produits au hasard
  var lastGroupCat = null;
  function pickCategoryGroup() {
    var ok = cats.filter(function (c) {
      return String(c.id) !== String(lastGroupCat)
        && products.filter(function (p) { return String(p.category_id) === String(c.id) && imgUrl(p) && parseFloat(p.price) > 0; }).length >= 3;
    });
    if (!ok.length) return null;
    var c = ok[Math.floor(Math.random() * ok.length)];
    lastGroupCat = c.id;
    var all = products.filter(function (p) { return String(p.category_id) === String(c.id) && imgUrl(p) && parseFloat(p.price) > 0; });
    return { c: c, items: shuffle(all).slice(0, 5), total: all.length };
  }

  function nameClass(s) { var n = String(s).length; return n > 40 ? ' xlong' : n > 26 ? ' long' : ''; }

  function slideHtml(it) {
    if (it.t === 'p') {
      var p = it.p, fl = flavorsOf(p).map(cap).join(' · ');
      return '<div class="s-media"><div class="s-disc"><img src="' + esc(imgUrl(p)) + '" alt="" style="--z:' + zoom(p) + '"></div></div>'
        + '<div class="s-text">'
        + '<div class="s-kick">' + esc(p.category_name || 'À la une') + (isNew(p) ? '<span class="s-new">Nouveau !</span>' : '') + refTag(p, 's-ref') + '</div>'
        + (brand(p) ? '<div class="s-brand">' + esc(brand(p)) + '</div>' : '')
        + '<h2 class="s-name' + nameClass(nm(p)) + '">' + esc(nm(p)) + '</h2>'
        + (fl ? '<div class="s-flav">' + esc(fl) + '</div>' : '<div></div>')
        + (clean(p.description) ? '<p class="s-desc">' + esc(words(p.description, 28)) + '</p>' : '<div></div>')
        + '<div class="s-price">' + euro(p.price) + '</div>'
        + '</div>';
    }
    if (it.t === 'count') {
      return '<div class="i-kick">Le saviez-vous ?</div><div class="i-big">' + products.length + '</div>'
        + '<div class="i-title">produits à découvrir</div>'
        + '<div class="i-sub">' + (TV ? 'E-liquides, kits, et bien plus : demandez-les au comptoir.' : 'E-liquides, kits, et bien plus : touchez l’écran et feuilletez tout le catalogue.') + '</div>';
    }
    if (it.t === 'new') {
      var news = shuffle(products.filter(function (p) { return isNew(p) && imgUrl(p); })).slice(0, 5);
      return '<div class="i-kick">Tout juste arrivés</div><div class="i-title">Nouveautés !</div>'
        + '<div class="i-row">' + news.map(groupItem).join('') + '</div>'
        + '<div class="i-sub">Demandez-les au comptoir.</div>';
    }
    if (it.t === 'aff5') {
      var sel = shuffle(affichePool()).slice(0, 5);
      if (sel.length) {
        return '<div class="i-kick">Notre sélection</div><div class="i-title">À l’affiche</div>'
          + '<div class="i-row">' + sel.map(groupItem).join('') + '</div>'
          + '<div class="i-sub">Demandez-les au comptoir.</div>';
      }
      it = { t: 'hours' };
    }
    if (it.t === 'cat5') {
      var grp = pickCategoryGroup();
      if (grp) {
        return '<div class="i-kick">À découvrir · même rubrique</div><div class="i-title">' + esc(grp.c.name) + '</div>'
          + '<div class="i-row">' + grp.items.map(groupItem).join('') + '</div>'
          + '<div class="i-sub">' + (grp.total > grp.items.length ? '… et ' + (grp.total - grp.items.length) + ' autres articles dans cette rubrique' : 'Toute la rubrique en boutique') + '</div>';
      }
      it = { t: 'count' };
    }
    if (it.t === 'cats') {
      var cs = cats.filter(function (c) { return catCount(c.id) > 0; }).slice(0, 8);
      return '<div class="i-kick">Au sommaire</div><div class="i-title">Nos rubriques</div>'
        + '<div class="i-cats">' + cs.map(function (c) { return '<div>' + esc(c.name) + '<small>' + catCount(c.id) + ' articles</small></div>'; }).join('') + '</div>';
    }
    return '<div class="i-kick">Votre bureau de tabac</div><div class="i-title">Ouvert 7 jours sur 7</div>'
      + '<table class="i-hours"><tr><td>Lundi – vendredi</td><td>7h – 21h</td></tr>'
      + '<tr><td>Samedi, dimanche</td><td>8h30 – 21h</td></tr>'
      + '<tr><td>Jours fériés</td><td>8h30 – 21h</td></tr></table>'
      + '<div class="i-sub">57 rue Alphonse Fouschard · Oudon</div>';
  }

  // Couleur dominante de la photo → fond de la diapositive
  function tintFrom(img, id, cb) {
    if (tintCache[id]) return cb(tintCache[id]);
    try {
      var c = document.createElement('canvas'), w = 28, h = 28;
      c.width = w; c.height = h;
      var x = c.getContext('2d');
      x.drawImage(img, 0, 0, w, h);
      var d = x.getImageData(0, 0, w, h).data, r = 0, g = 0, b = 0, n = 0;
      for (var i = 0; i < d.length; i += 4) {
        var R = d[i], G = d[i + 1], B = d[i + 2], mx = Math.max(R, G, B), mn = Math.min(R, G, B);
        if (d[i + 3] < 128 || mx > 245 && mn > 230 || mx - mn < 40) continue; // blanc / gris : ignoré
        r += R; g += G; b += B; n++;
      }
      if (n < 12) return cb(null);
      r /= n; g /= n; b /= n;
      // Version claire et douce
      var t = 'rgb(' + Math.round(r + (255 - r) * .62) + ',' + Math.round(g + (255 - g) * .62) + ',' + Math.round(b + (255 - b) * .62) + ')';
      tintCache[id] = t;
      cb(t);
    } catch (e) { cb(null); }
  }

  // Nom sur 2 lignes, texte long… : on resserre jusqu'à ce que le prix ne touche plus le bandeau noir
  function fitText(el, stage) {
    var txt = el.querySelector('.s-text'), box = document.querySelector('.a-touch');
    if (!txt || !box) return;
    var limit = box.offsetTop - stage.offsetTop - 18;
    for (var i = 1; i <= 3 && txt.offsetTop + txt.offsetHeight > limit; i++) el.classList.add('serre' + i);
  }

  function showSlide() {
    if (!deck.length) return;
    var it = deck[deckPos % deck.length];
    deckPos++;
    if (deckPos >= deck.length) { buildDeck(); }
    var stage = $('aStage');
    var el = document.createElement('div');
    el.className = 'slide' + (it.t === 'p' ? ' prod' : ' info');
    el.innerHTML = slideHtml(it);
    stage.appendChild(el);
    if (it.t === 'p') fitText(el, stage);
    var go = function () {
      requestAnimationFrame(function () { requestAnimationFrame(function () { el.classList.add('on'); }); });
      slideEls.forEach(function (o) { o.classList.remove('on'); setTimeout(function () { o.remove(); }, 1000); });
      slideEls = [el];
    };
    var att = $('attract');
    if (it.t === 'p') {
      var im = el.querySelector('img'), done = false;
      var fin = function () {
        if (done) return; done = true;
        tintFrom(im, it.p.id, function (t) { att.style.setProperty('--tint', t || '#f3d6d2'); go(); });
      };
      if (im.complete && im.naturalWidth) fin();
      else { im.onload = fin; im.onerror = function () { el.remove(); done = true; showSlide(); }; setTimeout(fin, 4000); }
    } else {
      att.style.setProperty('--tint', '#f6dcd9');
      go();
    }
    // Précharge la suivante
    var nx = deck[deckPos % deck.length];
    if (nx && nx.t === 'p') { var pre = new Image(); pre.src = imgUrl(nx.p); }
  }

  function startAttract() {
    clearInterval(slideTimer);
    showSlide();
    slideTimer = setInterval(showSlide, SLIDE_MS);
  }
  function stopAttract() { clearInterval(slideTimer); slideTimer = null; }

  function goCatalog() {
    view = 'catalog';
    stopAttract();
    $('attract').hidden = true;
    $('catalog').hidden = false;
    if (pendingRender) renderCatalog();
  }
  function goAttract() {
    view = 'attract';
    closeDetail();
    curCat = 'all'; curFlavor = null;
    renderCatalog();
    $('cScroll').scrollTop = 0;
    $('catalog').hidden = true;
    $('attract').hidden = false;
    $('aStage').innerHTML = ''; slideEls = [];
    buildDeck();
    startAttract();
  }

  // ─── Horloge ───
  function clock() {
    var d = new Date();
    var date = d.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' });
    var time = d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
    $('aClock').innerHTML = '<b>' + esc(time) + '</b>' + esc(date);
    $('cDate').textContent = cap(date) + ' · ' + time;
    // Rechargement complet chaque nuit à 4 h (mémoire propre)
    if (d.getHours() === 4 && d.getMinutes() === 0 && performance.now() > 120000) location.reload();
  }

  // ─── Toucher ───
  var logoTaps = [], ignoreClickUntil = 0;
  function onTouch(e) {
    lastTouch = Date.now();
    if (TV) return;
    if (view === 'attract') { e.preventDefault(); e.stopPropagation(); ignoreClickUntil = Date.now() + 600; goCatalog(); return; }
  }
  document.addEventListener('pointerdown', onTouch, true);
  document.addEventListener('touchstart', function () { lastTouch = Date.now(); }, { capture: true, passive: true });
  document.addEventListener('scroll', function () { lastTouch = Date.now(); }, true);
  document.addEventListener('contextmenu', function (e) { e.preventDefault(); });

  document.addEventListener('click', function (e) {
    var t = e.target;
    if (view !== 'catalog' || Date.now() < ignoreClickUntil) return;
    var b;
    // Sortie du kiosque : 5 touches rapides sur le titre
    if (t.closest('#cBrand')) {
      var now = Date.now();
      logoTaps = logoTaps.filter(function (x) { return now - x < 3000; });
      logoTaps.push(now);
      if (logoTaps.length >= 5) { logoTaps = []; if (window.Vitrine && Vitrine.sortie) Vitrine.sortie(); }
      return;
    }
    if (t.closest('[data-close]') || t === $('detail')) { closeDetail(); return; }
    if ((b = t.closest('[data-cat]'))) { setCat(b.getAttribute('data-cat')); return; }
    if ((b = t.closest('[data-fl]'))) { setFlavor(b.getAttribute('data-fl')); return; }
    if ((b = t.closest('.card'))) { openDetail(b.getAttribute('data-id')); return; }
  });

  setInterval(function () {
    if (view === 'catalog' && Date.now() - lastTouch > IDLE_MS) goAttract();
  }, 1000);

  // ─── Démarrage ───
  if (TV) {
    var t = document.querySelector('.a-touch');
    if (t) t.innerHTML = 'Demandez conseil au comptoir · <b>tabacoudon.com</b>';
    // Plein écran : le navigateur de la TV n'a pas de bouton → touche OK de la télécommande (ou un clic)
    var hint = document.createElement('div');
    hint.className = 'tv-fs-hint';
    hint.innerHTML = 'Appuyez sur <b>OK</b> pour passer en plein écran';
    document.body.appendChild(hint);
    var isFull = function () { return !!(document.fullscreenElement || document.webkitFullscreenElement); };
    var goFull = function () {
      if (isFull()) return;
      var el = document.documentElement;
      var f = el.requestFullscreen || el.webkitRequestFullscreen || el.webkitRequestFullScreen;
      if (f) { try { var r = f.call(el); if (r && r.catch) r.catch(function () {}); } catch (e) { } }
    };
    var syncHint = function () { hint.hidden = isFull(); };
    document.addEventListener('keydown', goFull);
    document.addEventListener('click', goFull);
    document.addEventListener('fullscreenchange', syncHint);
    document.addEventListener('webkitfullscreenchange', syncHint);
    syncHint();
  }
  clock();
  setInterval(clock, 15000);
  load();
  setInterval(load, REFRESH_MS);
  window.addEventListener('online', load);
})();
