<?php

session_start();
require_once "db.php";

// Check Login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];

$message = "";
$message_type = "";

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get Courses
$courses = [];

$sql = "SELECT c.id, c.course_code, c.course_name
        FROM courses c
        ORDER BY c.course_code";

$result = mysqli_query($conn, $sql);

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $courses[] = $row;
    }
}

// Get Existing Topics (for datalist suggestion)
$topics = [];

$result = mysqli_query(
    $conn,
    "SELECT id, course_id, topic_name FROM topics ORDER BY topic_name"
);

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $topics[] = $row;
    }
}

// Upload Note
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    )
) {
    $message = "Invalid request. Please try again.";
    $message_type = "error";
} elseif ($_SERVER["REQUEST_METHOD"] === "POST") {

    $title      = trim($_POST['title'] ?? '');
    $course_id  = (int)($_POST['course_id'] ?? 0);
    $topic_name = trim($_POST['topic_name'] ?? '');

    if ($title === "" || $course_id <= 0 || $topic_name === "") {
        $message = "Please fill in all required fields.";
        $message_type = "error";
    }

    // Check File
    if ($message === "" && !isset($_FILES['note_file'])) {
        $message = "Please select a file.";
        $message_type = "error";
    }

    if ($message === "" && $_FILES['note_file']['error'] !== UPLOAD_ERR_OK) {
        $message = "File upload failed. Please try again.";
        $message_type = "error";
    }

    if ($message === "") {

        $file = $_FILES['note_file'];

        $original_name = $file['name'];
        $file_size = (int)$file['size'];

        $extension = strtolower(
            pathinfo($original_name, PATHINFO_EXTENSION)
        );

        $allowed_extensions = ['pdf', 'doc', 'docx'];

        $allowed_mimes = [
            'pdf'  => 'application/pdf',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        ];

        if (!in_array($extension, $allowed_extensions, true)) {

            $message = "Only PDF, DOC and DOCX files are allowed.";
            $message_type = "error";
        } elseif ($file_size > 10 * 1024 * 1024) {

            $message = "Maximum file size is 10 MB.";
            $message_type = "error";
        } else {

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);

            if ($mime !== $allowed_mimes[$extension]) {

                $message = "Invalid file format.";
                $message_type = "error";
            } else {

                $upload_directory = __DIR__ . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . "notes";

                if (
                    !is_dir($upload_directory) &&
                    !mkdir($upload_directory, 0755, true) &&
                    !is_dir($upload_directory)
                ) {
                    $message = "Unable to prepare the upload directory.";
                    $message_type = "error";
                }

                if ($message === "") {
                    $new_filename = bin2hex(random_bytes(16)) . "." . $extension;
                    $file_path = $upload_directory . DIRECTORY_SEPARATOR . $new_filename;
                    $stored_file_path = "uploads/notes/" . $new_filename;

                    if (move_uploaded_file($file['tmp_name'], $file_path)) {
                        $topic_id = 0;
                        $findTopic = mysqli_prepare(
                            $conn,
                            "SELECT id FROM topics WHERE course_id = ? AND LOWER(topic_name) = LOWER(?) LIMIT 1"
                        );

                        if (!$findTopic) {
                            error_log("Topic lookup prepare failed: " . mysqli_error($conn));
                            $message = "Unable to process the selected topic.";
                            $message_type = "error";
                        } else {
                            mysqli_stmt_bind_param($findTopic, "is", $course_id, $topic_name);
                            if (mysqli_stmt_execute($findTopic)) {
                                $topicResult = mysqli_stmt_get_result($findTopic);
                                if ($topicRow = mysqli_fetch_assoc($topicResult)) {
                                    $topic_id = (int)$topicRow['id'];
                                }
                            } else {
                                error_log("Topic lookup failed: " . mysqli_stmt_error($findTopic));
                                $message = "Unable to process the selected topic.";
                                $message_type = "error";
                            }
                        }
                        if ($findTopic) {
                            mysqli_stmt_close($findTopic);
                        }

                        if ($message === "" && $topic_id === 0) {
                            $insertTopic = mysqli_prepare(
                                $conn,
                                "INSERT INTO topics (course_id, topic_name) VALUES (?, ?)"
                            );

                            if (!$insertTopic) {
                                error_log("Topic insert prepare failed: " . mysqli_error($conn));
                                $message = "Unable to save the selected topic.";
                                $message_type = "error";
                            } else {
                                mysqli_stmt_bind_param($insertTopic, "is", $course_id, $topic_name);

                                if (mysqli_stmt_execute($insertTopic)) {
                                    $topic_id = (int)mysqli_insert_id($conn);
                                } else {
                                    error_log("Topic insert failed: " . mysqli_stmt_error($insertTopic));
                                    $message = "Unable to save the selected topic.";
                                    $message_type = "error";
                                }

                                mysqli_stmt_close($insertTopic);
                            }
                        }

                        if ($message === "" && $topic_id > 0) {
                            $file_type = strtoupper($extension);
                            $sql = "INSERT INTO notes
                                    (user_id, course_id, topic_id, title, file_name, file_path, file_type, file_size, status)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')";
                            $stmt = mysqli_prepare($conn, $sql);

                            if (!$stmt) {
                                error_log("Note insert prepare failed: " . mysqli_error($conn));
                                $message = "Unable to save the uploaded note.";
                                $message_type = "error";
                            } else {
                                mysqli_stmt_bind_param(
                                    $stmt,
                                    "iiissssi",
                                    $user_id,
                                    $course_id,
                                    $topic_id,
                                    $title,
                                    $original_name,
                                    $stored_file_path,
                                    $file_type,
                                    $file_size
                                );

                                if (mysqli_stmt_execute($stmt)) {
                                    $message = "Your note has been uploaded successfully! Waiting for admin approval.";
                                    $message_type = "success";
                                    $_POST = [];
                                } else {
                                    error_log("Note insert failed: " . mysqli_stmt_error($stmt));
                                    $message = "Unable to save the uploaded note.";
                                    $message_type = "error";
                                }

                                mysqli_stmt_close($stmt);
                            }
                        }

                        if ($message_type === "error" && is_file($file_path)) {
                            unlink($file_path);
                        }
                    } else {
                        $message = "Unable to save the uploaded file.";
                        $message_type = "error";
                    }
                }
            }
        }
    }
}

