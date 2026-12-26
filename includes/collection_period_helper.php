<?php
/**
 * Shared Month / Year / Date-range filter helpers for Amount Collect & Processor Ledger.
 */

if (!function_exists('collection_months_map')) {
    function collection_months_map() {
        return [
            '01' => 'January',
            '02' => 'February',
            '03' => 'March',
            '04' => 'April',
            '05' => 'May',
            '06' => 'June',
            '07' => 'July',
            '08' => 'August',
            '09' => 'September',
            '10' => 'October',
            '11' => 'November',
            '12' => 'December',
        ];
    }
}

if (!function_exists('collection_real_payment_sql')) {
    /**
     * Excludes internal advance-balance adjustments ('Adjust') from collected totals
     * so previous months' advance payments are never double-counted in later months.
     */
    function collection_real_payment_sql($alias = '') {
        $col = ($alias !== '' ? rtrim($alias, '.') . '.' : '') . 'payment_method';
        return "COALESCE({$col}, '') != 'Adjust'";
    }
}

if (!function_exists('collection_handover_effective_date_expr')) {
    /**
     * Attributes a handover record to its target collection date (for_date) when set,
     * falling back to DATE(handover_date), keeping cross-month handovers in their own month.
     */
    function collection_handover_effective_date_expr($alias = '') {
        $prefix = ($alias !== '' ? rtrim($alias, '.') . '.' : '');
        return "COALESCE({$prefix}for_date, DATE({$prefix}handover_date))";
    }
}

if (!function_exists('collection_available_years')) {
    function collection_available_years($conn = null) {
        $cur_year = (int)date('Y');
        $min_year = min($cur_year, 2023);
        if ($conn instanceof mysqli) {
            $res = @$conn->query("SELECT LEAST(COALESCE((SELECT MIN(YEAR(payment_date)) FROM payment_tbl WHERE payment_date IS NOT NULL), YEAR(CURDATE())), COALESCE((SELECT MIN(YEAR(COALESCE(for_date, handover_date))) FROM collector_handover_tbl WHERE COALESCE(for_date, handover_date) IS NOT NULL), YEAR(CURDATE()))) AS min_y");
            if ($res && ($row = $res->fetch_assoc()) && !empty($row['min_y'])) {
                $db_min = (int)$row['min_y'];
                if ($db_min >= 2015 && $db_min < $min_year) {
                    $min_year = $db_min;
                }
            }
        }
        $years = [];
        for ($y = $cur_year + 1; $y >= $min_year; $y--) {
            $years[] = (string)$y;
        }
        return $years;
    }
}

if (!function_exists('resolve_collection_period')) {
    /**
     * Resolves month/year/custom date filters from $_GET or $_POST,
     * defaulting to the current month & year when no filter is supplied.
     */
    function resolve_collection_period(array $input, $conn = null) {
        $months_map = collection_months_map();
        $cur_month = date('m');
        $cur_year = date('Y');

        $raw_from = trim((string)($input['date_from'] ?? ''));
        $raw_to   = trim((string)($input['date_to'] ?? ''));
        $date_from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw_from) ? $raw_from : '';
        $date_to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw_to) ? $raw_to : '';

        $has_month_year = (isset($input['month']) && $input['month'] !== '') || (isset($input['year']) && $input['year'] !== '');

        if ($date_from !== '' || $date_to !== '') {
            $mode = 'custom_range';
            $month = '';
            $year = '';
            $is_current_month = false;
            $label = ($date_from !== '' ? date('d M Y', strtotime($date_from)) : 'Start')
                   . ' – '
                   . ($date_to !== '' ? date('d M Y', strtotime($date_to)) : 'Today');
        } elseif ($has_month_year) {
            $raw_m = trim((string)($input['month'] ?? $cur_month));
            $raw_y = trim((string)($input['year'] ?? $cur_year));

            if ($raw_m === 'all') {
                $month = 'all';
            } else {
                $m_int = intval($raw_m);
                $month = ($m_int >= 1 && $m_int <= 12) ? str_pad((string)$m_int, 2, '0', STR_PAD_LEFT) : $cur_month;
            }

            if ($raw_y === 'all') {
                $year = 'all';
            } else {
                $y_int = intval($raw_y);
                $year = ($y_int >= 2000 && $y_int <= 2100) ? (string)$y_int : $cur_year;
            }

            if ($month !== 'all' && $year !== 'all') {
                $mode = 'month_year';
                $date_from = "{$year}-{$month}-01";
                $date_to = date('Y-m-t', strtotime($date_from));
                $is_current_month = ($month === $cur_month && $year === $cur_year);
                $label = $months_map[$month] . ' ' . $year;
            } elseif ($month === 'all' && $year !== 'all') {
                $mode = 'year_only';
                $date_from = "{$year}-01-01";
                $date_to = "{$year}-12-31";
                $is_current_month = false;
                $label = "Year {$year} (All Months)";
            } elseif ($month !== 'all' && $year === 'all') {
                $mode = 'month_all_years';
                $date_from = '';
                $date_to = '';
                $is_current_month = false;
                $label = $months_map[$month] . ' (All Years)';
            } else {
                $mode = 'all_time';
                $date_from = '';
                $date_to = '';
                $is_current_month = false;
                $label = 'All Time';
            }
        } else {
            // Default: Current Month
            $mode = 'month_year';
            $month = $cur_month;
            $year = $cur_year;
            $date_from = date('Y-m-01');
            $date_to = date('Y-m-t');
            $is_current_month = true;
            $label = $months_map[$cur_month] . ' ' . $cur_year;
        }

        return [
            'mode'             => $mode,
            'month'            => $month,
            'year'             => $year,
            'date_from'        => $date_from,
            'date_to'          => $date_to,
            'label'            => $label,
            'is_current_month' => $is_current_month,
            'cur_month'        => $cur_month,
            'cur_year'         => $cur_year,
            'cur_month_label'  => $months_map[$cur_month] . ' ' . $cur_year,
            'months'           => $months_map,
            'years'            => collection_available_years($conn),
        ];
    }
}

