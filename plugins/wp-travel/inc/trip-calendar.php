<?php

if ( ! function_exists( 'is_plugin_active' ) ) {
    require_once ABSPATH . '/wp-admin/includes/plugin.php';
}

add_action( 'init', function () {

    if ( ! function_exists( 'is_plugin_active' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $plugin_file = 'wp-travel-pro/wp-travel-pro.php';

    if ( ! is_plugin_active( $plugin_file ) ) {
        return;
    }

    $plugin_data = get_plugin_data(
        WP_PLUGIN_DIR . '/' . $plugin_file,
        false,
        false
    );

    if ( version_compare( $plugin_data['Version'], '11.0.0', '>=' ) ) {
        
        add_shortcode( 'wp_trip_calendar_view', 'wptravel_custom_calendar_shortcode' );
    } else {
        add_shortcode( 'wp_trip_calendar_view', 'wptravel_custom_calendar_shortcode_legacy' );
    }

} );

function wptravel_custom_calendar_shortcode($atts) {

    $atts = shortcode_atts([
        'layout' => 'one',
        'popup' => 'disable',
        'label' => 'Open Calendar',
    ], $atts);

    $layout = sanitize_text_field($atts['layout']);
    $popup = sanitize_text_field($atts['popup']);

    if( $layout == 'one' ){

    global $wpdb;

        $today = date('Y-m-d');

        // 1) Get future trip dates
        $results = $wpdb->get_results(
            $wpdb->prepare("
                SELECT d.pricing_ids, d.trip_id, d.start_date, p.post_title
                FROM {$wpdb->prefix}wt_dates d
                INNER JOIN {$wpdb->prefix}posts p ON p.ID = d.trip_id
                WHERE d.start_date >= %s
            ", $today)
        );

        $events = [];

        foreach ( (array) $results as $trip ) {
            $pax_text    = '';
            $price_html  = '';
            $pricing_ids = array_filter(array_map('trim', explode(',', (string) $trip->pricing_ids)));

            // 2) Try to get inventory + price from the first valid pricing_id that returns data
            foreach ( $pricing_ids as $pid ) {
                $pid = (int) $pid;
                if ( $pid <= 0 ) { continue; }

                // Inventory (WP Travel Pro)
                if ( class_exists('WP_Travel_Pro') && class_exists('WP_Travel_Helpers_Inventory') ) {
                    $args = [
                        'trip_id'       => (int) $trip->trip_id,
                        'pricing_id'    => $pid,
                        'selected_date' => $trip->start_date,
                        'times'         => '',
                    ];
                    $inventory_data = WP_Travel_Helpers_Inventory::get_inventory( $args );

                    if ( ! is_wp_error( $inventory_data ) && ! empty( $inventory_data['inventory'][0] ) ) {
                        $inv = $inventory_data['inventory'][0];
                        if ( isset($inv['booked_pax'], $inv['pax_limit']) ) {
                            $pax_text = (int) $inv['booked_pax'] . '/' . (int) $inv['pax_limit'] . __( ' ( Pax )', 'wp-travel' );
                        }
                    }
                }

                // Price
                $row = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT regular_price FROM {$wpdb->prefix}wt_price_category_relation WHERE pricing_id = %d",
                        $pid
                    ),
                    ARRAY_A
                );

                if ( $row && isset($row['regular_price']) ) {
                    $price = $row['regular_price'];

                    // Convert/format using WP Travel helpers if available
                    if ( class_exists('WpTravel_Helpers_Trip_Pricing_Categories') ) {
                        $price = WpTravel_Helpers_Trip_Pricing_Categories::get_converted_price( $price );
                    }
                    if ( function_exists('wptravel_get_formated_price_currency') ) {
                        // Note: function name in WP Travel is spelled "formated" (one 't')
                        $price_html = wptravel_get_formated_price_currency( $price );
                    } else {
                        // Fallback plain number
                        $price_html = esc_html( $price );
                    }
                }

                // If we got something meaningful, we can stop at first usable pricing_id
                if ( $pax_text !== '' || $price_html !== '' ) {
                    break;
                }
            }

            $events[] = [
                'title' => $trip->post_title,
                'start' => $trip->start_date,
                'extendedProps' => [
                    'tripId'  => (int) $trip->trip_id,
                    'tripUrl' => get_permalink( (int) $trip->trip_id ),
                    'pax'     => $pax_text,
                    // price may contain HTML (currency symbol + formatting)
                    'price'   => $price_html,
                    'rating'  => (float) get_post_meta( $trip->trip_id, '_wpt_average_rating' )[0],
                    'image'   => get_the_post_thumbnail_url( (int) $trip->trip_id, 'medium' ) ?: ''
                ]
            ];
        }

        wp_enqueue_script(
            'fullcalendar-js',
            untrailingslashit( plugin_dir_url( WP_TRAVEL_PLUGIN_FILE ) ) . '/app/assets/js/lib/full-calendar/full-calendar.js' ,
            array(), // Dependencies
            null,    // Version
            true     // Load in footer
        );

        /*
        * First day of week
        *
        * 0 = Sunday
        * 1 = Monday
        * 2 = Tuesday
        * ...
        * 6 = Saturday
        */
        $calendar_first_day = apply_filters(
            'wp_travel_calendar_first_day',
            0
        );


        /*
        * Initial calendar view
        */
        $calendar_initial_view = apply_filters(
            'wp_travel_trip_calendar_initial_view',
            'dayGridMonth'
        );


        /*
        * Calendar toolbar
        */
        $calendar_header_toolbar = apply_filters(
            'wp_travel_trip_calendar_header_toolbar',
            array(
                'left'   => 'prev,next today',
                'center' => 'title',
                'right'  => 'dayGridMonth,timeGridWeek,listWeek',
            )
        );


        /*
        * Day names
        *
        * FullCalendar uses:
        * Sunday    = 0
        * Monday    = 1
        * Tuesday   = 2
        * Wednesday = 3
        * Thursday  = 4
        * Friday    = 5
        * Saturday  = 6
        */
        $calendar_day_names = apply_filters(
            'wp_travel_trip_calendar_day_names',
            array(
                0 => 'Sun',
                1 => 'Mon',
                2 => 'Tue',
                3 => 'Wed',
                4 => 'Thu',
                5 => 'Fri',
                6 => 'Sat',
            )
        );


        /*
        * Convert PHP settings to JavaScript
        */
        $calendar_first_day_js = wp_json_encode(
            (int) $calendar_first_day
        );

        $calendar_initial_view_js = wp_json_encode(
            $calendar_initial_view
        );

        $calendar_header_toolbar_js = wp_json_encode(
            $calendar_header_toolbar
        );

        $calendar_day_names_js = wp_json_encode(
            $calendar_day_names
        );


        wp_add_inline_script(
            'fullcalendar-js',

            'document.addEventListener("DOMContentLoaded",function(){' .

                /*
                * Events
                */
                'const events=' . wp_json_encode($events) . ';' .

                /*
                * Calendar settings
                */
                'const calendarFirstDay=' . $calendar_first_day_js . ';' .
                'const calendarInitialView=' . $calendar_initial_view_js . ';' .
                'const calendarHeaderToolbar=' . $calendar_header_toolbar_js . ';' .
                'const calendarDayNames=' . $calendar_day_names_js . ';' .

                /*
                * Calendar element
                */
                'const el=document.getElementById("wp-trip-calendar");' .
                'if(!el) return;' .

                /*
                * FullCalendar
                */
                'const cal=new FullCalendar.Calendar(el,{' .

                    /*
                    * Initial view
                    */
                    'initialView:calendarInitialView,' .

                    /*
                    * First day
                    */
                    'firstDay:calendarFirstDay,' .

                    /*
                    * Header
                    */
                    'headerToolbar:calendarHeaderToolbar,' .

                    /*
                    * Events
                    */
                    'events:events,' .

                    /*
                    * Day header names
                    */
                    'dayHeaderContent:function(arg){' .
                        'return calendarDayNames[arg.date.getDay()];' .
                    '},' .

                    /*
                    * Event click
                    */
                    'eventClick:function(info){' .

                        'info.jsEvent.preventDefault();' .

                        'const trip=info.event.extendedProps;' .

                        'const m=document.getElementById("wp-trip-modal");' .
                        'if(!m) return;' .


                        /*
                        * Title
                        */
                        'var t=m.querySelector(".trip-title");' .
                        'if(t) t.textContent=info.event.title;' .


                        /*
                        * Pax
                        */
                        'var px=m.querySelector(".trip-pax");' .
                        'if(px) px.textContent=trip.pax||"";' .


                        /*
                        * Price
                        */
                        'var pr=m.querySelector(".trip-price");' .
                        'if(pr) pr.innerHTML=trip.price||"";' .


                        /*
                        * Trip URL
                        */
                        'var a=m.querySelector(".trip-link");' .
                        'if(a) a.href=trip.tripUrl||"#";' .


                        /*
                        * Rating
                        */
                        'var rating=parseInt(trip.rating)||0;' .

                        'var stars="";' .

                        'for(var i=1;i<=5;i++){' .
                            'stars+=i<=rating?"★":"☆";' .
                        '}' .

                        'var ratingEl=m.querySelector(".trip-rating");' .

                        'if(ratingEl) ratingEl.innerHTML=stars;' .


                        /*
                        * Image
                        */
                        'var img=m.querySelector(".trip-image");' .

                        'if(img && trip.image){' .
                            'img.src=trip.image;' .
                            'img.style.display="block";' .
                        '}else if(img){' .
                            'img.style.display="none";' .
                        '}' .


                        /*
                        * Show modal
                        */
                        'm.style.display="block";' .

                    '}' .

                '});' .


                /*
                * Render calendar
                */
                'cal.render();' .

            '});'
        );

        // 5) HTML output (added .trip-price)
        ob_start();
    ?>
    <?php if( $popup == "enable" ): ?>
        <button type="button" id="openCalendarPopup" class="calendar-popup-btn">
            <?php echo esc_html( $atts['label'] ); ?>
        </button>

        <div id="calendarPopup" class="calendar-popup">
            <div class="calendar-popup-content">

                <button type="button" id="closeCalendarPopup" class="popup-close">
                    &times;
                </button>

                <div id="wp-trip-calendar" style="max-width:100%; margin-bottom:20px;"></div>
                
            </div>
        </div>
        <div id="wp-trip-modal" style="z-index: 9999; display:none; position:fixed; top:20%; left:50%; transform:translateX(-50%);
                    background:#fff; padding:20px; box-shadow:0 2px 10px rgba(0,0,0,0.3); z-index:9999; max-width:420px; width:92%;">
            <img class="trip-image" src="" alt="" style="width:100%; display:none;">
            <h2 class="trip-title" style="font-size: 25px; margin: 10px 0 0;"></h2>
            <div class="trip-rating"></div>
            <p class="trip-pax" style="margin:0 0 6px;"></p>
            <p class="trip-price" style="margin:0 0 12px;"></p>
            <a class="trip-link" href="#" target="_blank" style="text-decoration:none;">
                <button style="padding:8px 16px; background:#007bff; color:#fff; border:none; cursor:pointer; border-radius:6px;">
                <?php echo esc_html__('View More', 'wp-travel'); ?>
                </button>
            </a>
            <button onclick="document.getElementById('wp-trip-modal').style.display='none'"
                    style="margin-left:10px; padding:8px 16px; background:#ccc; border:none; cursor:pointer; border-radius:6px;">
                <?php echo esc_html__('Close', 'wp-travel'); ?>
            </button>
        </div>
    <?php else: ?>
        <div id="wp-trip-calendar" style="max-width:100%; margin-bottom:20px;"></div>
        <div id="wp-trip-modal" style="z-index: 9999; display:none; position:fixed; top:20%; left:50%; transform:translateX(-50%);
            background:#fff; padding:20px; box-shadow:0 2px 10px rgba(0,0,0,0.3); z-index:9999; max-width:420px; width:92%;">
        <img class="trip-image" src="" alt="" style="width:100%; display:none;">
        <h2 class="trip-title" style="font-size: 25px; margin: 10px 0 0;"></h2>
        <div class="trip-rating"></div>
        <p class="trip-pax" style="margin:0 0 6px;"></p>
        <p class="trip-price" style="margin:0 0 12px;"></p>
        <a class="trip-link" href="#" target="_blank" style="text-decoration:none;">
            <button style="padding:8px 16px; background:#007bff; color:#fff; border:none; cursor:pointer; border-radius:6px;">
            <?php echo esc_html__('View More', 'wp-travel'); ?>
            </button>
        </a>
        <button onclick="document.getElementById('wp-trip-modal').style.display='none'"
                style="margin-left:10px; padding:8px 16px; background:#ccc; border:none; cursor:pointer; border-radius:6px;">
            <?php echo esc_html__('Close', 'wp-travel'); ?>
        </button>
        </div>
    <?php endif; ?>
    
    <style>
        /* Calendar sizing */
        #wp-trip-calendar {
            width: 100%;
            max-width: 950px;
            margin: 0 auto 20px;
            font-size: 13px;
            box-sizing: border-box;
        }

        #wp-trip-calendar .fc-scrollgrid-sync-table{
            height: 575px !important;
        }

        #wp-trip-calendar .fc-view-harness.fc-view-harness-active{
            height: 610px !important;
        }

        #wp-trip-calendar .fc-col-header {
            margin-block-end: 0px;
        }

        .fc-scroller{
            overflow: auto !important;
        }


        #wp-trip-calendar *,
        .calendar-popup *,
        #wp-trip-modal * {
            box-sizing: border-box;
        }

        #wp-trip-calendar .fc-header-toolbar {
            margin-bottom: 12px;
            gap: 8px;
            flex-wrap: wrap;
        }

        #wp-trip-calendar .fc-toolbar-title {
            font-size: 20px;
            line-height: 1.3;
        }

        #wp-trip-calendar .fc-button {
            padding: 5px 9px;
            font-size: 12px;
        }

        #wp-trip-calendar .fc-button-group {
            gap: 4px;
        }

        #wp-trip-calendar .fc-daygrid-day-frame {
            min-height: 60px;
        }

        #wp-trip-calendar .fc-daygrid-day-top a {
            padding: 3px;
            font-size: 14px;
            text-decoration: none;
        }

        #wp-trip-calendar .fc-daygrid-event-harness {
            margin: 2px;
        }

        #wp-trip-calendar .fc-event {
            padding: 1px 3px;
            font-size: 11px;
            cursor: pointer;
        }

        #wp-trip-calendar th {
            height: 40px;
            padding: 0;
            text-align: center;
            vertical-align: middle;
            line-height: normal;
            background-color: var(--fc-button-bg-color);
        }

        #wp-trip-calendar th a {
            color: #fff;
            text-decoration: none;
        }

        /* Optional: hide the last toolbar section, as in your original CSS. */
        #wp-trip-calendar .fc-header-toolbar .fc-toolbar-chunk:last-child {
            display: none;
        }

        /* Popup overlay */
        .calendar-popup {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 99999;
            background: rgba(0, 0, 0, 0.6);
            padding: 20px;
            overflow-y: auto;
            align-items: center;
            justify-content: center;
        }

        .calendar-popup.is-open {
            display: flex;
        }

        .calendar-popup-content {
            position: relative;
            background: #ececec;
            width: 100%;
            max-width: 1050px;
            max-height: 90vh;
            overflow-y: auto;
            padding: 45px 30px 25px;
            border-radius: 8px;
            margin: auto;
        }

        .popup-close {
            position: absolute;
            top: 0px;
            right: 0px;
            z-index: 10;
            width: 36px;
            height: 36px;
            padding: 0;
            border: 0;
            border-radius: 4px;
            background: #222;
            color: #fff;
            font-size: 27px;
            line-height: 1;
            cursor: pointer;
        }

        .calendar-popup-btn {
            padding: 12px 24px;
            background: #2271b1;
            color: #fff;
            border: 0;
            border-radius: 4px;
            cursor: pointer;
        }

        .calendar-popup-btn:hover {
            background: #135e96;
        }

        /* Trip details modal */
        .wp-trip-modal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 100000;
            padding: 20px;
            background: rgba(0, 0, 0, 0.55);
            align-items: center;
            justify-content: center;
            overflow-y: auto;
        }

        .wp-trip-modal.is-open {
            display: flex;
        }

        .wp-trip-modal-content {
            position: relative;
            width: 100%;
            max-width: 420px;
            max-height: 90vh;
            overflow-y: auto;
            padding: 22px;
            background: #fff;
            border-radius: 6px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
        }

        .wp-trip-modal .trip-image {
            display: block;
            width: 100%;
            height: auto;
            border-radius: 6px;
        }

        .wp-trip-modal .trip-image[hidden] {
            display: none;
        }

        .wp-trip-modal .trip-title {
            margin: 10px 0;
            font-size: 25px;
            line-height: 1.3;
        }

        .wp-trip-modal .trip-rating {
            color: #ff9200;
        }

        .wp-trip-modal .trip-pax {
            margin: 0 0 6px;
        }

        .wp-trip-modal .trip-price {
            margin: 0 0 12px;
        }

        .wp-trip-modal .trip-link {
            display: inline-block;
            padding: 9px 16px;
            border-radius: 6px;
            background: #007bff;
            color: #fff;
            text-decoration: none;
        }

        .trip-modal-close {
            display: block;
            margin: 0 0 10px auto;
            width: 32px;
            height: 32px;
            border: 0;
            background: #eee;
            border-radius: 4px;
            font-size: 23px;
            cursor: pointer;
        }

        @media (max-width: 767px) {
            .calendar-popup {
                padding: 8px;
            }

            .calendar-popup-content {
                max-height: 95vh;
                padding: 45px 10px 15px;
            }

            #wp-trip-calendar {
                font-size: 11px;
            }

            #wp-trip-calendar .fc-header-toolbar {
                gap: 5px;
            }

            #wp-trip-calendar .fc-toolbar-title {
                font-size: 16px;
            }

            #wp-trip-calendar .fc-button {
                padding: 4px 6px;
                font-size: 11px;
            }

            #wp-trip-calendar .fc-daygrid-day-frame {
                min-height: 42px;
            }

            #wp-trip-calendar .fc-daygrid-day-top a {
                padding: 2px;
                font-size: 12px;
            }

            #wp-trip-calendar .fc-event {
                font-size: 10px;
            }

            .wp-trip-modal-content {
                padding: 15px;
            }
        }
    </style>

    <script>

        document.addEventListener('DOMContentLoaded', function () {
            const popup = document.getElementById('calendarPopup');
            const openBtn = document.getElementById('openCalendarPopup');
            const closeBtn = document.getElementById('closeCalendarPopup');

            if (!popup || !openBtn || !closeBtn) {
                return;
            }

            function openPopup() {
                popup.classList.add('is-open');
                document.body.style.overflow = 'hidden';

                document.querySelector('.fc-next-button')?.click();
                document.querySelector('.fc-today-button')?.click();
            }

            function closePopup() {
                popup.classList.remove('is-open');
                document.body.style.overflow = '';
            }

            openBtn.addEventListener('click', openPopup);
            closeBtn.addEventListener('click', closePopup);

            popup.addEventListener('click', function (event) {
                if (event.target === popup) {
                    closePopup();
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && popup.classList.contains('is-open')) {
                    closePopup();
                }
            });
        });
        
    </script>
    <?php
    return ob_get_clean();
    }elseif( $layout == 'two' ){
        global $wpdb;

        $today = date('Y-m-d');

        $results = $wpdb->get_results(
            $wpdb->prepare("
                SELECT d.pricing_ids, d.trip_id, d.start_date, p.post_title
                FROM {$wpdb->prefix}wt_dates d
                INNER JOIN {$wpdb->prefix}posts p ON p.ID = d.trip_id
                WHERE d.start_date >= %s
            ", $today)
        );

        $events_by_date = [];

        foreach ( (array) $results as $trip ) {

            $price_html = '';
            $pricing_ids = array_filter(array_map('trim', explode(',', (string) $trip->pricing_ids)));

            foreach ( $pricing_ids as $pid ) {
                $pid = (int) $pid;

                $row = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT regular_price FROM {$wpdb->prefix}wt_price_category_relation WHERE pricing_id = %d",
                        $pid
                    ),
                    ARRAY_A
                );

                if ( $row && isset($row['regular_price']) ) {
                    $price = $row['regular_price'];

                    if ( function_exists('wptravel_get_formated_price_currency') ) {
                        $price_html = wptravel_get_formated_price_currency( $price );
                    } else {
                        $price_html = esc_html( $price );
                    }
                    break;
                }
            }

            $rating = get_post_meta( (int) $trip->trip_id, '_wpt_average_rating', true );
            $rating = $rating ? floatval($rating) : 0;

            $date = $trip->start_date;

            $events_by_date[$date][] = [
                'title' => esc_html($trip->post_title),
                'image' => get_the_post_thumbnail_url( (int) $trip->trip_id, 'medium' ) ?: '',
                'price' => $price_html,
                'rating' => $rating,
                'url'   => get_permalink( (int) $trip->trip_id ),
            ];
        }

        ob_start();
    ?>

    <?php if( $popup == "enable" ): ?>
        <button type="button" id="openCalendarPopup" class="calendar-popup-btn">
            <?php echo esc_html( $atts['label'] ); ?>
        </button>

        <div id="calendarPopup" class="calendar-popup">
            <div class="calendar-popup-content">

                <button type="button" id="closeCalendarPopup" class="popup-close">
                    &times;
                </button>

                <div class="wp-travel-cal-layout">

                    <div class="cal-sidebar">
                        <div class="year-nav">
                            <button id="prevYear" type="button">‹</button>
                            <span id="year"></span>
                            <button id="nextYear" type="button">›</button>
                        </div>
                        <ul id="monthList"></ul>
                    </div>

                    <div class="cal-main">
                        <h2 id="monthTitle"></h2>
                        <div class="cal-grid" id="calendar"></div>
                    </div>

                    <div class="cal-trips">
                        <h3 id="tripDate">Select a date</h3>
                        <div id="tripList"></div>
                    </div>

                </div>

            </div>
        </div>
    <?php else: ?>
        <div class="wp-travel-cal-layout">

            <div class="cal-sidebar">
                <div class="year-nav">
                    <button id="prevYear">‹</button>
                    <span id="year"></span>
                    <button id="nextYear">›</button>
                </div>
                <ul id="monthList"></ul>
            </div>

            <div class="cal-main">
                <h2 id="monthTitle"></h2>
                <div class="cal-grid" id="calendar"></div>
            </div>

            <div class="cal-trips">
                <h3 id="tripDate">Select a date</h3>
                <div id="tripList"></div>
            </div>

        </div>
    <?php endif; ?>
    

    <style>

    .wp-travel-cal-layout #monthList{
        margin-left: 0px !important;
    }

    .wp-travel-cal-layout #monthList li{
        padding: 8px 0px !important;
    }

    .wp-travel-cal-layout #monthList li.active{
        padding: 10px 5px !important;
    }

    .wp-travel-cal-layout .has-event{
        border: 2px solid orange;
    }

    .calendar-popup {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 99999;
        background: rgba(0, 0, 0, 0.6);
        padding: 20px;
        overflow-y: auto;
    }

    

    .calendar-popup.is-open {
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .calendar-popup-content {
        position: relative;
        background: #ececec;
        width: 100%;
        max-width: 1200px;
        max-height: 90vh;
        overflow-y: auto;
        padding: 10px;
        border-radius: 8px;
        display: grid;
    }

    .popup-close {
        position: absolute;
        right: 0px;
        z-index: 10;
        border: 0;
        background: #000;
        font-size: 30px;
        cursor: pointer;
        line-height: 1;
        width: 52px;
        color: #fff;
    }

    .calendar-popup-btn {
        padding: 12px 24px;
        background: #2271b1;
        color: #fff;
        border: 0;
        border-radius: 4px;
        cursor: pointer;
    }

    .calendar-popup-btn:hover {
        background: #135e96;
    }

    .wp-travel-cal-layout {
        display: grid;
        grid-template-columns: 220px 1fr 300px;
        height: 100%;
        font-family: sans-serif;
        border-radius: 8px;
    }

    .wp-travel-cal-layout #monthTitle{
        text-align: center;
        margin-top: 0px;
        font-size: 30px;
    }

    .wp-travel-cal-layout .cal-trips #tripDate{
        margin-top: 0px;
        font-size: 30px;
    }

    .wp-travel-cal-layout .cal-sidebar {
        background: #6b8e23;
        color: #fff;
        padding: 20px;
        border-radius: 8px 0 0 8px;
    }

    .wp-travel-cal-layout .cal-sidebar #year{
        font-size: 30px;
        padding: 0px 18px;
    }

    .wp-travel-cal-layout .cal-sidebar button{
    font-size: 30px;
        padding: 0px 10px;
        padding-top: 0px;
        padding-bottom: 5px; 
        border-radius: 6px;
    }

    .wp-travel-cal-layout .cal-sidebar ul {
        list-style: none;
        padding: 0;
    }

    .wp-travel-cal-layout .cal-sidebar li {
        padding: 10px;
        cursor: pointer;
    }

    .wp-travel-cal-layout .cal-sidebar li.active {
        background: #f4c542;
        color: #000;
        border-radius: 6px;
    }

    .wp-travel-cal-layout .cal-main {
        padding: 20px;
        background: #fffcfc;
    }

    .wp-travel-cal-layout .cal-grid {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 10px;
    }

    .wp-travel-cal-layout .day-name {
        font-weight: bold;
        text-align: center;
        padding: 10px 0;
        background: #dff3f3;
        border-radius: 6px;
    }

    .wp-travel-cal-layout .day {
        padding: 12px;
        text-align: center;
        cursor: pointer;
        border-radius: 10px;
        font-size: 30px;
    }

    .wp-travel-cal-layout .day.today {
        border: 2px solid red;
        background: #ffe6e6;
    }

    .wp-travel-cal-layout .day.active {
        border: 2px solid orange;
    }

    .wp-travel-cal-layout .dot {
        width: 6px;
        height: 6px;
        background: green;
        border-radius: 50%;
        margin: 5px auto 0;
    }

    .wp-travel-cal-layout .cal-trips {
        background: #f7f7f7;
        padding: 20px;
        border-radius: 0 8px 8px 0;
        
    }

    .wp-travel-cal-layout .cal-trips #tripList{
        height: 570px;
        overflow-y: auto;
        overflow-x: hidden;
        padding-right: 10px;
    }

    .wp-travel-cal-layout .cal-trips .event-card .trip-title{
        text-decoration: none;
        
    }

    .wp-travel-cal-layout .cal-trips .event-card .trip-title h4{
        margin-top: 0px;
        margin-bottom: 0px;
        font-size: 18px;
    }

    .wp-travel-cal-layout .cal-trips .event-card .trip-price{
        font-weight: 600;
        font-size: 16px;
    }

    .wp-travel-cal-layout .event-card {
        display: flex;
        gap: 10px;
        background: #fff;
        padding: 10px;
        border-radius: 10px;
        margin-bottom: 10px;
    }

    .wp-travel-cal-layout .event-card img {
        width: 80px;
        height: 80px;
        border-radius: 10px;
        object-fit: cover;
    }

    .wp-travel-cal-layout .rating {
        font-size: 14px;
        margin-bottom: -5px;
        color: #f4c542;
    }
    

    
 

    /* ===== RESPONSIVE CALENDAR ===== */
    @media (max-width: 1200px) {
        .wp-travel-cal-layout {
            grid-template-columns: 200px 1fr 300px;
        }

        

        .wp-travel-cal-layout .cal-sidebar, .wp-travel-cal-layout .cal-main, .wp-travel-cal-layout .cal-trips {
            padding: 15px;
        }

        .wp-travel-cal-layout #monthTitle, .wp-travel-cal-layout #year, .wp-travel-cal-layout #tripDate {
            font-size: 24px;
        }

        .wp-travel-cal-layout .day {
            font-size: 24px;
            padding: 10px;
        }

        .wp-travel-cal-layout .event-card img {
            width: 60px;
            height: 60px;
        }
    }

    @media (max-width: 900px) {
        .wp-travel-cal-layout {
            grid-template-columns: 1fr;
            grid-template-rows: auto auto auto;
        }

        .wp-travel-cal-layout .cal-sidebar, .wp-travel-cal-layout .cal-main, .wp-travel-cal-layout .cal-trips {
            width: 100%;
            padding: 10px;
        }

        .wp-travel-cal-layout .cal-grid {
            gap: 5px;
        }

        .wp-travel-cal-layout .day-name {
            font-size: 14px;
            padding: 6px 0;
        }

        .wp-travel-cal-layout .day {
            font-size: 20px;
            padding: 8px;
        }

        .wp-travel-cal-layout .event-card img {
            width: 50px;
            height: 50px;
        }

        .wp-travel-cal-layout #monthTitle, .wp-travel-cal-layout #year, .wp-travel-cal-layout #tripDate {
            font-size: 20px;
        }

        .wp-travel-cal-layout .cal-trips #tripList {
            height: 400px; 
        }
    }

    @media (max-width: 600px) {
        .wp-travel-cal-layout .cal-grid {
            gap: 3px;
        }

        .wp-travel-cal-layout .day-name {
            font-size: 12px;
            padding: 4px 0;
        }

        .wp-travel-cal-layout .day {
            font-size: 16px;
            padding: 6px;
        }

        .wp-travel-cal-layout .event-card img {
            width: 40px;
            height: 40px;
        }

        .wp-travel-cal-layout .trip-price {
            font-size: 14px;
        }

        .wp-travel-cal-layout .rating {
            font-size: 12px;
        }

        .wp-travel-cal-layout .cal-trips #tripList {
            height: 300px;
        }
    }
    </style>


    <?php

