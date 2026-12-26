<?php
session_start();
require_once "db.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

// HTML security
function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Get user profile
function getProfile($conn, $user_id) {

    $sql = "SELECT
                u.id,
                u.full_name,
                u.student_id,
                u.email,
                u.academic_term_id,
                u.section,
                u.role,
                u.created_at,
                at.year_number,
                at.semester_number,
                p.program_name,
                p.program_code,
                d.department_name
            FROM users u
            LEFT JOIN academic_terms at
                ON u.academic_term_id = at.id
            LEFT JOIN programs p
                ON at.program_id = p.id
            LEFT JOIN departments d
                ON p.department_id = d.id
            WHERE u.id = ?";

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        error_log("Profile query prepare failed: " . mysqli_error($conn));
        http_response_code(500);
        die("Unable to load your profile.");
    }

    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $profile = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);

    return $profile;
}

// Update profile
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please try again.";
    } else {

        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $section = trim($_POST['section'] ?? '');

        if ($full_name === "" || $email === "" || $section === "") {
            $error = "All fields are required.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } elseif (strlen($section) > 20) {
            $error = "Section must be within 20 characters.";
        } else {

            // Check duplicate email
            $check_sql = "SELECT id FROM users WHERE email = ? AND id != ?";
            $check_stmt = mysqli_prepare($conn, $check_sql);

            if (!$check_stmt) {
                error_log("Profile email check prepare failed: " . mysqli_error($conn));
                http_response_code(500);
                die("Unable to update your profile.");
            }

            mysqli_stmt_bind_param($check_stmt, "si", $email, $user_id);
            mysqli_stmt_execute($check_stmt);

            $check_result = mysqli_stmt_get_result($check_stmt);

            if (mysqli_num_rows($check_result) > 0) {
                $error = "This email is already used by another account.";
            } else {

                $update_sql = "UPDATE users
                               SET full_name = ?, email = ?, section = ?
                               WHERE id = ?";

                $update_stmt = mysqli_prepare($conn, $update_sql);

                if (!$update_stmt) {
                    error_log("Profile update prepare failed: " . mysqli_error($conn));
                    http_response_code(500);
                    die("Unable to update your profile.");
                }

                mysqli_stmt_bind_param(
                    $update_stmt,
                    "sssi",
                    $full_name,
                    $email,
                    $section,
                    $user_id
                );

                if (mysqli_stmt_execute($update_stmt)) {
                    $message = "Profile updated successfully!";
                } else {
                    error_log("Profile update failed: " . mysqli_stmt_error($update_stmt));
                    $error = "Profile update failed. Please try again.";
                }

                mysqli_stmt_close($update_stmt);
            }

            mysqli_stmt_close($check_stmt);
        }
    }
}

// Get profile data
$user = getProfile($conn, $user_id);

