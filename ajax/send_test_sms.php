<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/sms_template_helper.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

@set_time_limit(180);

$sms_type  = trim($_POST['sms_type'] ?? 'single');
$bulk_mode = trim($_POST['bulk_mode'] ?? 'manual');
$message   = trim($_POST['message'] ?? '');

if ($message === '') {
    echo json_encode(['status' => 'error', 'message' => 'Message content is required.']);
    exit;
}

// Get gateway configuration
$res = $conn->query("SELECT * FROM sms_settings_tbl LIMIT 1");
if (!$res || $res->num_rows == 0) {
    echo json_encode(['status' => 'error', 'message' => 'SMS gateway is not configured.']);
    exit;
}

$settings = $res->fetch_assoc();
if (intval($settings['is_active'] ?? 0) !== 1) {
    echo json_encode(['status' => 'error', 'message' => 'SMS Gateway is currently disabled in settings.']);
    exit;
}

if (empty($settings['gateway_url']) || empty($settings['api_key']) || empty($settings['sender_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Gateway configuration is incomplete.']);
    exit;
}

$gateway_url = rtrim($settings['gateway_url'], '/');
if (strpos($gateway_url, '/api/v3') !== false) {
    $base_url = substr($gateway_url, 0, strpos($gateway_url, '/api/v3') + 7);
} else {
    $base_url = $gateway_url . '/api/v3';
}

$api_token   = $settings['api_key'];
$sid         = $settings['sender_id'];
$companyName = sms_get_company_name($conn);
$user_id     = intval($_SESSION['user_id']);

function sms_make_csms_id() {
    return substr(str_shuffle(str_repeat('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ', 4)), 0, 20);
}

function sms_curl_post_json($url, array $payload) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Accept: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

    $response = curl_exec($ch);
    $err      = curl_error($ch);
    curl_close($ch);

    return [$response, $err];
}

function sms_curl_multi_personalized($url, array $items) {
    $results = [];
    foreach (array_chunk($items, 15) as $wave) {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($wave as $idx => $item) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($item['payload'], JSON_UNESCAPED_UNICODE));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Accept: application/json']);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_multi_add_handle($mh, $ch);
            $handles[$idx] = ['ch' => $ch, 'meta' => $item['meta']];
        }

        $running = null;
        do {
            $mrc = curl_multi_exec($mh, $running);
            if ($running > 0) {
                curl_multi_select($mh, 0.2);
            }
        } while ($running > 0 && $mrc === CURLM_OK);

        foreach ($handles as $h) {
            $ch   = $h['ch'];
            $resp = curl_multi_getcontent($ch);
            $err  = curl_error($ch);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            $ok = false;
            if (!$err && $resp) {
                $decoded = json_decode($resp, true);
                if (is_array($decoded) && isset($decoded['status']) && $decoded['status'] === 'SUCCESS') {
                    $ok = true;
                }
            }
            $results[] = [
                'meta'     => $h['meta'],
                'ok'       => $ok,
                'err'      => $err,
                'response' => $resp
            ];
        }
        curl_multi_close($mh);
    }
    return $results;
}

function sms_log_history($conn, $recipient_log, $message, $status_type, $api_response, $user_id, $bulk_numbers_arr = null) {
    $bulk_json = null;
    if (is_array($bulk_numbers_arr) && !empty($bulk_numbers_arr)) {
        $bulk_json = json_encode($bulk_numbers_arr, JSON_UNESCAPED_UNICODE);
        // Fit comfortably inside TEXT (65,535 bytes)
        while ($bulk_json !== false && strlen($bulk_json) > 60000 && count($bulk_numbers_arr) > 1) {
            $bulk_numbers_arr = array_slice($bulk_numbers_arr, 0, count($bulk_numbers_arr) - 50);
            $bulk_json = json_encode($bulk_numbers_arr, JSON_UNESCAPED_UNICODE);
        }
    }
    if (strlen((string)$api_response) > 60000) {
        $api_response = substr((string)$api_response, 0, 60000) . '...';
    }
    $recipient_log = substr((string)$recipient_log, 0, 50);
    $stmt = $conn->prepare("INSERT INTO sms_history_tbl (recipient_number, message, status, api_response, sent_by, bulk_numbers) VALUES (?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("ssssis", $recipient_log, $message, $status_type, $api_response, $user_id, $bulk_json);
        $stmt->execute();
        $stmt->close();
    }
}

