/* i18n : window.TNGS_I18N est fourni par TNG Suite quand la langue est l'anglais */
function tngsT(s) { var d = window.TNGS_I18N; return (d && Object.prototype.hasOwnProperty.call(d, s)) ? d[s] : s; }

/**
 * TNG Suite – carte des migrations : les lieux de vie d'une personne et de ses ancêtres (conjoint et enfants en option),
 * regroupés en cercles (nombre de personnes), reliés par des flèches courbes colorées par branche.
 * Une branche de la liste se suit d'un clic ; un cercle montre qui y a vécu. Leaflet, infobulles en texte seul.
 */
(function () {
  'use strict';
  if (typeof L === 'undefined') { return; }

  var OSM = '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';
  var ESRI = 'Tiles © Esri';
  var ESRI_URL = 'https://server.arcgisonline.com/ArcGIS/rest/services/';
  var TILES = {
    osm:          { url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', attr: OSM, z: 19 },
    osm_fr:       { url: 'https://{s}.tile.openstreetmap.fr/osmfr/{z}/{x}/{y}.png', attr: OSM + ' · <a href="https://www.openstreetmap.fr/">OpenStreetMap France</a>', z: 20 },
    opentopo:     { url: 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', attr: OSM + ', SRTM · © <a href="https://opentopomap.org">OpenTopoMap</a> (CC-BY-SA)', z: 17 },
    esri_gray:    { url: ESRI_URL + 'Canvas/World_Light_Gray_Base/MapServer/tile/{z}/{y}/{x}', attr: ESRI + ' — Esri, HERE, Garmin, OpenStreetMap contributors', z: 16 },
    esri_street:  { url: ESRI_URL + 'World_Street_Map/MapServer/tile/{z}/{y}/{x}', attr: ESRI + ' — Esri, HERE, Garmin, OpenStreetMap contributors', z: 19 },
    esri_topo:    { url: ESRI_URL + 'World_Topo_Map/MapServer/tile/{z}/{y}/{x}', attr: ESRI + ' — Esri, HERE, Garmin, USGS, OpenStreetMap contributors', z: 19 },
    esri_imagery: { url: ESRI_URL + 'World_Imagery/MapServer/tile/{z}/{y}/{x}', attr: ESRI + ' — Esri, Maxar, Earthstar Geographics', z: 19 },
    esri_ocean:   { url: ESRI_URL + 'Ocean/World_Ocean_Base/MapServer/tile/{z}/{y}/{x}', attr: ESRI + ' — Esri, GEBCO, NOAA', z: 13 }
  };

  function el(tag, attrs, kids) {
    var n = document.createElement(tag), k;
    attrs = attrs || {};
    for (k in attrs) {
      if (!Object.prototype.hasOwnProperty.call(attrs, k)) { continue; }
      if (k === 'text') { n.textContent = attrs[k]; } else if (k === 'class') { n.className = attrs[k]; } else { n.setAttribute(k, attrs[k]); }
    }
    (kids || []).forEach(function (c) { if (c) { n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); } });
    return n;
  }

  function hexRgb(h) {
    h = String(h || '#888888').replace('#', '');
    if (h.length === 3) { h = h.replace(/./g, '$&$&'); }
    return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16)];
  }
  /** Mélange une couleur avec une autre (t de 0 à 1). */
  function mix(a, b, t) {
    var x = hexRgb(a), y = hexRgb(b);
    return 'rgb(' + [0, 1, 2].map(function (k) { return Math.round(x[k] + (y[k] - x[k]) * t); }).join(',') + ')';
  }

  var ROLE = { r: 'Point de départ', s: 'Conjoint', c: 'Enfant' };

  function Mig(root) {
    this.root = root;
    this.cfg = JSON.parse(root.getAttribute('data-config'));
    this.personId = this.cfg.root;
    this.sel = null;          // branche suivie
    this.place = null;        // cercle ouvert (groupe de lieux)
    this.build();
    this.load();
  }

  Mig.prototype.livingQuery = function () {
    var c = this.cfg;
    if (c.living === 'show' && c.lsig) { return '&lv=show&ls=' + encodeURIComponent(c.lsig); }
    return c.living === 'hide' ? '&lv=hide' : '';
  };

  /* ------------------------------------------------------------ structure de la page */
  Mig.prototype.build = function () {
    var self = this, c = this.cfg;
    this.root.innerHTML = '';
    this.root.classList.add('tngmig-ready');

    // choix de la personne et options
    var top = el('div', { 'class': 'tngmig-top' });
    if (c.search) {
      var q = el('input', { type: 'search', placeholder: tngsT('Choisir une personne…'), autocomplete: 'off', 'aria-label': tngsT('Choisir une personne…') });
      this.results = el('div', { 'class': 'tngmig-res', hidden: 'hidden' });
      var timer = null;
      q.addEventListener('input', function () {
        clearTimeout(timer);
        var v = q.value.trim();
        if (v.length < 2) { self.results.hidden = true; return; }
        timer = setTimeout(function () { self.search(v, q); }, 250);
      });
      top.appendChild(el('div', { 'class': 'tngmig-search' }, [q, this.results]));
    }
    var opt = function (key, label) {
      var cb = el('input', { type: 'checkbox' });
      cb.checked = !!c[key];
      cb.addEventListener('change', function () { c[key] = cb.checked ? 1 : 0; self.load(); });
      return el('label', { 'class': 'tngmig-opt' }, [cb, ' ' + label]);
    };
    top.appendChild(opt('spouses', tngsT('Conjoint')));
    top.appendChild(opt('kids', tngsT('Enfants')));
    this.root.appendChild(top);

    this.summary = el('p', { 'class': 'tngmig-sum', role: 'status', text: tngsT('Chargement de la carte…') });
    this.root.appendChild(this.summary);

    var bar = el('div', { 'class': 'tngmig-btns' });
    var btn = function (txt, fn, label) {
      var b = el('button', { type: 'button', text: txt, 'aria-label': label || txt });
      b.addEventListener('click', fn);
      return b;
    };
    bar.appendChild(el('span', { 'class': 'tngmig-grp' }, [
      btn('−', function () { self.map.zoomOut(); }, tngsT('Zoom arrière')),
      btn('+', function () { self.map.zoomIn(); }, tngsT('Zoom avant')),
      btn(tngsT('Vue entière'), function () { self.fit(true); })
    ]));
    this.root.appendChild(bar);

    this.mapWrap = el('div', { 'class': 'tngmig-mapwrap' });
    this.mapDiv = el('div', { 'class': 'tngmig-map', style: 'height:' + (c.mapHeight || 440) + 'px' });
    this.legendBtn = el('button', { type: 'button', 'class': 'tngmig-legbtn', 'aria-expanded': 'false', text: tngsT('Légende') + ' ▾' });
    this.legendBox = el('div', { 'class': 'tngmig-legbox', hidden: 'hidden' });
    this.legendBtn.addEventListener('click', function () {
      var open = self.legendBox.hidden;
      self.legendBox.hidden = !open;
      self.legendBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    this.mapWrap.appendChild(this.mapDiv);
    this.mapWrap.appendChild(this.legendBtn);
    this.mapWrap.appendChild(this.legendBox);
    this.root.appendChild(this.mapWrap);

    this.panel = el('div', { 'class': 'tngmig-panel' });
    this.root.appendChild(this.panel);

    var t = TILES[c.provider] || TILES.esri_gray;
    this.map = L.map(this.mapDiv, { preferCanvas: false, zoomControl: false, attributionControl: true, minZoom: 2, zoomSnap: 0.25, scrollWheelZoom: false });
    L.tileLayer(t.url, { attribution: t.attr, maxNativeZoom: t.z, maxZoom: 19, subdomains: 'abc' }).addTo(this.map);
    this.map.setView([46.6, 2.5], 5);
    this.map.on('focus', function () { self.map.scrollWheelZoom.enable(); });
    this.map.on('blur', function () { self.map.scrollWheelZoom.disable(); });
    this.group = L.layerGroup().addTo(this.map);
    var again = null;
    this.map.on('zoomend', function () { clearTimeout(again); again = setTimeout(function () { self.draw(); }, 40); });
  };

  Mig.prototype.search = function (v, input) {
    var self = this, R = window.TNGFAN_REST || {};
    fetch(R.url + '/search?q=' + encodeURIComponent(v) + '&tree=' + encodeURIComponent(this.cfg.tree || '') + this.livingQuery(), { credentials: 'same-origin', headers: { 'X-WP-Nonce': R.nonce || '' } })
      .then(function (r) { return r.json(); })
      .then(function (list) {
        var box = self.results;
        box.innerHTML = '';
        box.hidden = false;
        if (!Array.isArray(list) || !list.length) { box.appendChild(el('div', { 'class': 'tngmig-none', text: tngsT('Aucun résultat.') })); return; }
        list.forEach(function (p) {
          var b = el('button', { type: 'button', text: p.name + (p.b || p.d ? ' (' + (p.b || '') + ' – ' + (p.d || '') + ')' : '') });
          b.addEventListener('click', function () { box.hidden = true; input.value = ''; self.personId = p.id; self.load(); });
          box.appendChild(b);
        });
      })
      .catch(function () { self.results.hidden = true; });
  };

  /* ------------------------------------------------------------ données */
  Mig.prototype.load = function () {
    var self = this, c = this.cfg, R = window.TNGFAN_REST || {};
    this.sel = null; this.place = null; this.fitted = false;
    this.summary.textContent = tngsT('Chargement de la carte…');
    var url = R.url + '/migrations?person=' + encodeURIComponent(this.personId) + '&tree=' + encodeURIComponent(c.tree || '') + '&asc=' + c.asc + '&lines=' + c.lines +
      '&spouses=' + (c.spouses ? 1 : 0) + '&kids=' + (c.kids ? 1 : 0) + this.livingQuery();
    fetch(url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': R.nonce || '' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (!res.ok) { self.summary.textContent = tngsT((res.j && res.j.message) || 'Erreur de chargement.'); return; }
        self.data = res.j;
        self.prepare();
        self.legend();
        self.draw();
        self.list();
      })
      .catch(function () { self.summary.textContent = tngsT('Erreur de chargement.'); });
  };

  /** Couleur d'une branche : bleu (côté paternel) et rose (côté maternel) en nuances avec la palette par défaut, sinon palette en cycle. */
  Mig.prototype.lineColor = function (i) {
    var c = this.cfg, st = c.stops || c.colors, L2 = c.lines, half = 1 << (L2 - 1);
    if (c.palette === 'bluepink' && st.length === 2 && L2 >= 1) {
      var side = Math.min(1, i >> (L2 - 1)), k = i & (half - 1), t = half > 1 ? k / (half - 1) : 0;
      return t < 0.5 ? mix(st[side], '#000000', 0.18 * (1 - t * 2)) : mix(st[side], '#ffffff', 0.42 * (t * 2 - 1));
    }
    return c.colors[i % c.colors.length];
  };

  /** Branches, déplacements (segments) et lieux fréquentés, prêts à l'affichage. */
  Mig.prototype.prepare = function () {
    var self = this, d = this.data, ids = Object.keys(d.persons);
    var yr = function (p, pt) {
      if (pt[1] !== null && pt[1] !== undefined) { return pt[1]; }
      var by = parseInt(p.by, 10), dy = parseInt(p.dy, 10);
      if (pt[2] === 'b' && by) { return by; }
      if (pt[2] === 'd' && dy) { return dy; }
      if (pt[2] === 'm' && by) { return by + 25; }
      return by || dy || null;
    };
    // branches : départ (personne + parents), lignées, conjoint, enfants
    this.groups = [];
    var rootP = d.persons[d.root];
    var gkey = function (p) { return p.l >= 0 ? 'L' + p.l : (p.l === -2 ? 's' : (p.l === -3 ? 'c' : 'r')); };
    var byKey = {};
    var add = function (key, label, sub, color) { var g = { key: key, label: label, sub: sub, color: color, persons: [], segs: [] }; byKey[key] = g; self.groups.push(g); return g; };
    var rp = rootP || { n: '' };
    add('r', rp.n || tngsT('Point de départ'), tngsT('et ses parents'), '#1f2933');
    (d.lines || []).forEach(function (ln, i) { if (ln) { add('L' + i, (ln.ln || ln.name || '?').toUpperCase(), ln.name, self.lineColor(i)); } });
    var hasS = ids.some(function (k) { return d.persons[k].l === -2; }), hasC = ids.some(function (k) { return d.persons[k].l === -3; });
    if (hasS) { add('s', tngsT('Conjoint'), '', '#6b7480'); }
    if (hasC) { add('c', tngsT('Enfants'), '', '#a17f4a'); }
    this.byKey = byKey;

    this.people = {};      // id -> { p, g }
    this.flows = [];
    ids.forEach(function (id) {
      var p = d.persons[id], g = byKey[gkey(p)];
      if (!g) { return; }
      g.persons.push(id);
      self.people[id] = { p: p, g: g };
      var pts = p.pts, i;
      for (i = 0; i < pts.length; i++) { pts[i].yy = yr(p, pts[i]); }
      for (i = 1; i < pts.length; i++) {
        if (pts[i][0] === pts[i - 1][0]) { continue; }
        var s = { id: id, g: g, a: pts[i - 1][0], b: pts[i][0], year: pts[i].yy || pts[i - 1].yy, ya: pts[i - 1].yy, yb: pts[i].yy };
        g.segs.push(s);
        self.flows.push(s);
      }
    });
    // résumé : personnes placées et lieux distincts
    var placed = 0, seen = {};
    ids.forEach(function (id) {
      var pts = d.persons[id].pts;
      if (pts.length) { placed++; }
      pts.forEach(function (pt) { seen[pt[0]] = true; });
    });
    this.nPlaced = placed;
    this.nPlaces = Object.keys(seen).length;
  };

  /* ------------------------------------------------------------ légende (menu déroulant) */
  Mig.prototype.legend = function () {
    var b = this.legendBox;
    b.innerHTML = '';
    b.appendChild(el('div', { 'class': 'tngmig-lgl' }, [el('span', { 'class': 'tngmig-lgdot' }), ' ' + tngsT('Cercle : un lieu (le nombre indique les personnes)')]));
    b.appendChild(el('div', { 'class': 'tngmig-lgl' }, [el('span', { 'class': 'tngmig-lgarrow', text: '➜' }), ' ' + tngsT('Flèche : un déplacement (épaisseur = nombre)')]));
    this.groups.forEach(function (g) {
      var sw = el('span', { 'class': 'tngmig-sw' });
      sw.style.background = g.color;
      b.appendChild(el('div', { 'class': 'tngmig-lgl' }, [sw, ' ' + g.label]));
    });
  };

  /* ------------------------------------------------------------ tracé */
  Mig.prototype.active = function (g) { return !this.sel || this.sel === g; };

  /** Regroupe les lieux trop proches à l'écran : [ { names, lat, lng, members: {idx:true}, people: {id:true} } ]. */
  Mig.prototype.clusters = function () {
    var self = this, P = this.data.places, map = this.map, rad = 30, list = [], of = {};
    var who = {};
    Object.keys(this.people).forEach(function (id) {
      self.people[id].p.pts.forEach(function (pt) { (who[pt[0]] = who[pt[0]] || {})[id] = true; });
    });
    var order = Object.keys(who).map(Number).sort(function (a, b) { return Object.keys(who[b]).length - Object.keys(who[a]).length; });
    order.forEach(function (pi) {
      var pt = map.latLngToLayerPoint([P[pi][1], P[pi][2]]), hit = null;
      list.forEach(function (c) { if (!hit && Math.hypot(c.px.x - pt.x, c.px.y - pt.y) < rad) { hit = c; } });
      if (!hit) { hit = { px: pt, lat: P[pi][1], lng: P[pi][2], members: [], people: {}, main: pi }; list.push(hit); }
      hit.members.push(pi);
      Object.keys(who[pi]).forEach(function (id) { hit.people[id] = true; });
      of[pi] = hit;
    });
    return { list: list, of: of };
  };

  Mig.prototype.draw = function () {
    if (!this.data) { return; }
    var self = this, d = this.data, P = d.places, map = this.map;
    this.group.clearLayers();
    this.summary.textContent = tngsT('Où ont vécu les ancêtres :') + ' ' + this.nPlaced + ' ' + tngsT('personnes dans') + ' ' + this.nPlaces + ' ' + tngsT('lieux');
    if (!P.length) {
      this.summary.textContent = tngsT('Aucun lieu à afficher : les lieux des ancêtres n\'ont pas de coordonnées dans TNG.');
      return;
    }
    var cl = this.clusters(), flows = {}, dim = 0.14;
    this.cl = cl;
    var radius = function (c) { return Math.min(26, 8 + 3.4 * Math.sqrt(Object.keys(c.people).length)); };
    cl.list.forEach(function (c) { c.r = radius(c); });

    // flèches : regroupées par paire de cercles et par branche
    this.flows.forEach(function (s) {
      var A = cl.of[s.a], B = cl.of[s.b];
      if (!A || !B || A === B) { return; }
      var k = cl.list.indexOf(A) + '>' + cl.list.indexOf(B) + '>' + s.g.key;
      if (!flows[k]) { flows[k] = { A: A, B: B, g: s.g, n: 0, people: {}, ya: null, yb: null }; }
      var f = flows[k];
      f.n++; f.people[s.id] = true;
      if (s.year) { f.ya = f.ya === null ? s.year : Math.min(f.ya, s.year); f.yb = f.yb === null ? s.year : Math.max(f.yb, s.year); }
    });
    Object.keys(flows).forEach(function (k) {
      var f = flows[k], on = self.active(f.g);
      var a = f.A.px, b = f.B.px, dx = b.x - a.x, dy = b.y - a.y, len = Math.sqrt(dx * dx + dy * dy);
      if (len < 2) { return; }
      var ux = dx / len, uy = dy / len;
      var sx = a.x + ux * (f.A.r + 2), sy = a.y + uy * (f.A.r + 2), ex = b.x - ux * (f.B.r + 3), ey = b.y - uy * (f.B.r + 3);
      var cx = (sx + ex) / 2 - (ey - sy) * 0.16, cy = (sy + ey) / 2 + (ex - sx) * 0.16, pts = [], i, t;
      for (i = 0; i <= 24; i++) {
        t = i / 24;
        pts.push(map.layerPointToLatLng(L.point((1 - t) * (1 - t) * sx + 2 * (1 - t) * t * cx + t * t * ex, (1 - t) * (1 - t) * sy + 2 * (1 - t) * t * cy + t * t * ey)));
      }
      var w = 1.6 + Math.min(3.4, Math.log(f.n + 1) / Math.log(2) * 0.9), op = on ? 0.9 : dim;
      var line = L.polyline(pts, { color: f.g.color, weight: w, opacity: op, lineCap: 'round', interactive: on });
      // pointe de flèche (taille constante en pixels), dans le sens de la fin de la courbe
      var ang = Math.atan2(ey - cy, ex - cx), h = 7 + w, wing = 0.42;
      var tri = [[ex, ey], [ex - h * Math.cos(ang - wing), ey - h * Math.sin(ang - wing)], [ex - h * Math.cos(ang + wing), ey - h * Math.sin(ang + wing)]].map(function (q) { return map.layerPointToLatLng(L.point(q[0], q[1])); });
      var head = L.polygon(tri, { color: f.g.color, weight: 1, fillColor: f.g.color, fillOpacity: op, opacity: op, interactive: false });
      if (on) {
        var tip = el('div', {}, [el('strong', { text: f.g.label }), el('div', { text: self.clusterDetail(f.A) + ' → ' + self.clusterDetail(f.B) }),
          el('div', { text: f.n + ' ' + (f.n > 1 ? tngsT('déplacements') : tngsT('déplacement')) + (f.ya ? ' (' + (f.ya === f.yb ? f.ya : f.ya + '–' + f.yb) + ')' : '') })]);
        line.bindTooltip(tip, { sticky: true });
      }
      self.group.addLayer(line);
      self.group.addLayer(head);
    });

    // cercles : un par groupe de lieux, avec le nombre de personnes
    cl.list.forEach(function (c) {
      var ids = Object.keys(c.people), n = ids.length, live = ids.filter(function (id) { return self.active(self.people[id].g); }).length;
      var dia = Math.round(c.r * 2), others = c.members.length - 1;
      var name = self.placeName(c) + (others > 0 ? ' ' + tngsT('et') + ' ' + others + ' ' + (others > 1 ? tngsT('autres') : tngsT('autre')) : '');
      var html = '<span class="tngmig-dot" style="width:' + dia + 'px;height:' + dia + 'px">' + (n > 1 ? '<b></b>' : '') + '</span><span class="tngmig-lbl"></span>';
      var icon = L.divIcon({ className: 'tngmig-node' + (live ? '' : ' is-dim') + (self.place === c ? ' is-sel' : ''), html: html, iconSize: [dia, dia], iconAnchor: [dia / 2, dia / 2] });
      var mk = L.marker(map.layerPointToLatLng(c.px), { icon: icon, keyboard: true, title: name, riseOnHover: true, zIndexOffset: 200 });
      mk.on('add', function () {
        var e = mk.getElement();
        if (!e) { return; }
        var b = e.querySelector('b'); if (b) { b.textContent = n; }
        e.querySelector('.tngmig-lbl').textContent = name;
      });
      mk.bindTooltip(el('div', { text: self.clusterDetail(c) }), { direction: 'top', offset: [0, -c.r] });
      mk.on('click', function () { self.showPlace(c); });
      self.group.addLayer(mk);
    });
    if (!this.fitted) { this.fit(); }
  };

  Mig.prototype.placeName = function (c) { return this.data.places[c.main][0].split(',')[0]; };

  /** « Merville, 59660, Nord, Hauts-de-France, France » -> « Merville (Nord) » (le code postal est ignoré). */
  Mig.prototype.placeDetail = function (pi) {
    var parts = String(this.data.places[pi][0]).split(',').map(function (x) { return x.trim(); }).filter(Boolean), i;
    for (i = 1; i < parts.length; i++) { if (!/^[0-9 ]+$/.test(parts[i])) { return parts[0] + ' (' + parts[i] + ')'; } }
    return parts[0] || '';
  };
  Mig.prototype.clusterDetail = function (c) {
    var self = this;
    return c.members.slice(0, 8).map(function (pi) { return self.placeDetail(pi); }).join(' · ') + (c.members.length > 8 ? ' …' : '');
  };

  Mig.prototype.fit = function (force) {
    var P = this.data.places, b = [], self = this;
    if (this.sel && !force) {
      this.sel.persons.forEach(function (id) { self.people[id].p.pts.forEach(function (pt) { b.push([P[pt[0]][1], P[pt[0]][2]]); }); });
    }
    if (!b.length) { P.forEach(function (p) { b.push([p[1], p[2]]); }); }
    if (b.length) { this.map.fitBounds(b, { padding: [50, 50], maxZoom: 9 }); }
    this.fitted = true;
  };

  /* ------------------------------------------------------------ panneau : branches ou personnes d'un lieu */
  Mig.prototype.list = function () {
    var self = this, d = this.data, box = this.panel;
    box.innerHTML = '';
    this.place = null;
    box.appendChild(el('div', { 'class': 'tngmig-kick', text: this.sel ? tngsT('Branche') : tngsT('Tout l\'arbre') }));
    box.appendChild(el('h3', { text: this.sel ? this.sel.label : tngsT('D\'où vient la famille') }));
    box.appendChild(el('p', { 'class': 'tngmig-lead', text: tngsT('Chaque branche a son chemin. Choisissez-en une pour le suivre, ou cliquez un cercle pour voir qui y a vécu.') }));
    if (this.sel) {
      var back = el('button', { type: 'button', 'class': 'tngmig-back', text: '← ' + tngsT('Tout l\'arbre') });
      back.addEventListener('click', function () { self.sel = null; self.list(); self.draw(); self.fit(true); });
      box.appendChild(back);
    }
    var ul = el('ul', { 'class': 'tngmig-branches' });
    this.groups.forEach(function (g) {
      if (!g.persons.length) { return; }
      var segs = g.segs.slice().sort(function (a, b) { return (a.year || 0) - (b.year || 0); });
      var ys = segs.map(function (s) { return s.year; }).filter(Boolean);
      var route, meta;
      var P = d.places;
      if (segs.length) {
        route = P[segs[0].a][0].split(',')[0] + ' → ' + P[segs[segs.length - 1].b][0].split(',')[0];
        meta = (ys.length ? (Math.min.apply(null, ys) + '–' + Math.max.apply(null, ys) + ' · ') : '') + segs.length + ' ' + (segs.length > 1 ? tngsT('étapes') : tngsT('étape'));
      } else {
        route = g.sub || '';
        meta = tngsT('Aucun déplacement connu');
      }
      var b = el('button', { type: 'button', 'class': 'tngmig-br' + (self.sel === g ? ' is-on' : ''), 'aria-pressed': self.sel === g ? 'true' : 'false' }, [
        el('strong', { text: g.label }), el('span', { 'class': 'tngmig-route', text: route }), el('span', { 'class': 'tngmig-meta', text: meta })]);
      b.style.borderLeftColor = g.color;
      b.addEventListener('click', function () { self.sel = self.sel === g ? null : g; self.list(); self.draw(); self.fit(); });
      ul.appendChild(el('li', {}, [b]));
    });
    box.appendChild(ul);
    var note = [];
    if (d.nMissing) { note.push(d.nMissing + ' ' + tngsT('lieux sans coordonnées dans TNG (non placés)')); }
    if (note.length) { box.appendChild(el('p', { 'class': 'tngmig-note', text: note.join(' · ') })); }
    var names = Object.keys(d.missing || {});
    if (this.cfg.admin && names.length) {
      var det = el('details', { 'class': 'tngmig-note' }, [el('summary', { text: tngsT('Lieux à géocoder (administrateur)') })]);
      names.forEach(function (n) { det.appendChild(el('div', { text: n + ' (' + d.missing[n] + ')' })); });
      box.appendChild(det);
    }
  };

  Mig.prototype.showPlace = function (c) {
    var self = this, d = this.data, box = this.panel, P = d.places;
    this.place = c;
    box.innerHTML = '';
    var ids = Object.keys(c.people).filter(function (id) { return self.active(self.people[id].g); });
    box.appendChild(el('div', { 'class': 'tngmig-kick', text: tngsT('Lieu') }));
    var others = c.members.length - 1;
    box.appendChild(el('h3', { text: this.placeName(c) + (others > 0 ? ' ' + tngsT('et') + ' ' + others + ' ' + (others > 1 ? tngsT('autres') : tngsT('autre')) : '') }));
    box.appendChild(el('p', { 'class': 'tngmig-note', text: this.clusterDetail(c) }));
    box.appendChild(el('p', { 'class': 'tngmig-lead', text: ids.length + ' ' + (ids.length > 1 ? tngsT('personnes ont vécu ici') : tngsT('personne a vécu ici')) }));
    var back = el('button', { type: 'button', 'class': 'tngmig-back', text: '← ' + (this.sel ? this.sel.label : tngsT('Tout l\'arbre')) });
    back.addEventListener('click', function () { self.list(); self.draw(); });
    box.appendChild(back);
    var LAB = { b: tngsT('naissance'), m: tngsT('mariage'), d: tngsT('décès') };
    var ul = el('ul', { 'class': 'tngmig-branches' });
    ids.sort(function (a, b) { return (parseInt(self.people[a].p.by, 10) || 9999) - (parseInt(self.people[b].p.by, 10) || 9999); }).forEach(function (id) {
      var p = self.people[id].p, g = self.people[id].g, ev = [];
      p.pts.forEach(function (pt) { if (c.members.indexOf(pt[0]) >= 0) { ev.push(LAB[pt[2]] + (pt.yy ? ' ' + pt.yy : '') + (c.members.length > 1 ? ' (' + P[pt[0]][0].split(',')[0] + ')' : '')); } });
      var who = el('div', { 'class': 'tngmig-br tngmig-who' }, [el('strong', { text: p.n }), el('span', { 'class': 'tngmig-route', text: ev.join(' · ') }),
        el('span', { 'class': 'tngmig-meta', text: (p.by || '?') + ' – ' + (p.dy || '') + (p.role && p.role !== 'a' ? ' · ' + tngsT(ROLE[p.role]) : '') })]);
      who.style.borderLeftColor = g.color;
      ul.appendChild(el('li', {}, [who]));
    });
    box.appendChild(ul);
    this.draw();
    this.map.setView(this.map.layerPointToLatLng(c.px), Math.max(this.map.getZoom(), 6), { animate: true });
  };

  function init() {
    [].forEach.call(document.querySelectorAll('.tngmig[data-config]'), function (n) {
      if (!n.getAttribute('data-ready')) { n.setAttribute('data-ready', '1'); new Mig(n); }
    });
  }
  window.TNGMigrationsInit = init;
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
