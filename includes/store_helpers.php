<?php
if (!function_exists('get_store_item_status_info')) {
    /**
     * Computes canonical store item status & In-Stock flag across Store views.
     * Ensures items approved back into Store Stock (delivered_to IS NULL,
     * return_reason IS NULL, used_at IS NULL, approved_at IS NOT NULL) always
     * show as "In Stock" even if historical connection_request rows reference the barcode.
     */
    function get_store_item_status_info($row) {
        $has_return = !empty($row['return_reason']);
        $has_emp = !empty($row['employee_name']) || !empty($row['delivered_to']);
        $has_used_at = !empty($row['used_at']);
        $has_cr = !empty($row['connection_request_id']);
        $has_approved = !empty($row['approved_at']);

        // Used if explicitly marked used_at, or legacy cr link before any return-to-stock approval
        $is_used = !$has_return && ($has_used_at || ($has_cr && !$has_approved));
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
            $current_status = (($row['delivery_status'] ?? '') === 'pending') ? 'Not approve yet' : 'Delivered';
        } else {
            $current_status = '';
        }

        return [
            'is_in_stock' => $is_in_stock,
            'current_status' => $current_status,
        ];
    }
}
?>
