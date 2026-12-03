<script>
  // Paginate into explicit 297mm pages (see .page). Runs once fonts are in,
  // before Chrome prints.
  //
  // The body is flattened into atoms in document order: the header block,
  // each table row, each child of a [data-split] container, and every other
  // block. Heights come from the gap to the next atom, so margins are counted.
  // [data-glue] ties an atom to the next one (a section head to its first
  // item, a section's last item to its subtotal). Rows sharing
  // [data-section] form a section that moves to a fresh page as a whole when
  // it fits there and little room is left; otherwise it splits and the next
  // page repeats the column header and the section head marked "Fortsetzung".
  // Tables inside a [data-split] container split the same way (header
  // repeated), lists item by item. A [data-pagebreak] child forces a new page; a [data-cover]
  // block fills page 1 on its own and gets no page foot.
  document.fonts.ready.then(function () {
    var sheet = document.querySelector('.sheet'), body = document.querySelector('.body'), qr = document.querySelector('.qr');
    function rect(el) { return el.getBoundingClientRect(); }
    // BAND: the page foot sits 8mm from the bottom; content stops 15mm up, ~3mm clear of it.
    var mm = rect(body).width / 210, PAGE = 297 * mm, BAND = 15 * mm, TOP = 12 * mm, AVAIL = PAGE - BAND;
    var label = @json($footLabel), pageWord = @json(__('documents.page'));

    // Lock every table's column widths to the ones chosen for the whole table.
    // A page's copy holds only some of the rows; with automatic layout its
    // columns would be re-sized to those rows, the text would wrap differently
    // and rows would no longer match the heights measured below (too tall:
    // the page runs into the foot; too short: half-empty pages).
    // Markdown tables (inside a [data-split] container) are balanced first; see balanced().
    [].slice.call(body.querySelectorAll('table')).forEach(function (t) {
      var cells = t.tHead && t.tHead.rows[0] ? [].slice.call(t.tHead.rows[0].cells) : [];
      if (!cells.length) return;
      var widths = (t.closest('[data-split]') && balanced(t, cells)) || cells.map(function (c) { return rect(c).width; });
      cells.forEach(function (c, i) { c.style.width = widths[i] + 'px'; });
      t.style.tableLayout = 'fixed';
    });

    // Column widths for a markdown table. Automatic layout gives nearly all the
    // room to the column with the longest text and squeezes the others into
    // narrow stacks. Instead: a column whose content fits on one line within an
    // equal share keeps that width; the remaining columns split what is left
    // equally (never below their longest word). Returns null when every column
    // fits on one line anyway, so automatic layout stays.
    function balanced(t, cells) {
      var W = rect(t).width, saved = t.getAttribute('style') || '';
      var measure = function (width) {
        t.style.tableLayout = 'auto'; t.style.width = width;
        var w = cells.map(function (c) { return rect(c).width; });
        t.setAttribute('style', saved);
        return w;
      };
      var all = [].slice.call(t.querySelectorAll('th, td'));
      all.forEach(function (c) { c.style.whiteSpace = 'nowrap'; });
      var natural = measure('max-content');
      all.forEach(function (c) { c.style.whiteSpace = ''; });
      var least = measure('min-content');
      if (natural.reduce(function (a, b) { return a + b; }, 0) <= W) return null;

      var widths = cells.map(function () { return null; }), left = W, open = cells.length, changed = true;
      while (changed && open) {
        changed = false;
        var share = left / open;
        for (var i = 0; i < cells.length; i++) {
          if (widths[i] !== null) continue;
          var w = natural[i] <= share ? natural[i] : (least[i] > share ? least[i] : null);
          if (w !== null) { widths[i] = w; left -= w; open--; changed = true; }
        }
      }
      var rest = open ? left / open : 0;
      return widths.map(function (w) { return w === null ? rest : w; });
    }

    var head = [body.querySelector('.logo'), body.querySelector('.sender'), body.querySelector('.window'), body.querySelector('h1')];
    var atoms = [];
    [].slice.call(body.children).forEach(function (el) {
      if (el.hasAttribute('data-cover')) { atoms.push({ el: el, kind: 'cover', top: rect(el).top }); return; }
      if (head.indexOf(el) >= 0) { atoms.push({ el: el, kind: 'head', top: rect(el).top }); return; }
      if (el.tagName === 'TABLE' && el.tBodies[0] && el.tBodies[0].rows.length) {
        var tableTop = rect(el).top;
        [].slice.call(el.tBodies[0].rows).forEach(function (r, i) {
          atoms.push({ el: r, kind: 'row', parent: el, glue: r.hasAttribute('data-glue'), section: r.getAttribute('data-section'), top: rect(r).top, startTop: i === 0 ? tableTop : null });
        });
        el.theadH = rect(el.tBodies[0].rows[0]).top - tableTop;
        if (el.hasAttribute('data-glue')) atoms[atoms.length - 1].glue = true;
        return;
      }
      if (el.hasAttribute('data-split') && el.children.length) {
        var boxTop = rect(el).top;
        [].slice.call(el.children).forEach(function (c, i) {
          if (c.hasAttribute('data-pagebreak')) { atoms.push({ el: c, kind: 'break', top: rect(c).top, startTop: i === 0 ? boxTop : null }); return; }
          // A table inside the container splits row by row, like a top-level one;
          // its rows are placed into a table copy inside a container copy.
          if (c.tagName === 'TABLE' && c.tBodies[0] && c.tBodies[0].rows.length) {
            var innerTop = rect(c).top;
            [].slice.call(c.tBodies[0].rows).forEach(function (r, j) {
              atoms.push({ el: r, kind: 'row', parent: c, container: el, glue: false, section: null, top: rect(r).top, startTop: j === 0 ? (i === 0 ? boxTop : innerTop) : null });
            });
            c.theadH = rect(c.tBodies[0].rows[0]).top - innerTop;
            return;
          }
          // A list splits item by item (a list copy per page, numbering continued).
          if ((c.tagName === 'UL' || c.tagName === 'OL') && c.children.length > 1) {
            var listTop = rect(c).top;
            [].slice.call(c.children).forEach(function (li, j) {
              atoms.push({ el: li, kind: 'item', parent: c, container: el, index: j, glue: false, top: rect(li).top, startTop: j === 0 ? (i === 0 ? boxTop : listTop) : null });
            });
            return;
          }
          // Headings, a lead-in paragraph ending in ':' and a short bold label
          // ("**Operations**", "**Targets** (to be confirmed)") never end a page.
          var boldLabel = c.tagName === 'P' && c.firstChild && c.firstChild.nodeName === 'STRONG' && c.textContent.trim().length <= 80;
          var lead = /^H[1-6]$/.test(c.tagName) || boldLabel || (c.tagName === 'P' && /:\s*$/.test(c.textContent));
          atoms.push({ el: c, kind: 'child', parent: el, glue: lead || c.hasAttribute('data-glue'), chapter: el.hasAttribute('data-chapters') && /^H[12]$/.test(c.tagName), top: rect(c).top, startTop: i === 0 ? boxTop : null });
        });
        return;
      }
      atoms.push({ el: el, kind: 'block', glue: el.hasAttribute('data-glue'), top: rect(el).top });
    });
    var bodyBottom = rect(body).bottom;
    atoms.forEach(function (a, i) {
      var n = atoms[i + 1];
      a.h = (n ? (n.startTop !== null && n.startTop !== undefined ? n.startTop : n.top) : bodyBottom) - a.top;
    });

    // Units: the whole header is one; glued atoms merge with their successor.
    var units = [], u = null;
    atoms.forEach(function (a) {
      // A page break or the cover is always a unit of its own.
      if (a.kind === 'break' || a.kind === 'cover') { if (u) { units.push(u); u = null; } units.push({ atoms: [a], h: 0, section: null }); return; }
      if (!u) u = { atoms: [], h: 0, section: null };
      u.atoms.push(a); u.h += a.h;
      if (u.section === null && a.section !== null && a.section !== undefined) u.section = a.section;
      var nextIsHead = a.kind === 'head' && atoms[atoms.indexOf(a) + 1] && atoms[atoms.indexOf(a) + 1].kind === 'head';
      if (!a.glue && !nextIsHead) { units.push(u); u = null; }
    });
    if (u) units.push(u);

    var sections = {};
    units.forEach(function (unit, i) {
      if (unit.section === null) return;
      var s = sections[unit.section] || (sections[unit.section] = { first: i, h: 0, head: null });
      s.h += unit.h;
      unit.atoms.forEach(function (a) { if (a.el.classList && a.el.classList.contains('sec-head')) s.head = a; });
    });

    var pages = [], cur = null, y = 0, pageStart = 0, openParent = null, openBox = null, openContainer = null, openContainerBox = null;
    function newPage() {
      cur = document.createElement('div'); cur.className = 'page';
      cur.content = document.createElement('div'); cur.content.className = 'content doc';
      cur.appendChild(cur.content); pages.push(cur);
      y = pageStart = pages.length > 1 ? TOP : 0; openParent = null; openBox = null; openContainer = null; openContainerBox = null;
    }
    function firstContainerAtom(unit) {
      for (var i = 0; i < unit.atoms.length; i++) if (unit.atoms[i].parent) return unit.atoms[i];
      return null;
    }
    // Extra height the unit costs on the current page: a repeated column
    // header when its table is not open here, plus a continuation head.
    function extra(unit, index) {
      var a = unit.atoms[0], cost = 0;
      if (a.kind === 'row' && openParent !== a.parent) {
        cost += a.parent.theadH;
        var s = unit.section !== null ? sections[unit.section] : null;
        if (s && s.first !== index && s.head) cost += s.head.h;
      }
      return cost + nestedHeads(unit);
    }
    // Column headers of tables that start after the unit's first atom (e.g. the
    // estimate's "Leistungen im Detail" caption or a markdown heading glued to
    // the first row). Their height is in no atom, so without this the page
    // overruns into the page foot by the header's height.
    function nestedHeads(unit) {
      var cost = 0;
      for (var i = 1; i < unit.atoms.length; i++) {
        var a = unit.atoms[i];
        if (a.kind === 'row' && a.parent !== unit.atoms[i - 1].parent && a.parent !== openParent) cost += a.parent.theadH;
      }
      return cost;
    }
    // The split container copy on the current page (reused by its children and
    // by tables nested in it, so they keep the container's styles).
    function containerBox(c) {
      if (openContainer !== c) {
        openContainerBox = c.cloneNode(false);
        cur.content.appendChild(openContainerBox); openContainer = c;
      }
      return openContainerBox;
    }
    // Start a shallow copy of a table / split container on the current page.
    function open(parent, kind, container, atom) {
      if (openParent === parent) return;
      if (kind === 'child') { openBox = containerBox(parent); openParent = parent; return; }
      openBox = parent.cloneNode(false);
      // A numbered list continued on a new page keeps counting.
      if (kind === 'item' && parent.tagName === 'OL') openBox.start = (parent.start || 1) + atom.index;
      if (kind === 'row') {
        openBox.appendChild(parent.tHead.cloneNode(true));
        openBox.appendChild(document.createElement('tbody'));
      }
      (container ? containerBox(container) : cur.content).appendChild(openBox);
      if (!container) { openContainer = null; openContainerBox = null; }
      openParent = parent;
    }
    function place(a) {
      if (!a.parent) { cur.content.appendChild(a.el); openParent = null; openBox = null; openContainer = null; openContainerBox = null; return; }
      open(a.parent, a.kind, a.container, a);
      (a.kind === 'row' ? openBox.tBodies[0] : openBox).appendChild(a.el);
    }

    newPage();
    units.forEach(function (unit, index) {
      var first = unit.atoms[0];
      // \newpage: start a fresh page unless this one is still empty; the marker itself is dropped.
      if (first.kind === 'break') { if (y > pageStart) newPage(); return; }
      // The cover fills page 1 on its own.
      if (first.kind === 'cover') { cur.content.appendChild(first.el); cur.cover = true; newPage(); return; }
      var s = unit.section !== null ? sections[unit.section] : null;
      if (s && s.first === index && y > pageStart) {
        var fresh = AVAIL - TOP;
        var roomLeft = AVAIL - y - extra(unit, index);
        if (s.h > roomLeft && s.h + (unit.atoms[0].parent ? unit.atoms[0].parent.theadH || 0 : 0) <= fresh && roomLeft < fresh / 3) newPage();
      }
      if (y > pageStart && (unit.atoms[0].chapter || y + unit.h + extra(unit, index) > AVAIL)) newPage();

      var a0 = unit.atoms[0];
      if (a0.kind === 'row' && openParent !== a0.parent) {
        y += a0.parent.theadH;
        if (s && s.first !== index && s.head) {
          open(a0.parent, 'row');
          var cont = s.head.el.cloneNode(true); cont.classList.add('is-cont');
          openBox.tBodies[0].appendChild(cont); y += s.head.h;
        }
      }
      y += nestedHeads(unit);
      unit.atoms.forEach(function (a) { place(a); });
      y += unit.h;
    });

    if (qr) {
      if (y + qr.offsetHeight > PAGE) newPage();
      cur.appendChild(qr); cur.slip = true;
    }
    pages.forEach(function (p, i) {
      if (p.slip || p.cover) return;
      var f = document.createElement('div'); f.className = 'page-foot';
      // textContent, not innerHTML: the label can be a user-written title.
      var l = document.createElement('span'); l.textContent = label;
      var n = document.createElement('span'); n.textContent = pageWord + ' ' + (i + 1) + ' / ' + pages.length;
      f.appendChild(l); f.appendChild(n);
      p.appendChild(f);
    });
    body.remove();
    pages.forEach(function (p) { sheet.appendChild(p); });
  });
</script>
