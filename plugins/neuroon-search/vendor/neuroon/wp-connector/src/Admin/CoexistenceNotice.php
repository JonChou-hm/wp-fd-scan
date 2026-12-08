<?php

namespace Neuroon\Connector\Admin;

use Neuroon\Connector\Registry\Registry;
use Neuroon\Connector\Version;

defined( 'ABSPATH' ) || exit;

final class CoexistenceNotice {
	private const SEARCH_MINIMUM = '0.10.0';

	private $registry;

	public function __construct( Registry $registry ) {
		$this->registry = $registry;
	}

	public function boot(): void {
		add_action( 'admin_notices', array( $this, 'render' ), 10, 0 );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) || ! $this->on_neuroon_screen() ) {
			return;
		}
		foreach ( $this->messages() as $message ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( $message ) . '</p></div>';
		}
	}

	public function messages(): array {
		$messages = array();
		$search   = $this->registry->installed_version( 'neuroon-search' );
		$others   = array_values( array_diff( $this->registry->active_slugs(), array( 'neuroon-search' ) ) );
		if ( null !== $search && $this->registry->installed_active( 'neuroon-search' ) && version_compare( $search, self::SEARCH_MINIMUM, '<' ) && array() !== $others ) {
			$messages[] = sprintf(
				/* translators: 1: installed Neuroon Search version, 2: other Neuroon plugins, 3: minimum Neuroon Search version */
				__( 'Neuroon Search %1$s is installed next to %2$s. Update Neuroon Search to %3$s or later so both plugins share one connection and one consent.', 'neuroon-connector' ),
				$search,
				implode( ', ', $others ),
				self::SEARCH_MINIMUM
			);
		}
		foreach ( $this->registry->incompatible() as $slug ) {
			$messages[] = sprintf(
				/* translators: 1: plugin slug, 2: loaded connector version */
				__( '%1$s needs a newer Neuroon connector than the one loaded (%2$s). Update the Neuroon plugins.', 'neuroon-connector' ),
				$slug,
				Version::CURRENT
			);
		}
		return $messages;
	}

	private function on_neuroon_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		return is_object( $screen ) && ( 'plugins' === $screen->id || false !== strpos( (string) $screen->id, 'neuroon' ) );
	}
}
