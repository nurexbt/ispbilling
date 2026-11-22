<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/upload_helper.php';

header('Content-Type: application/json');

if (!has_permission('employee_add')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access Denied', 'status' => 'error']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $designation = trim($_POST['designation'] ?? '');
    $present_address = trim($_POST['present_address'] ?? '');
    $permanent_address = trim($_POST['permanent_address'] ?? '');
    $salary = floatval($_POST['salary'] ?? 0);
    $joining_date = trim($_POST['joining_date'] ?? '');

    if (empty($full_name) || empty($phone)) {
        echo json_encode(['status' => 'error', 'message' => 'Full Name and Phone are required.']);
        exit;
    }

    $profile_path = '';
    $nid_path = '';
    $allowed_images = ['jpg', 'jpeg', 'png', 'webp'];

    // Handle Profile Image Upload safely
    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
        $upload_res = validate_and_upload_file(
            $_FILES['profile_image'],
            '../uploads/employees/',
            $allowed_images,
            'emp_',
            5242880 // 5MB limit
        );
        if (!$upload_res['success']) {
            echo json_encode(['status' => 'error', 'message' => 'Profile Image Error: ' . $upload_res['message']]);
            exit;
        }
        $profile_path = 'uploads/employees/' . $upload_res['filename'];
    }

    // Handle NID Image Upload safely
    if (isset($_FILES['nid_image']) && $_FILES['nid_image']['error'] === UPLOAD_ERR_OK) {
        $upload_res = validate_and_upload_file(
            $_FILES['nid_image'],
            '../uploads/nids/',
            $allowed_images,
            'nid_',
            5242880 // 5MB limit
        );
        if (!$upload_res['success']) {
            echo json_encode(['status' => 'error', 'message' => 'NID Image Error: ' . $upload_res['message']]);
            exit;
        }
        $nid_path = 'uploads/nids/' . $upload_res['filename'];
    }

    // Prepared Statement Insertion (no SQL injection)
    $stmt = $conn->prepare("INSERT INTO employee_tbl (full_name, email, phone, designation, present_address, permanent_address, salary, joining_date, profile_image, nid_image) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'Failed to prepare database query.']);
        exit;
    }

    $stmt->bind_param("ssssssdsss", $full_name, $email, $phone, $designation, $present_address, $permanent_address, $salary, $joining_date, $profile_path, $nid_path);
    
    if ($stmt->execute()) {
        $stmt->close();
        echo json_encode(['status' => 'success', 'message' => 'Employee added successfully.']);
    } else {
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['status' => 'error', 'message' => 'Failed to add employee.']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
}
?>
