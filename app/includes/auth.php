<?php
session_start();

function require_login() {
    if (empty($_SESSION['admin_id'])) {
        header('Location: login.php');
        exit;
    }
}

function current_admin_name() {
    return $_SESSION['admin_name'] ?? 'Administrator';
}

function toast_flash($msg, $isError = false) {
    $_SESSION['flash'] = $msg;
    $_SESSION['flash_error'] = $isError ? 1 : 0;
}

function pop_flash() {
    if (!empty($_SESSION['flash'])) {
        $msg = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $msg;
    }
    return null;
}

// ---------------------------------------------------------------
// Dues: GH₵5 a month for 2023–2025, GH₵10 a month from 2026 onward.
// ---------------------------------------------------------------
function dues_for_year($year) {
    return ((int)$year) <= 2025 ? 5 : 10;
}
// The same rule as an SQL expression, for totals (uses the pay_year column).
const DUES_SQL = 'CASE WHEN pay_year <= 2025 THEN 5 ELSE 10 END';

// ---------------------------------------------------------------
// Passwords are never stored. password_hash() with bcrypt adds a unique
// random salt to every password and stores salt + hash together, so two
// identical passwords never produce the same stored value.
// ---------------------------------------------------------------
const PW_OPTIONS = ['cost' => 12];

function hash_password($plain) {
    return password_hash($plain, PASSWORD_BCRYPT, PW_OPTIONS);
}

function check_password_and_upgrade($pdo, $adminRow, $plain) {
    if (empty($adminRow['password']) || !password_verify($plain, $adminRow['password'])) {
        return false;
    }
    // If the hashing settings were strengthened since this hash was made, refresh it.
    if (password_needs_rehash($adminRow['password'], PASSWORD_BCRYPT, PW_OPTIONS)) {
        $pdo->prepare("UPDATE admin_users SET password = ? WHERE id = ?")
            ->execute([hash_password($plain), $adminRow['id']]);
    }
    return true;
}

// ---------------------------------------------------------------
// Money, totals and reports shared by several pages.
// ---------------------------------------------------------------
function money($n) {
    $n = (float)$n;
    $decimals = (abs($n - round($n)) < 0.005) ? 0 : 2;
    return 'GH₵' . number_format($n, $decimals);
}

function total_collected($pdo) {
    return (float)$pdo->query("SELECT COALESCE(SUM(" . DUES_SQL . "), 0) s FROM payments")->fetch()['s'];
}

function total_expenses($pdo) {
    return (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) s FROM expenses")->fetch()['s'];
}

const MONTH_NAMES = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

// ---------------------------------------------------------------
// CSRF protection for actions that change membership status.
// ---------------------------------------------------------------
function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field() {
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token()) . '">';
}
function csrf_ok() {
    return !empty($_POST['csrf']) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
}

// Bring the database up to date after an upgrade (needs $pdo from includes/db.php).
if (isset($pdo)) {
    require_once __DIR__ . '/migrate.php';
}
