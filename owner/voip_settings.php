<?php
require_once '../includes/db.php';
$base_path = '../';
$is_owner = true;
$is_manager = true;
$active_menu = 'voip_settings';
$page_title = 'VoIP Setup (PBX & Extensions)';
$page_subtitle = 'Configure FreePBX / Asterisk WSS gateway and assign staff SIP extensions';
$voip_portal_url = 'voip_portal.php';

include '../includes/header.php';
include 'includes/sidebar.php';
include '../includes/voip_settings_view.php';
include '../includes/footer.php';
