<?php
session_start();
include 'db_connection.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['video_id'])) {
    $video_id = intval($_POST['video_id']);

    // Get filename first
    $stmt = $conn->prepare("SELECT filename FROM videos WHERE id=?");
    $stmt->bind_param("i", $video_id);
    $stmt->execute();
    $stmt->bind_result($filename);
    $stmt->fetch();
    $stmt->close();

    // Delete from database
    $stmt = $conn->prepare("DELETE FROM videos WHERE id=?");
    $stmt->bind_param("i", $video_id);
    $stmt->execute();
    $stmt->close();

    // Delete actual file
    $file_path = "uploads/videos/" . $filename;
    if (file_exists($file_path)) {
        unlink($file_path);
    }

    header("Location: dashboard.php?deleted=1");
    exit;
}
?>
