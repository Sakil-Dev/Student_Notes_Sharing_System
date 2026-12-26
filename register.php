<?php
session_start();
require_once "db.php";

$error = "";
$success = "";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$academic_terms = [];
$term_list_error = "";
$term_list_sql = "SELECT
                      at.id,
                      at.year_number,
                      at.semester_number,
                      at.semester_name,
                      p.program_name,
                      p.program_code,
                      d.department_name
                  FROM academic_terms at
                  JOIN programs p ON p.id = at.program_id
                  LEFT JOIN departments d ON d.id = p.department_id
                  ORDER BY d.department_name, p.program_name, at.year_number, at.semester_number";
$term_list_result = mysqli_query($conn, $term_list_sql);

if ($term_list_result) {
    while ($term = mysqli_fetch_assoc($term_list_result)) {
        $academic_terms[] = $term;
    }

    if (!$academic_terms) {
        $term_list_error = "No academic terms are configured. Please contact the administrator.";
    }
} else {
    error_log("Registration academic term list query failed: " . mysqli_error($conn));
    $term_list_error = "Unable to load academic terms. Please try again later.";
}

if ($term_list_error !== "") {
    $error = $term_list_error;
}

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    )
) {
    $error = "Invalid request. Please try again.";
} elseif ($_SERVER["REQUEST_METHOD"] == "POST") {

    $fullname        = trim($_POST["fullname"] ?? "");
    $student_id      = trim($_POST["student_id"] ?? "");
    $email           = trim($_POST["email"] ?? "");
    $academic_term_id = (int)($_POST["academic_term_id"] ?? 0);
    $section         = trim($_POST["section"] ?? "");
    $password        = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirmPassword"] ?? "";
    $role            = "student";

    $normalized_name = preg_replace('/\s+/', ' ', $fullname);
    $name_parts = explode(' ', $normalized_name);

    $blocked_names = [
        'test user', 'test name', 'fake name', 'fake user',
        'admin user', 'student name', 'user name', 'your name',
        'abc def', 'abcd efgh', 'asdf qwer', 'qwerty asdf',
        'john doe', 'jane doe', 'demo user', 'sample name'
    ];

    $has_short_part = false;
    $has_repeated_chars = false;
    foreach ($name_parts as $part) {
        $letters_only = preg_replace('/[^\p{L}]/u', '', $part);
        if (mb_strlen($letters_only, 'UTF-8') < 2) {
            $has_short_part = true;
        }
        if (preg_match('/(.)\1{2,}/u', mb_strtolower($letters_only, 'UTF-8'))) {
            $has_repeated_chars = true;
        }
    }

    $lower_name = mb_strtolower($normalized_name, 'UTF-8');
    $normalized_student_id = strtoupper(preg_replace('/\s+/', '', $student_id));
    $normalized_email = strtolower($email);

    $blocked_student_ids = [
        '1234', '12345', '123456', '0000', '00000', '000000',
        '1111', '11111', '111111', 'TEST', 'TEST123', 'ADMIN', 'STUDENT'
    ];

    $blocked_email_domains = [
        'example.com', 'example.org', 'example.net',
        'test.com', 'fake.com', 'mailinator.com', 'tempmail.com', '10minutemail.com'
    ];

    $email_parts = explode('@', $normalized_email);
    $email_local = $email_parts[0] ?? '';
    $email_domain = $email_parts[1] ?? '';
    $domain_labels = explode('.', $email_domain);
    $has_valid_domain_labels = count($domain_labels) >= 2 && !in_array('', $domain_labels, true);
    foreach ($domain_labels as $label) {
        if (!preg_match('/^[a-z0-9-]+$/', $label) || str_starts_with($label, '-') || str_ends_with($label, '-')) {
            $has_valid_domain_labels = false;
            break;
        }
    }

    if (
        mb_strlen($normalized_name, 'UTF-8') < 4 ||
        count($name_parts) < 2 ||
        !preg_match('/^[\p{L}]+(?:[\'\-][\p{L}]+)?(?:\s+[\p{L}]+(?:[\'\-][\p{L}]+)?)+$/u', $normalized_name) ||
        $has_short_part ||
        $has_repeated_chars ||
        in_array($lower_name, $blocked_names, true)
    ) {
        $error = "Please enter your proper real full name (at least two words, letters only, no fake or test names).";
    } elseif (
        !preg_match('/^(?=.*[A-Za-z0-9])[A-Za-z0-9\-]{5,30}$/', $normalized_student_id) ||
        preg_match('/^(.)\1{3,}$/', $normalized_student_id) ||
        in_array($normalized_student_id, $blocked_student_ids, true)
    ) {
        $error = "Please enter a valid Student ID (at least 5 characters using letters, numbers, or hyphens; no dummy IDs).";
    } elseif (
        !filter_var($normalized_email, FILTER_VALIDATE_EMAIL) ||
        !$has_valid_domain_labels ||
        in_array($email_local, ['test', 'fake', 'demo', 'admin', 'user', 'noreply', 'no-reply'], true) ||
        in_array($email_domain, $blocked_email_domains, true) ||
        !checkdnsrr($email_domain, 'MX') && !checkdnsrr($email_domain, 'A')
    ) {
        $error = "Please enter a real, active student email address.";
    } elseif (
        strlen($password) < 8 ||
        !preg_match('/[A-Z]/', $password) ||
        !preg_match('/[a-z]/', $password) ||
        !preg_match('/[0-9]/', $password) ||
        !preg_match('/[^A-Za-z0-9]/', $password)
    ) {
        $error = "Password must be at least 8 characters and include uppercase, lowercase, a number, and a special character.";
    } elseif ($password !== $confirmPassword) {

        $error = "Passwords do not match!";
    } elseif ($term_list_error !== "") {

        $error = $term_list_error;
    } elseif ($academic_term_id <= 0) {

        $error = "Please select a program and academic term.";
    } else {
        $fullname = $normalized_name;
        $student_id = $normalized_student_id;
        $email = $normalized_email;

        // Check Existing Email or Student ID
        $check = "SELECT id FROM users WHERE email = ? OR student_id = ?";
        $stmt = mysqli_prepare($conn, $check);
        mysqli_stmt_bind_param($stmt, "ss", $email, $student_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if (mysqli_num_rows($result) > 0) {

            $error = "Email or Student ID already exists!";
        } else {

            $term_sql = "SELECT id FROM academic_terms WHERE id = ? LIMIT 1";
            $term_stmt = mysqli_prepare($conn, $term_sql);
            mysqli_stmt_bind_param($term_stmt, "i", $academic_term_id);
            mysqli_stmt_execute($term_stmt);
            $term_res = mysqli_stmt_get_result($term_stmt);

            if ($term_row = mysqli_fetch_assoc($term_res)) {

                $academic_term_id = (int)$term_row["id"];
                $hashed_password  = password_hash($password, PASSWORD_DEFAULT);

                // Insert User into users table
                $sql = "INSERT INTO users
                        (full_name, student_id, email, password_hash, academic_term_id, section, role)
                        VALUES (?, ?, ?, ?, ?, ?, ?)";

                $insert = mysqli_prepare($conn, $sql);
                mysqli_stmt_bind_param(
                    $insert,
                    "ssssiss",
                    $fullname,
                    $student_id,
                    $email,
                    $hashed_password,
                    $academic_term_id,
                    $section,
                    $role
                );

                if (mysqli_stmt_execute($insert)) {
                    mysqli_stmt_close($insert);
                    mysqli_stmt_close($term_stmt);
                    mysqli_stmt_close($stmt);
                    header("Location: login.php?registered=success");
                    exit();
                } else {
                    $error = "Registration Failed! Please try again.";
                }

                mysqli_stmt_close($insert);
            } else {
                $error = "The selected academic term is invalid. Please choose another one.";
            }

            mysqli_stmt_close($term_stmt);
        }

        mysqli_stmt_close($stmt);
    }
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Notes | Registration</title>
    <link rel="stylesheet" href="register.css">
</head>

<body>

    <main class="register-page">

        <div class="register-card">

            <div class="form-header">
                <img src="open-notebook.png" alt="Open Notebook" class="notebook">
                <h1>Create Account</h1>
                <p>Join Student Notes Sharing System</p>
            </div>

            <?php if (!empty($error)): ?>
                <p class="error-msg">
                    <?php echo htmlspecialchars($error); ?>
                </p>
            <?php endif; ?>

            <form action="" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

                <!-- Full Name -->
                <div class="field">
                    <label for="fullname">Full Name</label>
                    <div class="input-wrap">
                        <span class="field-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <circle cx="12" cy="8" r="4" />
                                <path d="M5 21v-2a7 7 0 0 1 14 0v2" />
                            </svg>
                        </span>
                        <input type="text" id="fullname" name="fullname"
                            placeholder="Enter your full name" required>
                    </div>
                </div>

                <!-- Student ID -->
                <div class="field">
                    <label for="studentid">Student ID</label>
                    <div class="input-wrap">
                        <span class="field-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <rect x="3" y="5" width="18" height="14" rx="2" />
                                <circle cx="9" cy="11" r="2" />
                                <path d="M6 16c0-2 6-2 6 0M14 10h4M14 14h4" />
                            </svg>
                        </span>
                        <input type="text" id="studentid" name="student_id"
                            placeholder="Enter your student ID" required>
                    </div>
                </div>

                <!-- Student Email -->
                <div class="field">
                    <label for="email">Student Email</label>
                    <div class="input-wrap">
                        <span class="field-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <rect x="3" y="5" width="18" height="14" rx="2" />
                                <path d="m3 7 9 6 9-6" />
                            </svg>
                        </span>
                        <input type="email" id="email" name="email"
                            placeholder="Enter your university email" required>
                    </div>
                </div>

                <!-- Program and Academic Term -->
                <div class="field">
                    <label for="academic_term_id">Program and Academic Term</label>

                    <div class="input-wrap select-wrap">
                        <span class="field-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" />
                                <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z" />
                            </svg>
                        </span>

                        <select id="academic_term_id" name="academic_term_id" required>
                            <option value="">Select Program and Academic Term</option>
                            <?php foreach ($academic_terms as $term): ?>
                                <?php
                                $program = trim((string)$term["program_code"]);
                                $programName = trim((string)$term["program_name"]);
                                $departmentName = trim((string)($term["department_name"] ?? ""));
                                $label = implode(" - ", array_filter([
                                    $departmentName,
                                    $programName,
                                    $program,
                                    "Year " . (int)$term["year_number"],
                                    (string)$term["semester_name"]
                                ]));
                                ?>
                                <option value="<?php echo (int)$term["id"]; ?>">
                                    <?php echo htmlspecialchars($label, ENT_QUOTES, "UTF-8"); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Section -->
                <div class="field">
                    <label for="section">Section</label>
                    <div class="input-wrap">
                        <span class="field-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <rect x="3" y="3" width="7" height="7" rx="1" />
                                <rect x="14" y="3" width="7" height="7" rx="1" />
                                <rect x="3" y="14" width="7" height="7" rx="1" />
                                <rect x="14" y="14" width="7" height="7" rx="1" />
                            </svg>
                        </span>
                        <input type="text" id="section" name="section"
                            placeholder="Enter your section" required>
                    </div>
                </div>

                <!-- Password -->
                <div class="field">
                    <label for="password">Password</label>
                    <div class="input-wrap">
                        <span class="field-icon password-lock" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <rect x="3" y="11" width="18" height="11" rx="2" />
                                <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                            </svg>
                        </span>
                        <input type="password" id="password" name="password"
                            placeholder="Enter password" required>
                        <button type="button" class="toggle-password"
                            aria-label="Show password"
                            onclick="togglePassword('password', this)">
                            <svg class="eye-svg" viewBox="0 0 24 24">
                                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Confirm Password -->
                <div class="field">
                    <label for="confirmPassword">Confirm Password</label>
                    <div class="input-wrap">
                        <span class="field-icon password-lock" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <rect x="3" y="11" width="18" height="11" rx="2" />
                                <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                            </svg>
                        </span>
                        <input type="password" id="confirmPassword"
                            name="confirmPassword"
                            placeholder="Confirm password" required>
                        <button type="button" class="toggle-password"
                            aria-label="Show confirm password"
                            onclick="togglePassword('confirmPassword', this)">
                            <svg class="eye-svg" viewBox="0 0 24 24">
                                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Terms -->
                <div class="terms">
                    <input type="checkbox" id="terms" required>
                    <label for="terms">I agree to the Terms & Conditions</label>
                </div>

                <!-- Register Button -->
                <button type="submit" class="register-button">
                    <span>Create Account</span>
                    <svg viewBox="0 0 24 24">
                        <path d="M5 12h14M13 6l6 6-6 6" />
                    </svg>
                </button>

            </form>

            <!-- Login Link -->
            <div class="login-link">
                Already have an account?
                <a href="login.php">Login Now</a>
            </div>

            <!-- Footer -->
            <div class="card-footer">
                <span></span>
                Student Notes Sharing System
                <span></span>
            </div>

        </div>

    </main>

    <script>
        function togglePassword(inputId, button) {
            const passwordInput = document.getElementById(inputId);
            const svg = button.querySelector('.eye-svg');
            const isHidden = passwordInput.type === "password";

            passwordInput.type = isHidden ? "text" : "password";
            button.setAttribute("aria-label", isHidden ? "Hide password" : "Show password");

            if (isHidden) {
                svg.innerHTML = `
                    <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/>
                    <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/>
                    <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/>
                    <line x1="2" x2="22" y1="2" y2="22"/>
                `;
            } else {
                svg.innerHTML = `
                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>
                    <circle cx="12" cy="12" r="3"/>
                `;
            }
        }
    </script>

</body>

</html>
