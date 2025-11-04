<?php
// --- 1. SESSION MANAGEMENT (Fixed) ---
// This ensures session_start() is called ONLY once, resolving the PHP Notices.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. ERROR REPORTING 
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// 3. DATABASE CONNECTION (Consolidated to one place)
$servername = "localhost";
$db_username = "root";
$db_password = "";
$database = "tuition_system"; 

$conn = new mysqli($servername, $db_username, $db_password, $database);
if ($conn->connect_error) {
    die("DB Connection Failed: " . $conn->connect_error);
}

// 4. AUTHENTICATION CHECK
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit;
}

// Set user variables
$username = $_SESSION['user'];
$role = $_SESSION['role'] ?? 'guest'; 
$branch = $_SESSION['branch'] ?? 'Default Branch'; 


// ----------------------------------------------------
// --- DASHBOARD DATA CALCULATION (Fixing Blank Charts) ---
// ----------------------------------------------------

// 5. Assignment Data (for "Assignments Completed" card)
$totalAssignmentsResult = $conn->query("SELECT COUNT(id) AS total_count FROM assignments");
$totalAssignments = $totalAssignmentsResult->fetch_assoc()['total_count'] ?? 0;
$completedAssignments = (int)($totalAssignments * 0.7); 
$remainingAssignments = $totalAssignments - $completedAssignments;
$assignmentChartData = json_encode([
    'completed' => $completedAssignments,
    'remaining' => $remainingAssignments
]);


// --- 6. AGGREGATED CHART DATA FETCHING (ALL BRANCHES/TYPES) ---

// Define default data structures
$defaultAchievement = ['High Achievers' => 60, 'Medium Achievers' => 30, 'Low Achievers' => 10];
$defaultProgress = [
    'Medium Low' => 5, 'January' => 10, 'February' => 15, 'March' => 20, 'April' => 25, 
    'May' => 30, 'June' => 35, 'July' => 40, 'August' => 45, 'September' => 50, 
    'October' => 55, 'November' => 60, 'December' => 65
];

$allChartData = [
    'all' => [
        'achievement' => $defaultAchievement, 
        'progress' => $defaultProgress,
    ],
    'Colombo' => [ 'achievement' => $defaultAchievement, 'progress' => $defaultProgress ],
    'Kegalle' => [ 'achievement' => $defaultAchievement, 'progress' => $defaultProgress ],
    'Kaluthara' => [ 'achievement' => $defaultAchievement, 'progress' => $defaultProgress ],
    'Default Branch' => [ 'achievement' => $defaultAchievement, 'progress' => $defaultProgress ]
];

// Fetch ALL custom branch data from DB
// Note: Achievement data is stored in DB with labels 'high', 'medium', 'low'
$branch_query = "SELECT branch_name, data_type, label, value FROM branch_data ORDER BY branch_name, data_type, id ASC";
$result = $conn->query($branch_query);

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $branch = $row['branch_name'];
        $type = $row['data_type'];
        $label = $row['label'];
        $value = (int)$row['value'];

        if (!isset($allChartData[$branch])) {
             $allChartData[$branch] = ['achievement' => $defaultAchievement, 'progress' => $defaultProgress];
        }

        // Overwrite default data with real database data
        if ($type === 'achievement') {
            // Map the simple DB label to the complex JS display label
            $labelMap = ['high' => 'High Achievers', 'medium' => 'Medium Achievers', 'low' => 'Low Achievers'];
            $mappedLabel = $labelMap[$label] ?? $label;
            $allChartData[$branch]['achievement'][$mappedLabel] = $value;
        } elseif ($type === 'progress') {
            $allChartData[$branch]['progress'][$label] = $value;
        }
    }
}

// Convert PHP array to JSON for JavaScript
$allChartDataJson = json_encode($allChartData);

// Variables needed for the Admin Form HTML (Progress data only for pre-filling)
$defaultProgressValues = array_values($defaultProgress);
$initialProgressBranch = 'Colombo'; 
// Use the data just fetched for pre-filling the progress form
$progressValuesArray = array_values($allChartData[$initialProgressBranch]['progress'] ?? $defaultProgress);


// ----------------------------------------------------
// --- OTHER PHP LOGIC AND FUNCTIONS ---
// ----------------------------------------------------

// Fetch Assignments (used for Assignments view)
$assignments_data = $conn->query("SELECT * FROM assignments ORDER BY uploaded_at DESC");

// Fetch Results (used for Results view)
$results_data = $conn->query("SELECT * FROM results ORDER BY id DESC");


// --- 7. ADMIN FILE UPLOAD (Assignment Upload) ---
if (isset($_POST['upload'])) {
    $title = $_POST['title'];
    $file = $_FILES['assignment'];

    if ($role === 'admin' && $file['error'] == 0) {
        $targetDir = "uploads/";
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }
        $filePath = $targetDir . basename($file["name"]);

        $check = $conn->prepare("SELECT id FROM assignments WHERE file_path = ?");
        $check->bind_param("s", $filePath);
        $check->execute();
        $check->store_result();

        if ($check->num_rows == 0) {
            if (move_uploaded_file($file["tmp_name"], $filePath)) {
                $stmt = $conn->prepare("INSERT INTO assignments (title, file_path) VALUES (?, ?)");
                $stmt->bind_param("ss", $title, $filePath);
                $stmt->execute();
                $_SESSION['message'] = "<p style='color:green'>Assignment Uploaded Successfully!</p>"; 
            } else {
                $_SESSION['message'] = "<p style='color:red'>Failed to upload file.</p>";
            }
        } else {
            $_SESSION['message'] = "<p style='color:orange'>This file is already uploaded!</p>";
        }
        header("Location: dashboard.php?view=assignments");
        exit;
    }
}

// --- 8. DELETE ASSIGNMENT (Admin only) ---
if (isset($_GET['delete']) && $role == 'admin') {
    $delete_id = intval($_GET['delete']);

    $stmt = $conn->prepare("SELECT file_path FROM assignments WHERE id=?");
    $stmt->bind_param("i", $delete_id);
    $stmt->execute();
    $stmt->bind_result($filePath);
    $stmt->fetch();
    $stmt->close();

    if (!empty($filePath) && file_exists($filePath)) {
        unlink($filePath);
    }

    $stmt = $conn->prepare("DELETE FROM assignments WHERE id=?");
    $stmt->bind_param("i", $delete_id);
    $stmt->execute();
    $stmt->close();

    $_SESSION['message'] = "<p style='color:green'>Assignment deleted successfully!</p>";
    header("Location: dashboard.php?view=assignments");
    exit;
}

// --- 9. ADD RESULT (Admin only) ---


// --- 10. LIBRARY PDF UPLOAD (Admin only) ---


// --- 11. ADD SCHEDULE (Admin only) ---


