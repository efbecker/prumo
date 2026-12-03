<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title><?= e(($title ?? '') !== '' ? $title . ' · ' . $brand['platform_name'] : $brand['platform_name']) ?></title>
<link rel="icon" href="<?= e($brand['favicon_url']) ?>" type="<?= e($brand['favicon_type']) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
