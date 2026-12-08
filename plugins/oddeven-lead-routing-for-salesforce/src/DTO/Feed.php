<?php
/**
 * Feed value object.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable representation of one row of the feeds table.
 *
 * A feed binds a form of a host plugin to a Salesforce destination: which
 * connection to use, which transport, which sObject, and how form fields map onto
 * Salesforce fields.
 *
 * Hydrated by {@see \OddevenLeadRouting\Data\FeedRepository}; nothing else reads the table.
 */
final class Feed {

	/**
	 * Transport identifiers, mirroring the `transport` column.
	 */
	public const TRANSPORT_REST        = 'rest';
	public const TRANSPORT_WEB_TO_LEAD = 'web_to_lead';
	public const TRANSPORT_WEB_TO_CASE = 'web_to_case';

	/**
	 * Row id, or null for a feed that has not been persisted yet.
	 *
	 * @var int|null
	 */
	private $id;

	/**
	 * Administrator facing feed name.
	 *
	 * @var string
	 */
	private $name;

	/**
	 * Adapter source id, for example `cf7`.
	 *
	 * @var string
	 */
	private $source;

	/**
	 * Host plugin identifier of the bound form.
	 *
	 * @var string
	 */
	private $source_form_id;

	/**
	 * Portable id of the connection to authenticate with, null for Web-to-*.
	 *
	 * A feed references its connection by external_id rather than by auto-increment
	 * id, so exported feed JSON imports cleanly onto a site where the row ids differ.
	 *
	 * @var string|null
	 */
	private $connection_external_id;

	/**
	 * Transport identifier, one of the TRANSPORT_* constants.
	 *
	 * @var string
	 */
	private $transport;

	/**
	 * Target Salesforce sObject API name, null for the Web-to-* transports.
	 *
	 * @var string|null
	 */
	private $sobject;

	/**
	 * Salesforce org id, used by the Web-to-Lead and Web-to-Case endpoints.
	 *
	 * @var string|null
	 */
	private $org_id;

	/**
	 * Field mapping, Salesforce field API name to form field key or literal.
	 *
	 * @var array<string, mixed>
	 */
	private $mapping;

	/**
	 * Conditional logic describing when this feed runs.
	 *
	 * @var array<string, mixed>
	 */
	private $conditions;

	/**
	 * Per feed options such as retry policy or payload logging.
	 *
	 * @var array<string, mixed>
	 */
	private $options;

	/**
	 * Whether the feed is active.
	 *
	 * @var bool
	 */
	private $is_active;

	/**
	 * Creation time as a UTC datetime string.
	 *
	 * @var string
	 */
	private $created_at;

	/**
	 * Last update time as a UTC datetime string.
	 *
	 * @var string
	 */
	private $updated_at;

	/**
	 * Portable identifier, a UUIDv4 assigned on insert and never changed.
	 *
	 * @var string
	 */
	private $external_id;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $attributes Feed attributes, see the property list.
	 */
	public function __construct( array $attributes = array() ) {
		$this->id                     = isset( $attributes['id'] ) && is_numeric( $attributes['id'] ) ? (int) $attributes['id'] : null;
		$this->external_id            = self::string_value( $attributes, 'external_id' );
		$this->name                   = self::string_value( $attributes, 'name' );
		$this->source                 = self::string_value( $attributes, 'source' );
		$this->source_form_id         = self::string_value( $attributes, 'source_form_id' );
		$this->connection_external_id = self::nullable_string_value( $attributes, 'connection_external_id' );
		$this->transport              = self::string_value( $attributes, 'transport', self::TRANSPORT_REST );
		$this->sobject                = self::nullable_string_value( $attributes, 'sobject' );
		$this->org_id                 = self::nullable_string_value( $attributes, 'org_id' );
		$this->mapping                = self::array_value( $attributes, 'mapping' );
		$this->conditions             = self::array_value( $attributes, 'conditions' );
		$this->options                = self::array_value( $attributes, 'options' );
		$this->is_active              = ! isset( $attributes['is_active'] ) || (bool) $attributes['is_active'];
		$this->created_at             = self::string_value( $attributes, 'created_at', gmdate( 'Y-m-d H:i:s' ) );
		$this->updated_at             = self::string_value( $attributes, 'updated_at', $this->created_at );
	}

	/**
	 * Portable identifier, a UUIDv4 assigned on insert and never changed.
	 *
	 * Exported configuration references a feed by this rather than by the
	 * auto-increment id, which means nothing on another site. Empty until saved.
	 *
	 * @return string
	 */
	public function get_external_id(): string {
		return $this->external_id;
	}

	/**
	 * Row id, null when unsaved.
	 *
	 * @return int|null
	 */
	public function get_id(): ?int {
		return $this->id;
	}

	/**
	 * Administrator facing feed name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Adapter source id.
	 *
	 * @return string
	 */
	public function get_source(): string {
		return $this->source;
	}

	/**
	 * Host plugin form identifier.
	 *
	 * @return string
	 */
	public function get_source_form_id(): string {
		return $this->source_form_id;
	}

