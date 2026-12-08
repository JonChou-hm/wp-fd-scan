<?php
class WBC_Settings {
    /**
     * @return array
     */
    public function buildSettingsArray() {
        $arr = array();

        $arr['show_events_loading'] = array(
            'label' => __('Display loading while updating calendar events', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'checkbox',
            'default' => 'yes',
        );
        $arr['add_event_filter'] = array(
            'label' => __('Enable event filter box in calendar', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'checkbox',
            'default' => 'no',
        );
        $arr['customize_colors'] = array(
            'label' => __('Customize bookable product colors', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'checkbox',
            'default' => 'no',
        );
        $arr['attach_in_single_page'] = array(
            'label' => __('Attach calendar in single booking page', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'checkbox',
            'default' => 'no',
        );
        $arr['disable_back_past'] = array(
            'label' => __('Disable back button to the past time', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'checkbox',
            'default' => 'no',
        );
        $arr['calendar_view'] = array(
            'label' => __('Calendar view', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'multicheckbox',
            'default' => array('day', 'week', 'month'),
            'options' => $this->getFCCalendarViews(),
        );            
        $arr['color_available'] = array(
            'label' => __('Bookable color', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'color',
            'default' => '#0000CD',
            'depends_on' => 'customize_colors',
        );
        $arr['color_not_bookable'] = array(
            'label' => __('Not bookable color', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'color',
            'default' => '#FF0000',
            'depends_on' => 'customize_colors',
        );
        $arr['when_unavailable'] = array(
            'label' => __('When item not bookable', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'select',
            'default' => 'show_readonly',
            'options' => array(
                'show_readonly' => __('Display as read-only in calendar', 'woo-bookings-calendar'),
                'hide_display' => __('Hide item from calendar', 'woo-bookings-calendar'),
                'show_normal' => __('Display as bookable item', 'woo-bookings-calendar'),
            ),
        );
        $arr['time_format'] = array(
            'label' => __('Time format', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'select',
            'default' => 'HH:mm',
            'options' => array(
                /* translators: %s: the current time written in this format */
                'HH:mm' => sprintf(__('%s - HH:mm', 'woo-bookings-calendar'), gmdate('H:i')),
                /* translators: %s: the current time written in this format */
                'h(:mm)a' => sprintf(__('%s - h(:mm)a', 'woo-bookings-calendar'), gmdate('ga')),
            ),
        );
        $arr['locale'] = array(
            'label' => __('Calendar language', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'select',
            'default' => 'en',
            'options' => $this->getFCLocales(),
        );
        $arr['first_weekday'] = array(
            'label' => __('Start day of week', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'select',
            'default' => '0',
            'options' => $this->getWeekDays(),
        );
        $arr['calendar_start_date'] = array(
            'label' => __('Fixed calendar start date', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'default' => '',
            'type' => 'date',
        );

        // 1.1.0: the spots left, the first free slot, the list on a phone, the cache (WBC_Extras),
        // and the information tooltip — a PRO feature until 1.1.0 (same keys)
        $arr['show_spots'] = array(
            'label' => __('Show the spots left on each slot, and "Sold out" on a full one', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'checkbox',
            'default' => 'yes',
        );
        $arr['open_first_available'] = array(
            'label' => __('Open the calendar on the first day with a free slot, and show a "Next available" button', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'checkbox',
            'default' => 'yes',
        );
        $arr['mobile_list_view'] = array(
            'label' => __('On a phone, show the calendar as a list', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'checkbox',
            'default' => 'yes',
        );
        $arr['enable_tooltip'] = array(
            'label' => __('Enable information tooltip on event mouseover', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'checkbox',
            'default' => 'yes',
        );
        $arr['tooltip_description'] = array(
            'label' => __('Display event description', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'checkbox',
            'default' => 'yes',
            'depends_on' => 'enable_tooltip',
        );
        $arr['tooltip_availables'] = array(
            'label' => __('Display total available bookings', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'checkbox',
            'default' => 'yes',   // 1.1.0: the tooltip shows the spots left, as the readme says
            'depends_on' => 'enable_tooltip',
        );
        $arr['cache_minutes'] = array(
            'label' => __('Keep the calendar slots for this many minutes (0 = work them out on every visit; a new booking clears them)', 'woo-bookings-calendar'),
            'tab' => __('General', 'woo-bookings-calendar'),
            'type' => 'number',
            'default' => 5,
            'min' => 0,
            'max' => 120,
        );

        // 1.2.0: what the Premium version adds, shown locked in the free plugin (a switch that
        // cannot be turned on, a PRO badge to the Get PRO tab; no value saved)
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the plugin's own mh_wbc_ hook (the PRO says it is there)
        if ( !apply_filters('mh_wbc_is_premium', false) ) {
            $arr += $this->premiumRows();
        }

        return $arr;
    }

    /** The Premium features as locked rows of the free plugin's settings. */
    private function premiumRows() {
        $rows = array(
            '_pro_quickview_modal' => __('Book from the calendar: a click on a slot opens a booking window with that date and time chosen', 'woo-bookings-calendar'),
            '_pro_upcoming' => __('Upcoming slots: the next free slots in a list, each with a Book button (a block and a shortcode)', 'woo-bookings-calendar'),
            '_pro_show_price' => __('Show the price on each slot, and in its tooltip', 'woo-bookings-calendar'),
            '_pro_filter_categories' => __('Show only the products of some categories', 'woo-bookings-calendar'),
            '_pro_product_colors' => __('A colour of its own for each product', 'woo-bookings-calendar'),
            '_pro_display_taken_slots' => __('A calendar of the taken slots only', 'woo-bookings-calendar'),
        );

        $arr = array();
        foreach ( $rows as $key => $label ) {
            $arr[$key] = array(
                'label' => $label,
                'tab' => __('General', 'woo-bookings-calendar'),
                'type' => 'pro_locked',
                'default' => null,
            );
        }

        return $arr;
    }

    private function getFCCalendarViews() {
        return array(
            'day' => __('Day', 'woo-bookings-calendar'),
            'week' => __('Week', 'woo-bookings-calendar'),
            'month' => __('Month', 'woo-bookings-calendar'),
            'list_day' => __('Day (list)', 'woo-bookings-calendar'),
            'list_week' => __('Week (list)', 'woo-bookings-calendar'),
            'list_month' => __('Month (list)', 'woo-bookings-calendar'),
        );
    }

    private function getWeekDays()
    {
        return array(
            '0' => __( 'Sunday', 'woo-bookings-calendar' ),
            '1' => __( 'Monday', 'woo-bookings-calendar' ),
            '2' => __( 'Tuesday', 'woo-bookings-calendar' ),
            '3' => __( 'Wednesday', 'woo-bookings-calendar' ),
            '4' => __( 'Thursday', 'woo-bookings-calendar' ),
            '5' => __( 'Friday', 'woo-bookings-calendar' ),
            '6' => __( 'Saturday', 'woo-bookings-calendar' ),
        );
    }

    private function getFCLocales() {
        return array(
            'af'=>'af',
            'ar'=>'ar',
            'ar-dz'=>'ar-dz',
            'ar-kw'=>'ar-kw',
            'ar-ly'=>'ar-ly',
            'ar-ma'=>'ar-ma',
            'ar-sa'=>'ar-sa',
            'ar-tn'=>'ar-tn',
            'bg'=>'bg',
            'bs'=>'bs',
            'ca'=>'ca',
            'cs'=>'cs',
            'da'=>'da',
            'de'=>'de',
            'el'=>'el',
            'en-au'=>'en-au',
            'en'=>'en',
            'en-gb'=>'en-gb',
            'en-nz'=>'en-nz',
            'es'=>'es',
            'et'=>'et',
            'eu'=>'eu',
            'fa'=>'fa',
            'fi'=>'fi',
            'fr-ch'=>'fr-ch',
            'fr'=>'fr',
            'gl'=>'gl',
            'he'=>'he',
            'hi'=>'hi',
            'hr'=>'hr',
            'hu'=>'hu',
            'id'=>'id',
            'is'=>'is',
            'it'=>'it',
            'ja'=>'ja',
            'ka'=>'ka',
            'kk'=>'kk',
            'ko'=>'ko',
            'lb'=>'lb',
            'lt'=>'lt',
            'lv'=>'lv',
            'mk'=>'mk',
            'ms'=>'ms',
            'nb'=>'nb',
            'nl'=>'nl',
            'nn'=>'nn',
            'pl'=>'pl',
            'pt-br'=>'pt-br',
            'pt'=>'pt',
            'ro'=>'ro',
            'ru'=>'ru',
            'sk'=>'sk',
            'sl'=>'sl',
            'sq'=>'sq',
            'sr-cyrl'=>'sr-cyrl',
            'sr'=>'sr',
            'sv'=>'sv',
            'th'=>'th',
            'tr'=>'tr',
            'uk'=>'uk',
            'vi'=>'vi',
            'zh-cn'=>'zh-cn',
            'zh-tw'=>'zh-tw'
        );
    }
}
