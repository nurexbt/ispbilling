<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/upload_helper.php';

header('Content-Type: application/json');

if (!has_permission('employee_edit')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access Denied', 'status' => 'error']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['employee_id'] ?? 0);
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $designation = trim($_POST['designation'] ?? '');
    $present_address = trim($_POST['present_address'] ?? '');
    $permanent_address = trim($_POST['permanent_address'] ?? '');
    $salary = floatval($_POST['salary'] ?? 0);
    $joining_date = trim($_POST['joining_date'] ?? '');

    if (empty($id) || empty($full_name) || empty($phone)) {
        echo json_encode(['status' => 'error', 'message' => 'Employee ID, Name and Phone are required.']);
        exit;
    }

    $allowed_images = ['jpg', 'jpeg', 'png', 'webp'];
    $new_profile_path = null;
    $new_nid_path = null;

    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
        $upload_res = validate_and_upload_file(
            $_FILES['profile_image'],
            '../uploads/employees/',
            $allowed_images,
            'emp_',
            5242880
        );
        if (!$upload_res['success']) {
            echo json_encode(['status' => 'error', 'message' => 'Profile Image Error: ' . $upload_res['message']]);
            exit;
        }
        $new_profile_path = 'uploads/employees/' . $upload_res['filename'];
    }

    if (isset($_FILES['nid_image']) && $_FILES['nid_image']['error'] === UPLOAD_ERR_OK) {
        $upload_res = validate_and_upload_file(
            $_FILES['nid_image'],
            '../uploads/nids/',
            $allowed_images,
            'nid_',
            5242880
        );
        if (!$upload_res['success']) {
            echo json_encode(['status' => 'error', 'message' => 'NID Image Error: ' . $upload_res['message']]);
            exit;
        }
        $new_nid_path = 'uploads/nids/' . $upload_res['filename'];
    }

    // Dynamic prepared statement update
    $fields = "full_name = ?, email = ?, phone = ?, designation = ?, present_address = ?, permanent_address = ?, salary = ?, joining_date = ?";
    $params = [$full_name, $email, $phone, $designation, $present_address, $permanent_address, $salary, $joining_date];
    $types = "ssssssds";

    if ($new_profile_path !== null) {
        $fields .= ", profile_image = ?";
        $params[] = $new_profile_path;
        $types .= "s";
    }

    if ($new_nid_path !== null) {
        $fields .= ", nid_image = ?";
        $params[] = $new_nid_path;
        $types .= "s";
    }

    $sql = "UPDATE employee_tbl SET $fields WHERE id = ?";
    $params[] = $id;
    $types .= "i";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'Failed to prepare update query.']);
        exit;
    }

    $stmt->bind_param($types, ...$params);

    if ($stmt->execute()) {
        $stmt->close();
        echo json_encode(['status' => 'success', 'message' => 'Employee updated successfully.']);
    } else {
        $stmt->close();
        echo json_encode(['status' => 'error', 'message' => 'Failed to update employee.']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
}
?>
