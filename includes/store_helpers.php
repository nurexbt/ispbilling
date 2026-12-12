<?php
if (!function_exists('store_is_valid_ts')) {
    /**
     * Checks that a SQL timestamp/datetime value is non-empty and not a MySQL zero-date.
     */
    function store_is_valid_ts($val) {
        if (empty($val)) {
            return false;
        }
        $str = trim((string)$val);
        if ($str === '' || strpos($str, '0000-00-00') === 0) {
            return false;
        }
        $ts = strtotime($str);
        return ($ts !== false && $ts > 0);
    }
}

if (!function_exists('get_store_item_status_info')) {
    /**
     * Computes canonical store item status & In-Stock flag across Store views.
     * Ensures items not yet delivered (no employee, no delivered_at, no return_reason,
     * and not accepted/used directly) always show as "In Stock", and items approved
     * back into Store Stock also show as "In Stock" even if historical connection_request
     * rows reference the barcode.
     */
    function get_store_item_status_info($row) {
        $has_return = !empty($row['return_reason']);
        $has_emp = !empty($row['employee_name']) || !empty($row['delivered_to']);
        $has_delivered_at = store_is_valid_ts($row['delivered_at'] ?? null);
        $has_used_at = store_is_valid_ts($row['used_at'] ?? null);
        $has_cr = !empty($row['connection_request_id']);
        $has_approved = store_is_valid_ts($row['approved_at'] ?? null);
        $delivery_status = strtolower(trim((string)($row['delivery_status'] ?? 'pending')));

        $was_delivered_or_accepted = $has_emp || $has_delivered_at || in_array($delivery_status, ['accepted', 'used'], true);

        // Used only if not currently returned, and it has actually been delivered/accepted
        $is_used = !$has_return && $was_delivered_or_accepted && ($has_used_at || $delivery_status === 'used' || ($has_cr && !$has_approved));
        $is_in_stock = !$has_emp && !$has_return && !$is_used;

        if ($is_in_stock) {
            $current_status = 'In Stock';
        } elseif ($has_return) {
            $current_status = $row['return_reason'];
            if (strcasecmp($current_status, 'Damaged') === 0) {
                $current_status = 'Damage';
            }
        } elseif ($is_used) {
            $current_status = 'Used';
        } elseif ($has_emp) {
            $current_status = ($delivery_status === 'pending') ? 'Not approve yet' : 'Delivered';
        } else {
            $current_status = '';
        }

        return [
            'is_in_stock' => $is_in_stock,
            'is_used' => $is_used,
            'current_status' => $current_status,
        ];
    }
}

if (!function_exists('get_store_stepper_state')) {
    /**
     * Computes stepper step CSS classes & formatted timestamps for a store item row,
     * keeping the Used indicator consistent with canonical store status and ignoring
     * zero-dates or pre-delivery stale timestamps.
     */
    function get_store_stepper_state($row, $st_info = null, $time_format = 'd M, h:ia') {
        if ($st_info === null) {
            $st_info = get_store_item_status_info($row);
        }

        $has_created   = store_is_valid_ts($row['created_at'] ?? null);
        $has_delivered = store_is_valid_ts($row['delivered_at'] ?? null);
        $has_approved  = store_is_valid_ts($row['approved_at'] ?? null);
        $has_used_ts   = store_is_valid_ts($row['used_at'] ?? null);
        $has_returned  = store_is_valid_ts($row['returned_at'] ?? null);

        $show_used = !$st_info['is_in_stock'] && ($st_info['is_used'] || ($has_used_ts && $has_returned));

        return [
            's_added'      => 'completed',
            's_delivered'  => $has_delivered ? 'completed' : '',
            's_approved'   => $has_approved ? 'completed' : '',
            's_used'       => $show_used ? 'completed' : '',
            's_returned'   => $has_returned ? 'error' : '',
            't_added'      => $has_created ? date($time_format, strtotime($row['created_at'])) : '',
            't_delivered'  => $has_delivered ? date($time_format, strtotime($row['delivered_at'])) : '',
            't_approved'   => $has_approved ? date($time_format, strtotime($row['approved_at'])) : '',
            't_used'       => ($show_used && $has_used_ts) ? date($time_format, strtotime($row['used_at'])) : '',
            't_returned'   => $has_returned ? date($time_format, strtotime($row['returned_at'])) : '',
            'return_label' => !empty($row['return_reason']) ? htmlspecialchars($row['return_reason']) : 'Return',
        ];
    }
}
?>
