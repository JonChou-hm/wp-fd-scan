<?php
namespace Attic\Scan;

defined( 'ABSPATH' ) || exit;

final class Finding {

	public const TYPE_OPTION     = 'option';
	public const TYPE_TABLE      = 'table';
	public const TYPE_CRON       = 'cron';
	public const TYPE_TRANSIENT  = 'transient';
	public const TYPE_META       = 'meta';

	public const CONF_HIGH   = 'high';
	public const CONF_REVIEW = 'review';
	public const CONF_INFO   = 'info';

	public const STATE_OPEN        = 'open';
	public const STATE_IGNORED     = 'ignored';
	public const STATE_QUARANTINED = 'quarantined';
	public const STATE_RESTORED    = 'restored';

	public string $rule;
	public string $target_type;
	public string $target_key;
	public int $size_bytes;
	public string $confidence;
	public ?string $attributed_slug;
	public string $attributed_state;
	public int $code_refs;
	public int $prefix_refs;
	public array $evidence;

	/**
	 * @param array $f Keys: rule, target_type, target_key (required); size_bytes,
	 *                 confidence, attributed_slug, attributed_state, code_refs,
	 *                 prefix_refs, evidence (optional).
	 */
	public function __construct( array $f ) {
		$this->rule             = (string) $f['rule'];
		$this->target_type      = (string) $f['target_type'];
		$this->target_key       = (string) $f['target_key'];
		$this->size_bytes       = (int) ( $f['size_bytes'] ?? 0 );
		$this->confidence       = (string) ( $f['confidence'] ?? self::CONF_REVIEW );
		$this->attributed_slug  = isset( $f['attributed_slug'] ) ? (string) $f['attributed_slug'] : null;
		$this->attributed_state = (string) ( $f['attributed_state'] ?? 'unknown' );
		$this->code_refs        = (int) ( $f['code_refs'] ?? 0 );
		$this->prefix_refs      = (int) ( $f['prefix_refs'] ?? 0 );
		$this->evidence         = (array) ( $f['evidence'] ?? [] );
	}

	public static function fingerprint( string $rule, string $type, string $key ): string {
		return sha1( $rule . '|' . $type . '|' . $key );
	}

	public function to_row( int $scan_id ): array {
		return [
			'scan_id'          => $scan_id,
			'rule'             => $this->rule,
			'target_type'      => $this->target_type,
			'target_key'       => $this->target_key,
			'size_bytes'       => $this->size_bytes,
			'confidence'       => $this->confidence,
			'attributed_slug'  => $this->attributed_slug,
			'attributed_state' => $this->attributed_state,
			'code_refs'        => $this->code_refs,
			'prefix_refs'      => $this->prefix_refs,
			'evidence'         => wp_json_encode( $this->evidence ),
			'state'            => self::STATE_OPEN,
			'fingerprint'      => self::fingerprint( $this->rule, $this->target_type, $this->target_key ),
			'first_seen_scan'  => $scan_id,
			'last_seen_scan'   => $scan_id,
		];
	}
}
