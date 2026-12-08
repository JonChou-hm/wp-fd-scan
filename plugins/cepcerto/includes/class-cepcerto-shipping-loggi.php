<?php
/**
 * CepCerto Loggi Shipping Method.
 *
 * Handles Loggi shipping calculations via CepCerto API.
 *
 * @package CepCerto
 * @since 1.0.4
 */

if ( ! defined( 'ABSPATH' ) ) {
        exit; // Exit if accessed directly.
}

if ( class_exists( 'CEPCERTO_Shipping' ) ) {
        /**
         * Loggi Shipping Method Class.
         *
         * @since 1.0.4
         */
        class CEPCERTO_Shipping_Loggi extends CEPCERTO_Shipping {
                /**
                 * Constructor.
                 *
                 * @since 1.0.4
                 * @param int $instance_id Shipping instance ID.
                 */
                public function __construct( $instance_id = 0 ) {
                        $this->id                 = 'cepcerto_loggi';
                        $this->method_title       = __( 'CepCerto - Loggi', 'cepcerto' );
                        $this->method_description = __( 'Cotação de frete Loggi via CepCerto.', 'cepcerto' );
                        $this->service            = 'LOGGI';

                        parent::__construct( $instance_id );
                }
        }
}
