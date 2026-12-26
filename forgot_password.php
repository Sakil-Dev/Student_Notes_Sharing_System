<?php
session_start();
require_once "db.php";

$phpmailer_loaded = false;
if (file_exists(__DIR__ . "/vendor/autoload.php")) {
    require_once __DIR__ . "/vendor/autoload.php";
    $phpmailer_loaded = class_exists(\PHPMailer\PHPMailer\PHPMailer::class);
} elseif (file_exists(__DIR__ . "/PHPMailer/src/PHPMailer.php")) {
    require_once __DIR__ . "/PHPMailer/src/Exception.php";
    require_once __DIR__ . "/PHPMailer/src/PHPMailer.php";
    require_once __DIR__ . "/PHPMailer/src/SMTP.php";
    $phpmailer_loaded = true;
}

define("SMTP_HOST", "smtp.gmail.com");
define("SMTP_PORT", 587);
define("SMTP_FROM_NAME", "Student Notes Sharing System");

$error = "";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function send_reset_code_email(
    string $to_email,
    string $code,
    bool $phpmailer_loaded,
    string $smtp_user,
    string $smtp_pass,
    string &$err_msg
): bool {
    if (!$phpmailer_loaded) {
        $err_msg = "PHPMailer is not installed.";
        return false;
    }
    if ($smtp_user === "" || $smtp_pass === "") {
        $err_msg = "SMTP credentials are not configured.";
        return false;
    }

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtp_user;
        $mail->Password   = str_replace(" ", "", $smtp_pass);
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;

        $mail->setFrom($smtp_user, SMTP_FROM_NAME);
        $mail->addAddress($to_email);

        $mail->isHTML(true);
        $mail->Subject = "Password Reset Code - Student Notes Sharing System";
        $mail->Body    = "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b;'>
                <h2 style='margin-bottom: 8px; color: #216cf5;'>Password Reset Verification</h2>
                <p>Use the 6-digit verification code below to reset your password (valid for 10 minutes):</p>
                <div style='font-size: 28px; font-weight: bold; letter-spacing: 6px; padding: 12px 18px; background: #f1f5f9; border-radius: 8px; display: inline-block; margin: 10px 0; color: #0f172a;'>
                    {$code}
                </div>
                <p style='font-size: 13px; color: #64748b;'>If you did not request a password reset, please ignore this email.</p>
            </div>
        ";

        $mail->send();
        return true;
    } catch (\Exception $e) {
        error_log("Password reset email delivery failed: " . $e->getMessage());
        $err_msg = "Email delivery failed.";
        return false;
    }
}

$smtp_user = trim((string)(getenv("STUDENT_NOTES_SMTP_USER") ?: "your@gmail.com"));
$smtp_pass = (string)(getenv("STUDENT_NOTES_SMTP_PASS") ?: "0000 0000 0000 0000");

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    )
) {
    $error = "Invalid request. Please try again.";
} elseif ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"] ?? "");

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address!";
    } else {
        $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if (mysqli_fetch_assoc($result)) {
            $code = (string)random_int(100000, 999999);
            $expires_at = date("Y-m-d H:i:s", time() + 600);

            $del = mysqli_prepare($conn, "DELETE FROM password_resets WHERE email = ?");
            mysqli_stmt_bind_param($del, "s", $email);
            mysqli_stmt_execute($del);
            mysqli_stmt_close($del);

            $ins = mysqli_prepare($conn, "INSERT INTO password_resets (email, code, expires_at) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($ins, "sss", $email, $code, $expires_at);
            mysqli_stmt_execute($ins);
            mysqli_stmt_close($ins);

            $_SESSION["reset_email"] = $email;

            $mail_err = "";
            if (send_reset_code_email(
                $email,
                $code,
                $phpmailer_loaded,
                $smtp_user,
                $smtp_pass,
                $mail_err
            )) {
                header("Location: verify_code.php?sent=1");
                exit();
            } else {
                $error = "Failed to send email: " . $mail_err;
            }
        } else {
            $error = "No account found with this email address!";
        }

        mysqli_stmt_close($stmt);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Notes | Forgot Password</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 18px;
            font-family: "Segoe UI", Arial, sans-serif;
            background: #f0f2f5;
        }
        .card {
            width: 100%;
            max-width: 420px;
            padding: 32px 28px;
            border-radius: 20px;
            background: linear-gradient(135deg, #216cf5, #8848f5);
            color: #fff;
            box-shadow: 0 20px 50px rgba(20, 43, 99, 0.22);
        }
        h1 { font-size: 26px; margin-bottom: 8px; text-align: center; }
        p.sub { font-size: 14px; color: rgba(255,255,255,0.88); margin-bottom: 22px; text-align: center; }
        .error {
            background: rgba(220, 38, 38, 0.32);
            border: 1px solid rgba(255,255,255,0.45);
            padding: 10px 12px;
            border-radius: 10px;
            font-size: 13.5px;
            margin-bottom: 14px;
            text-align: center;
        }
        label { display: block; font-size: 14px; font-weight: 600; margin-bottom: 7px; }
        input {
            width: 100%;
            height: 46px;
            padding: 0 14px;
            border-radius: 10px;
            border: 1.5px solid rgba(255,255,255,0.65);
            background: rgba(255,255,255,0.96);
            color: #142b63;
            font-size: 14.5px;
            outline: none;
            margin-bottom: 18px;
        }
        button {
            width: 100%;
            height: 48px;
            border: 0;
            border-radius: 11px;
            background: #fff;
            color: #216cf5;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
        }
        button:hover { background: #142b63; color: #fff; }
        .back { text-align: center; margin-top: 18px; font-size: 13.5px; }
        .back a { color: #fff; font-weight: 700; text-decoration: underline; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Forgot Password?</h1>
        <p class="sub">Enter your registered Gmail address to get a verification code.</p>

        <?php if (!empty($error)): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
            <label for="email">University / Student Email</label>
            <input type="email" id="email" name="email" placeholder="Enter your email" required>
            <button type="submit">Send Verification Code</button>
        </form>

        <div class="back">
            <a href="login.php">Back to Login</a>
        </div>
    </div>
</body>
</html>