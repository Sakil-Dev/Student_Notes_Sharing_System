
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

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// DELETE NOTE
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['delete_note'])) {

    $note_id = (int)$_POST['note_id'];
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {

        $message = "Invalid request. Please try again.";
        $message_type = "error";

    } else {

        // Find note belonging to logged-in student
        $sql = "SELECT file_path FROM notes
                WHERE id = ? AND user_id = ?";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "ii", $note_id, $user_id);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $note = mysqli_fetch_assoc($result);

        mysqli_stmt_close($stmt);

        if ($note) {

            // Delete database record
            $sql = "DELETE FROM notes
                    WHERE id = ? AND user_id = ?";

            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, "ii", $note_id, $user_id);

            if (mysqli_stmt_execute($stmt) &&
                mysqli_stmt_affected_rows($stmt) === 1) {

                // Delete physical file safely
                $upload_dir = realpath(__DIR__ . "/uploads/notes");
                $file_path = realpath(__DIR__ . "/" . $note['file_path']);

                if (
                    $upload_dir !== false &&
                    $file_path !== false &&
                    strpos($file_path, $upload_dir . DIRECTORY_SEPARATOR) === 0 &&
                    is_file($file_path)
                ) {
                    unlink($file_path);
                }

                $message = "Note deleted successfully!";
                $message_type = "success";

            } else {

                $message = "Unable to delete note.";
                $message_type = "error";
            }

            mysqli_stmt_close($stmt);

        } else {

            $message = "Note not found or you do not have permission.";
            $message_type = "error";
        }
    }
}

// GET STUDENT'S UPLOADS
$notes = [];

$sql = "SELECT
            n.id,
            n.title,
            n.description,
            n.file_name,
            n.file_path,
            n.file_type,
            n.file_size,
            n.status,
            n.created_at,
            c.course_code,
            c.course_name,
            t.topic_name

        FROM notes n

        JOIN courses c ON c.id = n.course_id
        JOIN topics t ON t.id = n.topic_id

        WHERE n.user_id = ?

        ORDER BY n.created_at DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

while ($row = mysqli_fetch_assoc($result)) {
    $notes[] = $row;
}

mysqli_stmt_close($stmt);

// Count Status
$total = count($notes);
$pending = 0;
$approved = 0;
$rejected = 0;

foreach ($notes as $n) {

    if ($n['status'] === 'pending') {
        $pending++;
    } elseif ($n['status'] === 'approved') {
        $approved++;
    } elseif ($n['status'] === 'rejected') {
        $rejected++;
    }
}

// Security Output
function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// File Size
function formatSize($size) {

    if ($size >= 1048576) {
        return round($size / 1048576, 2) . " MB";
    }

    return round($size / 1024, 2) . " KB";
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Uploads | Student Notes</title>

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
            padding: 30px;
        }

        header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 30px;
        }

        header h1 {
            font-size: 25px;
            margin-bottom: 8px;
        }

        header p {
            color: #85889e;
            font-size: 13px;
        }

        .upload-btn {
            background: #6558e8;
            color: white;
            padding: 13px 18px;
            border-radius: 8px;
            font-size: 13px;
        }

        /* Message */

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

        /* Statistics */

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 28px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
        }

        .stat-card p {
            color: #85889e;
            font-size: 12px;
            margin-bottom: 12px;
        }

        .stat-card h2 {
            font-size: 26px;
        }

        /* Notes */

        .section-title {
            margin-bottom: 20px;
        }

        .section-title h2 {
            font-size: 20px;
            margin-bottom: 7px;
        }

        .section-title p {
            font-size: 12px;
            color: #85889e;
        }

        .note-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .note-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            border: 1px solid #eeeef5;
            min-width: 0;
            transition: 0.3s;
        }

        .note-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 7px 20px #25245c12;
        }

        .card-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 18px;
        }

        .file-icon {
            width: 45px;
            height: 45px;
            background: #eeeaff;
            color: #6558e8;
            display: grid;
            place-items: center;
            border-radius: 9px;
            font-size: 11px;
            font-weight: bold;
        }

        .status {
            padding: 7px 11px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .status.pending {
            background: #fff3d9;
            color: #b7791f;
        }

        .status.approved {
            background: #e1f7e9;
            color: #16834a;
        }

        .status.rejected {
            background: #ffe5e5;
            color: #c53030;
        }

        .note-card h3 {
            font-size: 16px;
            margin-bottom: 10px;
            line-height: 1.5;
        }

        .description {
            font-size: 12px;
            color: #85889e;
            line-height: 1.6;
            margin-bottom: 17px;
            overflow-wrap: anywhere;
        }

        .details {
            border-top: 1px solid #eeeef5;
            border-bottom: 1px solid #eeeef5;
            padding: 15px 0;
        }

        .details p {
            font-size: 11px;
            color: #777b91;
            margin-bottom: 10px;
            overflow-wrap: anywhere;
        }

        .details p:last-child {
            margin-bottom: 0;
        }

        .details b {
            color: #393d58;
        }

        .card-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-top: 17px;
        }

        .date {
            font-size: 10px;
            color: #999bad;
        }

        .actions {
            display: flex;
            gap: 8px;
        }

        .view-btn,
        .delete-btn {
            border: none;
            padding: 9px 12px;
            border-radius: 6px;
            font-size: 11px;
            cursor: pointer;
        }

        .view-btn {
            background: #6558e8;
            color: white;
        }

        .delete-btn {
            background: #ffe8e8;
            color: #d33333;
        }

        .delete-btn:hover {
            background: #ffd4d4;
        }

        /* Empty */

        .empty {
            background: white;
            padding: 65px 20px;
            border-radius: 12px;
            text-align: center;
            grid-column: 1 / -1;
        }

        .empty-icon {
            font-size: 45px;
            margin-bottom: 18px;
        }

        .empty h2 {
            font-size: 19px;
            margin-bottom: 10px;
        }

        .empty p {
            font-size: 12px;
            color: #85889e;
            line-height: 1.7;
            margin-bottom: 20px;
        }

        footer {
            text-align: center;
            border-top: 1px solid #e9e8f0;
            padding: 22px;
            margin-top: 30px;
            font-size: 11px;
            color: #999bad;
        }

        /* Responsive */

        @media(max-width: 1000px) {

            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .note-grid {
                grid-template-columns: 1fr;
            }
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
                padding: 18px 12px;
            }

            header h1 {
                font-size: 19px;
            }

            .stats {
                gap: 10px;
            }

            .stat-card {
                padding: 15px;
            }

            .stat-card h2 {
                font-size: 21px;
            }

            .card-footer {
                flex-wrap: wrap;
            }
        }

    </style>

