<?php

if (!defined('ABSPATH')) exit;

use \Zeventra\Frontend;
use Zeventra\Frontend\Shortcodes;

// Fetch Zozo Framework options
$zozo_opts = get_option('zozo_eventcalendar', []);

// Get timetable view settings
$zozo_eb_timetable_opts = isset($zozo_opts['timetable_view']) ? $zozo_opts['timetable_view'] : [];

$zozo_eb_slot_interval    = '30';
$zozo_eb_show_empty_slots = false;
$zozo_eb_display_mode     = 'week';

$zozo_eb_initialView = ($zozo_eb_display_mode === 'day') ? 'timeGridDay' : 'timeGridWeek';
$zozo_eb_slotDuration = '00:' . str_pad($zozo_eb_slot_interval, 2, '0', STR_PAD_LEFT) . ':00';

$zozo_eb_organizers = get_terms([
            'taxonomy'   => 'zozo_organizer',
            'hide_empty' => false,
            'orderby'    => 'name',
            'order'      => 'ASC',
            'number'     => 50,
        ]);
?>

<div class="zozo-timetable-container">
    <header class="timetable-toolbar">
        <div class="timetable-left">
            <div class="timetable-nav-buttons">
                <button type="button" class="tt-nav-btn tt-prev ">←</button>
                <button type="button" class="tt-today-btn">Today</button>
                <button type="button" class="tt-nav-btn tt-next ">→</button>
            </div>
        </div>
        <div class="timetable-center">
            <h3 class="tt-label">Loading...</h3>
        </div>
        <div class="timetable-right">
            <?php if ( function_exists( 'zozo_eb_current_user_can_create_events' ) && zozo_eb_current_user_can_create_events() ) : ?>
                <button type="button" id="add-event-btn"><?php esc_html_e( 'Add Event', 'zeventra' ); ?></button>
            <?php endif; ?>
            <select class="tt-view-mode">
                <option value="timeGridDay">Day</option>
                <option value="timeGridWeek" selected>Week</option>
            </select>
        </div>
    </header>

        <?php Shortcodes::login_modal(); ?>

    
    <?php

?>
<div class="zozo-events-timetable-wrap">
    <div id="zozo-timetable-calendar"></div>
</div>    
</div>