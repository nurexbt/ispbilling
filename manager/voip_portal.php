<?php
require_once '../includes/db.php';
$base_path = '../';
$is_manager = true;
$active_menu = 'voip_portal';
$page_title = 'VoIP Softphone';
$page_subtitle = 'Make & receive WebRTC voice calls and view call history';

include '../includes/header.php';
include 'includes/sidebar.php';
include '../includes/voip_portal_view.php';
include '../includes/footer.php';
