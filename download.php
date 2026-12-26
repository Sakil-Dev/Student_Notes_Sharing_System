<?php
session_start();
require_once "db.php";

$user_id = (int)($_SESSION['user_id'] ?? 0);
$note_id = (int)($_GET['id'] ?? 0);
$is_view = (($_GET['view'] ?? '') === '1');

if ($note_id <= 0) {
    http_response_code(400);
    exit("Invalid note ID.");
}

// Admin check (session + database fallback)
$is_admin = (($_SESSION['role'] ?? '') === 'admin');
if (!$is_admin && $user_id > 0) {
    $stmtRole = mysqli_prepare($conn, "SELECT role FROM users WHERE id = ? LIMIT 1");
    if ($stmtRole) {
        mysqli_stmt_bind_param($stmtRole, "i", $user_id);
        mysqli_stmt_execute($stmtRole);
        $resRole = mysqli_stmt_get_result($stmtRole);
        if ($rRole = mysqli_fetch_assoc($resRole)) {
            $is_admin = ($rRole['role'] === 'admin');
            $_SESSION['role'] = $rRole['role'];
        }
        mysqli_stmt_close($stmtRole);
    }
}

$sql = "SELECT id, title, file_name, file_path, file_type, status
        FROM notes
        WHERE id = ?
        LIMIT 1";
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    http_response_code(500);
    exit("Database error.");
}

mysqli_stmt_bind_param($stmt, "i", $note_id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$note = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

if (!$note || empty($note['file_path'])) {
    http_response_code(404);
    exit("Note not found.");
}

if (($note['status'] ?? '') !== 'approved' && !$is_admin) {
    http_response_code(403);
    exit("This note is not available for download.");
}

$base_dir = realpath(__DIR__);
$full_path = realpath($base_dir . DIRECTORY_SEPARATOR . ltrim((string)$note['file_path'], '/\\'));

if (!$full_path || $base_dir === false || !str_starts_with($full_path, $base_dir) || !is_file($full_path)) {
    http_response_code(404);
    exit("File does not exist on server.");
}

// Log download/view in `downloads` table (columns: id, user_id, note_id, downloaded_at)
if ($user_id > 0) {
    $stmtLog = mysqli_prepare(
        $conn,
        "INSERT INTO downloads (user_id, note_id, downloaded_at) VALUES (?, ?, NOW())"
    );
    if ($stmtLog) {
        mysqli_stmt_bind_param($stmtLog, "ii", $user_id, $note_id);
        if (!mysqli_stmt_execute($stmtLog)) {
            error_log("Download log insert failed: " . mysqli_stmt_error($stmtLog));
        }
        mysqli_stmt_close($stmtLog);
    }
} else {
    $stmtLog = mysqli_prepare(
        $conn,
        "INSERT INTO downloads (user_id, note_id, downloaded_at) VALUES (NULL, ?, NOW())"
    );
    if ($stmtLog) {
        mysqli_stmt_bind_param($stmtLog, "i", $note_id);
        if (!mysqli_stmt_execute($stmtLog)) {
            error_log("Guest download log insert failed: " . mysqli_stmt_error($stmtLog));
        }
        mysqli_stmt_close($stmtLog);
    }
}

$ext = strtolower(pathinfo($full_path, PATHINFO_EXTENSION));
if ($ext === '' && !empty($note['file_name'])) {
    $ext = strtolower(pathinfo((string)$note['file_name'], PATHINFO_EXTENSION));
}
if ($ext === '' && !empty($note['file_type'])) {
    $ext = strtolower(trim((string)$note['file_type']));
}

$clean_title = preg_replace('/[^A-Za-z0-9_\- ]+/', '', (string)$note['title']);
$clean_title = trim(preg_replace('/\s+/', '_', $clean_title), '_');
if ($clean_title === '') {
    $clean_title = 'note_' . $note_id;
}
$download_name = $ext !== '' ? ($clean_title . '.' . $ext) : $clean_title;

$mime_types = [
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'ppt'  => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'txt'  => 'text/plain; charset=UTF-8',
    'zip'  => 'application/zip',
];
$content_type = $mime_types[$ext] ?? 'application/octet-stream';

$disposition = ($is_view && in_array($ext, ['pdf', 'txt'], true)) ? 'inline' : 'attachment';

if (ob_get_level()) {
    ob_end_clean();
}

header('Content-Description: File Transfer');
header('Content-Type: ' . $content_type);
header('Content-Disposition: ' . $disposition . '; filename="' . $download_name . '"');
header('Content-Transfer-Encoding: binary');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($full_path));

readfile($full_path);
exit();
