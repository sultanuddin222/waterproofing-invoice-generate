<?php $active = $active ?? ''; ?>
</main>
<nav class="tabbar">
  <a href="index.php" class="<?= $active === 'history' ? 'on' : '' ?>">
    <svg viewBox="0 0 24 24"><path d="M4 5h16M4 12h16M4 19h10"/></svg><span>History</span></a>
  <a href="edit.php" class="new <?= $active === 'new' ? 'on' : '' ?>">
    <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg><span>New</span></a>
  <a href="services.php" class="<?= $active === 'services' ? 'on' : '' ?>">
    <svg viewBox="0 0 24 24"><path d="M4 6h10M4 12h16M4 18h12"/><circle cx="18" cy="6" r="2"/></svg><span>Services</span></a>
  <a href="settings.php" class="<?= in_array($active, ['settings', 'letterheads'], true) ? 'on' : '' ?>">
    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/></svg><span>More</span></a>
</nav>
<script src="assets/app.js?v=5"></script>
</body>
</html>
