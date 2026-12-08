<?php
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Refund_Service implements EVQRA_Refund_Service_Contract {
    public function request($booking_id, $amount = null, $reason = '') {
        if (!class_exists('EVQRA_Cancellation_Manager')) {
            return new WP_Error('refund_service_unavailable', __('Refund service is unavailable.', 'eventqora'));
        }
        return EVQRA_Cancellation_Manager::request_refund($booking_id);
    }

    public function process($booking_id, $gateway_id, $provider_reference = '', $amount = null) {
        if (!class_exists('EVQRA_Cancellation_Manager')) {
            return new WP_Error('refund_service_unavailable', __('Refund service is unavailable.', 'eventqora'));
        }
        return EVQRA_Cancellation_Manager::set_refund_status(
            $booking_id,
            'refunded',
            $gateway_id,
            $provider_reference
        );
    }

    public function fail($booking_id, $reason = '') {
        if (!class_exists('EVQRA_Cancellation_Manager')) {
            return new WP_Error('refund_service_unavailable', __('Refund service is unavailable.', 'eventqora'));
        }
        return EVQRA_Cancellation_Manager::set_refund_status($booking_id, 'failed', '', $reason);
    }
}
