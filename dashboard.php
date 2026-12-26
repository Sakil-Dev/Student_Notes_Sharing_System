<?php
session_start();
require_once "db.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Session/User info
$student_name = $_SESSION['full_name'] ?? "Student";
$user_id      = (int)($_SESSION['user_id'] ?? 0);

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

// Fetch logged-in user's real department & program scope from database
$department = "Not Assigned";
$user_program_id = 0;
$user_department_id = 0;

if ($user_id > 0) {
    $stmtDept = mysqli_prepare(
        $conn,
        "SELECT
            u.full_name,
            at.program_id,
            p.program_code,
            p.department_id,
            d.department_name
         FROM users u
         LEFT JOIN academic_terms at ON at.id = u.academic_term_id
         LEFT JOIN programs p ON p.id = at.program_id
         LEFT JOIN departments d ON d.id = p.department_id
         WHERE u.id = ?
         LIMIT 1"
    );
    if ($stmtDept) {
        mysqli_stmt_bind_param($stmtDept, "i", $user_id);
        mysqli_stmt_execute($stmtDept);
        $resDept = mysqli_stmt_get_result($stmtDept);
        if ($rDept = mysqli_fetch_assoc($resDept)) {
            if (!empty($rDept['full_name'])) {
                $student_name = $rDept['full_name'];
            }
            $user_program_id = (int)($rDept['program_id'] ?? 0);
            $user_department_id = (int)($rDept['department_id'] ?? 0);

            if (!empty($rDept['department_name'])) {
                $department = $rDept['department_name'];
            } elseif (!empty($rDept['program_code'])) {
                $department = $rDept['program_code'];
            }
        }
        mysqli_stmt_close($stmtDept);
    }
}

// 1. Total Approved Notes (scoped to user's department for students; all for admin)
$total_notes = 0;
if ($is_admin) {
    $resTotal = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM notes WHERE status = 'approved'");
    if ($resTotal && $row = mysqli_fetch_assoc($resTotal)) {
        $total_notes = (int)$row['cnt'];
    }
} elseif ($user_department_id > 0 || $user_program_id > 0) {
    if ($user_department_id > 0) {
        $stmtTotal = mysqli_prepare(
            $conn,
            "SELECT COUNT(*) AS cnt
             FROM notes n
             JOIN courses c ON c.id = n.course_id
             JOIN academic_terms at ON at.id = c.academic_term_id
             JOIN programs p ON p.id = at.program_id
             WHERE n.status = 'approved' AND p.department_id = ?"
        );
        $scope_id = $user_department_id;
    } else {
        $stmtTotal = mysqli_prepare(
            $conn,
            "SELECT COUNT(*) AS cnt
             FROM notes n
             JOIN courses c ON c.id = n.course_id
             JOIN academic_terms at ON at.id = c.academic_term_id
             WHERE n.status = 'approved' AND at.program_id = ?"
        );
        $scope_id = $user_program_id;
    }

    if ($stmtTotal) {
        mysqli_stmt_bind_param($stmtTotal, "i", $scope_id);
        mysqli_stmt_execute($stmtTotal);
        $resTotal = mysqli_stmt_get_result($stmtTotal);
        if ($row = mysqli_fetch_assoc($resTotal)) {
            $total_notes = (int)$row['cnt'];
        }
        mysqli_stmt_close($stmtTotal);
    }
}

// 2. My Uploads Count
$my_uploads = 0;
if ($user_id > 0) {
    $stmtMy = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM notes WHERE user_id = ?");
    if ($stmtMy) {
        mysqli_stmt_bind_param($stmtMy, "i", $user_id);
        mysqli_stmt_execute($stmtMy);
        $resMy = mysqli_stmt_get_result($stmtMy);
        if ($row = mysqli_fetch_assoc($resMy)) {
            $my_uploads = (int)$row['cnt'];
        }
        mysqli_stmt_close($stmtMy);
    }
}

// 3. Recently Uploaded Approved Notes (scoped to user's department for students; all for admin)
$recent_notes = [];
$sqlRecent = "SELECT
                n.id,
                n.title,
                n.file_type,
                n.file_path,
                n.created_at,
                c.course_name,
                c.course_code,
                t.topic_name
              FROM notes n
              JOIN courses c ON c.id = n.course_id
              JOIN topics t ON t.id = n.topic_id
              JOIN academic_terms at ON at.id = c.academic_term_id
              JOIN programs p ON p.id = at.program_id
              WHERE n.status = 'approved'";

if (!$is_admin) {
    if ($user_department_id > 0) {
        $sqlRecent .= " AND p.department_id = ?";
    } elseif ($user_program_id > 0) {
        $sqlRecent .= " AND at.program_id = ?";
    } else {
        $sqlRecent .= " AND 1 = 0";
    }
}

$sqlRecent .= " ORDER BY n.created_at DESC LIMIT 5";

