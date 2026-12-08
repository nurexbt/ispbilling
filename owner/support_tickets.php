<?php
require_once '../includes/db.php';
$base_path = '../';
$is_owner = true;
$is_manager = true;

$active_menu = 'support_tickets';
$page_title = 'Support Tickets';
$page_subtitle = 'Manage support tickets and track progress';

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

require_once '../includes/auth.php';

// Detect if user is a transmission portal user or manager and set flag for sidebar
if (has_permission('transmission_full_access') && !has_permission('dashboard_view')) {
    $is_transmission = true;
} elseif (has_permission('manager_full_access') && !has_permission('dashboard_view')) {
    $is_owner = true;
    $is_manager = true;
}

include '../includes/header.php';
include 'includes/sidebar.php';

include '../includes/support_tickets_view.php';
