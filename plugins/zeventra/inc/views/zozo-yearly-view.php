<?php
if (!defined('ABSPATH')) exit;
?>
<?php
//   Zeventra Event Yearly View
//   Shortcode : [event_builder_full_calendar2 view="yearly"]
?>
<?php
// Zeventra Event Yearly View
$year = gmdate('Y'); 
?>
<div class="zozo-events-yearly-wrap">
<div class="zozo-yearly-container">
    <div class="yearly-toolbar">
        <button class="year-prev btn-primary" data-year="<?php echo esc_attr($year); ?>"><i class="fa-solid fa-chevron-left"></i></button>
        <h2 class="current-year"><?php echo esc_attr($year); ?></h2>
        <button class="year-next btn-primary" data-year="<?php echo esc_attr($year); ?>"><i class="fa-solid fa-chevron-right"></i></button>
    </div>

    <div class="yearly-layout">
        <div class="zozo-yearly-grid" id="zozo-yearly-grid">
            <p>Loading events...</p>
        </div>
    </div>
</div>
</div>