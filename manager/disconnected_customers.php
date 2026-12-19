<?php
require_once '../includes/db.php';
$base_path = '../';
$is_manager = true;
$active_menu = 'disconnected_customers';
$page_title = 'Disconnected Customers';
$page_subtitle = 'Archived customers moved from active list';
include '../includes/header.php';
include 'includes/sidebar.php';

include '../includes/disconnected_customers_view.php';

include '../includes/footer.php';
