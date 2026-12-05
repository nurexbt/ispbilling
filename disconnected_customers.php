<?php
require_once 'includes/db.php';
$active_menu = 'disconnected_customers';
$page_title = 'Disconnected Customers';
$page_subtitle = 'Archived customers manually moved by Portal Owner';
include 'includes/header.php';
include 'includes/sidebar.php';

include 'includes/disconnected_customers_view.php';

include 'includes/footer.php';
