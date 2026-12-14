<!doctype html>
<html lang="{{ $snapshot['locale'] }}">
<head>
    <meta charset="utf-8">
    <title>{{ $snapshot['title'] }}</title>
    <style>
        @page { margin: 18mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; line-height: 1.4; color: #202b33; }
        h1 { font-size: 24pt; line-height: 1.15; margin: 0 0 8pt; word-wrap: break-word; }
        h2 { font-size: 12pt; margin: 0 0 8pt; word-wrap: break-word; }
        header { border-bottom: 2pt solid #286577; padding-bottom: 12pt; margin-bottom: 18pt; }
        p { white-space: pre-wrap; word-wrap: break-word; margin: 0 0 8pt; }
        .entry { margin-bottom: 14pt; page-break-inside: avoid; }
        .portfolio .entry { border: 1pt solid #d5dce0; padding: 12pt; }
        table { width: 100%; table-layout: fixed; border-collapse: collapse; }
        td { vertical-align: top; word-wrap: break-word; }
        .heading { width: 25%; background: #f0f3f4; padding: 10pt; }
        .wording { width: 75%; padding: 10pt; }
        .context, .media { font-size: 8pt; color: #52616b; }
        a { color: #20566a; }
    </style>
</head>
<body class="{{ $snapshot['presentation']['template'] }}">
    <header><h1>{{ $snapshot['displayName'] ?? $snapshot['title'] }}</h1>
        @isset($snapshot['displayName'])<p>{{ $snapshot['title'] }}</p>@endisset
        @isset($snapshot['contactMethod'])<p>{{ $snapshot['contactMethod'] }}</p>@endisset
        <p class="context">{{ $snapshot['locale'] === 'de' ? 'Deutsch' : 'English' }} · {{ isset($snapshot['publicationId']) ? 'Publication' : 'Private draft' }} {{ $snapshot['version'] }}</p>
    </header>
    @foreach ($snapshot['entries'] as $entry)
        @php($section = collect($snapshot['presentation']['sections'])->firstWhere('entryId', $entry['id']))
        <div class="entry">
            @if ($snapshot['presentation']['template'] === 'sidebar')
                <table><tr><td class="heading"><h2>{{ $section['heading'] ?? '' }}</h2></td><td class="wording"><p>{{ $entry['text'] }}</p></td></tr></table>
            @else
                @if (!empty($section['heading']))<h2>{{ $section['heading'] }}</h2>@endif
                <p>{{ $entry['text'] }}</p>
            @endif
            @if ($section && (count($section['artifactIds']) + count($section['youtubeIds']) > 0))
                <p class="media">{{ count($section['artifactIds']) }} supporting file(s) · {{ count($section['youtubeIds']) }} video link(s).
                    <a href="{{ url('/shared/view') }}">View media in the protected web resume</a> — open the original sharing link and enter its password if access is required.</p>
            @endif
        </div>
    @endforeach
</body>
</html>
