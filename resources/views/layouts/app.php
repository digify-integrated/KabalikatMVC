<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $title ?? config('app.name', 'App') }}</title>
</head>
<body>
  <header>
    <h1>{{ config('app.name', 'App') }}</h1>
    <hr>
  </header>

  <main>
    @yield('content')
  </main>

  <footer>
    <hr>
    <small>ENV: {{ config('app.env', 'local') }}</small>
  </footer>
</body>
</html>
