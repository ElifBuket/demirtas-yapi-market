<!doctype html>
<html lang="tr" data-tema="acik">
<head>
<meta charset="utf-8">
<meta name="color-scheme" content="light">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($baslik) ?> · Demirtaş Yapı Market</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700&family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="<?= e(url('/assets/app.css') . '?v=20261220') ?>">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 64 64%27%3E%3Crect width=%2764%27 height=%2764%27 rx=%2714%27 fill=%27%23f2b705%27/%3E%3Cpath d=%27M14 50V26l18-12 18 12v24M26 50V36h12v14%27 fill=%27none%27 stroke=%27%230f1b2d%27 stroke-width=%275%27 stroke-linecap=%27round%27 stroke-linejoin=%27round%27/%3E%3C/svg%3E">
<meta name="theme-color" content="#0f1b2d">
<script src="<?= e(url('/assets/app.js') . '?v=20261220') ?>"></script>
</head>
<body class="bos">
<?= $content ?>
</body>
</html>
