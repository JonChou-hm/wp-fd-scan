<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Working Hours + Timezone utilities for MimaMenu.
 *
 * - Stores timezone/country and weekly working hours in options.
 * - Provides helpers to determine if restaurant should accept new orders.
 * - Provides time formatting helpers (DB timestamps are stored in UTC).
 */
class MimaMenu_Working_Hours {

    const OPT_TZ      = 'mimamenu_timezone';
    const OPT_HOURS   = 'mimamenu_working_hours';
    const OPT_AUTO    = 'mimamenu_auto_open_close';

    public static function days_map(): array {
        return [
            // Snoonu-style week order: start from Sunday
            'sun' => __('Sunday', 'mima-menu-builder'),
            'mon' => __('Monday', 'mima-menu-builder'),
            'tue' => __('Tuesday', 'mima-menu-builder'),
            'wed' => __('Wednesday', 'mima-menu-builder'),
            'thu' => __('Thursday', 'mima-menu-builder'),
            'fri' => __('Friday', 'mima-menu-builder'),
            'sat' => __('Saturday', 'mima-menu-builder'),
        ];
    }

    /**
     * Return selected timezone, fallback to WordPress timezone, fallback to UTC.
     */
    public static function get_timezone_string(): string {
        $tz = get_option(self::OPT_TZ, '');
        $tz = is_string($tz) ? trim($tz) : '';

        if ($tz !== '' && in_array($tz, timezone_identifiers_list(), true)) {
            return $tz;
        }

        $wp_tz = wp_timezone_string();
        if (is_string($wp_tz) && $wp_tz !== '') {
            return $wp_tz;
        }

        return 'UTC';
    }

    /**
     * Convenience: return DateTimeZone instance for current timezone.
     */
    public static function get_timezone(): \DateTimeZone {
        return new \DateTimeZone(self::get_timezone_string());
    }

    /**
     * Convenience: check if restaurant is open right now.
     */
    public static function is_open_now(?\DateTimeImmutable $now = null): bool {
        return self::is_open_by_hours($now);
    }


    public static function now(): DateTimeImmutable {
        $tz = new DateTimeZone(self::get_timezone_string());
        return new DateTimeImmutable('now', $tz);
    }

