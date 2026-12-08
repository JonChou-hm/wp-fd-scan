<?php
/**
 * Local storage for the product license — kept entirely separate from the BYOK
 * key vault.
 *
 * This holds the ABDS product license key, the last known-good status from the
 * license server, and a stable per-install site instance hash. It reuses the
 * same encryption class as the vault (ABDS_SEO_AI_Crypto over wp_salt('auth'))
 * but its OWN options — never the provider vault's records — because a license
 * key and a user's BYOK provider key are two different credentials with
 * different trust models, and the brief requires they never mix.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * License key + status + instance storage.
 */
class ABDS_SEO_License_Store {

	/**
	 * Encrypted license key.
	 */
	const OPTION_KEY = 'abds_seo_license_key';

	/**
	 * Cached last-known status from the server.
	 */
	const OPTION_STATUS = 'abds_seo_license_status';

	/**
	 * Stable per-install site instance hash (distinguishes dev/staging/prod
	 * behind one domain). Random, generated once, holds no sensitive data.
	 */
	const OPTION_INSTANCE = 'abds_seo_license_instance';

	/**
	 * Version-gate for maybe_heal_instance_hash() below. Bumped only if a
	 * future change needs every site to re-run the self-heal once more.
	 */
	const HEAL_VERSION_OPTION = 'abds_seo_identity_heal_version';

	/**
	 * Current self-heal revision.
	 */
	const HEAL_VERSION = '1';

	/**
	 * Crypto (lazily built).
	 *
	 * @var ABDS_SEO_AI_Crypto|null
	 */
	protected $crypto;

	/**
	 * HTTP transport for the license client the instance-hash migration
	 * builds internally (injectable for tests; default null lets
	 * ABDS_SEO_License_Client fall back to wp_remote_post itself).
	 *
	 * @var callable|null
	 */
	protected $transport;

	/**
	 * Constructor.
	 *
	 * @param callable|null $transport HTTP transport override (tests only).
	 */
	public function __construct( ?callable $transport = null ) {
		$this->transport = $transport;
	}

	/**
	 * Encrypts and stores the license key.
	 *
	 * @param string $key Raw license key.
	 * @return bool
	 */
	public function store_key( string $key ): bool {
		return update_option( self::OPTION_KEY, $this->crypto()->encrypt( $key ), false );
	}

	/**
	 * Returns the decrypted license key, or '' when none/undecryptable.
	 *
	 * @return string
	 */
	public function get_key(): string {
		$blob = (string) get_option( self::OPTION_KEY, '' );
		if ( '' === $blob ) {
			return '';
		}

		return $this->crypto()->decrypt( $blob ) ?? '';
	}

	/**
	 * Whether a decryptable key is stored.
	 *
	 * @return bool
	 */
	public function has_key(): bool {
		return '' !== $this->get_key();
	}

	/**
	 * Masked key for display (never the raw value).
	 *
	 * @return string
	 */
	public function get_masked(): string {
		$key = $this->get_key();
		return '' === $key ? '' : ABDS_SEO_AI_Crypto::mask_key( $key );
	}

	/**
	 * Deletes the key and the cached status.
	 *
	 * @return bool
	 */
	public function delete_key(): bool {
		$this->clear_status();
		return delete_option( self::OPTION_KEY );
	}

	/**
	 * The cached license status, or an empty default.
	 *
	 * @return array
	 */
	public function get_status(): array {
		$status = get_option( self::OPTION_STATUS, array() );
		return is_array( $status ) ? $status : array();
	}

	/**
	 * Stores the cached license status.
	 *
	 * @param array $status Status payload.
	 */
	public function set_status( array $status ): void {
		update_option( self::OPTION_STATUS, $status, false );
	}

	/**
	 * Clears the cached status.
	 */
	public function clear_status(): void {
		delete_option( self::OPTION_STATUS );
	}