// ── 1. Single SMS ─────────────────────────────────────────────────────────────
if ($sms_type === 'single') {
    $customer_id  = intval($_POST['customer_id'] ?? 0);
    $phone_number = trim($_POST['phone_number'] ?? '');
    $finalMsg     = str_replace('{company}', $companyName, $message);

    if ($customer_id > 0) {
        $cStmt = $conn->prepare("SELECT c.id, c.username, c.name, c.phone, c.billing_date, c.previous_due, c.advance_payment,
                                        c.status, c.pppoe_status, COALESCE(a.area_name, '') AS area_name,
                                        DATEDIFF(c.billing_date, CURDATE()) AS days_remaining
                                 FROM customer_tbl c
                                 LEFT JOIN area_tbl a ON c.area_id = a.id
                                 WHERE c.id = ? LIMIT 1");
        if ($cStmt) {
            $cStmt->bind_param("i", $customer_id);
            $cStmt->execute();
            $cRes = $cStmt->get_result();
            if ($cRes && ($cRow = $cRes->fetch_assoc())) {
                $cVars = sms_build_customer_vars($cRow, $companyName);
                if ($phone_number === '' && $cVars['phone'] !== '') {
                    $phone_number = $cVars['phone'];
                }
                $finalMsg = sms_render_customer_message($message, $cVars);
            }
            $cStmt->close();
        }
    }

    if ($phone_number === '') {
        echo json_encode(['status' => 'error', 'message' => 'Phone number is required.']);
        exit;
    }

    $cleaned_number = sms_clean_msisdn($phone_number);
    if ($cleaned_number === '') {
        echo json_encode(['status' => 'error', 'message' => 'Invalid phone number.']);
        exit;
    }

    $payload = [
        'api_token' => $api_token,
        'sid'       => $sid,
        'msisdn'    => $cleaned_number,
        'sms'       => $finalMsg,
        'csms_id'   => sms_make_csms_id()
    ];

    list($response, $err) = sms_curl_post_json($base_url . '/send-sms', $payload);
    if ($err) {
        $status_type  = 'error';
        $res_message  = 'cURL Error: ' . $err;
        $api_response = $err;
    } else {
        $resp_data = json_decode($response, true);
        if ($resp_data && isset($resp_data['status']) && $resp_data['status'] === 'SUCCESS') {
            $status_type = 'success';
            $res_message = 'SMS sent successfully.';
        } else {
            $status_type = 'failed';
            $res_message = $resp_data['error_message'] ?? 'SMS Request Failed.';
        }
        $api_response = $response;
    }

    sms_log_history($conn, $cleaned_number, $finalMsg, $status_type, $api_response, $user_id, null);
    echo json_encode(['status' => $status_type, 'message' => $res_message, 'api_response' => $api_response]);
    exit;
}

// ── 2. Bulk SMS (Filtered Customers: Billing Reminder / General Notice) ────────
if ($bulk_mode === 'billing_reminder' || $bulk_mode === 'general_notice') {
    $rawIds = trim($_POST['recipient_ids'] ?? '');
    if ($rawIds === '') {
        echo json_encode(['status' => 'error', 'message' => 'Please select at least one customer recipient.']);
        exit;
    }

    $idList = array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,]+/', $rawIds, -1, PREG_SPLIT_NO_EMPTY)), function ($id) {
        return $id > 0;
    })));

    if (empty($idList)) {
        echo json_encode(['status' => 'error', 'message' => 'No valid customer IDs selected.']);
        exit;
    }

    $inSql = implode(',', $idList);
    $sql = "SELECT c.id, c.username, c.name, c.phone, c.billing_date, c.previous_due, c.advance_payment,
                   c.status, c.pppoe_status, COALESCE(a.area_name, '') AS area_name,
                   DATEDIFF(c.billing_date, CURDATE()) AS days_remaining
            FROM customer_tbl c
            LEFT JOIN area_tbl a ON c.area_id = a.id
            WHERE c.id IN ($inSql)
              AND c.phone IS NOT NULL AND TRIM(c.phone) != ''
            ORDER BY c.billing_date ASC, c.username ASC";

    $custRes = $conn->query($sql);
    $customers = [];
    if ($custRes) {
        while ($row = $custRes->fetch_assoc()) {
            $vars = sms_build_customer_vars($row, $companyName);
            if ($vars['phone'] !== '') {
                $customers[] = $vars;
            }
        }
    }

    if (empty($customers)) {
        echo json_encode(['status' => 'error', 'message' => 'None of the selected customers have a valid phone number.']);
        exit;
    }

    $hasPersonalizedTags = (bool)preg_match('/\{(username|name|payable_amount|days_text|days_phrase|days_remaining|expire_date)\}/', $message);

    if ($hasPersonalizedTags) {
        // Send individual personalized SMS concurrently in batches
        $items = [];
        $recipientLabels = [];
        $sampleMsg = '';

        foreach ($customers as $c) {
            $rendered = sms_render_customer_message($message, $c);
            if ($sampleMsg === '') {
                $sampleMsg = $rendered;
            }
            $recipientLabels[] = $c['username'] . ' (' . $c['phone'] . ')';
            $items[] = [
                'meta'    => $c['username'] . ':' . $c['phone'],
                'payload' => [
                    'api_token' => $api_token,
                    'sid'       => $sid,
                    'msisdn'    => $c['phone'],
                    'sms'       => $rendered,
                    'csms_id'   => sms_make_csms_id()
                ]
            ];
        }

        $results = sms_curl_multi_personalized($base_url . '/send-sms', $items);
        $okCount = 0;
        $failCount = 0;
        $respSamples = [];
        foreach ($results as $r) {
            if ($r['ok']) {
                $okCount++;
            } else {
                $failCount++;
                if (count($respSamples) < 5) {
                    $respSamples[] = $r['meta'] . ' => ' . ($r['err'] ?: $r['response']);
                }
            }
        }

        $status_type = ($okCount > 0) ? 'success' : 'failed';
        $prefix = ($bulk_mode === 'billing_reminder') ? 'Billing Reminder' : 'Bulk';
        $recipient_log = $prefix . ' (' . count($customers) . ' customers)';
        $summaryResp = json_encode([
            'mode'    => $bulk_mode,
            'total'   => count($customers),
            'sent'    => $okCount,
            'failed'  => $failCount,
            'samples' => $respSamples
        ], JSON_UNESCAPED_UNICODE);

        sms_log_history($conn, $recipient_log, $sampleMsg, $status_type, $summaryResp, $user_id, $recipientLabels);

        if ($okCount > 0 && $failCount === 0) {
            echo json_encode(['status' => 'success', 'message' => "Personalized SMS sent successfully to {$okCount} customer(s)."]);
        } elseif ($okCount > 0) {
            echo json_encode(['status' => 'success', 'message' => "Sent to {$okCount} customer(s), failed for {$failCount}."]);
        } else {
            echo json_encode(['status' => 'failed', 'message' => "Failed to send SMS to all {$failCount} customer(s).", 'api_response' => $summaryResp]);
        }
        exit;
    }

    // Static General Notice -> deduplicate numbers & send in batches of 100
    $finalMsg = str_replace('{company}', $companyName, $message);
    $cleanNumbers = [];
    $seenPhones = [];
    foreach ($customers as $c) {
        if (!isset($seenPhones[$c['phone']])) {
            $seenPhones[$c['phone']] = true;
            $cleanNumbers[] = $c['phone'];
        }
    }

    $batchOk = 0;
    $batchFail = 0;
    $batchResponses = [];
    foreach (array_chunk($cleanNumbers, 100) as $chunk) {
        $uid = sms_make_csms_id();
        $payload = [
            'api_token'     => $api_token,
            'sid'           => $sid,
            'msisdn'        => $chunk,
            'sms'           => $finalMsg,
            'batch_csms_id' => $uid,
            'csms_id'       => $uid
        ];
        list($response, $err) = sms_curl_post_json($base_url . '/send-sms/bulk', $payload);
        $decoded = $response ? json_decode($response, true) : null;
        if (!$err && is_array($decoded) && isset($decoded['status']) && $decoded['status'] === 'SUCCESS') {
            $batchOk += count($chunk);
        } else {
            $batchFail += count($chunk);
        }
        $batchResponses[] = $err ?: $response;
    }

    $status_type = ($batchOk > 0) ? 'success' : 'failed';
    $recipient_log = 'Notice (' . count($cleanNumbers) . ' numbers)';
    $combinedResp = count($batchResponses) === 1 ? $batchResponses[0] : json_encode($batchResponses, JSON_UNESCAPED_UNICODE);

    sms_log_history($conn, $recipient_log, $finalMsg, $status_type, $combinedResp, $user_id, $cleanNumbers);

    if ($batchOk > 0 && $batchFail === 0) {
        echo json_encode(['status' => 'success', 'message' => "General Notice sent successfully to {$batchOk} numbers."]);
    } elseif ($batchOk > 0) {
        echo json_encode(['status' => 'success', 'message' => "Notice sent to {$batchOk} numbers, failed for {$batchFail}."]);
    } else {
        echo json_encode(['status' => 'failed', 'message' => 'Bulk notice request failed.', 'api_response' => $combinedResp]);
    }
    exit;
}

