<?php
if (!isset($active_nav)) $active_nav = '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>The Voice of MSHTS — Old Students Association</title>
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<div class="shell">
  <aside class="sidebar">
    <div class="sidebar-head">
      <img src="images/vom-logo.png" alt="Voice of MSHTS" class="mark-logo">
      <h2>The Voice of MSHTS</h2>
      <div class="sub">Old Students Assoc.</div>
      <div class="motto">One Team! One Dream!</div>
    </div>
    <nav class="navlist">
      <a href="dashboard.php" class="<?= $active_nav === 'dashboard' ? 'active' : '' ?>"><span class="dot"></span>Dashboard</a>
      <a href="members.php" class="<?= $active_nav === 'members' ? 'active' : '' ?>"><span class="dot"></span>Members</a>
      <a href="ledger.php" class="<?= $active_nav === 'ledger' ? 'active' : '' ?>"><span class="dot"></span>Dues Ledger</a>
      <a href="inactive.php" class="<?= $active_nav === 'inactive' ? 'active' : '' ?>"><span class="dot"></span>Inactive Members</a>
      <a href="expenses.php" class="<?= $active_nav === 'expenses' ? 'active' : '' ?>"><span class="dot"></span>Expenses</a>
      <a href="settings.php" class="<?= $active_nav === 'settings' ? 'active' : '' ?>"><span class="dot"></span>Settings</a>
    </nav>
    <div class="sidebar-foot">
      <div class="who"><?= htmlspecialchars(current_admin_name()) ?></div>
      <div class="role">Administrator</div>
      <a href="logout.php" class="logout-btn">Log Out</a>
    </div>
  </aside>
  <main>
    <?php $flashErr = !empty($_SESSION['flash_error']); $flash = pop_flash(); unset($_SESSION['flash_error']); if ($flash): ?>
      <div class="flash<?= $flashErr ? ' error' : '' ?>"><?= htmlspecialchars($flash) ?></div>
    <?php endif; ?>
