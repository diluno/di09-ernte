{{--
  Free-form document sheet: a markdown body in the invoice/estimate sheet
  design (shared styles and pagination in partials/sheet-*).

  Without a cover, page 1 carries the letterhead: logo, sender line, window
  zone (recipient, optional) and the title. With a cover, page 1 is the cover
  and the body starts on page 2 under a compact header.

  $doc      Document (may be unsaved: the editor previews form state)
  $profile  BusinessProfile
--}}
@php
  $label = __('documents.document');
  $client = $doc->client;
  $project = $doc->project;
  $date = $doc->dated_on?->format('d.m.Y') ?? '';
  $senderLine = implode(' · ', array_filter([
      $profile->name, $profile->address_line_1, trim(($profile->postal_code ?? '').' '.($profile->city ?? '')),
  ]));
  $logo = \App\Support\GenerativeLogo::inlineSvg(crc32('doc-'.($doc->id ?? $doc->title)), color: '#141210');
  $hasBody = trim((string) $doc->body) !== '';
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
  <meta charset="utf-8">
  <title>{{ $doc->title }}</title>
  @include('partials.pdf-fonts')
  <style>
    @include('partials.sheet-styles')
    @include('partials.sheet-markdown-styles')

    /* ── Document body ── */
    .notes { margin-top: 2mm; }
    /* Chapters and sections follow running text here (in estimate notes a
       chapter starts a page), so they get clear room above and sit closer to
       what they introduce. Not at the top of the body or of a page. */
    .notes > h1, .notes > h2 { margin: 11mm 0 4mm; }
    .notes > h3 { margin: 8mm 0 3mm; }
    .notes > :first-child { margin-top: 0; }
    .notes > h1 + h2, .notes > h2 + h3, .notes > h3 + h4 { margin-top: 0; }
    .notes blockquote { margin: 0 0 3mm; padding-left: 4mm; border-left: 2px solid var(--border-strong); color: var(--ink-2); }
    .notes blockquote p:last-child { margin-bottom: 0; }
    .notes code { font-family: var(--mono); font-size: 9pt; }
    .notes em { font-style: italic; }

    /* ── With a cover: compact header above the body pages ── */
    .has-cover .logo { padding-top: 10mm; height: 21mm; }
    .has-cover .logo svg { height: 9mm; }
    .has-cover .sender { margin-bottom: 8mm; }

    /* ── Cover: fills page 1 ── */
    .cover { height: 297mm; display: flex; flex-direction: column; padding: 16mm 0 14mm; }
    .cover-logo svg { display: block; height: 22mm; width: 100%; }
    .cover-kind { margin-top: auto; font-size: 8pt; letter-spacing: .14em; text-transform: uppercase; color: var(--ink-3); margin-bottom: 5mm; }
    .cover-title { font-size: 34pt; font-weight: 600; letter-spacing: -0.025em; line-height: 1.05; }
    .cover-sub { font-size: 15pt; line-height: 1.25; color: var(--ink-2); margin-top: 4mm; letter-spacing: -0.01em; }
    .cover-meta { margin-top: 16mm; padding-top: 4mm; border-top: 1px solid var(--ink); display: grid; grid-template-columns: max-content 1fr; gap: 1.2mm 8mm; font-family: var(--mono); font-size: 8.5pt; line-height: 1.6; color: var(--ink-3); }
    .cover-meta b { color: var(--ink); font-weight: 600; }
    .cover-sender { margin-top: 10mm; font-family: var(--mono); font-size: 7.5pt; color: var(--ink-3); letter-spacing: .02em; }
  </style>
</head>
<body>
<div @class(['sheet', 'has-cover' => $doc->cover])>
  <div class="body doc">
    @if ($doc->cover)
      <section class="cover" data-cover>
        <div class="cover-logo">{!! $logo !!}</div>
        <div class="cover-kind">{{ $label }}</div>
        <div class="cover-title">{{ $doc->title }}</div>
        @if (filled($doc->subtitle))<div class="cover-sub">{{ $doc->subtitle }}</div>@endif
        <div class="cover-meta">
          @if ($client)<span>{{ __('documents.client') }}</span><b>{{ $client->name }}</b>@endif
          @if ($project)<span>{{ __('documents.project') }}</span><b>{{ $project->name }}</b>@endif
          <span>{{ __('documents.date') }}</span><b>{{ $date }}</b>
        </div>
        <div class="cover-sender">{{ $senderLine }}</div>
      </section>
      <div class="logo">{!! $logo !!}</div>
      <div class="sender">{{ $senderLine }}</div>
    @else
      <div class="logo">{!! $logo !!}</div>
      <div class="sender">{{ $senderLine }}</div>

      <div class="window">
        <div class="address">
          @if ($doc->show_address && $client)
            <div class="name">{{ $client->name }}</div>
            @if ($client->address_line_1)<div>{{ $client->address_line_1 }}</div>@endif
            @if ($client->address_line_2)<div>{{ $client->address_line_2 }}</div>@endif
            <div>{{ trim(($client->postal_code ?? '').' '.($client->city ?? '')) }}</div>
          @endif
        </div>
        <div class="meta">
          <span class="kind">{{ $label }}</span>
          <span>{{ __('documents.date') }}</span><b>{{ $date }}</b>
          @if ($project)<span>{{ __('documents.project') }}</span><span>{{ $project->name }}</span>@endif
          @if ($profile->uid)<span>{{ __('documents.uid') }}</span><span>{{ $profile->uid }}</span>@endif
        </div>
      </div>

      <h1>{{ $doc->title }}</h1>
    @endif

    @if ($hasBody)
      <div class="notes" data-split>{!! \App\Support\DocumentBody::toHtml($doc->body) !!}</div>
    @endif
  </div>
</div>
@include('partials.sheet-paginate', ['footLabel' => $doc->title])
</body>
</html>
