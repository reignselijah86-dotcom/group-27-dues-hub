<?php
require 'includes/db.php';
require 'includes/auth.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

$stmt = $pdo->query("SELECT * FROM admin_users WHERE username = 'admin' LIMIT 1");
$admin = $stmt->fetch();

$error = '';
$first_run = $admin && empty($admin['password']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = trim($_POST['password'] ?? '');

    if (!$admin) {
        $error = 'Admin account not found. Please re-run setup.sql.';
    } elseif ($first_run) {
        if (strlen($pass) < 4) {
            $error = 'Please use at least 4 characters.';
        } else {
            $hash = hash_password($pass);
            $upd = $pdo->prepare("UPDATE admin_users SET password = ? WHERE id = ?");
            $upd->execute([$hash, $admin['id']]);
            session_regenerate_id(true);
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_name'] = $admin['fullname'];
            header('Location: dashboard.php');
            exit;
        }
    } else {
        if (check_password_and_upgrade($pdo, $admin, $pass)) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_name'] = $admin['fullname'];
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Incorrect password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign In — The Voice of MSHTS</title>
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <img src="images/vom-logo.png" alt="Voice of MSHTS" class="crest-logo">
    <h1>The Voice of MSHTS</h1>
    <div class="tagline">Old Students Association</div>
    <div class="motto">One Team! One Dream!</div>
    <p class="sub">Dues &amp; membership register. Monthly dues: <strong>GH₵5</strong> (2023–2025) · <strong>GH₵10</strong> (2026 onward).</p>
    <div class="admin-name">Administrator: <?= htmlspecialchars($admin['fullname'] ?? 'Elijah Ayine-lebna') ?></div>
    <form method="post">
      <div class="field">
        <label><?= $first_run ? 'Create a Password' : 'Password' ?></label>
        <input type="password" name="password" placeholder="<?= $first_run ? 'Set a password for this account' : 'Enter password' ?>" autofocus required>
      </div>
      <button type="submit" class="btn-primary"><?= $first_run ? 'Set Password &amp; Sign In' : 'Sign In' ?></button>
    </form>
    <?php if ($error): ?><div class="login-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($first_run): ?>
      <div class="login-note">First time here — choose a password to secure the admin account.</div>
    <?php endif; ?>
    <p style="margin-top:18px;"><a href="index.php" style="font-size:12px; color:var(--ink-soft);">&larr; Back to home</a></p>
  </div>
</div>
</body>
</html>
