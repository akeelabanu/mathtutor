<?php
// Include the centralized database connection and session start logic
include __DIR__ . "/db.php"; //

// Form POST handling
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST['username'];
    // IMPORTANT: The code uses MD5. This is highly insecure and should be updated to use password_hash() in a real application.
    $password = md5($_POST['password']);
    
    // Use prepared statements for security against SQL Injection
    $sql = "SELECT username, role, branch FROM users WHERE username=? AND password=?"; //
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $username, $password);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        // Set session variables upon successful login
        $_SESSION['user'] = $row['username']; //
        $_SESSION['role'] = $row['role']; //
        $_SESSION['branch'] = $row['branch']; //
        
        // Redirect to the dashboard
        header("Location: dashboard.php");
        exit;
    } else {
        // Display error for invalid credentials
        echo "<script>alert('Invalid Username or Password');</script>";
    }
}
?>



<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Math Tuition Dashboard</title>
    <!-- Use the same Poppins font as the dashboard for consistency -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        /* Define the same color variables as the original dashboard for a cohesive look */
        :root {
            --bg-color: #f0f4f9;
            --card-bg: rgba(255, 255, 255, 0.5);
            --border-color: rgba(255, 255, 255, 0.2);
            --text-color: #333;
            --primary-color: #6c63ff;
            --secondary-color: #f7b731;
        }

        /* General styles for the body to center the login card */
        body {
            font-family: 'Poppins', sans-serif;
            background-color: var(--bg-color);
            color: var(--text-color);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            padding: 20px;
        }

        /* Container for the login card, with the same frosted-glass effect */
        .login-container {
            width: 100%;
            max-width: 450px;
            text-align: center;
            background: var(--card-bg);
            backdrop-filter: blur(15px); /* Stronger blur for a prominent effect */
            border-radius: 25px;
            border: 1px solid var(--border-color);
            padding: 40px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        /* Stylized "Math.Tutor" logo, consistent with the dashboard's design */
        .logo {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        /* Heading and subheading styles for the login form */
        .login-container h1 {
            font-size: 2rem;
            font-weight: 600;
            color: var(--text-color);
            margin-bottom: 0.5rem;
        }
        
        .login-container p {
            color: #777;
            margin-bottom: 2rem;
        }

        /* Styles for the input fields, matching the overall card design */
        .input-group {
            margin-bottom: 1.5rem;
            text-align: left;
        }

        .input-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #555;
        }

        .input-group input {
            width: 100%;
            padding: 14px 20px;
            border: 1px solid rgba(200, 200, 200, 0.5);
            border-radius: 12px;
            background-color: rgba(255, 255, 255, 0.7);
            font-size: 1rem;
            color: var(--text-color);
            transition: all 0.3s ease;
        }

        .input-group input:focus {
            outline: none;
            border-color: var(--primary-color);
            background-color: white;
            box-shadow: 0 0 0 3px rgba(108, 99, 255, 0.1);
        }

        /* Style the login button to match the primary color theme */
        .login-btn {
            width: 100%;
            padding: 15px;
            border: none;
            background-color: var(--primary-color);
            color: white;
            font-size: 1.1rem;
            font-weight: 600;
            border-radius: 12px;
            cursor: pointer;
            transition: background-color 0.3s ease, transform 0.2s ease;
        }

        .login-btn:hover {
            background-color: #4b44b3;
            transform: translateY(-2px);
        }

        /* Message box for errors or success, replacing alert() for better UI */
        #messageBox {
            margin-top: 20px;
            padding: 15px;
            border-radius: 12px;
            font-size: 0.9rem;
            display: none; /* Initially hidden */
            transition: opacity 0.3s ease;
        }

        .message-success {
            background-color: rgba(40, 167, 69, 0.1);
            color: #28a745;
            border: 1px solid #28a745;
        }

        .message-error {
            background-color: rgba(220, 53, 69, 0.1);
            color: #dc3545;
            border: 1px solid #dc3545;
        }

        /* Simple footer/branding section */
        .footer {
            margin-top: 2rem;
            font-size: 0.9rem;
            color: #999;
        }

        /* Responsive design for smaller screens */
        @media (max-width: 500px) {
            .login-container {
                padding: 30px 20px;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="logo">
            <i class="fas fa-calculator"></i>
            <span>Math.Tutor</span>
        </div>
        <h1>Welcome Back!</h1>
        <p>Please log in to access your dashboard.</p>
        
        <form method="post" action="login.php">
    <div class="input-group">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" placeholder="Enter your username" required>
    </div>
    <div class="input-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" placeholder="Enter your password" required>
    </div>
    <button type="submit" class="login-btn">Log In</button>
</form>
        <!-- Message box for user feedback -->
        <div id="messageBox" class="message-error"></div>

        <div class="footer">
            &copy; 2025 Math.Tutor
        </div>
    </div>

  
</body>
</html>
