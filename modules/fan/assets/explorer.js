/* i18n : window.TNGS_I18N est fourni par TNG Suite quand la langue est l'anglais */
function tngsT(s) { var d = window.TNGS_I18N; return (d && Object.prototype.hasOwnProperty.call(d, s)) ? d[s] : s; }

/**
 * TNG Suite – arbre interactif : la personne au centre, ses parents au-dessus, ses enfants au-dessous.
 * Un clic sur « +N » déroule la branche (les données sont chargées à la demande, une personne à la fois).
 * JavaScript simple, sans bibliothèque : le tracé des liens est fait en CSS.
 */
(function () {
  'use strict';

  var uid = 0;

  function el(tag, attrs, kids) {
    var n = document.createElement(tag), k;
    attrs = attrs || {};
    for (k in attrs) {
      if (!Object.prototype.hasOwnProperty.call(attrs, k)) { continue; }
      if (k === 'text') { n.textContent = attrs[k]; }
      else if (k === 'class') { n.className = attrs[k]; }
      else { n.setAttribute(k, attrs[k]); }
    }
    (kids || []).forEach(function (c) { if (c) { n.appendChild(c); } });
    return n;
  }

  function Explorer(root) {
    this.root = root;
    this.cfg = JSON.parse(root.getAttribute('data-config'));
    this.id = ++uid;
    this.nodes = {};        // personne -> réponse de /node
    this.persons = {};      // personne -> fiche abrégée
    this.history = [];
    this.rootId = this.cfg.root;
    this.tree = this.cfg.tree || '';
    this.weakSeen = false;
    this.build();
    this.start(this.rootId);
  }

  Explorer.prototype.livingQuery = function () {
    var c = this.cfg;
    if (c.living === 'show' && c.lsig) { return '&lv=show&ls=' + encodeURIComponent(c.lsig); }
    return c.living === 'hide' ? '&lv=hide' : '';
  };

  Explorer.prototype.build = function () {
    var self = this, c = this.cfg;
    this.root.innerHTML = '';
    this.root.classList.add('tngx-ready');

    this.back = el('button', { type: 'button', 'class': 'tngx-btn', text: '← ' + tngsT('Retour'), hidden: 'hidden' });
    this.back.addEventListener('click', function () {
      var prev = self.history.pop();
      if (prev) { self.start(prev, true); }
    });
    var bar = el('div', { 'class': 'tngx-bar' }, [this.back]);
    if (c.search) {
      var q = el('input', { type: 'search', placeholder: tngsT('Rechercher une personne…'), autocomplete: 'off', 'aria-label': tngsT('Rechercher une personne…') });
      this.results = el('div', { 'class': 'tngx-res', hidden: 'hidden' });
      var timer = null;
      q.addEventListener('input', function () {
        clearTimeout(timer);
        var v = q.value.trim();
        if (v.length < 2) { self.results.hidden = true; return; }
        timer = setTimeout(function () { self.search(v, q); }, 250);
      });
      bar.appendChild(el('div', { 'class': 'tngx-search' }, [q, this.results]));
    }
    this.msg = el('div', { 'class': 'tngx-msg', hidden: 'hidden' });
    this.scroll = el('div', { 'class': 'tngx-scroll' });
    this.canvas = el('div', { 'class': 'tngx-canvas' });
    this.scroll.appendChild(this.canvas);
    this.legend = el('div', { 'class': 'tngx-legend' });
    this.root.appendChild(bar);
    var stage = el('div', { 'class': 'tngx-stage' }, [this.scroll, this.msg]);
    this.root.appendChild(stage);
    this.root.appendChild(this.legend);
    this.bindDrag();
  };

  Explorer.prototype.setMsg = function (t) { this.msg.textContent = t || ''; this.msg.hidden = !t; };

  /* ------------------------------------------------------------ données */
  Explorer.prototype.fetchNode = function (id) {
    var self = this, R = window.TNGFAN_REST || {};
    if (this.nodes[id]) { return Promise.resolve(this.nodes[id]); }
    var url = R.url + '/node?person=' + encodeURIComponent(id) + '&tree=' + encodeURIComponent(this.tree) + this.livingQuery();
    return fetch(url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': R.nonce || '' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (!res.ok) { throw new Error((res.j && res.j.message) || 'Erreur de chargement.'); }
        var d = res.j;
        if (!self.tree && d.tree) { self.tree = d.tree; }
        Object.keys(d.persons || {}).forEach(function (k) { self.persons[k] = d.persons[k]; });
        self.nodes[id] = d;
        Object.keys(d.weak || {}).forEach(function () { self.weakSeen = true; });
        return d;
      });
  };

  Explorer.prototype.search = function (v, input) {
    var self = this, R = window.TNGFAN_REST || {};
    fetch(R.url + '/search?q=' + encodeURIComponent(v) + '&tree=' + encodeURIComponent(this.tree) + this.livingQuery(), { credentials: 'same-origin', headers: { 'X-WP-Nonce': R.nonce || '' } })
      .then(function (r) { return r.json(); })
      .then(function (list) {
        var box = self.results;
        box.innerHTML = '';
        box.hidden = false;
        if (!Array.isArray(list) || !list.length) { box.appendChild(el('div', { 'class': 'tngx-none', text: tngsT('Aucun résultat.') })); return; }
        list.forEach(function (p) {
          var b = el('button', { type: 'button', text: p.name + (p.b || p.d ? ' (' + (p.b || '') + ' – ' + (p.d || '') + ')' : '') });
          b.addEventListener('click', function () { box.hidden = true; input.value = ''; self.go(p.id); });
          box.appendChild(b);
        });
      })
      .catch(function () { self.results.hidden = true; });
  };

  /* ------------------------------------------------------------ présentation d'une personne */
  Explorer.prototype.colorOf = function (p) {
    var cols = this.cfg.colors, s = p && !p.h ? p.s : '';
    return s === 'M' ? cols[0] : (s === 'F' ? cols[1 % cols.length] : '#9aa0a6');
  };

  Explorer.prototype.nameOf = function (p) {
    if (!p || p.h) { return [tngsT('Personne vivante'), '']; }
    var fn = (p.fn || '').trim();
    if (this.cfg.nick && p.nn) { fn += ' « ' + p.nn + ' »'; }
    return [(p.ln || '').toUpperCase() || '?', fn];
  };

  Explorer.prototype.datesOf = function (p, root) {
    if (!p || p.h) { return ''; }
    var full = this.cfg.dates === 'full', b = full ? (p.bf || p.by) : p.by, d = full ? (p.df || p.dy) : p.dy;
    if (root && p.by && !p.dy) { return tngsT('né(e) en') + ' ' + p.by; }
    if (!b && !d) { return ''; }
    return (b || '?') + ' – ' + (d || '');
  };

  Explorer.prototype.titleOf = function (id) {
    var p = this.persons[id];
    if (!p) { return ''; }
    if (p.h) { return tngsT('Personne vivante'); }
    var n = this.nameOf(p), out = [(n[0] + ' ' + n[1]).trim()];
    if (p.bf || p.by || p.bp) { out.push('° ' + (p.bf || p.by || '') + (p.bp ? ' – ' + p.bp : '')); }
    if (p.df || p.dy || p.dp) { out.push('† ' + (p.df || p.dy || '') + (p.dp ? ' – ' + p.dp : '')); }
    return out.join('\n');
  };

  Explorer.prototype.card = function (id, isRoot) {
    var self = this, p = this.persons[id] || { h: 1 }, nm = this.nameOf(p);
    var c = el('div', { 'class': 'tngx-card' + (isRoot ? ' is-root' : '') + (p.h ? ' is-hidden' : ''), 'data-id': id, title: this.titleOf(id) });
    c.style.setProperty('--c', this.colorOf(p));
    var top = el('div', { 'class': 'tngx-name' }, [el('strong', { text: (isRoot ? '★ ' : '') + nm[0] })]);
    c.appendChild(top);
    if (nm[1]) { c.appendChild(el('div', { 'class': 'tngx-fn', text: nm[1] })); }
    var d = this.datesOf(p, isRoot);
    if (d) { c.appendChild(el('div', { 'class': 'tngx-dates', text: d })); }
    var acts = el('div', { 'class': 'tngx-acts' });
    if (!isRoot) {
      var b = el('button', { type: 'button', 'class': 'tngx-mini', text: '◎', title: tngsT('Centrer ici'), 'aria-label': tngsT('Centrer ici') });
      b.addEventListener('click', function (ev) { ev.stopPropagation(); self.go(id); });
      acts.appendChild(b);
    }
    if (!p.h && this.cfg.siteUrl) {
      var url = this.cfg.siteUrl + 'getperson.php?personID=' + encodeURIComponent(id) + '&tree=' + encodeURIComponent(this.tree);
      acts.appendChild(el('a', { 'class': 'tngx-mini', href: url, target: '_blank', rel: 'noopener noreferrer', text: '↗', title: tngsT('Fiche'), 'aria-label': tngsT('Fiche') }));
    }
    if (acts.childNodes.length) { c.appendChild(acts); }
    return c;
  };

  /* ------------------------------------------------------------ défilement : garder la carte cliquée en place */
  Explorer.prototype.still = function (anchor, change) {
    var s = this.scroll, a = anchor.getBoundingClientRect();
    change();
    var b = anchor.getBoundingClientRect();
    s.scrollLeft += b.left - a.left;
    s.scrollTop += b.top - a.top;
  };

  Explorer.prototype.centerOn = function (node) {
    var s = this.scroll, sr = s.getBoundingClientRect(), r = node.getBoundingClientRect();
    s.scrollLeft += (r.left + r.width / 2) - (sr.left + sr.width / 2);
    s.scrollTop += (r.top + r.height / 2) - (sr.top + sr.height / 2);
  };

  Explorer.prototype.bindDrag = function () {
    var s = this.scroll, st = null;
    s.addEventListener('pointerdown', function (ev) {
      if (ev.pointerType !== 'mouse' || ev.button !== 0 || ev.target.closest('button, a')) { return; }
      st = { x: ev.clientX, y: ev.clientY, l: s.scrollLeft, t: s.scrollTop };
      s.classList.add('is-drag');
    });
    window.addEventListener('pointermove', function (ev) {
      if (!st) { return; }
      s.scrollLeft = st.l - (ev.clientX - st.x);
      s.scrollTop = st.t - (ev.clientY - st.y);
    });
    window.addEventListener('pointerup', function () { st = null; s.classList.remove('is-drag'); });
  };

  /* ------------------------------------------------------------ construction de l'arbre */
  Explorer.prototype.pill = function (kind, n, onClick) {
    var self = this;
    var b = el('button', { type: 'button', 'class': 'tngx-pill tngx-pill-' + kind, text: n ? '+' + n : '+', 'data-n': n,
      title: (n ? n + ' ' : '') + (kind === 'up' ? tngsT('ancêtres') : tngsT('descendants')), 'aria-expanded': 'false' });
    b.addEventListener('click', function (ev) { ev.stopPropagation(); onClick(b); });
    return b;
  };

  /** Personne et ses ancêtres (au-dessus). o : { root, ancN, desN, weak, depth } */
  Explorer.prototype.node = function (id, dir, o) {
    var self = this, el0 = el('div', { 'class': 'tngx-n tngx-n-' + dir + (o.weak ? ' is-weak' : '') });
    var card = this.card(id, !!o.root);
    el0.appendChild(card);
    el0._state = { up: null, down: null };
    var addPill = function (kind, n, fn) {
      if (!n) { return null; }
      var pb = self.pill(kind, n, function (b) { fn(b); });
      card.appendChild(pb);
      return pb;
    };
    if (dir === 'up' || o.root) {
      el0._upPill = addPill('up', o.ancN, function (b) { self.toggle(el0, id, 'up', b); });
    }
    if (dir === 'down' || o.root) {
      el0._downPill = addPill('down', o.desN, function (b) { self.toggle(el0, id, 'down', b); });
    }
    return el0;
  };

  Explorer.prototype.setPill = function (b, open, n) {
    if (!b) { return; }
    b.textContent = open ? '−' : (+n ? '+' + n : '+');
    b.setAttribute('aria-expanded', open ? 'true' : 'false');
    b.classList.toggle('is-open', open);
  };

  Explorer.prototype.toggle = function (nodeEl, id, dir, pill) {
    var self = this, key = dir === 'up' ? 'up' : 'down';
    var cur = nodeEl._state[key];
    if (cur) {
      this.still(nodeEl.querySelector(':scope > .tngx-card'), function () { cur.remove(); nodeEl._state[key] = null; });
      this.setPill(pill, false, pill.getAttribute('data-n'));
      return Promise.resolve();
    }
    pill.disabled = true;
    return this.expand(nodeEl, id, dir, 0, true).then(function () { pill.disabled = false; }, function (e) {
      pill.disabled = false;
      self.setMsg(tngsT(e && e.message ? e.message : 'Erreur de chargement.'));
    });
  };

  /** Déroule la branche : charge la personne, puis ajoute ses parents ou ses enfants (depth : niveaux suivants ouverts d'office). */
  Explorer.prototype.expand = function (nodeEl, id, dir, depth, keep) {
    var self = this, key = dir === 'up' ? 'up' : 'down';
    return this.fetchNode(id).then(function (d) {
      if (nodeEl._state[key]) { return null; }
      var box = el('div', { 'class': dir === 'up' ? 'tngx-ups' : 'tngx-downs' });
      var kids = [];
      if (dir === 'up') {
        (d.parents || []).forEach(function (pid, i) {
          if (!pid) { return; }
          var w = d.weak && d.weak[id] ? !!d.weak[id][i] : false;
          var ch = self.node(pid, 'up', { ancN: d.anc ? d.anc[pid] : 0, weak: w });
          box.appendChild(ch);
          kids.push([ch, pid]);
        });
        var m = d.marr || ['', ''], y = self.cfg.dates === 'full' ? (m[1] || m[0]) : m[0];
        if (kids.length === 2 && y) { box.appendChild(el('span', { 'class': 'tngx-marr', text: tngsT('mariés en') + ' ' + y })); }
      } else {
        (d.kids || []).forEach(function (cid) {
          var w = d.weak && d.weak[cid] ? !!(d.weak[cid][0] || d.weak[cid][1]) : false;
          var ch = self.node(cid, 'down', { desN: d.desc ? d.desc[cid] : 0, weak: w });
          box.appendChild(ch);
          kids.push([ch, cid]);
        });
      }
      if (!kids.length) { return null; }
      var place = function () {
        if (dir === 'up') { nodeEl.insertBefore(box, nodeEl.firstChild); } else { nodeEl.appendChild(box); }
        nodeEl._state[key] = box;
        self.setPill(dir === 'up' ? nodeEl._upPill : nodeEl._downPill, true, 0);
      };
      if (keep) { self.still(nodeEl.querySelector(':scope > .tngx-card'), place); } else { place(); }
      if (depth > 0) {
        return Promise.all(kids.map(function (k) { return self.expand(k[0], k[1], dir, depth - 1, false); }));
      }
      return null;
    }).then(function () { if (keep) { self.refreshLegend(); } });
  };

  Explorer.prototype.refreshLegend = function () {
    var c = this.cfg.colors;
    this.legend.innerHTML = '';
    var sw = function (col, txt) { var s = el('span', { 'class': 'tngx-sw' }); s.style.background = col; return el('span', { 'class': 'tngx-lg' }, [s, document.createTextNode(' ' + txt)]); };
    this.legend.appendChild(sw(c[0], tngsT('Homme')));
    this.legend.appendChild(sw(c[1 % c.length], tngsT('Femme')));
    if (this.weakSeen) { this.legend.appendChild(el('span', { 'class': 'tngx-lg tngx-lg-weak', text: '- - -  ' + tngsT('Lien incertain ou non naturel') })); }
  };

  /* ------------------------------------------------------------ départ et recentrage */
  Explorer.prototype.go = function (id) {
    if (!id || id === this.rootId) { return; }
    this.history.push(this.rootId);
    this.start(id);
  };

  Explorer.prototype.start = function (id, fromBack) {
    var self = this;
    this.rootId = id;
    this.setMsg(tngsT('Chargement…'));
    this.canvas.innerHTML = '';
    this.back.hidden = !this.history.length;
    this.fetchNode(id).then(function (d) {
      self.setMsg('');
      var r = self.node(id, 'up', { root: true, ancN: 0, desN: 0 });
      // la personne centrale est toujours ouverte : ses parents au-dessus, ses enfants au-dessous
      self.canvas.appendChild(r);
      var depth = Math.max(0, self.cfg.open - 1);
      return Promise.all([self.expand(r, id, 'up', depth, false), self.expand(r, id, 'down', 0, false)]).then(function () {
        // pastilles de la personne centrale : « − » pour replier
        var ups = r._state.up, downs = r._state.down;
        var card = r.querySelector(':scope > .tngx-card');
        if (ups) { r._upPill = self.pill('up', 0, function (b) { self.toggle(r, id, 'up', b); }); self.setPill(r._upPill, true, 0); card.appendChild(r._upPill); }
        if (downs) { r._downPill = self.pill('down', 0, function (b) { self.toggle(r, id, 'down', b); }); self.setPill(r._downPill, true, 0); card.appendChild(r._downPill); }
        if (!ups && !downs) { self.setMsg(tngsT('Aucun parent ni enfant connu pour cette personne.')); }
        self.refreshLegend();
        window.requestAnimationFrame(function () { self.centerOn(card); });
      });
    }).catch(function (e) {
      self.setMsg(tngsT(e && e.message ? e.message : 'Erreur de chargement.'));
    });
  };

  function init() {
    [].forEach.call(document.querySelectorAll('.tngx[data-config]'), function (n) {
      if (!n.getAttribute('data-ready')) { n.setAttribute('data-ready', '1'); new Explorer(n); }
    });
  }
  window.TNGExplorerInit = init;
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
