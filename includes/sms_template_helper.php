<?php
/**
 * Shared helpers for SMS customer normalization, Bangla formatting, and template rendering.
 */

if (!function_exists('sms_clean_msisdn')) {
    function sms_clean_msisdn($number) {
        $cleaned = preg_replace('/[^0-9]/', '', (string)$number);
        // Normalize 10-digit Bangladeshi local numbers stored without leading 0 (e.g. 17XXXXXXXX -> 017XXXXXXXX)
        if (strlen($cleaned) === 10 && $cleaned[0] === '1') {
            $cleaned = '0' . $cleaned;
        }
        return $cleaned;
    }
}

if (!function_exists('sms_to_bangla_digits')) {
    function sms_to_bangla_digits($value) {
        $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        return str_replace($en, $bn, (string)$value);
    }
}

if (!function_exists('sms_get_company_name')) {
    function sms_get_company_name($conn) {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $cached = 'Linko ISP';
        $res = @$conn->query("SELECT company_name FROM company_tbl LIMIT 1");
        if ($res && ($row = $res->fetch_assoc())) {
            $name = trim((string)($row['company_name'] ?? ''));
            if ($name !== '') {
                $cached = $name;
            }
        }
        return $cached;
    }
}

if (!function_exists('sms_format_amount')) {
    function sms_format_amount($amount) {
        $val = max(0, round((float)$amount, 2));
        if (abs($val - round($val)) < 0.005) {
            return (string)intval(round($val));
        }
        return number_format($val, 2, '.', '');
    }
}

if (!function_exists('sms_build_customer_vars')) {
    function sms_build_customer_vars(array $row, $companyName = 'Linko ISP') {
        $due = max(0, round((float)($row['previous_due'] ?? 0) - (float)($row['advance_payment'] ?? 0), 2));
        $billingDate = trim((string)($row['billing_date'] ?? ''));
        $daysRemaining = null;
        if (isset($row['days_remaining']) && $row['days_remaining'] !== null && $row['days_remaining'] !== '') {
            $daysRemaining = intval($row['days_remaining']);
        } elseif ($billingDate !== '') {
            $todayTs = strtotime(date('Y-m-d'));
            $billTs = strtotime($billingDate);
            if ($billTs !== false) {
                $daysRemaining = intval(round(($billTs - $todayTs) / 86400));
            }
        }

        if ($daysRemaining === null) {
            $daysText = '';
            $daysPhrase = '';
            $daysNumStr = '';
        } elseif ($daysRemaining < 0) {
            $daysText = 'মেয়াদ উত্তীর্ণ';
            $daysPhrase = 'মেয়াদ উত্তীর্ণ হয়েছে';
            $daysNumStr = sms_to_bangla_digits($daysRemaining);
        } elseif ($daysRemaining === 0) {
            $daysText = 'আজকে (০ দিন)';
            $daysPhrase = 'আজ শেষ দিন';
            $daysNumStr = '০';
        } else {
            $bnDays = sms_to_bangla_digits($daysRemaining);
            $daysText = $bnDays . ' দিন';
            $daysPhrase = 'আর মাত্র ' . $bnDays . ' দিন বাকি';
            $daysNumStr = $bnDays;
        }

        return [
            'id'             => intval($row['id'] ?? 0),
            'username'       => (string)($row['username'] ?? ''),
            'name'           => (string)($row['name'] ?? ''),
            'phone'          => sms_clean_msisdn($row['phone'] ?? ''),
            'raw_phone'      => (string)($row['phone'] ?? ''),
            'area_name'      => (string)($row['area_name'] ?? ''),
            'subarea_name'   => (string)($row['subarea_name'] ?? ''),
            'billing_date'   => $billingDate,
            'expire_date'    => $billingDate !== '' ? date('d M Y', strtotime($billingDate)) : 'N/A',
            'days_remaining' => $daysRemaining,
            'days_num_bn'    => $daysNumStr,
            'days_text'      => $daysText,
            'days_phrase'    => $daysPhrase,
            'payable_num'    => $due,
            'payable_amount' => sms_format_amount($due),
            'company'        => $companyName,
            'status'         => (string)($row['status'] ?? 'Active'),
            'pppoe_status'   => (string)($row['pppoe_status'] ?? '')
        ];
    }
}

if (!function_exists('sms_render_customer_message')) {
    function sms_render_customer_message($template, array $vars) {
        $replacements = [
            '{username}'       => $vars['username'] ?? '',
            '{name}'           => $vars['name'] ?? '',
            '{payable_amount}' => $vars['payable_amount'] ?? '0',
            '{days_text}'      => $vars['days_text'] ?? '',
            '{days_phrase}'    => $vars['days_phrase'] ?? '',
            '{days_remaining}' => $vars['days_num_bn'] ?? '',
            '{expire_date}'    => $vars['expire_date'] ?? '',
            '{company}'        => $vars['company'] ?? 'Linko ISP',
        ];
        return strtr((string)$template, $replacements);
    }
}
?>