// --- 12. MESSAGING: SEND MESSAGE (Student only) ---
if (isset($_POST['send']) && $role === 'student') {
    $subject = $_POST['subject'] ?? '';
    $message = $_POST['message'] ?? '';
    $recipient = 'admin';

    if ($subject && $message) {
        $stmt = $conn->prepare("INSERT INTO messages (sender, recipient, subject, message) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $username, $recipient, $subject, $message);
        $stmt->execute();
        $stmt->close();

        $_SESSION['message'] = "<p style='color:green'>Message sent successfully!</p>";
    } else {
        $_SESSION['message'] = "<p style='color:red'>Message and subject cannot be empty.</p>";
    }
    header("Location: dashboard.php?view=message");
    exit();
}

// --- 13. MESSAGING: DELETE MESSAGE (Admin only) ---
if (isset($_POST['delete_id']) && $role === 'admin') {
    $delete_id = intval($_POST['delete_id']);
    
    $stmt = $conn->prepare("DELETE FROM messages WHERE id = ?");
    $stmt->bind_param("i", $delete_id);
    $stmt->execute();
    $stmt->close();

    $_SESSION['message'] = "<p style='color:green'>Message deleted successfully!</p>";
    header("Location: dashboard.php?view=message");
    exit();
}


// --- 14. ADMIN CHART DATA SUBMISSION HANDLER (NEW LOGIC) ---
if ($role === 'admin' && isset($_POST['submit_chart_data'])) {
    $branch_name = $_POST['branch_name'] ?? 'Default Branch';
    $chart_type = $_POST['chart_type'] ?? '';

    if ($chart_type === 'achievement') {
        // Achievement Chart: High, Medium, Low
        $high = intval($_POST['achievement_high'] ?? 0);
        $medium = intval($_POST['achievement_medium'] ?? 0);
        $low = intval($_POST['achievement_low'] ?? 0);
        
        // 1. Delete old data for this branch/type
        $stmt = $conn->prepare("DELETE FROM branch_data WHERE branch_name = ? AND data_type = 'achievement'");
        $stmt->bind_param("s", $branch_name);
        $stmt->execute();
        $stmt->close();

        // 2. Insert new data points
        $data_points = [
            ['High Achievers', $high, 'high'],
            ['Medium Achievers', $medium, 'medium'],
            ['Low Achievers', $low, 'low']
        ];

        $stmt_insert = $conn->prepare("INSERT INTO branch_data (branch_name, data_type, label, value) VALUES (?, 'achievement', ?, ?)");
        
        foreach ($data_points as $point) {
            $value = $point[1];
            $db_label = $point[2]; // Use 'high', 'medium', 'low' as simple DB labels

            $stmt_insert->bind_param("ssi", $branch_name, $db_label, $value);
            $stmt_insert->execute();
        }
        $stmt_insert->close();
        $_SESSION['message'] = "<p style='color:green'>Achievement data for {$branch_name} saved successfully!</p>";

    } elseif ($chart_type === 'progress') {
        // Progress Chart: 13 monthly values
        $progress_fields_map = [
            'Medium Low' => 'progress_medium_low', 'January' => 'progress_january', 'February' => 'progress_february', 
            'March' => 'progress_march', 'April' => 'progress_april', 'May' => 'progress_may', 
            'June' => 'progress_june', 'July' => 'progress_july', 'August' => 'progress_august', 
            'September' => 'progress_september', 'October' => 'progress_october', 'November' => 'progress_november', 
            'December' => 'progress_december'
        ];

        // 1. Delete old data for this branch/type
        $stmt = $conn->prepare("DELETE FROM branch_data WHERE branch_name = ? AND data_type = 'progress'");
        $stmt->bind_param("s", $branch_name);
        $stmt->execute();
        $stmt->close();

        // 2. Insert new data points
        $stmt_insert = $conn->prepare("INSERT INTO branch_data (branch_name, data_type, label, value) VALUES (?, 'progress', ?, ?)");
        
        foreach ($progress_fields_map as $label => $field_name) {
            $value = intval($_POST[$field_name] ?? 0);
            $stmt_insert->bind_param("ssi", $branch_name, $label, $value); // Use the full label for DB storage
            $stmt_insert->execute();
        }
        $stmt_insert->close();
        $_SESSION['message'] = "<p style='color:green'>Progress data for {$branch_name} saved successfully!</p>";
    }
    
    // --- FIX: Save the last updated branch to session for sticky charts ---
    $_SESSION['last_chart_branch'] = $branch_name;

    header("Location: dashboard.php");
    exit();
}


// --- 15. MESSAGE COUNT & READ STATUS UPDATE ---
$unread_count = 0;
if ($role === 'admin') {
    // Mark all unread messages as read when admin loads
    $conn->query("UPDATE messages SET is_read=1 WHERE recipient='admin' AND is_read=0");

    // Recalculate unread count (should be 0 immediately after the update)
    $result = $conn->query("SELECT COUNT(*) as unread_count FROM messages WHERE recipient='admin' AND is_read=0");
    $row = $result->fetch_assoc();
    $unread_count = $row['unread_count'] ?? 0;
}


// --- 16. FLASH MESSAGE DISPLAY LOGIC ---
$flash_message = $_SESSION['message'] ?? '';
unset($_SESSION['message']); // Clear message after display

// --- NEW: Determine the branch to display on load (for sticky charts) ---
$initial_chart_branch = $_SESSION['last_chart_branch'] ?? 'all';
unset($_SESSION['last_chart_branch']); // Clear it after use

?>

<?php
// Fetch the marks for the selected branch & grade
$branch = $_POST['filter_branch'] ?? '';
$grade = $_POST['filter_grade'] ?? '';

$labels = [];
$term1_data = [];
$term2_data = [];
$term3_data = [];

if ($branch && $grade) {
    $stmt = $conn->prepare("SELECT student_name, term1, term2, term3 FROM student_marks WHERE grade=? AND branch=? ORDER BY student_name ASC");
    $stmt->bind_param("ss", $grade, $branch);
    $stmt->execute();
    $res = $stmt->get_result();

    while ($row = $res->fetch_assoc()) {
        $labels[] = $row['student_name'];
        $term1_data[] = $row['term1'];
        $term2_data[] = $row['term2'];
        $term3_data[] = $row['term3'];
    }
}
?>
<?php
// === Fetch students & branch counts from DB ===
$students_php = $conn->query("SELECT * FROM students");
$students_array = [];
while($row = $students_php->fetch_assoc()){
    $students_array[] = $row;
}
$branches_php = $conn->query("SELECT branch, COUNT(*) as total FROM students GROUP BY branch");
$branch_counts = [];
while($row = $branches_php->fetch_assoc()){
    $branch_counts[$row['branch']] = $row['total'];
}
$isAdmin = ($role === 'admin'); // check if admin
?>

<?php
// ✅ SESSION START
if(session_status() === PHP_SESSION_NONE){
    session_start();
}

// ✅ DATABASE CONNECTION
include 'db_connection.php';

// ✅ Get user role
$role = $_SESSION['role'] ?? 'student';
$username = $_SESSION['username'] ?? 'Guest';

// ==========================
// ✅ ADD RESULT
// ==========================
if(isset($_POST['add_result']) && $role === 'admin'){
    $student_name = $_POST['student_name'];
    $branch = $_POST['branch'];
    $class = $_POST['class'];
    $subject = $_POST['subject'];
    $marks = intval($_POST['marks']);

    // 🎯 Auto Grade Calculation
    if($marks >= 75) $grade = "A";
    elseif($marks >= 65) $grade = "B";
    elseif($marks >= 50) $grade = "C";
    else $grade = "F";

    $stmt = $conn->prepare("INSERT INTO results (student_name, branch, class, subject, marks, grade) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssds", $student_name, $branch, $class, $subject, $marks, $grade);
    $stmt->execute();
    $stmt->close();

    $_SESSION['message'] = "<p style='color:green'>✅ Result added successfully!</p>";
    header("Location: dashboard.php?view=results");
    exit;
}

// ==========================
// ✅ DELETE RESULT
// ==========================
if(isset($_POST['delete_result']) && $role === 'admin'){
    $delete_id = intval($_POST['result_id']);
    $stmt = $conn->prepare("DELETE FROM results WHERE id = ?");
    $stmt->bind_param("i", $delete_id);
    $stmt->execute();
    $stmt->close();

    $_SESSION['message'] = "<p style='color:red'>🗑 Result deleted successfully!</p>";
    header("Location: dashboard.php?view=results");
    exit;
}
?>
<?php
// ✅ SESSION START
if(session_status() === PHP_SESSION_NONE){
    session_start();
}

// ✅ DB CONNECTION
include 'db_connection.php';

// ==========================
// ✅ ADD SCHEDULE
// ==========================
if (isset($_POST['add_schedule']) && $role == 'admin') {
    $class = $_POST['class'] ?? '';
    $day = $_POST['day'] ?? '';
    $date = $_POST['date'] ?? '';
    $time = $_POST['time'] ?? '';
    $teacher = $_POST['teacher'] ?? '';

    if (!$class || !$day || !$date || !$time || !$teacher) {
        $_SESSION['message'] = "<p style='color:red;'>All fields are required!</p>";
    } else {
        $stmt = $conn->prepare("INSERT INTO schedule (class, day, date, time, teacher) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $class, $day, $date, $time, $teacher);
        if ($stmt->execute()) {
            $_SESSION['message'] = "<p style='color:green;'>Schedule added successfully!</p>";
        } else {
            $_SESSION['message'] = "<p style='color:red;'>Error adding schedule.</p>";
        }
        $stmt->close();
    }
    header("Location: dashboard.php?view=schedule");
    exit();
}

// ==========================
// ✅ DELETE SCHEDULE
// ==========================
if (isset($_POST['delete_schedule']) && $role == 'admin') {
    $schedule_id = intval($_POST['schedule_id']);
    $stmt = $conn->prepare("DELETE FROM schedule WHERE id = ?");
    $stmt->bind_param("i", $schedule_id);
    if($stmt->execute()){
        $_SESSION['message'] = "<p style='color:red;'>Schedule deleted successfully!</p>";
    } else {
        $_SESSION['message'] = "<p style='color:red;'>Error deleting schedule.</p>";
    }
    $stmt->close();
    header("Location: dashboard.php?view=schedule");
    exit();
}
?>
<?php
// ✅ Start Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ✅ DB Connection
include 'db_connection.php';
$username = $_SESSION['username'] ?? 'Guest';
$role = $_SESSION['role'] ?? 'student';

// ✅ Upload PDF
if (isset($_POST['upload_pdf']) && $role === 'admin') {
    $title = $_POST['title'] ?? '';
    $grade = $_POST['grade'] ?? '';

    if (!empty($_FILES['pdf']['name']) && $title && $grade) {
        $filename = time() . "_" . basename($_FILES['pdf']['name']);
        $target = __DIR__ . '/uploads/library/' . $filename;

        if (!is_dir(__DIR__ . '/uploads/library/')) mkdir(__DIR__ . '/uploads/library/', 0777, true);

        if (move_uploaded_file($_FILES['pdf']['tmp_name'], $target)) {
            $stmt = $conn->prepare("INSERT INTO library (title, grade, filename) VALUES (?, ?, ?)");
            $stmt->bind_param("sss", $title, $grade, $filename);
            $stmt->execute();
            $stmt->close();

            $_SESSION['message'] = "<p style='color:green;'>PDF uploaded successfully!</p>";
        } else {
            $_SESSION['message'] = "<p style='color:red;'>Failed to upload PDF.</p>";
        }
    } else {
        $_SESSION['message'] = "<p style='color:red;'>All fields are required!</p>";
    }
    header("Location: dashboard.php?view=library");
    exit();
}

// ✅ Delete PDF
if (isset($_POST['delete_pdf']) && $role === 'admin') {
    $pdf_id = intval($_POST['pdf_id']);

    $stmt = $conn->prepare("SELECT filename FROM library WHERE id=?");
    $stmt->bind_param("i", $pdf_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if($row = $result->fetch_assoc()) {
        $filePath = __DIR__ . '/uploads/library/' . $row['filename'];
        if(file_exists($filePath)) unlink($filePath); // Delete file
    }
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM library WHERE id=?");
    $stmt->bind_param("i", $pdf_id);
    $stmt->execute();
    $stmt->close();

    $_SESSION['message'] = "<p style='color:red;'>PDF deleted successfully!</p>";
    header("Location: dashboard.php?view=library");
    exit();
}
?>





<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Math Tuition Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --bg-color: #f0f4f9;
            --card-bg: rgba(255, 255, 255, 0.5);
            --border-color: rgba(255, 255, 255, 0.2);
            --text-color: #333;
            --primary-color: #6c63ff;
            --secondary-color: #f7b731;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background-color: var(--bg-color);
            color: var(--text-color);
        }
        
        .dashboard-container {
            display: flex;
            height: 100vh;
            overflow: hidden;
        }

        .sidebar {
            width: 250px;
            background: var(--card-bg);
            backdrop-filter: blur(10px);
            border-right: 1px solid var(--border-color);
            padding: 2rem 1rem;
            display: flex;
            flex-direction: column;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 2rem;
            font-weight: 700;
            font-size: 1.5rem;
        }

        .sidebar-nav ul {
            list-style: none;
        }

        .sidebar-nav li {
            margin-bottom: 1rem;
        }

        .sidebar-nav a {
            text-decoration: none;
            color: var(--text-color);
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 10px 15px;
            border-radius: 10px;
            transition: background 0.3s ease;
        }

        .sidebar-nav a:hover,
        .sidebar-nav .active a {
            background-color: rgba(255, 255, 255, 0.4);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .logout {
            margin-top: auto;
        }
        
        .logout a {
            text-decoration: none;
            color: var(--text-color);
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 10px 15px;
            border-radius: 10px;
            transition: background 0.3s ease;
        }

        .logout a:hover {
            background-color: rgba(255, 255, 255, 0.4);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .main-content {
            flex-grow: 1;
            padding: 2rem;
            overflow-y: auto;
            
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }

        .search-bar input {
            border: none;
            padding: 10px 15px;
            border-radius: 20px;
            background-color: rgba(255, 255, 255, 0.6);
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .user-info img {
            border-radius: 50%;
        }

        .hero-section {
            background: linear-gradient(to right, #6c63ff, #8a2be2);
            color: white;
            padding: 2rem;
            border-radius: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }

        .btn-primary {
            background-color: rgba(255, 255, 255, 0.2);
            border: 1px solid rgba(255, 255, 255, 0.5);
            color: white;
            padding: 10px 20px;
            border-radius: 20px;
            cursor: pointer;
        }
        
        .charts-section {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        
        .row-of-cards {
            display: flex;
            gap: 20px;
        }

        .card {
            background: var(--card-bg);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            flex: 1;
        }

        .time-spendings .chart-container {
            height: 200px;
        }

        .statistics .stats-content {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .doughnut-chart {
            flex: 1;
        }

        .stats-list {
            list-style: none;
            flex: 1;
        }

        .stats-list li {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
        }

        .dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
        }

        .dot.high-achievers { 
            background-color: #6c63ff; 
        }

        .dot.medium-achievers { 
            background-color: #ffb74d; 
        }

        .dot.low-achievers { 
            background-color: #ff6b6b; 
        }
        .dot.completed {
            background-color: #6c63ff;
        }

        .dot.progress {
            background-color: #f7b731;
        }

        .dot.start {
            background-color: #ff6b6b;
        }

        .course-item {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 15px;
        }

        .right-panel {
            width: 360px;
            background: var(--card-bg);
            backdrop-filter: blur(10px);
            border-left: 1px solid var(--border-color);
            padding: 2rem 1rem;
            overflow-y: auto;
        }

        .panel-card {
            margin-bottom: 1.5rem;
            background: var(--card-bg);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-left:-15px ;
        }

        .calendar-card {
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            margin-left:-15px ;
             background: #bacef05a;
             border:1px solid #4b44b3;
             color:#4b44b3;
             
        }

        .calendar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            color:#4b44b3;
            
        }

        .calendar-header h4 {
            font-size: 1.4rem;
            font-weight: 600;
            text-align: center;
            
        }

        .calendar-header button {
            background: none;
            border: none;
            font-size: 1.8rem;
            color: var(--text-color);
            cursor: pointer;
        }

        .calendar-days {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            text-align: center;
            font-size: 0.8rem;
            font-weight: 600;
            color: #ffffffff;
            margin-bottom: 0.5rem;
            background:#4b44b3;
            height:20px;
            
        }

        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            text-align: center;
            gap: 0.5rem;
            margin-top: 1rem;
            flex-grow: 1;
        }

        .calendar-grid .date {
            display: flex;
            justify-content: center;
            align-items: center;
            width: 35px;
            height: 35px;
            border-radius: 50%;
            cursor: pointer;
            transition: background 0.3s ease;
            font-size: 1rem;
        }

        .calendar-grid .date:hover {
            background-color: rgba(0, 0, 0, 0.35);
        }

        .calendar-grid .date.current-day {
            background-color: var(--primary-color);
            color: white;
        }
        
        .calendar-grid .date.occupied-day {
            background-color: #e0e7ff;
            color: var(--primary-color);
            border: 2px solid var(--primary-color);
        }
        
        /* New styles for the Students page */
        #students-view .student-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
        }

        #students-view .location-card {
            background: var(--card-bg);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            cursor: pointer;
            transition: transform 0.2s ease;
            text-align: center;
        }
        
        #students-view .location-card:hover {
            transform: translateY(-5px);
        }
        
        #students-view .location-card h3 {
            margin-bottom: 10px;
        }
        
        #students-view .student-detail-card {
            background: var(--card-bg);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            text-align: center;
        }
        
        #students-view .student-detail-card img {
            border-radius: 50%;
            width: 80px;
            height: 80px;
            object-fit: cover;
            margin-bottom: 10px;
        }
        
        #students-view .student-detail-card h4 {
            margin-bottom: 5px;
        }
        
        #students-view .student-detail-card p {
            font-size: 0.9rem;
            color: #777;
        }

        /* New styles for Assignments page */
        #assignments-view  {
            display: grid;
            background-color: #f5f5f5ff;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            backdrop-filter: blur(10px);
            border-radius: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }
        
        .container {
            padding: 1.5rem;
        }

        /* New styles for the Schedule page */
        .schedule-table-container {
            overflow-x: auto;
            max-width: 100%;
        }

        .schedule-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
        }

        .schedule-table th, .schedule-table td {
            border: 1px solid var(--border-color);
            padding: 15px;
            text-align: center;
            vertical-align: top;
        }

        .schedule-table th {
            background-color: rgba(255, 255, 255, 0.4);
            font-weight: 600;
        }
        
        .schedule-table td {
            background-color: #f9f9f9;
            position: relative;
        }

        .schedule-table .time-cell {
            background-color: rgba(255, 255, 255, 0.4);
            font-weight: 500;
        }
        
        .schedule-table .current-day-column {
            background-color: #e0e7ff;
            border-color: var(--primary-color);
        }

        .schedule-item {
            background-color: var(--primary-color);
            color: white;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 10px;
            text-align: left;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .schedule-item h5 {
            margin: 0;
            font-size: 1rem;
        }

        .schedule-item p {
            margin: 5px 0 0;
            font-size: 0.8rem;
            color: rgba(255, 255, 255, 0.8);
        }

        .day-header {
            cursor: pointer;
            transition: background-color 0.3s ease;
        }
        
        .day-header:hover {
            background-color: rgba(255, 255, 255, 0.6);
        }

        .schedule-table .milk-shade {
            background-color: #f7f9fc;
        }

        /* New styles for the Results page */
        .results-table-container {
            overflow-x: auto;
            max-width: 100%;
        }

        .results-table {
            width: 100%;
            border-collapse: collapse;
        }
        .branch-selector {
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .branch-selector label {
            font-weight: 600;
            color: var(--primary-color);
        }
        .branch-selector select {
            padding: 8px 12px;
            border-radius: 10px;
            border: 1px solid #ccc;
            font-family: 'Poppins', sans-serif;
        }

        .results-table th, .results-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }

        .results-table th {
            background-color: var(--primary-color);
            color: white;
        }

        .results-table tr:hover {
            background-color: #f1f1f1;
        }

        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            color: white;
            font-size: 0.8em;
            font-weight: 600;
        }

        .status-completed {
            background-color: #28a745;
        }

        .status-needs-review {
            background-color: #ffc107;
        }

        .action-btn {
            color: var(--primary-color);
            font-size: 1.2em;
            transition: color 0.3s ease;
        }

        .action-btn:hover {
            color: #4b44b3;
        }
        
        /* Library page styles */
        .library-section {
            margin-bottom: 2rem;
        }

        .library-section h3 {
            margin-bottom: 1rem;
            border-bottom: 2px solid var(--primary-color);
            padding-bottom: 5px;
        }

        .library-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
        }

        .library-item {
            background: var(--card-bg);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .library-item:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 10px rgba(0, 0, 0, 0.1);
        }

        .library-item .item-title {
            color: var(--primary-color);
            margin-bottom: 0.5rem;
        }

        .library-item .item-description {
            font-size: 0.9em;
            color: #555;
            margin-bottom: 1rem;
        }

        .library-item .item-link {
            display: inline-block;
            background-color: var(--secondary-color);
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            text-decoration: none;
            font-size: 0.9em;
            transition: background-color 0.3s ease;
        }

        .library-item .item-link:hover {
            background-color: #e0a42a;
        }
        
        /* Message page styles */
        .message-form {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .message-form label {
            font-weight: 600;
            margin-bottom: 5px;
        }

        .message-form input,
        .message-form textarea,
        .message-form select {
            width: 100%;
            padding: 10px;
            border-radius: 8px;
            border: 1px solid #ddd;
            font-family: 'Poppins', sans-serif;
            background-color: #f9f9f9;
        }

        .message-form textarea {
            min-height: 150px;
            resize: vertical;
        }
        
        /* Utility class to hide elements */
        .d-none {
            display: none !important;
        }
        .container{
             background:#fff;
             box-shadow:0 2px 8px rgba(0,0,0,0.1);
            border-radius:8px;
            padding:20px;
            
        }
        .container h2 { color: #333; }
       
        .container form {
            margin-bottom: 20px;
        }
        .container input[type="text"], input[type="file"], .container input[type="number"] {
            padding: 8px;
            margin: 5px 0;
            width: 100%;
            box-sizing: border-box;
        }
        .container button {
            padding: 8px 15px;
            background: #007BFF;
            border: none;
            color: white;
            border-radius: 5px;
            cursor: pointer;
        }
        .container button:hover { background: #0056b3; }
        .container table {
            width: 100%;
            border-collapse: collapse;
        }
        .container th, td {
            padding: 12px;
            border: 1px solid #ddd;
            text-align: center;
        }
        .container th {
            background: #007BFF;
            color: white;
        }
        .container a {
            text-decoration: none;
            color: #007BFF;
        }
        .message-box {
            background:#fff;
            padding:20px;
            margin:20px auto;
            width:90%;        /* responsive */
            border-radius:8px;
            box-shadow:0 2px 8px rgba(0,0,0,0.1);
        }
        .badge {
            background: red;
            color: white;
            font-size: 12px;
            padding: 2px 6px;
            border-radius: 50%;
            margin-left: 6px;
            vertical-align: middle;
        }

        input, textarea, select, button { width:100%; padding:10px;  border-radius:6px; border:1px solid #ddd; }
        button { background:#4a90e2; color:#fff; border:none; cursor:pointer; }
        button:hover { background:#357ab8; }
        .msg { border:1px solid #ddd; padding:10px; margin:10px 0; border-radius:6px; background:#f7f7f7; }
        
        /* New Admin Chart Form Styles */
        .admin-chart-control {
            background: white;
            padding: 1.5rem;
            border-radius: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 2rem;
        }
        .admin-chart-control h3 {
            border-bottom: 2px solid var(--primary-color);
            padding-bottom: 10px;
            margin-bottom: 15px;
        }
        .admin-chart-control form {
            display: grid;
            grid-template-columns: repeat(1, 1fr); 
            gap: 20px;
        }
        .admin-chart-control .form-group {
            border: 1px solid #ddd;
            padding: 15px;
            border-radius: 10px;
        }
        .admin-chart-control .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
        }
        .admin-chart-control .form-group input, .admin-chart-control .form-group select {
            width: 100%;
            margin-bottom: 10px;
        }
        .admin-chart-control button {
            grid-column: 1 / -1; 
            padding: 12px;
            background-color: var(--primary-color);
            color: white;
        }
        .admin-chart-control .progress-inputs {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px 20px;
            margin-top: 10px;
        }
        .admin-chart-control .progress-inputs > div {
            padding: 0;
        }
        .calculator-card {
            color: black;
            padding: 20px;
            border-radius: 20px;
            box-shadow: 0 8px 15px rgba(0, 0, 0, 0.3);
            width: 400px;

        }

        .calculator {
            margin-top: 15px;
            display: inline-block;
            background: linear-gradient(to right, #6c63ff, #8a2be2);
            border-radius: 20px;
            padding: 30px;
            border:1px  solid black;
           
        }
        .calculator .display{
              border:1px  solid black;
        }
        .display {
            width: 100%;
            height: 50px;
            background: #ffffffcc;
            color: #b2089eff;
            border: none;
            border-radius: 10px;
            text-align: right;
            font-size: 1.5em;
            padding: 10px;
            margin-bottom: 15px;
        }

        .buttons {
            display: grid;
            grid-template-columns: repeat(4, 60px);
            gap: 12px;
            justify-content: center;
        }

        .buttons button {
            height: 50px;
            border: none;
            border-radius: 10px;
            background: #ffffffff;
            color: #000000ff;
            font-size: 1.1em;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.2s ease;
            border:1px  solid black;
        }

        .buttons button:hover {
            background: #0066cc;
            color: white;
        }

        .buttons button:nth-child(4n) {
            background: #ffc3f5ff;
            color: #033cf8ff;
        }

    </style>
</head>
<body>
    <div id="dashboard-container" class="dashboard-container">
        <aside class="sidebar">
            <div class="logo">
                <i class="fas fa-calculator" style="color: var(--primary-color);"></i>
                <span>Math.Tutor</span>
            </div>
 

            <nav class="sidebar-nav">
                <ul>
                    <li class="active" data-view="dashboard"><a href="#"><i class="fas fa-th-large"></i> Dashboard</a></li>
                    <li data-view="students"><a href="#"><i class="fas fa-users"></i> Students</a></li>
                    <li data-view="assignments"><a href="#"><i class="fas fa-book-open"></i> Assignments</a></li>
                    <li data-view="schedule"><a href="#"><i class="fas fa-calendar-alt"></i> Schedule</a></li>
                    <li data-view="results"><a href="#"><i class="fas fa-chart-bar"></i> Results</a></li>
                    <li data-view="library"><a href="#"><i class="fas fa-book-reader"></i> Library</a></li>
                    <li data-view="message"><a href="#"><i class="fas fa-envelope"></i> Message  
                         <?php if ($role === 'admin' && $unread_count > 0): ?>
                                <span class="badge"><?= $unread_count ?></span>
                        <?php endif; ?>
                    </a></li>
                    <li data-view="settings"><a href="#" class="settings-link"><i class="fas fa-cog"></i> Term Marks</a></li>
                    <li data-view="videos"><a href="#"><i class="fas fa-users"></i> Videos</a></li>
                </ul>
            </nav>
            <div class="logout">
                <a href="login.php"><i class="fas fa-sign-out-alt"></i> Log out</a>
            </div>
        </aside>

        <main class="main-content">
            <header class="header">
                <div class="search-bar">
                    <input type="text" placeholder="Search..." id="searchInput">
                </div>
                <div class="user-info">
                    <img src="images/sana1.jpg" alt="User avatar" width="80px" height="80px">
                    <span style="font-weight: bolder;">Anas Mohammad</span>
                </div>
            </header>
            
            <div id="dashboard-view">
                
                <section class="hero-section">
                    <div class="hero-text">
                        <h2>Welcome, Teacher!</h2>
                        <p>Track student progress and manage your class with ease.</p>
                        <button class="btn-primary" data-view="students">View Students</button>
                    </div>
                    <div class="hero-image">
                        <img src="https://via.placeholder.com/150" alt="Teacher illustration">
                    </div>
                </section>

                <?php if ($role === 'admin'): ?>
                    <div class="admin-chart-control card" style="margin-top: 20px;">
                        <h3>📈 Update Dashboard Chart Data</h3>
                        
                        <form method="post" style="margin-bottom: 2rem;">
                            <input type="hidden" name="submit_chart_data" value="1">
                            <input type="hidden" name="chart_type" value="achievement"> 

                            <div class="form-group">
                                <h4>1️⃣ Student Achievement Levels (Raw Values)</h4> 

                                <label for="branch_name_achievement">Select Branch</label>
                                <select name="branch_name" id="branch_name_achievement" required>
                                    <option value="Colombo">Colombo</option>
                                    <option value="Kegalle">Kegalle</option>
                                    <option value="Kaluthara">Kaluthara</option>
                                    <option value="Default Branch">Default Branch</option>
                                </select>
                                
                                <?php 
                                    // Get current values for pre-filling the form (e.g., Colombo's current data)
                                    $colomboAchievement = $allChartData['Colombo']['achievement'] ?? $defaultAchievement;
                                ?>
                                
                                <label for="achievement_high">High Achievers (Raw Value)</label> 
                                <input type="number" name="achievement_high" min="0" required placeholder="e.g. 50" value="<?= $colomboAchievement['High Achievers'] ?>"> 

                                <label for="achievement_medium">Medium Achievers (Raw Value)</label> 
                                <input type="number" name="achievement_medium" min="0" required placeholder="e.g. 30" value="<?= $colomboAchievement['Medium Achievers'] ?>"> 

                                <label for="achievement_low">Low Achievers (Raw Value)</label> 
                                <input type="number" name="achievement_low" min="0" required placeholder="e.g. 20" value="<?= $colomboAchievement['Low Achievers'] ?>"> 
                            </div>
                            <button type="submit">Save Achievement Data</button>
                        </form>
                        
                        <form method="post">
                            <input type="hidden" name="submit_chart_data" value="1">
                            <input type="hidden" name="chart_type" value="progress"> 

                            <div class="form-group">
                                <h4>2️⃣ Class Progress Averages (0-100)</h4> 

                                <label for="branch_name_progress">Select Branch (Progress)</label>
                                <select name="branch_name" id="branch_name_progress" required>
                                    <option value="Colombo">Colombo</option>
                                    <option value="Kegalle">Kegalle</option>
                                    <option value="Kaluthara">Kaluthara</option>
                                    <option value="Default Branch">Default Branch</option>
                                </select>
                                
                                <div class="progress-inputs">
                                    <?php 
                                        // Dynamic field generation for 13 values
                                        $progress_fields_map = [
                                            'Medium Low' => 'progress_medium_low', 'January' => 'progress_january', 'February' => 'progress_february', 
                                            'March' => 'progress_march', 'April' => 'progress_april', 'May' => 'progress_may', 
                                            'June' => 'progress_june', 'July' => 'progress_july', 'August' => 'progress_august', 
                                            'September' => 'progress_september', 'October' => 'progress_october', 'November' => 'progress_november', 
                                            'December' => 'progress_december'
                                        ];
                                        
                                        $i = 0;
                                        // $progressValuesArray holds the initial data (e.g., Colombo's)
                                        foreach ($progress_fields_map as $label => $name): 
                                            $current_val = $progressValuesArray[$i] ?? 0;
                                    ?>
                                        <div>
                                            <label for="<?= $name ?>"><?= $label ?> Avg (%)</label> 
                                            <input type="number" name="<?= $name ?>" min="0" max="100" required 
                                                placeholder="e.g. <?= $current_val ?>" 
                                                value="<?= $current_val ?>"> 
                                        </div>
                                    <?php 
                                            $i++;
                                        endforeach; 
                                    ?>
                                </div>
                            </div>
                            <button type="submit">Save Progress Data</button>
                        </form>
                    </div>
                <?php endif; ?>

                <div class="branch-selector">
                    <label for="branch-select-charts">Select Branch:</label>
                    <select id="branch-select-charts">
                        <option value="all" <?= ($initial_chart_branch == 'all') ? 'selected' : '' ?>>All Branches (Default)</option>
                        <option value="Colombo" <?= ($initial_chart_branch == 'Colombo') ? 'selected' : '' ?>>Colombo</option>
                        <option value="Kegalle" <?= ($initial_chart_branch == 'Kegalle') ? 'selected' : '' ?>>Kegalle</option>
                        <option value="Kaluthara" <?= ($initial_chart_branch == 'Kaluthara') ? 'selected' : '' ?>>Kaluthara</option>
                        <option value="Default Branch" <?= ($initial_chart_branch == 'Default Branch') ? 'selected' : '' ?>>Default Branch</option>
                    </select>
                </div>

                <section class="charts-section">
                    
                            <div class="card my-courses"> 
                            <h3>Class Progress - Monthly Avg</h3>
                            <div class="chart-container" style="height: 200px;">
                                <canvas id="progressChart"></canvas>
                            </div>
                        </div>
                    
                    <div class="row-of-cards">
                        <div class="card statistics">
                            <h3>Student Achievement Level</h3> 
                            <div class="stats-content">
                                <div class="doughnut-chart">
                                    <canvas id="achievementChart"></canvas>
                                </div>
                                <ul class="stats-list">
                                    <?php 
                                        // Use the initial 'all' branch achievement data for the list
                                        $defaultAchievementData = $allChartData['all']['achievement'];
                                        $dots = ['high-achievers', 'medium-achievers', 'low-achievers'];
                                        $i = 0;
                                        foreach ($defaultAchievementData as $label => $value):
                                    ?>
                                        <li><span class="dot <?= $dots[$i] ?>"></span> <?= $value ?>% <?= $label ?></li>
                                    <?php $i++; endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    </section>
                    <Br>

                <div class="card time-spendings">
                    <h3>Term Marks</h3>
                    <canvas id="marksBarChart" class="chart-container"></canvas>
                </div>
                <Br>
                
                <div class="card assignment calculator-card">
                <h3>Scientific Calculator</h3>
                <div class="calculator">
                    <input type="text" id="display" class="display" readonly>
                    <div class="buttons">
                        <button onclick="clearDisplay()">C</button>
                        <button onclick="deleteChar()">⌫</button>
                        <button onclick="append('%')">%</button>
                        <button onclick="append('/')">÷</button>

                        <button onclick="append('7')">7</button>
                        <button onclick="append('8')">8</button>
                        <button onclick="append('9')">9</button>
                        <button onclick="append('*')">×</button>

                        <button onclick="append('4')">4</button>
                        <button onclick="append('5')">5</button>
                        <button onclick="append('6')">6</button>
                        <button onclick="append('-')">−</button>

                        <button onclick="append('1')">1</button>
                        <button onclick="append('2')">2</button>
                        <button onclick="append('3')">3</button>
                        <button onclick="append('+')">+</button>

                        <button onclick="append('0')">0</button>
                        <button onclick="append('.')">.</button>
                        <button onclick="calculate()">=</button>

                        <button onclick="append('Math.sin(')">sin</button>
                        <button onclick="append('Math.cos(')">cos</button>
                        <button onclick="append('Math.tan(')">tan</button>
                        <button onclick="append('Math.sqrt(')">√</button>
                        <button onclick="append('Math.pow(')">xʸ</button>
                        <button onclick="append('Math.log(')">log</button>
                        <button onclick="append('Math.PI')">π</button>
                        <button onclick="append('Math.E')">e</button>

                        
                    </div>
                    
                </div>
                
            </div>    
            </div>   
            
            
            
            <div id="students-view" style="display: none;">
                <div class="card">
                    <h2 id="studentsTitle">Students</h2>
                    <p id="studentsSubheading">Click a location to view the students in that area.</p>

                    <?php if($role === 'admin'): ?>
                    <br><BR> 

                    <!-- Add Student Form -->
                    <div class="add-student-form">
                        <h3>Add New Student</h3> <br>
                        <form action="add_student.php" method="post">
                            <input type="text" name="name" placeholder="Student Name" required> <br> <br>
                            <select name="grade" required>
                                <option value="">Select Grade</option>
                                <option value="Grade-10">Grade 10</option>
                                <option value="Grade-11">Grade 11</option>
                            </select> <br> <br>
                            <select name="branch" required>
                                <option value="">Select Branch</option>
                                <option value="Colombo">Colombo</option>
                                <option value="Kegalle">Kegalle</option>
                                <option value="Kaluthara">Kaluthara</option>
                            </select> <br><BR>
                            <button type="submit">Add Student</button>
                        </form>
                    </div>
                    <?php endif; ?>
                    <br><BR>
                    <!-- Dropdown Filter -->
                    <div id="gradeFilterContainer" style="display:none; margin-bottom:15px;">
                        <label for="gradeFilter"><b>Filter by Grade:</b></label>
                        <select id="gradeFilter" onchange="filterStudentsByGrade()">
                            <option value="All">All</option>
                            <option value="Grade-10">Grade 10</option>
                            <option value="Grade-11">Grade 11</option>
                        </select>
                    </div>

                    <!-- Students List -->
                    <div class="student-list" id="studentList">
                    </div>
                </div>
            </div>




            <?php 
                // DB connection is already done
                // Fetch assignments
                $sql = "SELECT * FROM assignments ORDER BY uploaded_at DESC";
                $result = $conn->query($sql);
            ?>

            <div id="assignments-view" style="display:none;">
                <div class="container">
                    <h2>👋 Welcome, <?php echo ucfirst($username); ?> (<?php echo ucfirst($role); ?>)</h2>
                    
                    <?php if ($role == 'admin'): ?>
                        <h3>📤 Upload New Assignment</h3> <br>
                        <form method="post" enctype="multipart/form-data"> 
                            <input type="text" name="title" placeholder="Enter Assignment Title" required> <br>
                            <input type="file" name="assignment" required> <br><br>
                            <button type="submit" name="upload">Upload</button>
                        </form>
                    <?php endif; ?>
                    <br>
                    <h3>📂 Current Assignments</h3>
                    <table border="1" cellpadding="10" cellspacing="0" style="width:100%; border-collapse:collapse; text-align:center;">
                        <tr>
                            <th>Title</th>
                            <th>Uploaded At</th>
                            <th>Download</th>
                            <?php if ($role == 'admin'): ?>
                                <th>Action</th>
                            <?php endif; ?>
                        </tr>
                        <?php if ($result && $result->num_rows > 0): ?>
                            <?php while ($row = $result->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo $row['title']; ?></td>
                                    <td><?php echo $row['uploaded_at']; ?></td>
                                    <td><a href="<?php echo $row['file_path']; ?>" download>Download PDF</a></td>
                                    <?php if ($role == 'admin'): ?>
                                        <td>
                                            <a href="dashboard.php?delete=<?php echo $row['id']; ?>" onclick="return confirm('Are you sure you want to delete this assignment?');">
                                                Delete
                                            </a>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?php echo ($role == 'admin') ? 4 : 3; ?>">No assignments available</td>
                            </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

           <div id="results-view" style="display:block;">
                <div class="container">
                    <h2>👋 Welcome, <?php echo ucfirst($username); ?> (<?php echo ucfirst($role); ?>)</h2>

                    <!-- Display Session Message -->
                    <?php if(isset($_SESSION['message'])): ?>
                        <?php echo $_SESSION['message']; unset($_SESSION['message']); ?>
                    <?php endif; ?>

                    <?php if($role === 'admin'): ?>
                    <h3>➕ Add Student Result</h3> <BR>
                    <form method="post" style="margin-bottom:20px;">
                        <input type="text" name="student_name" placeholder="Student Name" required><BR><BR>
                        <select name="branch" required>
                            <option value="">-- Select Branch --</option>
                            <option value="Colombo">Colombo</option>
                            <option value="Kalutara">Kalutara</option>
                            <option value="Tottawatta">Tottawatta</option>
                        </select> <BR> <BR>
                        <select name="class" required>
                            <option value="">-- Select Class --</option>
                            <option value="Grade-10">Grade 10</option>
                            <option value="Grade-11">Grade 11</option>
                        </select> <BR><BR>
                        <input type="text" name="subject" placeholder="Subject" required> <BR>
                        <input type="number" name="marks" placeholder="Marks" min="0" max="100" required> <BR> <BR>
                        <button type="submit" name="add_result">Add Result</button> <BR> <BR>
                    </form>
                    <?php endif; ?>

                    <h3>🏆 Student Results</h3> <BR>

                    <!-- Filter Form -->
                    <form method="get" style="margin-bottom:15px;">
                        <label>Branch: </label>
                        <select name="filter_branch" onchange="this.form.submit()">
                            <option value="">-- All Branches --</option>
                            <option value="Colombo" <?php if(isset($_GET['filter_branch']) && $_GET['filter_branch']=='Colombo') echo 'selected'; ?>>Colombo</option>
                            <option value="Kalutara" <?php if(isset($_GET['filter_branch']) && $_GET['filter_branch']=='Kalutara') echo 'selected'; ?>>Kalutara</option>
                            <option value="Tottawatta" <?php if(isset($_GET['filter_branch']) && $_GET['filter_branch']=='Tottawatta') echo 'selected'; ?>>Tottawatta</option>
                        </select> <BR><BR>

                        <label>Class: </label>
                        <select name="filter_class" onchange="this.form.submit()">
                            <option value="">-- All Classes --</option>
                            <option value="Grade-10" <?php if(isset($_GET['filter_class']) && $_GET['filter_class']=='Grade-10') echo 'selected'; ?>>Grade 10</option>
                            <option value="Grade-11" <?php if(isset($_GET['filter_class']) && $_GET['filter_class']=='Grade-11') echo 'selected'; ?>>Grade 11</option>
                        </select>
                    </form> <BR>

                    <!-- Results Table -->
                    <table border="1" cellpadding="10" cellspacing="0" style="width:100%; border-collapse:collapse; text-align:center;">
                        <tr>
                            <th>Student Name</th>
                            <th>Branch</th>
                            <th>Class</th>
                            <th>Subject</th>
                            <th>Marks</th>
                            <th>Grade</th>
                            <?php if($role === 'admin'): ?><th>Action</th><?php endif; ?>
                        </tr>
                        <?php
                            $filter_branch = $_GET['filter_branch'] ?? '';
                            $filter_class = $_GET['filter_class'] ?? '';

                            $query = "SELECT * FROM results WHERE 1=1";
                            if($filter_branch != '') $query .= " AND branch='$filter_branch'";
                            if($filter_class != '') $query .= " AND class='$filter_class'";
                            $query .= " ORDER BY id DESC";

                            $results = $conn->query($query);

                            if($results && $results->num_rows > 0):
                                while($row = $results->fetch_assoc()):
                        ?>
                        <tr>
                            <td><?php echo $row['student_name']; ?></td>
                            <td><?php echo $row['branch']; ?></td>
                            <td><?php echo $row['class']; ?></td>
                            <td><?php echo $row['subject']; ?></td>
                            <td><?php echo $row['marks']; ?></td>
                            <td><?php echo $row['grade']; ?></td>
                            <?php if($role==='admin'): ?>
                            <td>
                                <form method="post" onsubmit="return confirm('Are you sure you want to delete this result?');">
                                    <input type="hidden" name="result_id" value="<?php echo $row['id']; ?>">
                                    <button type="submit" name="delete_result" style="background:red;color:white;">Delete</button>
                                </form>
                            </td>
                            <?php endif; ?>
                        </tr>
                        <?php
                                endwhile;
                            else:
                        ?>
                        <tr>
                            <td colspan="<?php echo ($role==='admin')?7:6; ?>">No results found</td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

           <div id="schedule-view" style="display: none;"> 
                <div class="container">
                    <h2>📅 Weekly Schedule</h2>

                    <!-- Display Session Message -->
                    <?php if(isset($_SESSION['message'])): ?>
                        <?php echo $_SESSION['message']; unset($_SESSION['message']); ?>
                    <?php endif; ?>

                    <?php if ($role == 'admin'): ?>
                    <h3>➕ Add New Schedule</h3>
                    <form method="post">
                        <select name="class" required>
                            <option value="">Select Class</option>
                            <option value="Grade-10">Grade-10</option>
                            <option value="Grade-11">Grade-11</option>
                        </select> <BR><BR>
                        <select name="day" required>
                            <option value="">Select Day</option>
                            <option>Monday</option>
                            <option>Tuesday</option>
                            <option>Wednesday</option>
                            <option>Thursday</option>
                            <option>Friday</option>
                            <option>Saturday</option>
                            <option>Sunday</option>
                        </select>  <BR><BR>
                        <input type="date" name="date" required> <BR>
                        <input type="text" name="time" placeholder="e.g. 4:00 PM - 6:00 PM" required> <BR>
                        <input type="text" name="teacher" placeholder="Teacher Name" required> <BR> <BR>
                        <button type="submit" name="add_schedule">Add</button>
                    </form>
                    <hr>
                    <?php endif; ?>
                    
                    <BR>
                    <h3>📖 Current Weekly Schedule</h3>
                    <table border="1" cellpadding="8" cellspacing="0" style="width:100%; border-collapse: collapse; text-align:center;">
                        <tr>
                            <th>Class</th>
                            <th>Day</th>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Teacher</th>
                            <?php if($role == 'admin'): ?><th>Action</th><?php endif; ?>
                        </tr>
                        <?php
                        $result = $conn->query("SELECT * FROM schedule ORDER BY FIELD(day,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday')");
                        if($result->num_rows > 0){
                            while($row = $result->fetch_assoc()){
                                echo "<tr>
                                    <td>{$row['class']}</td>
                                    <td>{$row['day']}</td>
                                    <td>{$row['date']}</td>
                                    <td>{$row['time']}</td>
                                    <td>{$row['teacher']}</td>";
                                if($role == 'admin'){
                                    echo "<td>
                                        <form method='post' onsubmit='return confirm(\"Are you sure you want to delete this schedule?\");'>
                                            <input type='hidden' name='schedule_id' value='{$row['id']}'>
                                            <button type='submit' name='delete_schedule' style='background:red;color:white;'>Delete</button>
                                        </form>
                                    </td>";
                                }
                                echo "</tr>";
                            }
                        } else {
                            echo "<tr><td colspan='".($role=='admin'?6:5)."'>No schedule added yet</td></tr>";
                        }
                        ?>
                    </table>
                </div>
            </div>


            <div id="message-view" style="display: none;">
                <div class="message-box">
                    <h2>Send a Message</h2>
                    <br>

                    <?php if($role == 'student'): ?>
                        <form method="post">
                            <label>Subject</label>
                            <input type="text" name="subject" required placeholder="Homework Reminder">
                            <br><br>
                            <label class="msg1">Message</label>
                            <textarea name="message" required placeholder="Type your message here..."></textarea>
                            <br><br>
                            <button type="submit" name="send">Send Message</button>
                        </form>

                        <?php 
                        // Save message (Student → Admin)
                        if(isset($_POST['send'])){
                            $subject = $_POST['subject'];
                            $message = $_POST['message'];
                            $recipient = "admin"; // Always admin

                            $stmt = $conn->prepare("INSERT INTO messages (sender, recipient, subject, message) VALUES (?, ?, ?, ?)");
                            $stmt->bind_param("ssss", $username, $recipient, $subject, $message);
                            if($stmt->execute()){
                                echo "<p style='color:green;'>Message sent successfully!</p>";
                            } else {
                                echo "<p style='color:red;'>Error sending message.</p>";
                            }
                            $stmt->close();
                        }
                        ?>
                    <?php endif; ?>

                    <?php if($role == 'admin'): ?>
                        <h3>📩 Messages from Students</h3>
                        <?php 
                        // Delete message if requested
                        if(isset($_POST['delete_id'])){
                            $delete_id = intval($_POST['delete_id']);
                            $conn->query("DELETE FROM messages WHERE id=$delete_id");
                            echo "<p style='color:green;'>Message deleted successfully.</p>";
                        }
                        
                        // Fetch messages
                        $result = $conn->query("SELECT * FROM messages WHERE recipient='admin' ORDER BY created_at DESC");
                        
                        if($result->num_rows > 0){
                            while($row = $result->fetch_assoc()){
                                echo "<div class='msg'>";
                                echo "<strong>From:</strong> " . htmlspecialchars($row['sender']) . "<br>";
                                echo "<strong>Subject:</strong> " . htmlspecialchars($row['subject']) . "<br>";
                                echo "<strong>Message:</strong> " . nl2br(htmlspecialchars($row['message'])) . "<br>";
                                echo "<small>Sent on: " . $row['created_at'] . "</small>";
                                // Delete button
                                echo "<form method='post' style='margin-top:10px;'>";
                                echo "<input type='hidden' name='delete_id' value='" . $row['id'] . "'>";
                                echo "<button type='submit' style='background:#4a90e2; margin-left:600px; font-size:15px; width:auto; color:white; border:none; padding:10px 20px; border-radius:5px; cursor:pointer;'>Delete</button>";
                                echo "</form>";
                                echo "</div>";
                            }
                        } else {
                            echo "<p>No messages yet.</p>";
                        }
                        ?>
                    <?php endif; ?>
                </div>
            </div>

           <div id="settings-view" style="display: none;">
                <div class="card">
                    <h2 style="border-bottom: 2px solid #eee; padding-bottom: 10px; margin-bottom: 15px; color:#333;">
                        📊 Students Marks 
                    </h2>

                    <?php 
                    // ========== DELETE MARKS ==========
                    if (isset($_POST['delete_marks']) && $role == 'admin') {
                        $delete_id = $_POST['delete_id'];
                        $del = $conn->prepare("DELETE FROM student_marks WHERE id=?");
                        $del->bind_param("i", $delete_id);
                        $del->execute();
                    }

                    // ========== ADD / UPDATE MARKS ==========
                    if (isset($_POST['save_marks']) && $role == 'admin') {
                        $student = $_POST['student_name'];
                        $branch = $_POST['branch'];
                        $grade = $_POST['grade'];
                        $t1 = $_POST['term1'];
                        $t2 = $_POST['term2'];
                        $t3 = $_POST['term3'];

                        // Check if record exists
                        $check = $conn->prepare("SELECT id FROM student_marks WHERE student_name=? AND branch=? AND grade=?");
                        $check->bind_param("sss", $student, $branch, $grade);
                        $check->execute();
                        $res = $check->get_result();

                        if ($res->num_rows > 0) {
                            // Update existing record
                            $sql = "UPDATE student_marks SET term1=?, term2=?, term3=? 
                                    WHERE student_name=? AND branch=? AND grade=?";
                            $stmt = $conn->prepare($sql);
                            $stmt->bind_param("iiisss", $t1, $t2, $t3, $student, $branch, $grade);
                            $stmt->execute();
                        } else {
                            // Insert new record
                            $sql = "INSERT INTO student_marks (student_name, branch, grade, term1, term2, term3) 
                                    VALUES (?, ?, ?, ?, ?, ?)";
                            $stmt = $conn->prepare($sql);
                            $stmt->bind_param("sssiii", $student, $branch, $grade, $t1, $t2, $t3);
                            $stmt->execute();
                        }
                    }

                    // ========== FILTER VARIABLES ==========
                    $filter_branch = $_POST['filter_branch'] ?? '';
                    $filter_grade = $_POST['filter_grade'] ?? '';

                    $branches = ['Colombo', 'Kaluthara', 'Welippana'];
                    $grades = ['Grade 10', 'Grade 11'];
                    ?>

                    <?php if ($role == 'admin'): ?>
                        <!-- ADMIN ADD FORM -->
                        <form method="post" style="margin-bottom:20px;">
                            <input type="text" name="student_name" placeholder="Student Name" required style="margin-bottom: 10px;">

                            <select name="branch" required style="margin-bottom: 10px;">
                                <option value="">Select Branch</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= $b ?>"><?= $b ?></option>
                                <?php endforeach; ?>
                            </select>

                            <select name="grade" required style="margin-bottom: 10px;">
                                <option value="">Select Grade</option>
                                <?php foreach ($grades as $g): ?>
                                    <option value="<?= $g ?>"><?= $g ?></option>
                                <?php endforeach; ?>
                            </select>

                            <input type="number" name="term1" placeholder="Term 1 Marks" min="0" max="100" required style="margin-bottom: 10px;">
                            <input type="number" name="term2" placeholder="Term 2 Marks" min="0" max="100" required style="margin-bottom: 10px;">
                            <input type="number" name="term3" placeholder="Term 3 Marks" min="0" max="100" required style="margin-bottom: 10px;">
                            <button type="submit" name="save_marks" style="background-color: #872ef4ff;">Save Marks</button>
                        </form>
                        <hr>
                    <?php endif; ?>

                    <!-- FILTER FORM -->
                    <form method="post" style="margin-bottom: 20px;">
                        <select name="filter_branch" style="margin-right: 10px;" required>
                            <option value="">-- Select Branch --</option>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= $b ?>" <?= ($filter_branch == $b) ? 'selected' : '' ?>><?= $b ?></option>
                            <?php endforeach; ?>
                        </select> <BR><BR>

                        <select name="filter_grade" style="margin-right: 10px;" required>
                            <option value="">-- Select Grade --</option>
                            <?php foreach ($grades as $g): ?>
                                <option value="<?= $g ?>" <?= ($filter_grade == $g) ? 'selected' : '' ?>><?= $g ?></option>
                            <?php endforeach; ?>
                        </select> <BR><BR>

                        <button type="submit" style="background-color: #007bff;">View Marks</button>
                    </form>

                    <?php if ($filter_branch && $filter_grade): ?>
                        <h3 style="margin-top:20px; color:#333;"><?= $filter_grade ?> - <?= $filter_branch ?></h3>

                        <table class="results-table">
                            <thead>
                                <tr>
                                    <th>Student Name</th>
                                    <th>Term 1</th>
                                    <th>Term 2</th>
                                    <th>Term 3</th>
                                    <?php if ($role == 'admin'): ?>
                                        <th>Action</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $stmt = $conn->prepare("SELECT * FROM student_marks WHERE grade=? AND branch=? ORDER BY student_name ASC");
                                $stmt->bind_param("ss", $filter_grade, $filter_branch);
                                $stmt->execute();
                                $res = $stmt->get_result();
                                ?>

                                <?php if ($res->num_rows > 0): ?>
                                    <?php while ($row = $res->fetch_assoc()): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($row['student_name']) ?></td>
                                            <td><?= htmlspecialchars($row['term1']) ?></td>
                                            <td><?= htmlspecialchars($row['term2']) ?></td>
                                            <td><?= htmlspecialchars($row['term3']) ?></td>
                                            <?php if ($role == 'admin'): ?>
                                                <td>
                                                    <form method="post" style="display:inline;">
                                                        <input type="hidden" name="delete_id" value="<?= $row['id'] ?>">
                                                        <button type="submit" name="delete_marks" style="background-color: #dc3545; color:white; padding: 5px 10px; border: none; cursor: pointer;">
                                                            Delete
                                                        </button>
                                                    </form>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="<?= $role == 'admin' ? '5' : '4' ?>">No marks found for this selection.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                </div>
            </div>

     <div id="library-view" style="display: none;">
    <div class="container">
        <h2>📚 Study Library</h2>

        <?php if($role === 'admin'): ?>
        <div class="library-section">
            <h3>➕ Upload New Study Material (PDF)</h3>
            <?php if(isset($_SESSION['message'])) { echo $_SESSION['message']; unset($_SESSION['message']); } ?>
            <form method="post" enctype="multipart/form-data">
                <input type="text" name="title" placeholder="Title of Material" required> <BR><BR>
                <select name="grade" required>
                    <option value="">-- Select Grade --</option>
                    <option value="Grade-10">Grade-10</option>
                    <option value="Grade-11">Grade-11</option>
                </select> <BR><BR>
                <input type="file" name="pdf" accept="application/pdf" required> <BR><BR>
                <button type="submit" name="upload_pdf" style="#6c63ff;">Upload PDF</button>
            </form>
            <hr>
        </div>
        <?php endif; ?>

        <div class="library-section">
            <h3>📖 Available Materials</h3>
            <label>Filter by Grade:</label>
            <select id="studentGrade" onchange="showPDFs()">
                <option value="">Select Grade</option>
                <option value="Grade-10">Grade-10</option>
                <option value="Grade-11">Grade-11</option>
            </select> <BR><BR>

            <div class="library-grid" id="pdfList">
                <p>Select a grade to view available study materials.</p>
            </div>
                </div>
            </div>
        </div>



            <div id="videos-view" style="display: none;">
                <div class="card">
                    <h2>📹 Videos</h2>

                    <?php if ($role === 'admin'): ?>
                        <!-- Admin Upload Form -->
                        <form action="upload_video.php" method="post" enctype="multipart/form-data">
                            <label>Video Title:</label>
                            <input type="text" name="title" placeholder="Enter video title" required>
                            <label>Select Video:</label>
                            <input type="file" name="video_file" accept="video/*" required>
                            <button type="submit">Upload Video</button>
                        </form>
                    <?php endif; ?>
                    <br><br>
                    <!-- Video List -->
                    <div id="videoList">
                        <?php
                        $videos = $conn->query("SELECT * FROM videos ORDER BY uploaded_at DESC");
                        if($videos->num_rows > 0){
                            while($video = $videos->fetch_assoc()){
                                echo '<div class="video-item">';
                                echo '<h4>'.$video['title'].'</h4>';
                                echo '<video width="800" height="240" controls>';
                                echo '<source src="uploads/videos/'.$video['filename'].'" type="video/mp4">';
                                echo 'Your browser does not support the video tag.';
                                echo '</video>';

                                // Delete button for admin
                                if($role === 'admin'){
                                    echo '<form action="delete_video.php" method="post" style="margin-top: 5px;">';
                                    echo '<input type="hidden" name="video_id" value="'.$video['id'].'">';
                                    echo '<button type="submit" onclick="return confirm(\'Are you sure you want to delete this video?\');">Delete</button>';
                                    echo '</form>';
                                }

                                echo '</div>';
                            }
                        } else {
                            echo '<p>No videos uploaded yet.</p>';
                        }
                        ?>
                    </div>
                </div>
            </div>

        </main>

        <aside class="right-panel">
            <div class="panel-card user-profile" style=" background: linear-gradient(to right, #6c63ff, #8a2be2);">
                <div class="user-info">
                   <h1 style="color:white"> GRADE - 10 & 11</h1>
                </div>
            </div>

            <div class="panel-card calendar-card">
                <div class="calendar-header">
                    <button id="prevMonth"><i class="fas fa-chevron-left"></i></button>
                    <h4 id="currentMonthYear">October 2024</h4>
                    <button id="nextMonth"><i class="fas fa-chevron-right"></i></button>
                </div>
                <div class="calendar-days">
                    <span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span>
                </div>
                <div class="calendar-grid" id="calendarGrid">
                </div>
            </div>
            <div class="panel-card upcoming-classes" style="background: #c5d9f258; border:1px solid #e2b309ff">
                <h4 style="color: #e2b309ff;">Upcoming Classes</h4>
                <p style="font-size: 0.9em; color: #777; margin-bottom: 10px;">Next 3 days schedule.</p>
                <?php
                    $today = date('Y-m-d');
                    // Fetch all schedules for today and the next two days
                    $upcoming_query = $conn->prepare("SELECT * FROM schedule WHERE date >= ? ORDER BY date ASC, time ASC LIMIT 3");
                    $upcoming_query->bind_param("s", $today);
                    $upcoming_query->execute();
                    $upcoming_result = $upcoming_query->get_result();
                ?>

                <ul style="list-style: none; padding: 0;">
                    <?php if ($upcoming_result->num_rows > 0): ?>
                        <?php while ($class = $upcoming_result->fetch_assoc()): ?>
                            <li style="border-left: 3px solid var(--secondary-color); padding-left: 10px; margin-bottom: 15px;">
                                <h5 style="margin: 0; font-size: 1em; color: var(--text-color);"><?php echo htmlspecialchars($class['class']); ?></h5>
                                <p style="margin: 0; font-size: 0.8em; color: #555;"><?php echo date('M d', strtotime($class['date'])) . " - " . htmlspecialchars($class['time']); ?></p>
                                <p style="margin: 0; font-size: 0.8em; color: #555;">Teacher: <?php echo htmlspecialchars($class['teacher']); ?></p>
                            </li>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <li style="font-size: 0.9em; color: #777;">No upcoming classes found.</li>
                    <?php endif; ?>
                </ul>
            </div>

         
        </aside>

    </div>
    
    <?php echo $flash_message; ?>

   

<script>
    // PHP variable passed to JavaScript
    const ASSIGNMENT_DATA = <?= $assignmentChartData ?? '{}' ?>;
    const ALL_BRANCH_CHART_DATA = <?= $allChartDataJson ?? '{}' ?>; 
    const INITIAL_CHART_BRANCH = '<?= $initial_chart_branch ?>'; // FIX: New variable for sticky branch
    
    // Chart instances
    let progressChartInstance;
    let assignmentChartInstance;
    let achievementChartInstance;
    
    // --- Helper function for dynamic view switching ---
    function showView(viewId) {
        document.querySelectorAll(".main-content > div").forEach(view => {
            view.style.display = "none";
        });
        const targetView = document.getElementById(viewId);
        if (targetView) {
            targetView.style.display = "block";
        }
        // Update active class on sidebar
        document.querySelectorAll(".sidebar-nav li").forEach(li => li.classList.remove("active"));
        const activeLi = document.querySelector(`.sidebar-nav li[data-view="${viewId.replace('-view', '')}"]`);
        if (activeLi) {
            activeLi.classList.add("active");
        }
    }

        function createProgressChart(branchData) {
        const ctx = document.getElementById('progressChart').getContext('2d');
        if (progressChartInstance) {
            progressChartInstance.destroy();
        }
        
        // Ensure data is an array of values in the correct order for the chart
        const progressLabels = Object.keys(branchData.progress);
        const progressValues = Object.values(branchData.progress);

        progressChartInstance = new Chart(ctx, {
            type: 'line',
            data: {
                labels: progressLabels,
                datasets: [{
                    label: 'Class Average Progress (%)',
                    data: progressValues,
                    borderColor: '#6c63ff',
                    backgroundColor: 'rgba(108, 99, 255, 0.2)',
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        min: 0,
                        max: 100,
                        title: {
                            display: true,
                            text: 'Average Score (%)'
                        }
                    },
                    x: {
                        ticks: {
                            maxRotation: 45,
                            minRotation: 45
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false,
                    }
                }
            }
        });
    }
    
    function createAchievementChart(branchData) {
        const ctx = document.getElementById('achievementChart').getContext('2d');
        if (achievementChartInstance) {
            achievementChartInstance.destroy();
        }
        
        const achievementLabels = Object.keys(branchData.achievement);
        const achievementValues = Object.values(branchData.achievement);

        achievementChartInstance = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: achievementLabels,
                datasets: [{
                    data: achievementValues,
                    backgroundColor: ['#6c63ff', '#f7b731', '#ff6b6b'],
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right',
                    },
                    title: {
                        display: false
                    }
                }
            }
        });
        
        // Update the hardcoded list next to the chart
        const statsList = document.querySelector('.card.statistics .stats-list');
        const dots = ['high-achievers', 'medium-achievers', 'low-achievers'];
        statsList.innerHTML = achievementLabels.map((label, index) => {
            return `<li><span class="dot ${dots[index]}"></span> ${achievementValues[index]}% ${label}</li>`;
        }).join('');
    }
    
    function updateCharts(selectedBranch) {
        // Fallback to 'all' if the selected branch is invalid or null
        const branchData = ALL_BRANCH_CHART_DATA[selectedBranch] || ALL_BRANCH_CHART_DATA['all'];
        
        createAchievementChart(branchData);
        createProgressChart(branchData);
    }

    // --- Student View Dynamic Content (Simulated - Kept from previous working version) --- 
 const allStudents = <?= json_encode($students_array) ?>;
const branchCounts = <?= json_encode($branch_counts) ?>;
const isAdmin = <?= json_encode($isAdmin) ?>;

let selectedBranch = null;

function renderStudentLocations() {
    const studentListDiv = document.getElementById('studentList');
    const studentsTitle = document.getElementById('studentsTitle');
    const studentsSubheading = document.getElementById('studentsSubheading');
    const gradeFilterContainer = document.getElementById('gradeFilterContainer');

    studentsTitle.textContent = 'Students';
    studentsSubheading.textContent = 'Click a branch to view the students in that area.';
    studentListDiv.innerHTML = '';
    gradeFilterContainer.style.display = 'none';
    studentListDiv.style.gridTemplateColumns = 'repeat(auto-fill, minmax(250px, 1fr))';

    const branches = ['Colombo', 'Kegalle', 'Kaluthara'];

    branches.forEach(branch => {
        let count = branchCounts[branch] || 0;
        const card = document.createElement('div');
        card.classList.add('location-card');
        card.innerHTML = `
            <h3><i class="fas fa-map-marker-alt" style="color: var(--primary-color);"></i> ${branch}</h3>
            <p>${count} Student${count !== 1 ? 's' : ''}</p>
        `;
        card.addEventListener('click', () => renderStudentDetails(branch));
        studentListDiv.appendChild(card);
    });
}

function renderStudentDetails(branch) {
    selectedBranch = branch;
    const studentListDiv = document.getElementById('studentList');
    const studentsTitle = document.getElementById('studentsTitle');
    const studentsSubheading = document.getElementById('studentsSubheading');
    const gradeFilterContainer = document.getElementById('gradeFilterContainer');

    studentsTitle.innerHTML = `<i class="fas fa-arrow-left" style="cursor:pointer;margin-right:10px;" onclick="renderStudentLocations()"></i> Students in ${branch}`;
    studentsSubheading.textContent = `List of students currently enrolled at the ${branch} branch.`;
    studentListDiv.innerHTML = '';
    gradeFilterContainer.style.display = 'block';
    document.getElementById('gradeFilter').value = 'All';

    showStudents(branch, 'All');
}

function filterStudentsByGrade() {
    const selectedGrade = document.getElementById('gradeFilter').value;
    showStudents(selectedBranch, selectedGrade);
}

function showStudents(branch, gradeFilter) {
    const studentListDiv = document.getElementById('studentList');
    studentListDiv.innerHTML = '';

    const filtered = allStudents.filter(student => 
        student.branch === branch && (gradeFilter === 'All' || student.grade === gradeFilter)
    );

    if (filtered.length === 0) {
        studentListDiv.innerHTML = `<p>No students found for this selection.</p>`;
        return;
    }

    filtered.forEach(student => {
        const card = document.createElement('div');
        card.classList.add('student-detail-card');
        card.innerHTML = `
            <img src="https://via.placeholder.com/80/6c63ff/ffffff?text=${student.name.charAt(0)}" alt="${student.name}">
            <h4>${student.name}</h4>
            <p>${student.grade}</p>
            <p style="color:var(--secondary-color)">${student.branch}</p>
        `;

        // ✅ Delete Button for Admin Only
        if (isAdmin) {
            const deleteBtn = document.createElement('button');
            deleteBtn.textContent = 'Delete';
            deleteBtn.style.background = '#e74c3c';
            deleteBtn.style.color = '#fff';
            deleteBtn.style.border = 'none';
            deleteBtn.style.padding = '5px 10px';
            deleteBtn.style.marginTop = '8px';
            deleteBtn.style.cursor = 'pointer';
            deleteBtn.onclick = () => deleteStudent(student.id);
            card.appendChild(deleteBtn);
        }

        studentListDiv.appendChild(card);
    });
}

function deleteStudent(id) {
    if (confirm('Are you sure you want to delete this student?')) {
        fetch('delete_student.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'id=' + id
        })
        .then(response => response.text())
        .then(data => {
            alert(data);
            location.reload(); // Refresh to update list
        })
        .catch(error => console.error('Error:', error));
    }
}
    // --- Library PDF Fetcher (AJAX Simulation) --- 
    function showPDFs() {
    const grade = document.getElementById('studentGrade').value;
    const pdfListDiv = document.getElementById('pdfList');

    if (!grade) {
        pdfListDiv.innerHTML = '<p>Select a grade to view available study materials.</p>';
        return;
    }

    fetch('fetch_library.php?grade=' + grade)
    .then(res => res.json())
    .then(data => {
        let html = '';
        if(data.length > 0) {
            data.forEach(pdf => {
                html += `<div class="library-item">
                            <h4><i class="fas fa-file-pdf" style="color:#ff6b6b;"></i> ${pdf.title}</h4>
                            <a href="uploads/library/${pdf.filename}" target="_blank">View PDF</a>`;
                if ('<?php echo $role; ?>' === 'admin') {
                    html += `<form method="post" style="display:inline;">
                                <input type="hidden" name="pdf_id" value="${pdf.id}">
                                <button type="submit" name="delete_pdf" style="background:red;color:white;">Delete</button>
                             </form>`;
                }
                html += `</div>`;
            });
        } else {
            html = '<p>No study materials found for this grade.</p>';
        }
        pdfListDiv.innerHTML = html;
    })
    .catch(err => {
        pdfListDiv.innerHTML = '<p>Error fetching materials.</p>';
        console.error(err);
    });
}


    // --- Calendar Functionality --- 
    const calendarGrid = document.getElementById('calendarGrid');
    const currentMonthYear = document.getElementById('currentMonthYear');
    const prevMonthButton = document.getElementById('prevMonth');
    const nextMonthButton = document.getElementById('nextMonth');

    let date = new Date();
    let currentYear = date.getFullYear();
    let currentMonth = date.getMonth();
    const occupiedDays = ['2024-10-15', '2024-10-22', '2024-11-05']; 

    const renderCalendar = () => {
        const firstDayOfMonth = new Date(currentYear, currentMonth, 1).getDay(); // 0 = Sunday
        const lastDateOfMonth = new Date(currentYear, currentMonth + 1, 0).getDate();
        const lastDateOfPrevMonth = new Date(currentYear, currentMonth, 0).getDate();

        currentMonthYear.innerHTML = new Date(currentYear, currentMonth).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });

        let datesHtml = '';
        
        for (let i = firstDayOfMonth; i > 0; i--) {
            datesHtml += `<div class="date inactive" style="opacity: 0.5;">${lastDateOfPrevMonth - i + 1}</div>`;
        }

        for (let i = 1; i <= lastDateOfMonth; i++) {
            const dateString = `${currentYear}-${String(currentMonth + 1).padStart(2, '0')}-${String(i).padStart(2, '0')}`;
            let className = 'date';
            
            if (i === new Date().getDate() && currentMonth === new Date().getMonth() && currentYear === new Date().getFullYear()) {
                className += ' current-day';
            }

            if (occupiedDays.includes(dateString)) {
                 className += ' occupied-day';
            }

            datesHtml += `<div class="${className}" data-date="${dateString}">${i}</div>`;
        }

        calendarGrid.innerHTML = datesHtml;
    };

    prevMonthButton.addEventListener('click', () => {
        currentMonth--;
        if (currentMonth < 0) {
            currentMonth = 11;
            currentYear--;
        }
        renderCalendar();
    });

    nextMonthButton.addEventListener('click', () => {
        currentMonth++;
        if (currentMonth > 11) {
            currentMonth = 0;
            currentYear++;
        }
        renderCalendar();
    });

    // --- Main Document Ready Logic ---
    document.addEventListener('DOMContentLoaded', () => {
        renderCalendar();
        renderStudentLocations();
        
        const branchSelectCharts = document.getElementById('branch-select-charts');// 2. Initialize dynamic charts with the branch selected after submission
        updateCharts(INITIAL_CHART_BRANCH); 
        
        // 3. Event listener for the new branch selector
        branchSelectCharts.addEventListener('change', (e) => {
            const selectedBranch = e.target.value;
            updateCharts(selectedBranch);
        });

        // Sidebar Navigation Logic
        document.querySelectorAll(".sidebar-nav li").forEach(item => {
            item.addEventListener("click", function(e) {
                e.preventDefault();

                // Hide all views
                document.querySelectorAll(".main-content > div").forEach(view => {
                    view.style.display = "none";
                });

                // Show the selected view
                const viewName = this.getAttribute("data-view");
                const targetView = document.getElementById(viewName + "-view");
                if (targetView) {
                    targetView.style.display = "block";
                }

                // Update active class
                document.querySelectorAll(".sidebar-nav li").forEach(li => li.classList.remove("active"));
                this.classList.add("active");
                
                // Specific logic for Students view to reset/render locations
                if (viewName === 'students') {
                     if (currentView !== 'locations') {
                         renderStudentLocations();
                     }
                }
                
                // Specific logic for Library view to load initial content
                if (viewName === 'library') {
                    const studentGradeSelect = document.getElementById('studentGrade');
                    if (studentGradeSelect.value) {
                         showPDFs();
                    }
                }
            });
        });
        
        // Set dashboard as the default view
        showView('dashboard-view');
    });
    function append(value) {
    document.getElementById("display").value += value;
}

function clearDisplay() {
    document.getElementById("display").value = "";
}

function deleteChar() {
    let display = document.getElementById("display");
    display.value = display.value.slice(0, -1);
}

function calculate() {
    let display = document.getElementById("display");
    try {
        display.value = eval(display.value);
    } catch {
        display.value = "Error";
    }
}
const ctx = document.getElementById('marksBarChart').getContext('2d');

const marksBarChart = new Chart(ctx, {
    type: 'bar',
    data: {
        labels: <?= json_encode($labels) ?>,
        datasets: [
            {
                label: 'Term 1',
                data: <?= json_encode($term1_data) ?>,
                backgroundColor: '#0b046797',
            },
            {
                label: 'Term 2',
                data: <?= json_encode($term2_data) ?>,
                backgroundColor: 'rgba(213, 179, 8, 0.56)',
            },
            {
                label: 'Term 3',
                data: <?= json_encode($term3_data) ?>,
                backgroundColor: 'rgba(0, 119, 0, 0.56)',
            },
        ]
    },
    options: {
        responsive: true,
        plugins: {
            legend: {
                position: 'top',
            },
            title: {
                display: true,
                text: 'Student Term Marks'
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                max: 100
            }
        }
    }
});
document.querySelectorAll(".sidebar-nav li").forEach(item => {
    item.addEventListener("click", function(e) {
        e.preventDefault();
        const viewName = this.getAttribute("data-view");
        showView(viewName + "-view"); // e.g., videos-view
    });
});

</script>
</body>
</html>