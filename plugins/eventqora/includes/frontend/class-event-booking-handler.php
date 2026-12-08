<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Secure booking/reservation workflow.
 *
 * Supports one or many ticket types in a single booking.
 */
require_once __DIR__ . '/class-evqra-booking-idempotency.php';

class EVQRA_Event_Booking_Handler {
    public function __construct() {
        add_action('wp_ajax_evqra_process_booking', [$this, 'legacy_process_booking']);
        add_action('wp_ajax_nopriv_evqra_process_booking', [$this, 'legacy_process_booking']);
        add_action('wp_ajax_evqra_submit_booking', [$this, 'handle_booking_ajax']);
        add_action('wp_ajax_nopriv_evqra_submit_booking', [$this, 'handle_booking_ajax']);
        add_action('evqra_release_expired_reservations', [$this, 'release_expired_reservations']);
        add_filter('cron_schedules', [$this, 'add_cron_schedule']);
        add_action('init', [$this, 'schedule_reservation_cleanup'], 20);
    }

    /**
     * Schedule reservation cleanup after WordPress has initialized translations.
     *
     * @return void
     */
    public function schedule_reservation_cleanup() {
        if (!wp_next_scheduled('evqra_release_expired_reservations')) {
            wp_schedule_event(time() + 300, 'evqra_five_minutes', 'evqra_release_expired_reservations');
        }
    }

    public function add_cron_schedule($schedules) {
        if (!isset($schedules['evqra_five_minutes'])) {
            $schedules['evqra_five_minutes'] = ['interval'=>5 * MINUTE_IN_SECONDS,'display'=>did_action('init') ? __('Every 5 Minutes','eventqora') : 'Every 5 Minutes'];
        }
        return $schedules;
    }