</head>

<body>

<div class="layout">

    <!-- Sidebar -->

    <aside class="sidebar">

        <h2>Student Notes</h2>
        <p class="sub">Sharing System</p>

        <nav>

            <a href="dashboard.php">Dashboard</a>

            <a href="browse_notes.php">Browse Notes</a>

            <a href="upload_notes.php">Upload Notes</a>

            <a href="my_uploads.php" class="active">My Uploads</a>

            <a href="profile.php">My Profile</a>

        </nav>

        <a href="logout.php" class="logout">Logout</a>

    </aside>

    <!-- Main Content -->

    <main class="main">

        <header>

            <div>
                <h1>My Uploads</h1>
                <p>Manage your uploaded academic notes.</p>
            </div>
        </header>

        <?php if ($message !== ""): ?>

            <div class="message <?= h($message_type) ?>">
                <?= h($message) ?>
            </div>

        <?php endif; ?>

        <!-- Statistics -->

        <section class="stats">

            <div class="stat-card">
                <p>Total Uploads</p>
                <h2><?= $total ?></h2>
            </div>

            <div class="stat-card">
                <p>Pending</p>
                <h2><?= $pending ?></h2>
            </div>

            <div class="stat-card">
                <p>Approved</p>
                <h2><?= $approved ?></h2>
            </div>

            <div class="stat-card">
                <p>Rejected</p>
                <h2><?= $rejected ?></h2>
            </div>

        </section>

        <!-- Notes -->

        <section>

            <div class="section-title">

                <h2>Your Uploaded Notes</h2>

                <p>
                    You have uploaded <?= $total ?> notes.
                </p>

            </div>

            <div class="note-grid">

                <?php if (!empty($notes)): ?>

                    <?php foreach ($notes as $n): ?>

                        <article class="note-card">

                            <div class="card-top">

                                <div class="file-icon">
                                    <?= h($n['file_type']) ?>
                                </div>

                                <span class="status <?= h($n['status']) ?>">
                                    <?= h($n['status']) ?>
                                </span>

                            </div>

                            <h3><?= h($n['title']) ?></h3>

                            <p class="description">
                                <?= h($n['description'] ?: 'No description provided.') ?>
                            </p>

                            <div class="details">

                                <p>
                                    <b>Course:</b>
                                    <?= h($n['course_code']) ?> -
                                    <?= h($n['course_name']) ?>
                                </p>

                                <p>
                                    <b>Topic:</b>
                                    <?= h($n['topic_name']) ?>
                                </p>

                                <p>
                                    <b>File:</b>
                                    <?= h($n['file_name']) ?>
                                </p>

                                <p>
                                    <b>File Size:</b>
                                    <?= formatSize($n['file_size']) ?>
                                </p>

                            </div>

                            <div class="card-footer">

                                <span class="date">
                                    <?= date('d M Y', strtotime($n['created_at'])) ?>
                                </span>

                                <div class="actions">

                                    <a class="view-btn"
                                       href="<?= h($n['file_path']) ?>"
                                       target="_blank"
                                       rel="noopener">
                                        View
                                    </a>

                                    <form method="POST"
                                          onsubmit="return confirm('Are you sure you want to delete this note?');">

                                        <input type="hidden"
                                               name="note_id"
                                               value="<?= (int)$n['id'] ?>">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= h($_SESSION['csrf_token']) ?>">

                                        <button type="submit"
                                                name="delete_note"
                                                value="1"
                                                class="delete-btn">
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            </div>

                        </article>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="empty">

                        <div class="empty-icon">📚</div>

                        <h2>No Uploads Yet</h2>

                        <p>
                            You haven't uploaded any notes yet.
                            Start sharing your academic materials.
                        </p>

                        <a href="upload_notes.php" class="upload-btn">
                            Upload Your First Note
                        </a>

                    </div>

                <?php endif; ?>

            </div>

        </section>

        <footer>
            © 2026 Student Notes Sharing System
        </footer>

    </main>

</div>

</body>
</html>