if (!function_exists('build_period_date_sql')) {
    /**
     * Appends parameterized date/month conditions onto $params/$types and returns condition list.
     */
    function build_period_date_sql($column, array $period, array &$params, string &$types, $is_datetime_col = false, $is_date_expr = false) {
        $conds = [];
        $mode = $period['mode'] ?? 'all_time';

        if ($mode === 'all_time') {
            return $conds;
        }
        if ($mode === 'month_all_years') {
            $conds[] = "MONTH({$column}) = ?";
            $params[] = intval($period['month']);
            $types .= "i";
            return $conds;
        }

        if (!empty($period['date_from'])) {
            if ($is_date_expr) {
                $conds[] = "{$column} >= ?";
                $params[] = $period['date_from'];
            } elseif ($is_datetime_col) {
                $conds[] = "{$column} >= ?";
                $params[] = $period['date_from'] . ' 00:00:00';
            } else {
                $conds[] = "DATE({$column}) >= ?";
                $params[] = $period['date_from'];
            }
            $types .= "s";
        }
        if (!empty($period['date_to'])) {
            if ($is_date_expr) {
                $conds[] = "{$column} <= ?";
                $params[] = $period['date_to'];
            } elseif ($is_datetime_col) {
                $conds[] = "{$column} <= ?";
                $params[] = $period['date_to'] . ' 23:59:59';
            } else {
                $conds[] = "DATE({$column}) <= ?";
                $params[] = $period['date_to'];
            }
            $types .= "s";
        }
        return $conds;
    }
}

if (!function_exists('get_current_month_collection_totals')) {
    /**
     * Fetches current-month collection/handover/due summary globally or for a single processor.
     * Strictly excludes 'Adjust' entries and isolates handovers by COALESCE(for_date, DATE(handover_date)).
     */
    function get_current_month_collection_totals($conn, $processed_by = null, $is_manager_ledger = false) {
        $start = date('Y-m-01');
        $end   = date('Y-m-t');
        $real_pay_sql = collection_real_payment_sql();
        $ho_eff_expr  = collection_handover_effective_date_expr();

        $from_collectors = 0.0;
        $direct = 0.0;
        $collected = 0.0;
        $handed_over = 0.0;

        if ($processed_by === null) {
            $s1 = $conn->prepare("SELECT COALESCE(SUM(amount), 0) FROM payment_tbl WHERE {$real_pay_sql} AND DATE(payment_date) >= ? AND DATE(payment_date) <= ?");
            if ($s1) {
                $s1->bind_param("ss", $start, $end);
                $s1->execute();
                $s1->bind_result($collected);
                $s1->fetch();
                $s1->close();
            }
            $s2 = $conn->prepare("SELECT COALESCE(SUM(amount), 0) FROM collector_handover_tbl WHERE {$ho_eff_expr} >= ? AND {$ho_eff_expr} <= ?");
            if ($s2) {
                $s2->bind_param("ss", $start, $end);
                $s2->execute();
                $s2->bind_result($handed_over);
                $s2->fetch();
                $s2->close();
            }
        } else {
            if ($is_manager_ledger) {
                $s1 = $conn->prepare("SELECT COALESCE(SUM(amount), 0) FROM collector_handover_tbl WHERE received_by = ? AND {$ho_eff_expr} >= ? AND {$ho_eff_expr} <= ?");
                if ($s1) {
                    $s1->bind_param("sss", $processed_by, $start, $end);
                    $s1->execute();
                    $s1->bind_result($from_collectors);
                    $s1->fetch();
                    $s1->close();
                }
            }
            $s2 = $conn->prepare("SELECT COALESCE(SUM(amount), 0) FROM payment_tbl WHERE processed_by = ? AND {$real_pay_sql} AND DATE(payment_date) >= ? AND DATE(payment_date) <= ?");
            if ($s2) {
                $s2->bind_param("sss", $processed_by, $start, $end);
                $s2->execute();
                $s2->bind_result($direct);
                $s2->fetch();
                $s2->close();
            }
            $collected = floatval($from_collectors) + floatval($direct);

            $s3 = $conn->prepare("SELECT COALESCE(SUM(amount), 0) FROM collector_handover_tbl WHERE processor_name = ? AND {$ho_eff_expr} >= ? AND {$ho_eff_expr} <= ?");
            if ($s3) {
                $s3->bind_param("sss", $processed_by, $start, $end);
                $s3->execute();
                $s3->bind_result($handed_over);
                $s3->fetch();
                $s3->close();
            }
        }

        $collected = floatval($collected);
        $handed_over = floatval($handed_over);
        return [
            'collected'       => $collected,
            'handed_over'     => $handed_over,
            'due'             => max(0.0, $collected - $handed_over),
            'from_collectors' => floatval($from_collectors),
            'direct'          => floatval($direct),
            'label'           => date('F Y'),
        ];
    }
}

