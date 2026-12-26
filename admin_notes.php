
<?php
session_start();
require_once "db.php";

// Admin login check
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];

$role_sql = "SELECT role FROM users WHERE id = ?";
$role_stmt = mysqli_prepare($conn, $role_sql);

if (!$role_stmt) {
    error_log("Admin role query prepare failed: " . mysqli_error($conn));
    http_response_code(500);
    die("Unable to load note management.");
}

mysqli_stmt_bind_param($role_stmt, "i", $user_id);
mysqli_stmt_execute($role_stmt);

$role_result = mysqli_stmt_get_result($role_stmt);
$admin = mysqli_fetch_assoc($role_result);
mysqli_stmt_close($role_stmt);

if (!$admin || $admin['role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

// Handle note actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please try again.";
    } else {

        $note_id = (int)($_POST['note_id'] ?? 0);
        $action = $_POST['action'] ?? '';

        if ($note_id <= 0) {
            $error = "Invalid note.";
        } elseif ($action === 'approve' || $action === 'reject') {

            $new_status = ($action === 'approve') ? 'approved' : 'rejected';

            $update_sql = "UPDATE notes SET status = ? WHERE id = ?";
            $update_stmt = mysqli_prepare($conn, $update_sql);

            if (!$update_stmt) {
                error_log("Admin note update prepare failed: " . mysqli_error($conn));
                http_response_code(500);
                die("Unable to update the note.");
            }

            mysqli_stmt_bind_param($update_stmt, "si", $new_status, $note_id);

            if (mysqli_stmt_execute($update_stmt)) {
                $message = "Note status updated successfully.";
            } else {
                error_log("Admin note status update failed: " . mysqli_stmt_error($update_stmt));
                $error = "Could not update note. Please try again.";
            }

            mysqli_stmt_close($update_stmt);

        } elseif ($action === 'delete') {

            // Get file path before deleting database record
            $file_sql = "SELECT file_path FROM notes WHERE id = ?";
            $file_stmt = mysqli_prepare($conn, $file_sql);

            if (!$file_stmt) {
                error_log("Admin note file lookup prepare failed: " . mysqli_error($conn));
                http_response_code(500);
                die("Unable to delete the note.");
            }

            mysqli_stmt_bind_param($file_stmt, "i", $note_id);
            mysqli_stmt_execute($file_stmt);

            $file_result = mysqli_stmt_get_result($file_stmt);
            $note = mysqli_fetch_assoc($file_result);

            mysqli_stmt_close($file_stmt);

            if (!$note) {
                $error = "Note not found.";
            } else {

                $delete_sql = "DELETE FROM notes WHERE id = ?";
                $delete_stmt = mysqli_prepare($conn, $delete_sql);

                if (!$delete_stmt) {
                    error_log("Admin note delete prepare failed: " . mysqli_error($conn));
                    http_response_code(500);
                    die("Unable to delete the note.");
                }

                mysqli_stmt_bind_param($delete_stmt, "i", $note_id);

                if (mysqli_stmt_execute($delete_stmt)) {

                    // Delete physical file only inside uploads/notes
                    $upload_dir = realpath(__DIR__ . "/uploads/notes");

                    if ($upload_dir && !empty($note['file_path'])) {

                        $file_path = __DIR__ . "/" . ltrim($note['file_path'], "/\\");
                        $real_file = realpath($file_path);

                        if (
                            $real_file &&
                            strpos($real_file, $upload_dir . DIRECTORY_SEPARATOR) === 0 &&
                            is_file($real_file)
                        ) {
                            unlink($real_file);
                        }
                    }

                    $message = "Note deleted successfully.";

                } else {
                    error_log("Admin note delete failed: " . mysqli_stmt_error($delete_stmt));
                    $error = "Delete failed. Please try again.";
                }

                mysqli_stmt_close($delete_stmt);
            }

        } else {
            $error = "Invalid action.";
        }
    }
}

// Filter
$filter = $_GET['status'] ?? 'all';

$allowed_filters = ['all', 'pending', 'approved', 'rejected'];

if (!in_array($filter, $allowed_filters, true)) {
    $filter = 'all';
}

