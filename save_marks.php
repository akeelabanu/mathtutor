<?php
include 'db_connection.php';
session_start();

if ($_SESSION['role'] != 'admin') {
    die("Unauthorized Access");
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $student_id = $_POST['student_id'];
    $term = $_POST['term'];
    $marks = $_POST['marks'];
    $added_by = $_SESSION['username'];

    $sql = "INSERT INTO student_marks (student_id, term, marks, added_by) 
            VALUES ('$student_id', '$term', '$marks', '$added_by')";
    if ($conn->query($sql) === TRUE) {
        echo "Marks Added Successfully!";
    } else {
        echo "Error: " . $conn->error;
    }
}
?>
