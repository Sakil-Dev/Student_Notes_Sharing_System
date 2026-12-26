<?php
session_start();
require_once "db.php";

$email = $_SESSION["reset_email"] ?? "";
$verified = $_SESSION["reset_verified"] ?? false;

if ($email === "" || !$verified) {
    header("Location: forgot_password.php");
    exit();
}

$error = "";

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
    $new_pass = $_POST["password"] ?? "";
    $confirm_pass = $_POST["confirm_password"] ?? "";

    if (strlen($new_pass) < 6) {
        $error = "Password must be at least 6 characters!";
    } elseif ($new_pass !== $confirm_pass) {
        $error = "Passwords do not match!";
    } else {
        $new_hash = password_hash($new_pass, PASSWORD_DEFAULT);

        if (!mysqli_begin_transaction($conn)) {
            $error = "Could not update the password. Please try again.";
        } else {
            $upd = mysqli_prepare($conn, "UPDATE users SET password_hash = ? WHERE email = ?");
            $revoke = mysqli_prepare(
                $conn,
                "DELETE rt FROM remember_tokens rt
                 INNER JOIN users u ON u.id = rt.user_id
                 WHERE u.email = ?"
            );
            $del = mysqli_prepare($conn, "DELETE FROM password_resets WHERE email = ?");

            if (!$upd || !$revoke || !$del) {
                error_log("Password reset transaction prepare failed: " . mysqli_error($conn));
                mysqli_rollback($conn);

                if ($upd) {
                    mysqli_stmt_close($upd);
                }
                if ($revoke) {
                    mysqli_stmt_close($revoke);
                }
                if ($del) {
                    mysqli_stmt_close($del);
                }

                $error = "Could not update the password. Please check the database setup and try again.";
            } else {
                mysqli_stmt_bind_param($upd, "ss", $new_hash, $email);
                mysqli_stmt_bind_param($revoke, "s", $email);
                mysqli_stmt_bind_param($del, "s", $email);

                $updated = mysqli_stmt_execute($upd);
                $tokensRevoked = $updated && mysqli_stmt_execute($revoke);
                $resetCodesDeleted = $tokensRevoked && mysqli_stmt_execute($del);

                if ($resetCodesDeleted && mysqli_commit($conn)) {
                    mysqli_stmt_close($upd);
                    mysqli_stmt_close($revoke);
                    mysqli_stmt_close($del);

                    unset($_SESSION["reset_email"], $_SESSION["reset_verified"], $_SESSION["dev_reset_code"]);
                    $_SESSION["password_reset_success"] = "Password updated successfully! Please login.";

                    header("Location: login.php");
                    exit();
                }

                error_log("Password reset transaction failed: " . mysqli_error($conn));
                mysqli_rollback($conn);
                mysqli_stmt_close($upd);
                mysqli_stmt_close($revoke);
                mysqli_stmt_close($del);
                $error = "Could not update the password. Please try again.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Notes | Reset Password</title>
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
        .error {
            background: rgba(255, 59, 59, 0.28);
            border: 1px solid rgba(255,255,255,0.4);
            padding: 10px 12px;
            border-radius: 10px;
            font-size: 13.5px;
            margin-bottom: 14px;
            text-align: center;
        }
        label { display: block; font-size: 14px; font-weight: 600; margin-bottom: 6px; }
        input {
            width: 100%;
            height: 45px;
            padding: 0 14px;
            border-radius: 10px;
            border: 1.5px solid rgba(255,255,255,0.65);
            background: rgba(255,255,255,0.96);
            color: #142b63;
            font-size: 14.5px;
            outline: none;
            margin-bottom: 14px;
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
            margin-top: 4px;
        }
        button:hover { background: #142b63; color: #fff; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Set New Password</h1>
        <p class="sub">Account: <strong><?php echo htmlspecialchars($email); ?></strong></p>

        <?php if (!empty($error)): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
            <label for="password">New Password</label>
            <input type="password" id="password" name="password" placeholder="Enter new password" required>

            <label for="confirm_password">Confirm New Password</label>
            <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm new password" required>

            <button type="submit">Update Password</button>
        </form>
    </div>
</body>
</html>