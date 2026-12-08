<?php
/**
 * Request tracker.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Ties the guard, detectors and repository together for one front-end request.
 *
 * Order matters for cost: the guard and the User-Agent check use no database, and the database is
 * touched only for a request that is a bot hit or an AI referral.
 */
final class Tracker {

	/**
	 * Request guard.
	 *
	 * @var Request_Guard
	 */
	private $guard;

	/**
	 * Bot detector.
	 *
	 * @var Bot_Detector
	 */
	private $bots;

	/**
	 * Referral detector.
	 *
	 * @var Referral_Detector
	 */
	private $referrals;

	/**
	 * Hit repository.
	 *
	 * @var Hit_Repository
	 */
	private $repository;

	/**
	 * Plugin settings.
	 *
	 * @var array
	 */
	private $settings;

	/**
	 * Wires the collaborators.
	 *
	 * @param Request_Guard     $guard      Guard.
	 * @param Bot_Detector      $bots       Bot detector.
	 * @param Referral_Detector $referrals  Referral detector.
	 * @param Hit_Repository    $repository Repository.
	 * @param array             $settings   Plugin settings.
	 */
	public function __construct( Request_Guard $guard, Bot_Detector $bots, Referral_Detector $referrals, Hit_Repository $repository, array $settings ) {
		$this->guard      = $guard;
		$this->bots       = $bots;
		$this->referrals  = $referrals;
		$this->repository = $repository;
		$this->settings   = $settings;
	}

	/**
	 * Builds a tracker from the saved settings and the registries.
	 *
	 * @return Tracker
	 */
	public static function create() {
		$settings = Settings::get();

		return new self(
			new Request_Guard( (array) $settings['excluded_paths'] ),
			new Bot_Detector( Bot_Registry::all() ),
			new Referral_Detector( Referrer_Registry::all() ),
			new Hit_Repository(),
			$settings
		);
	}

	/**
	 * Logs the current request if it is a bot hit or an AI referral. Hooked to `template_redirect`.
	 *
	 * @return void
	 */
	public function maybe_track() {
		$path = Path_Normalizer::normalize( $this->request_uri() );

		$context = array(
			'method'       => $this->request_method(),
			'path'         => $path,
			'is_admin'     => is_admin(),
			'is_ajax'      => wp_doing_ajax(),
			'is_cron'      => wp_doing_cron(),
			'is_rest'      => defined( 'REST_REQUEST' ) && REST_REQUEST,
			'is_feed'      => is_feed(),
			'is_robots'    => is_robots(),
			'is_404'       => is_404(),
			'is_logged_in' => is_user_logged_in(),
		);

		if ( ! $this->guard->should_track( $context ) ) {
			return;
		}

		$bot_id = $this->bots->match( $this->user_agent() );
		if ( null !== $bot_id ) {
			if ( ! in_array( $bot_id, (array) $this->settings['disabled_bots'], true ) ) {
				$this->repository->increment_bot( $bot_id, $path );
			}
			return;
		}

		// A person arriving from an AI assistant. When the beacon counts instead, PHP must not also count.
		if ( 'server' !== Cache_Detector::effective_referral_mode( $this->settings ) ) {
			return;
		}

		$hit = $this->referrals->match( $this->referer(), $this->utm_source() );
		if ( null !== $hit ) {
			$this->repository->increment_referral( $hit['source_id'], $hit['match_type'], $path );
		}
	}

	/**
	 * The request method, empty when missing.
	 *
	 * @return string
	 */
	private function request_method() {
		return isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
	}

	/**
	 * The request URI with markup characters removed, empty when missing.
	 *
	 * @return string
	 */
	private function request_uri() {
		return isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	}

	/**
	 * The User-Agent header, empty when missing.
	 *
	 * @return string
	 */
	private function user_agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	}

	/**
	 * The Referer header, empty when missing or not a web URL.
	 *
	 * @return string
	 */
	private function referer() {
		return isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ), array( 'http', 'https' ) ) : '';
	}

	/**
	 * The utm_source query value, empty when missing.
	 *
	 * @return string
	 */
	private function utm_source() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only visit, nothing is changed by a nonce-protected action.
		if ( ! isset( $_GET['utm_source'] ) || ! is_string( $_GET['utm_source'] ) ) {
			return '';
		}
		return sanitize_text_field( wp_unslash( $_GET['utm_source'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
}
