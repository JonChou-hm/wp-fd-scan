<?php

namespace Neuroon\Connector\Connection;

use Neuroon\Connector\Registry\Registry;

defined( 'ABSPATH' ) || exit;

final class VerificationTag {
	private $connection;
	private $registry;

	public function __construct( Connection $connection, Registry $registry ) {
		$this->connection = $connection;
		$this->registry   = $registry;
	}

	public function boot(): void {
		add_action( 'wp_head', array( $this, 'print_tag' ), 1, 0 );
	}

	public function print_tag(): void {
		$code = $this->connection->verification_code();
		if ( '' === $code || ! $this->connection->is_connected() || $this->registry->search_manages_connection() ) {
			return;
		}
		echo '<meta name="neuroon-verification" content="' . esc_attr( $code ) . '">' . "\n";
	}
}
