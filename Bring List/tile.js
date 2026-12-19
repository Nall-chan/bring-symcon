/* Bring List – Inhalt der Instanz-Kachel. Bausteine: libs/tile/tile.js (BR), Aufbau nach .claude-rules/kachel-design.md.
   Daten der Instanz (GetTileData): state (Fehlertext oder ''), stamp, purchase[], recently[] (name, specification, icon),
   notify[] (Optionen der Variable „Sende Benachrichtigung“), urgent (Variable für dringende Artikel vorhanden).
   Einmalig beim Laden (BR.cfg): icons (Schlüssel => Data-URI) und catalog (Artikelnamen für die Suche). */
(function () {
  'use strict';
  const BR = window.BR;
  if (!BR) return; // Zurück-Workaround in tile.js hat abgebrochen
  const T = BR.T;
  const esc = BR.esc;
  const app = document.getElementById('app');
  const catalog = BR.cfg.catalog || [];
  // Artikelbilder: beim Laden eingebettet, später fehlende fordert die Kachel einzeln nach (TileIcons)
  const icons = Object.assign({}, BR.cfg.icons || {});
  const requested = {};

  let tab = BR.load('tab', 'purchase') === 'recently' ? 'recently' : 'purchase';
  // Suchtext übersteht das Neuladen beim Maximieren (sessionStorage)
  let query = BR.load('query', '', true);
  let open = null;  // Name des aufgeklappten Artikels
  let draft = '';   // Angabe des aufgeklappten Artikels während der Eingabe
  let draftName = ''; // Name des aufgeklappten Artikels während der Eingabe
  let busy = {};    // bediente Artikel, bis neue Daten kommen
  let lastData = null;
  let focusSpec = false;

  const norm = s => String(s || '').toLowerCase().trim();
  const json = (name, specification) => JSON.stringify({ name: name, specification: specification || '' });
  const confirmText = () => T('Send notification to all list members?');

  function ico(item) {
    const letter = esc(String(item.name || '?').charAt(0).toUpperCase());
    return '<span class="ico"' + (item.icon ? ' data-icon="' + esc(item.icon) + '"' : '') + '>' + letter + '</span>';
  }
  function main(item) {
    return '<div class="main"><span class="l1">' + esc(item.name) + '</span>' +
      (item.specification ? '<span class="l2">' + esc(item.specification) + '</span>' : '') + '</div>';
  }
  // Artikel, der zu kaufen ist: Tipp hakt ab, der Stift klappt die Zeile auf (Angabe ändern, dringend melden)
  function todoRow(item, d) {
    const isOpen = open === item.name;
    let html = '<li class="row todo' + (isOpen ? ' open' : '') + (busy[item.name] ? ' busy' : '') + '" data-on="check" data-name="' + esc(item.name) + '">' +
      ico(item) + main(item) + '<div class="side"><button class="btn" data-on="edit" data-name="' + esc(item.name) + '" title="' + esc(T('Edit')) + '">' +
      BR.icon(isOpen ? 'chevron-up' : 'pen') + '</button></div>';
    if (isOpen) {
      // Name (Schreibfehler beheben: das Modul ersetzt den Artikel) und Angabe in einem Formular
      html += '<div class="rowdetails"><form data-form="spec"><input type="text" data-keep="name" data-input="name" maxlength="100" enterkeyhint="done" autocomplete="off" value="' +
        esc(draftName) + '" placeholder="' + esc(T('Name')) + '" title="' + esc(T('Name')) + '"><input type="text" data-keep="spec" data-input="spec" maxlength="100" enterkeyhint="done" autocomplete="off" value="' +
        esc(draft) + '" placeholder="' + esc(T('Specification')) + '"><button class="tool primary" type="submit">' + esc(T('OK')) + '</button></form>' +
        (d.urgent ? '<button class="tool tint event" data-act="UrgentItem" data-value="' + BR.val(item.name) + '" data-confirm="' + esc(confirmText()) + '">' +
          BR.icon('bell') + ' ' + esc(T('Urgent')) + '</button>' : '') + '</div>';
    }
    return html + '</li>';
  }
  // Zuletzt verwendeter Artikel bzw. Vorschlag aus dem Katalog: Tipp setzt ihn auf die Liste
  // removable: Eintrag aus „Zuletzt verwendet“, der Papierkorb entfernt ihn ganz aus der Liste
  function addRow(item, label, removable) {
    return '<li class="row recent' + (busy[item.name] ? ' busy' : '') + '" data-on="add" data-name="' + esc(item.name) + '" data-spec="' + esc(item.specification || '') + '">' +
      ico(item) + (label ? '<div class="main"><span class="l1">' + esc(label) + '</span></div>' : main(item)) + '<div class="side">' +
      (removable ? '<button class="btn danger" data-on="remove" data-name="' + esc(item.name) + '" title="' + esc(T('Remove')) + '">' + BR.icon('trash') + '</button>' : '') +
      '<span class="btn accent">' + BR.icon('plus') + '</span></div></li>';
  }

  // Einträge der Liste. Ohne Suchtext die gewählte Auswahl, mit Suchtext Treffer aus beiden Listen und dem Katalog.
  function entries(d, size) {
    const purchase = d.purchase || [];
    const recently = d.recently || [];
    const q = norm(query);
    if (q === '') {
      if (tab === 'purchase' || size === 'compact') {
        return purchase.length ? purchase.map(i => todoRow(i, d)).join('') : '<li class="empty">' + esc(T('All purchased')) + '</li>';
      }
      return recently.length ? BR.slice('recently', recently, 0).map(i => addRow(i, '', true)).join('') : '<li class="empty">' + esc(T('No entries')) + '</li>';
    }
    const known = {};
    let exact = false;
    let html = '';
    purchase.concat(recently).forEach(i => {
      known[norm(i.name)] = true;
    });
    const hit = i => norm(i.name).includes(q);
    purchase.filter(hit).forEach(i => {
      html += todoRow(i, d);
    });
    recently.filter(hit).forEach(i => {
      html += addRow(i, '', true);
    });
    exact = known[q] === true;
    let count = 0;
    for (const name of catalog) {
      const n = norm(name);
      if (!n.includes(q) || known[n]) continue;
      known[n] = true;
      if (n === q) exact = true;
      if (count++ < 30) html += addRow({ name: name });
    }
    // Kein Artikel heißt genau so: den getippten Text als neuen Artikel anbieten (wie die Eingabetaste)
    if (!exact) {
      html = addRow({ name: query.trim() }, T('Add "%s"').replace('%s', query.trim())) + html;
    }
    return html;
  }

  function searchField(placeholder) {
    // In 7 × 4 reicht die Breite nur für den kurzen Platzhalter
    return '<form class="search" data-form="add"><input type="search" data-keep="q" data-input="q" maxlength="100" enterkeyhint="send" autocomplete="off" value="' +
      esc(query) + '" placeholder="' + esc(T(placeholder)) + '"></form>';
  }
  function kpi(d) {
    const count = (d.purchase || []).length;
    return '<div class="kpi"><div class="big">' + count + '</div>' +
      (count === 0 ? '<div class="sub ok">' + esc(T('All purchased')) + '</div>' : '<div class="sub">' + esc(T(count === 1 ? 'Item' : 'Items')) + '</div>') + '</div>';
  }
  // Benachrichtigungen: Optionen und Farben aus der Darstellung der Variable, ohne Farbe die Rolle Info
  function notifyButtons(d) {
    if (!d.notify || !d.notify.length) return '';
    return '<div class="tools">' + d.notify.map(o => {
      const color = BR.color(o.color);
      return '<button class="tool tint' + (color ? '' : ' info') + '"' + (color ? ' style="--state:' + color + '"' : '') + ' data-act="Notify" data-value="' + BR.val(o.value) +
        '" data-confirm="' + esc(confirmText()) + '">' + esc(T(o.caption)) + '</button>';
    }).join('') + '</div>';
  }
  function stand(d) {
    const time = d.stamp ? new Date(d.stamp * 1000).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '–';
    return '<button class="tool stand" data-act="reloadList" title="' + esc(T('Reload List')) + '">↻ ' + esc(T('As of')) + ' ' + esc(time) + '</button>';
  }

  BR.render = (d, size) => {
    if (d !== lastData) {
      lastData = d;
      busy = {};
      if (open !== null && !(d.purchase || []).some(i => i.name === open)) open = null;
    }
    // Instanz nicht aktiv: nur der Grund
    if (d.state) {
      return '<div class="kpi"><div class="sub">' + esc(T(d.state)) + '</div></div>';
    }
    if (size === 'mini') {
      return kpi(d);
    }
    if (size === 'compact') {
      return '<div class="head">' + searchField('What do you want to buy?') + '</div><ul class="list">' + entries(d, size) + '</ul>';
    }
    const purchase = (d.purchase || []).length;
    const recently = (d.recently || []).length;
    const chip = (name, label, count) => '<button data-on="tab" data-tab="' + name + '"' + (tab === name ? ' class="on"' : '') + '>' + esc(T(label)) +
      '<span class="cnt">' + count + '</span></button>';
    return '<div class="cols"><div class="col side">' + kpi(d) + notifyButtons(d) + stand(d) + '</div>' +
      '<div class="col main"><div class="group grow"><div class="ghead"><div class="seg">' + chip('purchase', 'Purchase', purchase) + chip('recently', 'Last used', recently) + '</div>' +
      searchField(size === 'full' ? 'Search or add' : 'Search') + ((tab === 'recently' && norm(query) === '' && recently > 5) ? BR.limitSelect('recently', 0, recently) : '') + '</div>' +
      '<ul class="list two">' + entries(d, size) + '</ul></div></div></div>';
  };

  // Artikelbilder einsetzen; unbekannte bei der Instanz anfordern (jedes nur einmal)
  function applyIcons(root) {
    const missing = [];
    root.querySelectorAll('[data-icon]').forEach(el => {
      const key = el.dataset.icon;
      if (icons[key]) {
        el.style.setProperty('--img', 'url("' + icons[key] + '")');
        el.classList.add('pic');
        el.textContent = '';
      } else if (!requested[key]) {
        requested[key] = true;
        missing.push(key);
      }
    });
    for (let i = 0; i < missing.length; i += 20) {
      BR.act('TileIcons', JSON.stringify(missing.slice(i, i + 20)));
    }
  }
  BR.afterRender = root => {
    applyIcons(root);
    if (focusSpec) {
      focusSpec = false;
      const el = root.querySelector('[data-keep="spec"]');
      if (el) el.focus();
    }
  };
  BR.onMessage = msg => {
    if (msg.type === 'icons' && msg.icons) {
      Object.assign(icons, msg.icons);
      applyIcons(app);
    }
  };

  const find = name => ((BR.data.purchase || []).find(i => i.name === name) || { name: name, specification: '' });
  function clearQuery() {
    query = '';
    BR.save('query', '', true);
  }

  BR.handlers.tab = el => {
    tab = el.dataset.tab === 'recently' ? 'recently' : 'purchase';
    BR.save('tab', tab);
    BR.draw();
  };
  // Abhaken, mit Hinweis zum Rückgängigmachen (setzt den Artikel mit seiner Angabe wieder auf die Liste)
  BR.handlers.check = (el, e) => {
    const name = el.dataset.name;
    if (open === name || busy[name] || e.target.closest('.rowdetails')) return;
    const item = find(name);
    busy[name] = true;
    el.classList.add('busy');
    BR.act('purchased', json(name, item.specification));
    BR.notice(T('%s done').replace('%s', name), 'plain', T('Undo'), () => BR.act('addItem', json(name, item.specification)));
  };
  BR.handlers.add = el => {
    const name = el.dataset.name;
    if (busy[name]) return;
    busy[name] = true;
    BR.act('addItem', json(name, el.dataset.spec));
    if (query !== '') clearQuery();
    BR.draw();
  };
  BR.handlers.edit = el => {
    const name = el.dataset.name;
    if (open === name) {
      open = null;
    } else {
      open = name;
      draft = find(name).specification || '';
      draftName = name;
      focusSpec = true;
    }
    BR.draw();
  };
  BR.inputs.spec = el => {
    draft = el.value;
  };
  BR.inputs.name = el => {
    draftName = el.value;
  };
  // OK in der aufgeklappten Zeile: geänderter Name ersetzt den Artikel (mit der Angabe), sonst nur die Angabe ändern
  BR.forms.spec = () => {
    if (open === null) return;
    const item = find(open);
    const name = draftName.trim();
    if (name !== '' && name !== open) {
      busy[open] = true;
      BR.act('renameItem', JSON.stringify({ name: open, newName: name, specification: draft.trim() }));
    } else if ((item.specification || '') !== draft.trim()) {
      busy[open] = true;
      BR.act('editSpecification', json(open, draft.trim()));
    }
    open = null;
    BR.draw();
  };
  // Eintrag aus „Zuletzt verwendet“ ganz entfernen (nicht rückgängig zu machen, daher mit Sicherheitsabfrage)
  BR.handlers.remove = el => {
    const name = el.dataset.name;
    if (busy[name]) return;
    BR.confirm(T('Remove "%s" from the list?').replace('%s', name), () => {
      busy[name] = true;
      BR.act('removeItem', json(name, ''));
      BR.draw();
    });
  };
  // Suchen: nur die Liste neu aufbauen, das Eingabefeld bleibt stehen
  BR.inputs.q = el => {
    query = el.value;
    BR.save('query', query, true);
    const list = app.querySelector('ul.list');
    if (list) {
      list.innerHTML = entries(BR.data, BR.size);
      applyIcons(list);
    }
  };
  // Eingabetaste bzw. Senden-Taste: den getippten Text als Artikel hinzufügen
  BR.forms.add = form => {
    const input = form.querySelector('input');
    const name = input.value.trim();
    if (name === '') return;
    BR.act('addItem', json(name, ''));
    clearQuery();
    input.blur();
    BR.draw();
  };
})();
