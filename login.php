<?php
require __DIR__ . '/inc/bootstrap.php';

$setup = !is_setup_done();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $pass = (string) ($_POST['password'] ?? '');
    if ($setup) {
        $confirm = (string) ($_POST['confirm'] ?? '');
        if (strlen($pass) < 6) {
            $error = 'Use at least 6 characters.';
        } elseif ($pass !== $confirm) {
            $error = 'The two passwords do not match.';
        } else {
            set_setting('password_hash', password_hash($pass, PASSWORD_DEFAULT));
            if (trim((string) ($_POST['app_name'] ?? '')) !== '') {
                set_setting('app_name', trim((string) $_POST['app_name']));
            }
            session_regenerate_id(true);
            $_SESSION['uid'] = 1;
            flash('All set. Create your first quotation.');
            redirect('edit.php');
        }
    } else {
        $_SESSION['tries'] = ($_SESSION['tries'] ?? 0) + 1;
        if ($_SESSION['tries'] > 8) {
            sleep(2);
        }
        if (password_verify($pass, (string) setting('password_hash'))) {
            session_regenerate_id(true);
            $_SESSION['uid'] = 1;
            $_SESSION['tries'] = 0;
            $next = (string) ($_GET['next'] ?? '');
            redirect($next !== '' && preg_match('~^/[^/]~', $next) ? $next : 'index.php');
        }
        $error = 'Wrong password.';
    }
}
?><!DOCTYPE html>
<html lang="en"<?= in_app() ? ' class="in-app"' : '' ?>><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0f4c81">
<title><?= $setup ? 'Set up' : 'Sign in' ?> · <?= h(app_name()) ?></title>
<link rel="manifest" href="manifest.php">
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/app.css?v=8">
</head>
<body class="auth">
<form method="post" class="card auth-card">
  <?= csrf_field() ?>
  <img src="assets/icon.svg" alt="" class="auth-logo">
  <h1><?= $setup ? 'Welcome' : h(app_name()) ?></h1>
  <?php if ($setup): ?>
    <p class="muted">Choose a password to protect your quotations. You'll use it to sign in on your phone and computer.</p>
    <label>App name<input name="app_name" value="Quotation Maker"></label>
    <label>Password<input type="password" name="password" required minlength="6" autocomplete="new-password"></label>
    <label>Confirm password<input type="password" name="confirm" required minlength="6" autocomplete="new-password"></label>
  <?php else: ?>
    <label>Password<input type="password" name="password" required autofocus autocomplete="current-password"></label>
  <?php endif; ?>
  <?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
  <button class="btn primary block"><?= $setup ? 'Save and start' : 'Sign in' ?></button>
</form>
</body></html>
