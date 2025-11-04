<?php
session_start();
include __DIR__ . '/db.php';

$role = $_SESSION['role'] ?? '';

if ($role === 'admin') {
    $result = $conn->query("SELECT COUNT(*) as unread_count FROM messages WHERE recipient='admin' AND is_read=0");
    $row = $result->fetch_assoc();
    echo $row['unread_count'];
}
?>
