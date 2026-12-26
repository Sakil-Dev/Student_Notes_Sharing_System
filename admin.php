<?php
session_start();
require_once "db.php";

// Check login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// Check admin role from database
$role_sql = "SELECT role, full_name FROM users WHERE id = ?";
$role_stmt = mysqli_prepare($conn, $role_sql);

if (!$role_stmt) {
    error_log("Admin role query prepare failed: " . mysqli_error($conn));
    http_response_code(500);
    die("Unable to load the admin dashboard.");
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

// Get note statistics
$stats_sql = "SELECT
    COUNT(*) AS total,
    COALESCE(SUM(status = 'pending'), 0) AS pending,
    COALESCE(SUM(status = 'approved'), 0) AS approved,
    COALESCE(SUM(status = 'rejected'), 0) AS rejected
    FROM notes";

$stats_result = mysqli_query($conn, $stats_sql);

if (!$stats_result) {
    error_log("Admin statistics query failed: " . mysqli_error($conn));
    http_response_code(500);
    die("Unable to load the admin dashboard.");
}

$stats = mysqli_fetch_assoc($stats_result);

// Get total users
$user_result = mysqli_query($conn, "SELECT COUNT(*) AS total_users FROM users");

if (!$user_result) {
    error_log("Admin user count query failed: " . mysqli_error($conn));
    http_response_code(500);
    die("Unable to load the admin dashboard.");
}

$user_data = mysqli_fetch_assoc($user_result);

// Get recent pending notes
$notes_sql = "SELECT
    n.id,
    n.title,
    n.file_type,
    n.created_at,
    u.full_name,
    c.course_code,
    t.topic_name
    FROM notes n
    JOIN users u ON n.user_id = u.id
    JOIN courses c ON n.course_id = c.id
    JOIN topics t ON n.topic_id = t.id
    WHERE n.status = 'pending'
    ORDER BY n.created_at DESC
    LIMIT 5";

$notes_result = mysqli_query($conn, $notes_sql);

if (!$notes_result) {
    error_log("Admin recent notes query failed: " . mysqli_error($conn));
    http_response_code(500);
    die("Unable to load the admin dashboard.");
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

<title>Admin Dashboard | Student Notes</title>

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

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    gap: 15px;
}

.topbar h1 {
    font-size: 27px;
}

.topbar p {
    color: #777;
    margin-top: 7px;
}

.admin-name {
    background: white;
    padding: 12px 18px;
    border-radius: 8px;
    font-weight: bold;
}

.stats {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 17px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    padding: 22px 18px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

.stat-card h2 {
    color: #6558e8;
    font-size: 28px;
    margin-bottom: 8px;
}

.stat-card p {
    color: #777;
    font-size: 14px;
}

.panel {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

.panel-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 22px;
    gap: 10px;
}

.panel-header h2 {
    font-size: 20px;
}

.view-all {
    color: #6558e8;
    text-decoration: none;
    font-weight: bold;
    font-size: 14px;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th, td {
    padding: 15px 12px;
    text-align: left;
    border-bottom: 1px solid #eee;
    font-size: 14px;
}

th {
    background: #f7f7fc;
    color: #555;
}

.pending {
    color: #a66a00;
    background: #fff1cc;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
}

.empty {
    text-align: center;
    color: #777;
    padding: 30px;
}

@media(max-width: 1050px) {
    .stats {
        grid-template-columns: repeat(3, 1fr);
    }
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

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>
</head>

<body>

<aside class="sidebar">

    <h2>Admin Panel</h2>

    <a href="admin.php" class="active">Dashboard</a>
    <a href="admin_notes.php">Manage Notes</a>
    <a href="browse_notes.php">Browse Notes</a>
    <a href="dashboard.php">Student Dashboard</a>
    <a href="logout.php">Logout</a>

</aside>

<main class="main">

    <div class="topbar">

        <div>
            <h1>Admin Dashboard</h1>
            <p>Welcome to Student Notes Sharing System.</p>
        </div>

        <div class="admin-name">
            <?php echo h($admin['full_name']); ?>
        </div>

    </div>

    <div class="stats">

        <div class="stat-card">
            <h2><?php echo (int)$user_data['total_users']; ?></h2>
            <p>Total Users</p>
        </div>

        <div class="stat-card">
            <h2><?php echo (int)$stats['total']; ?></h2>
            <p>Total Notes</p>
        </div>

        <div class="stat-card">
            <h2><?php echo (int)$stats['pending']; ?></h2>
            <p>Pending Notes</p>
        </div>

        <div class="stat-card">
            <h2><?php echo (int)$stats['approved']; ?></h2>
            <p>Approved Notes</p>
        </div>

        <div class="stat-card">
            <h2><?php echo (int)$stats['rejected']; ?></h2>
            <p>Rejected Notes</p>
        </div>

    </div>

    <section class="panel">

        <div class="panel-header">
            <h2>Recent Pending Notes</h2>
            <a href="admin_notes.php" class="view-all">Manage All Notes →</a>
        </div>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Uploaded By</th>
                        <th>Course</th>
                        <th>Topic</th>
                        <th>File Type</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (mysqli_num_rows($notes_result) > 0): ?>

                    <?php while ($note = mysqli_fetch_assoc($notes_result)): ?>

                    <tr>
                        <td><?php echo h($note['title']); ?></td>
                        <td><?php echo h($note['full_name']); ?></td>
                        <td><?php echo h($note['course_code']); ?></td>
                        <td><?php echo h($note['topic_name']); ?></td>
                        <td><?php echo h($note['file_type']); ?></td>
                        <td><span class="pending">Pending</span></td>
                    </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty">
                            No pending notes available.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

</body>
</html>