<?php
session_start();
require_once "db.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$phpmailer_loaded = false;
if (file_exists(__DIR__ . "/vendor/autoload.php")) {
    require_once __DIR__ . "/vendor/autoload.php";
    $phpmailer_loaded = class_exists(\PHPMailer\PHPMailer\PHPMailer::class);
}

// Configure real Gmail SMTP credentials (environment variables first, fallback to direct values below)
$smtp_user     = trim((string)(getenv("STUDENT_NOTES_SMTP_USER") ?: "your-admin-gmail@gmail.com"));
$smtp_pass     = (string)(getenv("STUDENT_NOTES_SMTP_PASS") ?: "your-16-digit-gmail-app-password");
$support_email = trim((string)(getenv("STUDENT_NOTES_SUPPORT_EMAIL") ?: $smtp_user));

$student_name  = $_SESSION['full_name'] ?? "";
$student_id    = $_SESSION['student_id'] ?? "";
$student_email = $_SESSION['email'] ?? "";
$user_id       = (int)($_SESSION['user_id'] ?? 0);

$success_msg = "";
$error_msg   = "";

$name    = $student_name;
$id_no   = $student_id;
$email   = $student_email;
$subject = "";
$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error_msg = "Invalid request. Please try again.";
    } else {
        $name    = trim($_POST['name'] ?? '');
        $id_no   = trim($_POST['student_id'] ?? '');
        $email   = trim($_POST['email'] ?? '');
        $subject = trim($_POST['subject'] ?? '');
        $message = trim($_POST['message'] ?? '');

        if ($name === "" || $email === "" || $subject === "" || $message === "") {
            $error_msg = "Please fill in all required fields.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_msg = "Please enter a valid email address.";
        } else {
            $sql = "INSERT INTO support_messages (user_id, full_name, student_id, email, subject, message, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())";
            $stmt = mysqli_prepare($conn, $sql);
            $db_saved = false;

            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "isssss", $user_id, $name, $id_no, $email, $subject, $message);
                $db_saved = mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }

            $mail_sent = false;
            $has_real_creds = ($smtp_user !== "" && $smtp_pass !== "" && $support_email !== "");

            if ($phpmailer_loaded && $has_real_creds) {
                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
                try {
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = $smtp_user;
                    $mail->Password   = preg_replace('/\s+/', '', $smtp_pass);
                    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;
                    $mail->CharSet    = 'UTF-8';

                    $mail->setFrom($smtp_user, 'Student Notes Support');
                    $mail->addAddress($support_email);
                    $mail->addReplyTo($email, $name);

                    $clean_id = ($id_no !== '' ? $id_no : 'Not Provided');
                    $submitted_time = date('d M Y, h:i A');

                    $mail->isHTML(false);
                    $mail->Subject = "[Student Notes Alert] " . $subject . " — " . $name;
                    $mail->Body    = "STUDENT SUPPORT ALERT\n"
                                   . "=====================\n"
                                   . "Issue / Subject : " . $subject . "\n"
                                   . "Student Name    : " . $name . "\n"
                                   . "Student ID      : " . $clean_id . "\n"
                                   . "Student Email   : " . $email . "\n"
                                   . "Submitted At    : " . $submitted_time . "\n\n"
                                   . "Problem Details:\n"
                                   . "----------------\n"
                                   . $message . "\n\n"
                                   . "Tip: Reply directly to this email to answer " . $name . ".\n";

                    $mail_sent = $mail->send();
                } catch (\Exception $e) {
                    error_log("Contact email delivery failed: " . $e->getMessage());
                    $mail_sent = false;
                }
            }

            if ($db_saved && $mail_sent) {
                $success_msg = "Your message has been sent to our Gmail support inbox and saved.";
                $subject = "";
                $message = "";
            } elseif ($mail_sent) {
                $success_msg = "Your message has been sent to our support team via email.";
                $subject = "";
                $message = "";
            } elseif ($db_saved) {
                $success_msg = "Your message has been saved. Configure Gmail SMTP App Password to send live email notifications.";
                $subject = "";
                $message = "";
            } else {
                $error_msg = "Could not submit your support request. Please try again.";
            }
        }
    }
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Support | Student Notes Sharing System</title>
    <link rel="stylesheet" href="contact.css">
</head>
<body>

