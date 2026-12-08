<?php
/**
 * Base Interface for EventQora Payment Gateways
 */
abstract class EVQRA_Payment_Gateway {
    public $gateway_id;
    public $gateway_name;

    abstract public function render_payment_button($booking_id, $amount);
    abstract public function process_payment($booking_id);
    abstract public function handle_ipn();

    /**
     * Whether this gateway is enabled and fully configured for the current environment.
     * Gateways may override this without exposing secrets to the frontend.
     */
    public function is_ready() { return false; }
}
