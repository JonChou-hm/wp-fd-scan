<?php
/**
 * License lifecycle: activation, heartbeat cron, plan/credits cache.
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_License {

	/**
	 * HARD, non-recoverable failure codes returned by the server (403 body
	 * `{ code: ... }`). When we see one of these, the account/license truly no
	 * longer exists (or was revoked/suspended) on the backend, so the plugin
	 * MUST self-deactivate locally — otherwise it would keep showing "activated"
	 * forever even though the backend has nothing for this site.
	 *
	 * Everything NOT in this list (network timeouts, 5xx, subscription lapses,
	 * unknown errors) is treated as SOFT/transient: we keep the stored license
	 * and just mark the site as not-entitled so paying customers aren't punished
	 * by a temporary outage.
	 */
	const HARD_FAILURE_CODES = array(
		'license_unknown',
		'license_revoked',
		'license_suspended',
		'license_inactive',
		'account_missing',
		'account_suspended',
	);

	/** @var TryVue_API_Client */
	private $api;

	public function __construct( TryVue_API_Client $api ) {
		$this->api = $api;
		add_action( 'tryvue_heartbeat', array( $this, 'heartbeat' ) );
	}


	public function is_active(): bool {
		return '' !== get_option( 'tryvue_license_key', '' ) && '' !== get_option( 'tryvue_license_secret', '' );
	}

	/**
	 * How long a heartbeat may block, given WHO is waiting for it.
	 *
	 * The heartbeat is a synchronous outbound HTTP call, and several storefront
	 * paths trigger one opportunistically: {@see can_generate()} when no
	 * verified snapshot exists, and {@see service_paused()} once a minute while
	 * paused, on ANY page view. With the client's default 65-second budget, a
	 * slow or unreachable API turns into a shopper staring at a blank product
	 * page — and, worse, a PHP-FPM worker held hostage for over a minute. A few
	 * of those per minute is all it takes to saturate a small pool and take the
	 * whole store down over what is only a status refresh.
	 *
	 * So the budget follows the context: admin screens, WP-CLI and cron are
	 * background work where correctness beats latency and the full window is
	 * right; a storefront request gets a short one and simply keeps using the
	 * last verified snapshot when the API does not answer in time. Nothing is
	 * lost by giving up early — the cron heartbeat, the signed `/sync` push and
	 * the next page view all re-try.
	 */
	private function context_timeout(): int {
		$background = is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI );
		return $background ? 65 : self::FRONTEND_TIMEOUT;
	}

	/** Seconds a storefront-triggered heartbeat may block before we give up. */
	const FRONTEND_TIMEOUT = 8;

	/* ── Tamper-resistant status cache ──────────────────────────────────────
	 *
	 * The cached heartbeat snapshot (tryvue_status) is what unlocks every
	 * client-side feature gate. To stop a casual wp_options edit (e.g.
	 * update_option('tryvue_status', ['valid' => true, …])) from unlocking the
	 * UI, every write is signed with an HMAC keyed on the license secret + the
	 * site's auth salt, and every read verifies it. An unsigned / forged
	 * snapshot reads back as EMPTY → all gates fail closed.
	 *
	 * This is defense-in-depth, not the security boundary: the server remains
	 * the authoritative gate (every /generate is HMAC-signed and re-checked
	 * against a live subscription), so even a perfectly forged local cache can
	 * never produce a single generation.
	 */

	/** HMAC key for the local status signature (license secret + WP auth salt). */
	private function status_sign_key(): string {
		return (string) get_option( 'tryvue_license_secret', '' ) . wp_salt( 'auth' );
	}

	/** Compute the integrity signature for a status payload (without its sig). */
	private function status_signature( array $status ): string {
		unset( $status['sig'] );
		ksort( $status );
		return hash_hmac( 'sha256', wp_json_encode( $status ), $this->status_sign_key() );
	}

	/** Attach an integrity signature and persist the status snapshot. */
	private function store_status( array $status ): void {
		$status['sig'] = $this->status_signature( $status );
		update_option( 'tryvue_status', $status, false );
	}

	/**
	 * Activate the plugin.
	 *
	 * Primary model: the shop owner signs in with their TryVue account
	 * (email + password) — they must have an active subscription on
	 * app.tryvue.io. A license key (TV-…) is also accepted for re-installs.
	 *
	 * SECURITY — activating a license KEY on a site that has never been bound
	 * before requires a 6-digit code emailed to the account owner. A license
	 * key alone proves nothing: it sits in plain text in wp_options, so anyone
	 * who can read the database (host, agency, leaked backup) would otherwise
	 * be able to run a second store on someone else's credits. The server
	 * answers `confirmation_required`; we surface that verbatim so the settings
	 * screen can ask for the code and call this again with $confirmation_code.
	 *
	 * @param string $email             TryVue account email (or a TV-… license key in this field).
	 * @param string $password          TryVue account password (empty when using a license key).
	 * @param string $confirmation_code 6-digit code from the owner's email (license-key path only).
	 * @return array|WP_Error
	 */
	public function activate( string $email, string $password = '', string $confirmation_code = '' ) {
		$body  = array( 'domain' => $this->api->get_domain() );
		$email = trim( $email );

		if ( '' === $password && preg_match( '/^(TV|TRYVUE)-/i', $email ) ) {
			// Re-install / site move with an existing license key.
			$body['licenseKey'] = $email;
			if ( '' !== trim( $confirmation_code ) ) {
				$body['confirmationCode'] = preg_replace( '/\D/', '', $confirmation_code );
			}
		} else {
			// Account login (email + password).
			$body['email']    = $email ? $email : get_option( 'admin_email' );
			$body['password'] = $password;
		}

		$result = $this->api->post_public( '/license/activate', $body );
		if ( is_wp_error( $result ) ) {
			// Re-code the ownership-confirmation responses so the admin screen
			// can branch on them instead of string-matching an English message.
			$data = $result->get_error_data();
			$code = isset( $data['data']['code'] ) ? $data['data']['code'] : '';
			if ( in_array( $code, array( 'confirmation_required', 'confirmation_invalid', 'confirmation_expired' ), true ) ) {
				return new WP_Error( 'tryvue_' . $code, $result->get_error_message(), $data );
			}
			return $result;
		}

		if ( empty( $result['licenseKey'] ) || empty( $result['licenseSecret'] ) ) {
			$message = isset( $result['message'] ) ? $result['message'] : __( 'Activation failed.', 'mirrolo-virtual-try-on-for-woocommerce' );
			return new WP_Error( 'tryvue_activation_failed', $message );
		}

		update_option( 'tryvue_license_key', sanitize_text_field( $result['licenseKey'] ), false );
		update_option( 'tryvue_license_secret', sanitize_text_field( $result['licenseSecret'] ), false );
		update_option( 'tryvue_plan', isset( $result['plan'] ) ? $result['plan'] : array(), false );
		update_option( 'tryvue_account_email', isset( $result['account']['email'] ) ? $result['account']['email'] : '', false );
		delete_option( 'tryvue_deactivation_reason' ); // fresh, valid activation

		$this->heartbeat(); // refresh credits immediately
		return $result;

	}

	/**
	 * ── One-click "Connect your store" onboarding ────────────────────────────
	 *
	 * Zero copy-paste activation. The shop owner clicks one button; we start a
	 * connect session on the server, send them to the portal to sign up + buy a
	 * plan, and once payment lands the plugin silently claims its license here.
	 */

	/**
	 * Start a connect session. Returns [ 'connectId' => …, 'portalUrl' => … ]
	 * on success, or WP_Error. The connectId is stashed locally so the return
	 * handler can claim the license once checkout completes.
	 *
	 * @param string $return_url Where the portal should send the owner back to.
	 * @return array|WP_Error
	 */
	public function start_connect( string $return_url ) {
		$result = $this->api->post_public( '/license/connect/start', array(
			'domain'    => $this->api->get_domain(),
			'returnUrl' => $return_url,
		) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( empty( $result['connectId'] ) || empty( $result['portalUrl'] ) ) {
			return new WP_Error( 'tryvue_connect_failed', __( 'Could not start the connection. Please try again.', 'mirrolo-virtual-try-on-for-woocommerce' ) );
		}
		update_option( 'tryvue_connect_id', sanitize_text_field( $result['connectId'] ), false );
		return $result;
	}

	/** The pending connect session id (if a connect flow is in progress). */
	public function pending_connect_id(): string {
		return (string) get_option( 'tryvue_connect_id', '' );
	}

	/**
	 * Claim the license for a pending connect session. Called when the shop
	 * owner returns from the portal after buying a plan.
	 *
	 * Returns:
	 *   - array with 'status' => 'ready' + full activation payload on success
	 *     (license is stored + a heartbeat is run, exactly like activate()).
	 *   - array with 'status' => 'pending' if checkout hasn't completed yet.
	 *   - WP_Error on a hard failure.
	 *
	 * @return array|WP_Error
	 */
	public function claim_connect() {
		$connect_id = $this->pending_connect_id();
		if ( '' === $connect_id ) {
			return new WP_Error( 'tryvue_no_connect', __( 'No connection in progress.', 'mirrolo-virtual-try-on-for-woocommerce' ) );
		}

		$result = $this->api->post_public( '/license/connect/claim', array(
			'connectId' => $connect_id,
			'domain'    => $this->api->get_domain(),
		) );
		if ( is_wp_error( $result ) ) {
			// A 404 means the session no longer exists on the server (expired
			// after 60 min, or already claimed once). Surface a dedicated code
			// so the admin UI can clear the stale pending state and let the
			// owner start a fresh connect instead of retrying forever.
			$data = $result->get_error_data();
			if ( is_array( $data ) && isset( $data['status'] ) && 404 === (int) $data['status'] ) {
				return new WP_Error(
					'tryvue_connect_expired',
					__( 'The connection session expired. Please click "Connect your store" to start again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
					$data
				);
			}
			return $result;
		}

		$status = isset( $result['status'] ) ? $result['status'] : '';
		if ( 'pending' === $status ) {
			return array( 'status' => 'pending' );
		}

		$payload = isset( $result['result'] ) && is_array( $result['result'] ) ? $result['result'] : array();
		if ( empty( $payload['licenseKey'] ) || empty( $payload['licenseSecret'] ) ) {
			return new WP_Error( 'tryvue_connect_incomplete', __( 'The connection is not ready yet. Please try again in a moment.', 'mirrolo-virtual-try-on-for-woocommerce' ) );
		}

		// Store credentials exactly like activate() and confirm with a heartbeat.
		update_option( 'tryvue_license_key', sanitize_text_field( $payload['licenseKey'] ), false );
		update_option( 'tryvue_license_secret', sanitize_text_field( $payload['licenseSecret'] ), false );
		update_option( 'tryvue_plan', isset( $payload['plan'] ) ? $payload['plan'] : array(), false );
		update_option( 'tryvue_account_email', isset( $payload['account']['email'] ) ? $payload['account']['email'] : '', false );
		delete_option( 'tryvue_deactivation_reason' );
		delete_option( 'tryvue_connect_id' );

		$this->heartbeat();
		return array( 'status' => 'ready', 'result' => $payload );
	}

	public function deactivate(): void {

		// Best-effort: tell the server to unbind this domain (ignore failures).
		$this->api->post( '/license/deactivate', array( 'domain' => $this->api->get_domain() ) );
		$this->clear_local_state();
	}

	/**
	 * Wipe all locally-stored activation state.
	 *
	 * Used both by an explicit admin "Deactivate" and by the automatic
	 * self-deactivation path (see {@see heartbeat()}) when the backend reports a
	 * HARD failure — so `is_active()` becomes false and the admin honestly falls
	 * back to the activation form instead of pretending to be activated.
	 *
	 * @param string $reason Optional machine-readable reason (e.g. license_unknown)
	 *                       surfaced to the admin so the shop owner knows why.
	 */
	private function clear_local_state( string $reason = '' ): void {
		delete_option( 'tryvue_license_key' );
		delete_option( 'tryvue_license_secret' );
		delete_option( 'tryvue_plan' );
		delete_option( 'tryvue_status' );
		if ( '' !== $reason ) {
			update_option( 'tryvue_deactivation_reason', $reason, false );
		} else {
			delete_option( 'tryvue_deactivation_reason' );
		}
	}

	/**
	 * Human-readable message for the last automatic self-deactivation, or '' if
	 * the plugin was not auto-deactivated. Cleared on a successful re-activation.
	 */
	public function get_deactivation_reason(): string {
		$code = (string) get_option( 'tryvue_deactivation_reason', '' );
		if ( '' === $code ) {
			return '';
		}
		$map = array(
			'license_unknown'   => __( 'This site is no longer registered on TryVue. Sign in again to re-activate.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'license_revoked'   => __( 'The license for this site was revoked. Contact support or sign in with an active account.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'license_suspended' => __( 'The license for this site is suspended. Please contact TryVue support.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'license_inactive'  => __( 'The license for this site is no longer active. Sign in again to re-activate.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'account_missing'   => __( 'Your TryVue account no longer exists. Create an account and choose a plan to re-activate.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'account_suspended' => __( 'Your TryVue account is suspended. Please contact TryVue support.', 'mirrolo-virtual-try-on-for-woocommerce' ),
		);
		return $map[ $code ] ?? __( 'This site was deactivated because it is no longer valid on TryVue. Please sign in again.', 'mirrolo-virtual-try-on-for-woocommerce' );
	}

	/**
	 * Heartbeat (twice daily cron + manual): syncs plan, credits, status.
	 *
	 * ENTERPRISE ACTIVATION POLICY — the server is the single source of truth:
	 *   • On a HARD failure (license/account gone, revoked, suspended — a stable
	 *     `code` in the 403 body), we WIPE local activation so the plugin stops
	 *     working and shows the activation form. This is what fixes "deleted the
	 *     user but the plugin still shows activated".
	 *   • On a SOFT/transient failure (network, 5xx, unknown), we KEEP the license
	 *     and only mark the site not-entitled, so a momentary outage never
	 *     nukes a paying customer's activation.
	 *
	 * @return array|WP_Error
	 */
	public function heartbeat( ?int $timeout = null ) {
		if ( ! $this->is_active() ) {
			return new WP_Error( 'tryvue_not_activated', 'Not activated' );
		}
		$result = $this->api->post( '/license/heartbeat', array(), $timeout ?? $this->context_timeout() );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			$code = '';
			if ( is_array( $data ) && isset( $data['data'] ) && is_array( $data['data'] ) && isset( $data['data']['code'] ) ) {
				$code = (string) $data['data']['code'];
			}

			// HARD failure → the backend truly has nothing for this site anymore.
			// Self-deactivate locally so we honestly reflect the live backend.
			if ( '' !== $code && in_array( $code, self::HARD_FAILURE_CODES, true ) ) {
				$this->clear_local_state( $code );
				return $result;
			}

			// SOFT/transient failure → keep the license, just degrade to not-entitled.
			$status              = $this->get_status();
			$status['lastError'] = $result->get_error_message();
			$status['valid']     = false;
			$status['entitled']  = false;
			$this->store_status( $status );
			return $result;
		}


		// "entitled" is the AUTHORITATIVE server flag: the account has a live
		// subscription right now. The plugin only works while this is true —
		// a valid license key alone (or leftover credits) is NOT enough.
		$entitled = ! empty( $result['entitled'] );

		// AUTHORITATIVE per-package entitlements (backend-driven): which niche
		// modules this package unlocks + whether the standalone page is allowed.
		// The server sends these both at the top level and inside plan; prefer
		// the plan copy, fall back to the top level, then to a safe default.
		$entitlements = array();
		if ( isset( $result['plan']['entitlements'] ) && is_array( $result['plan']['entitlements'] ) ) {
			$entitlements = $result['plan']['entitlements'];
		} elseif ( isset( $result['entitlements'] ) && is_array( $result['entitlements'] ) ) {
			$entitlements = $result['entitlements'];
		}
		$entitlements = $this->normalize_entitlements( $entitlements );

		$this->store_status( array(
			'valid'        => 'ACTIVE' === ( $result['status'] ?? '' ) && $entitled,
			'entitled'     => $entitled,
			'subscription' => isset( $result['subscription'] ) && is_array( $result['subscription'] ) ? $result['subscription'] : array(),
			'credits'      => (int) ( $result['credits'] ?? 0 ),
			'byok'         => isset( $result['byok'] ) && is_array( $result['byok'] ) ? $result['byok'] : array(),
			'entitlements' => $entitlements,
			'lastError'    => '',
			'lastCheckAt'  => time(),
		) );

		if ( isset( $result['plan'] ) ) {
			update_option( 'tryvue_plan', $result['plan'], false );
		}
		return $result;
	}

	/** Cached BYOK snapshot (from the last heartbeat). */
	public function get_byok(): array {
		$status = $this->get_status();
		return isset( $status['byok'] ) && is_array( $status['byok'] ) ? $status['byok'] : array();
	}


	/** Cached plan snapshot from the last heartbeat. */
	public function get_plan(): array {
		$plan = get_option( 'tryvue_plan', array() );
		return is_array( $plan ) ? $plan : array();
	}

	/**
	 * Cached status snapshot — integrity-verified.
	 *
	 * FAIL-CLOSED: a snapshot without a valid signature (never signed, forged,
	 * or written by a different license secret) reads back as EMPTY, so every
	 * downstream gate (can_generate, entitlements, credits UI) locks down until
	 * the next live heartbeat re-writes a signed snapshot.
	 */
	public function get_status(): array {
		$status = get_option( 'tryvue_status', array() );
		if ( ! is_array( $status ) || empty( $status ) ) {
			return array();
		}
		$sig = isset( $status['sig'] ) ? (string) $status['sig'] : '';
		if ( '' === $sig || ! hash_equals( $this->status_signature( $status ), $sig ) ) {
			return array(); // tampered / legacy unsigned → treat as never heartbeated
		}
		unset( $status['sig'] );
		return $status;
	}

	/**
	 * Update ONLY the cached credit balance (after a successful generation)
	 * while keeping the snapshot signed. Never touches valid/entitled.
	 */
	public function update_cached_credits( int $credits ): void {
		$status = $this->get_status();
		if ( empty( $status ) ) {
			return; // no verified snapshot to update — wait for the next heartbeat
		}
		$status['credits'] = $credits;
		$this->store_status( $status );
	}

	/**
	 * Run a LIVE heartbeat on admin page load, throttled so we don't hammer the
	 * API on every refresh. This is what makes the admin panel always reflect the
	 * true backend state (activation, plan, credits, entitlement) — including
	 * self-deactivating within seconds after the account/license is deleted.
	 *
	 * @param int      $max_age Re-check only if the last successful check is older than this (seconds).
	 * @param int|null $timeout Cap on how long the call may block. Null = the
	 *                          context default (65s in admin/cron). Pass a
	 *                          short value on screens a human is waiting on:
	 *                          a stale snapshot shown quickly beats a correct
	 *                          one that arrives after a minute of white page.
	 */
	public function maybe_refresh( int $max_age = 60, ?int $timeout = null ): void {
		if ( ! $this->is_active() ) {
			return;
		}
		$status = $this->get_status();
		$last   = (int) ( $status['lastCheckAt'] ?? 0 );
		if ( 0 === $last || ( time() - $last ) >= $max_age ) {
			$this->heartbeat( $timeout );
		}
	}


	/**
	 * Whether generation features should currently be available.
	 *
	 * FAIL-CLOSED anti-piracy policy:
	 *   - The account must be activated (license key + secret present), AND
	 *   - the last heartbeat must have confirmed a live subscription (entitled),
	 *     i.e. status['valid'] === true.
	 *
	 * The server is always the authoritative gate (every /generate call is HMAC
	 * signed and re-checked against a live subscription), so this client-side
	 * check is defense-in-depth + UX: it hides the button when we KNOW the
	 * account is not entitled, instead of failing the request after the fact.
	 *
	 * We deliberately do NOT "allow when never heartbeated": faking wp_options
	 * to activate offline must not unlock anything. A fresh activation always
	 * runs a heartbeat immediately (see activate()), so a legit site is entitled
	 * within that first call.
	 */
	public function can_generate(): bool {
		if ( ! $this->is_active() ) {
			return false;
		}
		$status = $this->get_status();

		// Never heartbeated, snapshot missing, or snapshot failed integrity
		// verification → try ONE live re-check (throttled to every 5 minutes so
		// a hard server outage can't be amplified into a request storm), then
		// fail closed unless the server confirms entitlement.
		if ( ! isset( $status['valid'] ) ) {
			if ( false === get_transient( 'tryvue_hb_lock' ) ) {
				set_transient( 'tryvue_hb_lock', 1, 5 * MINUTE_IN_SECONDS );
				$this->heartbeat();
				$status = $this->get_status();
			}
			if ( ! isset( $status['valid'] ) ) {
				return false;
			}
		}
		if ( true !== $status['valid'] ) {
			return false;
		}

		// Stale heartbeat safety net: if we haven't successfully checked in for
		// a long time (e.g. cron stopped), stop generating until we re-verify.
		// The heartbeat cron runs twice daily; allow a generous 3-day window to
		// absorb transient API/cron outages without punishing paying customers.
		$last = (int) ( $status['lastCheckAt'] ?? 0 );
		if ( $last > 0 && ( time() - $last ) > 3 * DAY_IN_SECONDS ) {
			// Try one live re-check before giving up — but only once per 5
			// minutes. Without the lock, a store whose cron died AND whose API
			// is unreachable would fire one blocking outbound request per page
			// view, turning a stale snapshot into a self-inflicted outage.
			if ( false === get_transient( 'tryvue_hb_lock' ) ) {
				set_transient( 'tryvue_hb_lock', 1, 5 * MINUTE_IN_SECONDS );
				$this->heartbeat();
				$status = $this->get_status();
			}
			return true === ( $status['valid'] ?? false );
		}

		return true;
	}

	/** True when the account currently has a live (paid) subscription. */
	public function is_entitled(): bool {
		$status = $this->get_status();
		return ! empty( $status['entitled'] );
	}

	/**
	 * Canonical niche module slugs the platform knows about. Kept in sync with
	 * the server (LicensesService::KNOWN_MODULES) and TryVue_Modules::all().
	 */
	const KNOWN_MODULES = array( 'fashion', 'homedecor', 'accessories' );

	/**
	 * Coerce the server's entitlements payload into a strict, predictable shape.
	 * This is the plugin's local mirror of the backend's authoritative decision.
	 *
	 * @param array $raw Raw entitlements from the heartbeat response.
	 * @return array{allowedModules:string[],allModules:bool,standalonePage:bool,maxProductsPerGeneration:int}
	 */
	private function normalize_entitlements( array $raw ): array {
		$all_modules = ! empty( $raw['allModules'] ) || ! empty( $raw['allModes'] );

		// Accept either `allowedModules` (new) or `allowedModes` (legacy).
		$list = array();
		if ( isset( $raw['allowedModules'] ) && is_array( $raw['allowedModules'] ) ) {
			$list = $raw['allowedModules'];
		} elseif ( isset( $raw['allowedModes'] ) && is_array( $raw['allowedModes'] ) ) {
			$list = $raw['allowedModes'];
		}

		if ( $all_modules ) {
			$allowed = self::KNOWN_MODULES;
		} else {
			$allowed = array_values( array_intersect(
				array_map( 'sanitize_key', (array) $list ),
				self::KNOWN_MODULES
			) );
		}

		// Standalone page: default ON unless the server explicitly disables it.
		$standalone = ! isset( $raw['standalonePage'] ) || false !== $raw['standalonePage'];

		// Scene / destination prompt: OPT-IN — only ON when the package explicitly grants it.
		$scene_description = isset( $raw['sceneDescription'] ) && true === $raw['sceneDescription'];

		// End-user credits economy (sell/gift AI try-on credits to the shop's own
		// customers). OPT-IN — only ON when the package explicitly grants it
		// (Complete & Premium). A few aliases accepted for forward-compat.
		$end_user_credits = ( isset( $raw['endUserCredits'] ) && true === $raw['endUserCredits'] )
			|| ( isset( $raw['endUserMonetization'] ) && true === $raw['endUserMonetization'] )
			|| ( isset( $raw['customerCredits'] ) && true === $raw['customerCredits'] );

		// Customer uploads — the shopper may add photos of items this store does
		// NOT sell (a garment from another shop, something from their own
		// wardrobe) and mix them into the same try-on. OPT-IN — only ON when the
		// package explicitly grants it. The package only GRANTS the feature: on
		// which niches it runs, and whether the shop charges its own customers
		// for it, are the shop owner's decisions (TryVue_Modules / TryVue_Credits).
		$customer_uploads = ( isset( $raw['customerUploads'] ) && true === $raw['customerUploads'] )
			|| ( isset( $raw['externalUploads'] ) && true === $raw['externalUploads'] )
			|| ( isset( $raw['shopperUploads'] ) && true === $raw['shopperUploads'] );

		// AI Product Studio — admin-side photoshoot generator (Premium). OPT-IN:
		// only ON when the package explicitly grants `productStudio`. A couple of
		// aliases accepted for forward-compat with the server's feature JSON.
		$product_studio = ( isset( $raw['productStudio'] ) && true === $raw['productStudio'] )
			|| ( isset( $raw['aiProductStudio'] ) && true === $raw['aiProductStudio'] )
			|| ( isset( $raw['studio'] ) && true === $raw['studio'] );

		// Studio limits (plan-driven, clamped to sane platform ceilings). These
		// mirror the server's authoritative values (StudioService) so the WP
		// admin UI renders the correct maxima; the server re-enforces them.
		$studio_max_photos = isset( $raw['studioMaxPhotosPerJob'] ) ? (int) $raw['studioMaxPhotosPerJob'] : 5;
		if ( $studio_max_photos < 1 ) {
			$studio_max_photos = 5;
		}
		if ( $studio_max_photos > 8 ) {
			$studio_max_photos = 8;
		}
		$studio_bulk_max = isset( $raw['studioBulkMax'] ) ? (int) $raw['studioBulkMax'] : 10;
		if ( $studio_bulk_max < 1 ) {
			$studio_bulk_max = 10;
		}
		if ( $studio_bulk_max > 20 ) {
			$studio_bulk_max = 20;
		}

		// AI Shopping Assistant — customer-facing chat widget that recommends
		// real store products (a NEW, separate module, gated like productStudio).
		// OPT-IN — only ON when the package explicitly grants `chatAssistant`.
		$chat_assistant = ( isset( $raw['chatAssistant'] ) && true === $raw['chatAssistant'] )
			|| ( isset( $raw['aiChat'] ) && true === $raw['aiChat'] )
			|| ( isset( $raw['shoppingAssistant'] ) && true === $raw['shoppingAssistant'] );

		// Chat credit cost per message (fractional — default 0.20 credits). The
		// server is authoritative; this mirrors it for the admin UI display.
		$chat_credits_per_message = isset( $raw['chatCreditsPerMessage'] )
			? (float) $raw['chatCreditsPerMessage'] : 0.2;
		if ( $chat_credits_per_message <= 0 ) {
			$chat_credits_per_message = 0.2;
		}
		if ( $chat_credits_per_message > 10 ) {
			$chat_credits_per_message = 10;
		}

		// Max real products the assistant can surface in a single reply.
		$chat_max_products = isset( $raw['chatMaxProductsPerReply'] )
			? (int) $raw['chatMaxProductsPerReply'] : 3;
		if ( $chat_max_products < 1 ) {
			$chat_max_products = 3;
		}
		if ( $chat_max_products > 6 ) {
			$chat_max_products = 6;
		}

		// Per-visitor rate limit (messages/minute). Mirrors the server ceiling.
		$chat_rate_limit = isset( $raw['chatRateLimitPerMinute'] )
			? (int) $raw['chatRateLimitPerMinute'] : 20;
		if ( $chat_rate_limit < 1 ) {
			$chat_rate_limit = 20;
		}
		if ( $chat_rate_limit > 120 ) {
			$chat_rate_limit = 120;
		}

		// AI Vision — the assistant may proactively ask the shopper to upload a
		// photo (themselves, living room, garden…) and analyze it like a domain
		// expert to recommend real products. A NEW, separate sub-feature gated
		// on top of chatAssistant. OPT-IN — only ON when the package explicitly
		// grants `chatVision` (and never without chatAssistant). FAIL-CLOSED.
		$chat_vision = $chat_assistant && (
			( isset( $raw['chatVision'] ) && true === $raw['chatVision'] )
			|| ( isset( $raw['aiVision'] ) && true === $raw['aiVision'] )
			|| ( isset( $raw['chatVisionAssistant'] ) && true === $raw['chatVisionAssistant'] )
		);

		// SEPARATE, higher credit cost per vision message (default 1.00). The
		// server is authoritative; this mirrors it for the admin UI display.
		$chat_vision_credits = isset( $raw['chatVisionCreditsPerMessage'] )
			? (float) $raw['chatVisionCreditsPerMessage'] : 1.0;
		if ( $chat_vision_credits <= 0 ) {
			$chat_vision_credits = 1.0;
		}
		if ( $chat_vision_credits > 20 ) {
			$chat_vision_credits = 20;
		}




		// One-off credit cost of an AI search-vocabulary suggestion run (default
		// 5.00). NOT a per-message rate and NOT a separate entitlement: it ships
		// with the assistant. Mirrored here only so the admin screen can print the
		// price on the button that spends it — the server is authoritative.
		$chat_synonyms_credits = isset( $raw['chatSynonymsCredits'] )
			? (float) $raw['chatSynonymsCredits'] : 5.0;
		if ( $chat_synonyms_credits < 1 ) {
			$chat_synonyms_credits = 5.0;
		}
		if ( $chat_synonyms_credits > 50 ) {
			$chat_synonyms_credits = 50.0;
		}

		$max_products = isset( $raw['maxProductsPerGeneration'] ) ? (int) $raw['maxProductsPerGeneration'] : 3;

		if ( $max_products < 1 ) {
			$max_products = 3;
		}
		// Platform ceiling: SeedDream accepts at most 10 images (1 photo + 9 products).
		if ( $max_products > 9 ) {
			$max_products = 9;
		}

		return array(
			'allowedModules'           => $allowed,
			'allModules'               => (bool) $all_modules,
			'standalonePage'           => (bool) $standalone,
			'sceneDescription'         => (bool) $scene_description,
			'endUserCredits'           => (bool) $end_user_credits,
			'customerUploads'          => (bool) $customer_uploads,
			'productStudio'            => (bool) $product_studio,
			'studioMaxPhotosPerJob'    => $studio_max_photos,
			'studioBulkMax'            => $studio_bulk_max,
			'chatAssistant'            => (bool) $chat_assistant,
			'chatCreditsPerMessage'    => $chat_credits_per_message,
			'chatMaxProductsPerReply'  => $chat_max_products,
			'chatRateLimitPerMinute'   => $chat_rate_limit,
			'chatVision'               => (bool) $chat_vision,
			'chatVisionCreditsPerMessage' => $chat_vision_credits,
			'chatSynonymsCredits'      => $chat_synonyms_credits,
			'maxProductsPerGeneration' => $max_products,
		);
	}






	/**
	 * Cached, normalized per-package entitlements from the last heartbeat.
	 *
	 * FAIL-CLOSED: if we have never heartbeated (no entitlements cached yet),
	 * we return a conservative default that grants ONLY the first known module
	 * and no standalone page, so a mis-provisioned site never over-exposes.
	 *
	 * @return array{allowedModules:string[],allModules:bool,standalonePage:bool,maxProductsPerGeneration:int}
	 */
	public function get_entitlements(): array {
		$status = $this->get_status();

		// SUBSCRIPTION-GATED: entitlements only exist while the server confirmed
		// a live subscription on the last verified heartbeat. Not entitled (or
		// no verified snapshot at all) → everything locked. The server mirrors
		// this by sending a fully locked entitlements object when !entitled, so
		// both sides fail closed independently.
		if ( ! empty( $status['entitled'] )
			&& isset( $status['entitlements'] ) && is_array( $status['entitlements'] ) ) {
			return $this->normalize_entitlements( $status['entitlements'] );
		}

		// FULLY LOCKED default: no modules, no standalone page, no extras.
		return array(
			'allowedModules'           => array(),
			'allModules'               => false,
			'standalonePage'           => false,
			'sceneDescription'         => false,
			'endUserCredits'           => false,
			'customerUploads'          => false,
			'productStudio'            => false,
			'studioMaxPhotosPerJob'    => 5,
			'studioBulkMax'            => 10,
			'chatAssistant'            => false,
			'chatCreditsPerMessage'    => 0.2,
			'chatMaxProductsPerReply'  => 3,
			'chatRateLimitPerMinute'   => 20,
			'chatVision'               => false,
			'chatVisionCreditsPerMessage' => 1.0,
			'chatSynonymsCredits'      => 5.0,
			'maxProductsPerGeneration' => 1,
		);
	}





	/** Module slugs the current package unlocks (backend-driven). */
	public function allowed_modules(): array {
		return $this->get_entitlements()['allowedModules'];
	}

	/** Whether a specific niche module is unlocked by the current package. */
	public function module_allowed( string $module_id ): bool {
		$e = $this->get_entitlements();
		return $e['allModules'] || in_array( sanitize_key( $module_id ), $e['allowedModules'], true );
	}

	/** Whether the standalone try-on page is available on the current package. */
	public function standalone_page_allowed(): bool {
		return (bool) $this->get_entitlements()['standalonePage'];
	}

	/**
	 * Whether the current package grants the scene / destination prompt — a short
	 * "place me in…" field (e.g. "in Paris by the Eiffel Tower"). Backend-driven:
	 * only true when the plan's `sceneDescription` entitlement is on.
	 */
	public function scene_description_allowed(): bool {
		$e = $this->get_entitlements();
		return ! empty( $e['sceneDescription'] );
	}

	/** Max products a shopper may combine in one generation (backend-driven, ≤9). */
	public function max_products(): int {
		return (int) $this->get_entitlements()['maxProductsPerGeneration'];
	}

	/**
	 * Whether the current package unlocks the end-user credits economy — the
	 * ability to sell/gift AI try-on credits to the shop's OWN customers via
	 * WooCommerce (credit packs, signup/order bonuses, per-generation metering).
	 * Backend-driven: only true when the plan's `endUserCredits` entitlement is
	 * on (Complete & Premium). FAIL-CLOSED: false by default until the server
	 * explicitly grants it.
	 */
	public function end_user_credits_allowed(): bool {
		$e = $this->get_entitlements();
		return ! empty( $e['endUserCredits'] );
	}

	/**
	 * Whether the current package lets shoppers upload their OWN item photos —
	 * a garment from another store, something from their wardrobe — and combine
	 * them with catalog products in one try-on. Backend-driven, FAIL-CLOSED.
	 *
	 * NOTE: this only says the PACKAGE allows it. Whether it is actually offered
	 * is TryVue_Modules::uploads_enabled(), which also honours the shop owner's
	 * per-niche switch and their free/metered choice.
	 */
	public function customer_uploads_allowed(): bool {
		$e = $this->get_entitlements();
		return ! empty( $e['customerUploads'] );
	}

	/**
	 * Whether the current package unlocks the AI Product Studio — the admin-side
	 * photoshoot generator (a NEW, separate module that turns a WooCommerce
	 * product photo into publish-ready marketing images and saves them straight
	 * into the product gallery). Backend-driven: only true when the plan's
	 * `productStudio` entitlement is on (Premium). FAIL-CLOSED: false by default.
	 *
	 * NOTE: this is the CLIENT-SIDE gate (defense-in-depth + UX). The server
	 * (StudioService) re-enforces the same feature flag on every /studio/* call.
	 */
	public function product_studio_allowed(): bool {
		$e = $this->get_entitlements();
		return ! empty( $e['productStudio'] );
	}

	/** Plan-driven max photos per single studio job (1–8, mirrors the server). */
	public function studio_max_photos(): int {
		$n = (int) $this->get_entitlements()['studioMaxPhotosPerJob'];
		return max( 1, min( 8, $n ) );
	}

	/** Plan-driven max products per bulk studio batch (1–20, mirrors the server). */
	public function studio_bulk_max(): int {
		$n = (int) $this->get_entitlements()['studioBulkMax'];
		return max( 1, min( 20, $n ) );
	}

	/**
	 * Whether the current package unlocks the AI Shopping Assistant — the
	 * customer-facing chat widget that recommends real store products. A NEW,
	 * separate module gated exactly like the AI Product Studio. Backend-driven:
	 * only true when the plan's `chatAssistant` entitlement is on (Premium).
	 * FAIL-CLOSED: false by default.
	 *
	 * NOTE: this is the CLIENT-SIDE gate (defense-in-depth + UX). The server
	 * (ChatService) re-enforces the same feature flag on every /chat/* call.
	 */
	public function chat_assistant_allowed(): bool {
		$e = $this->get_entitlements();
		return ! empty( $e['chatAssistant'] );
	}

	/** Plan-driven credit cost per chat message (fractional, default 0.20). */
	public function chat_credits_per_message(): float {
		$c = (float) $this->get_entitlements()['chatCreditsPerMessage'];
		return $c > 0 ? $c : 0.2;
	}

	/** Plan-driven max real products the assistant surfaces per reply (1–6). */
	public function chat_max_products(): int {
		$n = (int) $this->get_entitlements()['chatMaxProductsPerReply'];
		return max( 1, min( 6, $n ) );
	}

	/** Plan-driven per-visitor rate limit for chat (messages/minute, 1–120). */
	public function chat_rate_limit(): int {
		$n = (int) $this->get_entitlements()['chatRateLimitPerMinute'];
		return max( 1, min( 120, $n ) );
	}

	/**
	 * Whether the current package unlocks AI Vision — the assistant proactively
	 * asking the shopper to upload a photo (themselves, living room, garden…)
	 * and analyzing it like a domain expert to recommend real products. A NEW,
	 * separate sub-feature layered on top of the AI Shopping Assistant.
	 * Backend-driven: only true when BOTH `chatAssistant` and `chatVision` are
	 * granted. FAIL-CLOSED: false by default.
	 *
	 * NOTE: this is the CLIENT-SIDE gate (defense-in-depth + UX). The server
	 * (ChatService) re-enforces the same entitlement on every vision request.
	 */
	public function chat_vision_allowed(): bool {
		$e = $this->get_entitlements();
		return ! empty( $e['chatVision'] );
	}

	/**
	 * Plan-driven SEPARATE credit cost per vision message (default 1.00 — much
	 * higher than a plain text message). The server is authoritative; this
	 * mirrors it for the admin UI + widget display.
	 */
	public function chat_vision_credits_per_message(): float {
		$c = (float) $this->get_entitlements()['chatVisionCreditsPerMessage'];
		return $c > 0 ? $c : 1.0;
	}

	/**
	 * Plan-driven ONE-OFF credit cost of an AI search-vocabulary suggestion run
	 * (default 5.00, whatever the catalog size). The server is authoritative;
	 * this mirrors it so the admin sees the price ON the button before pressing
	 * it — a price shown from a different source is a price that can drift.
	 */
	public function chat_synonyms_credits(): float {
		$e = $this->get_entitlements();
		$c = isset( $e['chatSynonymsCredits'] ) ? (float) $e['chatSynonymsCredits'] : 5.0;
		return $c > 0 ? $c : 5.0;
	}

	/* ===================================================================== */
	/*  LOW-CREDIT SERVICE PAUSE (graceful storefront degradation)            */
	/* ===================================================================== */

	/** Balance at which the WP admin starts seeing "top up soon" warnings. */
	const LOW_CREDITS_THRESHOLD = 20;

	/**
	 * Balance at which the customer-facing modules (try-on, chat) and the
	 * admin studio enter their graceful "we'll be right back" state instead
	 * of failing mid-generation with raw errors. Mirrors the server's
	 * CRITICAL_CREDITS_THRESHOLD.
	 */
	const PAUSE_CREDITS_THRESHOLD = 3;

	/** Cached platform credit balance from the last verified heartbeat. */
	public function credits_remaining(): int {
		$status = $this->get_status();
		return isset( $status['credits'] ) ? (int) $status['credits'] : 0;
	}

	/**
	 * Whether the account is entitled but running LOW on credits (≤ 20).
	 * Drives the proactive "top up now" admin notice — nothing customer-facing
	 * changes yet at this level.
	 */
	public function credits_low(): bool {
		if ( ! $this->is_active() ) {
			return false;
		}
		$status = $this->get_status();
		if ( empty( $status['valid'] ) ) {
			return false; // other gates already lock everything down
		}
		return $this->credits_remaining() <= self::LOW_CREDITS_THRESHOLD;
	}

	/**
	 * GRACEFUL SERVICE PAUSE — true when the subscription is live but the
	 * platform credit balance has (almost) run out, so any further generation
	 * would fail server-side with `insufficient_credits`.
	 *
	 * Instead of letting shoppers hit raw errors mid-try-on, every customer
	 * component (try-on button/popup/landing page, AI chat widget) switches to
	 * a polished "We'll be right back" state, and the admin-side AI Studio
	 * shows a friendly top-up panel. The store never embarrasses itself.
	 *
	 * NOT paused when:
	 *   - the license/subscription itself is invalid (other gates own that), or
	 *   - BYOK is active with a FUNDED fal.ai wallet (generations use the
	 *     owner's own key and do not consume TryVue credits at all).
	 *
	 * BYOK EXCEPTION: when the server reports `byok.exhausted` (the owner's
	 * own fal.ai account ran out of funds — detected from the first
	 * "exhausted balance" error a generation hits), we pause exactly the same
	 * way: shoppers get the friendly "be right back" state, never a raw
	 * fal.ai billing error. The flag self-heals server-side once the owner
	 * tops up fal.ai (or re-validates the key in the portal).
	 */
	public function service_paused(): bool {
		$paused = $this->compute_service_paused();

		// SELF-HEALING ("magic link" safety net): while paused, re-check the
		// live backend at most once per minute — triggered by ANY page view,
		// storefront or admin. Combined with the platform's instant push to
		// /tryvue/v1/sync, this guarantees the store resumes within seconds of
		// a top-up even if the push never arrives (firewall, cache, downtime).
		static $rechecked = false;
		if ( $paused && ! $rechecked && false === get_transient( 'tryvue_paused_recheck' ) ) {
			$rechecked = true;
			set_transient( 'tryvue_paused_recheck', 1, MINUTE_IN_SECONDS );
			$this->heartbeat();
			$paused = $this->compute_service_paused();
		}

		return $paused;
	}

	/** Pure computation of the pause state from the cached snapshot. */
	private function compute_service_paused(): bool {
		if ( ! $this->is_active() ) {
			return false;
		}
		$status = $this->get_status();
		if ( empty( $status['valid'] ) ) {
			return false;
		}
		$byok = $this->get_byok();
		if ( ! empty( $byok['active'] ) ) {
			// BYOK path: TryVue credits are irrelevant — but the owner's OWN
			// fal.ai wallet can still run dry. Pause on the server's signal.
			return ! empty( $byok['exhausted'] );
		}

		/**
		 * Filter the pause threshold (credits remaining at which the modules
		 * gracefully pause). Clamped to a sane 0–10 window.
		 *
		 * @param int $threshold Default 3.
		 */
		$threshold = (int) apply_filters( 'tryvue_pause_credits_threshold', self::PAUSE_CREDITS_THRESHOLD );
		$threshold = max( 0, min( 10, $threshold ) );

		return $this->credits_remaining() <= $threshold;
	}

	/**
	 * TRUE while the store has no way to run a single generation YET: no fal.ai
	 * key on file and no platform credits.
	 *
	 * This is a SETUP state, not an exhaustion state, and the difference is the
	 * whole point. A brand-new store — especially one on the free package, which
	 * ships with few or no credits — would otherwise be told "your credits have
	 * run out" before it ever ran anything: false, and it reads like the plugin
	 * is broken or secretly paid. What the owner actually needs here is the
	 * choice nobody has offered them yet: connect a fal.ai key (usage billed by
	 * fal.ai, nothing to buy from us) or buy TryVue credits.
	 */
	public function needs_power_setup(): bool {
		if ( ! $this->is_active() ) {
			return false;
		}
		$status = $this->get_status();
		if ( empty( $status['valid'] ) ) {
			return false;
		}
		$byok = $this->get_byok();
		// A key on file means the owner already made the choice — anything
		// wrong after that (invalid key, empty fal.ai wallet) is an exhaustion
		// or error state with its own, more specific message.
		if ( ! empty( $byok['hasKey'] ) ) {
			return false;
		}
		return $this->credits_remaining() <= 0;
	}

	/** Whether this package lets the store plug in its own fal.ai key. */
	public function byok_allowed(): bool {
		$byok = $this->get_byok();
		return ! empty( $byok['allowed'] );
	}

	/**
	 * Whether the current graceful pause is caused by the owner's OWN fal.ai
	 * balance running out (BYOK), rather than TryVue platform credits. The
	 * admin-facing notices use this to point at fal.ai → Billing instead of
	 * the TryVue portal. Customer-facing messaging is identical either way.
	 */
	public function byok_exhausted(): bool {
		$byok = $this->get_byok();
		return ! empty( $byok['active'] ) && ! empty( $byok['exhausted'] );
	}
}