function h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Upload Notes</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f5f6fc;
            color: #252a41;
        }

        a {
            text-decoration: none;
        }

        .layout {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar */

        .sidebar {
            width: 250px;
            background: #171b3d;
            color: white;
            padding: 30px 20px;
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
        }

        .sidebar h2 {
            font-size: 21px;
        }

        .sub {
            color: #b7b8d0;
            font-size: 12px;
            margin-top: 5px;
            margin-bottom: 40px;
        }

        .sidebar nav {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .sidebar nav a {
            color: #c5c7da;
            padding: 14px;
            border-radius: 8px;
            font-size: 14px;
        }

        .sidebar nav a:hover,
        .sidebar nav a.active {
            background: #6558e8;
            color: white;
        }

        .logout {
            margin-top: auto;
            color: #ffb4b4;
            padding: 15px;
        }

        /* Main */

        .main {
            flex: 1;
            min-width: 0;
            padding: 35px;
        }

        header {
            margin-bottom: 30px;
        }

        header h1 {
            font-size: 26px;
            margin-bottom: 8px;
        }

        header p {
            color: #85889e;
            font-size: 13px;
        }

        /* Upload Container */

        .upload-container {
            max-width: 850px;
            background: white;
            padding: 30px;
            border-radius: 14px;
            box-shadow: 0 4px 20px #25245c08;
        }

        .upload-container h2 {
            font-size: 20px;
            margin-bottom: 8px;
        }

        .upload-subtitle {
            color: #85889e;
            font-size: 13px;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 9px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 13px;
            border: 1px solid #e3e4ef;
            border-radius: 8px;
            outline: none;
            font-size: 13px;
            background: #fafaff;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: #6558e8;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 110px;
        }

        .file-box {
            border: 2px dashed #c8c3f5;
            border-radius: 10px;
            padding: 30px;
            text-align: center;
            background: #faf9ff;
        }

        .file-box input {
            border: none;
            background: transparent;
            margin-top: 15px;
        }

        .file-box p {
            color: #85889e;
            font-size: 12px;
        }

        .upload-icon {
            font-size: 35px;
            margin-bottom: 12px;
        }

        .upload-btn {
            width: 100%;
            background: #6558e8;
            color: white;
            border: none;
            padding: 15px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        .upload-btn:hover {
            background: #5143d1;
        }

        .message {
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 22px;
            font-size: 13px;
        }

        .success {
            background: #e4f8ed;
            color: #167344;
        }

        .error {
            background: #ffe9e9;
            color: #b42323;
        }

        .notice {
            margin-top: 20px;
            padding: 15px;
            background: #f0efff;
            color: #5143a6;
            border-radius: 8px;
            font-size: 12px;
            line-height: 1.7;
        }

        footer {
            text-align: center;
            padding: 25px;
            margin-top: 30px;
            color: #999bad;
            font-size: 11px;
        }

        @media(max-width: 650px) {
            .sidebar {
                width: 70px;
                padding: 20px 8px;
            }

            .sidebar h2,
            .sidebar .sub {
                display: none;
            }

            .sidebar nav a {
                font-size: 0;
                text-align: center;
                padding: 15px 5px;
            }

            .main {
                padding: 20px 12px;
            }

            .upload-container {
                padding: 20px 15px;
            }
        }
    </style>

</head>

<body>

    <div class="layout">

        <aside class="sidebar">

            <h2>Student Notes</h2>
            <p class="sub">Sharing System</p>

            <nav>
                <a href="dashboard.php">Dashboard</a>
                <a href="browse_notes.php">Browse Notes</a>
                <a href="upload_notes.php" class="active">Upload Notes</a>
                <a href="my_uploads.php">My Uploads</a>
                <a href="profile.php">My Profile</a>
            </nav>

            <a href="logout.php" class="logout">Logout</a>

        </aside>

        <main class="main">

            <header>
                <h1>Upload Notes</h1>
                <p>Share your academic study materials with other students.</p>
            </header>

            <section class="upload-container">

                <h2>Upload Your Study Materials</h2>

                <p class="upload-subtitle">
                    Fill in the information below to upload your notes.
                </p>

                <?php if ($message !== ""): ?>
                    <div class="message <?= h($message_type) ?>">
                        <?= h($message) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">

                    <div class="form-group">
                        <label>Note Title *</label>
                        <input type="text"
                            name="title"
                            placeholder="Enter note title"
                            maxlength="255"
                            value="<?= h($_POST['title'] ?? '') ?>"
                            required>
                    </div>

                    <div class="form-group">
                        <label>Subject / Course *</label>
                        <select name="course_id" id="course" required>
                            <option value="">Select Course</option>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= $c['id'] ?>"
                                    <?= (($_POST['course_id'] ?? '') == $c['id']) ? 'selected' : '' ?>>
                                    <?= h($c['course_code'] . ' - ' . $c['course_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="topic_name">Topic *</label>
                        <input type="text"
                            id="topic_name"
                            name="topic_name"
                            list="existing_topics"
                            value="<?= h($_POST['topic_name'] ?? '') ?>"
                            placeholder="Write topic name"
                            required>
                        <datalist id="existing_topics">
                            <?php foreach ($topics as $t): ?>
                                <option value="<?= h($t['topic_name']) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>

                    <div class="form-group">
                        <label>Upload File *</label>
                        <div class="file-box">
                            <div class="upload-icon">📁</div>
                            <p>Select your academic notes file</p>
                            <input type="file"
                                name="note_file"
                                accept=".pdf,.doc,.docx"
                                required>
                            <p>Supported formats: PDF, DOC, DOCX</p>
                            <p>Maximum file size: 10 MB</p>
                        </div>
                    </div>

                    <button type="submit" class="upload-btn">
                        Upload Notes
                    </button>

                </form>

                <div class="notice">
                    <strong>Note:</strong>
                    Your uploaded notes will remain pending until the
                    administrator approves them.
                </div>

            </section>

            <footer>
                © 2026 Student Notes Sharing System
            </footer>

        </main>

    </div>

</body>

</html>