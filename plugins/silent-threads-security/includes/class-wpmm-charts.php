<?php
if (!defined('ABSPATH')) exit;

class WPMM_Charts {

public static function render_gauge($percent, $label, $sublabel = '', $color = '#4f46e5') {
        $percent = max(0, min(100, (float) $percent));
        $radius = 46;
        $circumference = 2 * M_PI * $radius;
        $offset = $circumference * (1 - $percent / 100);
        // Console palette: callers still pass their status colours (red / amber / green / blue);
        // map them onto the dark console tokens so the meaning is kept and every arc is legible.
        $palette = [
            '#dc2626' => '#D0687B', // critical
            '#d97706' => '#E8B04A', // warning
            '#16a34a' => '#4CC38A', // good
            '#2563eb' => '#B58A45', // neutral (was blue)  -> gold
            '#4f46e5' => '#B58A45', // default (was indigo) -> gold
        ];
        $color = $palette[strtolower((string) $color)] ?? $color;
        ?>
        <div class="wpmm-gauge">
            <svg viewBox="0 0 110 110" class="wpmm-gauge-svg" width="110" height="110"
                 style="width:108px !important;height:108px !important;max-width:108px !important;display:block;margin:0 auto;">
                <circle cx="55" cy="55" r="<?php echo esc_attr($radius); ?>" fill="none" stroke="#2C3038" stroke-width="8"></circle>
                <circle cx="55" cy="55" r="<?php echo esc_attr($radius); ?>" fill="none" stroke="<?php echo esc_attr($color); ?>"
                    stroke-width="8" stroke-linecap="round"
                    stroke-dasharray="<?php echo esc_attr($circumference); ?>"
                    stroke-dashoffset="<?php echo esc_attr($offset); ?>"
                    transform="rotate(-90 55 55)"></circle>
                <text x="55" y="61" text-anchor="middle" font-size="21" font-weight="600" fill="#E8E1D5"><?php echo (int) $percent; ?>%</text>
            </svg>
            <div class="wpmm-gauge-label"><?php echo esc_html($label); ?></div>
            <?php if ($sublabel): ?><div class="wpmm-gauge-sublabel"><?php echo esc_html($sublabel); ?></div><?php endif; ?>
        </div>
        <?php
    }

public static function render_line_chart($series, $color = '#B58A45') {
        if (empty($series)) {
            echo '<p class="description">Not enough data yet to draw a chart.</p>';
            return;
        }

        $values = array_values($series);
        $labels = array_keys($series);
        $max = max(1, max($values));
        $count = count($values);
        $width = 700;
        $height = 220;
        $pad_bottom = 24;
        $step = $count > 1 ? $width / ($count - 1) : 0;

        $points = [];
        foreach ($values as $i => $v) {
            $x = round($i * $step, 1);
            $y = round(($height - $pad_bottom) - ($v / $max) * ($height - $pad_bottom - 10), 1);
            $points[] = "$x,$y";
        }
        $polyline = implode(' ', $points);
        $area = "0," . ($height - $pad_bottom) . " " . $polyline . " " . $width . "," . ($height - $pad_bottom);

$label_indexes = $count > 1 ? array_unique([0, (int) floor(($count - 1) / 2), $count - 1]) : [0];
        ?>
        <div class="wpmm-chart-wrap">
            <svg viewBox="0 0 <?php echo esc_attr($width); ?> <?php echo esc_attr($height); ?>" preserveAspectRatio="none" class="wpmm-chart" style="width:100% !important;height:220px !important;max-width:100%;display:block;">
                <polygon points="<?php echo esc_attr($area); ?>" fill="<?php echo esc_attr($color); ?>" opacity="0.06"></polygon>
                <polyline points="<?php echo esc_attr($polyline); ?>" fill="none" stroke="<?php echo esc_attr($color); ?>" stroke-width="2"></polyline>
            </svg>
            <div class="wpmm-chart-labels">
                <?php foreach ($label_indexes as $idx): ?>
                    <span style="left: <?php echo esc_attr($count > 1 ? round(($idx / ($count - 1)) * 100, 1) : 0); ?>%;"><?php echo esc_html($labels[$idx]); ?></span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }
}
