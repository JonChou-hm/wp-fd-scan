<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tag_Steward_Privacy {
	public function register_hooks() {
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
	}

	public function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p class="privacy-policy-tutorial">' . esc_html__( 'Tag Steward provides the following suggested privacy-policy text. Review and adapt it for your site.', 'tag-steward' ) . '</p>';
		$content .= '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'tag-steward' ) . '</strong>';
		$content .= '<p>' . esc_html__( 'Tag Steward processes WordPress Post Tag and WooCommerce Product Tag information locally within this website. It does not transmit post, product, customer or taxonomy content to Jays n Dees or any external service, and it does not include analytics or telemetry.', 'tag-steward' ) . '</p>';
		$content .= '<p>' . esc_html__( 'For safety and recovery, Tag Steward stores private operation records containing the administrator user ID, affected content IDs and titles, taxonomy assignments, content status, selected product safety fields, before-and-after fingerprints and operation results. Prepared and running records expire after 24 hours. Terminal records are retained for up to 30 days, with a maximum of 20 recent records per administrator.', 'tag-steward' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Operation records are available only to the administrator who created them and only while that administrator retains permission to access the relevant taxonomy. An administrator can permanently clear their terminal Tag Steward history from the Operation History screen. Uninstalling Tag Steward removes its Protected Classification settings and retained operation records.', 'tag-steward' ) . '</p>';

		wp_add_privacy_policy_content( __( 'Tag Steward', 'tag-steward' ), wp_kses_post( $content ) );
	}
}
