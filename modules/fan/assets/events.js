/* i18n : window.TNGS_I18N est fourni par TNG Suite quand la langue est l'anglais */
function tngsT(s) { var d = window.TNGS_I18N; return (d && Object.prototype.hasOwnProperty.call(d, s)) ? d[s] : s; }

/**
 * TNG Suite – carte d'événements d'une personne : naissance, baptême, mariages, résidences, décès, sépulture
 * (et naissances des enfants en option), reliés dans l'ordre par un parcours. Icône par type, liste chronologique,
 * filtres par type, lecture pas à pas. Leaflet ; infobulles en DOM (pas de bindPopup).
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

  /* type : couleur, icône (tracé SVG sur 24×24), libellé */
  var TYPES = {
    b: { c: '#2e9e6b', l: 'Naissance', p: 'M12 3l2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.5 6.6 19.5l1.2-6L3.3 9.3l6.1-.7z' },
    c: { c: '#1aa3b8', l: 'Baptême', p: 'M12 3c3.5 4.5 6 7.5 6 11a6 6 0 0 1-12 0c0-3.5 2.5-6.5 6-11z' },
    m: { c: '#e0699b', l: 'Mariage', p: 'M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.4A4 4 0 0 1 19 10c0 5.6-7 10-7 10z' },
    k: { c: '#3b82c4', l: 'Naissance d\'un enfant', p: 'M12 4a3 3 0 1 1 0 6 3 3 0 0 1 0-6zM6 20a6 6 0 0 1 12 0z' },
    r: { c: '#7a8794', l: 'Résidence', p: 'M3 11l9-7 9 7v9h-6v-6H9v6H3z' },
    d: { c: '#4b5560', l: 'Décès', p: 'M10 3h4v6h6v4h-6v8h-4v-8H4V9h6z' },
    u: { c: '#8a6d4b', l: 'Sépulture', p: 'M7 21V10a5 5 0 0 1 10 0v11z' },
    x: { c: '#b07d2b', l: 'Autre événement', p: 'M12 3l8 9-8 9-8-9z' }
  };
  var ORDER = ['b', 'c', 'm', 'k', 'r', 'x', 'd', 'u'];
  var SVGNS = 'http://www.w3.org/2000/svg';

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
  function icon(type, size) {
    var s = document.createElementNS(SVGNS, 'svg'), p = document.createElementNS(SVGNS, 'path');
    s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('width', size || 16); s.setAttribute('height', size || 16); s.setAttribute('aria-hidden', 'true');
    p.setAttribute('d', TYPES[type].p); p.setAttribute('fill', '#fff');
    s.appendChild(p);
    return s;
  }
  function badge(type, size) {
    var b = el('span', { 'class': 'tngev-badge' }, [icon(type, Math.round(size * 0.62))]);
    b.style.background = TYPES[type].c; b.style.width = b.style.height = size + 'px';
    return b;
  }
  function mix(a, b, t) {
    var h = function (x) { x = x.replace('#', ''); return [0, 2, 4].map(function (i) { return parseInt(x.substr(i, 2), 16); }); };
    var x = h(a), y = h(b);
    return 'rgb(' + [0, 1, 2].map(function (k) { return Math.round(x[k] + (y[k] - x[k]) * t); }).join(',') + ')';
  }

  function Ev(root) {
    this.root = root;
    this.cfg = JSON.parse(root.getAttribute('data-config'));
    this.personId = this.cfg.root;
    this.off = {};          // types masqués
    this.cur = -1;
    this.timer = null;
    this.build();
    this.load();
  }

  Ev.prototype.livingQuery = function () {
    var c = this.cfg;
    if (c.living === 'show' && c.lsig) { return '&lv=show&ls=' + encodeURIComponent(c.lsig); }
    return c.living === 'hide' ? '&lv=hide' : '';
  };

  Ev.prototype.build = function () {
    var self = this, c = this.cfg;
    this.root.innerHTML = '';
    this.root.classList.add('tngev-ready');
    var top = el('div', { 'class': 'tngev-top' });
    if (c.search) {
      var q = el('input', { type: 'search', placeholder: tngsT('Choisir une personne…'), autocomplete: 'off', 'aria-label': tngsT('Choisir une personne…') });
      this.results = el('div', { 'class': 'tngev-res', hidden: 'hidden' });
      var timer = null;
      q.addEventListener('input', function () {
        clearTimeout(timer);
        var v = q.value.trim();
        if (v.length < 2) { self.results.hidden = true; return; }
        timer = setTimeout(function () { self.search(v, q); }, 250);
      });
      top.appendChild(el('div', { 'class': 'tngev-search' }, [q, this.results]));
    }
    var opt = function (key, label) {
      var cb = el('input', { type: 'checkbox' });
      cb.checked = !!c[key];
      cb.addEventListener('change', function () { c[key] = cb.checked ? 1 : 0; if (key === 'kids') { self.load(); } else { self.draw(); } });
      return el('label', { 'class': 'tngev-opt' }, [cb, ' ' + label]);
    };
    top.appendChild(opt('kids', tngsT('Enfants')));
    top.appendChild(opt('path', tngsT('Parcours')));
    this.playBtn = el('button', { type: 'button', 'class': 'tngev-play', text: '▶ ' + tngsT('Lecture') });
    this.playBtn.addEventListener('click', function () { self.playing ? self.stop() : self.play(); });
    top.appendChild(this.playBtn);
    this.root.appendChild(top);

    this.title = el('h3', { 'class': 'tngev-title', text: tngsT('Chargement de la carte…') });
    this.root.appendChild(this.title);
    this.chips = el('div', { 'class': 'tngev-chips' });
    this.root.appendChild(this.chips);

    var body = el('div', { 'class': 'tngev-body' });
    this.mapWrap = el('div', { 'class': 'tngev-mapwrap' });
    this.mapDiv = el('div', { 'class': 'tngev-map', style: 'height:' + (c.mapHeight || 480) + 'px' });
    this.mapWrap.appendChild(this.mapDiv);
    this.list = el('ol', { 'class': 'tngev-list' });
    this.listWrap = el('div', { 'class': 'tngev-listwrap', style: 'max-height:' + (c.mapHeight || 480) + 'px' }, [this.list]);
    body.appendChild(this.mapWrap);
    body.appendChild(this.listWrap);
    this.root.appendChild(body);
    this.note = el('p', { 'class': 'tngev-note' });
    this.root.appendChild(this.note);

    var t = TILES[c.provider] || TILES.esri_gray;
    this.map = L.map(this.mapDiv, { zoomControl: true, attributionControl: true, minZoom: 2, zoomSnap: 0.25, scrollWheelZoom: false });
    L.tileLayer(t.url, { attribution: t.attr, maxNativeZoom: t.z, maxZoom: 19, subdomains: 'abc' }).addTo(this.map);
    this.map.setView([46.6, 2.5], 5);
    this.map.on('focus', function () { self.map.scrollWheelZoom.enable(); });
    this.map.on('blur', function () { self.map.scrollWheelZoom.disable(); });
    this.group = L.layerGroup().addTo(this.map);
    var again = null;
    this.map.on('zoomend', function () { clearTimeout(again); again = setTimeout(function () { self.drawPath(); }, 40); });
  };

  Ev.prototype.search = function (v, input) {
    var self = this, R = window.TNGFAN_REST || {};
    fetch(R.url + '/search?q=' + encodeURIComponent(v) + '&tree=' + encodeURIComponent(this.cfg.tree || '') + this.livingQuery(), { credentials: 'same-origin', headers: { 'X-WP-Nonce': R.nonce || '' } })
      .then(function (r) { return r.json(); })
      .then(function (list) {
        var box = self.results;
        box.innerHTML = '';
        box.hidden = false;
        if (!Array.isArray(list) || !list.length) { box.appendChild(el('div', { 'class': 'tngev-none', text: tngsT('Aucun résultat.') })); return; }
        list.forEach(function (p) {
          var b = el('button', { type: 'button', text: p.name + (p.b || p.d ? ' (' + (p.b || '') + ' – ' + (p.d || '') + ')' : '') });
          b.addEventListener('click', function () { box.hidden = true; input.value = ''; self.personId = p.id; self.load(); });
          box.appendChild(b);
        });
      })
      .catch(function () { self.results.hidden = true; });
  };

  Ev.prototype.load = function () {
    var self = this, c = this.cfg, R = window.TNGFAN_REST || {};
    this.stop();
    this.title.textContent = tngsT('Chargement de la carte…');
    var url = R.url + '/events?person=' + encodeURIComponent(this.personId) + '&tree=' + encodeURIComponent(c.tree || '') + '&kids=' + (c.kids ? 1 : 0) + this.livingQuery();
    fetch(url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': R.nonce || '' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (!res.ok) { self.title.textContent = tngsT((res.j && res.j.message) || 'Erreur de chargement.'); return; }
        self.data = res.j;
        self.events = res.j.events.map(function (e, i) { var o = { i: i, type: e[0], year: e[1], date: e[2], pi: e[3], who: e[4], place: e[5], lbl: e[6] || '', cause: e[7] || '', note: e[8] || '' }; o.key = o.type === 'x' && o.lbl ? 'x:' + o.lbl : o.type; return o; });
        self.fitted = false;
        self.sel = null;
        self.chipsDraw();
        self.draw();
      })
      .catch(function () { self.title.textContent = tngsT('Erreur de chargement.'); });
  };

  Ev.prototype.visible = function () { var o = this.off; return this.events.filter(function (e) { return !o[e.key]; }); };

  Ev.prototype.chipsDraw = function () {
    var self = this, cnt = {}, keys = [];
    this.chips.innerHTML = '';
    this.events.forEach(function (e) { if (!cnt[e.key]) { cnt[e.key] = 0; keys.push(e.key); } cnt[e.key]++; });
    var rank = function (k) { var i = ORDER.indexOf(k.charAt(0) === 'x' ? 'x' : k); return i < 0 ? 99 : i; };
    keys.sort(function (a, b) { return rank(a) - rank(b) || (a < b ? -1 : 1); });
    keys.forEach(function (k) {
      var t = k.charAt(0) === 'x' ? 'x' : k, name = k.indexOf('x:') === 0 ? tngsT(k.slice(2)) : tngsT(TYPES[t].l);
      var b = el('button', { type: 'button', 'class': 'tngev-chip' + (self.off[k] ? ' is-off' : ''), 'aria-pressed': self.off[k] ? 'false' : 'true' }, [badge(t, 20), ' ' + name + ' (' + cnt[k] + ')']);
      b.addEventListener('click', function () { self.off[k] = !self.off[k]; self.chipsDraw(); self.draw(); });
      self.chips.appendChild(b);
    });
  };

  Ev.prototype.label = function (e) {
    var t = e.type === 'x' && e.lbl ? tngsT(e.lbl) : tngsT(TYPES[e.type].l), extra = '';
    if (e.who) { extra = ' – ' + e.who; }
    return t + extra;
  };

  Ev.prototype.when = function (e) { return e.date || (e.year ? String(e.year) : ''); };

  Ev.prototype.draw = function () {
    var self = this, d = this.data, vis = this.visible(), P = d.places;
    this.group.clearLayers();
    var pn = d.person;
    this.title.textContent = pn.name + (pn.by || pn.dy ? ' (' + (pn.by || '?') + ' – ' + (pn.dy || '') + ')' : '');

    // liste chronologique
    this.list.innerHTML = '';
    this.items = {};
    vis.forEach(function (e, n) {
      e.n = n + 1;
      var li = el('li', { 'class': 'tngev-item' + (e.pi < 0 ? ' is-nopos' : '') });
      var btn = el('button', { type: 'button' }, [
        badge(e.type, 30),
        el('span', { 'class': 'tngev-txt' }, [
          el('strong', { text: self.label(e) }),
          el('span', { 'class': 'tngev-when', text: self.when(e) }),
          el('span', { 'class': 'tngev-where', text: e.place ? e.place + (e.pi < 0 ? ' · ' + tngsT('non placé') : '') : tngsT('Lieu inconnu') }),
          e.cause ? el('span', { 'class': 'tngev-cause', text: tngsT('Cause') + ' : ' + e.cause }) : null,
          e.note ? el('span', { 'class': 'tngev-enote', text: e.note }) : null
        ])
      ]);
      btn.addEventListener('click', function () { self.focusEvent(e); });
      li.appendChild(btn);
      self.list.appendChild(li);
      self.items[e.i] = li;
    });

    // marqueurs : un par lieu, icône du premier événement, nombre si plusieurs
    var byPlace = {};
    vis.forEach(function (e) { if (e.pi >= 0) { (byPlace[e.pi] = byPlace[e.pi] || []).push(e); } });
    this.markers = {};
    Object.keys(byPlace).forEach(function (k) {
      var evs = byPlace[k], first = evs[0], pl = P[k];
      var wrap = el('div', { 'class': 'tngev-pin' }, [badge(first.type, 34)]);
      if (evs.length > 1) { wrap.appendChild(el('span', { 'class': 'tngev-cnt', text: String(evs.length) })); }
      var ic = L.divIcon({ className: 'tngev-mk', html: wrap.outerHTML, iconSize: [34, 34], iconAnchor: [17, 17] });
      var mk = L.marker([pl[1], pl[2]], { icon: ic, title: pl[0], riseOnHover: true, keyboard: true, zIndexOffset: 300 });
      var tip = el('div', {}, [el('strong', { text: pl[0] })].concat(evs.map(function (e) { return el('div', { text: '• ' + self.label(e) + (self.when(e) ? ' (' + self.when(e) + ')' : '') }); })));
      mk.bindTooltip(tip, { direction: 'top', offset: [0, -18] });
      mk.on('click', function () { self.focusEvent(evs[0], true); });
      self.group.addLayer(mk);
      self.markers[k] = mk;
    });
    this.drawPath();

    var nPl = Object.keys(byPlace).length;
    var msg = [];
    if (!vis.length) { msg.push(tngsT('Aucun événement à afficher.')); }
    else if (!P.length) { msg.push(tngsT('Aucun lieu à afficher : les lieux de cette personne n\'ont pas de coordonnées dans TNG.')); }
    else { msg.push(vis.length + ' ' + tngsT('événements') + ' · ' + nPl + ' ' + (nPl > 1 ? tngsT('lieux') : tngsT('lieu'))); }
    if (d.nMissing) { msg.push(d.nMissing + ' ' + tngsT('lieux sans coordonnées dans TNG (non placés)')); }
    if (d.warn) { msg.push(tngsT('Événements TNG non lus (administrateur)') + ' : ' + d.warn); }
    this.note.textContent = msg.join(' · ');
    var names = Object.keys(d.missing || {});
    if (this.cfg.admin && names.length) {
      this.note.appendChild(document.createTextNode(' · ' + tngsT('Lieux à géocoder (administrateur)') + ' : ' + names.slice(0, 12).join(' ; ')));
    }
    if (!this.fitted && P.length) { this.fit(vis); }
  };

  Ev.prototype.fit = function (vis) {
    var P = this.data.places, b = [];
    (vis || this.visible()).forEach(function (e) { if (e.pi >= 0) { b.push([P[e.pi][1], P[e.pi][2]]); } });
    if (b.length) { this.map.fitBounds(b, { padding: [50, 50], maxZoom: 11 }); }
    this.fitted = true;
  };

  /** Parcours : courbes fléchées entre événements successifs placés sur des lieux différents (du bleu au rose). */
  Ev.prototype.drawPath = function () {
    if (!this.data) { return; }
    var self = this, map = this.map, P = this.data.places, st = this.cfg.stops || ['#3b82c4', '#e0699b'];
    if (this.pathGroup) { this.group.removeLayer(this.pathGroup); }
    this.pathGroup = L.layerGroup();
    if (this.cfg.path) {
      var seq = this.visible().filter(function (e) { return e.pi >= 0; }), segs = [], i;
      for (i = 1; i < seq.length; i++) { if (seq[i].pi !== seq[i - 1].pi) { segs.push([seq[i - 1], seq[i]]); } }
      segs.forEach(function (sg, k) {
        var a = map.latLngToLayerPoint([P[sg[0].pi][1], P[sg[0].pi][2]]), b = map.latLngToLayerPoint([P[sg[1].pi][1], P[sg[1].pi][2]]);
        var dx = b.x - a.x, dy = b.y - a.y, len = Math.sqrt(dx * dx + dy * dy);
        if (len < 4) { return; }
        var ux = dx / len, uy = dy / len, sx = a.x + ux * 19, sy = a.y + uy * 19, ex = b.x - ux * 22, ey = b.y - uy * 22;
        if ((ex - sx) * ux + (ey - sy) * uy <= 0) { return; }
        var bend = k % 2 ? -0.16 : 0.16, cx = (sx + ex) / 2 - (ey - sy) * bend, cy = (sy + ey) / 2 + (ex - sx) * bend, pts = [], t, j;
        for (j = 0; j <= 24; j++) {
          t = j / 24;
          pts.push(map.layerPointToLatLng(L.point((1 - t) * (1 - t) * sx + 2 * (1 - t) * t * cx + t * t * ex, (1 - t) * (1 - t) * sy + 2 * (1 - t) * t * cy + t * t * ey)));
        }
        var col = mix(st[0], st[1], segs.length > 1 ? k / (segs.length - 1) : 1);
        self.pathGroup.addLayer(L.polyline(pts, { color: col, weight: 3.2, opacity: 0.9, dashArray: '1 6', lineCap: 'round', interactive: false }));
        var ang = Math.atan2(ey - cy, ex - cx), h = 11, w = 0.45;
        var tri = [[ex, ey], [ex - h * Math.cos(ang - w), ey - h * Math.sin(ang - w)], [ex - h * Math.cos(ang + w), ey - h * Math.sin(ang + w)]].map(function (q) { return map.layerPointToLatLng(L.point(q[0], q[1])); });
        self.pathGroup.addLayer(L.polygon(tri, { color: col, weight: 1, fillColor: col, fillOpacity: 0.95, interactive: false }));
      });
    }
    this.group.addLayer(this.pathGroup);
  };

  Ev.prototype.focusEvent = function (e, fromMap) {
    var P = this.data.places, li = this.items[e.i], k;
    for (k in this.items) { if (Object.prototype.hasOwnProperty.call(this.items, k)) { this.items[k].classList.remove('is-cur'); } }
    if (fromMap) {
      // tous les événements de ce lieu sont mis en avant dans la liste
      this.visible().forEach(function (x) { if (x.pi === e.pi && this.items[x.i]) { this.items[x.i].classList.add('is-cur'); } }, this);
    } else if (li) { li.classList.add('is-cur'); }
    if (li) {
      var box = this.listWrap, top = li.offsetTop - box.offsetTop;
      box.scrollTop = Math.max(0, top - 20);
    }
    if (e.pi >= 0) { this.map.flyTo([P[e.pi][1], P[e.pi][2]], Math.max(this.map.getZoom(), 8), { duration: 0.8 }); }
  };

  Ev.prototype.play = function () {
    var self = this, seq = this.visible().filter(function (e) { return e.pi >= 0; }), i = 0;
    if (!seq.length) { return; }
    this.playing = true;
    this.playBtn.textContent = '■ ' + tngsT('Arrêter');
    var step = function () {
      if (!self.playing) { return; }
      if (i >= seq.length) { self.stop(); self.fit(); return; }
      self.focusEvent(seq[i++]);
      self.timer = setTimeout(step, 1700);
    };
    step();
  };
  Ev.prototype.stop = function () {
    this.playing = false;
    clearTimeout(this.timer);
    if (this.playBtn) { this.playBtn.textContent = '▶ ' + tngsT('Lecture'); }
  };

  function init() {
    [].forEach.call(document.querySelectorAll('.tngev[data-config]'), function (n) {
      if (!n.getAttribute('data-ready')) { n.setAttribute('data-ready', '1'); new Ev(n); }
    });
  }
  window.TNGEventsInit = init;
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
