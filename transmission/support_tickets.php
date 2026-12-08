<?php
require_once '../includes/db.php';
$base_path = '../';
$is_transmission = true;

$active_menu = 'support_tickets';
$page_title = 'Support Tickets';
$page_subtitle = 'Manage support tickets and track progress';

require_once '../includes/auth.php';

// Fetch current database time for accurate duration calculations
$db_time_res = $conn->query("SELECT NOW() as current_db_time");
$current_db_time = $db_time_res->fetch_assoc()['current_db_time'];
$current_timestamp = strtotime($current_db_time);

// Helper function for time duration
function get_time_duration($timestamp, $current_timestamp) {
    $created_time = strtotime($timestamp);
    $diff = $current_timestamp - $created_time;

    if ($diff < 0) $diff = 0;
    if ($diff < 60) return "Just now";

    $days = floor($diff / (60 * 60 * 24));
    $hours = floor(($diff - $days * 60 * 60 * 24) / (60 * 60));
    $minutes = floor(($diff - $days * 60 * 60 * 24 - $hours * 60 * 60) / 60);

    $parts = [];
    if ($days > 0) $parts[] = $days . 'd';
    if ($hours > 0) $parts[] = $hours . 'h';
    if ($minutes > 0) $parts[] = $minutes . 'm';

    return implode(' ', $parts);
}

include '../includes/header.php';
include 'sidebar.php';

include '../includes/support_tickets_view.php';
