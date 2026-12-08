<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDZNET_Geo_Comments {

	public function __construct() {
		add_filter( 'comment_row_actions', array( $this, 'comment_row_actions' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_comments_scripts' ) );
	}

	public function comment_row_actions( $actions, $comment ) {
		if ( ! current_user_can( 'manage_options' ) || empty( $comment->comment_author_IP ) ) {
			return $actions;
		}

		$ip = $comment->comment_author_IP;
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return $actions;
		}

		$blocklist = get_option( 'edznet_geo_ip_blocklist', array() );
		if ( ! is_array( $blocklist ) ) {
			$blocklist = array();
		}
		$is_blocked = in_array( $ip, $blocklist, true );

		$action = $is_blocked ? 'edznet_geo_unblock_ip' : 'edznet_geo_block_ip';
		$label  = $is_blocked ? 'Unblock IP' : 'Block IP';

		$actions['edznet_geo_block'] = sprintf(
			'<a href="#" class="edznet-geo-comment-block" data-ip="%s" data-action="%s" aria-label="%s">%s</a>',
			esc_attr( $ip ),
			esc_attr( $action ),
			esc_attr( $label ),
			esc_html( $label )
		);

		return $actions;
	}

	public function admin_comments_scripts( $hook ) {
		if ( 'edit-comments.php' !== $hook ) {
			return;
		}
		wp_enqueue_script(
			'edznet-geo-comments',
			EDZNET_GEO_URL . 'js/comments.js',
			array(),
			EDZNET_GEO_VERSION,
			true
		);
		wp_localize_script( 'edznet-geo-comments', 'edznet_geo_comments', array(
			'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
			'manageIpsNonce' => wp_create_nonce( 'edznet_geo_manage_ips' ),
		) );
	}
}
