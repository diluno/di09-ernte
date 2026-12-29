    :root {
      --ink: #141210; --ink-2: #5a554b; --ink-3: #7a7367;
      --border: #e3dccd; --border-strong: #c9c2b3; --red: #c8341f;
      --sans: 'Beausite', 'Helvetica Neue', Arial, sans-serif;
      --mono: 'Iosevka Aile', ui-monospace, Menlo, monospace;
    }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body {
      font-family: var(--sans);
      color: var(--ink);
      font-size: 10.5pt;
      line-height: 1.45;
      width: 210mm;
      -webkit-print-color-adjust: exact; print-color-adjust: exact;
    }
    @page { size: A4; margin: 0; }
    /* The inline script below lays the document out into explicit A4 pages so
       the running page line never collides with content and the payment slip
       sits flush at the bottom edge of the last page. */
    .sheet { display: flex; flex-direction: column; }
    .body { padding: 0 20mm 6mm; }
    .page { position: relative; height: 297mm; display: flex; flex-direction: column; overflow: hidden; break-after: page; page-break-after: always; }
    .page:last-child { break-after: auto; page-break-after: auto; }
    .page > .content { padding: 0 20mm; }
    .page + .page > .content { padding-top: 12mm; }
    .page > .qr { margin-top: auto; }
    .page-foot { position: absolute; left: 20mm; right: 20mm; bottom: 8mm; display: flex; justify-content: space-between; font-family: var(--mono); font-size: 7.5pt; color: var(--ink-3); letter-spacing: .04em; }
    @media screen {
      /* In-app preview: fit the 210mm sheet into the ~640px frame. */
      html { overflow-x: hidden; }
      body { zoom: 0.78; background: #ffffff; }
      .page + .page { border-top: 1px dashed #c9c2b3; }
    }
    /* Narrower frames (phones): step the zoom down so the amounts on the right stay visible. 210mm = 794px. */
    @for ($w = 618; $w >= 258; $w -= 20)
    @media screen and (max-width: {{ $w }}px) { body { zoom: {{ round(max($w - 19, 240) / 794, 3) }}; } }
    @endfor

    /* ── Header: logo is the one expressive element; everything else is set small. ── */
    .logo { padding: 12mm 0 0; height: 27mm; }
    .logo svg { display: block; height: 15mm; width: 100%; }
    .sender { font-family: var(--mono); font-size: 7.5pt; color: var(--ink-3); letter-spacing: .02em; height: 6mm; border-bottom: 1px solid var(--ink); }

    /* ── Window zone: 45mm from the page top, recipient left / meta right. ── */
    .window { display: grid; grid-template-columns: 90mm 1fr; gap: 10mm; padding: 8mm 0 4mm; min-height: 36mm; }
    .address { font-size: 10.5pt; line-height: 1.45; }
    .address .name { font-weight: 600; }
    .meta { font-family: var(--mono); font-size: 8.5pt; line-height: 1.7; color: var(--ink-3); display: grid; grid-template-columns: max-content 1fr; gap: 0 5mm; align-content: start; }
    .meta b { color: var(--ink); font-weight: 600; }
    .meta .kind { grid-column: 1 / -1; font-family: var(--sans); font-size: 8pt; letter-spacing: .14em; text-transform: uppercase; color: var(--ink-3); margin-bottom: 1.5mm; }
    .meta .is-red { color: var(--red); }

    /* ── Title ── */
    .doc h1 { font-size: 20pt; font-weight: 600; letter-spacing: -0.02em; line-height: 1.1; margin: 0 0 5mm; padding-bottom: 3mm; border-bottom: 1px solid var(--ink); }

    /* ── Lines ── */
    .doc table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
    .doc thead th { text-align: left; font-size: 7.5pt; letter-spacing: .12em; text-transform: uppercase; color: var(--ink-3); font-weight: 400; padding: 0 0 2.5mm; border-bottom: 1px solid var(--border); }
    .doc thead th.num, .doc tbody td.num { text-align: right; }
    .doc tbody td { padding: 2.5mm 0; border-bottom: 1px solid var(--border); vertical-align: top; }
    .doc tbody td.num { font-family: var(--mono); font-size: 9pt; color: var(--ink-3); white-space: nowrap; }
    .doc tbody td.amount { font-family: var(--mono); font-size: 10pt; color: var(--ink); }
    .doc tbody td.num, .doc tbody td.amount { padding-left: 4mm; }
