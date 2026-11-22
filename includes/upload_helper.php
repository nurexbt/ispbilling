<?php
/**
 * includes/upload_helper.php
 * Centralized, secure file upload validation and processing.
 * Enforces strict extension whitelists, MIME-type verification, non-executable naming, and size restrictions.
 */

if (!function_exists('is_safe_file_extension')) {
    function is_safe_file_extension($filename, array $allowed_extensions) {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        // Dangerous executable extensions that MUST NEVER be allowed
        $blacklisted = [
            'php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar', 'phps', 
            'exe', 'bat', 'cmd', 'sh', 'pl', 'py', 'cgi', 'js', 'vbs',
            'html', 'htm', 'shtml', 'htaccess', 'ini', 'svg', 'asp', 'aspx'
        ];
        
        if (in_array($ext, $blacklisted, true)) {
            return false;
        }
        
        return in_array($ext, array_map('strtolower', $allowed_extensions), true);
    }
}

if (!function_exists('validate_and_upload_file')) {
    function validate_and_upload_file($file, $target_dir, array $allowed_exts = ['jpg', 'jpeg', 'png', 'webp', 'pdf'], $prefix = 'file_', $max_bytes = 10485760) {
        if (!isset($file['error']) || is_array($file['error'])) {
            return ['success' => false, 'message' => 'Invalid file upload parameters.'];
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors = [
                UPLOAD_ERR_INI_SIZE   => 'The uploaded file exceeds the upload_max_filesize limit.',
                UPLOAD_ERR_FORM_SIZE  => 'The uploaded file exceeds the MAX_FILE_SIZE directive.',
                UPLOAD_ERR_PARTIAL    => 'The uploaded file was only partially uploaded.',
                UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing a temporary folder.',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
                UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the file upload.',
            ];
            return ['success' => false, 'message' => $errors[$file['error']] ?? 'Unknown upload error.'];
        }

        if ($file['size'] > $max_bytes) {
            $mb = round($max_bytes / (1024 * 1024));
            return ['success' => false, 'message' => "File size exceeds {$mb}MB limit."];
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!is_safe_file_extension($file['name'], $allowed_exts)) {
            return ['success' => false, 'message' => 'File extension not permitted. Allowed: ' . implode(', ', $allowed_exts)];
        }

        // MIME-type verification via finfo
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            $allowed_mimes = [
                'jpg'  => ['image/jpeg', 'image/pjpeg'],
                'jpeg' => ['image/jpeg', 'image/pjpeg'],
                'png'  => ['image/png'],
                'webp' => ['image/webp'],
                'gif'  => ['image/gif'],
                'pdf'  => ['application/pdf'],
                'txt'  => ['text/plain'],
                'csv'  => ['text/plain', 'text/csv', 'application/vnd.ms-excel', 'text/x-csv', 'text/comma-separated-values']
            ];

            if (isset($allowed_mimes[$ext])) {
                $expected = $allowed_mimes[$ext];
                $match = is_array($expected) ? in_array($mime, $expected, true) : ($mime === $expected);
                if (!$match) {
                    return ['success' => false, 'message' => "Invalid file content type ($mime)."];
                }
            }
        }

        if (!file_exists($target_dir)) {
            @mkdir($target_dir, 0755, true);
        }

        // Generate unpredictable, safe filename to prevent overwriting and path traversal
        $safe_filename = $prefix . bin2hex(random_bytes(8)) . '_' . time() . '.' . $ext;
        $destination = rtrim($target_dir, '/\\') . DIRECTORY_SEPARATOR . $safe_filename;

        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            return ['success' => false, 'message' => 'Failed to save uploaded file.'];
        }

        return [
            'success'   => true,
            'filename'  => $safe_filename,
            'full_path' => $destination,
            'extension' => $ext
        ];
    }
}
