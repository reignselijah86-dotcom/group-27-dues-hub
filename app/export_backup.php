<?php
require 'includes/db.php';
require 'includes/auth.php';
require_login();

$data = [
    'exported_at' => date('c'),
    'members' => $pdo->query("SELECT * FROM members")->fetchAll(),
    'payments' => $pdo->query("SELECT * FROM payments")->fetchAll(),
    'expenses' => $pdo->query("SELECT * FROM expenses")->fetchAll(),
    'member_pauses' => $pdo->query("SELECT * FROM member_pauses")->fetchAll(),
];

header('Content-Type: application/json');
header('Content-Disposition: attachment; filename="voice-of-mshts-backup-' . date('Y-m-d') . '.json"');
echo json_encode($data, JSON_PRETTY_PRINT);
