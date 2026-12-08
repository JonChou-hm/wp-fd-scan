<?php
namespace Attic\Support;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'attic_settings';

	private array $data;

	public function __construct() {
		$data = get_option( self::OPTION, [] );
		$this->data = is_array( $data ) ? $data : [];
	}

	public static function load(): self {
		return new self();
	}

	public function autoload_size_floor(): int {
		return (int) ( $this->data['autoload_size_floor'] ?? 10240 );
	}

	public function usage_min_requests(): int {
		return (int) ( $this->data['usage_min_requests'] ?? 200 );
	}

	public function usage_min_days(): int {
		return (int) ( $this->data['usage_min_days'] ?? 7 );
	}

	public function purge_after_days(): int {
		return (int) apply_filters( 'attic_purge_after_days', $this->data['purge_after_days'] ?? 30 );
	}

	public function keep_data_on_uninstall(): bool {
		return (bool) ( $this->data['keep_data_on_uninstall'] ?? false );
	}

	/** @return string[] User-added never-flag names, one per stored line. */
	public function custom_protected_options(): array {
		$raw = $this->data['custom_protected_options'] ?? '';
		if ( ! is_string( $raw ) || '' === $raw ) {
			return [];
		}
		return array_values( array_filter( array_map( 'trim', explode( "\n", $raw ) ) ) );
	}

}
