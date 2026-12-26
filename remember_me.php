<?php

const REMEMBER_COOKIE_NAME = "student_notes_remember";
const REMEMBER_COOKIE_LIFETIME = 2592000;

function remember_cookie_options(int $expires): array
{
    $https = !empty($_SERVER["HTTPS"]) && strtolower((string)$_SERVER["HTTPS"]) !== "off";
    $https = $https || (isset($_SERVER["SERVER_PORT"]) && (int)$_SERVER["SERVER_PORT"] === 443);

    return [
        "expires" => $expires,
        "path" => "/",
        "secure" => $https,
        "httponly" => true,
        "samesite" => "Lax"
    ];
}

function clear_remember_cookie(): bool
{
    $cleared = setcookie(
        REMEMBER_COOKIE_NAME,
        "",
        remember_cookie_options(time() - 3600)
    );
    unset($_COOKIE[REMEMBER_COOKIE_NAME]);

    return $cleared;
}

function delete_remember_token(mysqli $conn, string $selector): bool
{
    $stmt = mysqli_prepare($conn, "DELETE FROM remember_tokens WHERE selector = ?");

    if (!$stmt) {
        error_log("Remember-me token delete prepare failed: " . mysqli_error($conn));
        return false;
    }

    mysqli_stmt_bind_param($stmt, "s", $selector);
    $deleted = mysqli_stmt_execute($stmt);

    if (!$deleted) {
        error_log("Remember-me token delete failed: " . mysqli_stmt_error($stmt));
    }

    mysqli_stmt_close($stmt);
    return $deleted;
}

function revoke_remember_token(mysqli $conn): bool
{
    $cookie = $_COOKIE[REMEMBER_COOKIE_NAME] ?? "";
    $success = true;

    if (is_string($cookie) && preg_match('/\A([a-f0-9]{32}):[a-f0-9]{64}\z/i', $cookie, $matches)) {
        $success = delete_remember_token($conn, strtolower($matches[1]));
    }

    return clear_remember_cookie() && $success;
}

function create_remember_token(mysqli $conn, int $userId): bool
{
    if (!revoke_remember_token($conn)) {
        return false;
    }

    $selector = bin2hex(random_bytes(16));
    $validator = bin2hex(random_bytes(32));
    $tokenHash = hash("sha256", $validator);
    $expiresAt = time() + REMEMBER_COOKIE_LIFETIME;
    $expiresAtSql = date("Y-m-d H:i:s", $expiresAt);

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO remember_tokens (user_id, selector, token_hash, expires_at) VALUES (?, ?, ?, ?)"
    );

    if (!$stmt) {
        error_log("Remember-me token insert prepare failed: " . mysqli_error($conn));
        return false;
    }

    mysqli_stmt_bind_param($stmt, "isss", $userId, $selector, $tokenHash, $expiresAtSql);
    $inserted = mysqli_stmt_execute($stmt);

    if (!$inserted) {
        error_log("Remember-me token insert failed: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return false;
    }

    mysqli_stmt_close($stmt);

    if (!setcookie(
        REMEMBER_COOKIE_NAME,
        $selector . ":" . $validator,
        remember_cookie_options($expiresAt)
    )) {
        delete_remember_token($conn, $selector);
        error_log("Remember-me cookie could not be set.");
        return false;
    }

    $_COOKIE[REMEMBER_COOKIE_NAME] = $selector . ":" . $validator;
    return true;
}

function restore_remembered_session(mysqli $conn): void
{
    if (
        session_status() !== PHP_SESSION_ACTIVE ||
        isset($_SESSION["user_id"]) ||
        !isset($_COOKIE[REMEMBER_COOKIE_NAME])
    ) {
        return;
    }

    $cookie = $_COOKIE[REMEMBER_COOKIE_NAME];
    if (!is_string($cookie) || !preg_match('/\A([a-f0-9]{32}):([a-f0-9]{64})\z/i', $cookie, $matches)) {
        clear_remember_cookie();
        return;
    }

    $selector = strtolower($matches[1]);
    $validator = strtolower($matches[2]);
    $stmt = mysqli_prepare(
        $conn,
        "SELECT user_id, token_hash, expires_at FROM remember_tokens WHERE selector = ? LIMIT 1"
    );

    if (!$stmt) {
        error_log("Remember-me token lookup prepare failed: " . mysqli_error($conn));
        clear_remember_cookie();
        return;
    }

    mysqli_stmt_bind_param($stmt, "s", $selector);
    $executed = mysqli_stmt_execute($stmt);

    if (!$executed) {
        error_log("Remember-me token lookup failed: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        clear_remember_cookie();
        return;
    }

    $result = mysqli_stmt_get_result($stmt);
    $token = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    if (!$token) {
        clear_remember_cookie();
        return;
    }

    if (strtotime($token["expires_at"]) <= time()) {
        delete_remember_token($conn, $selector);
        clear_remember_cookie();
        return;
    }

    if (!hash_equals((string)$token["token_hash"], hash("sha256", $validator))) {
        clear_remember_cookie();
        return;
    }

    $userId = (int)$token["user_id"];
    $userStmt = mysqli_prepare(
        $conn,
        "SELECT id, full_name, student_id, email, role, academic_term_id FROM users WHERE id = ? LIMIT 1"
    );

    if (!$userStmt) {
        error_log("Remember-me user lookup prepare failed: " . mysqli_error($conn));
        clear_remember_cookie();
        return;
    }

    mysqli_stmt_bind_param($userStmt, "i", $userId);
    $userExecuted = mysqli_stmt_execute($userStmt);

    if (!$userExecuted) {
        error_log("Remember-me user lookup failed: " . mysqli_stmt_error($userStmt));
        mysqli_stmt_close($userStmt);
        clear_remember_cookie();
        return;
    }

    $userResult = mysqli_stmt_get_result($userStmt);
    $user = mysqli_fetch_assoc($userResult);
    mysqli_stmt_close($userStmt);

    if (!$user) {
        delete_remember_token($conn, $selector);
        clear_remember_cookie();
        return;
    }

    if (!session_regenerate_id(true)) {
        error_log("Session ID could not be regenerated during remember-me login.");
        return;
    }

    $_SESSION["user_id"] = $user["id"];
    $_SESSION["full_name"] = $user["full_name"];
    $_SESSION["student_id"] = $user["student_id"];
    $_SESSION["email"] = $user["email"];
    $_SESSION["role"] = $user["role"];
    $_SESSION["academic_term_id"] = $user["academic_term_id"];
}
