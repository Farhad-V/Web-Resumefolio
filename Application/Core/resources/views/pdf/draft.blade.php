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
        .context { font-size: 9pt; color: #4a5560; margin-bottom: 24pt; }
        .entry { white-space: pre-wrap; word-wrap: break-word; margin: 0 0 14pt; }
    </style>
</head>
<body>
    <h1>{{ $snapshot['title'] }}</h1>
    <p class="context">Private draft preview · {{ $snapshot['locale'] === 'de' ? 'Deutsch' : 'English' }} · Version {{ $snapshot['version'] }}</p>
    @forelse ($snapshot['entries'] as $entry)
        <div class="entry">{{ $entry['text'] }}</div>
    @empty
        <p>{{ $snapshot['locale'] === 'de' ? 'Dieser gespeicherte Entwurf enthält noch keine Einträge.' : 'This saved draft has no entries yet.' }}</p>
    @endforelse
</body>
</html>
@endif
