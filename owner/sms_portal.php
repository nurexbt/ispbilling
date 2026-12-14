<?php
require_once '../includes/db.php';
$base_path = '../';
$is_owner = true;
$is_manager = true;
$active_menu = 'sms_portal';
$page_title = 'SMS Portal';
$page_subtitle = 'Send SMS, check balance & view messaging history';
$show_sms_panel_link = true;
$sms_panel_url = 'sms_panel.php';

include '../includes/header.php';
include 'includes/sidebar.php';
include '../includes/sms_portal_view.php';
include '../includes/footer.php';