if (!$user) {
    http_response_code(404);
    die("User profile not found.");
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Student Notes</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background: #f4f5fb;
            color: #252849;
        }

        .navbar {
            background: #171b3d;
            padding: 18px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            color: white;
        }

        .navbar h2 {
            font-size: 21px;
        }

        .navbar a {
            color: white;
            text-decoration: none;
            margin-left: 20px;
            font-size: 14px;
        }

        .container {
            max-width: 1100px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .page-title {
            margin-bottom: 25px;
        }

        .page-title h1 {
            font-size: 28px;
            margin-bottom: 8px;
        }

        .page-title p {
            color: #777;
        }

        .profile-header {
            background: linear-gradient(120deg, #171b3d, #6558e8);
            color: white;
            padding: 30px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            gap: 22px;
            margin-bottom: 25px;
        }

        .avatar {
            width: 85px;
            height: 85px;
            border-radius: 50%;
            background: white;
            color: #6558e8;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 35px;
            font-weight: bold;
        }

        .profile-header h2 {
            margin-bottom: 8px;
        }

        .profile-header p {
            opacity: .85;
            margin-top: 5px;
        }

        .content-grid {
            display: grid;
            grid-template-columns: 1.2fr .8fr;
            gap: 22px;
        }

        .card {
            background: white;
            padding: 28px;
            border-radius: 13px;
            box-shadow: 0 3px 12px rgba(0,0,0,.05);
        }

        .card h2 {
            font-size: 20px;
            margin-bottom: 22px;
        }

        .form-group {
            margin-bottom: 17px;
        }

        .form-group label {
            display: block;
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 7px;
            outline: none;
            font-size: 14px;
        }

        .form-group input:focus {
            border-color: #6558e8;
        }

        .form-group input:disabled {
            background: #f0f0f0;
            color: #777;
        }

        .btn {
            border: none;
            background: #6558e8;
            color: white;
            padding: 13px 22px;
            border-radius: 7px;
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
        }

        .btn:hover {
            background: #5145cc;
        }

        .info-row {
            padding: 15px 0;
            border-bottom: 1px solid #eee;
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-row span {
            display: block;
            color: #888;
            font-size: 13px;
            margin-bottom: 6px;
        }

        .info-row strong {
            font-size: 15px;
        }

        .message {
            padding: 13px;
            background: #e5f8eb;
            color: #18753a;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        .error {
            padding: 13px;
            background: #ffe8e8;
            color: #b42323;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        @media(max-width: 750px) {
            .content-grid {
                grid-template-columns: 1fr;
            }

            .navbar {
                padding: 15px 5%;
            }
        }

        @media(max-width: 450px) {
            .profile-header {
                flex-direction: column;
                text-align: center;
            }
        }
    </style>
</head>

<body>

<nav class="navbar">
    <h2>Student Notes</h2>

    <div>
        <a href="dashboard.php">Dashboard</a>
        <a href="browse_notes.php">Browse Notes</a>
        <a href="my_uploads.php">My Uploads</a>
    </div>
</nav>

<div class="container">

    <div class="page-title">
        <h1>My Profile</h1>
        <p>Manage your personal and academic information.</p>
    </div>

    <div class="profile-header">

        <div class="avatar">
            <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
        </div>

        <div>
            <h2><?php echo h($user['full_name']); ?></h2>
            <p><?php echo h($user['student_id']); ?></p>
            <p><?php echo h(ucfirst($user['role'] ?? 'student')); ?> Account</p>
        </div>

    </div>

    <div class="content-grid">

        <div class="card">

            <h2>Edit Personal Information</h2>

            <?php if ($message): ?>
                <div class="message"><?php echo h($message); ?></div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="error"><?php echo h($error); ?></div>
            <?php endif; ?>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo h($_SESSION['csrf_token']); ?>"
                >

                <div class="form-group">
                    <label>Full Name</label>
                    <input
                        type="text"
                        name="full_name"
                        maxlength="100"
                        value="<?php echo h($user['full_name']); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Student ID</label>
                    <input
                        type="text"
                        value="<?php echo h($user['student_id']); ?>"
                        disabled
                    >
                </div>

                <div class="form-group">
                    <label>Email Address</label>
                    <input
                        type="email"
                        name="email"
                        maxlength="150"
                        value="<?php echo h($user['email']); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Section</label>
                    <input
                        type="text"
                        name="section"
                        maxlength="20"
                        value="<?php echo h($user['section']); ?>"
                        required
                    >
                </div>

                <button type="submit" class="btn">
                    Save Changes
                </button>

            </form>

        </div>

        <div class="card">

            <h2>Academic Information</h2>

            <div class="info-row">
                <span>Department</span>
                <strong><?php echo h($user['department_name'] ?? 'Not Available'); ?></strong>
            </div>

            <div class="info-row">
                <span>Program</span>
                <strong><?php echo h($user['program_name'] ?? 'Not Available'); ?></strong>
            </div>

            <div class="info-row">
                <span>Program Code</span>
                <strong><?php echo h($user['program_code'] ?? 'Not Available'); ?></strong>
            </div>

            <div class="info-row">
                <span>Academic Year</span>
                <strong>
                    <?php echo $user['year_number'] !== null
                        ? 'Year ' . h($user['year_number'])
                        : 'Not Available'; ?>
                </strong>
            </div>

            <div class="info-row">
                <span>Semester</span>
                <strong>
                    <?php echo $user['semester_number'] !== null
                        ? 'Semester ' . h($user['semester_number'])
                        : 'Not Available'; ?>
                </strong>
            </div>

            <div class="info-row">
                <span>Section</span>
                <strong><?php echo h($user['section']); ?></strong>
            </div>

        </div>

    </div>

</div>

</body>
</html>