$calendar_day_names = apply_filters(
        'wp_travel_calendar_day_names',
        array(
            'Sun',
            'Mon',
            'Tue',
            'Wed',
            'Thu',
            'Fri',
            'Sat'
        )
    );

    $calendar_first_day = absint(
        apply_filters(
            'wp_travel_calendar_first_day',
            0
        )
    );

    // Automatically rotate weekday names
    $calendar_day_names = array_merge(
        array_slice($calendar_day_names, $calendar_first_day),
        array_slice($calendar_day_names, 0, $calendar_first_day)
    );

    // Month names
    $calendar_months = apply_filters(
        'wp_travel_calendar_month_names',
        array(
            'January',
            'February',
            'March',
            'April',
            'May',
            'June',
            'July',
            'August',
            'September',
            'October',
            'November',
            'December'
        )
    );

    ?>

    <script>
    const EVENTS = <?php echo wp_json_encode($events_by_date); ?>;

    const CALENDAR_DAY_NAMES = <?php
    echo wp_json_encode($calendar_day_names);
    ?>;

    const CALENDAR_FIRST_DAY = <?php echo (int) $calendar_first_day; ?>;

    const CALENDAR_MONTHS = <?php
    echo wp_json_encode($calendar_months);
    ?>;


    document.addEventListener("DOMContentLoaded", function () {

        let current = new Date();
        let selectedDate = null;


        /*
        * Render rating stars
        */
        function renderStars(rating) {

            let stars = '';

            for (let i = 1; i <= 5; i++) {
                stars += (i <= rating) ? '★' : '☆';
            }

            return stars;
        }


        /*
        * Render months sidebar
        */
        function renderMonths() {

            let html = "";

            CALENDAR_MONTHS.forEach((month, index) => {

                html += `
                    <li
                        data-month="${index}"
                        class="${index === current.getMonth() ? 'active' : ''}"
                    >
                        ${month}
                    </li>
                `;

            });

            document.getElementById("monthList").innerHTML = html;
        }


        /*
        * Render calendar
        */
        function renderCalendar() {

            const year = current.getFullYear();
            const month = current.getMonth();

            document.getElementById("year").textContent = year;

            document.getElementById("monthTitle").textContent =
                CALENDAR_MONTHS[month];


            /*
            * JavaScript getDay():
            *
            * Sunday    = 0
            * Monday    = 1
            * Tuesday   = 2
            * Wednesday = 3
            * Thursday  = 4
            * Friday    = 5
            * Saturday  = 6
            *
            * Convert it based on our configured
            * first day of the week.
            */
            const firstDayOfMonth =
                new Date(year, month, 1).getDay();

            const firstDay =
                (firstDayOfMonth - CALENDAR_FIRST_DAY + 7) % 7;


            const days =
                new Date(year, month + 1, 0).getDate();


            let html = "";


            /*
            * Day Names Header
            */
            CALENDAR_DAY_NAMES.forEach(day => {

                html += `
                    <div class="day-name">
                        ${day}
                    </div>
                `;

            });


            /*
            * Empty spaces before first day
            */
            for (let i = 0; i < firstDay; i++) {

                html += `<div class="empty-day"></div>`;

            }


            /*
            * Calendar dates
            */
            for (let d = 1; d <= days; d++) {

                const date =
                    `${year}-${String(month + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;


                const hasEvent = EVENTS[date];


                /*
                * Check if today
                */
                const today = new Date();

                const todayStr =
                    `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;


                const isToday =
                    date === todayStr ? 'today' : '';


                html += `
                    <div
                        class="day ${isToday} ${hasEvent ? 'has-event' : ''}"
                        data-date="${date}"
                    >
                        ${d}

                        ${
                            hasEvent
                                ? '<div class="dot"></div>'
                                : ''
                        }
                    </div>
                `;
            }


            document.getElementById("calendar").innerHTML = html;
        }


        /*
        * Render events
        */
        function renderEvents(date) {

            selectedDate = date;


            const selected = new Date(date);

            const options = {
                month: 'long',
                day: 'numeric'
            };


            const formattedDate =
                selected.toLocaleDateString(
                    undefined,
                    options
                );


            document.getElementById("tripDate").textContent =
                formattedDate;


            const list = EVENTS[date] || [];


            let html = "";


            list.forEach(e => {

                html += `
                    <div class="event-card">

                        <a
                            href="${e.url}"
                            target="_blank"
                        >
                            <img
                                src="${e.image}"
                                alt="${e.title}"
                            >
                        </a>


                        <div>

                            <a
                                href="${e.url}"
                                class="trip-title"
                                target="_blank"
                            >
                                <h4>${e.title}</h4>
                            </a>


                            <div class="rating">
                                ${renderStars(e.rating)}
                            </div>


                            <div class="trip-price">
                                ${e.price}
                            </div>

                        </div>

                    </div>
                `;

            });


            document.getElementById("tripList").innerHTML =
                html || "No Trips.";
        }


        /*
        * Click events
        */
        document.addEventListener("click", function(e) {


            /*
            * Calendar day click
            */
            if (e.target.classList.contains("day")) {

                document
                    .querySelectorAll(".day")
                    .forEach(day => {
                        day.classList.remove("active");
                    });


                e.target.classList.add("active");


                renderEvents(
                    e.target.dataset.date
                );
            }


            /*
            * Month click
            */
            if (e.target.tagName === "LI") {

                current.setMonth(
                    parseInt(e.target.dataset.month)
                );


                renderCalendar();


                document
                    .querySelectorAll(".cal-sidebar li")
                    .forEach(li => {
                        li.classList.remove("active");
                    });


                e.target.classList.add("active");
            }

        });


        /*
        * Previous year
        */
        document.getElementById("prevYear").onclick = function () {

            current.setFullYear(
                current.getFullYear() - 1
            );

            renderCalendar();
        };


        /*
        * Next year
        */
        document.getElementById("nextYear").onclick = function () {

            current.setFullYear(
                current.getFullYear() + 1
            );

            renderCalendar();
        };


        /*
        * Initial render
        */
        renderMonths();
        renderCalendar();

    });

    document.addEventListener('DOMContentLoaded', function () {
        const popup = document.getElementById('calendarPopup');
        const openBtn = document.getElementById('openCalendarPopup');
        const closeBtn = document.getElementById('closeCalendarPopup');

        if (!popup || !openBtn || !closeBtn) {
            return;
        }

        function openPopup() {
            popup.classList.add('is-open');
            document.body.style.overflow = 'hidden';
        }

        function closePopup() {
            popup.classList.remove('is-open');
            document.body.style.overflow = '';
        }

        openBtn.addEventListener('click', openPopup);
        closeBtn.addEventListener('click', closePopup);

        popup.addEventListener('click', function (event) {
            if (event.target === popup) {
                closePopup();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && popup.classList.contains('is-open')) {
                closePopup();
            }
        });
    });
    </script>

    <?php
    return ob_get_clean();
    }

    
}


