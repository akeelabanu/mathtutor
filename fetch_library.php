<?php
include 'db_connection.php';

$grade = $_GET['grade'] ?? '';
$libraryItems = [];

if ($grade) {
    $stmt = $conn->prepare("SELECT * FROM library WHERE grade=? ORDER BY id DESC");
    $stmt->bind_param("s", $grade);
    $stmt->execute();
    $result = $stmt->get_result();
    while($row = $result->fetch_assoc()) {
        $libraryItems[] = $row;
    }
    $stmt->close();
}

header('Content-Type: application/json');
echo json_encode($libraryItems);
?>
