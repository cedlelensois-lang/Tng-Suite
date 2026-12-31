/* i18n : window.TNGS_I18N est fourni par TNG Suite quand la langue est l'anglais */
function tngsT(s) { var d = window.TNGS_I18N; return (d && Object.prototype.hasOwnProperty.call(d, s)) ? d[s] : s; }

/**
 * TNG Suite – carte des migrations : les déplacements des ancêtres (naissance, mariages, décès) tracés en arcs,
 * colorés selon la période, avec une lettre par lignée. Leaflet ; aucune fenêtre HTML (infobulles en texte seul).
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
  var LETTERS = 'ABCDEFGH';

  function el(tag, attrs, kids) {
    var n = document.createElement(tag), k;
    attrs = attrs || {};
    for (k in attrs) {
      if (!Object.prototype.hasOwnProperty.call(attrs, k)) { continue; }
      if (k === 'text') { n.textContent = attrs[k]; } else if (k === 'class') { n.className = attrs[k]; } else { n.setAttribute(k, attrs[k]); }
    }
    (kids || []).forEach(function (c) { if (c) { n.appendChild(c); } });
    return n;
  }

  /* ------------------------------------------------------------ couleurs : dégradé selon l'année */
  function hexRgb(h) {
    h = String(h || '#888888').replace('#', '');
    if (h.length === 3) { h = h.replace(/./g, '$&$&'); }
    return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16)];
  }
  function gradient(stops, t) {
    t = Math.max(0, Math.min(1, t));
    if (stops.length === 1) { return stops[0]; }
    var x = t * (stops.length - 1), i = Math.min(stops.length - 2, Math.floor(x)), f = x - i;
    var a = hexRgb(stops[i]), b = hexRgb(stops[i + 1]);
    return 'rgb(' + [0, 1, 2].map(function (k) { return Math.round(a[k] + (b[k] - a[k]) * f); }).join(',') + ')';
  }

  /* ------------------------------------------------------------ arc entre deux lieux */
  /** Courbe vers la gauche du sens de marche (un aller et un retour ne se superposent pas). */
  function arc(a, b, n) {
    var lat0 = (a[0] + b[0]) / 2, kx = Math.cos(lat0 * Math.PI / 180) || 1;
    var ax = a[1] * kx, ay = a[0], bx = b[1] * kx, by = b[0];
    var dx = bx - ax, dy = by - ay, d = Math.sqrt(dx * dx + dy * dy);
    var out = [], i, t;
    if (d < 1e-6) { return [a, b]; }
    var cx = (ax + bx) / 2 - dy * 0.18, cy = (ay + by) / 2 + dx * 0.18;
    for (i = 0; i <= n; i++) {
      t = i / n;
      var x = (1 - t) * (1 - t) * ax + 2 * (1 - t) * t * cx + t * t * bx;
      var y = (1 - t) * (1 - t) * ay + 2 * (1 - t) * t * cy + t * t * by;
      out.push([y, x / kx]);
    }
    return out;
  }

  function Mig(root) {
    this.root = root;
    this.cfg = JSON.parse(root.getAttribute('data-config'));
    this.hidden = {};          // lignées masquées
    this.maxYear = null;
    this.build();
    this.load();
  }

  Mig.prototype.livingQuery = function () {
    var c = this.cfg;
    if (c.living === 'show' && c.lsig) { return '&lv=show&ls=' + encodeURIComponent(c.lsig); }
    return c.living === 'hide' ? '&lv=hide' : '';
  };

  Mig.prototype.build = function () {
    this.root.innerHTML = '';
    this.root.classList.add('tngmig-ready');
    this.mapDiv = el('div', { 'class': 'tngmig-map' });
    this.status = el('div', { 'class': 'tngmig-status', role: 'status', text: tngsT('Chargement de la carte…') });
    this.side = el('div', { 'class': 'tngmig-side' });
    this.root.appendChild(this.mapDiv);
    this.root.appendChild(this.status);
    this.root.appendChild(this.side);
    var t = TILES[this.cfg.provider] || TILES.esri_gray;
    this.map = L.map(this.mapDiv, { preferCanvas: true, worldCopyJump: false, minZoom: 2, zoomSnap: 0.5, scrollWheelZoom: false });
    L.tileLayer(t.url, { attribution: t.attr, maxNativeZoom: t.z, maxZoom: 19, subdomains: 'abc' }).addTo(this.map);
    this.map.setView([46.6, 2.5], 5);
    var self = this;
    // la molette ne déplace la page que lorsqu'on n'a pas cliqué dans la carte
    this.map.on('focus', function () { self.map.scrollWheelZoom.enable(); });
    this.map.on('blur', function () { self.map.scrollWheelZoom.disable(); });
    this.group = L.layerGroup().addTo(this.map);
  };

  Mig.prototype.load = function () {
    var self = this, c = this.cfg, R = window.TNGFAN_REST || {};
    var url = R.url + '/migrations?person=' + encodeURIComponent(c.root) + '&tree=' + encodeURIComponent(c.tree || '') + '&asc=' + c.asc + '&lines=' + c.lines + this.livingQuery();
    fetch(url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': R.nonce || '' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (!res.ok) { self.status.textContent = tngsT((res.j && res.j.message) || 'Erreur de chargement.'); return; }
        self.data = res.j;
        self.prepare();
        self.draw();
        self.legend();
        self.status.hidden = true;
      })
      .catch(function () { self.status.textContent = tngsT('Erreur de chargement.'); });
  };

  /** Années extrêmes et segments (déplacements) prêts à tracer. */
  Mig.prototype.prepare = function () {
    var d = this.data, ids = Object.keys(d.persons), years = [];
    var yr = function (p, pt, idx, pts) {
      if (pt[1] !== null && pt[1] !== undefined) { return pt[1]; }
      var by = parseInt(p.by, 10), dy = parseInt(p.dy, 10);
      if (pt[2] === 'b' && by) { return by; }
      if (pt[2] === 'd' && dy) { return dy; }
      if (pt[2] === 'm' && by) { return by + 25; }
      return by || dy || null;
    };
    this.segs = [];
    this.heads = [];
    var self = this;
    ids.forEach(function (id) {
      var p = d.persons[id], pts = p.pts, i;
      for (i = 0; i < pts.length; i++) {
        var y = yr(p, pts[i], i, pts);
        if (y) { years.push(y); }
        pts[i].yy = y;
      }
      for (i = 1; i < pts.length; i++) {
        if (pts[i][0] === pts[i - 1][0]) { continue; }
        self.segs.push({ id: id, a: pts[i - 1], b: pts[i], year: pts[i].yy || pts[i - 1].yy, line: p.l, name: p.n });
      }
    });
    this.minY = years.length ? Math.min.apply(null, years) : 1700;
    this.maxY = years.length ? Math.max.apply(null, years) : 2000;
    if (this.maxY === this.minY) { this.maxY = this.minY + 1; }
    this.maxYear = this.maxY;
  };

  Mig.prototype.colorOf = function (year) {
    var t = year ? (year - this.minY) / (this.maxY - this.minY) : 0;
    return gradient(this.cfg.stops, t);
  };

  Mig.prototype.draw = function () {
    var self = this, d = this.data, P = d.places, bounds = [], many = this.segs.length > 2500;
    this.group.clearLayers();
    this.segs.forEach(function (s) {
      if (s.line >= 0 && self.hidden[s.line]) { return; }
      if (s.year && s.year > self.maxYear) { return; }
      var A = P[s.a[0]], B = P[s.b[0]];
      var pl = L.polyline(arc([A[1], A[2]], [B[1], B[2]], many ? 10 : 22), { color: self.colorOf(s.year), weight: 2.2, opacity: 0.78, lineCap: 'round' });
      var tip = el('div', {}, [el('strong', { text: s.name }), el('div', { text: A[0] + ' → ' + B[0] + (s.year ? ' (' + s.year + ')' : '') })]);
      pl.bindTooltip(tip, { sticky: true });
      self.group.addLayer(pl);
      L.circleMarker([B[1], B[2]], { radius: 2.6, color: '#ffffff', weight: 0.8, fillColor: self.colorOf(s.year), fillOpacity: 1 }).addTo(self.group);
    });
    // lettres : le premier lieu connu de chaque lignée ; étoile : la personne de départ
    var firstPlace = function (id) { var pts = d.persons[id] && d.persons[id].pts; return pts && pts.length ? P[pts[0][0]] : null; };
    (d.lines || []).forEach(function (ln, i) {
      if (!ln || self.hidden[i]) { return; }
      var pl = firstPlace(ln.id);
      if (!pl) { return; }
      var icon = L.divIcon({ className: 'tngmig-letter', html: '<span>' + LETTERS.charAt(i) + '</span>', iconSize: [22, 22], iconAnchor: [11, 11] });
      var mk = L.marker([pl[1], pl[2]], { icon: icon, keyboard: false, zIndexOffset: 500 });
      mk.bindTooltip(el('div', {}, [el('strong', { text: LETTERS.charAt(i) + ' — ' + ln.name }), el('div', { text: pl[0] })]), { sticky: true });
      self.group.addLayer(mk);
    });
    var rp = firstPlace(d.root);
    if (rp) {
      var ri = L.divIcon({ className: 'tngmig-root', html: '<span>★</span>', iconSize: [22, 22], iconAnchor: [11, 11] });
      L.marker([rp[1], rp[2]], { icon: ri, keyboard: false, zIndexOffset: 600 }).bindTooltip(el('div', {}, [el('strong', { text: (d.persons[d.root] && d.persons[d.root].n) || '' }), el('div', { text: rp[0] })]), { sticky: true }).addTo(this.group);
    }
    P.forEach(function (p) { bounds.push([p[1], p[2]]); });
    if (bounds.length && !this.fitted) { this.map.fitBounds(bounds, { padding: [30, 30], maxZoom: 9 }); this.fitted = true; }
    if (!this.segs.length) { this.status.hidden = false; this.status.textContent = tngsT('Aucun déplacement à tracer : les lieux des ancêtres n\'ont pas de coordonnées dans TNG.'); }
  };

  /** Légende : échelle des périodes, lignées (cliquables) et curseur de période. */
  Mig.prototype.legend = function () {
    var self = this, d = this.data, c = this.cfg;
    this.side.innerHTML = '';
    var stops = c.stops.map(function (s, i) { return s + ' ' + Math.round(100 * i / Math.max(1, c.stops.length - 1)) + '%'; }).join(',');
    var bar = el('div', { 'class': 'tngmig-bar' });
    bar.style.background = 'linear-gradient(to right,' + stops + ')';
    this.side.appendChild(el('div', { 'class': 'tngmig-blk' }, [
      el('div', { 'class': 'tngmig-h', text: tngsT('Période') }), bar,
      el('div', { 'class': 'tngmig-yrs' }, [el('span', { text: String(this.minY) }), el('span', { text: String(this.maxY) })])
    ]));

    var slider = el('input', { type: 'range', min: this.minY, max: this.maxY, step: 1, value: this.maxY, 'aria-label': tngsT('Afficher jusqu\'en') });
    var lab = el('span', { 'class': 'tngmig-upto', text: tngsT('jusqu\'en') + ' ' + this.maxY });
    slider.addEventListener('input', function () {
      self.maxYear = +slider.value;
      lab.textContent = tngsT('jusqu\'en') + ' ' + slider.value;
      clearTimeout(self.t);
      self.t = setTimeout(function () { self.draw(); }, 60);
    });
    this.side.appendChild(el('div', { 'class': 'tngmig-blk' }, [el('div', { 'class': 'tngmig-h' }, [document.createTextNode(tngsT('Déplacements')), lab]), slider]));

    var lines = (d.lines || []);
    if (lines.some(Boolean)) {
      var box = el('div', { 'class': 'tngmig-blk' }, [el('div', { 'class': 'tngmig-h', text: tngsT('Lignées') })]);
      lines.forEach(function (ln, i) {
        if (!ln) { return; }
        var b = el('button', { type: 'button', 'class': 'tngmig-line', 'aria-pressed': 'true', title: tngsT('Afficher ou masquer cette lignée') }, [el('span', { 'class': 'tngmig-l', text: LETTERS.charAt(i) }), document.createTextNode(' ' + ln.name)]);
        b.addEventListener('click', function () {
          self.hidden[i] = !self.hidden[i];
          b.setAttribute('aria-pressed', self.hidden[i] ? 'false' : 'true');
          self.draw();
        });
        box.appendChild(b);
      });
      this.side.appendChild(box);
    }
    var note = [];
    note.push(d.count + ' ' + tngsT('personnes étudiées'));
    if (d.nMissing) { note.push(d.nMissing + ' ' + tngsT('lieux sans coordonnées dans TNG (non placés)')); }
    var nb = el('div', { 'class': 'tngmig-blk tngmig-note' }, [el('div', { text: note.join(' · ') })]);
    var names = Object.keys(d.missing || {});
    if (c.admin && names.length) {
      var det = el('details', {}, [el('summary', { text: tngsT('Lieux à géocoder (administrateur)') })]);
      names.forEach(function (n) { det.appendChild(el('div', { text: n + ' (' + d.missing[n] + ')' })); });
      nb.appendChild(det);
    }
    this.side.appendChild(nb);
  };

  function init() {
    [].forEach.call(document.querySelectorAll('.tngmig[data-config]'), function (n) {
      if (!n.getAttribute('data-ready')) { n.setAttribute('data-ready', '1'); new Mig(n); }
    });
  }
  window.TNGMigrationsInit = init;
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
