
<?php
session_start();
require_once "db.php";

if ($_SERVER["REQUEST_METHOD"] === "GET" && isset($_SESSION["user_id"])) {
    $destination = ($_SESSION["role"] ?? "") === "admin" ? "admin.php" : "dashboard.php";
    header("Location: " . $destination);
    exit();
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Student Notes Sharing System</title>
   <link rel="stylesheet" href="style.css">
</head>
<body>

<div class="login-frame">

    <div class="study-panel">
        <img src="studydesk.png" alt="Study Desk">
    </div>

    <div class="form-panel">
        <div class="login-card">

            <h1>Welcome Back</h1>
            <p class="subtitle">Login to your student account</p>

            <form action="login.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

                <div class="field">
                    <label>Student Email / ID</label>
                    <div class="input-wrap">
                        <input type="text" name="email"
                               placeholder="Enter your email or ID" required>
                    </div>
                </div>

                <div class="field">
                    <label>Password</label>
                    <div class="input-wrap">
                        <input type="password" name="password"
                               placeholder="Enter password" required>
                    </div>
                </div>

                <div class="form-options">
                    <label class="remember">
                        <input type="checkbox" name="remember">
                        Remember me
                    </label>
                    <a href="forgot_password.php" class="forgot-link">Forgot Password?</a>
                </div>

                <button type="submit" class="login-button">
                    Sign In
                </button>

            </form>

            <div class="divider">
                <span></span>
                <b>OR</b>
                <span></span>
            </div>

            <p class="register-text">
                Don't have an account?
                <a href="register.php">Create Account</a>
            </p>

        </div>
    </div>

</div>

</body>
</html>