function wptravel_custom_calendar_shortcode_legacy($atts) {

    $atts = shortcode_atts([
        'layout' => 'one',
    ], $atts);

    $layout = sanitize_text_field($atts['layout']);

    if( $layout == 'one' ){

    global $wpdb;

        $today = date('Y-m-d');

        // 1) Get future trip dates
        $results = $wpdb->get_results(
            $wpdb->prepare("
                SELECT d.pricing_ids, d.trip_id, d.start_date, p.post_title
                FROM {$wpdb->prefix}wt_dates d
                INNER JOIN {$wpdb->prefix}posts p ON p.ID = d.trip_id
                WHERE d.start_date >= %s
            ", $today)
        );

        $events = [];

        foreach ( (array) $results as $trip ) {
            $pax_text    = '';
            $price_html  = '';
            $pricing_ids = array_filter(array_map('trim', explode(',', (string) $trip->pricing_ids)));

            // 2) Try to get inventory + price from the first valid pricing_id that returns data
            foreach ( $pricing_ids as $pid ) {
                $pid = (int) $pid;
                if ( $pid <= 0 ) { continue; }

                // Inventory (WP Travel Pro)
                if ( class_exists('WP_Travel_Pro') && class_exists('WP_Travel_Helpers_Inventory') ) {
                    $args = [
                        'trip_id'       => (int) $trip->trip_id,
                        'pricing_id'    => $pid,
                        'selected_date' => $trip->start_date,
                        'times'         => '',
                    ];
                    $inventory_data = WP_Travel_Helpers_Inventory::get_inventory( $args );

                    if ( ! is_wp_error( $inventory_data ) && ! empty( $inventory_data['inventory'][0] ) ) {
                        $inv = $inventory_data['inventory'][0];
                        if ( isset($inv['booked_pax'], $inv['pax_limit']) ) {
                            $pax_text = (int) $inv['booked_pax'] . '/' . (int) $inv['pax_limit'] . __( ' ( Pax )', 'wp-travel' );
                        }
                    }
                }

                // Price
                $row = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT regular_price FROM {$wpdb->prefix}wt_price_category_relation WHERE pricing_id = %d",
                        $pid
                    ),
                    ARRAY_A
                );

                if ( $row && isset($row['regular_price']) ) {
                    $price = $row['regular_price'];

                    // Convert/format using WP Travel helpers if available
                    if ( class_exists('WpTravel_Helpers_Trip_Pricing_Categories') ) {
                        $price = WpTravel_Helpers_Trip_Pricing_Categories::get_converted_price( $price );
                    }
                    if ( function_exists('wptravel_get_formated_price_currency') ) {
                        // Note: function name in WP Travel is spelled "formated" (one 't')
                        $price_html = wptravel_get_formated_price_currency( $price );
                    } else {
                        // Fallback plain number
                        $price_html = esc_html( $price );
                    }
                }

                // If we got something meaningful, we can stop at first usable pricing_id
                if ( $pax_text !== '' || $price_html !== '' ) {
                    break;
                }
            }

            $events[] = [
                'title' => $trip->post_title,
                'start' => $trip->start_date,
                'extendedProps' => [
                    'tripId'  => (int) $trip->trip_id,
                    'tripUrl' => get_permalink( (int) $trip->trip_id ),
                    'pax'     => $pax_text,
                    // price may contain HTML (currency symbol + formatting)
                    'price'   => $price_html,
                    'rating'  => (float) get_post_meta( $trip->trip_id, '_wpt_average_rating' )[0],
                    'image'   => get_the_post_thumbnail_url( (int) $trip->trip_id, 'medium' ) ?: ''
                ]
            ];
        }

        wp_enqueue_script(
            'fullcalendar-js',
            untrailingslashit( plugin_dir_url( WP_TRAVEL_PLUGIN_FILE ) ) . '/app/assets/js/lib/full-calendar/full-calendar.js' ,
            array(), // Dependencies
            null,    // Version
            true     // Load in footer
        );

        // 4) Inline JS (pass events safely)
        wp_add_inline_script(
            'fullcalendar-js',
            'document.addEventListener("DOMContentLoaded",function(){' .
                'const events=' . wp_json_encode($events) . ';' .
                'const el=document.getElementById("wp-trip-calendar"); if(!el) return;' .
                'const cal=new FullCalendar.Calendar(el,{' .
                    'initialView:"dayGridMonth",' .
                    'headerToolbar:{left:"prev,next today",center:"title",right:"dayGridMonth,timeGridWeek,listWeek"},' .
                    'events:events,' .
                    'eventClick:function(info){' .
                        'info.jsEvent.preventDefault();' .
                        'const trip=info.event.extendedProps;' .
                        'const m=document.getElementById("wp-trip-modal"); if(!m) return;' .

                        'var t=m.querySelector(".trip-title"); if(t) t.textContent=info.event.title;' .
                        'var px=m.querySelector(".trip-pax"); if(px) px.textContent=trip.pax||"";' .
                        'var pr=m.querySelector(".trip-price"); if(pr) pr.innerHTML=trip.price||"";' .
                        'var a=m.querySelector(".trip-link"); if(a) a.href=trip.tripUrl||"#";' .
                        'var rating = parseInt(trip.rating) || 0;
                        var stars = "";
                        for (var i = 1; i <= 5; i++) {
                            stars += i <= rating ? "★" : "☆";
                        }
                        document.querySelector("#wp-trip-modal .trip-rating").innerHTML = stars;'.

                        'var img=m.querySelector(".trip-image");' .
                        'if(img && trip.image){ img.src=trip.image; img.style.display="block"; } else if(img){ img.style.display="none"; }' .

                        'm.style.display="block";' .
                    '}' .
                '});' .
                'cal.render();' .
            '});'
        );

        // 5) HTML output (added .trip-price)
        ob_start();
    ?>
    <div id="wp-trip-calendar" style="max-width:100%; margin-bottom:20px;"></div>
    <div id="wp-trip-modal" style="z-index: 9999; display:none; position:fixed; top:20%; left:50%; transform:translateX(-50%);
        background:#fff; padding:20px; box-shadow:0 2px 10px rgba(0,0,0,0.3); z-index:9999; max-width:420px; width:92%;">
    <img class="trip-image" src="" alt="" style="width:100%; display:none;">
    <h2 class="trip-title" style="font-size: 25px; margin: 10px 0 0;"></h2>
    <div class="trip-rating"></div>
    <p class="trip-pax" style="margin:0 0 6px;"></p>
    <p class="trip-price" style="margin:0 0 12px;"></p>
    <a class="trip-link" href="#" target="_blank" style="text-decoration:none;">
        <button style="padding:8px 16px; background:#007bff; color:#fff; border:none; cursor:pointer; border-radius:6px;">
        <?php echo esc_html__('View More', 'wp-travel'); ?>
        </button>
    </a>
    <button onclick="document.getElementById('wp-trip-modal').style.display='none'"
            style="margin-left:10px; padding:8px 16px; background:#ccc; border:none; cursor:pointer; border-radius:6px;">
        <?php echo esc_html__('Close', 'wp-travel'); ?>
    </button>
    </div>
    <style>
        #wp-trip-calendar thead table {
            margin-bottom: 0px;
        }
        
        #wp-trip-calendar .fc-header-toolbar.fc-toolbar .fc-toolbar-chunk:last-child{
            display: none;
        }

        #wp-trip-calendar.fc .fc-daygrid-day-top {
            display: flex;
            flex-direction: row;
        }

        #wp-trip-calendar .fc-header-toolbar .fc-button-group{
            gap: 5px;
        }

        #wp-trip-calendar th {
            padding: 0;
            background-color: var(--fc-button-bg-color);
            height: 50px;
            vertical-align: middle;   /* Ensures table-cell vertical alignment */
            line-height: 50px;        /* Ensures text is centered even if vertical-align fails */
            text-align: center;       /* Optional: centers text horizontally */
        }

        #wp-trip-calendar th a{
            text-decoration: none;
            color: #fff;
        }

        #wp-trip-calendar tbody .fc-daygrid-day-top a{
            text-decoration: none;
            font-size: 20px;
        }

        .fc-daygrid-event-harness{
            margin: 2px;
        }

        #wp-trip-modal,
        #wp-trip-modal img{
            border-radius: 6px;
        }

        #wp-trip-modal .trip-rating{
            color: #ff9200; 
        }

    </style>
    <?php
    return ob_get_clean();
    }elseif( $layout == 'two' ){
        global $wpdb;

        $today = date('Y-m-d');

        $results = $wpdb->get_results(
            $wpdb->prepare("
                SELECT d.pricing_ids, d.trip_id, d.start_date, p.post_title
                FROM {$wpdb->prefix}wt_dates d
                INNER JOIN {$wpdb->prefix}posts p ON p.ID = d.trip_id
                WHERE d.start_date >= %s
            ", $today)
        );

        $events_by_date = [];

        foreach ( (array) $results as $trip ) {

            $price_html = '';
            $pricing_ids = array_filter(array_map('trim', explode(',', (string) $trip->pricing_ids)));

            foreach ( $pricing_ids as $pid ) {
                $pid = (int) $pid;

                $row = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT regular_price FROM {$wpdb->prefix}wt_price_category_relation WHERE pricing_id = %d",
                        $pid
                    ),
                    ARRAY_A
                );

                if ( $row && isset($row['regular_price']) ) {
                    $price = $row['regular_price'];

                    if ( function_exists('wptravel_get_formated_price_currency') ) {
                        $price_html = wptravel_get_formated_price_currency( $price );
                    } else {
                        $price_html = esc_html( $price );
                    }
                    break;
                }
            }

            $rating = get_post_meta( (int) $trip->trip_id, '_wpt_average_rating', true );
            $rating = $rating ? floatval($rating) : 0;

            $date = $trip->start_date;

            $events_by_date[$date][] = [
                'title' => esc_html($trip->post_title),
                'image' => get_the_post_thumbnail_url( (int) $trip->trip_id, 'medium' ) ?: '',
                'price' => $price_html,
                'rating' => $rating,
                'url'   => get_permalink( (int) $trip->trip_id ),
            ];
        }

        ob_start();
    ?>
    <div class="wp-travel-cal-layout">

        <div class="cal-sidebar">
            <div class="year-nav">
                <button id="prevYear">‹</button>
                <span id="year"></span>
                <button id="nextYear">›</button>
            </div>
            <ul id="monthList"></ul>
        </div>

        <div class="cal-main">
            <h2 id="monthTitle"></h2>
            <div class="cal-grid" id="calendar"></div>
        </div>

        <div class="cal-trips">
            <h3 id="tripDate">Select a date</h3>
            <div id="tripList"></div>
        </div>

    </div>

    <style>
    .wp-travel-cal-layout {
        display: grid;
        grid-template-columns: 220px 1fr 300px;
        height: 100%;
        font-family: sans-serif;
    }

    .wp-travel-cal-layout #monthTitle{
        text-align: center;
        margin-top: 0px;
        font-size: 30px;
    }

    .wp-travel-cal-layout .cal-trips #tripDate{
        margin-top: 0px;
        font-size: 30px;
    }

    .wp-travel-cal-layout .cal-sidebar {
        background: #6b8e23;
        color: #fff;
        padding: 20px;
    }

    .wp-travel-cal-layout .cal-sidebar #year{
        font-size: 30px;
        padding: 0px 18px;
    }

    .wp-travel-cal-layout .cal-sidebar button{
    font-size: 30px;
        padding: 0px 10px;
        padding-top: 0px;
        padding-bottom: 5px; 
        border-radius: 6px;
    }

    .wp-travel-cal-layout .cal-sidebar ul {
        list-style: none;
        padding: 0;
    }

    .wp-travel-cal-layout .cal-sidebar li {
        padding: 10px;
        cursor: pointer;
    }

    .wp-travel-cal-layout .cal-sidebar li.active {
        background: #f4c542;
        color: #000;
        border-radius: 6px;
    }

    .wp-travel-cal-layout .cal-main {
        padding: 20px;
        background: #fffcfc;
    }

    .wp-travel-cal-layout .cal-grid {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 10px;
    }

    .wp-travel-cal-layout .day-name {
        font-weight: bold;
        text-align: center;
        padding: 10px 0;
        background: #dff3f3;
        border-radius: 6px;
    }

    .wp-travel-cal-layout .day {
        padding: 12px;
        text-align: center;
        cursor: pointer;
        border-radius: 10px;
        font-size: 30px;
    }

    .wp-travel-cal-layout .day.today {
        border: 2px solid red;
        background: #ffe6e6;
    }

    .wp-travel-cal-layout .day.active {
        border: 2px solid orange;
    }

    .wp-travel-cal-layout .dot {
        width: 6px;
        height: 6px;
        background: green;
        border-radius: 50%;
        margin: 5px auto 0;
    }

    .wp-travel-cal-layout .cal-trips {
        background: #f7f7f7;
        padding: 20px;
        
    }

    .wp-travel-cal-layout .cal-trips #tripList{
        height: 570px;
        overflow-y: auto;
        overflow-x: hidden;
        padding-right: 10px;
    }

    .wp-travel-cal-layout .cal-trips .event-card .trip-title{
        text-decoration: none;
        
    }

    .wp-travel-cal-layout .cal-trips .event-card .trip-title h4{
        margin-top: 0px;
        margin-bottom: 0px;
        font-size: 18px;
    }

    .wp-travel-cal-layout .cal-trips .event-card .trip-price{
        font-weight: 600;
        font-size: 16px;
    }

    .wp-travel-cal-layout .event-card {
        display: flex;
        gap: 10px;
        background: #fff;
        padding: 10px;
        border-radius: 10px;
        margin-bottom: 10px;
    }

    .wp-travel-cal-layout .event-card img {
        width: 80px;
        height: 80px;
        border-radius: 10px;
        object-fit: cover;
    }

    .wp-travel-cal-layout .rating {
        font-size: 14px;
        margin-bottom: -5px;
        color: #f4c542;
    }

    /* ===== RESPONSIVE CALENDAR ===== */
    @media (max-width: 1200px) {
        .wp-travel-cal-layout {
            grid-template-columns: 200px 1fr 300px;
        }

        .wp-travel-cal-layout .cal-sidebar, .wp-travel-cal-layout .cal-main, .wp-travel-cal-layout .cal-trips {
            padding: 15px;
        }

        .wp-travel-cal-layout #monthTitle, .wp-travel-cal-layout #year, .wp-travel-cal-layout #tripDate {
            font-size: 24px;
        }

        .wp-travel-cal-layout .day {
            font-size: 24px;
            padding: 10px;
        }

        .wp-travel-cal-layout .event-card img {
            width: 60px;
            height: 60px;
        }
    }

    @media (max-width: 900px) {
        .wp-travel-cal-layout {
            grid-template-columns: 1fr;
            grid-template-rows: auto auto auto;
        }

        .wp-travel-cal-layout .cal-sidebar, .wp-travel-cal-layout .cal-main, .wp-travel-cal-layout .cal-trips {
            width: 100%;
            padding: 10px;
        }

        .wp-travel-cal-layout .cal-grid {
            gap: 5px;
        }

        .wp-travel-cal-layout .day-name {
            font-size: 14px;
            padding: 6px 0;
        }

        .wp-travel-cal-layout .day {
            font-size: 20px;
            padding: 8px;
        }

        .wp-travel-cal-layout .event-card img {
            width: 50px;
            height: 50px;
        }

        .wp-travel-cal-layout #monthTitle, .wp-travel-cal-layout #year, .wp-travel-cal-layout #tripDate {
            font-size: 20px;
        }

        .wp-travel-cal-layout .cal-trips #tripList {
            height: 400px; 
        }
    }

    @media (max-width: 600px) {
        .wp-travel-cal-layout .cal-grid {
            gap: 3px;
        }

        .wp-travel-cal-layout .day-name {
            font-size: 12px;
            padding: 4px 0;
        }

        .wp-travel-cal-layout .day {
            font-size: 16px;
            padding: 6px;
        }

        .wp-travel-cal-layout .event-card img {
            width: 40px;
            height: 40px;
        }

        .wp-travel-cal-layout .trip-price {
            font-size: 14px;
        }

        .wp-travel-cal-layout .rating {
            font-size: 12px;
        }

        .wp-travel-cal-layout .cal-trips #tripList {
            height: 300px;
        }
    }
    </style>

    <script>
    const EVENTS = <?php echo wp_json_encode($events_by_date); ?>;

    document.addEventListener("DOMContentLoaded", function () {

        let current = new Date();
        let selectedDate = null;

        const months = [
            "January","February","March","April","May","June",
            "July","August","September","October","November","December"
        ];

        function renderStars(rating) {
            let stars = '';
            for (let i = 1; i <= 5; i++) {
                stars += (i <= rating) ? '★' : '☆';
            }
            return stars;
        }

        function renderMonths() {
            let html = "";
            months.forEach((m, i) => {
                html += `<li data-month="${i}" class="${i === current.getMonth() ? 'active' : ''}">${m}</li>`;
            });
            document.getElementById("monthList").innerHTML = html;
        }

        function renderCalendar() {
            const year = current.getFullYear();
            const month = current.getMonth();

            document.getElementById("year").textContent = year;
            document.getElementById("monthTitle").textContent = months[month];

            const firstDay = new Date(year, month, 1).getDay();
            const days = new Date(year, month + 1, 0).getDate();

            let html = "";

            // ✅ Day Names Header
            const dayNames = ["Sun","Mon","Tue","Wed","Thu","Fri","Sat"];
            dayNames.forEach(day => {
                html += `<div class="day-name">${day}</div>`;
            });

            for (let i = 0; i < firstDay; i++) {
                html += `<div></div>`;
            }

            for (let d = 1; d <= days; d++) {
                const date = `${year}-${String(month+1).padStart(2,'0')}-${String(d).padStart(2,'0')}`;
                const hasEvent = EVENTS[date];

                // ✅ Check if this date is today
                const today = new Date();
                const todayStr = `${today.getFullYear()}-${String(today.getMonth()+1).padStart(2,'0')}-${String(today.getDate()).padStart(2,'0')}`;
                const isToday = date === todayStr ? 'today' : '';

                html += `
                    <div class="day ${isToday} ${hasEvent ? 'has-event' : ''}" data-date="${date}">
                        ${d}
                        ${hasEvent ? '<div class="dot"></div>' : ''}
                    </div>
                `;
            }

            document.getElementById("calendar").innerHTML = html;
        }

        function renderEvents(date) {
            selectedDate = date;

            const selected = new Date(date);
            const options = { month: 'long', day: 'numeric' };
            const formattedDate = selected.toLocaleDateString(undefined, options);

            document.getElementById("tripDate").textContent = formattedDate;

            const list = EVENTS[date] || [];
            let html = "";

            list.forEach(e => {
                html += `
                    <div  class="event-card">
                        <a href="${e.url}" target="_blank"><img src="${e.image}"></a>
                        <div>
                            <a href="${e.url}" class="trip-title" target="_blank"><h4>${e.title}</h4></a>
                            <div class="rating">${renderStars(e.rating)}</div>
                            <div class="trip-price">${e.price}</div>
                        </div>
                    </div>
                `;
            });

            document.getElementById("tripList").innerHTML = html || "No Trips.";
        }

        document.addEventListener("click", function(e) {
            if (e.target.classList.contains("day")) {
                document.querySelectorAll(".day").forEach(d => d.classList.remove("active"));
                e.target.classList.add("active");

                renderEvents(e.target.dataset.date);
            }

            if (e.target.tagName === "LI") {
                current.setMonth(parseInt(e.target.dataset.month));
                renderCalendar();

                document.querySelectorAll(".cal-sidebar li").forEach(li => li.classList.remove("active"));
                e.target.classList.add("active");
            }
        });

        document.getElementById("prevYear").onclick = () => {
            current.setFullYear(current.getFullYear() - 1);
            renderCalendar();
        };

        document.getElementById("nextYear").onclick = () => {
            current.setFullYear(current.getFullYear() + 1);
            renderCalendar();
        };

        renderMonths();
        renderCalendar();
    });
    </script>

    <?php
    return ob_get_clean();
    }

    
}