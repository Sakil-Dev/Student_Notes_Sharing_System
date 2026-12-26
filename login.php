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

$error = "";
$success = $_SESSION["password_reset_success"] ?? "";
unset($_SESSION["password_reset_success"]);

if (($_GET["registered"] ?? "") === "success") {
    $success = "Account created successfully. You can now sign in.";
}

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    )
) {
    $error = "Invalid request. Please try again.";
} elseif ($_SERVER["REQUEST_METHOD"] == "POST") {

    $email = trim($_POST["email"]);
    $password = $_POST["password"];

    $sql = "SELECT * FROM users WHERE email = ? OR student_id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "ss", $email, $email);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if (mysqli_num_rows($result) == 1) {

        $user = mysqli_fetch_assoc($result);

        if (password_verify($password, $user["password_hash"])) {

            if (!session_regenerate_id(true)) {
                $error = "Unable to start a secure session. Please try again.";
            } else {
                $remember = isset($_POST["remember"]) && $_POST["remember"] === "on";
                $rememberUpdated = $remember
                    ? create_remember_token($conn, (int)$user["id"])
                    : revoke_remember_token($conn);

                if (!$rememberUpdated) {
                    $error = "Could not update Remember Me settings. Please check the database setup and try again.";
                } else {
                    $_SESSION["user_id"] = $user["id"];
                    $_SESSION["full_name"] = $user["full_name"];
                    $_SESSION["student_id"] = $user["student_id"];
                    $_SESSION["email"] = $user["email"];
                    $_SESSION["role"] = $user["role"];
                    $_SESSION["academic_term_id"] = $user["academic_term_id"];

                    if ($user["role"] === "admin") {
                        header("Location: admin.php");
                        exit();
                    }

                    header("Location: dashboard.php");
                    exit();
                }
            }
        } else {
            $error = "Incorrect Password!";
        }
    } else {
        $error = "Account Not Found!";
    }

    mysqli_stmt_close($stmt);
}
?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Student Notes | Login</title>
    <link rel="stylesheet" href="style.css" />
</head>

<body>
    <main class="login-frame">

        <!-- Left visual panel -->
        <section class="study-panel" aria-label="Student Notes study space">
            <img
                src="Student Notesbook.png"
                alt="A colorful study desk with books, plants and handwritten study notes" />
        </section>

        <!-- Right login panel -->
        <section class="form-panel">
            <div class="login-card">

                <img
                    class="notebook"
                    src="open-notebook.png"
                    alt="Hand-drawn open notebook" />

                <h1>Welcome Back!</h1>
                <p class="subtitle">Sign in to continue your learning journey.</p>

                <?php if (!empty($error)): ?>
                    <p class="error-msg"><?php echo htmlspecialchars($error); ?></p>
                <?php endif; ?>

                <form action="" method="post">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8"); ?>" />

                    <!-- Email / Student ID Field -->
                    <div class="field">
                        <label for="email">Student Email / ID</label>
                        <div class="input-wrap">
                            <span class="field-icon" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="3" y="5" width="18" height="14" rx="2" />
                                    <path d="m3 7 9 6 9-6" />
                                </svg>
                            </span>
                            <input
                                type="text"
                                id="email"
                                name="email"
                                placeholder="Enter your email or student ID"
                                required />
                        </div>
                    </div>

                    <!-- Password Field -->
                    <div class="field">
                        <div class="password-label">
                            <label for="password">Password</label>
                        </div>
                        <div class="input-wrap">
                            <span class="field-icon" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="4" y="10" width="16" height="11" rx="2" />
                                    <path d="M8 10V7a4 4 0 0 1 8 0v3" />
                                    <circle cx="12" cy="15" r="1" />
                                </svg>
                            </span>
                            <input
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Enter your password"
                                required />
                            <button type="button" class="toggle-password" id="togglePassword" aria-label="Show password">
                                <svg id="eyeIcon" xmlns="http://www.w3.org/2000/svg" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Remember Me and Forgot Password -->
                    <?php if ($success !== ""): ?>
                        <div class="success-banner" role="status">
                            <?php echo htmlspecialchars($success); ?>
                        </div>
                    <?php endif; ?>
                    <div class="form-options">
                        <label class="remember">
                            <input type="checkbox" name="remember" />
                            <span>Remember me</span>
                        </label>
                        <a href="forgot_password.php" class="forgot-link">Forgot Password?</a>
                    </div>

                    <!-- Login Button -->
                    <button class="login-button" type="submit">
                        <span>Login</span>
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5 12h14" />
                            <path d="m13 6 6 6-6 6" />
                        </svg>
                    </button>

                </form>

                <!-- OR Divider -->
                <div class="divider">
                    <span></span>
                    <b>OR</b>
                    <span></span>
                </div>

                <!-- Register Link -->
                <p class="register-text">
                    Don't have an account?
                    <a href="register.php">Create Account</a>
                </p>

                <!-- Footer -->
                <div class="card-footer">
                    <span></span>
                    Student Notes Sharing System
                    <span></span>
                </div>

            </div>
        </section>

    </main>

    <script>
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');
        const eyeIcon = document.getElementById('eyeIcon');
        const successBanner = document.querySelector('.success-banner');

        if (successBanner) {
            window.setTimeout(() => successBanner.remove(), 5000);
        }

        togglePassword.addEventListener('click', function() {
            const isPassword = passwordInput.getAttribute('type') === 'password';
            passwordInput.setAttribute('type', isPassword ? 'text' : 'password');

            if (isPassword) {
                eyeIcon.innerHTML = `
                <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/>
                <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/>
                <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/>
                <line x1="2" x2="22" y1="2" y2="22"/>
            `;
            } else {
                eyeIcon.innerHTML = `
                <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/>
                <circle cx="12" cy="12" r="3"/>
            `;
            }
        });
    </script>
</body>

</html>