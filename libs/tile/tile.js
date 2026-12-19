/* Bring – gemeinsame Bausteine der Instanz-Kachel (HTML-SDK), Vorlage FritzBox libs/tile/tile.js.
   Das Skript des Moduls setzt BR.render(data, size) und liefert damit das HTML der Kachel; die Kachel wird bei neuen Daten
   und beim Wechsel der Größenstufe neu gezeichnet. Bedient wird über Attribute im HTML:
   data-act="Ident" data-value="JSON"  -> requestAction(Ident, Wert), optional mit data-confirm="Text" (Sicherheitsabfrage)
   data-on="Name"                      -> BR.handlers[Name](Element, Ereignis) des Modulskripts
   form[data-form="Name"]              -> BR.forms[Name](Formular) beim Absenden (Eingabetaste, Senden-Taste der Bildschirmtastatur)
   input[data-input="Name"]            -> BR.inputs[Name](Eingabefeld) bei jeder Eingabe
   [data-keep="Name"]                  -> Eingabefeld behält Fokus und Cursor beim Neuzeichnen
   select[data-limit="Liste"]          -> Anzahl der angezeigten Einträge einer Liste (im Browser gemerkt) */
(function () {
  'use strict';
  // Workaround Kachel-Visu: Beim Maximieren setzt die Visu die Adresse des vorhandenen iframes neu (anderes margintop).
  // Das erzeugt einen Eintrag im Browserverlauf; „Zurück“ lädt dann nur den alten iframe-Inhalt (Titel überlagert die
  // Kachel) statt den Dialog zu schließen. Ist dieser Inhalt per Zurück geladen und passt nicht mehr zur Adresse des
  // iframes, gleich einen Schritt weiter zurück.
  try {
    const nav = performance.getEntriesByType('navigation')[0];
    const frame = window.frameElement;
    if (nav && nav.type === 'back_forward' && frame && frame.src && new URL(frame.src, location.href).search !== location.search) {
      history.back();
      return;
    }
  } catch (e) { /* ohne Zugriff auf das iframe: nichts tun */ }
  const cfg = window.BR_CONFIG || { data: {}, texts: {} };
  const app = document.getElementById('app');
  const BR = window.BR = {
    cfg: cfg,
    data: cfg.data || {},
    size: 'compact',
    handlers: {},
    forms: {},
    inputs: {},
    render: () => '',
    afterRender: null,
    onMessage: null
  };

  // Symcon-App (Android): Die App vergrößert die Kachel mit zwei Fingern und verschiebt den Ausschnitt.
  // Mehrfinger-Gesten abfangen und den Inhalt dem sichtbaren Ausschnitt folgen lassen (kachel-html-sdk.md).
  ['touchstart', 'touchmove'].forEach(type => document.addEventListener(type, e => {
    if (e.touches && e.touches.length > 1) e.preventDefault();
  }, { passive: false, capture: true }));
  if (window.visualViewport) {
    const follow = () => {
      const v = window.visualViewport;
      document.body.style.transform = (v.offsetLeft || v.offsetTop) ? 'translate(' + v.offsetLeft + 'px,' + v.offsetTop + 'px)' : '';
    };
    window.visualViewport.addEventListener('scroll', follow);
    window.visualViewport.addEventListener('resize', follow);
  }

  // Übersetzung in der Sprache des Browsers über translate() der Visu (locale.json des Moduls).
  // Die Texte der Instanz gelten nur ohne Visu (z.B. Vorschau).
  BR.T = key => {
    if (typeof window.translate === 'function') {
      try {
        const text = window.translate(key);
        if (typeof text === 'string' && text !== '') {
          return text;
        }
      } catch (e) { /* ohne Visu */ }
    }
    return (cfg.texts || {})[key] || key;
  };
  BR.esc = s => String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // Font-Awesome-Symbol (icons.js der Visu), Stil Light
  BR.icon = name => name ? '<i class="fa-light fa-' + BR.esc(name) + '" aria-hidden="true"></i>' : '';
  BR.act = (ident, value) => {
    try { requestAction(ident, value); } catch (e) { /* außerhalb von Symcon */ }
  };
  // Farbe einer Darstellung (RGB als Zahl, -1 = keine) als CSS-Farbe
  BR.color = c => (typeof c === 'number' && c >= 0) ? '#' + c.toString(16).padStart(6, '0') : '';
  // Wert als Attribut data-value
  BR.val = v => BR.esc(JSON.stringify(v));

  // Gemerkte Auswahl je Instanz (localStorage: bleibt, sessionStorage: nur bis die Visu geschlossen wird)
  const storeKey = name => 'br.' + cfg.instance + '.' + name;
  BR.load = (name, def, session) => {
    try {
      const v = (session ? sessionStorage : localStorage).getItem(storeKey(name));
      if (v !== null) return v;
    } catch (e) { /* ohne Speicher */ }
    return def;
  };
  BR.save = (name, value, session) => {
    try { (session ? sessionStorage : localStorage).setItem(storeKey(name), value); } catch (e) { /* ohne Speicher */ }
  };

  // Anzahl der angezeigten Einträge je Liste, im Browser gemerkt (je Instanz)
  BR.limit = (list, def) => Number(BR.load(list, def));
  BR.limitSelect = (list, def, total) => {
    const cur = BR.limit(list, def);
    const opts = [5, 10, 25, 50, 100, 0].filter(n => n === 0 || n < total || n === cur);
    return '<label class="limit muted">' + BR.esc(BR.T('Entries')) + ' <select data-limit="' + BR.esc(list) + '">' +
      opts.map(n => '<option value="' + n + '"' + (n === cur ? ' selected' : '') + '>' + (n === 0 ? BR.esc(BR.T('All')) : n) + '</option>').join('') +
      '</select></label>';
  };
  BR.slice = (list, items, def) => {
    const n = BR.limit(list, def);
    return n > 0 ? items.slice(0, n) : items;
  };

  // Sicherheitsabfrage in der Kachel
  BR.confirm = (text, onOk) => {
    const d = document.createElement('div');
    d.className = 'dialog';
    d.innerHTML = '<div><div>' + BR.esc(text) + '</div><div class="btns"><button class="tool" data-x="0">' + BR.esc(BR.T('Cancel')) +
      '</button><button class="tool primary" data-x="1">' + BR.esc(BR.T('OK')) + '</button></div></div>';
    d.addEventListener('click', e => {
      e.stopPropagation();
      const b = e.target.closest('[data-x]');
      if (!b && e.target !== d) return;
      d.remove();
      if (b && b.dataset.x === '1') onOk();
    });
    app.appendChild(d);
  };
  // Hinweis in der Kachel. cls: '' = Fehler bzw. fehlende Voraussetzung, 'plain' = neutral, 'ok' = erledigt.
  // Mit label und onAction erscheint rechts eine Schaltfläche (z.B. Rückgängig).
  let noticeTimer = 0;
  BR.notice = (text, cls, label, onAction) => {
    const old = app.querySelector('.notice');
    if (old) old.remove();
    const n = document.createElement('div');
    n.className = 'notice ' + (cls || '');
    n.innerHTML = '<span>' + BR.esc(text) + '</span>' + (label ? '<button type="button">' + BR.esc(label) + '</button>' : '');
    n.addEventListener('click', e => {
      e.stopPropagation();
      if (e.target.closest('button') && onAction) {
        n.remove();
        onAction();
      }
    });
    app.appendChild(n);
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => n.remove(), 6000);
  };

  // Überschrift der Kachel: Die Visu übergibt margintop (mit Titel > 15) und legt den Titel über die Kachel
  try {
    const top = Number(new URLSearchParams(location.search).get('margintop'));
    if (top > 15) {
      document.documentElement.style.setProperty('--title-space', (top - 15) + 'px');
      document.documentElement.style.setProperty('--corner', '0px');
    }
  } catch (e) { /* ohne Angabe: kein Titel */ }

  BR.draw = () => {
    app.className = 'app size-' + BR.size;
    // Dialog und Hinweis bleiben beim Neuzeichnen erhalten
    const keep = Array.from(app.querySelectorAll('.dialog, .notice'));
    // Scrollposition der Listen merken, sonst springt die Kachel bei jeder Bedienung (neue Daten) nach oben
    const SCROLLERS = '.list, .tools, .seg';
    const scroll = Array.from(app.querySelectorAll(SCROLLERS)).map(el => [el.scrollTop, el.scrollLeft]);
    // Eingabefeld mit Fokus merken (data-keep), sonst verliert es beim Neuzeichnen Fokus und Cursor
    const active = document.activeElement;
    const focus = (active && app.contains(active) && active.dataset.keep) ? [active.dataset.keep, active.selectionStart, active.selectionEnd] : null;
    let html = '';
    try {
      html = BR.render(BR.data, BR.size);
    } catch (e) {
      html = '<div class="empty">' + BR.esc(e.message) + '</div>';
    }
    app.innerHTML = html;
    // Gleiche Reihenfolge der Bereiche wie vorher (gleiche Ansicht), sonst nicht wiederherstellen
    const scrollers = app.querySelectorAll(SCROLLERS);
    if (scrollers.length === scroll.length) {
      scrollers.forEach((el, i) => {
        el.scrollTop = scroll[i][0];
        el.scrollLeft = scroll[i][1];
      });
    }
    keep.forEach(k => app.appendChild(k));
    if (focus) {
      const el = Array.from(app.querySelectorAll('[data-keep]')).find(x => x.dataset.keep === focus[0]);
      if (el) {
        el.focus();
        try { el.setSelectionRange(focus[1], focus[2]); } catch (e) { /* Feld ohne Auswahl */ }
      }
    }
    applyFlash();
    if (BR.afterRender) BR.afterRender(app);
  };
  // Optisches Feedback: ein bedientes Element (data-act) leuchtet kurz auf, auch wenn die Kachel inzwischen neu gezeichnet hat
  let flashKey = null;
  const actKey = el => el.dataset.act + '|' + (el.dataset.value || '');
  function applyFlash() {
    app.querySelectorAll('[data-act]').forEach(el => el.classList.toggle('busy', flashKey !== null && actKey(el) === flashKey));
  }
  function flash(el) {
    const key = actKey(el);
    flashKey = key;
    applyFlash();
    setTimeout(() => {
      if (flashKey === key) {
        flashKey = null;
        applyFlash();
      }
    }, 700);
  }

  // Größenstufe nach der Größe der Kachel (Standardschwellen aus kachel-design.md); neu gezeichnet wird nur beim Wechsel der Stufe
  const stage = (w, h) => (w < 250 || h < 160) ? 'mini' : (w >= 880 && h >= 520) ? 'full' : (w >= 560 && h >= 300) ? 'wide' : 'compact';
  // Erst gezeichnet wird mit den ersten Daten (siehe unten); bis dahin nur die Größenstufe merken
  let ready = false;
  // Solange ein Eingabefeld den Fokus hat, bleibt die Stufe stehen: Die Bildschirmtastatur (Symcon-App, vor allem im
  // Querformat) verkleinert die Kachel so weit, dass sie sonst in eine kleinere Stufe ohne dieses Feld wechselt. Das
  // Neuzeichnen nimmt dem Feld den Fokus, die Tastatur schließt sich und alles springt zurück.
  const typing = () => {
    const a = document.activeElement;
    return !!a && app.contains(a) && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName);
  };
  const restage = () => {
    const s = stage(window.innerWidth, window.innerHeight);
    if (s !== BR.size && !typing()) {
      BR.size = s;
      if (ready) BR.draw();
    }
  };
  new ResizeObserver(restage).observe(document.documentElement);
  // Nach der Eingabe (Tastatur wieder zu) die Stufe nachholen; das Feld mit Fokus in den sichtbaren Bereich holen
  app.addEventListener('focusout', () => setTimeout(restage, 400));
  app.addEventListener('focusin', e => {
    const el = e.target;
    if (el && /^(INPUT|TEXTAREA)$/.test(el.tagName)) {
      setTimeout(() => {
        if (document.activeElement === el) el.scrollIntoView({ block: 'nearest' });
      }, 400);
    }
  });

  app.addEventListener('click', e => {
    const a = e.target.closest('[data-act]');
    if (a && !a.disabled) {
      const run = () => {
        flash(a);
        BR.act(a.dataset.act, a.dataset.value === undefined ? true : JSON.parse(a.dataset.value));
      };
      if (a.dataset.confirm) BR.confirm(a.dataset.confirm, run); else run();
      return;
    }
    const h = e.target.closest('[data-on]');
    if (h && !h.disabled && BR.handlers[h.dataset.on]) {
      BR.handlers[h.dataset.on](h, e);
    }
  });
  app.addEventListener('change', e => {
    const s = e.target.closest('select[data-limit]');
    if (!s) return;
    BR.save(s.dataset.limit, s.value);
    BR.draw();
  });
  app.addEventListener('submit', e => {
    e.preventDefault();
    const f = e.target.closest('form[data-form]');
    if (f && BR.forms[f.dataset.form]) BR.forms[f.dataset.form](f);
  });
  app.addEventListener('input', e => {
    const i = e.target.closest('input[data-input]');
    if (i && BR.inputs[i.dataset.input]) BR.inputs[i.dataset.input](i);
  });

  // Nachrichten der Instanz (UpdateVisualizationValue): state = neue Daten, notice = Hinweis
  window.handleMessage = raw => {
    let msg;
    try { msg = typeof raw === 'string' ? JSON.parse(raw) : raw; } catch (e) { return; }
    if (!msg) return;
    if (msg.type === 'state') {
      BR.data = msg.data || {};
      if (ready) BR.draw(); else firstDraw();
    } else if (msg.type === 'notice') {
      BR.notice(BR.T(msg.text), msg.cls || '');
    } else if (BR.onMessage) {
      BR.onMessage(msg);
    }
  };
  // Erstes Zeichnen: Die Visu übersetzt beim ersten Laden einmal das ganze Dokument (translateHTML), also auch Daten,
  // die zufällig einem Schlüssel der locale.json entsprechen (ein Artikel „List“ würde zu „Liste“); Daten per
  // UpdateVisualizationValue übersetzt sie nicht. In der Visu daher erst zeichnen, wenn die Daten nachgeschoben sind
  // (TileReload -> PushTile), damit jede Anzeige auf demselben Weg entsteht. Ohne Visu (z.B. Vorschau) bzw. ohne
  // Antwort aus den eingebetteten Daten.
  function firstDraw() {
    if (ready) return;
    ready = true;
    BR.size = stage(window.innerWidth, window.innerHeight);
    BR.draw();
  }
  setTimeout(() => {
    if (typeof window.requestAction !== 'function') {
      firstDraw();
      return;
    }
    BR.act('TileReload', true);
    setTimeout(firstDraw, 2000);
  }, 0);
})();
