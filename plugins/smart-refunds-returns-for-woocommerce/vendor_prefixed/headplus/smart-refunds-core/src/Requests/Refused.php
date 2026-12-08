<?php

namespace SrwVendor\Core\Requests;

class Refused extends AbstractRequest
{
    public function do_action(\WC_Order $order, array $post_data): bool
    {
        // Refusing puts the order back to whatever status it had before the
        // return was declared. Everything else - storing the edited items and
        // answers, the note, the e-mail - is the shared behaviour.
        $previous_order_status = $order->get_meta('wpsp_srw_previous_order_status');
        if (!empty($previous_order_status)) {
            $order->set_status($previous_order_status);
        }
        return parent::do_action($order, $post_data);
    }
}
