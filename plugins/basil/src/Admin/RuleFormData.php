<?php
/**
 * Rule-form values and canonical attribute conversion.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Admin;

use BasilCache\Rules\Rule;
use BasilCache\Rules\RuleValidationException;
use JsonException;

/**
 * Retains individually sanitized form fields across validation failures.
 */
final class RuleFormData {

	/**
	 * Create one complete form value object.
	 *
	 * @param string $id             Existing rule UUID or an empty string.
	 * @param string $name           Display name field.
	 * @param bool   $enabled        Enabled checkbox state.
	 * @param string $priority       Signed integer field.
	 * @param string $action         Cache or bypass action field.
	 * @param string $profile_type   Named or custom profile type.
	 * @param string $server_ttl     Custom server TTL or never.
	 * @param string $browser_ttl    Custom browser max-age.
	 * @param string $match_json     Match-tree JSON field.
	 * @param bool   $unless_enabled Whether an exclusion tree is enabled.
	 * @param string $unless_json    Exclusion-tree JSON field.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $name,
		public readonly bool $enabled,
		public readonly string $priority,
		public readonly string $action,
		public readonly string $profile_type,
		public readonly string $server_ttl,
		public readonly string $browser_ttl,
		public readonly string $match_json,
		public readonly bool $unless_enabled,
		public readonly string $unless_json
	) {
	}

	/**
	 * Return safe defaults for a new cache rule.
	 */
	public static function defaults(): self {
		return new self(
			'',
			'',
			true,
			'0',
			Rule::ACTION_CACHE,
			'lite',
			'3600',
			'0',
			self::encode_tree(
				array(
					'operator'   => 'all',
					'conditions' => array(
						array(
							'type'    => 'path',
							'pattern' => '/*',
						),
					),
				)
			),
			false,
			self::encode_tree(
				array(
					'operator'   => 'any',
					'conditions' => array(
						array(
							'type'    => 'path',
							'pattern' => '/private*',
						),
					),
				)
			)
		);
	}

	/**
	 * Convert one canonical stored rule back into editable fields.
	 *
	 * @param Rule $rule Canonical stored rule.
	 */
	public static function from_rule( Rule $rule ): self {
		$profile_type = is_array( $rule->profile )
			&& isset( $rule->profile['type'] )
			&& is_string( $rule->profile['type'] )
			? $rule->profile['type']
			: 'lite';
		$server_ttl   = is_array( $rule->profile )
			&& array_key_exists( 'server_ttl', $rule->profile )
			&& ( is_int( $rule->profile['server_ttl'] ) || null === $rule->profile['server_ttl'] )
			? $rule->profile['server_ttl']
			: 3600;
		$browser_ttl  = is_array( $rule->profile )
			&& isset( $rule->profile['browser_ttl'] )
			&& is_int( $rule->profile['browser_ttl'] )
			? $rule->profile['browser_ttl']
			: 0;

		return new self(
			$rule->id,
			$rule->name,
			$rule->enabled,
			(string) $rule->priority,
			$rule->action,
			$profile_type,
			null === $server_ttl ? 'never' : (string) $server_ttl,
			(string) $browser_ttl,
			self::encode_tree( $rule->match_tree ),
			null !== $rule->unless_tree,
			self::encode_tree(
				$rule->unless_tree ?? array(
					'operator'   => 'any',
					'conditions' => array(
						array(
							'type'    => 'path',
							'pattern' => '/private*',
						),
					),
				)
			)
		);
	}

	/**
	 * Decode nested fields and build attributes for the repository validator.
	 *
	 * @return array<string, mixed>
	 * @throws RuleValidationException When a tree is not valid JSON object data.
	 */
	public function attributes(): array {
		$profile = null;
		if ( Rule::ACTION_BYPASS !== $this->action ) {
			$profile = 'custom' === $this->profile_type
				? array(
					'type'        => $this->profile_type,
					'server_ttl'  => $this->server_ttl,
					'browser_ttl' => $this->browser_ttl,
				)
				: $this->profile_type;
		}

		return array(
			'name'     => $this->name,
			'enabled'  => $this->enabled,
			'priority' => $this->priority,
			'action'   => $this->action,
			'profile'  => $profile,
			'match'    => $this->decode_tree( $this->match_json, 'rule.match' ),
			'unless'   => $this->unless_enabled
				? $this->decode_tree( $this->unless_json, 'rule.unless' )
				: null,
		);
	}

	/**
	 * Decode one bounded JSON object without accepting scalar or list roots.
	 *
	 * @param string $json Form field JSON.
	 * @param string $path Validator field path.
	 * @return array<string, mixed>
	 * @throws RuleValidationException When decoding fails.
	 */
	private function decode_tree( string $json, string $path ): array {
		if ( '' === $json || 65535 < strlen( $json ) ) {
			throw RuleValidationException::for_field(
				esc_html( $path ),
				'must contain bounded JSON'
			);
		}

		try {
			$tree = json_decode( $json, true, 16, JSON_THROW_ON_ERROR );
		} catch ( JsonException ) {
			throw RuleValidationException::for_field(
				esc_html( $path ),
				'must contain valid JSON'
			);
		}

		if ( ! is_array( $tree ) || array_is_list( $tree ) ) {
			throw RuleValidationException::for_field(
				esc_html( $path ),
				'must contain a JSON object'
			);
		}

		return $tree;
	}

	/**
	 * Encode canonical tree data for an escaped textarea value.
	 *
	 * @param array<string, mixed> $tree Canonical expression tree.
	 */
	private static function encode_tree( array $tree ): string {
		$json = wp_json_encode(
			$tree,
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);

		return false === $json ? '{}' : $json;
	}
}
