{{--
  Shared document sheet for invoices ("Rechnung") and estimates ("Offerte").

  Geometry is in millimetres so the printed sheet matches Swiss letter
  conventions: sender line and recipient block sit in the C5 window zone
  (20mm from the left, 45mm from the top), the payment part fills the bottom
  105mm of a short invoice. Chrome renders the same HTML for the in-app
  preview (scaled to fit the sheet frame) and for the PDF.

  $doc      Invoice|Estimate
  $kind     'invoice'|'estimate'
  $profile  BusinessProfile
  $qrBillHtml  string|null  (invoices only)
--}}
@php
  $isInvoice = $kind === 'invoice';
  $label = __($isInvoice ? 'documents.invoice' : 'documents.estimate');

  $chf = fn ($rappen) => number_format($rappen / 100, 2, '.', '’');
  $rateLabel = fn ($rate) => rtrim(rtrim(number_format((float) $rate, 2), '0'), '.');
  // Hours are stored to two decimals. One decimal is the house style, but a quarter hour
  // must not print as "0.3" next to an amount computed from 0.25.
  $hours = fn ($h) => number_format((float) $h, round((float) $h, 1) == round((float) $h, 2) ? 1 : 2, '.', '’');
  $date = fn ($d) => $d?->format('d.m.Y') ?? '';

  $client = $doc->client;

  $untilLabel = __($isInvoice ? 'documents.due' : 'documents.valid_until');
  $until = $isInvoice ? $doc->due_on : $doc->valid_until;
  $termsDays = ($isInvoice && $doc->issued_on && $doc->due_on) ? (int) $doc->issued_on->diffInDays($doc->due_on) : null;

  $showPeriod = $isInvoice && $doc->period_start && $doc->period_end && ! $doc->period_start->isSameDay($doc->period_end);
  $anyExempt = $doc->lines->contains(fn ($l) => (bool) ($l->vat_exempt ?? false));

  $senderLine = implode(' · ', array_filter([
      $profile->name, $profile->address_line_1, trim(($profile->postal_code ?? '').' '.($profile->city ?? '')),
  ]));

  // ── Estimates only: structured scope (sections, titled lines, shared rate). ──
  // Lines without a section form one unnamed group, so estimates written
  // before sections existed render as a single plain list.
  $groups = $isInvoice ? [] : \App\Support\EstimateScope::groups($doc);
  $hasSections = ! $isInvoice && \App\Support\EstimateScope::hasNamedSections($groups);
  $uniformRate = $isInvoice ? null : \App\Support\EstimateScope::uniformRateRappen($doc);
  $showRateColumn = $isInvoice || ($uniformRate === null && $doc->lines->isNotEmpty());
  $detailCols = $showRateColumn ? 4 : 3;
  // Whole francs as "15’600.–", otherwise "5’127.30".
  $money = fn ($rappen) => $rappen % 100 === 0
      ? number_format(intdiv((int) $rappen, 100), 0, '.', '’').'.–'
      : number_format($rappen / 100, 2, '.', '’');
  // Totals block: invoices keep "1’234.00"; estimates match the rest of the sheet.
  $sum = fn ($rappen) => $isInvoice ? $chf($rappen) : $money($rappen);
  $effort = fn ($h) => rtrim(rtrim(number_format((float) $h, 2, '.', '’'), '0'), '.').' h';
  $assumptions = $isInvoice ? [] : array_values(array_filter((array) ($doc->assumptions ?? []), fn ($a) => filled($a)));
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
  <meta charset="utf-8">
  <title>{{ $label }} {{ $doc->number }}</title>
  @include('partials.pdf-fonts')
  <style>
    @include('partials.sheet-styles')
    .line-desc p { margin: 0; }
    .line-desc p + p { margin-top: 1.5mm; }
    .line-desc ul, .line-desc ol { margin: 1mm 0 0; padding-left: 5mm; }
    .line-desc li { margin-bottom: .5mm; }
    .exempt-mark { color: var(--ink-3); }
    .exempt-note { font-size: 8pt; color: var(--ink-3); margin-top: 2mm; }

    /* ── Totals ── */
    .totals { margin: 5mm 0 0 auto; width: 80mm; display: grid; grid-template-columns: 1fr max-content; gap: 1.5mm 6mm; font-family: var(--mono); font-size: 9pt; font-variant-numeric: tabular-nums; break-inside: avoid; page-break-inside: avoid; }
    .totals .l { color: var(--ink-3); }
    .totals .v { text-align: right; color: var(--ink); }
    .totals .grand-l, .totals .grand { border-top: 1px solid var(--ink); padding-top: 2mm; margin-top: 1mm; color: var(--ink); font-weight: 600; }
    .totals .grand { font-size: 12pt; }

    @include('partials.sheet-markdown-styles')
    .foot { margin-top: 5mm; padding-top: 3mm; border-top: 1px solid var(--border); font-size: 8.5pt; color: var(--ink-3); display: flex; justify-content: space-between; gap: 6mm; }
    .foot b { color: var(--ink); font-weight: 600; }

    /* ── Estimates: compact header, summary, package overview, sectioned scope. ── */
    .is-estimate .logo { padding-top: 10mm; height: 23mm; }
    .is-estimate .logo svg { height: 13mm; }
    .is-estimate .window { min-height: 30mm; padding-bottom: 8mm; }
    .is-estimate h1 { margin-bottom: 0; padding-bottom: 4mm; }

    .summary { display: grid; grid-template-columns: repeat(3, 1fr); border-bottom: 1px solid var(--border); margin: 8mm 0 8mm; }
    .summary .kpi { padding: 1mm 4mm 4mm; text-align: right; }
    .summary .kpi:first-child { padding-left: 0; }
    .summary .kpi:last-child { padding-right: 0; }
    .summary .kpi + .kpi { border-left: 1px solid var(--border); }
    .summary .kpi:first-child { text-align: left; }
    .summary .kpi span { display: block; font-size: 7.5pt; letter-spacing: .12em; text-transform: uppercase; color: var(--ink-3); margin-bottom: 2mm; }
    .summary .kpi b { font-family: var(--mono); font-size: 13pt; font-weight: 600; font-variant-numeric: tabular-nums; }
    .summary .kpi.grand b { font-size: 15pt; }

    .caption { font-size: 7.5pt; letter-spacing: .12em; text-transform: uppercase; color: var(--ink-3); margin: 0 0 2mm; font-weight: 400; }
    .doc table.overview { margin-bottom: 2mm; }
    .doc table.overview thead th, .doc table.detail thead th { padding-bottom: 3mm; }
    .doc table.overview tbody tr:first-child td { padding-top: 2.5mm; }
    .doc table.overview td { padding: 1.6mm 0; }
    .overview .ov-label { font-weight: 600; }
    .overview .ov-title { color: var(--ink-2); margin-left: 2mm; }
    .rate-note { font-family: var(--mono); font-size: 8.5pt; color: var(--ink-3); margin: 0 0 7mm; text-align: right; }
    .rate-note b { color: var(--ink); font-weight: 600; }
    .scope-h { margin: 0 0 4mm; font-size: 8pt; color: var(--ink-2); }
    .overview + .scope-h { margin-top: 9mm; }
    .rate-note + .scope-h { margin-top: 2mm; }
    .doc tbody tr.sec-total + tr.sec-head td { border-top: 0; }

    .doc tbody tr.sec-head td { background: #f3efe6; border-bottom: 1px solid var(--border-strong); border-top: 1px solid var(--border-strong); padding: 3mm 3mm; }
    .doc tbody tr.sec-head + tr td { padding-top: 3.5mm; }
    .sec-label { font-weight: 600; }
    .sec-title { color: var(--ink-2); }
    .sec-label + .sec-title::before { content: ' — '; }
    .sec-cont { display: none; color: var(--ink-3); font-size: 8.5pt; }
    tr.sec-head.is-cont .sec-cont { display: inline; }
    .doc tbody tr.item td { padding: 2.5mm 0; }
    .item-title { font-weight: 600; line-height: 1.3; }
    .item-desc { color: var(--ink-2); font-size: 9.5pt; line-height: 1.35; margin-top: .8mm; }
    .item-desc p { margin: 0; }
    .item-desc p + p { margin-top: 1mm; }
    .item-desc ul, .item-desc ol { margin: .5mm 0 0; padding-left: 5mm; }
    .doc tbody tr.sec-total td { padding: 2.5mm 0 7mm; border-bottom: 1px solid var(--ink); font-size: 9pt; }
    .doc tbody tr.sec-total td.sec-total-l { color: var(--ink-3); font-size: 8pt; letter-spacing: .08em; text-transform: uppercase; }
    .doc tbody tr.sec-total td.amount { font-weight: 600; }
    .is-estimate .doc tbody tr.item td.amount { font-weight: 500; }

    .assumptions { margin-top: 9mm; font-size: 9.5pt; line-height: 1.4; }
    .assumptions h3 { font-size: 10.5pt; font-weight: 600; margin: 0 0 3mm; padding-bottom: 2.5mm; border-bottom: 1px solid var(--border); }
    .assumption { position: relative; padding-left: 4.5mm; margin-bottom: 1.4mm; color: var(--ink-2); }
    .assumption::before { content: '–'; position: absolute; left: 0; color: var(--ink-3); }

    /* ── Payment part: full 210mm width, kept whole, pushed to the sheet bottom. ── */
    /* separator (5mm) + payment part (105mm) = 110mm; no extra margin so a short
       invoice still fits the 287mm sheet with the slip at the bottom edge. */
    .qr { break-inside: avoid; page-break-inside: avoid; flex: 0 0 auto; }
    .qr .qr-bill { margin: 0 auto; }
  </style>
</head>
<body>
<div @class(["sheet", "is-estimate" => ! $isInvoice])>
  <div class="body doc">
    <div class="logo">{!! \App\Support\GenerativeLogo::inlineSvg(crc32((string) $doc->number), color: '#141210') !!}</div>
    <div class="sender">{{ $senderLine }}</div>

    <div class="window">
      <div class="address">
        <div class="name">{{ $client->name }}</div>
        @if ($client->address_line_1)<div>{{ $client->address_line_1 }}</div>@endif
        @if ($client->address_line_2)<div>{{ $client->address_line_2 }}</div>@endif
        <div>{{ trim(($client->postal_code ?? '').' '.($client->city ?? '')) }}</div>
      </div>
      <div class="meta">
        <span class="kind">{{ $label }}</span>
        <span>{{ __('documents.number') }}</span><b>{{ $doc->number }}</b>
        @if ($doc->issued_on)<span>{{ __('documents.date') }}</span><b>{{ $date($doc->issued_on) }}</b>@endif
        @if ($until)<span>{{ $untilLabel }}</span><b @class(['is-red' => $isInvoice && $doc->overdue])>{{ $date($until) }}</b>@endif
        @if ($doc->project)<span>{{ __('documents.project') }}</span><span>{{ $doc->project->name }}</span>@endif
        @if ($showPeriod)<span>{{ __('documents.period') }}</span><span>{{ $doc->period_start->format($doc->period_start->year === $doc->period_end->year ? 'd.m.' : 'd.m.Y') }} – {{ $doc->period_end->format('d.m.Y') }}</span>@endif
        @if ($profile->uid)<span>{{ __('documents.uid') }}</span><span>{{ $profile->uid }}</span>@endif
      </div>
    </div>

    <h1>{{ $doc->title ?: $label.' '.$doc->number }}</h1>

    @if ($isInvoice)
    <table>
      <thead>
        <tr>
          <th>{{ __('documents.item') }}</th>
          <th class="num" style="width: 16mm">{{ __('documents.hours_short') }}</th>
          <th class="num" style="width: 20mm">{{ __('documents.rate') }}</th>
          <th class="num" style="width: 26mm">CHF</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($doc->lines as $line)
          <tr>
            <td class="line-desc">{!! \App\Support\Markdown::toHtml($line->description) !!}</td>
            <td class="num">{{ $hours($line->hours) }}</td>
            <td class="num">{{ $chf($line->rate_rappen) }}</td>
            <td class="num amount">{{ $chf($line->amount_rappen) }}@if ($line->vat_exempt ?? false)<span class="exempt-mark">*</span>@endif</td>
          </tr>
        @endforeach
      </tbody>
    </table>
    @else
      <div class="summary">
        <div class="kpi"><span>{{ __('documents.effort') }}</span><b>{{ $effort(\App\Support\EstimateScope::totalHours($doc)) }}</b></div>
        <div class="kpi"><span>{{ __('documents.excl_vat') }}</span><b>CHF {{ $money($doc->subtotal_rappen) }}</b></div>
        <div class="kpi grand"><span>{{ __('documents.incl_vat') }}</span><b>CHF {{ $money($doc->total_rappen) }}</b></div>
      </div>

      @if ($hasSections)
        <table class="overview" data-glue>
          <thead>
            <tr>
              <th>{{ __('documents.overview') }}</th>
              <th class="num" style="width: 22mm">{{ __('documents.effort') }}</th>
              <th class="num" style="width: 30mm">{{ __('documents.amount') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($groups as $g)
              <tr>
                <td>
                  @if ($g['section']?->label)<span class="ov-label">{{ $g['section']->label }}</span>@endif
                  @if ($g['section']?->title)<span @class(['ov-title' => (bool) $g['section']?->label, 'ov-label' => ! $g['section']?->label])>{{ $g['section']->title }}</span>@endif
                  @if (! $g['heading'])<span class="ov-label">{{ __('documents.other_items') }}</span>@endif
                </td>
                <td class="num">{{ $effort($g['hours']) }}</td>
                <td class="num amount">CHF {{ $money($g['amount_rappen']) }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
      @if ($uniformRate !== null)
        <div class="rate-note">{{ __('documents.hourly_rate') }}: <b>CHF {{ $money($uniformRate) }}</b></div>
      @endif

      @if ($hasSections)<h2 class="caption scope-h" data-glue>{{ __('documents.items_in_detail') }}</h2>@endif
      <table class="detail">
        <thead>
          <tr>
            <th>{{ __('documents.item') }}</th>
            <th class="num" style="width: 20mm">{{ __('documents.effort') }}</th>
            @if ($showRateColumn)<th class="num" style="width: 20mm">{{ __('documents.rate') }}</th>@endif
            <th class="num" style="width: 28mm">{{ __('documents.amount') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($groups as $k => $g)
            @if ($g['heading'])
              <tr class="sec-head" data-section="{{ $k }}" data-glue>
                <td colspan="{{ $detailCols }}">
                  @if ($g['section']->label)<span class="sec-label">{{ $g['section']->label }}</span>@endif
                  @if ($g['section']->title)<span @class(['sec-title' => (bool) $g['section']->label, 'sec-label' => ! $g['section']->label])>{{ $g['section']->title }}</span>@endif
                  <span class="sec-cont">{{ __('documents.continued') }}</span>
                </td>
              </tr>
            @endif
            @foreach ($g['lines'] as $line)
              <tr class="item" data-section="{{ $k }}" @if ($g['heading'] && $loop->last) data-glue @endif>
                <td class="line-desc">
                  @if (filled($line->title))
                    <div class="item-title">{{ $line->title }}</div>
                    @if (filled($line->description))<div class="item-desc">{!! \App\Support\Markdown::toHtml($line->description) !!}</div>@endif
                  @else
                    {!! \App\Support\Markdown::toHtml($line->description) !!}
                  @endif
                </td>
                <td class="num">{{ $effort($line->hours) }}</td>
                @if ($showRateColumn)<td class="num">{{ $money($line->rate_rappen) }}</td>@endif
                <td class="num amount">{{ $money($line->amount_rappen) }}</td>
              </tr>
            @endforeach
            @if ($g['heading'])
              <tr class="sec-total" data-section="{{ $k }}">
                <td class="sec-total-l">{{ __('documents.total') }} {{ $g['section']->label ?: $g['section']->title }}</td>
                <td class="num">{{ $effort($g['hours']) }}</td>
                @if ($showRateColumn)<td></td>@endif
                <td class="num amount">{{ $money($g['amount_rappen']) }}</td>
              </tr>
            @endif
          @endforeach
        </tbody>
      </table>
    @endif
    @if ($anyExempt)<div class="exempt-note">{{ __('documents.vat_exempt_note') }}</div>@endif

    <div class="totals">
      <span class="l">{{ __($isInvoice ? 'documents.subtotal' : 'documents.total_excl_vat') }}</span><span class="v">{{ $sum($doc->subtotal_rappen) }}</span>
      <span class="l">{{ __('documents.vat') }} {{ $rateLabel($doc->vat_rate) }}%</span><span class="v">{{ $sum($doc->vat_rappen) }}</span>
      @if ($doc->rounding_rappen != 0)
        <span class="l">{{ __('documents.rounding') }}</span><span class="v">{{ $sum($doc->rounding_rappen) }}</span>
      @endif
      <span class="grand-l">{{ __($isInvoice ? 'documents.total_chf' : 'documents.total_incl_vat') }}</span><span class="v grand">{{ $sum($doc->total_rappen) }}</span>
    </div>

    @if ($assumptions)
      <div class="assumptions" data-split>
        <h3 data-glue>{{ __('documents.assumptions') }}</h3>
        @foreach ($assumptions as $assumption)
          <div class="assumption">{{ $assumption }}</div>
        @endforeach
      </div>
    @endif

    @if ($doc->notes)
      <div class="notes" data-split data-chapters>{!! \App\Support\Markdown::toHtml($doc->notes) !!}</div>
    @endif

    <div class="foot">
      <span>
        @if ($isInvoice)
          @if ($doc->due_on){{ __('documents.payable_by') }} <b>{{ $date($doc->due_on) }}</b>@if ($termsDays !== null) ({{ __('documents.days', ['days' => $termsDays]) }})@endif.@else {{ __('documents.payable_within_30') }}@endif
        @else
          @if ($doc->valid_until){{ __('documents.estimate_valid_until') }} <b>{{ $date($doc->valid_until) }}</b>.@endif
        @endif
      </span>
      <span>{{ implode(' · ', array_filter([$profile->name, $profile->email])) }}</span>
    </div>
  </div>

  @if ($isInvoice && $qrBillHtml)
    <div class="qr">{!! $qrBillHtml !!}</div>
  @endif
</div>
@include('partials.sheet-paginate', ['footLabel' => $label.' '.$doc->number])
</body>
</html>
