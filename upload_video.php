<?php
session_start();
include 'db_connection.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['video_file'])) {
    $title = $_POST['title'];
    $fileName = $_FILES['video_file']['name'];
    $tmpName = $_FILES['video_file']['tmp_name'];
    $targetDir = "uploads/videos/";
    $targetFile = $targetDir . basename($fileName);

    if (move_uploaded_file($tmpName, $targetFile)) {
        $stmt = $conn->prepare("INSERT INTO videos (title, filename, uploaded_at) VALUES (?, ?, NOW())");
        $stmt->bind_param("ss", $title, $fileName);
        $stmt->execute();
        $stmt->close();
        header("Location: dashboard.php?upload_success=1");
        exit;
    } else {
        echo "Error uploading file.";
    }
}
?>
