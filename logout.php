<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!empty($_SESSION['user_id'])) {
    require_once 'includes/db.php';
    $uid = intval($_SESSION['user_id']);
    if (isset($conn) && $conn instanceof mysqli && $uid > 0) {
        @$conn->query("UPDATE portal_user_tbl SET app_notif_token = NULL WHERE id = {$uid}");
    }
}
session_unset();
session_destroy();
header("Location: login.php");
exit;
?>
