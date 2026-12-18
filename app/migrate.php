<?php
// ---------------------------------------------------------------
// Keeps the database up to date when the app is upgraded.
// Safe to run on every request: it only adds what is missing.
// (You never need to edit this file.)
// ---------------------------------------------------------------
if (!isset($pdo)) return;

// Older installs won't have the expenses table yet, so create it if missing.
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS expenses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        expense_date DATE NOT NULL,
        category VARCHAR(60) NOT NULL,
        description VARCHAR(255) NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (PDOException $e) {
    // If the host blocks this, run the CREATE TABLE in setup.sql by hand.
}

// Membership status (added later): make sure older installs get the new columns and table.
try {
    $memberCols = $pdo->query("SHOW COLUMNS FROM members")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('dues_start', $memberCols, true)) {
        $pdo->exec("ALTER TABLE members ADD COLUMN dues_start DATE NOT NULL DEFAULT '2023-01-01'");
    }
    if (!in_array('reviewed_on', $memberCols, true)) {
        $pdo->exec("ALTER TABLE members ADD COLUMN reviewed_on DATE NULL");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS member_pauses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        member_id INT NOT NULL,
        from_month DATE NOT NULL,
        to_month DATE NULL,
        reason VARCHAR(255) NOT NULL DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY pause_member (member_id)
    )");
} catch (PDOException $e) {
    // If the host blocks this, run upgrade.sql by hand in phpMyAdmin.
}
