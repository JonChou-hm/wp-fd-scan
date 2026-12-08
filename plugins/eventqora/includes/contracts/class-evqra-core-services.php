<?php

/**
 * Stable Core service boundaries consumed by EventQora Pro and third-party extensions.
 */
if (!defined('ABSPATH')) { exit; }

interface EVQRA_Occurrence_Service_Contract {
    public function query($args = []);
    public function upcoming($limit = 10);
    public function sync_event_range($event_id, DateTimeInterface $range_start, DateTimeInterface $range_end);
}
interface EVQRA_Ticket_Service_Contract {
    public function find_by_key($event_id, $ticket_key, $include_inactive = false);
    public function find($event_id, $ticket_name, $include_inactive = false);
    public function all_for_event($event_id, $include_inactive = false);
    public function sync_event($event_id, $tickets);
}
interface EVQRA_Reservation_Service_Contract {
    public function reserve_all($booking_id, $lines, $expires_at);
    public function find_active_all($booking_id);
    public function extend_all($booking_id, $seconds = 900);
    public function confirm_all($booking_id);
    public function release_all($booking_id, $status = 'cancelled');
    public function expire_due($limit = 100);
}
interface EVQRA_Booking_Service_Contract {
    public function get($booking_id);
    public function transition($booking_id, $status, array $context = []);
    public function confirm($booking_id, array $context = []);
    public function cancel($booking_id, array $context = []);
    public function expire($booking_id, array $context = []);
    public function items($booking_id);
    public function attendees($booking_id);
}
interface EVQRA_Booking_Item_Service_Contract {
    public function get($item_id);
    public function get_by_booking($booking_id);
    public function total($booking_id);
}
interface EVQRA_Attendee_Service_Contract {
    public function create(array $data);
    public function get($attendee_id);
    public function update($attendee_id, array $data);
    public function search(array $args = []);
    public function check_in($attendee_id, $user_id = 0);
    public function revert_check_in($attendee_id);
}
interface EVQRA_Payment_Service_Contract {
    public function gateways();
    public function create($booking_id, $gateway_id, array $context = []);
    public function authorize($payment_id, array $context = []);
    public function capture($payment_id, array $context = []);
    public function cancel($payment_id, array $context = []);
    public function refund($payment_id, $amount = null, array $context = []);


    public function verify($payment_id, array $context = []);
    public function transaction($transaction_id);
    public function transactions($booking_id, $args = []);
    public function handle_webhook($gateway_id, $payload, array $context = []);
}
interface EVQRA_Report_Query_Contract {
    public function bookings(array $args = []);
    public function booking_items(array $args = []);
    public function payments(array $args = []);
    public function refunds(array $args = []);
    public function attendees(array $args = []);
    public function attendance(array $args = []);
    public function ticket_sales(array $args = []);
    public function occurrences(array $args = []);
}

