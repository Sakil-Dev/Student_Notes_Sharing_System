<?php
session_start();
require_once "db.php";

$user_id = (int)($_SESSION['user_id'] ?? 0);

// Admin check (session + database fallback)
$is_admin = (($_SESSION['role'] ?? '') === 'admin');
if (!$is_admin && $user_id > 0) {
    $stmtRole = mysqli_prepare($conn, "SELECT role FROM users WHERE id = ?");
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

$search = trim($_GET['search'] ?? '');

// NOTES SEARCH (All departments & approved notes)
$notes = [];
$sql = "SELECT
            n.id,
            n.title,
            n.file_name,
            n.file_path,
            n.file_type,
            n.file_size,
            n.created_at,
            c.course_code,
            c.course_name,
            t.topic_name,
            d.department_name,
            at.year_number,
            at.semester_name
        FROM notes n
        JOIN courses c ON c.id = n.course_id
        JOIN topics t ON t.id = n.topic_id
        JOIN academic_terms at ON at.id = c.academic_term_id
        JOIN programs p ON p.id = at.program_id
        JOIN departments d ON d.id = p.department_id
        WHERE n.status = 'approved'";

$types = "";
$params = [];

if ($search !== '') {
    $sql .= " AND (
        t.topic_name LIKE ?
        OR n.title LIKE ?
        OR c.course_code LIKE ?
        OR c.course_name LIKE ?
    )";
    $keyword = "%$search%";
    $types .= "ssss";
    for ($i = 0; $i < 4; $i++) {
        $params[] = $keyword;
    }
}

$sql .= " ORDER BY n.created_at DESC";

$stmt = mysqli_prepare($conn, $sql);
if ($stmt) {
    if ($params) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($result)) {
        $notes[] = $r;
    }
    mysqli_stmt_close($stmt);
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
    <title>Browse Notes</title>
    <link rel="stylesheet" href="browse_notes.css">
    <style>
        .note-grid {
            display: grid !important;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)) !important;
            gap: 20px !important;
        }
        .note-card {
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
            box-sizing: border-box !important;
            overflow: hidden !important;
        }
        .note-card h3 {
            width: 100% !important;
            max-width: 100% !important;
            white-space: normal !important;
            overflow-wrap: break-word !important;
            word-break: break-word !important;
            line-height: 1.4 !important;
        }
        .note-card .details,
        .note-card .details p {
            max-width: 100% !important;
            white-space: normal !important;
            overflow-wrap: break-word !important;
            word-break: break-word !important;
        }
        .note-card .card-actions {
            display: inline-flex;
            align-items: center;
            gap: 10px;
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
            <a href="browse_notes.php" class="active">Browse Notes</a>
            <a href="upload_notes.php">Upload Notes</a>
            <a href="my_uploads.php">My Uploads</a>
            <a href="profile.php">My Profile</a>
            <?php if ($is_admin): ?>
                <a href="admin.php">Admin Panel</a>
            <?php endif; ?>
        </nav>

        <a href="logout.php" class="logout">Logout</a>
    </aside>

    <main class="main">
        <section class="banner">
            <h2>Find the Notes You Need</h2>
            <p>Search by topic name, subject or course code.</p>

            <form method="GET" class="search">
                <input type="text" name="search"
                       value="<?= h($search) ?>"
                       placeholder="Search by topic name, subject or course code...">

                <button type="submit">Search</button>
            </form>
        </section>

        <section class="results">

            <div class="result-heading">
                <div>
                    <h2>Available Notes</h2>
                    <p><?= count($notes) ?> notes found</p>
                </div>
            </div>

            <div class="note-grid">

                <?php if ($notes): ?>

                    <?php foreach ($notes as $n): ?>

                        <article class="note-card">

                            <div class="file-icon">
                                <?= h($n['file_type']) ?>
                            </div>

                            <h3><?= h(str_replace('_', ' ', $n['title'])) ?></h3>

                            <div class="details">
                                <p><b>Topic:</b> <?= h($n['topic_name']) ?></p>
                                <p><b>Course / Subject:</b> <?= h($n['course_code'] . ' - ' . $n['course_name']) ?></p>
                                <p><b>File Type:</b> <?= h($n['file_type']) ?></p>
                                <p><b>Department:</b> <?= h($n['department_name']) ?></p>
                                <p><b>Year:</b> <?= h($n['year_number']) ?></p>
                                <p><b>Semester:</b> <?= h($n['semester_name']) ?></p>
                            </div>

                            <div class="card-footer">
                                <span><?= date('d M Y', strtotime($n['created_at'])) ?></span>

                                <div class="card-actions">
                                    <a href="download.php?id=<?= (int)$n['id'] ?>&view=1"
                                       target="_blank"
                                       rel="noopener">
                                        View
                                    </a>
                                    <a href="download.php?id=<?= (int)$n['id'] ?>">
                                        Download
                                    </a>
                                </div>
                            </div>

                        </article>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="empty">
                        <div class="empty-icon">📚</div>
                        <h2>No Notes Found</h2>
                        <p>
                            No approved notes matched your search.
                            Try another topic name or upload notes.
                        </p>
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
