<?php $active = $active ?? ''; ?>
</main>
<nav class="tabbar">
  <a href="index.php" class="<?= $active === 'history' ? 'on' : '' ?>">
    <svg viewBox="0 0 24 24"><path d="M4 5h16M4 12h16M4 19h10"/></svg><span>History</span></a>
  <a href="edit.php" class="new <?= $active === 'new' ? 'on' : '' ?>">
    <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg><span>New</span></a>
  <a href="customers.php" class="<?= $active === 'customers' ? 'on' : '' ?>">
    <svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18.5 14.8c1.7.8 2.8 2.5 3.2 5.2"/></svg><span>Customers</span></a>
  <a href="settings.php" class="<?= in_array($active, ['settings', 'letterheads', 'services'], true) ? 'on' : '' ?>">
    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/></svg><span>More</span></a>
</nav>
<script src="assets/app.js?v=6"></script>
</body>
</html>
