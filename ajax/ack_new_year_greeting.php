<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

unset($_SESSION['show_new_year_2027_modal'], $_SESSION['show_cp_new_year_2027_modal']);

header('Content-Type: application/json; charset=utf-8');
echo json_encode(['status' => 'ok']);