final class EVQRA_Occurrence_Service implements EVQRA_Occurrence_Service_Contract {
    public function query($args = []) { return EVQRA_Occurrence_Engine::query($args); }
    public function upcoming($limit = 10) { return EVQRA_Occurrence_Engine::upcoming($limit); }
    public function sync_event_range($event_id, DateTimeInterface $range_start, DateTimeInterface $range_end) { return EVQRA_Occurrence_Engine::sync_event_range($event_id, $range_start, $range_end); }
}
final class EVQRA_Ticket_Service implements EVQRA_Ticket_Service_Contract {
    public function find_by_key($event_id, $ticket_key, $include_inactive = false) { return EVQRA_Ticket_Inventory::find_by_key($event_id, $ticket_key, $include_inactive); }
    public function find($event_id, $ticket_name, $include_inactive = false) { return EVQRA_Ticket_Inventory::find($event_id, $ticket_name, $include_inactive); }
    public function all_for_event($event_id, $include_inactive = false) { return EVQRA_Ticket_Inventory::all_for_event($event_id, $include_inactive); }
    public function sync_event($event_id, $tickets) { return EVQRA_Ticket_Inventory::sync_event($event_id, $tickets); }
}
final class EVQRA_Reservation_Service implements EVQRA_Reservation_Service_Contract {
    public function reserve_all($booking_id, $lines, $expires_at) { return EVQRA_Ticket_Reservation::reserve_all($booking_id, $lines, $expires_at); }
    public function find_active_all($booking_id) { return EVQRA_Ticket_Reservation::find_active_all($booking_id); }
    public function extend_all($booking_id, $seconds = 900) { return EVQRA_Ticket_Reservation::extend_all($booking_id, $seconds); }
    public function confirm_all($booking_id) { return EVQRA_Ticket_Reservation::confirm_all($booking_id); }
    public function release_all($booking_id, $status = 'cancelled') { return EVQRA_Ticket_Reservation::release_all($booking_id, $status); }
    public function expire_due($limit = 100) { return EVQRA_Ticket_Reservation::expire_due($limit); }
}
final class EVQRA_Booking_Service implements EVQRA_Booking_Service_Contract {
    public function get($booking_id) {
        $booking_id=absint($booking_id);
        if (!$booking_id || get_post_type($booking_id)!=='evqra_booking') return new WP_Error('not_found',__('Booking not found.','eventqora'),['status'=>404]);
        return get_post($booking_id);
    }
    public function transition($booking_id,$status,array $context=[]) { return EVQRA_Booking_State_Machine::transition($booking_id,$status,$context); }
    public function confirm($booking_id,array $context=[]) { return $this->transition($booking_id,EVQRA_Booking_State_Machine::CONFIRMED,$context); }
    public function cancel($booking_id,array $context=[]) { return $this->transition($booking_id,EVQRA_Booking_State_Machine::CANCELLED,$context); }
    public function expire($booking_id,array $context=[]) { return $this->transition($booking_id,EVQRA_Booking_State_Machine::EXPIRED,$context); }
    public function items($booking_id) { return EVQRA_Booking_Item_Manager::get_by_booking(absint($booking_id)); }
    public function attendees($booking_id) { return EVQRA_Attendee_Manager::get_by_booking(absint($booking_id)); }
    public function can_transition($from, $to) { return EVQRA_Booking_State_Machine::can_transition($from, $to); }
    public function statuses() { return EVQRA_Booking_State_Machine::statuses(); }
}
final class EVQRA_Booking_Item_Service implements EVQRA_Booking_Item_Service_Contract {
    public function get($item_id) {
        global $wpdb;
        $item_id = absint($item_id);
        if (!$item_id || !EVQRA_Booking_Item_Manager::verify_schema()) return null;
        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE id=%d LIMIT 1',
            EVQRA_Booking_Item_Manager::table(),
            $item_id
        ));
    }
    public function get_by_booking($booking_id) { return EVQRA_Booking_Item_Manager::get_by_booking(absint($booking_id)); }
    public function total($booking_id) { return EVQRA_Booking_Item_Manager::total(absint($booking_id)); }
}
final class EVQRA_Attendee_Service implements EVQRA_Attendee_Service_Contract {
    public function create(array $data) {
        $booking_id=absint($data['booking_id']??0);
        if (!$booking_id) return new WP_Error('invalid_booking',__('A booking is required.','eventqora'));
        $ids=EVQRA_Attendee_Manager::save_mixed_booking_attendees($booking_id,[$data],absint($data['event_id']??0));
        return $ids ? EVQRA_Attendee_Manager::get($ids[0]) : new WP_Error('attendee_create_failed',__('Unable to create attendee.','eventqora'));
    }
    public function get($attendee_id) { return EVQRA_Attendee_Manager::get(absint($attendee_id)); }
    public function update($attendee_id,array $data) {
        $attendee=EVQRA_Attendee_Manager::get(absint($attendee_id));
        if (!$attendee) return new WP_Error('not_found',__('Attendee not found.','eventqora'),['status'=>404]);
        $clean=[
            'name'=>sanitize_text_field($data['name']??$attendee->name),
            'email'=>sanitize_email($data['email']??$attendee->email),
            'phone'=>sanitize_text_field($data['phone']??$attendee->phone),
            'booking_item_id'=>absint($data['booking_item_id']??$attendee->booking_item_id),
            'ticket_key'=>sanitize_key($data['ticket_key']??$attendee->ticket_key),
            'ticket_name'=>sanitize_text_field($data['ticket_name']??$attendee->ticket_name),
            'updated_at'=>current_time('mysql',true),
        ];
        if (!is_email($clean['email'])) return new WP_Error('validation_failed',__('A valid attendee email is required.','eventqora'),['status'=>400]);
        global $wpdb;

        $ok=$wpdb->update(EVQRA_Attendee_Manager::table(),$clean,['id'=>(int)$attendee->id],['%s','%s','%s','%d','%s','%s','%s'],['%d']);
        return $ok===false ? new WP_Error('attendee_update_failed',__('Unable to update attendee.','eventqora')) : EVQRA_Attendee_Manager::get($attendee_id);
    }
    public function search(array $args=[]) {
        global $wpdb;
        if (!EVQRA_Attendee_Manager::verify_schema()) return [];
        $booking_id=absint($args['booking_id']??0);
        $event_id=absint($args['event_id']??0);
        $email=!empty($args['email'])?sanitize_email($args['email']):'';
        $checked_in=isset($args['checked_in']) ? ($args['checked_in'] ? 1 : 2) : 0;
        $limit=max(1,min(500,absint($args['limit']??100)));
        $rows=$wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE (%d=0 OR booking_id=%d) AND (%d=0 OR event_id=%d) AND (%s=\'\' OR email=%s) AND (%d=0 OR (%d=1 AND checked_in_at IS NOT NULL) OR (%d=2 AND checked_in_at IS NULL)) ORDER BY id DESC LIMIT %d',
            EVQRA_Attendee_Manager::table(),
            $booking_id,$booking_id,
            $event_id,$event_id,
            $email,$email,
            $checked_in,$checked_in,$checked_in,
            $limit
        ));
        return $rows;
    }

    public function check_in($attendee_id,$user_id=0) { return EVQRA_Attendee_Manager::check_in(absint($attendee_id),absint($user_id)); }
    public function revert_check_in($attendee_id) { return EVQRA_Attendee_Manager::undo_check_in(absint($attendee_id)); }
}
final class EVQRA_Payment_Service implements EVQRA_Payment_Service_Contract {
    public function gateways() { return $this->registered_gateways(); }
    public function gateway_ids() { return array_keys($this->registered_gateways()); }
    public function ledger() { return 'EVQRA_Payment_Ledger'; }
    public function latest_payment($booking_id) { return EVQRA_Payment_Ledger::latest_successful_payment(absint($booking_id)); }

    private function registered_gateways() {
        $gateways = [];
        if (class_exists('EVQRA_Payment_Handler')) {
            foreach (EVQRA_Payment_Handler::gateway_ids() as $id) {
                $gateways[$id] = EVQRA_Payment_Handler::get_gateway($id);
            }
        }
        return apply_filters('evqra_payment_gateways', $gateways);
    }

    private function adapter($gateway_id) {
        $gateway_id = sanitize_key($gateway_id);
        $adapter = class_exists('EVQRA_Payment_Handler') ? EVQRA_Payment_Handler::gateway_adapter($gateway_id) : false;
        return $adapter ?: new WP_Error('gateway_not_found', __('Payment gateway not found.', 'eventqora'), ['status'=>404]);
    }

    private function booking($booking_id) {
        $booking_id = absint($booking_id);
        if (!$booking_id || get_post_type($booking_id) !== 'evqra_booking') {
            return new WP_Error('not_found', __('Booking not found.', 'eventqora'), ['status'=>404]);
        }
        return $booking_id;
    }