// ── 3. Manual Bulk SMS (pasted numbers, chunked in 100s) ──────────────────────
$bulk_numbers = trim($_POST['bulk_numbers'] ?? '');
if ($bulk_numbers === '') {
    echo json_encode(['status' => 'error', 'message' => 'Recipient numbers are required.']);
    exit;
}

$rawNumbers = preg_split('/[\s,]+/', $bulk_numbers, -1, PREG_SPLIT_NO_EMPTY);
$cleanNumbers = [];
foreach ($rawNumbers as $num) {
    $cleaned = sms_clean_msisdn($num);
    if ($cleaned !== '') {
        $cleanNumbers[] = $cleaned;
    }
}
$cleanNumbers = array_values(array_unique($cleanNumbers));

if (empty($cleanNumbers)) {
    echo json_encode(['status' => 'error', 'message' => 'No valid recipient numbers found.']);
    exit;
}

$finalMsg = str_replace('{company}', $companyName, $message);
$batchOk = 0;
$batchFail = 0;
$batchResponses = [];
foreach (array_chunk($cleanNumbers, 100) as $chunk) {
    $uid = sms_make_csms_id();
    $payload = [
        'api_token'     => $api_token,
        'sid'           => $sid,
        'msisdn'        => $chunk,
        'sms'           => $finalMsg,
        'batch_csms_id' => $uid,
        'csms_id'       => $uid
    ];
    list($response, $err) = sms_curl_post_json($base_url . '/send-sms/bulk', $payload);
    $decoded = $response ? json_decode($response, true) : null;
    if (!$err && is_array($decoded) && isset($decoded['status']) && $decoded['status'] === 'SUCCESS') {
        $batchOk += count($chunk);
    } else {
        $batchFail += count($chunk);
    }
    $batchResponses[] = $err ?: $response;
}

$status_type = ($batchOk > 0) ? 'success' : 'failed';
$recipient_log = 'Bulk (' . count($cleanNumbers) . ' numbers)';
$combinedResp = count($batchResponses) === 1 ? $batchResponses[0] : json_encode($batchResponses, JSON_UNESCAPED_UNICODE);

sms_log_history($conn, $recipient_log, $finalMsg, $status_type, $combinedResp, $user_id, $cleanNumbers);

if ($batchOk > 0 && $batchFail === 0) {
    echo json_encode(['status' => 'success', 'message' => "SMS sent successfully to {$batchOk} numbers."]);
} elseif ($batchOk > 0) {
    echo json_encode(['status' => 'success', 'message' => "SMS sent to {$batchOk} numbers, failed for {$batchFail}."]);
} else {
    echo json_encode(['status' => 'failed', 'message' => 'Bulk SMS request failed.', 'api_response' => $combinedResp]);
}
?>
