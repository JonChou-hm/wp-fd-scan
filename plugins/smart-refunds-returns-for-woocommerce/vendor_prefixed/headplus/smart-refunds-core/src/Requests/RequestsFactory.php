<?php

namespace SrwVendor\Core\Requests;

use Exception;
use SrwVendor\Persistence\PersistentContainer;
use SrwVendor\Core\Helpers\Statuses;
class RequestsFactory {
    /**
     * @var PersistentContainer
     */
    private $settings;

    public function __construct( PersistentContainer $settings ) {
        $this->settings = $settings;
    }

    /**
     * @throws Exception
     */
    public function get_request( string $status ) {
        switch ( $status ) {
            case Statuses::REQUESTED_STATUS:
                return new Requested($this->settings);
            case Statuses::APPROVED_STATUS:
                return new Approved($this->settings);
            case Statuses::COMPLETED_STATUS:
                return new Completed($this->settings);
            case Statuses::CANCELLED_STATUS:
                return new Cancelled($this->settings);
            case Statuses::REFUSED_STATUS:
                return new Refused($this->settings);
            default:
                throw new Exception(sprintf( esc_html__( 'Unknown request status: %s', 'smart-refunds-returns-for-woocommerce' ), $status ));
        }
    }

}
