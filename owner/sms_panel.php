<?php
require_once '../includes/db.php';
$base_path = '../';
$is_owner = true;
$is_manager = true;
$active_menu = 'sms_panel';
$page_title = 'SMS Panel';
$page_subtitle = 'Setup SMS Gateway API & verify connectivity';

include '../includes/header.php';
include 'includes/sidebar.php';
include '../includes/sms_panel_view.php';
include '../includes/footer.php';
