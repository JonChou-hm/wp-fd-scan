<?php
class WBC_Event_Builder {
    private $products = array();
    private $start;
    private $end;
    private $eventAvailError = null;
    private $dateRanges = array();
    private $excludeRanges = array();

    /** Per-product lookups that do not change between its time slots (one request). */
    private $productCache = array();

    public function __construct($products, $start, $end) {
        $this->products = $products;
        $this->start = $start;
        $this->end = $end;
    }

    /**
     * @return array
     */
    public function createEventsList() {
        $products = $this->products;
        $events = array();
        $isPremium = apply_filters('mh_wbc_is_premium', false);

        foreach ( $products as $position => $product ) {
            $bookProd = wc_get_product( $product );

            // a product deleted or of a type WooCommerce no longer knows (its extension switched off)
            if ( !( $bookProd instanceof WC_Product ) || !method_exists($bookProd, 'get_blocks_in_range') ) {
                continue;
            }

            // other advanced types of bookings like Accommodations only supported in premium version
            if ( !$isPremium && !$bookProd->is_type('booking') ) {
                continue;
            }

            $dateRanges = $this->buildDateRanges($bookProd);
            $productId = $product->ID;

            // the product's bookings over all its slots, read once (a query, and a
            // transient written, per slot before)
            if ( !empty($dateRanges) ) {
                $from = min(array_column($dateRanges, 0));
                $to = max(array_column($dateRanges, 1));
                $this->productCache[$bookProd->get_id()]['bookings'] = $bookProd->get_bookings_in_date_range($from, $to);
            }

            foreach ( $dateRanges as $ranges ) {
                $event = $this->buildEventRow($product, $bookProd, $ranges, $position);
                
                if ( !empty($event) ) {
                    $uniqueId = crc32($productId . '_' . $event['start'] . '_' . $event['end']);
                    $events[$uniqueId] = $event;
                }
            }
        }

        $events = array_filter($events);
        sort($events);
        
        return apply_filters('wbc_filter_events', $events);
    }

    /**
     * Build date ranges blocks to create event sequences
     * 
     * @return array
     */
    private function buildDateRanges($bookProd) {
        $isAccommodation = $bookProd->is_type('accommodation-booking');
        $start = strtotime($this->start);
        $end = strtotime($this->end);
        $blocks = $bookProd->get_blocks_in_range($start, $end);

        // foreach ($bookProd->get_resource_ids() as $resourceId ) {
            // var_dump( $bookProd->get_blocks_in_range($start, $end, [], $resourceId) );
            // $blocks[] = $bookProd->get_blocks_in_range($start, $end, [], $resourceId);
        // }

        $blocksInRange = apply_filters('wbc_get_blocks_in_range', $blocks, $bookProd, $start, $end);
        $blockTimes = self::blockTimes($blocksInRange);

        $availRules = $bookProd->get_availability_rules();

        $this->dateRanges = array();
        $this->excludeRanges = array();

        // A "Date range with time" rule (custom:daterange) shows each of its days as one slot
        // from its first hour to its last, and its not-bookable days are taken out of the
        // others — only the days asked, inside the product's bookable window (1.2.0: all of a
        // rule's days were sent, from its first to its last, whatever dates were asked). The
        // other rules (days of the week, months, hours…) need no parsing here: the blocks
        // WooCommerce Bookings gives below already follow them.
        if ( !empty($availRules) && !$isAccommodation ) {
            foreach ( $availRules as $rule ) {
                if ( isset($rule['type']) && $rule['type'] === 'custom:daterange' ) {
                    $this->parseCustomDateRange($rule);
                }
            }

            $this->dateRanges = $this->clipRanges($bookProd, $this->dateRanges, $start, $end);
        }
        // WooCommerce Bookings' free time slots — worked out only when used (it is the slow
        // part, and a product with availability rules never used it)
        else if ( !$isAccommodation && !empty($availableBlocks = wc_bookings_get_time_slots($bookProd, $blocksInRange)) ) {
            foreach ( $availableBlocks as $bStart => $info ) {
                $bStart = $this->getStartRange($bookProd, $bStart);
                $bEnd = $this->getEndRange($bookProd, $bStart);
                $this->addDateRanges($bStart, $bEnd);
            }
        }
        else if ( !empty($blocksInRange) ) {
            foreach ( $blockTimes as $bStart ) {
                $bStart = $this->getStartRange($bookProd, $bStart);
                $bEnd = $this->getEndRange($bookProd, $bStart);
                $this->addDateRanges($bStart, $bEnd);
            }
        }

        // make works with time/hour blocks — only when nothing above produced ranges
        // (this tested an undefined $dateRanges, so it always ran again: the slots
        // twice, and get_blocks_in_range() once per slot)
        if ( empty($this->dateRanges) ) {
            foreach ( $blockTimes as $key => $time ) {
                $isLast = $this->checkIsLastBlockDay($blockTimes, $time);
                $bStart = $this->getStartRange($bookProd, $time);
                $bEnd = $this->getEndRange($bookProd, $time, $isLast);

                // ensure the block is available
                if ( !count($bookProd->get_blocks_in_range($bStart, $bEnd)) ) {
                    continue;
                }

                $this->addDateRanges($bStart, $bEnd);
            }
        }

        $dateRanges = $this->dateRanges;

        // the not-bookable ranges of the availability rules (this tested an undefined
        // $excludeRanges, so they were never applied)
        if ( !empty($this->excludeRanges) ) {
            $dateRanges = $this->applyExcludeRanges($dateRanges, $this->excludeRanges);
        }

        return apply_filters('wbc_filter_date_ranges', $dateRanges, $bookProd);
    }

