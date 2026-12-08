<?php
/**
 * Registry of the add-on features that call OpenAI: each plugin declares its
 * own, Hub resolves the model of a call from it (OpenAi_Client::feature()),
 * and Hub Pro offers a model choice for each one.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Clients;

use CreatorAssistantHub\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collects and validates the features declared on the
 * creator_assistant_hub_openai_features filter.
 */
final class OpenAi_Features {

	/**
	 * Capabilities a feature can require on top of text generation.
	 *
	 * Design decision: the names follow the WordPress AI Client where it has
	 * one (image_generation is its capability, structured_output its
	 * outputSchema option), so the same features can one day be registered in
	 * the AI plugin too. streaming has no equivalent there yet.
	 */
	const CAPABILITIES = array( 'structured_output', 'streaming', 'image_generation' );

	/**
	 * Features of this request, keyed by id; null until first read.
	 *
	 * @var array<string, array{label: string, plugin: string, profile: string, capabilities: string[], image_model: string, used_by: string[], selectable: bool}>|null
	 */
	private static $features = null;

	/**
	 * Every valid feature declared by the active plugins.
	 *
	 * Design decision: a filter, not a register() method, like the other
	 * registries of Hub (creator_assistant_hub_vectorizers): an add-on running
	 * with an older Hub adds a filter nobody reads, and nothing breaks. The
	 * filter is read on first use, never at load time, because the labels are
	 * translated; it is read once per request, so add-ons add it in their
	 * init, before any call to OpenAI.
	 *
	 * @return array<string, array{label: string, plugin: string, profile: string, capabilities: string[], image_model: string, used_by: string[], selectable: bool}>
	 */
	public static function all(): array {
		if ( null !== self::$features ) {
			return self::$features;
		}

		/**
		 * Filters the features that call OpenAI, keyed by id.
		 *
		 * The id is made of characters sanitize_key() keeps and starts with the
		 * short name of the plugin (links_plan, planner_pro_cover_image): Hub Pro
		 * saves the model chosen for each id.
		 *
		 * @param array $features Each entry: 'label' (string, translated), 'plugin' (string,
		 *                        translated name of the plugin), 'profile' (optional, Hub profile
		 *                        to start from, default 'reasoning'), 'capabilities' (optional,
		 *                        any of 'structured_output', 'streaming', 'image_generation'),
		 *                        'image_model' (optional, default image model of an
		 *                        image_generation feature), 'used_by' (optional, translated
		 *                        sentences naming other plugins that use the same feature).
		 */
		// A third-party filter can return anything: the type is mixed, and normalize() keeps only valid entries.
		/** @var mixed $declared */ // phpcs:ignore Generic.Commenting.DocComment.MissingShort -- Inline type, no description.
		$declared = apply_filters( 'creator_assistant_hub_openai_features', array() );

		self::$features = self::normalize( is_array( $declared ) ? $declared : array() );

		return self::$features;
	}

	/**
	 * One feature.
	 *
	 * @param string $id Id of the feature.
	 *
	 * @return array{label: string, plugin: string, profile: string, capabilities: string[], image_model: string, used_by: string[], selectable: bool}|null
	 *         Null when no active plugin declared it.
	 */
	public static function get( string $id ): ?array {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * Forgets the features read in this request, so the filter is read again.
	 * For the tests.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$features = null;
	}

	/**
	 * Keeps the valid entries of a filter result, with every key set.
	 *
	 * Design decision: an entry with an unknown capability is kept, so its calls
	 * still use its profile, but marked not selectable: Hub Pro could not tell
	 * which models meet that requirement, and offering one that does not would
	 * break the call.
	 *
	 * @param array<mixed> $declared Filter result.
	 *
	 * @return array<string, array{label: string, plugin: string, profile: string, capabilities: string[], image_model: string, used_by: string[], selectable: bool}>
	 */
	private static function normalize( array $declared ): array {
		$features = array();

		foreach ( $declared as $id => $entry ) {
			if ( ! is_string( $id ) || '' === $id || sanitize_key( $id ) !== $id ) {
				Plugin::log( '[creator-assistant-hub] OpenAi_Features: dropped a feature with an invalid id.' );
				continue;
			}

			if ( ! is_array( $entry ) || ! self::is_text( $entry['label'] ?? null ) || ! self::is_text( $entry['plugin'] ?? null ) ) {
				Plugin::log( '[creator-assistant-hub] OpenAi_Features: dropped feature ' . $id . ' without a label or a plugin.' );
				continue;
			}

			$capabilities = isset( $entry['capabilities'] ) && is_array( $entry['capabilities'] )
				? array_values( array_filter( $entry['capabilities'], array( __CLASS__, 'is_text' ) ) )
				: array();
			$unknown      = array_diff( $capabilities, self::CAPABILITIES );

			if ( array() !== $unknown ) {
				Plugin::log( '[creator-assistant-hub] OpenAi_Features: feature ' . $id . ' requires unknown capabilities (' . implode( ', ', $unknown ) . '), so its model cannot be chosen.' );
			}

			$features[ $id ] = array(
				'label'        => $entry['label'],
				'plugin'       => $entry['plugin'],
				'profile'      => self::is_text( $entry['profile'] ?? null ) ? $entry['profile'] : 'reasoning',
				'capabilities' => $capabilities,
				'image_model'  => self::is_text( $entry['image_model'] ?? null ) ? $entry['image_model'] : '',
				'used_by'      => isset( $entry['used_by'] ) && is_array( $entry['used_by'] )
					? array_values( array_filter( $entry['used_by'], array( __CLASS__, 'is_text' ) ) )
					: array(),
				'selectable'   => array() === $unknown,
			);
		}

		return $features;
	}

	/**
	 * Whether a value is a non-empty string.
	 *
	 * @param mixed $value Any value.
	 *
	 * @return bool
	 */
	private static function is_text( $value ): bool {
		return is_string( $value ) && '' !== $value;
	}
}