	/**
	 * Portable connection id, null for the Web-to-* transports.
	 *
	 * @return string|null
	 */
	public function get_connection_external_id(): ?string {
		return $this->connection_external_id;
	}

	/**
	 * Transport identifier.
	 *
	 * @return string
	 */
	public function get_transport(): string {
		return $this->transport;
	}

	/**
	 * Target sObject API name.
	 *
	 * @return string|null
	 */
	public function get_sobject(): ?string {
		return $this->sobject;
	}

	/**
	 * Salesforce org id for the Web-to-* endpoints.
	 *
	 * @return string|null
	 */
	public function get_org_id(): ?string {
		return $this->org_id;
	}

	/**
	 * Field mapping.
	 *
	 * @return array<string, mixed>
	 */
	public function get_mapping(): array {
		return $this->mapping;
	}

	/**
	 * Conditional logic.
	 *
	 * @return array<string, mixed>
	 */
	public function get_conditions(): array {
		return $this->conditions;
	}

	/**
	 * Per feed options.
	 *
	 * @return array<string, mixed>
	 */
	public function get_options(): array {
		return $this->options;
	}

	/**
	 * One per feed option.
	 *
	 * @param string $key     Option key.
	 * @param mixed  $fallback Value returned when the option is absent.
	 * @return mixed
	 */
	public function get_option( string $key, $fallback = null ) {
		return $this->options[ $key ] ?? $fallback;
	}

	/**
	 * Whether the feed runs without sending anything to Salesforce.
	 *
	 * Kept in `options` rather than given a column deliberately. Test Mode arrived for
	 * a live production cutover, and the safest change to make against a site that is
	 * already losing leads is the one that does not alter the schema.
	 *
	 * @return bool
	 */
	public function is_test_mode(): bool {
		return (bool) $this->get_option( 'test_mode', false );
	}

	/**
	 * Whether the feed is active.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return $this->is_active;
	}

	/**
	 * Creation time as a UTC datetime string.
	 *
	 * @return string
	 */
	public function get_created_at(): string {
		return $this->created_at;
	}

	/**
	 * Last update time as a UTC datetime string.
	 *
	 * @return string
	 */
	public function get_updated_at(): string {
		return $this->updated_at;
	}

	/**
	 * Export as a plain array using the column names of the feeds table.
	 *
	 * JSON columns are returned as arrays; the repository encodes them.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'                     => $this->id,
			'external_id'            => $this->external_id,
			'name'                   => $this->name,
			'source'                 => $this->source,
			'source_form_id'         => $this->source_form_id,
			'connection_external_id' => $this->connection_external_id,
			'transport'              => $this->transport,
			'sobject'                => $this->sobject,
			'org_id'                 => $this->org_id,
			'mapping'                => $this->mapping,
			'conditions'             => $this->conditions,
			'options'                => $this->options,
			'is_active'              => $this->is_active,
			'created_at'             => $this->created_at,
			'updated_at'             => $this->updated_at,
		);
	}

	/**
	 * Hydrate from a database row, decoding the JSON columns.
	 *
	 * @param array<string, mixed> $row Row as returned by $wpdb with ARRAY_A.
	 * @return self
	 */
	public static function from_row( array $row ): self {
		foreach ( array( 'mapping', 'conditions', 'options' ) as $json_column ) {
			$row[ $json_column ] = self::decode_json( $row[ $json_column ] ?? null );
		}

		return new self( $row );
	}

	/**
	 * Decode a JSON column into an array.
	 *
	 * @param mixed $raw Raw column value.
	 * @return array<string, mixed>
	 */
	private static function decode_json( $raw ): array {
		if ( is_array( $raw ) ) {
			/** @var array<string, mixed> $raw */
			return $raw;
		}

		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );

		if ( ! is_array( $decoded ) ) {
			return array();
		}

		/** @var array<string, mixed> $decoded */
		return $decoded;
	}

	/**
	 * Read a required string attribute.
	 *
	 * @param array<string, mixed> $attributes Attribute bag.
	 * @param string               $key        Attribute key.
	 * @param string               $fallback    Fallback value.
	 * @return string
	 */
	private static function string_value( array $attributes, string $key, string $fallback = '' ): string {
		$value = $attributes[ $key ] ?? null;

		return is_scalar( $value ) ? (string) $value : $fallback;
	}

	/**
	 * Read an optional string attribute.
	 *
	 * @param array<string, mixed> $attributes Attribute bag.
	 * @param string               $key        Attribute key.
	 * @return string|null
	 */
	private static function nullable_string_value( array $attributes, string $key ): ?string {
		$value = $attributes[ $key ] ?? null;

		if ( ! is_scalar( $value ) || '' === $value ) {
			return null;
		}

		return (string) $value;
	}

	/**
	 * Read an array attribute.
	 *
	 * @param array<string, mixed> $attributes Attribute bag.
	 * @param string               $key        Attribute key.
	 * @return array<string, mixed>
	 */
	private static function array_value( array $attributes, string $key ): array {
		$value = $attributes[ $key ] ?? null;

		if ( ! is_array( $value ) ) {
			return array();
		}

		/** @var array<string, mixed> $value */
		return $value;
	}
}
