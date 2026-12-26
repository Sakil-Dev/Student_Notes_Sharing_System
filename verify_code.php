<?php
session_start();
require_once "db.php";

$email = $_SESSION["reset_email"] ?? "";
if ($email === "") {
    header("Location: forgot_password.php");
    exit();
}

$error = "";
$dev_code = $_SESSION["dev_reset_code"] ?? "";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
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
    $code = trim($_POST["code"] ?? "");

    $stmt = mysqli_prepare($conn, "SELECT id, expires_at FROM password_resets WHERE email = ? AND code = ? ORDER BY id DESC LIMIT 1");
    mysqli_stmt_bind_param($stmt, "ss", $email, $code);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    if ($row = mysqli_fetch_assoc($res)) {
        if (strtotime($row["expires_at"]) >= time()) {
            $_SESSION["reset_verified"] = true;
            unset($_SESSION["dev_reset_code"]);
            mysqli_stmt_close($stmt);
            header("Location: reset_password.php");
            exit();
        } else {
            $error = "Verification code has expired! Please request a new one.";
        }
    } else {
        $error = "Invalid verification code!";
    }
    mysqli_stmt_close($stmt);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Notes | Verify Code</title>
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
        h1 { font-size: 25px; margin-bottom: 8px; text-align: center; }
        p.sub { font-size: 13.5px; color: rgba(255,255,255,0.88); margin-bottom: 18px; text-align: center; }
        .dev-box {
            background: rgba(255, 255, 255, 0.18);
            border: 1px dashed rgba(255, 255, 255, 0.65);
            padding: 10px 12px;
            border-radius: 10px;
            font-size: 13px;
            margin-bottom: 14px;
            text-align: center;
        }
        .error {
            background: rgba(255, 59, 59, 0.28);
            border: 1px solid rgba(255,255,255,0.4);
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
            font-size: 16px;
            letter-spacing: 4px;
            text-align: center;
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
        .back { text-align: center; margin-top: 16px; font-size: 13.5px; }
        .back a { color: #fff; font-weight: 700; text-decoration: underline; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Verify Code</h1>
        <p class="sub">Enter the 6-digit code sent to <strong><?php echo htmlspecialchars($email); ?></strong></p>

        <?php if (!empty($dev_code)): ?>
            <div class="dev-box">
                Localhost SMTP not configured. Test Code: <strong><?php echo htmlspecialchars($dev_code); ?></strong>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
            <label for="code">6-Digit Code</label>
            <input type="text" id="code" name="code" maxlength="6" pattern="\d{6}" placeholder="123456" required>
            <button type="submit">Verify Code</button>
        </form>

        <div class="back">
            <a href="forgot_password.php">Resend Code</a> | <a href="login.php">Login</a>
        </div>
    </div>
</body>
</html>