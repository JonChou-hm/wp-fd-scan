<?php
/**
 * Gives newly published items of the pool's type a pool image.
 *
 * @package BPFIR
 */

defined( 'ABSPATH' ) || exit;

class BPFIR_Auto_Assign {

	/**
	 * @var BPFIR_Assigner
	 */
	private $assigner;

	/**
	 * @var BPFIR_Pool
	 */
	private $pool;

	/**
	 * @param BPFIR_Assigner $assigner Assigner.
	 * @param BPFIR_Pool     $pool     Image pool.
	 */
	public function __construct( BPFIR_Assigner $assigner, BPFIR_Pool $pool ) {
		$this->assigner = $assigner;
		$this->pool     = $pool;
	}

	/**
	 * Uses wp_after_insert_post because it fires after featured media, terms
	 * and meta are saved in every path (REST, classic editor, scheduled
	 * publishing), so an image the author chose is already in place.
	 */
	public function register() {
		add_action( 'wp_after_insert_post', array( $this, 'maybe_assign' ), 10, 4 );
	}

	/**
	 * @param int          $post_id     Post ID.
	 * @param WP_Post      $post        Post object.
	 * @param bool         $update      Whether this is an update.
	 * @param WP_Post|null $post_before Post before the save, or null for new posts.
	 */
	public function maybe_assign( $post_id, $post, $update, $post_before ) {
		if ( ! $post instanceof WP_Post || $this->pool->type() !== $post->post_type || 'publish' !== $post->post_status ) {
			return;
		}
		if ( $post_before instanceof WP_Post && 'publish' === $post_before->post_status ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( '1' !== get_option( bpfir_option( BPFIR_OPT_AUTO, $this->pool->type() ), '0' ) ) {
			return;
		}
		if ( $this->assigner->has_valid_thumbnail( $post_id ) || $this->pool->is_empty() ) {
			return;
		}
		$this->assigner->assign( $post_id );
	}
}