    private function valid_amount_currency($booking_id, $amount, $currency) {
        $expected_amount = round((float) get_post_meta($booking_id, '_evqra_total_price', true), 2);
        $expected_currency = strtoupper(sanitize_text_field(get_post_meta($booking_id, '_evqra_currency', true) ?: get_option('evqra_currency', 'USD')));
        $actual_currency = strtoupper(sanitize_text_field($currency));
        if ($amount === null || round((float)$amount, 2) !== $expected_amount || $actual_currency !== $expected_currency) {
            return new WP_Error('payment_amount_mismatch', __('The provider payment amount or currency does not match the booking.', 'eventqora'), ['status'=>409]);
        }
        return true;
    }

    public function create($booking_id, $gateway_id, array $context = []) {
        $booking_id = $this->booking($booking_id);
        if (is_wp_error($booking_id)) return $booking_id;
        $status = sanitize_key(get_post_meta($booking_id, '_evqra_booking_status', true));
        if (!in_array($status, [EVQRA_Booking_State_Machine::PENDING_PAYMENT, EVQRA_Booking_State_Machine::PAYMENT_REVIEW], true)) {
            return new WP_Error('invalid_state', __('This booking is not awaiting payment.', 'eventqora'), ['status'=>409]);
        }

        $adapter = $this->adapter($gateway_id);
        if (is_wp_error($adapter)) return $adapter;
        $idempotency = sanitize_text_field($context['idempotency_key'] ?? $context['request_id'] ?? '');
        if ($idempotency !== '') {
            $existing = EVQRA_Payment_Ledger::find_by_idempotency($idempotency);
            if ($existing) {
                if ((int)$existing->booking_id !== (int)$booking_id || (string)$existing->gateway !== sanitize_key($gateway_id) || (string)$existing->transaction_type !== 'payment') {
                    return new WP_Error('idempotency_conflict', __('The supplied payment idempotency key conflicts with an existing operation.', 'eventqora'), ['status'=>409]);
                }
                return ['transaction_id'=>(int)$existing->id,'provider_reference'=>(string)$existing->provider_reference,'status'=>(string)$existing->status,'amount'=>(float)$existing->amount,'currency'=>(string)$existing->currency,'idempotent_replay'=>true];
            }
        }
        $context['request_id'] = $idempotency ?: wp_generate_uuid4();
        $result = $adapter->create_payment($booking_id, $context);
        if (is_wp_error($result)) return $result;

        $provider_reference = is_array($result) ? sanitize_text_field($result['provider_reference'] ?? '') : sanitize_text_field((string)$result);
        if (!$provider_reference) return new WP_Error('provider_error', __('The payment provider did not return a payment reference.', 'eventqora'), ['status'=>502]);

        $amount = is_array($result) && isset($result['amount']) ? (float)$result['amount'] : (float)get_post_meta($booking_id, '_evqra_total_price', true);
        $currency = is_array($result) ? strtoupper(sanitize_text_field($result['currency'] ?? '')) : strtoupper(sanitize_text_field(get_post_meta($booking_id, '_evqra_currency', true) ?: get_option('evqra_currency','USD')));
        $valid = $this->valid_amount_currency($booking_id, $amount, $currency);
        if (is_wp_error($valid)) return $valid;

        $transaction_id = EVQRA_Payment_Ledger::record($booking_id, sanitize_key($gateway_id), 'payment', 'created', [
            'provider_reference'=>$provider_reference,
            'idempotency_key'=>$idempotency ?: null,
            'amount'=>$amount,
            'currency'=>$currency,
            'provider_payload'=>is_array($result)?($result['provider_payload']??null):null,
        ]);
        if (is_wp_error($transaction_id)) return $transaction_id;
        return ['transaction_id'=>(int)$transaction_id,'provider_reference'=>$provider_reference,'status'=>'created','amount'=>$amount,'currency'=>$currency];
    }

    public function authorize($payment_id, array $context = []) {
        return new WP_Error('unsupported_operation', __('Payment authorization is not exposed by the current Core provider contract.', 'eventqora'));
    }

