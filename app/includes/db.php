<?php
// ---------------------------------------------------------------
// EDIT THESE FOUR VALUES to match the database your host gave you.
// You'll find these in your hosting control panel (cPanel) under
// "MySQL Databases".
// ---------------------------------------------------------------
$DB_HOST = 'localhost';
$DB_NAME = 'voice_of_mshts';
$DB_USER = 'your_db_username';
$DB_PASS = 'your_db_password';
// ---------------------------------------------------------------

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die('Could not connect to the database. Please check includes/db.php has the correct details. (' . $e->getMessage() . ')');
}