<div class="dashboard-container">

    <!-- SIDEBAR -->
    <aside class="sidebar">
        <div class="logo">
            <div class="logo-icon">S</div>
            <div class="logo-text">
                <h2>Student Notes</h2>
                <span>Sharing System</span>
            </div>
        </div>

        <div class="menu-heading">MAIN MENU</div>

        <nav class="sidebar-menu">
            <a href="dashboard.php" class="menu-item">
                <span class="menu-icon">⌂</span>
                <span>Dashboard</span>
            </a>

            <a href="browse_notes.php" class="menu-item">
                <span class="menu-icon">▤</span>
                <span>Browse Notes</span>
            </a>

            <a href="upload_notes.php" class="menu-item">
                <span class="menu-icon">＋</span>
                <span>Upload Notes</span>
            </a>

            <a href="my_uploads.php" class="menu-item">
                <span class="menu-icon">▣</span>
                <span>My Uploads</span>
            </a>

            <a href="profile.php" class="menu-item">
                <span class="menu-icon">♙</span>
                <span>My Profile</span>
            </a>
        </nav>

        <div class="sidebar-bottom">
            <div class="help-card active-help">
                <h4>Need Help?</h4>
                <p>Need assistance? Contact our support team.</p>
                <a href="contact.php">Contact Support →</a>
            </div>

            <a href="logout.php" class="logout">
                <span>↪</span>
                <span>Logout</span>
            </a>
        </div>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <section class="support-banner">
            <div>
                <span class="banner-tag">SUPPORT &amp; ASSISTANCE</span>
                <h1>Contact Support Team</h1>
                <p>Having trouble uploading notes, checking approval status, or using your account? Send us a message below.</p>
            </div>
        </section>

        <div class="support-grid">

            <!-- SUPPORT FORM -->
            <section class="form-card">
                <h2>Send a Message</h2>
                <p class="card-sub">Fill out the form and our team will assist you.</p>

                <?php if ($success_msg !== ""): ?>
                    <div class="alert success"><?= h($success_msg) ?></div>
                <?php endif; ?>

                <?php if ($error_msg !== ""): ?>
                    <div class="alert error"><?= h($error_msg) ?></div>
                <?php endif; ?>

                <form method="POST" class="support-form">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">

                    <div class="row-2">
                        <div class="field">
                            <label for="name">Full Name *</label>
                            <input type="text" id="name" name="name" value="<?= h($name) ?>" required>
                        </div>

                        <div class="field">
                            <label for="student_id">Student ID</label>
                            <input type="text" id="student_id" name="student_id" value="<?= h($id_no) ?>" placeholder="e.g. 201400040">
                        </div>
                    </div>

                    <div class="row-2">
                        <div class="field">
                            <label for="email">Email Address *</label>
                            <input type="email" id="email" name="email" value="<?= h($email) ?>" placeholder="you@example.com" required>
                        </div>

                        <div class="field">
                            <label for="subject">Subject *</label>
                            <input type="text" id="subject" name="subject" value="<?= h($subject) ?>" placeholder="e.g. Note approval delay / Upload issue" required>
                        </div>
                    </div>

                    <div class="field">
                        <label for="message">Message *</label>
                        <textarea id="message" name="message" rows="5" placeholder="Describe your issue or question clearly..." required><?= h($message) ?></textarea>
                    </div>

                    <button type="submit" class="submit-btn">Send Support Message →</button>
                </form>
            </section>

            <!-- HELPFUL INFO SIDE PANEL -->
            <aside class="info-card">
                <h3>Quick Help &amp; Guidelines</h3>
                <p class="card-sub">Common things students ask about:</p>

                <div class="tip-box">
                    <h4>Pending Note Approval</h4>
                    <p>Uploaded notes start in <strong>pending</strong> status and become visible in Browse Notes once approved.</p>
                </div>

                <div class="tip-box">
                    <h4>Department &amp; Topics</h4>
                    <p>Select your own department's course and topic when uploading study materials.</p>
                </div>

                <div class="tip-box">
                    <h4>Supported Formats</h4>
                    <p>Make sure your file is a valid <strong>PDF</strong>, <strong>DOC</strong>, or <strong>DOCX</strong> document.</p>
                </div>
            </aside>

        </div>

        <footer class="footer">
            © 2026 Student Notes Sharing System. All Rights Reserved.
        </footer>

    </main>

</div>

</body>
</html>