    /**
     * Something about a product that every one of its slots would otherwise look
     * up again (resource, permalink, min/max bookable date…), computed once.
     */
    private function cached($bookProd, $key, $compute) {
        $id = $bookProd->get_id();

        if ( !isset($this->productCache[$id]) || !array_key_exists($key, $this->productCache[$id]) ) {
            $this->productCache[$id][$key] = $compute();
        }

        return $this->productCache[$id][$key];
    }

    /** The product's bookings overlapping [$start, $end], from the ones read once for all its slots. */
    private function bookingsBetween($bookProd, $start, $end) {
        $id = $bookProd->get_id();

        if ( !isset($this->productCache[$id]['bookings']) ) {
            return $bookProd->get_bookings_in_date_range($start, $end);
        }

        return array_filter($this->productCache[$id]['bookings'], function($booking) use ($start, $end) {
            return is_object($booking) && $booking->get_start() < $end && $booking->get_end() > $start;
        });
    }

    /**
     * The start times of $blocks. WooCommerce Bookings 3.x keys the blocks by their
     * start time (timestamp => how many are booked); 1.x listed the start times.
     */
    public static function blockTimes($blocks) {
        if ( empty($blocks) || !is_array($blocks) ) {
            return array();
        }

        $first = array_key_first($blocks);

        return ( is_int($first) && $first > 100000 ) ? array_keys($blocks) : array_values($blocks);
    }

    private function checkIsLastBlockDay($blocksInRange, $currentTime)
    {
        $blocksByDay = [];

        foreach ( $blocksInRange as $time ) {
            if ( $time > $currentTime ) {
                $blocksByDay[ gmdate('Ymd', $time) ][] = $time;
            }
        }

        $currentDay = gmdate('Ymd', $currentTime);
        $isLastDayBlock = empty($blocksByDay[$currentDay]);

        return $isLastDayBlock;
    }

    private function addDateRanges($blockStart, $blockEnd)
    {
        $this->dateRanges[] = array($blockStart, $blockEnd);
    }

    private function addExcludeRanges($blockStart, $blockEnd)
    {
        $this->excludeRanges[] = array($blockStart, $blockEnd);
    }

    /**
     * The ranges inside the dates asked ([$from, $to), the day after the last) and the
     * product's bookable window (its minimum and maximum booking dates).
     */
    private function clipRanges($bookProd, $ranges, $from, $to)
    {
        $first = max($from, $this->minTime($bookProd));
        $last = min($to + DAY_IN_SECONDS, $this->maxTime($bookProd));

        return array_values(array_filter($ranges, function($range) use ($first, $last) {
            return $range[1] > $first && $range[0] < $last;
        }));
    }

