<?php
/**
 * Check a stored URL and save the result.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Http;

use Linkastra\BrokenLinkScanner\Database\UrlRepository;
use Linkastra\BrokenLinkScanner\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Glue between LinkChecker, RecheckPolicy and UrlRepository (used by the job engine).
 */
final class UrlCheckService {

	/**
	 * URL repository.
	 *
	 * @var UrlRepository
	 */
	private $urls;

	/**
	 * Checker.
	 *
	 * @var LinkChecker
	 */
	private $checker;

	/**
	 * Policy.
	 *
	 * @var RecheckPolicy
	 */
	private $policy;

	/**
	 * Own-site resolver (null = disabled).
	 *
	 * @var InternalResolver|null
	 */
	private $internal;

	/**
	 * Constructor.
	 *
	 * @param UrlRepository|null          $urls    Repository.
	 * @param LinkChecker|null            $checker Checker.
	 * @param RecheckPolicy|null          $policy  Policy.
	 * @param InternalResolver|null|false $internal Own-site resolver; false disables it (tests).
	 */
	public function __construct( $urls = null, $checker = null, $policy = null, $internal = null ) {
		$this->urls     = $urls ? $urls : new UrlRepository();
		$this->checker  = $checker ? $checker : new LinkChecker();
		$this->policy   = $policy ? $policy : new RecheckPolicy( Settings::all() );
		$this->internal = false === $internal ? null : ( $internal ? $internal : new InternalResolver() );
	}

	/**
	 * Whether a URL is checked inside WordPress first (the site's own address).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public function is_own_url( $url ) {
		return null !== $this->internal && $this->internal->is_own( (string) $url );
	}

	/**
	 * Own-site links: inside WordPress first; HTTP only when that cannot decide, or to confirm
	 * "broken" (a redirect plugin may answer the address). Other links: HTTP.
	 *
	 * @param string $url URL.
	 * @return CheckResult
	 */
	private function resolve( $url ) {
		if ( ! $this->is_own_url( $url ) ) {
			return $this->checker->check( $url );
		}

		$inside = $this->internal->check( $url );

		if ( null !== $inside && CheckResult::BROKEN !== $inside->category ) {
			return $inside;
		}

		$http = $this->checker->check( $url );

		if ( null === $inside ) {
			return $http;
		}

		// The site answered over HTTP: trust what visitors get (e.g. a redirect plugin's 301).
		if ( in_array( $http->category, array( CheckResult::OK, CheckResult::REDIRECT_OK, CheckResult::BROKEN, CheckResult::LIKELY_BROKEN ), true ) ) {
			return $http;
		}

		return $inside;
		// No usable HTTP answer (loopback blocked, bot protection): the WordPress lookup stands.
	}

	/**
	 * Check one URL row and store the outcome.
	 *
	 * @param int      $url_id URL ID.
	 * @param int|null $now    Unix time (tests).
	 * @return CheckResult|null Null if the row does not exist.
	 */
	public function check( $url_id, $now = null ) {
		$row = $this->urls->get( (int) $url_id );

		if ( ! $row ) {
			return null;
		}

		$result = $this->resolve( (string) $row->url );

		$this->urls->update_check( (int) $url_id, $this->policy->apply( $row, $result, null === $now ? time() : (int) $now ) );

		return $result;
	}
}
