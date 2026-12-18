<?php
/** @var string $pageTitle */
/** @var string $active */
$pageTitle = $pageTitle ?? app_name();
$active = $active ?? '';
$f = flash();
$v = '8';
?><!DOCTYPE html>
<html lang="en"<?= in_app() ? ' class="in-app"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0f4c81">
<meta name="csrf" content="<?= h(csrf_token()) ?>">
<title><?= h($pageTitle) ?> · <?= h(app_name()) ?></title>
<link rel="manifest" href="manifest.php">
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="assets/icon-192.png">
<link rel="stylesheet" href="assets/app.css?v=<?= $v ?>">
</head>
<body>
<header class="topbar">
  <a class="brand" href="index.php"><img src="assets/icon.svg" alt=""> <span><?= h(app_name()) ?></span></a>
  <nav class="topnav">
    <a href="index.php" class="<?= $active === 'history' ? 'on' : '' ?>">History</a>
    <a href="customers.php" class="<?= $active === 'customers' ? 'on' : '' ?>">Customers</a>
    <a href="edit.php" class="<?= $active === 'new' ? 'on' : '' ?>">New</a>
    <a href="services.php" class="<?= $active === 'services' ? 'on' : '' ?>">Services</a>
    <a href="letterheads.php" class="<?= $active === 'letterheads' ? 'on' : '' ?>">Letterheads</a>
    <a href="settings.php" class="<?= $active === 'settings' ? 'on' : '' ?>">Settings</a>
  </nav>
</header>
<main class="wrap">
<?php if ($f): ?><div class="flash <?= h($f['type']) ?>"><?= h($f['msg']) ?></div><?php endif; ?>