    private function parseCustomDateRange($rule)
    {
        $rule['range'] = $this->separateDateRangeRule($rule['range']);

        foreach ( $rule['range'] as $year => $info ) {
            foreach ( $info as $month => $subInfo ) {
                foreach ( $subInfo as $day => $subSubInfo ) {        
                    $day = str_pad($day, 2, '0', STR_PAD_LEFT);
                    $month = str_pad($month, 2, '0', STR_PAD_LEFT);
                    $from = $subSubInfo['from'];
                    $to = $subSubInfo['to'];

                    $isBookable = ( $subSubInfo['rule'] === true );
                    $bStart = strtotime("{$year}-{$month}-{$day} {$from}");
                    $bEnd = strtotime("{$year}-{$month}-{$day} {$to}");

                    if ( $isBookable ) {
                        $this->addDateRanges($bStart, $bEnd);
                    }
                    else {
                        // when is NOT bookable, the range interval needs to be excluded
                        $this->addExcludeRanges($bStart, $bEnd);
                    }
                }
            }
        }
    }

    /**
     * Build the event row that will be sent to frontend and popuplate the Calendar
     * 
     * @return array
     */
    private function buildEventRow($product, $bookProd, $ranges, $position) {
        list($start, $end) = $ranges;
        $restrictedDays = $this->cached($bookProd, 'restricted_days', function() use ($bookProd) {
            return $bookProd->has_restricted_days() ? $bookProd->get_restricted_days() : array();
        });

        if ( !empty($restrictedDays) && !in_array(gmdate('w', $start), $restrictedDays) ) {
            return array();
        }

        $availables = $this->getEventAvailability($product, $bookProd, $start, $end);
        // "When item not bookable: Hide item from calendar" — the slot was built anyway, as bookable
        if ( $availables === array() ) {
            return array();
        }
        $availError = $this->eventAvailError;
        $args = array('wbc_cal_start' => $start, 'wbc_cal_end' => $end);
        $permalink = $this->cached($bookProd, 'permalink', function() use ($product) {
            return get_permalink($product);
        });
        $url = add_query_arg($args, $permalink);
        $color = empty($availError) ? $this->getAvailableColor($bookProd, $position) : wbc_unavailable_color($bookProd);

        $eventTitle = $product->post_title;
        if ( !empty($availError) ) {
            $eventTitle .= ' (' . $availError . ')';
        }

        $event = array();
        $event['title'] = $eventTitle;
        $event['start'] = gmdate('Y-m-d H:i', $start);
        $event['end'] = gmdate('Y-m-d H:i', $end);
        $event['post_id'] = $product->ID;
        $event['color'] = $color;
        $event['availables'] = $availables;
        $event['type'] = $bookProd->get_type();

        if ( empty($availError) ) {
            $event['url'] = $url;
        }

        return apply_filters('wbc_event_row', $event, $product, $bookProd, $availables);
    }

    /**
     * Check if the item has at least 1 quantity available or any other error that not allow to book in the date
     * 
     * @return WP_Error|int Number of available items of the event, or WP_Error in case of not available
     */
    private function getEventAvailability($product, $bookProd, $start, $end) {
        static $whenUnavailable = null;
        static $alwaysFetchAvailables = null;

        if ( is_null($whenUnavailable) ) {
            $whenUnavailable = wbc_option('when_unavailable');
        }

        if ( is_null($alwaysFetchAvailables) ) {
            $alwaysFetchAvailables = apply_filters('wbc_always_get_availables', false);
        }

        $availables = null;
        $this->eventAvailError = null;

        if ( $whenUnavailable != 'show_normal' || $alwaysFetchAvailables ) {
            $availables = $this->slotAvailability($product, $bookProd, $start, $end);
            $isNotAvailable = ( $availables === false );

            if ( $isNotAvailable ) {
                // not include this range when the configuration tell to hide item when unavailable (hide_display)
                if ( $whenUnavailable == 'hide_display' ) {
                    return array();
                }

                // sets the error message when configuration tell to show item as readonly when unavailable (show_readonly)
                // $availError = $availables->get_error_message();
                $this->eventAvailError = __('BOOKED', 'woo-bookings-calendar');

                $availables = 0;
            }
        }

        return $availables;
    }