    public function capture($payment_id, array $context = []) {
        $booking_id=$this->booking($payment_id);
        if (is_wp_error($booking_id)) return $booking_id;
        $gateway_id=sanitize_key($context['gateway_id']??'');
        $reference=sanitize_text_field($context['provider_reference']??'');
        if (!$gateway_id || !$reference) return new WP_Error('invalid_request',__('A gateway and provider reference are required for capture.','eventqora'),['status'=>400]);

        $idempotency=sanitize_text_field($context['idempotency_key']??$context['request_id']??'');
        if ($idempotency !== '') {
            $existing=EVQRA_Payment_Ledger::find_by_idempotency($idempotency);
            if ($existing) {
                if ((int)$existing->booking_id !== (int)$booking_id || (string)$existing->gateway !== $gateway_id || (string)$existing->transaction_type !== 'capture') {
                    return new WP_Error('idempotency_conflict',__('The supplied capture idempotency key conflicts with an existing operation.','eventqora'),['status'=>409]);
                }
                return ['transaction_id'=>(int)$existing->id,'provider_reference'=>(string)$existing->provider_reference,'status'=>(string)$existing->status,'amount'=>(float)$existing->amount,'currency'=>(string)$existing->currency,'idempotent_replay'=>true];
            }
        }

        $reservation_service=EVQRA_Core_Services::reservations();
        if (class_exists('EVQRA_Ticket_Reservation')) {
            EVQRA_Ticket_Reservation::expire_due(25);
            if (!EVQRA_Ticket_Reservation::has_active($booking_id)) {
                return new WP_Error('inventory_unavailable',__('This ticket reservation has expired. Start the booking again before paying.','eventqora'),['status'=>409]);
            }
            $reservation_service->extend_all($booking_id,15*MINUTE_IN_SECONDS);
        }

        $adapter=$this->adapter($gateway_id);
        if (is_wp_error($adapter)) return $adapter;
        $context['request_id']=$idempotency ?: wp_generate_uuid4();
        $result=$adapter->capture_payment($booking_id,$reference,$context);
        if (is_wp_error($result)) return $result;

        $amount=is_array($result)?(isset($result['amount'])?(float)$result['amount']:null):null;
        $currency=is_array($result)?strtoupper(sanitize_text_field($result['currency']??'')):'';
        $valid=$this->valid_amount_currency($booking_id,$amount,$currency);
        if(is_wp_error($valid)){
            EVQRA_Booking_State_Machine::transition($booking_id,EVQRA_Booking_State_Machine::PAYMENT_REVIEW,['source'=>'payment_amount_mismatch','gateway'=>$gateway_id]);
            update_post_meta($booking_id,'_evqra_payment_status','payment_review');
            return $valid;
        }

        // The provider capture has succeeded. Keep inventory confirmation,
        // payment ledger persistence, booking state, and payment metadata in
        // one DB transaction so a partial local failure cannot leave sold
        // inventory attached to a pending-payment booking.
        global $wpdb;

        if (false === $wpdb->query('START TRANSACTION')) {
            EVQRA_Booking_State_Machine::transition($booking_id,EVQRA_Booking_State_Machine::PAYMENT_REVIEW,['source'=>'payment_transaction_start_failed','gateway'=>$gateway_id]);
            update_post_meta($booking_id,'_evqra_payment_status','payment_received');
            return new WP_Error('transaction_failed',__('Payment was received, but the booking could not be finalized automatically.','eventqora'),['status'=>500]);
        }

        try {
            if ($idempotency !== '') {
                $existing=EVQRA_Payment_Ledger::find_by_idempotency($idempotency);
                if ($existing) {

                    $wpdb->query('ROLLBACK');
                    if ((int)$existing->booking_id !== (int)$booking_id || (string)$existing->gateway !== $gateway_id || (string)$existing->transaction_type !== 'capture') {
                        return new WP_Error('idempotency_conflict',__('The supplied capture idempotency key conflicts with an existing operation.','eventqora'),['status'=>409]);
                    }
                    return ['transaction_id'=>(int)$existing->id,'provider_reference'=>(string)$existing->provider_reference,'status'=>(string)$existing->status,'amount'=>(float)$existing->amount,'currency'=>(string)$existing->currency,'idempotent_replay'=>true];
                }
            }

            $confirmed=$reservation_service->confirm_all($booking_id);
            if($confirmed===false){

                $wpdb->query('ROLLBACK');
                EVQRA_Booking_State_Machine::transition($booking_id,EVQRA_Booking_State_Machine::PAYMENT_REVIEW,['source'=>'inventory_confirmation_failed','gateway'=>$gateway_id]);
                update_post_meta($booking_id,'_evqra_payment_status','payment_received');
                return new WP_Error('inventory_unavailable',__('Payment was received, but ticket confirmation requires administrator review.','eventqora'),['status'=>409]);
            }

            $transaction_id=EVQRA_Payment_Ledger::record($booking_id,$gateway_id,'capture','captured',[
                'provider_reference'=>is_array($result)?sanitize_text_field($result['provider_reference']??$reference):$reference,
                'idempotency_key'=>$idempotency?:null,
                'amount'=>$amount,'currency'=>$currency,
                'provider_payload'=>is_array($result)?($result['provider_payload']??null):null,
                'defer_event'=>true,
            ]);
            if(is_wp_error($transaction_id)){

                $wpdb->query('ROLLBACK');
                EVQRA_Booking_State_Machine::transition($booking_id,EVQRA_Booking_State_Machine::PAYMENT_REVIEW,['source'=>'payment_ledger_write_failed','gateway'=>$gateway_id]);
                update_post_meta($booking_id,'_evqra_payment_status','payment_received');
                return $transaction_id;
            }

            $transition=EVQRA_Booking_State_Machine::transition($booking_id,EVQRA_Booking_State_Machine::CONFIRMED,['source'=>'payment_capture','gateway'=>$gateway_id]);
            if(is_wp_error($transition)){

                $wpdb->query('ROLLBACK');
                update_post_meta($booking_id,'_evqra_payment_status','payment_received');
                EVQRA_Booking_State_Machine::transition($booking_id,EVQRA_Booking_State_Machine::PAYMENT_REVIEW,['source'=>'payment_capture_transition_failed','gateway'=>$gateway_id]);
                return new WP_Error('transaction_failed',__('Payment was received, but the booking could not be finalized automatically.','eventqora'),['status'=>500]);
            }

            update_post_meta($booking_id,'_evqra_payment_status','paid');
            update_post_meta($booking_id,'_evqra_payment_provider_reference',$reference);
            delete_post_meta($booking_id,'_evqra_reservation_expires_at');


            if(false === $wpdb->query('COMMIT')){
                $db_error=(string)$wpdb->last_error;

                $wpdb->query('ROLLBACK');
                update_post_meta($booking_id,'_evqra_payment_status','payment_received');
                EVQRA_Booking_State_Machine::transition($booking_id,EVQRA_Booking_State_Machine::PAYMENT_REVIEW,['source'=>'payment_commit_failed','gateway'=>$gateway_id]);
                if(defined('WP_DEBUG')&&WP_DEBUG&&$db_error)
        EVQRA_Core::debug_log( 'EventQora payment capture commit failed: '.$db_error);
                return new WP_Error('transaction_failed',__('Payment was received, but the booking could not be finalized automatically.','eventqora'),['status'=>500]);
            }
        } catch (Throwable $e) {

            $wpdb->query('ROLLBACK');
            update_post_meta($booking_id,'_evqra_payment_status','payment_received');
            EVQRA_Booking_State_Machine::transition($booking_id,EVQRA_Booking_State_Machine::PAYMENT_REVIEW,['source'=>'payment_capture_exception','gateway'=>$gateway_id]);
            if(defined('WP_DEBUG')&&WP_DEBUG)
        EVQRA_Core::debug_log( 'EventQora payment capture transaction exception: '.$e->getMessage());
            return new WP_Error('transaction_failed',__('Payment was received, but the booking could not be finalized automatically.','eventqora'),['status'=>500]);
        }

        if (class_exists('EVQRA_Event_Bus')) {
            EVQRA_Event_Bus::dispatch_after_commit('payment.captured', [
                'booking_id'=>$booking_id,
                'transaction_id'=>(int)$transaction_id,
                'gateway'=>$gateway_id,
                'provider_reference'=>$reference,
                'amount'=>$amount,
                'currency'=>$currency,
            ], 'core', [], 'payment', (int)$transaction_id, 1);
        }
        return ['transaction_id'=>(int)$transaction_id,'provider_reference'=>$reference,'status'=>'captured','amount'=>$amount,'currency'=>$currency];
    }