    public function legacy_process_booking() {
        $raw = filter_input(INPUT_POST, 'form', FILTER_SANITIZE_SPECIAL_CHARS) ? wp_unslash(filter_input(INPUT_POST, 'form', FILTER_SANITIZE_SPECIAL_CHARS)) : '';
        parse_str($raw, $data);
        $request = [
            'form'          => $raw,
            'tickets'       => filter_input(INPUT_POST, 'tickets', FILTER_SANITIZE_SPECIAL_CHARS, FILTER_REQUIRE_ARRAY) ?: [],
            'ticket_key'    => filter_input(INPUT_POST, 'ticket_key', FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
            'ticket_name'   => filter_input(INPUT_POST, 'ticket_name', FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
            'quantity'      => filter_input(INPUT_POST, 'quantity', FILTER_SANITIZE_NUMBER_INT) ?: 1,
            'event_id'      => filter_input(INPUT_POST, 'event_id', FILTER_SANITIZE_NUMBER_INT) ?: 0,
            'name'          => filter_input(INPUT_POST, 'name', FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
            'email'         => filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL) ?: '',
            'occurrence_id' => filter_input(INPUT_POST, 'occurrence_id', FILTER_SANITIZE_NUMBER_INT) ?: 0,
            'coupon_code'   => filter_input(INPUT_POST, 'coupon_code', FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
            'attendees'     => filter_input(INPUT_POST, 'attendees', FILTER_SANITIZE_SPECIAL_CHARS, FILTER_REQUIRE_ARRAY) ?: [],
        ];
        $request = array_merge($request, is_array($data) ? $data : []);
        $this->handle_booking($request);
    }

    private function pending_payment_redirect($booking_id) {
        $payment_page_id = absint(get_option('evqra_payment_page_id'));
        $payment_url = $payment_page_id ? get_permalink($payment_page_id) : home_url('/payment-process/');
        return add_query_arg([
            'evqra_process_payment'=>'yes',
            'booking_id'=>absint($booking_id),
            'gateway'=>sanitize_key(get_post_meta($booking_id,'_evqra_payment_gateway',true) ?: EVQRA_Payment_Handler::first_ready_gateway('')),
            'evqra_payment_token'=>EVQRA_Core::payment_token($booking_id),
        ], $payment_url);
    }

    private function find_duplicate_pending_booking($event_id, $occurrence_id, $user_id, $email, $cart_hash) {
        $meta_query = [
            'relation'=>'AND',
            ['key'=>'_evqra_booking_status','value'=>'pending_payment','compare'=>'='],
            ['key'=>'_evqra_booking_event_id','value'=>absint($event_id),'compare'=>'=','type'=>'NUMERIC'],
            ['key'=>'_evqra_booking_occurrence_id','value'=>absint($occurrence_id),'compare'=>'=','type'=>'NUMERIC'],
            ['key'=>'_evqra_cart_hash','value'=>(string)$cart_hash,'compare'=>'='],
        ];
        $meta_query[] = $user_id
            ? ['key'=>'_evqra_booking_user_id','value'=>absint($user_id),'compare'=>'=','type'=>'NUMERIC']
            : ['key'=>'_evqra_booking_email','value'=>sanitize_email($email),'compare'=>'='];
        $bookings = get_posts([
            'post_type'=>'evqra_booking','post_status'=>'publish','posts_per_page'=>5,
            'orderby'=>'ID','order'=>'DESC','fields'=>'ids','meta_query'=>$meta_query,
        ]);
        foreach ($bookings as $booking_id) {
            if (class_exists('EVQRA_Ticket_Reservation') && EVQRA_Ticket_Reservation::has_active($booking_id)) {
                return absint($booking_id);
            }
        }
        return 0;
    }

    private function normalize_ticket_cart($event_id, array $request = []) {
        $raw = ($request['tickets'] ?? []);
        if (!$raw && !empty($request['ticket_key'] ?? '')) {
            $raw = [[
                'ticket_key'=>sanitize_key(wp_unslash($request['ticket_key'] ?? '')),
                'ticket_name'=>sanitize_text_field(wp_unslash($request['ticket_name'] ?? '')),
                'quantity'=>absint($request['quantity'] ?? 1),
            ]];
        }
        $merged = [];
        foreach (array_values($raw) as $ticket) {
            if (!is_array($ticket)) continue;
            $key = sanitize_key($ticket['ticket_key'] ?? '');
            $qty = absint($ticket['quantity'] ?? 0);
            if (!$key || $qty < 1) continue;
            if (!isset($merged[$key])) {
                $merged[$key] = ['ticket_key'=>$key,'ticket_name'=>sanitize_text_field($ticket['ticket_name'] ?? ''),'quantity'=>0];
            }
            $merged[$key]['quantity'] += min(100, $qty);
        }
        return array_values($merged);
    }

    private function resolve_inventory($event_id, $ticket, $occurrence_id = 0) {
        if ($occurrence_id && class_exists('EVQRA_Occurrence_Inventory')) {
            $occurrence = EVQRA_Occurrence_Engine::get($occurrence_id);
            if (!$occurrence || (int)$occurrence->event_id !== (int)$event_id || $occurrence->status === 'cancelled') return null;
            EVQRA_Occurrence_Inventory::ensure($event_id, $occurrence_id, $occurrence->effective_capacity);
            $key = sanitize_key($ticket['ticket_key'] ?? '');
            $name = sanitize_text_field($ticket['ticket_name'] ?? '');
            return $key ? EVQRA_Occurrence_Inventory::find($occurrence_id, $key) : EVQRA_Occurrence_Inventory::find($occurrence_id, '', $name);
        }
        $key = sanitize_key($ticket['ticket_key'] ?? '');
        $name = sanitize_text_field($ticket['ticket_name'] ?? '');
        $inventory = $key ? EVQRA_Ticket_Inventory::find_by_key($event_id, $key) : null;
        if (!$inventory && $name) $inventory = EVQRA_Ticket_Inventory::find($event_id, $name);
        if (!$inventory) {
            $raw = get_post_meta($event_id,'_evqra_ticket_data',true);
            $tickets = is_string($raw) ? json_decode($raw,true) : $raw;
            EVQRA_Ticket_Inventory::sync_event($event_id,is_array($tickets)?$tickets:[]);
            $inventory = $key ? EVQRA_Ticket_Inventory::find_by_key($event_id,$key) : EVQRA_Ticket_Inventory::find($event_id,$name);
        }
        return $inventory;
    }

    /**
     * AJAX adapter for the WordPress action hook.
     *
     * WordPress passes the hook's accepted value to action callbacks. The
     * booking handler itself expects an optional normalized request array,
     * so keep the hook boundary separate from that internal method contract.
     *
     * @return void
     */
    public function handle_booking_ajax() {
        $this->handle_booking();
    }

    public function handle_booking(array $request = []) {
        if (!$request) {
            $request = [
                'tickets'       => filter_input(INPUT_POST, 'tickets', FILTER_SANITIZE_SPECIAL_CHARS, FILTER_REQUIRE_ARRAY) ?: [],
                'ticket_key'    => filter_input(INPUT_POST, 'ticket_key', FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
                'ticket_name'   => filter_input(INPUT_POST, 'ticket_name', FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
                'quantity'      => filter_input(INPUT_POST, 'quantity', FILTER_SANITIZE_NUMBER_INT) ?: 1,
                'event_id'      => filter_input(INPUT_POST, 'event_id', FILTER_SANITIZE_NUMBER_INT) ?: 0,
                'name'          => filter_input(INPUT_POST, 'name', FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
                'email'         => filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL) ?: '',
                'occurrence_id' => filter_input(INPUT_POST, 'occurrence_id', FILTER_SANITIZE_NUMBER_INT) ?: 0,
                'coupon_code'   => filter_input(INPUT_POST, 'coupon_code', FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
                'attendees'     => filter_input(INPUT_POST, 'attendees', FILTER_SANITIZE_SPECIAL_CHARS, FILTER_REQUIRE_ARRAY) ?: [],
            ];
        }
        check_ajax_referer('evqra_booking_nonce', 'nonce');
        $event_id = absint($request['event_id'] ?? 0);
        $name = sanitize_text_field(wp_unslash($request['name'] ?? ''));
        $email = sanitize_email(wp_unslash($request['email'] ?? ''));
        $user_id = get_current_user_id();
        $occurrence_id = absint($request['occurrence_id'] ?? 0);

        if (!$event_id || !in_array(get_post_type($event_id), ['evqra_event', 'evqra_event'], true) || get_post_status($event_id)!=='publish') {
            wp_send_json_error(['message'=>__('Invalid event.','eventqora')],400);
        }
        if (!$name || !is_email($email)) {
            wp_send_json_error(['message'=>__('Please provide a valid name and email.','eventqora')],400);
        }
        if (!class_exists('EVQRA_Booking_Item_Manager')) {
            wp_send_json_error(['message'=>__('Mixed ticket checkout is not available until the booking schema is installed.','eventqora')],503);
        }

        $tickets = $this->normalize_ticket_cart($event_id, $request);
        if (!$tickets) {
            wp_send_json_error(['message'=>__('Please select at least one ticket.','eventqora')],422);
        }

        $resolved = [];
        $total_quantity = 0;
        $total = 0.0;
        foreach ($tickets as $index => $ticket) {
            $inventory = $this->resolve_inventory($event_id, $ticket, $occurrence_id);
            if (!$inventory) {
// translators: Placeholder values in this message are generated event-management data.
                wp_send_json_error(['message'=>sprintf(__('Ticket type "%s" could not be found.','eventqora'), $ticket['ticket_name'] ?: $ticket['ticket_key'])],404);
            }
            $quantity = absint($ticket['quantity']);
            $limits = apply_filters('evqra_ticket_quantity_limits', ['min'=>(int)$inventory->min_qty,'max'=>(int)$inventory->max_qty], $inventory, ['event_id'=>$event_id,'occurrence_id'=>$occurrence_id]);
            $min_qty = max(1,(int)($limits['min'] ?? $inventory->min_qty));
            $max_qty = max($min_qty,(int)($limits['max'] ?? $inventory->max_qty));
            if ($quantity < $min_qty || $quantity > $max_qty) {
// translators: Placeholder values in this message are generated event-management data.
                wp_send_json_error(['message'=>sprintf(__('%1$s: choose between %2$d and %3$d tickets.','eventqora'),$inventory->ticket_name,$min_qty,$max_qty)],422);
            }
            if ((int)$inventory->available < $quantity) {
// translators: Placeholder values in this message are generated event-management data.
                wp_send_json_error(['message'=>sprintf(__('%s does not have enough tickets available.','eventqora'),$inventory->ticket_name)],409);
            }
            $now = current_time('timestamp');
            if ($inventory->sales_start && strtotime($inventory->sales_start)>$now) {
// translators: Placeholder values in this message are generated event-management data.
                wp_send_json_error(['message'=>sprintf(__('%s sales have not opened yet.','eventqora'),$inventory->ticket_name)],409);
            }
            if ($inventory->sales_end && strtotime($inventory->sales_end)<$now) {
// translators: Placeholder values in this message are generated event-management data.
                wp_send_json_error(['message'=>sprintf(__('%s sales have closed.','eventqora'),$inventory->ticket_name)],409);
            }
            $unit_price = (float) apply_filters('evqra_ticket_price', (float)$inventory->price, $inventory, 0, ['event_id'=>$event_id,'occurrence_id'=>$occurrence_id,'quantity'=>$quantity,'ticket_quantities'=>array_reduce($resolved,static function($carry,$item){$carry[sanitize_key($item['ticket_key'])]=(int)$item['quantity'];return $carry;},[]) ]);
            $subtotal = round($unit_price * $quantity,2);
            $resolved[] = [
                'inventory'=>$inventory,
                'ticket_key'=>sanitize_key($inventory->ticket_key),
                'ticket_name'=>sanitize_text_field($inventory->ticket_name),
                'quantity'=>$quantity,
                'unit_price'=>$unit_price,
                'subtotal'=>$subtotal,
                'index'=>$index,
            ];
            $total_quantity += $quantity;
            $total += $subtotal;
        }

        $ticket_keys = array_map(static function($item){ return sanitize_key($item['ticket_key']); }, $resolved);
        $subtotal_before_discounts = $total;
        $submitted_coupon = sanitize_text_field(wp_unslash($request['coupon_code'] ?? ''));
        $total = (float) apply_filters('evqra_booking_total_before_payment', $total, 0, $submitted_coupon, ['event_id'=>$event_id,'occurrence_id'=>$occurrence_id,'ticket_keys'=>$ticket_keys,'ticket_quantities'=>array_reduce($resolved,static function($carry,$item){$carry[sanitize_key($item['ticket_key'])]=(int)$item['quantity'];return $carry;},[]),'user_id'=>$user_id]);

        $raw_attendees = ($request['attendees'] ?? []);
        if (count($raw_attendees) !== $total_quantity) {
            wp_send_json_error(['message'=>__('Please provide attendee details for every ticket.','eventqora')],422);
        }
        $attendees = [];
        $attendee_counts = array_fill(0, count($resolved), 0);
        foreach (array_values($raw_attendees) as $index=>$attendee) {
// translators: Placeholder values in this message are generated event-management data.
            if (!is_array($attendee)) wp_send_json_error(['message'=>sprintf(__('Attendee %d is invalid.','eventqora'),$index+1)],422);
            $attendee_name=sanitize_text_field($attendee['name']??'');
            $attendee_email=sanitize_email($attendee['email']??'');
            $attendee_phone=sanitize_text_field($attendee['phone']??'');
            $ticket_index=isset($attendee['ticket_index']) ? absint($attendee['ticket_index']) : 0;
            if (!$attendee_name || !is_email($attendee_email) || !isset($resolved[$ticket_index])) {
// translators: Placeholder values in this message are generated event-management data.
                wp_send_json_error(['message'=>sprintf(__('Please provide valid details for attendee %d.','eventqora'),$index+1)],422);
            }
            $attendee_counts[$ticket_index]++;
            $attendees[]=['name'=>$attendee_name,'email'=>$attendee_email,'phone'=>$attendee_phone,'ticket_index'=>$ticket_index];
        }
        foreach ($resolved as $ticket_index => $ticket_line) {
            if ($attendee_counts[$ticket_index] !== (int) $ticket_line['quantity']) {
                wp_send_json_error([
                    'message' => sprintf(
// translators: Placeholder values in this message are generated event-management data.
                        __('Please provide exactly %1$d attendee details for %2$s.','eventqora'),
                        (int) $ticket_line['quantity'],
                        $ticket_line['ticket_name']
                    )
                ],422);
            }
        }

        $cart_context = array_map(function($item){ return [$item['ticket_key'],(int)$item['quantity']]; },$resolved);
        $cart_hash = hash('sha256',wp_json_encode(['event_id'=>$event_id,'occurrence_id'=>$occurrence_id,'tickets'=>$cart_context,'attendees'=>$attendees]));
        EVQRA_Booking_Idempotency::begin([
            'event_id'=>$event_id,'name'=>$name,'email'=>$email,'ticket'=>'mixed','ticket_key'=>'mixed',
            'quantity'=>$total_quantity,'user_id'=>$user_id,'attendee_hash'=>$cart_hash
        ]);

        if (class_exists('EVQRA_Ticket_Reservation')) EVQRA_Ticket_Reservation::expire_due(50);

        $currency = strtoupper(sanitize_text_field(get_option('evqra_currency','USD')));
        $payment_gateway = class_exists('EVQRA_Payment_Handler') ? EVQRA_Payment_Handler::first_ready_gateway(apply_filters('evqra_default_payment_gateway', 'paypal', $event_id, $total)) : '';
        if ($total > 0 && !$payment_gateway) {
            EVQRA_Booking_Idempotency::abort();
            wp_send_json_error(['code'=>'payment_not_configured','message'=>__('Online payment is currently unavailable. Please ask the site administrator to enable and configure a payment gateway before booking a paid ticket.','eventqora'),'admin_settings_url'=>current_user_can('manage_options')?admin_url('edit.php?post_type=evqra_event&page=eventqora-settings&tab=payments'):''],503);
        }

        if ($total > 0) {
            $duplicate = $this->find_duplicate_pending_booking($event_id,$occurrence_id,$user_id,$email,$cart_hash);
            if ($duplicate) {
                EVQRA_Booking_Idempotency::abort();
                wp_send_json_success(['message'=>__('You already have an active booking for these tickets. Continue payment for that booking.','eventqora'),'redirect'=>$this->pending_payment_redirect($duplicate),'booking_id'=>$duplicate,'duplicate'=>true]);
            }
        }

        $booking_status=$total>0?'pending_payment':'confirmed';
        $payment_status=$total>0?'pending':'paid';
        $expires=gmdate('Y-m-d H:i:s',time()+15*MINUTE_IN_SECONDS);
        $first=$resolved[0];
        $booking_id=wp_insert_post([
            'post_type'=>'evqra_booking',
            'post_title'=>sprintf('%s - %s',$name,$first['ticket_name']),
            'post_status'=>'publish',
            'post_author'=>$user_id?:0
        ],true);
        if (is_wp_error($booking_id)) {
            EVQRA_Booking_Idempotency::abort();
            wp_send_json_error(['message'=>__('Unable to create the booking. Please try again.','eventqora')],500);
        }

        EVQRA_Booking_Idempotency::record($booking_id);
        // Core must establish the canonical lifecycle before firing booking-created
        // compatibility hooks. Extensions may listen to evqra_booking_created and
        // inspect/update the booking status, so firing the hook before the state
        // machine has initialized the status can make the initial transition
        // race with a second status writer.
        update_post_meta($booking_id,'_evqra_booking_name',$name);
        update_post_meta($booking_id,'_evqra_booking_email',$email);
        update_post_meta($booking_id,'_evqra_booking_ticket',$first['ticket_name']);
        update_post_meta($booking_id,'_evqra_booking_ticket_title',count($resolved)>1 ? $first['ticket_name'].' + '.(count($resolved)-1).' more' : $first['ticket_name']);
        update_post_meta($booking_id,'_evqra_booking_ticket_key',$first['ticket_key']);
        update_post_meta($booking_id,'_evqra_booking_inventory_id',(int)$first['inventory']->id);
        update_post_meta($booking_id,'_evqra_booking_quantity',$total_quantity);
        update_post_meta($booking_id,'_evqra_booking_event_id',$event_id);
        update_post_meta($booking_id,'_evqra_booking_occurrence_id',$occurrence_id);
        update_post_meta($booking_id,'_evqra_booking_user_id',$user_id);
        update_post_meta($booking_id,'_evqra_booking_created_at',current_time('mysql'));
        update_post_meta($booking_id,'_evqra_subtotal_before_discounts',round($subtotal_before_discounts,2));
        update_post_meta($booking_id,'_evqra_total_price',round($total,2));
        if ($submitted_coupon) update_post_meta($booking_id,'_evqra_pro_coupon',sanitize_key($submitted_coupon));
        update_post_meta($booking_id,'_evqra_currency',$currency);
        // Let the canonical state machine create the initial booking state. Do not
        // pre-seed _evqra_booking_status here, otherwise the lifecycle transition
        // becomes a second writer racing the state service.
        update_post_meta($booking_id,'_evqra_payment_status',$payment_status);
        update_post_meta($booking_id,'_evqra_payment_gateway',$payment_gateway);
        update_post_meta($booking_id,'_evqra_reservation_expires_at',$expires);
        update_post_meta($booking_id,'_evqra_cart_hash',$cart_hash);
        update_post_meta($booking_id,'_evqra_booking_item_count',count($resolved));

        // Refresh the newly-created booking before the lifecycle service reads
        // its type/status. This prevents stale object-cache state from making
        // the initial transition appear invalid on long-lived WordPress requests.
        clean_post_cache($booking_id);

        // Initialize the booking lifecycle before taking the inventory hold.
        // The state machine is the single authority for _evqra_booking_status.
        $transition = EVQRA_Booking_State_Machine::transition(
            $booking_id,
            $booking_status === 'pending_payment' ? EVQRA_Booking_State_Machine::PENDING_PAYMENT : EVQRA_Booking_State_Machine::PENDING,
            ['source' => 'booking_checkout']
        );
        if (is_wp_error($transition)) {
            EVQRA_Booking_Idempotency::abort();
            $message = $transition->get_error_message();
            if (defined('WP_DEBUG') && WP_DEBUG && $message) {
                EVQRA_Core::debug_log( 'EventQora booking lifecycle transition failed [' . $transition->get_error_code() . ']: ' . $message);
            }
            wp_delete_post($booking_id, true);
            $error_response = ['message'=>__('Unable to initialize the booking lifecycle. Please try again.','eventqora')];
            if (defined('WP_DEBUG') && WP_DEBUG) {
                $error_response['code'] = sanitize_key($transition->get_error_code());
            }
            wp_send_json_error($error_response,500);
        }

        // The lifecycle is now initialized. Fire the legacy compatibility hook
        // only after Core has established _evqra_booking_status.
        do_action('evqra_booking_created',$booking_id,$event_id,$subtotal_before_discounts,$ticket_keys,$submitted_coupon);
        if (class_exists('EVQRA_Event_Bus')) {
            EVQRA_Event_Bus::dispatch_after_commit(
                'booking.created',
                ['booking_id'=>$booking_id,'event_id'=>$event_id,'subtotal'=>$subtotal_before_discounts,'ticket_keys'=>$ticket_keys],
                'core',
                [],
                'booking',
                $booking_id,
                1
            );
        }

        // Reserve every selected ticket line atomically after the booking ID
        // exists. Inventory and reservation rows are committed together.
        $reservation_lines = array_map(static function ($item) use ($occurrence_id) {
            return [
                'inventory_id' => (int) $item['inventory']->id,
                'inventory_scope' => $occurrence_id ? 'occurrence' : 'event',
                'quantity' => (int) $item['quantity'],
            ];
        }, $resolved);
        if (!class_exists('EVQRA_Ticket_Reservation') || !EVQRA_Ticket_Reservation::reserve_all($booking_id, $reservation_lines, $expires)) {
            wp_delete_post($booking_id, true);
            EVQRA_Booking_Idempotency::abort();
            wp_send_json_error(['message'=>__('Unable to hold all selected ticket types. Please try again.','eventqora')],409);
        }

        $item_ids=[];
        foreach($resolved as $item) {
            $item_id=EVQRA_Booking_Item_Manager::create($booking_id,$event_id,(int)$item['inventory']->id,$item['ticket_key'],$item['ticket_name'],$item['unit_price'],$item['quantity']);
            if (!$item_id) {
                if (class_exists('EVQRA_Ticket_Reservation')) EVQRA_Ticket_Reservation::release_all($booking_id);
                EVQRA_Booking_Item_Manager::delete_by_booking($booking_id);
                wp_delete_post($booking_id,true);
                EVQRA_Booking_Idempotency::abort();
                wp_send_json_error(['message'=>__('Unable to save the selected ticket types. Please try again.','eventqora')],500);
            }
            $item_ids[$item['index']]=$item_id;
        }

        $mixed_attendees=[];
        foreach($attendees as $attendee) {
            $mixed_attendees[]=[
                'booking_item_id'=>(int)($item_ids[$attendee['ticket_index']]??0),
                'ticket_key'=>$resolved[$attendee['ticket_index']]['ticket_key'],
                'ticket_name'=>$resolved[$attendee['ticket_index']]['ticket_name'],
                'name'=>$attendee['name'],'email'=>$attendee['email'],'phone'=>$attendee['phone']
            ];
        }
        if (!class_exists('EVQRA_Attendee_Manager')) {
            if (class_exists('EVQRA_Ticket_Reservation')) EVQRA_Ticket_Reservation::release_all($booking_id);
            EVQRA_Booking_Item_Manager::delete_by_booking($booking_id); wp_delete_post($booking_id,true); EVQRA_Booking_Idempotency::abort();
            wp_send_json_error(['message'=>__('Unable to save attendee details. Please try again.','eventqora')],500);
        }
        $saved_attendees=EVQRA_Attendee_Manager::save_mixed_booking_attendees($booking_id,$mixed_attendees,$event_id);
        if (count($saved_attendees)!==$total_quantity) {
            if (class_exists('EVQRA_Ticket_Reservation')) EVQRA_Ticket_Reservation::release_all($booking_id);
            if (class_exists('EVQRA_Ticket_Reservation')) EVQRA_Ticket_Reservation::release_all($booking_id);
            EVQRA_Attendee_Manager::delete_by_booking($booking_id); EVQRA_Booking_Item_Manager::delete_by_booking($booking_id); wp_delete_post($booking_id,true); EVQRA_Booking_Idempotency::abort();
            wp_send_json_error(['message'=>__('Unable to save attendee details. Please try again.','eventqora')],500);
        }

        if ($total<=0) {
            $confirmed=class_exists('EVQRA_Ticket_Reservation') ? EVQRA_Ticket_Reservation::confirm_all($booking_id) : false;
            if (class_exists('EVQRA_Ticket_Reservation') && $confirmed===false) {
                EVQRA_Booking_State_Machine::transition($booking_id, EVQRA_Booking_State_Machine::PAYMENT_REVIEW, ['source' => 'free_booking_confirmation']);
                update_post_meta($booking_id,'_evqra_payment_status','payment_review');
                wp_send_json_error(['message'=>__('Tickets were reserved but could not be confirmed automatically. Please contact the administrator.','eventqora')],500);
            }
            delete_post_meta($booking_id,'_evqra_reservation_expires_at');
            $confirmed_transition = EVQRA_Booking_State_Machine::transition($booking_id, EVQRA_Booking_State_Machine::CONFIRMED, ['source' => 'free_booking_confirmation']);
            if (is_wp_error($confirmed_transition)) {
                EVQRA_Booking_State_Machine::transition($booking_id, EVQRA_Booking_State_Machine::PAYMENT_REVIEW, ['source' => 'free_booking_confirmation']);
                update_post_meta($booking_id,'_evqra_payment_status','payment_review');
                wp_send_json_error(['message'=>__('Tickets were confirmed but the booking lifecycle could not be finalized automatically. Please contact the administrator.','eventqora')],500);
            }
            do_action('evqra_booking_confirmed',$booking_id,$event_id);
            wp_send_json_success(['message'=>__('Booking confirmed.','eventqora'),'redirect'=>$user_id?add_query_arg(['payment'=>'free','booking_id'=>$booking_id],home_url('/my-bookings/')):add_query_arg('booking_success',1,get_permalink($event_id))]);
        }

        do_action('evqra_booking_pending',$booking_id,$event_id);
        wp_send_json_success(['message'=>__('Tickets reserved. Complete payment within 15 minutes.','eventqora'),'redirect'=>$this->pending_payment_redirect($booking_id),'booking_id'=>$booking_id]);
    }

    public function release_expired_reservations() {
        if (class_exists('EVQRA_Ticket_Reservation')) {
            EVQRA_Ticket_Reservation::expire_due(100);
        }
        $bookings=get_posts([
            'post_type'=>'evqra_booking','post_status'=>'publish','posts_per_page'=>100,
            'meta_query'=>[['key'=>'_evqra_reservation_expires_at','value'=>gmdate('Y-m-d H:i:s'),'compare'=>'<','type'=>'DATETIME']]
        ]);
        foreach($bookings as $booking) {
            if(get_post_meta($booking->ID,'_evqra_booking_status',true)!=='pending_payment') continue;
            if (class_exists('EVQRA_Ticket_Reservation') && EVQRA_Ticket_Reservation::has_active($booking->ID)) continue;
            $inventory_id=absint(get_post_meta($booking->ID,'_evqra_booking_inventory_id',true));
            $quantity=absint(get_post_meta($booking->ID,'_evqra_booking_quantity',true));
            if($inventory_id && $quantity) EVQRA_Ticket_Inventory::release($inventory_id,$quantity);
            EVQRA_Booking_State_Machine::transition($booking->ID, EVQRA_Booking_State_Machine::EXPIRED, ['source' => 'reservation_expiry']);
            update_post_meta($booking->ID,'_evqra_payment_status','expired');
            delete_post_meta($booking->ID,'_evqra_reservation_expires_at');
        }
    }
}
new EVQRA_Event_Booking_Handler();
