<?php
/**
 * Outcome of checking one URL.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Value object returned by LinkChecker::check().
 */
final class CheckResult {

	/** 2xx with no redirect. */
	const OK = 'ok';

	/** 2xx after one or more redirects. */
	const REDIRECT_OK = 'redirect_ok';

	/** Definitive: 404/410 (also at the end of a redirect chain). */
	const BROKEN = 'broken';

	/** Strong signal, confirmed by one recheck: domain not found, other 4xx, redirect loop/invalid redirect. */
	const LIKELY_BROKEN = 'likely_broken';

	/** 401/403/407/451, bot protection — never broken. */
	const BLOCKED = 'blocked';

	/** 5xx. */
	const SERVER_ERROR = 'server_error';

	/** Timeouts, connection/TLS errors, 408/425/429, too many redirects. */
	const TEMPORARY = 'temporary';

	/** Our side could not check (e.g. this server's DNS is down): not the link's fault. */
	const NOT_CHECKED = 'not_checked';

	/** Never requested: unsafe target or not allowed. */
	const SKIPPED = 'skipped';

	/**
	 * Category (one of the constants).
	 *
	 * @var string
	 */
	public $category;

	/**
	 * Final HTTP status code (0 if no response).
	 *
	 * @var int
	 */
	public $http_code = 0;

	/**
	 * Final URL after redirects ('' if none).
	 *
	 * @var string
	 */
	public $final_url = '';

	/**
	 * Machine reason code (translated for display in the UI).
	 *
	 * @var string
	 */
	public $error_code = '';

	/**
	 * Last request method used: HEAD|GET ('' if nothing was requested).
	 *
	 * @var string
	 */
	public $method = '';

	/**
	 * Redirect chain: list of [ url, code ].
	 *
	 * @var array<int, array{url:string, code:int}>
	 */
	public $redirects = array();

	/**
	 * Constructor.
	 *
	 * @param string $category   Category.
	 * @param int    $http_code  HTTP status.
	 * @param string $error_code Reason code.
	 */
	public function __construct( $category, $http_code = 0, $error_code = '' ) {
		$this->category   = (string) $category;
		$this->http_code  = (int) $http_code;
		$this->error_code = (string) $error_code;
	}
}