    public function cancel($payment_id,array $context=[]) {
        $booking_id=$this->booking($payment_id);if(is_wp_error($booking_id))return $booking_id;
        $a=$this->adapter($context['gateway_id']??'');if(is_wp_error($a))return $a;
        return $a->cancel_payment($booking_id,sanitize_text_field($context['provider_reference']??''),$context);
    }

    public function refund($payment_id,$amount=null,array $context=[]) {
        $booking_id=$this->booking($payment_id);if(is_wp_error($booking_id))return $booking_id;
        $gateway_id=sanitize_key($context['gateway_id']??'');$reference=sanitize_text_field($context['provider_reference']??'');
        $a=$this->adapter($gateway_id);if(is_wp_error($a))return $a;
        $idempotency=sanitize_text_field($context['idempotency_key']??$context['request_id']??'');
        if ($idempotency !== '') {
            $existing=EVQRA_Payment_Ledger::find_by_idempotency($idempotency);
            if ($existing) {
                if ((int)$existing->booking_id !== (int)$booking_id || (string)$existing->gateway !== $gateway_id || (string)$existing->transaction_type !== 'refund') {
                    return new WP_Error('idempotency_conflict', __('The supplied refund idempotency key conflicts with an existing operation.', 'eventqora'), ['status'=>409]);
                }
                return ['transaction_id'=>(int)$existing->id,'status'=>(string)$existing->status,'provider_reference'=>(string)$existing->provider_reference,'amount'=>(float)$existing->amount,'currency'=>(string)$existing->currency,'idempotent_replay'=>true];
            }
        }
        $context['request_id']=$idempotency?:wp_generate_uuid4();
        $result=$a->refund_payment($booking_id,$reference,$amount,$context);
        if(is_wp_error($result))return $result;
        $currency=strtoupper(sanitize_text_field(get_post_meta($booking_id,'_evqra_currency',true)?:get_option('evqra_currency','USD')));
        if($amount!==null && (float)$amount<=0)return new WP_Error('invalid_request',__('Refund amount must be greater than zero.','eventqora'),['status'=>400]);
        $transaction_id=EVQRA_Payment_Ledger::record($booking_id,$gateway_id,'refund','refunded',[
            'provider_reference'=>$reference,'idempotency_key'=>$idempotency?:null,
            'amount'=>$amount===null?(float)get_post_meta($booking_id,'_evqra_total_price',true):(float)$amount,
            'currency'=>$currency,'provider_payload'=>$result,
        ]);
        if(is_wp_error($transaction_id))return $transaction_id;
        return ['transaction_id'=>(int)$transaction_id,'status'=>'refunded','provider_reference'=>$reference];
    }

    public function verify($payment_id,array $context=[]) {
        $booking_id=$this->booking($payment_id);if(is_wp_error($booking_id))return $booking_id;
        $a=$this->adapter($context['gateway_id']??'');if(is_wp_error($a))return $a;
        return $a->verify_payment($booking_id,sanitize_text_field($context['provider_reference']??''),$context);
    }