    public static function sanitize_time($val): string {
        $val = is_string($val) ? trim($val) : '';
        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $val)) {
            return $val;
        }
        return '00:00';
    }

    /**
     * Normalize weekly hours.
     *
     * New schema (multi-shift):
     *  [
     *    'mon' => ['enabled'=>1, 'shifts'=>[ ['open'=>'12:00','close'=>'23:30'], ... ]],
     *    ...
     *  ]
     *
     * Backward compatible with legacy schema:
     *  ['mon'=>['enabled'=>1,'open'=>'12:00','close'=>'23:00']]
     */
    public static function normalize_hours(array $hours): array {
        $days = self::days_map();
        $out = [];

        foreach ($days as $key => $label) {
            $row = isset($hours[$key]) && is_array($hours[$key]) ? $hours[$key] : [];

            $enabled = !empty($row['enabled']) ? 1 : 0;

            // Legacy single shift.
            if (!isset($row['shifts']) && (isset($row['open']) || isset($row['close']))) {
                $row['shifts'] = [
                    [
                        'open'  => isset($row['open']) ? $row['open'] : '00:00',
                        'close' => isset($row['close']) ? $row['close'] : '00:00',
                    ]
                ];
            }

            $shifts_raw = isset($row['shifts']) && is_array($row['shifts']) ? $row['shifts'] : [];
            $shifts = [];
            foreach ($shifts_raw as $s) {
                if (!is_array($s)) {
                    continue;
                }
                $open  = isset($s['open'])  ? self::sanitize_time($s['open'])  : '00:00';
                $close = isset($s['close']) ? self::sanitize_time($s['close']) : '00:00';
                $shifts[] = ['open' => $open, 'close' => $close];
            }

            // Ensure at least 1 shift for enabled days.
            if ($enabled === 1 && empty($shifts)) {
                $shifts = [['open' => '12:00', 'close' => '23:30']];
            }

            $out[$key] = [
                'enabled' => $enabled,
                'shifts'  => $shifts,
            ];
        }

        return $out;
    }

    public static function get_hours(): array {
        $hours = get_option(self::OPT_HOURS, []);
        $hours = is_array($hours) ? $hours : [];

        // If empty, set a sensible default (12:00-23:30 daily).
        if (empty($hours)) {
            $hours = [];
            foreach (array_keys(self::days_map()) as $d) {
                $hours[$d] = ['enabled' => 1, 'shifts' => [ ['open' => '12:00', 'close' => '23:30'] ]];
            }
            update_option(self::OPT_HOURS, $hours, false);
        }

        return self::normalize_hours($hours);
    }

    public static function current_day_key(?DateTimeImmutable $now = null): string {
        $now = $now ?: self::now();
        $n = (int) $now->format('N'); // 1=Mon ... 7=Sun
        $map = [1=>'mon',2=>'tue',3=>'wed',4=>'thu',5=>'fri',6=>'sat',7=>'sun'];
        return $map[$n] ?? 'mon';
    }

    /**
     * Determine if working hours are open at provided time.
     * Supports overnight shifts (e.g. 18:00 -> 02:00).
     */
    public static function is_open_by_hours(?DateTimeImmutable $now = null): bool {
        $auto = (int) get_option(self::OPT_AUTO, 1);
        if ($auto !== 1) {
            return true;
        }

        $now = $now ?: self::now();
        $hours = self::get_hours();

        $tz = new DateTimeZone(self::get_timezone_string());

        $todayKey = self::current_day_key($now);
        $yesterday = $now->modify('-1 day');
        $yKey = self::current_day_key($yesterday);

        // 1) Check today's shifts
        $row = $hours[$todayKey] ?? null;
        if ($row && !empty($row['enabled']) && !empty($row['shifts']) && is_array($row['shifts'])) {
            $dateStr = $now->format('Y-m-d');
            foreach ($row['shifts'] as $s) {
                if (!is_array($s)) continue;
                $openStr  = $s['open'] ?? '00:00';
                $closeStr = $s['close'] ?? '00:00';

                $open  = DateTimeImmutable::createFromFormat('Y-m-d H:i', $dateStr . ' ' . $openStr, $tz);
                $close = DateTimeImmutable::createFromFormat('Y-m-d H:i', $dateStr . ' ' . $closeStr, $tz);
                if (!$open || !$close) continue;
                if ($close <= $open) {
                    $close = $close->modify('+1 day');
                }
                if ($now >= $open && $now <= $close) {
                    return true;
                }
            }
        }

        // 2) Check yesterday overnight shifts spilling into today
        $rowY = $hours[$yKey] ?? null;
        if ($rowY && !empty($rowY['enabled']) && !empty($rowY['shifts']) && is_array($rowY['shifts'])) {
            $dateStrY = $yesterday->format('Y-m-d');
            foreach ($rowY['shifts'] as $s) {
                if (!is_array($s)) continue;
                $openStr  = $s['open'] ?? '00:00';
                $closeStr = $s['close'] ?? '00:00';

                $open  = DateTimeImmutable::createFromFormat('Y-m-d H:i', $dateStrY . ' ' . $openStr, $tz);
                $close = DateTimeImmutable::createFromFormat('Y-m-d H:i', $dateStrY . ' ' . $closeStr, $tz);
                if (!$open || !$close) continue;

                // Only overnight shifts matter here.
                if ($close <= $open) {
                    $close = $close->modify('+1 day');
                    if ($now >= $open && $now <= $close) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Final decision: should accept new orders?
     * - Manual restaurant toggle (ordering settings enabled) must be ON.
     * - If auto open/close is enabled, must be within working hours.
     */
    public static function is_accepting_orders(): bool {
        if (!class_exists('MimaMenu_Orders_Service')) {
            return false;
        }
        $settings = MimaMenu_Orders_Service::get_settings();
        if (empty($settings['enabled'])) {
            return false;
        }
        return self::is_open_by_hours();
    }

    /**
     * Convert a UTC MySQL datetime string to plugin timezone and format it.
     * DB stores timestamps in UTC (gmdate).
     */
    public static function format_mysql_utc(string $mysql, string $format = 'Y-m-d H:i'): string {
        $mysql = trim($mysql);
        if ($mysql === '') {
            return '';
        }

        try {
            $utc = new DateTimeZone('UTC');
            $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $mysql, $utc);
            if (!$dt) {
                // Try without seconds
                $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i', $mysql, $utc);
            }
            if (!$dt) {
                return $mysql;
            }

            $tz = new DateTimeZone(self::get_timezone_string());
            $local = $dt->setTimezone($tz);

            return $local->format($format);
        } catch (Exception $e) {
            return $mysql;
        }
    }

    /**
     * Build a list of upcoming preorder slots (ISO in plugin timezone).
     * Slots are generated only inside configured working hours (open days/shifts).
     *
     * @param int $max_slots Number of slots to return
     * @param int $interval_minutes Slot interval in minutes
     * @param int $days_ahead Search window in days
     * @return array<int, array<string, string>> Each: ['value' => 'YYYY-MM-DD HH:MM:SS', 'label' => 'Fri, 30 Jan • 12:30 PM']
     */
    
    /**
     * Generate upcoming available preorder slots for the next N days.
     * Returns an array of ['value' => 'Y-m-d H:i:s', 'label' => 'Mon, 05 Feb • 6:15 PM'].
     */
    public static function get_next_open_slots(int $max_slots = 600, int $interval_minutes = 30, int $days_ahead = 7): array {
        $tz  = self::get_timezone();
        $now = new \DateTimeImmutable('now', $tz);

        $hours = self::get_hours(); // keys: mon..sun, each has enabled + shifts [{open,close}]
        $slots = [];

        // Start from next interval boundary (ceil).
        $minute = (int) $now->format('i');
        $add = ($interval_minutes - ($minute % $interval_minutes)) % $interval_minutes;
        $cursor = $now->modify("+{$add} minutes")->setTime(
            (int) $now->modify("+{$add} minutes")->format('H'),
            (int) $now->modify("+{$add} minutes")->format('i'),
            0
        );

        for ($d = 0; $d <= $days_ahead && count($slots) < $max_slots; $d++) {
            $day = $now->modify("+{$d} days");
            $dayKey = self::current_day_key($day);

            $row = $hours[$dayKey] ?? null;
            if (!$row || empty($row['enabled']) || empty($row['shifts']) || !is_array($row['shifts'])) {
                continue;
            }

            foreach ($row['shifts'] as $shift) {
                if (count($slots) >= $max_slots) { break; }
                if (!is_array($shift)) { continue; }

                $open = isset($shift['open']) ? (string) $shift['open'] : '';
                $close = isset($shift['close']) ? (string) $shift['close'] : '';
                if ($open === '' || $close === '') { continue; }

                $dateStr = $day->format('Y-m-d');
                $open_dt  = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $dateStr . ' ' . $open . ':00', $tz);
                $close_dt = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $dateStr . ' ' . $close . ':00', $tz);
                if (!$open_dt || !$close_dt) { continue; }

                // Overnight shift
                if ($close_dt <= $open_dt) {
                    $close_dt = $close_dt->modify('+1 day');
                }

                // Start from max(cursor, open_dt)
                $slot = ($cursor > $open_dt) ? $cursor : $open_dt;

                // Snap to interval boundary
                $m = (int) $slot->format('i');
                $snap = ($interval_minutes - ($m % $interval_minutes)) % $interval_minutes;
                if ($snap > 0) {
                    $slot = $slot->modify("+{$snap} minutes");
                }
                $slot = $slot->setTime((int) $slot->format('H'), (int) $slot->format('i'), 0);

                while ($slot < $close_dt && count($slots) < $max_slots) {
                    if ($slot > $now) {
                        $slots[] = [
                            'value' => $slot->format('Y-m-d H:i:s'),
                            'label' => $slot->format('D, d M') . ' • ' . $slot->format('g:i A') . ' - ' . $slot->modify("+{$interval_minutes} minutes")->format('g:i A'),
                        ];
                    }
                    $slot = $slot->modify("+{$interval_minutes} minutes");
                }
            }
        }

        return $slots;
}

}