// Get notes
if ($filter === 'all') {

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
                u.full_name,
                u.student_id,
                c.course_code,
                c.course_name,
                t.topic_name
            FROM notes n
            JOIN users u ON n.user_id = u.id
            JOIN courses c ON n.course_id = c.id
            JOIN topics t ON n.topic_id = t.id
            ORDER BY n.created_at DESC";

    $stmt = mysqli_prepare($conn, $sql);

} else {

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
                u.full_name,
                u.student_id,
                c.course_code,
                c.course_name,
                t.topic_name
            FROM notes n
            JOIN users u ON n.user_id = u.id
            JOIN courses c ON n.course_id = c.id
            JOIN topics t ON n.topic_id = t.id
            WHERE n.status = ?
            ORDER BY n.created_at DESC";

    $stmt = mysqli_prepare($conn, $sql);

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "s", $filter);
    }
}

if (!$stmt) {
    error_log("Admin notes listing prepare failed: " . mysqli_error($conn));
    http_response_code(500);
    die("Unable to load notes.");
}

mysqli_stmt_execute($stmt);
$notes_result = mysqli_stmt_get_result($stmt);

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatSize($bytes) {
    $bytes = (int)$bytes;

    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 2) . " MB";
    }

    if ($bytes >= 1024) {
        return round($bytes / 1024, 2) . " KB";
    }

    return $bytes . " Bytes";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Notes | Admin</title>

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

.sidebar {
    width: 240px;
    height: 100vh;
    background: #171b3d;
    position: fixed;
    left: 0;
    top: 0;
    padding: 25px 18px;
    color: white;
}

.sidebar h2 {
    font-size: 21px;
    margin-bottom: 35px;
    padding-left: 10px;
}

.sidebar a {
    display: block;
    color: #ddd;
    text-decoration: none;
    padding: 14px 12px;
    border-radius: 7px;
    margin-bottom: 8px;
    font-size: 14px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #6558e8;
    color: white;
}

.main {
    margin-left: 240px;
    padding: 30px;
}

.header {
    margin-bottom: 25px;
}

.header h1 {
    font-size: 27px;
    margin-bottom: 8px;
}

.header p {
    color: #777;
}

.message {
    background: #e5f8eb;
    color: #18753a;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 18px;
}

.error {
    background: #ffe8e8;
    color: #b42323;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 18px;
}

.filters {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 22px;
}

.filters a {
    background: white;
    color: #555;
    text-decoration: none;
    padding: 11px 18px;
    border-radius: 7px;
    font-size: 14px;
}

.filters a.active {
    background: #6558e8;
    color: white;
}

.note-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 18px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

.note-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    margin-bottom: 15px;
}

.note-top h3 {
    font-size: 19px;
    margin-bottom: 8px;
}

.note-top p {
    color: #777;
    font-size: 13px;
    line-height: 1.7;
}

.status {
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 12px;
    text-transform: capitalize;
    white-space: nowrap;
}

.status.pending {
    background: #fff1cc;
    color: #946200;
}

.status.approved {
    background: #e1f7e8;
    color: #18753a;
}

.status.rejected {
    background: #ffe5e5;
    color: #b42323;
}

.note-info {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    color: #666;
    font-size: 13px;
    padding: 13px 0;
    border-top: 1px solid #eee;
    border-bottom: 1px solid #eee;
}

.actions {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-top: 17px;
}

.btn {
    border: none;
    padding: 10px 15px;
    border-radius: 6px;
    color: white;
    text-decoration: none;
    font-size: 13px;
    cursor: pointer;
}

.view {
    background: #6558e8;
}

.approve {
    background: #229b55;
}

.reject {
    background: #e39b22;
}

.delete {
    background: #dc3545;
}

.empty {
    background: white;
    padding: 35px;
    border-radius: 12px;
    text-align: center;
    color: #777;
}

@media(max-width: 700px) {
    .sidebar {
        width: 100%;
        height: auto;
        position: relative;
    }

    .sidebar h2 {
        margin-bottom: 15px;
    }

    .sidebar a {
        display: inline-block;
        margin: 3px;
    }

    .main {
        margin-left: 0;
        padding: 20px;
    }

    .note-top {
        flex-direction: column;
    }
}
</style>
</head>