    public function transaction($transaction_id){return EVQRA_Payment_Ledger::get(absint($transaction_id));}
    public function transactions($booking_id,$args=[]){
        $type=is_array($args)?sanitize_key($args['type']??''):sanitize_key($args);
        return EVQRA_Payment_Ledger::find_booking(absint($booking_id),$type);
    }
    public function handle_webhook($gateway_id,$payload,array $context=[]){
        $gateway_id=sanitize_key($gateway_id);
        $adapter=$this->adapter($gateway_id);
        if(is_wp_error($adapter))return $adapter;

        $result=$adapter->handle_webhook($payload,$context);
        if(is_wp_error($result))return $result;
        if(!is_array($result) || empty($result['verified'])) {
            return new WP_Error('webhook_verification_failed',__('The payment webhook could not be verified.','eventqora'),['status'=>401]);
        }
        if(!empty($result['ignored'])) return $result;

        $event_id=sanitize_text_field($result['provider_event_id']??'');
        $booking_reference=sanitize_text_field($result['booking_reference']??'');
        $provider_reference=sanitize_text_field($result['provider_reference']??'');
        $status=sanitize_key($result['status']??'');
        if(!$event_id || !$status) return new WP_Error('invalid_request',__('The payment webhook is missing required normalized data.','eventqora'),['status'=>400]);

        $amount=isset($result['amount'])?(float)$result['amount']:null;
        $currency=strtoupper(sanitize_text_field($result['currency']??''));

        $idempotency='webhook:'.$gateway_id.':'.$event_id;
        $existing=EVQRA_Payment_Ledger::find_by_idempotency($idempotency);
        if($existing){
            $existing_currency=strtoupper((string)$existing->currency);
            $normalized_currency=$currency=strtoupper(sanitize_text_field($result['currency']??''));
            $conflict=(int)$existing->booking_id>0
                && $existing_currency!=='' && $normalized_currency!=='' && $existing_currency!==$normalized_currency;
            if($provider_reference!=='' && (string)$existing->provider_reference!=='' && (string)$existing->provider_reference!==$provider_reference)$conflict=true;
            if($amount!==null && abs((float)$existing->amount-(float)$amount)>0.0001)$conflict=true;
            if($conflict){
                return new WP_Error('idempotency_conflict',__('The payment webhook event ID has already been processed with conflicting financial data.','eventqora'),['status'=>409]);
            }
            return [
                'verified'=>true,
                'replayed'=>true,
                'transaction_id'=>(int)$existing->id,
                'provider_event_id'=>$event_id,
                'status'=>(string)$existing->status,
                'amount'=>(float)$existing->amount,
                'currency'=>$existing_currency,
            ];
        }

        $booking_id=0;
        if($booking_reference && preg_match('/^eventqora-booking-(\\d+)$/',$booking_reference,$matches)) {
            $booking_id=absint($matches[1]);
        } elseif($booking_reference && is_numeric($booking_reference)) {
            $booking_id=absint($booking_reference);
        }
        if(!$booking_id && $provider_reference){
            global $wpdb;

            $booking_id=absint($wpdb->get_var($wpdb->prepare(
                'SELECT booking_id FROM %i WHERE gateway=%s AND provider_reference=%s ORDER BY id DESC LIMIT 1',
                EVQRA_Payment_Ledger::table(),$gateway_id,$provider_reference
            )));
        }
        if(!$booking_id) return new WP_Error('not_found',__('The payment webhook references an unknown booking.','eventqora'),['status'=>404]);

        $booking_status=EVQRA_Booking_State_Machine::normalize(get_post_meta($booking_id,'_evqra_booking_status',true));
        if($status==='captured'){
            if(in_array($booking_status,[EVQRA_Booking_State_Machine::CONFIRMED,EVQRA_Booking_State_Machine::REFUNDED],true)){
                global $wpdb;

                $prior_transaction=$wpdb->get_row($wpdb->prepare(
                    'SELECT * FROM %i WHERE booking_id=%d AND gateway=%s AND transaction_type=%s AND provider_reference=%s ORDER BY id DESC LIMIT 1',
                    EVQRA_Payment_Ledger::table(),$booking_id,$gateway_id,'capture',$provider_reference
                ));
                if($prior_transaction){
                    return ['verified'=>true,'replayed'=>true,'transaction_id'=>(int)$prior_transaction->id,'provider_event_id'=>$event_id,'status'=>(string)$prior_transaction->status,'amount'=>(float)$prior_transaction->amount,'currency'=>(string)$prior_transaction->currency];
                }
                return new WP_Error('invalid_state',__('The booking has already reached a terminal payment state and this webhook does not match its recorded provider payment.','eventqora'),['status'=>409]);
            }
            if(!in_array($booking_status,[EVQRA_Booking_State_Machine::PENDING,EVQRA_Booking_State_Machine::PENDING_PAYMENT,EVQRA_Booking_State_Machine::PAYMENT_REVIEW],true)){
                return new WP_Error('invalid_state',__('The payment webhook cannot be applied to the booking in its current state.','eventqora'),['status'=>409]);
            }
        }
        if($status==='refunded' && !in_array($booking_status,[EVQRA_Booking_State_Machine::CONFIRMED,EVQRA_Booking_State_Machine::CANCELLED,EVQRA_Booking_State_Machine::REFUNDED],true)){
            return new WP_Error('invalid_state',__('A refund webhook cannot be applied to the booking in its current state.','eventqora'),['status'=>409]);
        }
        if($status==='captured'){
            $valid=$this->valid_amount_currency($booking_id,$amount,$currency);
            if(is_wp_error($valid))return $valid;

            global $wpdb;

            if(false === $wpdb->query('START TRANSACTION')){
                return new WP_Error('transaction_failed',__('The payment webhook could not be committed safely.','eventqora'),['status'=>500]);
            }

            try {
                $existing=EVQRA_Payment_Ledger::find_by_idempotency($idempotency);
                if ($existing) {

                    $wpdb->query('ROLLBACK');
                    if ((int)$existing->booking_id !== (int)$booking_id || (string)$existing->gateway !== $gateway_id || (string)$existing->transaction_type !== 'capture') {
                        return new WP_Error('idempotency_conflict',__('The payment webhook idempotency key conflicts with an existing transaction.','eventqora'),['status'=>409]);
                    }
                    return ['verified'=>true,'replayed'=>true,'transaction_id'=>(int)$existing->id,'status'=>(string)$existing->status,'provider_event_id'=>$event_id,'amount'=>(float)$existing->amount,'currency'=>(string)$existing->currency];
                }

                $has_reservation = class_exists('EVQRA_Ticket_Reservation') && EVQRA_Ticket_Reservation::has_active($booking_id);
                $transaction_id=EVQRA_Payment_Ledger::record($booking_id,$gateway_id,'capture','captured',[
                    'provider_reference'=>$provider_reference,
                    'idempotency_key'=>$idempotency,
                    'amount'=>$amount,
                    'currency'=>$currency,
                    'provider_payload'=>$result['provider_payload']??[],
                    'defer_event'=>true,
                ]);
                if(is_wp_error($transaction_id)){

                    $wpdb->query('ROLLBACK');
                    return $transaction_id;
                }

                if(!$has_reservation){
                    $transition=EVQRA_Booking_State_Machine::transition($booking_id,EVQRA_Booking_State_Machine::PAYMENT_REVIEW,['source'=>'payment_webhook_reservation_missing','gateway'=>$gateway_id,'provider_event_id'=>$event_id]);
                    if(is_wp_error($transition)){

                        $wpdb->query('ROLLBACK');
                        return new WP_Error('transaction_failed',__('The payment webhook was received, but the booking requires administrator review.','eventqora'),['status'=>500]);
                    }
                    update_post_meta($booking_id,'_evqra_payment_status','payment_review');
                    update_post_meta($booking_id,'_evqra_payment_provider_reference',$provider_reference);

                    if(false === $wpdb->query('COMMIT')){
                        $wpdb->query('ROLLBACK');
                        return new WP_Error('transaction_failed',__('The payment webhook could not be committed safely.','eventqora'),['status'=>500]);
                    }
                    return ['verified'=>true,'replayed'=>false,'transaction_id'=>(int)$transaction_id,'status'=>'captured','payment_status'=>'payment_review','provider_event_id'=>$event_id,'amount'=>$amount,'currency'=>$currency];
                }

                $confirmed=EVQRA_Ticket_Reservation::confirm_all($booking_id);
                if($confirmed===false){
                    $transition=EVQRA_Booking_State_Machine::transition($booking_id,EVQRA_Booking_State_Machine::PAYMENT_REVIEW,['source'=>'inventory_confirmation_failed','gateway'=>$gateway_id,'provider_event_id'=>$event_id]);
                    if(is_wp_error($transition)){

                        $wpdb->query('ROLLBACK');
                        return new WP_Error('transaction_failed',__('The payment webhook was received, but the booking requires administrator review.','eventqora'),['status'=>500]);
                    }
                    update_post_meta($booking_id,'_evqra_payment_status','payment_review');
                    update_post_meta($booking_id,'_evqra_payment_provider_reference',$provider_reference);

                    if(false === $wpdb->query('COMMIT')){
                        $wpdb->query('ROLLBACK');
                        return new WP_Error('transaction_failed',__('The payment webhook could not be committed safely.','eventqora'),['status'=>500]);
                    }
                    return ['verified'=>true,'replayed'=>false,'transaction_id'=>(int)$transaction_id,'status'=>'captured','payment_status'=>'payment_review','provider_event_id'=>$event_id,'amount'=>$amount,'currency'=>$currency];
                }

                $transition=EVQRA_Booking_State_Machine::transition($booking_id,EVQRA_Booking_State_Machine::CONFIRMED,['source'=>'payment_webhook','gateway'=>$gateway_id,'provider_event_id'=>$event_id]);
                if(is_wp_error($transition)){

                    $wpdb->query('ROLLBACK');
                    return new WP_Error('transaction_failed',__('The payment webhook was received, but the booking requires administrator review.','eventqora'),['status'=>500]);
                }

                update_post_meta($booking_id,'_evqra_payment_status','paid');
                update_post_meta($booking_id,'_evqra_payment_provider_reference',$provider_reference);
                delete_post_meta($booking_id,'_evqra_reservation_expires_at');


                if(false === $wpdb->query('COMMIT')){
                    $db_error=(string)$wpdb->last_error;

                    $wpdb->query('ROLLBACK');
                    if(defined('WP_DEBUG')&&WP_DEBUG&&$db_error)
        EVQRA_Core::debug_log( 'EventQora payment webhook commit failed: '.$db_error);
                    return new WP_Error('transaction_failed',__('The payment webhook could not be committed safely.','eventqora'),['status'=>500]);
                }
            } catch (Throwable $e) {

                $wpdb->query('ROLLBACK');
                if(defined('WP_DEBUG')&&WP_DEBUG)
        EVQRA_Core::debug_log( 'EventQora payment webhook transaction exception: '.$e->getMessage());
                return new WP_Error('transaction_failed',__('The payment webhook could not be committed safely.','eventqora'),['status'=>500]);
            }

            EVQRA_Event_Bus::dispatch_after_commit('payment.captured',[
                'booking_id'=>$booking_id,'transaction_id'=>(int)$transaction_id,'gateway'=>$gateway_id,
                'provider_reference'=>$provider_reference,'provider_event_id'=>$event_id,
                'amount'=>$amount,'currency'=>$currency
            ],'core',[], 'payment',(int)$transaction_id,1);

            return ['verified'=>true,'replayed'=>false,'transaction_id'=>(int)$transaction_id,'status'=>'captured','provider_event_id'=>$event_id,'amount'=>$amount,'currency'=>$currency];
        }

        if($status==='failed' || $status==='cancelled'){
            $transaction_id=EVQRA_Payment_Ledger::record($booking_id,$gateway_id,'payment',$status,[
                'provider_reference'=>$provider_reference,
                'idempotency_key'=>$idempotency,
                'amount'=>$amount??0,
                'currency'=>$currency ?: strtoupper(sanitize_text_field(get_post_meta($booking_id,'_evqra_currency',true)?:get_option('evqra_currency','USD'))),
                'provider_payload'=>$result['provider_payload']??[],
            ]);
            if(is_wp_error($transaction_id))return $transaction_id;
            return ['verified'=>true,'replayed'=>false,'transaction_id'=>(int)$transaction_id,'status'=>$status,'provider_event_id'=>$event_id];
        }

        if($status==='refunded'){
            $expected_currency=strtoupper(sanitize_text_field(get_post_meta($booking_id,'_evqra_currency',true)?:get_option('evqra_currency','USD')));
            if($currency!==$expected_currency)return new WP_Error('payment_currency_mismatch',__('The refund webhook currency does not match the booking currency.','eventqora'),['status'=>409]);
            $refund_amount=$amount===null?(float)get_post_meta($booking_id,'_evqra_total_price',true):$amount;
            if($refund_amount<=0)return new WP_Error('invalid_request',__('The refund webhook amount must be greater than zero.','eventqora'),['status'=>409]);
            global $wpdb;

            $paid_amount=(float)$wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(amount),0) FROM %i WHERE booking_id=%d AND transaction_type IN ('payment','capture') AND status IN ('paid','captured','completed','succeeded')",
                EVQRA_Payment_Ledger::table(),
                $booking_id
            ));

            $refunded_amount=(float)$wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(amount),0) FROM %i WHERE booking_id=%d AND transaction_type='refund' AND status IN ('refunded','completed','succeeded')",
                EVQRA_Payment_Ledger::table(),
                $booking_id
            ));
            if($paid_amount<=0 || ($refunded_amount+$refund_amount)>($paid_amount+0.0001)){
                return new WP_Error('payment_amount_mismatch',__('The refund webhook amount exceeds the recorded captured payment amount.','eventqora'),['status'=>409]);
            }
            $transaction_id=EVQRA_Payment_Ledger::record($booking_id,$gateway_id,'refund','refunded',[
                'provider_reference'=>$provider_reference,
                'idempotency_key'=>$idempotency,
                'amount'=>$refund_amount,
                'currency'=>$currency,
                'provider_payload'=>$result['provider_payload']??[],
            ]);
            if(is_wp_error($transaction_id))return $transaction_id;
            $transition=EVQRA_Booking_State_Machine::transition($booking_id,EVQRA_Booking_State_Machine::REFUNDED,['source'=>'payment_webhook','gateway'=>$gateway_id,'provider_event_id'=>$event_id]);
            if(is_wp_error($transition))return $transition;
            return ['verified'=>true,'replayed'=>false,'transaction_id'=>(int)$transaction_id,'status'=>'refunded','provider_event_id'=>$event_id,'amount'=>$refund_amount,'currency'=>$currency];
        }

        return new WP_Error('unsupported_operation',__('The payment webhook status is not supported by Core.','eventqora'),['status'=>422]);
    }
}

