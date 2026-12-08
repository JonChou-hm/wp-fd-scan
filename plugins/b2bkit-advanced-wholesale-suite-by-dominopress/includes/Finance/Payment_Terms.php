<?php
namespace B2BKit\Finance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Payment_Terms {

	public function init() {
		// In a real app, this would be a taxonomy or custom table
		// For MVP, we will use a filterable array of terms and store the term on the company metadata
		add_filter( 'b2bkit_payment_terms', array( $this, 'default_terms' ) );
	}

	public function default_terms( $terms ) {
		return array(
			'due_on_receipt' => array( 'label' => __( 'Due on Receipt', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), 'days' => 0 ),
			'net_15'         => array( 'label' => __( 'Net 15', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), 'days' => 15 ),
			'net_30'         => array( 'label' => __( 'Net 30', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), 'days' => 30 ),
			'net_45'         => array( 'label' => __( 'Net 45', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), 'days' => 45 ),
			'net_60'         => array( 'label' => __( 'Net 60', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), 'days' => 60 ),
			'net_90'         => array( 'label' => __( 'Net 90', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), 'days' => 90 ),
		);
	}

	public function get_company_term( $company_id ) {
		// Future: Retrieve from company meta. For now, default to Net 30
		return 'net_30';
	}

	public function calculate_due_date( $company_id, $base_date = null ) {
		if ( ! $base_date ) {
			$base_date = current_time( 'Y-m-d' );
		}

		$term_key = $this->get_company_term( $company_id );
		$terms = apply_filters( 'b2bkit_payment_terms', array() );
		
		$days = 0;
		if ( isset( $terms[ $term_key ] ) ) {
			$days = $terms[ $term_key ]['days'];
		}

		$date = new \DateTime( $base_date );
		$date->modify( "+$days days" );
		
		return $date->format( 'Y-m-d H:i:s' );
	}
}
