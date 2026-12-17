<?php
require_once '../includes/db.php';
$base_path = '../';
$is_owner = true;
$is_manager = true;
$active_menu = 'check_expiry';
$page_title = 'Check Expiry';
$page_subtitle = 'Custom billing date range expiry check & router disable';
include '../includes/header.php';

include 'includes/sidebar.php';
include '../includes/check_expiry_view.php';
include '../includes/footer.php';
