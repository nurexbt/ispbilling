<?php
require_once 'includes/db.php';
$active_menu = 'check_expiry';
$page_title = 'Check Expiry';
$page_subtitle = 'Custom billing date range expiry check & router disable';
include 'includes/header.php';

$canCheckExpiry = function_exists('can_access_check_expiry')
    ? can_access_check_expiry()
    : ((function_exists('is_owner_portal_user') && is_owner_portal_user())
        || has_permission('owner_full_access')
        || has_permission('global_full_access')
        || has_permission('customer_edit'));

if (!$canCheckExpiry) {
    include 'includes/sidebar.php';
    echo '<div class="container-fluid p-4"><div class="alert alert-danger shadow-sm border-0"><i class="bi bi-exclamation-triangle-fill me-2"></i> Access Denied. You do not have permission to run custom expiry checks.</div></div>';
    include 'includes/footer.php';
    exit;
}

include 'includes/sidebar.php';
include 'includes/check_expiry_view.php';
include 'includes/footer.php';