	/**
	 * Caches a definitive server verdict as the new last-known-good status,
	 * stamping the successful check time. Callers must only pass a verdict that
	 * is NOT a transport error — a failed check must leave the last good status
	 * (and its checked_at) untouched, which is what the grace period relies on.
	 *
	 * @param array $verdict A verdict from ABDS_SEO_License_Response::parse.
	 */
	public function cache_verdict( array $verdict ): void {
		$this->set_status(
			array(
				'status'       => (string) ( $verdict['status'] ?? '' ),
				'tier'         => $verdict['tier'] ?? null,
				'expires_at'   => $verdict['expires_at'] ?? null,
				'max_sites'    => $verdict['max_sites'] ?? null,
				'active_sites' => $verdict['active_sites'] ?? null,
				'checked_at'   => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * The stable site instance hash — now the cross-product ABDS_Site_Identity
	 * value, not a private-to-this-plugin one (see that class's docblock: a
	 * site running both this plugin and ABDS SEO Pro used to mint TWO
	 * independent random hashes for one physical site, silently burning two
	 * activation slots on the license server for it instead of one).
	 *
	 * @return string 64-char hex.
	 */
	public function instance_hash(): string {
		$this->maybe_migrate_instance_hash();

		return ABDS_Site_Identity::get_hash();
	}

	/**
	 * Runs instance_hash()'s one-time self-heal at most once per
	 * HEAL_VERSION per site. Hooked unconditionally to plugins_loaded —
	 * frontend requests included, this plugin has no admin-only boot path —
	 * so it must be cheap on every request, not just idempotent.
	 *
	 * HEAL_VERSION_OPTION is autoloaded (the WordPress default for
	 * update_option() when no $autoload argument is given), so the
	 * early-return on an already-healed site costs nothing beyond the
	 * single autoload query every other option already rides in. That
	 * matters because instance_hash() itself is NOT free to call on every
	 * request: it reads ABDS_Site_Identity::OPTION and OPTION_INSTANCE,
	 * both deliberately non-autoloaded (a license instance hash has no
	 * business being loaded into every request's option cache), so each
	 * used to cost a real, separate DB query on every anonymous frontend
	 * hit when this ran unconditionally — despite readme.txt's promise
	 * that this plugin never slows down the front end.
	 */
	public static function maybe_heal_instance_hash(): void {
		if ( get_option( self::HEAL_VERSION_OPTION ) === self::HEAL_VERSION ) {
			return;
		}

		( new self() )->instance_hash();
		update_option( self::HEAL_VERSION_OPTION, self::HEAL_VERSION );
	}

	/**
	 * One-time migration for a site that already generated its own private
	 * OPTION_INSTANCE hash before this plugin started sharing
	 * ABDS_Site_Identity's cross-product one.
	 *
	 * Symmetric with ABDS_License_Client_V2::maybe_migrate_instance_hash() (the
	 * ABDS SEO Pro add-on's own copy) on purpose: WordPress.org staggers
	 * plugin updates by hours, and the free plugin's own update goes
	 * through that queue while the Pro add-on's update is delivered
	 * instantly from the cabinet — so "Pro updates first, free updates
	 * hours later" is not a rare edge case, it is the NORMAL rollout order
	 * on a real site running both. Before this symmetric branch existed,
	 * whichever of the two updated SECOND found the shared identity
	 * already claimed by the other and just gave up (the old early-return
	 * below) — silently leaving its own now-orphaned old hash's real,
	 * currently-active slot on the server never released. Update order
	 * must not matter; only one of the two migrations needs to release+
	 * reactivate, and it must be whichever one runs second, regardless of
	 * which plugin that happens to be.
	 *
	 * Idempotent either way: the old option is always gone by the time this
	 * returns, so a second call on either branch is a no-op.
	 *
	 * The release+reactivate branch also nudges the Pro add-on to recheck
	 * its own separate cached status, if it's present — confirmed live
	 * that without this, Pro's cache stays pinned at its own earlier failed
	 * activation (site_limit_reached) even after the server-side row is
	 * fixed, until Pro's own twice-daily cron eventually catches up.
	 */
	protected function maybe_migrate_instance_hash(): void {
		$old = (string) get_option( self::OPTION_INSTANCE, '' );
		if ( '' === $old ) {
			return;
		}

		$shared = (string) get_option( ABDS_Site_Identity::OPTION, '' );

		if ( '' === $shared ) {
			update_option( ABDS_Site_Identity::OPTION, $old, false );
			delete_option( self::OPTION_INSTANCE );
			return;
		}

		if ( $shared === $old ) {
			delete_option( self::OPTION_INSTANCE );
			return;
		}

		// Someone else (the Pro add-on, on a real site) already won the race
		// and became the shared identity first. My own old hash is now
		// orphaned -- release whatever slot it holds before adopting the
		// shared one, and reactivate under that shared hash immediately, so
		// this site is never left holding zero claimed slots in between.
		// The old option must be deleted BEFORE either HTTP call below:
		// ABDS_SEO_License_Client::deactivate_hash()/activate() both read
		// $this->store->instance_hash() internally (for entirely correct,
		// unrelated reasons), which re-enters this same method -- deleting
		// the option first makes that nested call a harmless no-op instead
		// of an infinite loop.
		$key = $this->get_key();
		delete_option( self::OPTION_INSTANCE );

		if ( '' === $key ) {
			return;
		}

		$client = new ABDS_SEO_License_Client( $this, $this->transport );
		$client->deactivate_hash( $key, $old );
		$verdict = $client->activate( $key );

		if ( empty( $verdict['transport_error'] ) ) {
			$this->cache_verdict( $verdict );
		}

		// Any other ABDS add-on active on this site keeps its OWN separate
		// cached status (e.g. abds_seo_pro_license_status, read by
		// abds_seo_effective_tier) — this reactivation just changed which
		// hash actually holds THIS product's slot on the server, but
		// another product's client has no way to know that happened. Left
		// alone, its cache stays pinned at whatever it last saw (confirmed
		// live for ABDS SEO Pro: still "site_limit_reached" from its own
		// update, even after the server-side row and this plugin's own
		// cache were both already fixed) until its own twice-daily cron
		// eventually re-checks — hours away on a real site, which is
		// exactly the kind of delay this whole fix exists to avoid.
		//
		// Fired as an event, not the function_exists( 'abds_seo_pro_recheck' )
		// call this used to be: this free plugin must not know the name, or
		// even the existence, of whichever add-ons happen to be installed.
		// Each add-on owns the coupling by subscribing to this event name
		// itself, in its own boot — today that's ABDS SEO Pro's
		// abds_seo_pro_recheck() and ABDS Connect Pro's
		// abds_connect_pro_recheck() (the latter listens defensively, even
		// though its own licence is an entirely separate product).
		//
		// @param string $old    The released, now-orphaned per-product hash.
		// @param string $shared The shared ABDS_Site_Identity hash just adopted.
		do_action( 'abds_site_identity_migrated', $old, $shared ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- deliberately abds_, not abds_seo_: shared across every ABDS product, matching ABDS_Site_Identity's own naming for the same reason.
	}

	/**
	 * Lazily-built crypto over the site's auth salt — the same derivation the
	 * BYOK vault uses, but applied to this store's own options.
	 *
	 * @return ABDS_SEO_AI_Crypto
	 */
	protected function crypto(): ABDS_SEO_AI_Crypto {
		if ( null === $this->crypto ) {
			$this->crypto = new ABDS_SEO_AI_Crypto( hash( 'sha256', wp_salt( 'auth' ), true ) );
		}

		return $this->crypto;
	}
}
