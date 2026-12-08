<?php
/**
 * Names of the Qdrant collections, namespaced per WordPress install.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds every Qdrant collection name of the plugin family, so that several
 * WordPress installs can share one Qdrant cluster without their points mixing.
 *
 * Why a collection per install, and not one shared collection with a "site"
 * field in the payload: point ids are not unique across installs (a summary is
 * stored under its post id), and with a shared collection every query would have
 * to remember the site filter. One forgotten filter would show one site's
 * private content to another, while a separate collection is isolated by its
 * name alone.
 *
 * The identifier is random and kept in an option, not derived from the domain:
 * a site that changes domain keeps its collections. It is created the first time
 * a name is asked for.
 *
 * Every plugin that owns a collection asks for it here, with a logical name such
 * as `planner_plan_item`; nothing else may spell a collection name.
 */
final class Collection_Names {

	/**
	 * Option holding the install's identifier.
	 */
	public const ID_OPTION = 'creator_assistant_hub_qdrant_namespace';

	/**
	 * What an identifier may look like, wherever it comes from.
	 */
	private const ID_PATTERN = '/^[a-z0-9]{4,32}$/';

	/**
	 * Identifier read during this request.
	 *
	 * @var string|null
	 */
	private static ?string $cached_id = null;

	/**
	 * Full collection name for a logical one.
	 *
	 * @param string $logical Name without the plugin prefix or the identifier,
	 *                        for example `hub_post_chunk` or `planner_plan_item`.
	 *
	 * @return string For example `creator_assistant_3f9a1c07b2e4_planner_plan_item`.
	 */
	public static function name( string $logical ): string {
		return 'creator_assistant_' . self::id() . '_' . $logical;
	}

	/**
	 * The identifier of this install, created on first use.
	 *
	 * Filterable so a site can point at the identifier of another one on purpose
	 * (a staging copy that reads the production collections, for instance).
	 *
	 * @return string
	 */
	public static function id(): string {
		if ( null === self::$cached_id ) {
			self::$cached_id = self::read_or_create();
		}

		/**
		 * Filters the identifier used in every Qdrant collection name.
		 *
		 * @param mixed $id Identifier of this install. Declared mixed on purpose: a filter can
		 *                 return anything, and anything but a valid identifier is ignored.
		 */
		$filtered = apply_filters( 'creator_assistant_hub_qdrant_namespace', self::$cached_id );

		return is_string( $filtered ) && 1 === preg_match( self::ID_PATTERN, $filtered ) ? $filtered : self::$cached_id;
	}

	/**
	 * Gives this install a new identifier, which leaves its current collections
	 * behind. Needed when a copy of the database (a staging site) would
	 * otherwise write into the collections of the original.
	 *
	 * @return string The new identifier.
	 */
	public static function regenerate(): string {
		$old = self::id();
		$new = self::generate();

		update_option( self::ID_OPTION, $new );
		self::forget_cached_id();

		/**
		 * Fires after the identifier changed. Every collection now has a new name
		 * and is empty: whoever fills one from the site's content starts again.
		 *
		 * @param string $new New identifier.
		 * @param string $old Previous identifier.
		 */
		do_action( 'creator_assistant_hub_qdrant_namespace_changed', $new, $old );

		return $new;
	}

	/**
	 * Drops the identifier remembered for this request. For tests and for
	 * regenerate().
	 *
	 * @return void
	 */
	public static function forget_cached_id(): void {
		self::$cached_id = null;
	}

	/**
	 * Reads the stored identifier, creating it when it is missing or malformed.
	 *
	 * @return string
	 */
	private static function read_or_create(): string {
		$missing = new \stdClass();
		$stored  = get_option( self::ID_OPTION, $missing );

		if ( is_string( $stored ) && 1 === preg_match( self::ID_PATTERN, $stored ) ) {
			return $stored;
		}

		$candidate = self::generate();

		if ( $missing === $stored ) {
			// add_option() does nothing when the option exists, so of two requests
			// that get here together the second keeps what the first stored; reading
			// it back makes both use the same identifier.
			add_option( self::ID_OPTION, $candidate );
			$winner = get_option( self::ID_OPTION, $candidate );

			return is_string( $winner ) && 1 === preg_match( self::ID_PATTERN, $winner ) ? $winner : $candidate;
		}

		// The option exists but is not an identifier.
		update_option( self::ID_OPTION, $candidate );

		return $candidate;
	}

	/**
	 * A new random identifier: 12 hexadecimal characters.
	 *
	 * @return string
	 */
	private static function generate(): string {
		return bin2hex( random_bytes( 6 ) );
	}
}
