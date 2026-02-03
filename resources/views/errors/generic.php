<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Error</title>
</head>
<body>
  <h1><?= e((string) ($status ?? 500)) ?></h1>
  <p>Sorry, something went wrong.</p>
</body>
</html>