    /**
     * The spots left on a slot, or false when it cannot be booked. A product with resources
     * counts them all (1.2.0; the first resource alone was asked before): the resources with
     * a quantity of their own add up, and those without one share the product's quantity,
     * counted once.
     *
     * @return int|false
     */
    private function slotAvailability($product, $bookProd, $start, $end) {
        $resources = $this->cached($bookProd, 'resources', function() use ($bookProd) {
            $list = array();

            if ( $bookProd->has_resources() ) {
                foreach ( (array) $bookProd->get_resources() as $resource ) {
                    $id = is_object($resource) && method_exists($resource, 'get_id') ? $resource->get_id() : ( isset($resource->ID) ? $resource->ID : 0 );
                    if ( $id ) {
                        $list[] = ( $resource instanceof WC_Product_Booking_Resource ) ? $resource : new WC_Product_Booking_Resource($id);
                    }
                }
            }

            return $list;
        });

        if ( empty($resources) ) {
            return $this->resourceAvailability($bookProd, $start, $end, null);
        }

        $own = 0;
        $shared = false;
        $any = false;

        foreach ( $resources as $resource ) {
            $spots = $this->resourceAvailability($bookProd, $start, $end, $resource);
            if ( $spots === false ) {
                continue;
            }

            $any = true;
            if ( $resource->has_qty() ) {
                $own += $spots;
            }
            else {
                $shared = max((int) $shared, $spots);
            }
        }

        $total = $own + (int) $shared;

        return ( $any && $total > 0 ) ? $total : false;
    }

    /** The spots left on a slot for one resource (or the product as a whole: null), or false. */
    private function resourceAvailability($bookProd, $start, $end, $resource) {
        $availables = $bookProd->get_blocks_availability($start, $end, 1, $resource);
        $availables = apply_filters('wbc_loop_blocks_availability', $availables, $bookProd, $start, $end, $resource);

        if ( is_wp_error($availables) || $availables === false || $availables === 'false' ) {
            return false;
        }

        // the product's own bookings (a product with resources: their availability counts them)
        if ( !$resource ) {
            $currentBookings = $this->bookingsBetween($bookProd, $start + 60, $end - 60);

            if ( count($currentBookings) >= $bookProd->get_qty() ) {
                return false;
            }
        }

        // show unavailables correctly when adjacent buffering was defined
        if ( $bookProd->get_apply_adjacent_buffer() && $bookProd->get_buffer_period() > 0 ) {
            $period = $bookProd->get_buffer_period();
            $unit = $bookProd->get_duration_unit();
            $buffered = $bookProd->get_blocks_availability(strtotime("-{$period} {$unit}", $start + 60), strtotime("-{$period} {$unit}", $end - 60), 1, $resource);

            if ( is_wp_error($buffered) || $buffered === false || $buffered === 'false' ) {
                return false;
            }
            $availables = $buffered;
        }

        return is_numeric($availables) ? (int) $availables : $availables;
    }

    /** The first time the product can be booked (its minimum booking date from now). */
    private function minTime($bookProd) {
        return $this->cached($bookProd, 'min_time', function() use ($bookProd) {
            $min_date = $bookProd->get_min_date();
            return strtotime( "+{$min_date['value']} {$min_date['unit']}", current_time( 'timestamp' ) );
        });
    }

    /** The last time the product can be booked (its maximum booking date from now). */
    private function maxTime($bookProd) {
        return $this->cached($bookProd, 'max_time', function() use ($bookProd) {
            $max_date = $bookProd->get_max_date();
            return strtotime( "+{$max_date['value']} {$max_date['unit']}", current_time( 'timestamp' ) );
        });
    }

    /**
     * @return string Unix timestamp
     */
    private function getStartRange($bookProd, $time) {
        $unit = $bookProd->get_duration_unit();
        $timeFiltered = apply_filters('wbc_filter_start_range', $time, $unit, $bookProd);
        
        if ( $timeFiltered != $time ) {
            $time = $timeFiltered;
        }
        else {
            switch($unit) {
                case 'hour':
                    $time = strtotime(gmdate('Y-m-d H:i', $time));
                    break;
    
                case 'day':
                    $time = strtotime(gmdate('Y-m-d H:i', $time));
                    break;
    
                case 'month':
                    $time = strtotime(gmdate('Y-m-d 00:00', $time));
                    break;
            }
        }

 
        $min_time = $this->minTime($bookProd);

        if ( $time < $min_time ) {
            $time = $min_time;
        }

        return $time;
    }

