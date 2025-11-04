<?php
include __DIR__ . '/db.php';

$grade = $_GET['grade'] ?? '';

if ($grade) {
    $stmt = $conn->prepare("SELECT * FROM library WHERE grade=? ORDER BY uploaded_on DESC");
    $stmt->bind_param("s", $grade);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        echo "<table border='1' cellpadding='8' cellspacing='0'>
                <tr><th>Title</th><th>Grade</th><th>Date</th><th>Action</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>
                    <td>{$row['title']}</td>
                    <td>{$row['grade']}</td>
                    <td>{$row['uploaded_on']}</td>
                    <td><a href='uploads/{$row['filename']}' target='_blank'>View</a></td>
                  </tr>";
        }
        echo "</table>";
    } else {
        echo "<p>No PDFs available for $grade</p>";
    }
}
?>
