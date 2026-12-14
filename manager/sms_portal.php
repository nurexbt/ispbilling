<?php
require_once '../includes/db.php';
$base_path = '../';
$is_manager = true;
$active_menu = 'sms_portal';
$page_title = 'SMS Portal';
$page_subtitle = 'Send SMS, check balance & view messaging history';

include '../includes/header.php';
include 'includes/sidebar.php';
include '../includes/sms_portal_view.php';
include '../includes/footer.php';