<body>

<aside class="sidebar">

    <h2>Admin Panel</h2>

    <a href="admin.php">Dashboard</a>
    <a href="admin_notes.php" class="active">Manage Notes</a>
    <a href="browse_notes.php">Browse Notes</a>
    <a href="dashboard.php">Student Dashboard</a>
    <a href="logout.php">Logout</a>

</aside>

<main class="main">

    <div class="header">
        <h1>Manage Notes</h1>
        <p>Review, approve, reject and delete uploaded notes.</p>
    </div>

    <?php if ($message): ?>
        <div class="message"><?php echo h($message); ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error"><?php echo h($error); ?></div>
    <?php endif; ?>

    <div class="filters">

        <a href="admin_notes.php"
           class="<?php echo $filter === 'all' ? 'active' : ''; ?>">
            All Notes
        </a>

        <a href="admin_notes.php?status=pending"
           class="<?php echo $filter === 'pending' ? 'active' : ''; ?>">
            Pending
        </a>

        <a href="admin_notes.php?status=approved"
           class="<?php echo $filter === 'approved' ? 'active' : ''; ?>">
            Approved
        </a>

        <a href="admin_notes.php?status=rejected"
           class="<?php echo $filter === 'rejected' ? 'active' : ''; ?>">
            Rejected
        </a>

    </div>

    <?php if (mysqli_num_rows($notes_result) > 0): ?>

        <?php while ($note = mysqli_fetch_assoc($notes_result)): ?>

            <div class="note-card">

                <div class="note-top">

                    <div>
                        <h3><?php echo h($note['title']); ?></h3>

                        <p>
                            Uploaded by: <?php echo h($note['full_name']); ?>
                            (<?php echo h($note['student_id']); ?>)
                        </p>

                        <p>
                            Course: <?php echo h($note['course_code']); ?>
                            - <?php echo h($note['course_name']); ?>
                        </p>

                        <p>Topic: <?php echo h($note['topic_name']); ?></p>
                    </div>

                    <span class="status <?php echo h($note['status']); ?>">
                        <?php echo h($note['status']); ?>
                    </span>

                </div>

                <p>
                    <?php echo nl2br(h($note['description'])); ?>
                </p>

                <div class="note-info">

                    <span>File: <?php echo h($note['file_name']); ?></span>

                    <span>Type: <?php echo h($note['file_type']); ?></span>

                    <span>Size: <?php echo h(formatSize($note['file_size'])); ?></span>

                    <span>
                        Date: <?php echo h($note['created_at']); ?>
                    </span>

                </div>

                <div class="actions">

                    <a class="btn view"
                       href="<?php echo h($note['file_path']); ?>"
                       target="_blank" rel="noopener">
                        View File
                    </a>

                    <?php if ($note['status'] !== 'approved'): ?>

                        <form method="POST">
                            <input type="hidden" name="csrf_token"
                                   value="<?php echo h($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="note_id"
                                   value="<?php echo (int)$note['id']; ?>">
                            <input type="hidden" name="action" value="approve">

                            <button class="btn approve" type="submit">
                                Approve
                            </button>
                        </form>

                    <?php endif; ?>

                    <?php if ($note['status'] !== 'rejected'): ?>

                        <form method="POST">
                            <input type="hidden" name="csrf_token"
                                   value="<?php echo h($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="note_id"
                                   value="<?php echo (int)$note['id']; ?>">
                            <input type="hidden" name="action" value="reject">

                            <button class="btn reject" type="submit">
                                Reject
                            </button>
                        </form>

                    <?php endif; ?>

                    <form method="POST"
                          onsubmit="return confirm('Are you sure you want to delete this note?');">

                        <input type="hidden" name="csrf_token"
                               value="<?php echo h($_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="note_id"
                               value="<?php echo (int)$note['id']; ?>">
                        <input type="hidden" name="action" value="delete">

                        <button class="btn delete" type="submit">
                            Delete
                        </button>

                    </form>

                </div>

            </div>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty">
            <h3>No notes found.</h3>
            <p>There are no notes in this category right now.</p>
        </div>

    <?php endif; ?>

</main>

</body>
</html>

<?php
mysqli_stmt_close($stmt);
?>
