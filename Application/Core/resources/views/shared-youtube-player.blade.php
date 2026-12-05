<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $link['name'] }}</title></head>
<body style="margin:0;height:100vh;overflow:hidden">
<iframe title="YouTube video: {{ $link['name'] }}" src="{{ $link['embedUrl'] }}" style="display:block;width:100%;height:100%;border:0" sandbox="allow-scripts allow-same-origin allow-presentation" allow="encrypted-media; fullscreen; picture-in-picture" allowfullscreen referrerpolicy="strict-origin"></iframe>
</body>
</html>
