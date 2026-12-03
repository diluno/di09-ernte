    /* ── Notes / foot ── */
    /* Notes are markdown: # / ## a chapter, ### a section, #### a subsection;
       headings stay with what follows. Where the container carries
       [data-chapters] (invoice/estimate notes) a chapter starts a new page. */
    .notes { margin-top: 8mm; font-size: 10pt; line-height: 1.5; }
    .notes p { margin: 0 0 2.5mm; }
    .notes strong { font-weight: 600; }
    .notes a, .line-desc a, .item-desc a, table td a { color: inherit; text-decoration: underline; text-decoration-color: var(--border-strong); text-underline-offset: .6mm; }
    .notes ul, .notes ol { margin: 0 0 3mm; padding-left: 0; }
    .notes ol { padding-left: 5mm; }
    .notes ul { list-style: none; }
    .notes ul li { position: relative; padding-left: 4.5mm; }
    .notes ul li::before { content: '–'; position: absolute; left: 0; color: var(--ink-3); }
    .notes li { margin-bottom: .8mm; }
    .notes hr { border: none; border-top: 1px solid var(--border); margin: 6mm 0; }
    .notes h1, .notes h2 { font-size: 15pt; font-weight: 600; letter-spacing: -0.015em; line-height: 1.15; margin: 0 0 6mm; padding-bottom: 3mm; border-bottom: 1px solid var(--ink); }
    .notes h3 { font-size: 10.5pt; font-weight: 600; margin: 8mm 0 3mm; padding-bottom: 2mm; border-bottom: 1px solid var(--border); }
    .notes h4, .notes h5, .notes h6 { font-size: 10pt; font-weight: 600; margin: 5mm 0 1.5mm; }
    .notes h2 + h3 { margin-top: 0; }
    .notes h3 + h4 { margin-top: 0; }
    .notes table { margin: 1mm 0 4mm; font-size: 9.5pt; }
    .notes thead th { padding: 0 0 2mm; }
    .notes tbody td { padding: 1.6mm 4mm 1.6mm 0; }
    .notes tbody td:first-child { color: var(--ink-2); }
    .notes th[align="right"], .notes td[align="right"] { text-align: right; padding-right: 0; font-family: var(--mono); font-size: 9pt; font-variant-numeric: tabular-nums; }
    .notes th[align="right"] { font-family: var(--sans); font-size: 7.5pt; }
    .notes th[align="right"]:not(:last-child), .notes td[align="right"]:not(:last-child) { padding-right: 4mm; }
