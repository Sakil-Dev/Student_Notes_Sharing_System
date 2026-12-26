<?php
session_start();

require_once "db.php";

if (!revoke_remember_token($conn)) {
    error_log("Remember-me token could not be revoked during logout.");
}

session_unset();
session_destroy();

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    $sessionCookie = [
        "expires" => time() - 42000,
        "path" => $params["path"],
        "domain" => $params["domain"],
        "secure" => $params["secure"],
        "httponly" => $params["httponly"]
    ];

    if (isset($params["samesite"])) {
        $sessionCookie["samesite"] = $params["samesite"];
    }

    setcookie(session_name(), "", $sessionCookie);
}

header("Location: login.php");
exit();