if (!function_exists('get_processor_monthly_breakdown')) {
    /**
     * Returns strictly separated month-by-month totals (YYYY-MM) for a processor/manager.
     * No balance or collection from one month is ever carried into the next month.
     */
    function get_processor_monthly_breakdown($conn, $processed_by, $is_manager_ledger = false, array $period_filter = []) {
        $months_map   = collection_months_map();
        $real_pay_sql = collection_real_payment_sql();
        $ho_eff_expr  = collection_handover_effective_date_expr();
        $rows = [];

        $initMonth = function ($ym) use (&$rows, $months_map) {
            if (!preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) {
                return;
            }
            if (!isset($rows[$ym])) {
                $rows[$ym] = [
                    'ym'              => $ym,
                    'year'            => $m[1],
                    'month'           => $m[2],
                    'label'           => ($months_map[$m[2]] ?? $m[2]) . ' ' . $m[1],
                    'from_collectors' => 0.0,
                    'direct'          => 0.0,
                    'collected'       => 0.0,
                    'handed_over'     => 0.0,
                    'due'             => 0.0,
                ];
            }
        };

        $mode = $period_filter['mode'] ?? 'all_time';
        $pay_extra_sql = '';
        $pay_params = [$processed_by];
        $pay_types = 's';
        $ho_extra_sql = '';
        $ho_params = [$processed_by];
        $ho_types = 's';

        if (!empty($period_filter) && $mode !== 'all_time') {
            $pc = build_period_date_sql("payment_date", $period_filter, $pay_params, $pay_types, false);
            if ($pc) {
                $pay_extra_sql = ' AND ' . implode(' AND ', $pc);
            }
            $hc = build_period_date_sql($ho_eff_expr, $period_filter, $ho_params, $ho_types, false, true);
            if ($hc) {
                $ho_extra_sql = ' AND ' . implode(' AND ', $hc);
            }
        }

        if ($is_manager_ledger) {
            $s1 = $conn->prepare("SELECT DATE_FORMAT({$ho_eff_expr}, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total FROM collector_handover_tbl WHERE received_by = ? AND {$ho_eff_expr} IS NOT NULL {$ho_extra_sql} GROUP BY ym");
            if ($s1) {
                $s1->bind_param($ho_types, ...$ho_params);
                $s1->execute();
                $res = $s1->get_result();
                while ($r = $res->fetch_assoc()) {
                    $ym = (string)($r['ym'] ?? '');
                    $initMonth($ym);
                    if (isset($rows[$ym])) {
                        $amt = floatval($r['total']);
                        $rows[$ym]['from_collectors'] += $amt;
                        $rows[$ym]['collected'] += $amt;
                    }
                }
                $s1->close();
            }
        }

        $s2 = $conn->prepare("SELECT DATE_FORMAT(payment_date, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total FROM payment_tbl WHERE processed_by = ? AND payment_date IS NOT NULL AND {$real_pay_sql} {$pay_extra_sql} GROUP BY ym");
        if ($s2) {
            $s2->bind_param($pay_types, ...$pay_params);
            $s2->execute();
            $res = $s2->get_result();
            while ($r = $res->fetch_assoc()) {
                $ym = (string)($r['ym'] ?? '');
                $initMonth($ym);
                if (isset($rows[$ym])) {
                    $amt = floatval($r['total']);
                    $rows[$ym]['direct'] += $amt;
                    $rows[$ym]['collected'] += $amt;
                }
            }
            $s2->close();
        }

        $s3 = $conn->prepare("SELECT DATE_FORMAT({$ho_eff_expr}, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total FROM collector_handover_tbl WHERE processor_name = ? AND {$ho_eff_expr} IS NOT NULL {$ho_extra_sql} GROUP BY ym");
        if ($s3) {
            $s3->bind_param($ho_types, ...$ho_params);
            $s3->execute();
            $res = $s3->get_result();
            while ($r = $res->fetch_assoc()) {
                $ym = (string)($r['ym'] ?? '');
                $initMonth($ym);
                if (isset($rows[$ym])) {
                    $rows[$ym]['handed_over'] += floatval($r['total']);
                }
            }
            $s3->close();
        }

        foreach ($rows as $ym => &$row) {
            $row['due'] = max(0.0, floatval($row['collected']) - floatval($row['handed_over']));
        }
        unset($row);

        krsort($rows);
        return $rows;
    }
}
?>