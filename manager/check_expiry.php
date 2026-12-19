<?php
require_once '../includes/db.php';
$base_path = '../';
$is_manager = true;
$active_menu = 'check_expiry';
$page_title = 'Check Expiry';
$page_subtitle = 'Custom billing date range expiry check & router disable';
include '../includes/header.php';

if (!function_exists('can_access_check_expiry') || !can_access_check_expiry()) {
    include 'includes/sidebar.php';
    echo '<div class="container-fluid p-4"><div class="alert alert-danger shadow-sm border-0"><i class="bi bi-exclamation-triangle-fill me-2"></i> Access Denied. You do not have permission to run custom expiry checks.</div></div>';
    include '../includes/footer.php';
    exit;
}

include 'includes/sidebar.php';
include '../includes/check_expiry_view.php';
include '../includes/footer.php';
