<?php

namespace SrwVendor\Core\Helpers;

use WC_Order;
use SrwVendor\Core\Conditions\DateCondition;
use SrwVendor\Core\Conditions\RefundCondition;
use SrwVendor\Persistence\PersistentContainer;
class RefundRequestAvailability {
    /**
     * @var PersistentContainer
     */
    private $settings;

    public function __construct( PersistentContainer $settings ) {
        $this->settings = $settings;
    }

    public function can_initiate_refund_request( WC_Order $order ) : bool {
        return $this->meets_refund_conditions( $order ) && !$this->is_auto_hidden( $order );
    }

    public function is_auto_hidden( WC_Order $order ) : bool {
        return \false;
    }

    /**
     * @return array<string, mixed>
     */
    public function get_auto_hide_settings() : array {
        $conditions = $this->settings->get_fallback( 'refund_auto_hide_settings', [] );
        return ( is_array( $conditions ) ? $conditions : [] );
    }

    private function meets_refund_conditions( WC_Order $order ) : bool {
        return \true;
    }

}
