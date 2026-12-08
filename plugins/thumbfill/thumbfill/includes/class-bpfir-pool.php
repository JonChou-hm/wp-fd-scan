<?php
/**
 * The pool of images that can be assigned as featured images.
 *
 * @package BPFIR
 */

defined( 'ABSPATH' ) || exit;

class BPFIR_Pool {

	/**
	 * Content type this pool serves.
	 *
	 * @var string
	 */
	private $type;

	/**
	 * @param string $type Content type, one of BPFIR_TYPES.
	 */
	public function __construct( string $type = 'post' ) {
		$this->type = $type;
	}

	/**
	 * @return string
	 */
	public function type(): string {
		return $this->type;
	}

	/**
	 * Returns the pool's image IDs in stored order, dropping any that are no
	 * longer image attachments and saving the cleaned list back.
	 *
	 * @return int[]
	 */
	public function get() {
		$stored = get_option( bpfir_option( BPFIR_OPT_POOL, $this->type ), array() );
		$stored = is_array( $stored ) ? $stored : array();
		$ids    = $this->clean( $stored );
		if ( $ids !== $stored ) {
			update_option( bpfir_option( BPFIR_OPT_POOL, $this->type ), $ids, false );
		}
		return $ids;
	}

	/**
	 * Replaces the pool. Invalid, duplicate and non-image IDs are dropped.
	 * The rotation queue is reset because it was built from the old pool.
	 *
	 * @param array $ids Attachment IDs.
	 * @return int[] The saved IDs.
	 */
	public function set( array $ids ) {
		$ids = $this->clean( $ids );
		update_option( bpfir_option( BPFIR_OPT_POOL, $this->type ), $ids, false );
		delete_option( bpfir_option( BPFIR_OPT_QUEUE, $this->type ) );
		return $ids;
	}

	/**
	 * @return bool
	 */
	public function is_empty() {
		return array() === $this->get();
	}

	/**
	 * @param array $ids Raw IDs.
	 * @return int[] Positive, unique image attachment IDs in first-seen order.
	 */
	private function clean( array $ids ) {
		$clean = array();
		foreach ( $ids as $id ) {
			$id = is_scalar( $id ) ? (int) $id : 0;
			if ( $id > 0 && ! in_array( $id, $clean, true ) && wp_attachment_is_image( $id ) ) {
				$clean[] = $id;
			}
		}
		return $clean;
	}
}
