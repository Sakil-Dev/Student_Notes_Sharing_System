
<?php

$host = "localhost";
$username = "root";
$password = "";
$database = "student_notes_db";

$conn = mysqli_connect($host, $username, $password, $database);

if (!$conn) {
    error_log("Database connection failed: " . mysqli_connect_error());
    http_response_code(500);
    die("Unable to connect to the database.");
}

if (!mysqli_set_charset($conn, "utf8mb4")) {
    error_log("Database charset setup failed: " . mysqli_error($conn));
    http_response_code(500);
    die("Database charset setup failed.");
}

require_once __DIR__ . "/remember_me.php";

if (session_status() === PHP_SESSION_ACTIVE) {
    restore_remembered_session($conn);
}

?>