    /**
     * @return string Unix timestamp
     */
    private function getEndRange($bookProd, $start, $isLastBlockDay = false) {
        $endFiltered = apply_filters('wbc_filter_end_range', $start, $bookProd);

        if ( $endFiltered != $start ) {
            $end = $endFiltered;
        }
        else {
            $duration = $bookProd->get_duration();
            $unit = $bookProd->get_duration_unit();
            $minDuration = $bookProd->get_min_duration();

            if ( $minDuration > 0 && !$isLastBlockDay ) {
                $duration = ( $duration * $minDuration );
            }

            $end = strtotime("+{$duration} {$unit}", $start);
        }

 
        $max_time = $this->maxTime($bookProd);

        if ( $end > $max_time ) {
            $end = $max_time;
        }

        return $end;
    }

    /**
     * The date ranges without the not-bookable ranges of the availability rules (Bookable =
     * No). Since 1.2.0 a range is cut wherever an exclusion overlaps it: one wholly inside an
     * exclusion is gone, one overlapping its start or its end is shortened, several
     * exclusions in a range all apply. Before, only an exclusion starting inside a range was
     * seen — a slot wholly excluded stayed bookable on the calendar.
     */
    private function applyExcludeRanges($dateRanges, $excludeRanges) {
        $newRanges = array();

        foreach ( $dateRanges as $dRange ) {
            $pieces = array($dRange);

            foreach ( $excludeRanges as $eRange ) {
                list($eStart, $eEnd) = $eRange;
                $next = array();

                foreach ( $pieces as $piece ) {
                    list($pStart, $pEnd) = $piece;

                    if ( $eEnd <= $pStart || $eStart >= $pEnd ) {
                        $next[] = $piece;   // no overlap
                        continue;
                    }
                    if ( $eStart > $pStart ) {
                        $next[] = array($pStart, $eStart);
                    }
                    if ( $eEnd < $pEnd ) {
                        $next[] = array($eEnd, $pEnd);
                    }
                }

                $pieces = $next;
            }

            foreach ( $pieces as $piece ) {
                if ( $piece[1] - $piece[0] >= MINUTE_IN_SECONDS ) {
                    $newRanges[] = $piece;
                }
            }
        }

        return $newRanges;
    }

    /**
     * In many use cases it desired to show the start and to time separately in calendar
     * When configured "Range type = Date range with time" rule
     * So this function define all start time and end time as same
     * 
     * @return array
     */
    private function separateDateRangeRule($rule) {
        $firstFrom = current(current(current($rule)));
        $firstFrom = $firstFrom['from'];

        $end1 = end($rule);
        $end2 = end($end1);
        $end3 = end($end2);
        $lastTo = $end3['to'];

        foreach ( $rule as $year => $info ) {
            foreach ( $info as $month => $subInfo ) {
                foreach ( $subInfo as $day => $subSubInfo ) {
                    if ( !$subSubInfo['rule'] ) {
                        continue;
                    }

                    $rule[$year][$month][$day]['from'] = $firstFrom;
                    $rule[$year][$month][$day]['to'] = $lastTo;
                }
            }
        }
        return $rule;
    }

    /**
     * @return string
     */
    function getAvailableColor($bookProd, $position) {
        $color = apply_filters('wbc_color_available', $bookProd);

        if ( is_string($color) ) {
            return $color;
        }

        if ( wbc_option('customize_colors') == 'yes' ) {
            return wbc_option('color_available');
        }

        /**
         * The colours of the available slots, one per product in the order they are
         * listed (the Nth product takes the Nth colour; past the list, blue). Not used
         * when a product has its own colour or the "Customize colors" setting is on.
         *
         * @since 1.0.42
         * @param string[] $colors   CSS colours.
         * @param WC_Product $bookProd The product.
         */
        $colors = (array) apply_filters('wbc_available_colors', array(
            'royalblue',
            'olive',
            'royalblue',
            'darkcyan',
            'green',
            'orange',
        ), $bookProd);

        if ( isset($colors[$position]) ) {
            return $colors[$position];
        }

        return 'blue';
    }
}
