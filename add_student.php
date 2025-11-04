<?php
session_start();
include 'db_connection.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = $_POST['name'];
    $grade = $_POST['grade'];
    $branch = $_POST['branch'];

    $stmt = $conn->prepare("INSERT INTO students (name, grade, branch) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $name, $grade, $branch);
    $stmt->execute();
    $stmt->close();

    header("Location: dashboard.php?added=1");
    exit;
}
?>