if (!$is_admin && ($user_department_id > 0 || $user_program_id > 0)) {
    $stmtRecent = mysqli_prepare($conn, $sqlRecent);
    if ($stmtRecent) {
        $scope_id = $user_department_id > 0 ? $user_department_id : $user_program_id;
        mysqli_stmt_bind_param($stmtRecent, "i", $scope_id);
        mysqli_stmt_execute($stmtRecent);
        $resRecent = mysqli_stmt_get_result($stmtRecent);
        if ($resRecent) {
            while ($r = mysqli_fetch_assoc($resRecent)) {
                $recent_notes[] = $r;
            }
        }
        mysqli_stmt_close($stmtRecent);
    }
} else {
    $resRecent = mysqli_query($conn, $sqlRecent);
    if ($resRecent) {
        while ($r = mysqli_fetch_assoc($resRecent)) {
            $recent_notes[] = $r;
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
    <title>Dashboard | Student Notes Sharing System</title>
    <link rel="stylesheet" href="dashboard.css">
    <style>
        .recent-section .section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .recent-section .upload-link-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 8px;
            background: #6558e8;
            color: #ffffff;
            font-size: 13px;
            font-weight: bold;
            text-decoration: none;
            transition: 0.2s ease;
        }
        .recent-section .upload-link-btn:hover {
            background: #5245d6;
            color: #ffffff;
            text-decoration: none;
        }
        .recent-section th:nth-child(2),
        .recent-section td:nth-child(2),
        .recent-section th:nth-child(3),
        .recent-section td:nth-child(3),
        .recent-section th:nth-child(4),
        .recent-section td:nth-child(4) {
            text-align: center;
        }
        .recent-section .view-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            padding: 6px 13px;
            border-radius: 7px;
            background: #eeeaff;
            color: #6558e8;
            font-size: 12px;
            font-weight: bold;
            text-decoration: none;
            transition: 0.2s ease;
        }
        .recent-section .view-btn:hover {
            background: #6558e8;
            color: #ffffff;
            text-decoration: none;
        }
    </style>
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
            <a href="dashboard.php" class="menu-item active">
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

            <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
                <a href="admin.php" class="menu-item">
                    <span class="menu-icon">⚙</span>
                    <span>Admin Panel</span>
                </a>
            <?php endif; ?>
        </nav>

        <div class="sidebar-bottom">
            <div class="help-card">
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

        <!-- WELCOME BANNER -->
        <section class="welcome-section">
            <div class="welcome-content">
                <span class="welcome-label">WELCOME BACK!</span>
                <h1>Hello, <?= h($student_name) ?>!</h1>
                <p>
                    Ready to learn something new today?
                    Check recent notes and track your shared study materials.
                </p>
            </div>

            <div class="welcome-illustration">📚</div>
        </section>

        <!-- STATISTICS -->
        <section class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon purple">▤</div>
                <div class="stat-info">
                    <p>Total Approved Notes</p>
                    <h2><?= $total_notes ?></h2>
                    <span>Available resources</span>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon blue">↑</div>
                <div class="stat-info">
                    <p>My Uploads</p>
                    <h2><?= $my_uploads ?></h2>
                    <span>Your shared notes</span>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon green">🕒</div>
                <div class="stat-info">
                    <p>Recent Uploads</p>
                    <h2><?= count($recent_notes) ?></h2>
                    <span>Latest shared notes</span>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon orange">★</div>
                <div class="stat-info">
                    <p>Department</p>
                    <h2><?= h($department) ?></h2>
                    <span>Your department</span>
                </div>
            </div>
        </section>

        <!-- RECENT NOTES -->
        <section class="recent-section">
            <div class="section-heading">
                <div>
                    <h2>Recent Notes</h2>
                    <p>Recently uploaded notes and upload dates.</p>
                </div>
                <a href="upload_notes.php" class="upload-link-btn">
                    <span>＋</span>
                    <span>Upload Notes</span>
                </a>
            </div>

            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>NOTE TITLE</th>
                            <th>TOPIC</th>
                            <th>COURSE NAME</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($recent_notes): ?>
                            <?php foreach ($recent_notes as $note): ?>
                            <tr>
                                <td>
                                    <div class="note-title">
                                        <span class="file-icon">▤</span>
                                        <strong><?= h($note['title']) ?></strong>
                                    </div>
                                </td>

                                <td><?= h($note['topic_name']) ?></td>

                                <td><?= h($note['course_name']) ?></td>

                                <td>
                                    <a href="browse_notes.php?note_id=<?= (int)$note['id'] ?>" class="view-btn" title="Browse <?= h($note['title']) ?>">
                                        <span>View</span>
                                        <span aria-hidden="true">→</span>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" style="text-align: center; padding: 24px;">
                                    No recent approved notes available yet.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- FOOTER -->
        <footer class="footer">
            © 2026 Student Notes Sharing System. All Rights Reserved.
        </footer>

    </main>

</div>

</body>
</html>
