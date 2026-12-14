@if (isset($snapshot['presentation']))
    @include('pdf.presentation', ['snapshot' => $snapshot])
@else
<!doctype html>
<html lang="{{ $snapshot['locale'] }}">
<head>
    <meta charset="utf-8">
    <title>{{ $snapshot['title'] }}</title>
    <style>
        @page { margin: 20mm 18mm 22mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 11pt; line-height: 1.45; color: #17212b; }
        h1 { font-size: 22pt; line-height: 1.2; margin: 0 0 10pt; word-wrap: break-word; }
        h2 { font-size: 14pt; word-wrap: break-word; }
        .context { font-size: 9pt; color: #4a5560; margin-bottom: 24pt; }
        .entry { white-space: pre-wrap; word-wrap: break-word; margin: 0 0 14pt; }
    </style>
</head>
<body>
    <h1>{{ $snapshot['displayName'] }}</h1>
    <p class="entry">{{ $snapshot['contactMethod'] }}</p>
    <h2>{{ $snapshot['title'] }}</h2>
    <p class="context">{{ $snapshot['locale'] === 'de' ? 'Deutsch · Veröffentlichung' : 'English · Publication' }} {{ $snapshot['version'] }}</p>
    @foreach ($snapshot['entries'] as $entry)
        <div class="entry">{{ $entry['text'] }}</div>
    @endforeach
</body>
</html>
@endif