final class EVQRA_Report_Query implements EVQRA_Report_Query_Contract {
    private function limit($args){return max(1,min(500,absint($args['limit']??100)));}
    public function bookings(array $args=[]) { return get_posts(['post_type'=>'evqra_booking','post_status'=>'any','posts_per_page'=>$this->limit($args),'paged'=>max(1,absint($args['page']??1)),'fields'=>'ids','no_found_rows'=>true]); }
    public function booking_items(array $args=[]) { global $wpdb;if(!EVQRA_Booking_Item_Manager::verify_schema())return []; $limit=$this->limit($args); return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC LIMIT %d',EVQRA_Booking_Item_Manager::table(),$limit)); }
    public function payments(array $args=[]) { return EVQRA_Payment_Ledger::find_booking(absint($args['booking_id']??0),sanitize_key($args['type']??'')); }
    public function refunds(array $args=[]) { return $this->payments(['booking_id'=>absint($args['booking_id']??0),'type'=>'refund']); }
    public function attendees(array $args=[]) { return (new EVQRA_Attendee_Service())->search($args); }
    public function attendance(array $args=[]) { $args['checked_in']=true;return (new EVQRA_Attendee_Service())->search($args); }
    public function ticket_sales(array $args=[]) { return $this->booking_items($args); }
    public function occurrences(array $args=[]) { return EVQRA_Occurrence_Engine::query($args); }
}
final class EVQRA_Occurrence_Commerce_Service_Accessor {
    public function scope($event_id,$occurrence_id=0){return (new EVQRA_Occurrence_Commerce_Service())->resolve_scope($event_id,$occurrence_id);}
    public function ticket_context($event_id,$occurrence_id=0,$ticket_key=''){return (new EVQRA_Occurrence_Commerce_Service())->ticket_context($event_id,$occurrence_id,$ticket_key);}
    public function inventory($event_id,$occurrence_id=0,$ticket_key='',$ticket_name=''){return (new EVQRA_Occurrence_Commerce_Service())->inventory($event_id,$occurrence_id,$ticket_key,$ticket_name);}
}
final class EVQRA_Core_Services {
    private static $services=[];
    public static function occurrences(){if(!isset(self::$services['occurrences']))self::$services['occurrences']=new EVQRA_Occurrence_Service();return self::$services['occurrences'];}
    public static function tickets(){if(!isset(self::$services['tickets']))self::$services['tickets']=new EVQRA_Ticket_Service();return self::$services['tickets'];}
    public static function reservations(){if(!isset(self::$services['reservations']))self::$services['reservations']=new EVQRA_Reservation_Service();return self::$services['reservations'];}
    public static function bookings(){if(!isset(self::$services['bookings']))self::$services['bookings']=new EVQRA_Booking_Service();return self::$services['bookings'];}
    public static function booking_items(){if(!isset(self::$services['booking_items']))self::$services['booking_items']=new EVQRA_Booking_Item_Service();return self::$services['booking_items'];}
    public static function attendees(){if(!isset(self::$services['attendees']))self::$services['attendees']=new EVQRA_Attendee_Service();return self::$services['attendees'];}
    public static function payments(){if(!isset(self::$services['payments']))self::$services['payments']=new EVQRA_Payment_Service();return self::$services['payments'];}
    public static function reports(){if(!isset(self::$services['reports']))self::$services['reports']=new EVQRA_Report_Query();return self::$services['reports'];}
    public static function pricing(){if(!isset(self::$services['pricing']))self::$services['pricing']=new EVQRA_Pricing_Service();return self::$services['pricing'];}
    public static function commerce(){if(!isset(self::$services['commerce']))self::$services['commerce']=new EVQRA_Occurrence_Commerce_Service_Accessor();return self::$services['commerce'];}
    public static function refunds(){if(!isset(self::$services['refunds']))self::$services['refunds']=new EVQRA_Refund_Service();return self::$services['refunds'];}
}