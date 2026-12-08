<?php
/**
 * The broken-link check, run by the site on its own pages.
 *
 * The hub used to crawl each site for broken links: up to 150 page fetches and
 * up to 2,000 probes per run, nearly all of them to the site's own host, all
 * from the hub's one address. Shared hosts' packet filters ban exactly that,
 * and the ban then lands on every call the hub makes to the site. So since
 * 1.70.0 (contract #27) the hub asks the site to look at itself
 * (`POST /jgm/v1/links {action: start}`) and receives the facts in one
 * callback; **the hub keeps every judgement** — bot blocks, temporary
 * failures, videos, exclusions — and still probes external links itself, since
 * those are one request each to hosts that are not the customer's.
 *
 * **Two vantages** (the same mechanics as `Exposure_Check`):
 *
 * - `local` — the home address at 127.0.0.1 under the site's own host name
 *   (`CURLOPT_RESOLVE`). Never leaves the machine; sees the origin, not a CDN.
 * - `public` — the public address, through any CDN: what a visitor gets.
 *
 * With `vantage: auto` (the hub's default) the homepage is fetched both ways
 * first. Pages are then read through `local`, unless the two homepages name
 * different addresses (a CDN rewriting the page: `switched: differs`, every
 * page through `public`), `local` did not answer (`local_unavailable`), or the
 * CDN challenged the server (`challenged` keeps `local`). An internal address
 * that fails through `local` is asked once more through `public` before it is
 * reported failed: **a visitor's answer is the one that counts.** Neither
 * vantage answering is `failed` with `reason: cannot_reach_itself`, and the
 * hub then crawls from outside as it did before.
 *
 * **Internal addresses are proved the cheapest way first**: a file under the
 * uploads, content or includes folder that is on disk (`via: disk`), a page
 * this run already fetched (`via: page`), a published post `url_to_postid()`
 * names (`via: post`); only then a HEAD (GET on refusal) through the run's
 * vantage. A missing file is still asked over HTTP — a resizer or image CDN
 * plugin may serve it under that name. External addresses and embeds are
 * listed with `result: null` and never fetched here. Internal means the
 * site's host on a port it serves on (`internal()`, 1.72.0 — the host alone
 * let a page point the site at its own machine's other services), and a
 * redirect is followed only while it stays there (`request()`).
 *
 * **Bounded and polite**, because a host that bans an agent for crawling from
 * inside is a host that blocks this plugin: it runs only when the hub asks,
 * one request at a time with a gap (`LOCAL_GAP_MS`; the hub's own pace for
 * `public`), in wp-cron ticks of `TICK_BUDGET` seconds, within the hub's page,
 * target and wall-clock budgets, and stops after `ABORT_AFTER` unanswered
 * requests in a row (what it had not asked is `not_asked`, never a failure).
 * Usually-temporary failures (no answer, 408, 429, 502-504, ...) are asked
 * again once, `RECHECK_DELAY` seconds later. Requests carry no cookie: the
 * check sees what a signed-out visitor sees.
 *
 * Pages that hold a form are sent along (gzip, base64, bounded) so the hub's
 * one form parser reads them, with the result of each internal form address.
 *
 * Working state is a file in `uploads/bulw-links/` under a random name per run
 * (`file_name()`; denied to the web where the server reads that, skipped
 * by backups, scans and restores, removed on uninstall), never an option — a
 * 2,000-address run is larger than some hosts' `max_allowed_packet`. The small
 * control row `bulw_link_run` holds the bearer token, so it is left out of
 * backups. The last result is kept 24 h for `status` to hand to a hub whose
 * callback was lost. Audited once per finished run (`links.checked`).
 *
 * @package JGMaintenance
 */

namespace JGMaintenance\Support;

use JGMaintenance\Restore\Restore_Manager;
use JGMaintenance\Support\Links\Page_Parser;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the hub's broken-link check on the site itself.
 */
class Link_Check {

	/** The wp-cron hook every tick runs on. */
	const CRON_HOOK = 'bulw_link_tick';

	/** Control row: run id, phase, callback, token, clocks. Not autoloaded. */
	const OPTION = 'bulw_link_run';

	/** Seconds one tick works before handing over. */
	const TICK_BUDGET = 20;

	/** Seconds after which a tick that never came back is resumed by the watchdog. */
	const WATCHDOG = 300;

	/** Seconds without progress after which a run is dead and may be replaced. */
	const STALE_AFTER = 900;

	/** How long a finished result stays for `status`. */
	const RESULT_TTL = DAY_IN_SECONDS;

	/** Defaults and bounds of the hub's budgets: [default, min, max]. */
	const BUDGET_PAGES   = array( 150, 1, 500 );
	const BUDGET_TARGETS = array( 2000, 1, 5000 );
	const BUDGET_SECONDS = array( 1800, 60, 3600 );

	/** Most exclusion fragments and extra pages taken from the hub. */
	const MAX_EXCLUSIONS  = 100;
	const MAX_EXTRA_PAGES = 30;

	/** Bytes of a page read for links. */
	const PAGE_READ = 2097152;

	/** Seconds per request. */
	const TIMEOUT = 10;

	/** Ticks that died on the same item before that item is skipped. */
	const MAX_STALLED_TICKS = 3;

	/** Milliseconds between two loopback requests. */
	const LOCAL_GAP_MS = 100;

	/** Default and largest gap between two public requests to the site, ms. */
	const PUBLIC_GAP_MS = array( 300, 0, 10000 );

	/** Unanswered requests in a row after which a vantage is given up. */
	const ABORT_AFTER = 3;

	/** Seconds between a temporary failure and asking again; most asked again. */
	const RECHECK_DELAY = 30;
	const RECHECK_MAX   = 50;

	/** Statuses that usually mean "not right now" (the hub's `TEMPORARY_STATUSES`). */
	const TEMPORARY_STATUSES = array( 408, 420, 429, 502, 503, 504, 509, 520, 522, 524 );

	/** Most pages one target lists as where it was found. */
	const MAX_FOUND_ON = 25;

	/** Forms: most pages sent, bytes of one page read, bytes sent in all. */
	const MAX_FORM_PAGES  = 30;
	const FORM_PAGE_BYTES = 307200;
	const FORMS_TOTAL     = 2097152;

	/** Redirects followed per request, each only while it stays on the site. */
	const MAX_REDIRECTS = 5;

	/** Error ids a request can end in. */
	const ERROR_IDS = array( 'no_answer', 'timeout', 'dns', 'tls', 'too_many_redirects', 'not_asked', 'challenge' );

	/**
	 * Tests replace the network and the clock.
	 *
	 * @var array
	 */
	public static $test = array();

	/**
	 * `host:port:127.0.0.1` while a loopback request is being made.
	 *
	 * @var string
	 */
	private static $resolve = '';

	/**
	 * Whether curl took the pin for the current request.
	 *
	 * @var bool
	 */
	private static $resolved = false;

	/**
	 * Time of the last request per vantage.
	 *
	 * @var array
	 */
	private static $last = array();

	// -----------------------------------------------------------------
	// The route
	// -----------------------------------------------------------------

	/**
	 * `POST /jgm/v1/links {action, ...}`.
	 *
	 * @param array $params Request body.
	 * @return array|WP_Error
	 */
	public static function handle( array $params ) {
		$action = isset( $params['action'] ) ? (string) $params['action'] : '';
		switch ( $action ) {
			case 'start':
				return self::start( $params );
			case 'status':
				return self::status( ! empty( $params['include_result'] ) );
			case 'cancel':
				return self::cancel();
		}
		return new WP_Error( 'bulw_bad_action', 'Unknown action.', array( 'status' => 400 ) );
	}

	/**
	 * Start a run, or say why not. Always 200 apart from a foreign callback.
	 *
	 * @param array $params Request body.
	 * @return array|WP_Error
	 */
	public static function start( array $params ) {
		$run = isset( $params['run'] ) ? (string) $params['run'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $run ) ) {
			return array(
				'ok'      => false,
				'refused' => 'bad_run',
			);
		}
		$result_url = isset( $params['result_url'] ) ? (string) $params['result_url'] : '';
		$token      = isset( $params['result_token'] ) ? (string) $params['result_token'] : '';
		if ( '' === $token || strlen( $token ) > 128 || ! self::callback_allowed( $result_url ) ) {
			return new WP_Error( 'bulw_bad_callback', 'That callback address is not on the hub this site is paired with.', array( 'status' => 400 ) );
		}
		if ( class_exists( Maintenance_Mode::class ) ) {
			$mode = Maintenance_Mode::current();
			if ( ! empty( $mode['on'] ) ) {
				return array(
					'ok'      => false,
					'refused' => 'maintenance',
				);
			}
		}
		if ( class_exists( Restore_Manager::class ) && Restore_Manager::is_running() ) {
			return array(
				'ok'      => false,
				'refused' => 'restore_running',
			);
		}

		$control = self::control();
		if ( self::is_live( $control ) ) {
			if ( $control['run'] === $run ) {
				return array(
					'ok'       => true,
					'accepted' => true,
					'run'      => $run,
				);
			}
			return array(
				'ok'      => false,
				'refused' => 'busy',
			);
		}

		// A dead or finished run makes way: its ticks go, its files go.
		self::clear_ticks( isset( $control['run'] ) ? (string) $control['run'] : '' );

		$budgets = isset( $params['budgets'] ) && is_array( $params['budgets'] ) ? $params['budgets'] : array();
		$vantage = isset( $params['vantage'] ) ? (string) $params['vantage'] : 'auto';
		if ( ! in_array( $vantage, array( 'auto', 'local', 'public' ), true ) ) {
			$vantage = 'auto';
		}
		$now   = self::now();
		$state = array(
			'run'        => $run,
			'phase'      => 'discover',
			'started'    => $now,
			'vantage'    => array(
				'asked'    => $vantage,
				'used'     => 'public' === $vantage ? 'public' : 'local',
				'switched' => null,
				'local'    => null,
				'public'   => null,
				'down'     => array(),
			),
			'budgets'    => array(
				'pages'   => self::clamp( isset( $budgets['pages'] ) ? $budgets['pages'] : null, self::BUDGET_PAGES ),
				'targets' => self::clamp( isset( $budgets['targets'] ) ? $budgets['targets'] : null, self::BUDGET_TARGETS ),
				'seconds' => self::clamp( isset( $budgets['seconds'] ) ? $budgets['seconds'] : null, self::BUDGET_SECONDS ),
			),
			'public_gap' => self::clamp( isset( $params['public_gap_ms'] ) ? $params['public_gap_ms'] : null, self::PUBLIC_GAP_MS ),
			'exclusions' => self::strings( isset( $params['exclusions'] ) ? $params['exclusions'] : array(), self::MAX_EXCLUSIONS, 255 ),
			'extra'      => self::strings( isset( $params['extra_pages'] ) ? $params['extra_pages'] : array(), self::MAX_EXTRA_PAGES, 500 ),
			'sitemap'    => array(
				'source' => 'none',
				'count'  => 0,
			),
			'queue'      => array(),
			'queued'     => array(),
			'pages'      => array(),
			'page_index' => array(),
			'targets'    => array(),
			'index'      => array(),
			'excluded'   => array(),
			'actions'    => array(),
			'forms'      => array(),
			'forms_size' => 0,
			'forms_cut'  => false,
			'cursor'     => 0,
			'recheck'    => array(),
			'recheck_at' => 0,
			'streak'     => array(),
			'truncated'  => false,
			'reason'     => null,
			'requests'   => array(
				'local'  => 0,
				'public' => 0,
			),
		);
		$files = bin2hex( random_bytes( 16 ) );
		if ( ! self::save_state( $state, $files ) ) {
			return array(
				'ok'      => false,
				'refused' => 'no_work_dir',
			);
		}
		self::save_control(
			array(
				'run'         => $run,
				'files'       => $files,
				'state'       => 'running',
				'phase'       => 'discover',
				'result_url'  => $result_url,
				'token'       => $token,
				'started_at'  => $now,
				'progress_at' => $now,
				'pages'       => 0,
				'targets'     => 0,
			)
		);

		if ( ! self::schedule_tick( $run, 0 ) ) {
			self::clear_ticks( $run );
			delete_option( self::OPTION );
			return array(
				'ok'      => false,
				'refused' => 'not_scheduled',
			);
		}
		self::arm_watchdog( $run );
		self::kick( 0.0 );
		return array(
			'ok'       => true,
			'accepted' => true,
			'run'      => $run,
		);
	}

	/**
	 * Where the run is, and the last result when asked for it.
	 *
	 * @param bool $include_result Hand over the held result too.
	 * @return array
	 */
	public static function status( $include_result = false ) {
		$control = self::control();
		if ( empty( $control['run'] ) ) {
			return array(
				'ok'    => true,
				'state' => 'idle',
			);
		}
		$state = (string) $control['state'];
		if ( 'running' === $state && ! self::is_live( $control ) ) {
			$state = 'stalled';
		}
		$out = array(
			'ok'          => true,
			'run'         => (string) $control['run'],
			'state'       => $state,
			'phase'       => isset( $control['phase'] ) ? (string) $control['phase'] : '',
			'started_at'  => (int) $control['started_at'],
			'progress_at' => (int) $control['progress_at'],
			'progress'    => array(
				'pages'   => (int) $control['pages'],
				'targets' => (int) $control['targets'],
			),
			'posted'      => ! empty( $control['posted'] ),
		);
		if ( $include_result && in_array( $state, array( 'done', 'failed' ), true ) ) {
			$result = self::read_json( self::file_name( 'result', $control ) );
			if ( is_array( $result ) ) {
				$out['result'] = $result;
			}
		}
		return $out;
	}

	/**
	 * Stop the run, if any. Its files go; nothing is reported.
	 *
	 * @return array
	 */
	public static function cancel() {
		$control = self::control();
		$run     = isset( $control['run'] ) ? (string) $control['run'] : '';
		$was     = '' !== $run && 'running' === ( isset( $control['state'] ) ? $control['state'] : '' );
		self::clear_ticks( $run );
		if ( '' !== $run ) {
			$control['state'] = 'cancelled';
			$control['token'] = '';
			self::save_control( $control );
		}
		return array(
			'ok'        => true,
			'cancelled' => $was,
		);
	}

	// -----------------------------------------------------------------
	// Ticks
	// -----------------------------------------------------------------

	/**
	 * One tick of the run named `$run`.
	 *
	 * @param string $run  Run id.
	 * @param string $kind `now` or `watchdog` (core drops a duplicate event, so the two differ).
	 * @return void
	 */
	public static function tick( $run = '', $kind = 'now' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the event's args.
		$control = self::control();
		if ( empty( $control['run'] ) || (string) $control['run'] !== (string) $run || 'running' !== $control['state'] ) {
			return; // Superseded, cancelled or finished: stand down.
		}
		$lock = self::lease();
		if ( ! $lock ) {
			return; // Another tick is working right now.
		}
		$tick_started = microtime( true );
		try {
			self::arm_watchdog( $run );
			$state = self::read_json( self::file_name( 'run', $control ) );
			if ( ! is_array( $state ) || ( isset( $state['run'] ) ? $state['run'] : '' ) !== $run ) {
				self::finish( $control, null, 'exception' );
				return;
			}
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- may be disabled by the host.
			}
			self::note_stall( $state );
			self::save_state( $state, $control );
			$paused = self::work( $state, $tick_started );
			self::settled( $state );
			if ( 'report' === $state['phase'] ) {
				self::finish( $control, $state, $state['reason'] );
				return;
			}
			self::save_state( $state, $control );
			$control                = self::control();
			$control['phase']       = $state['phase'];
			$control['progress_at'] = self::now();
			$control['pages']       = count( $state['pages'] );
			$control['targets']     = (int) $state['cursor'];
			self::save_control( $control );
			$delay = 'recheck' === $state['phase'] ? max( 0, (int) $state['recheck_at'] - self::now() ) : 0;
			if ( $paused || $delay > 0 ) {
				self::schedule_tick( $run, $delay );
				if ( 0 === $delay ) {
					self::kick( $tick_started );
				}
			}
		} catch ( \Throwable $e ) {
			self::finish( self::control(), null, 'exception' );
		} finally {
			self::release( $lock );
		}
	}

	/**
	 * Skip the item a tick keeps dying on (a request the host kills mid-way).
	 *
	 * The mark is saved before any work, so a tick that never returns leaves
	 * it behind; the next tick that finds the same mark counts a stall, and
	 * past `MAX_STALLED_TICKS` the item is skipped as `not_asked`. A tick that
	 * returns takes its mark away (`settled()`), so only dead ticks count.
	 *
	 * The mark names what moves in every phase — pages, the queue, the extra
	 * pages, the target cursor, the form addresses still to resolve, the
	 * rechecks left — so a tick that did work never leaves the mark it found.
	 *
	 * @param array $state Run state.
	 * @return void
	 */
	public static function note_stall( array &$state ) {
		$mark = sprintf(
			'%s:%d:%d:%d:%d:%d:%d',
			$state['phase'],
			count( $state['pages'] ),
			(int) $state['cursor'],
			count( $state['queue'] ),
			count( isset( $state['extra'] ) ? (array) $state['extra'] : array() ),
			count( self::actions_left( $state ) ),
			count( isset( $state['recheck'] ) ? (array) $state['recheck'] : array() )
		);
		if ( isset( $state['mark'] ) && $state['mark'] === $mark ) {
			$state['stalls'] = isset( $state['stalls'] ) ? (int) $state['stalls'] + 1 : 1;
		} else {
			$state['stalls'] = 0;
		}
		$state['mark'] = $mark;
		if ( $state['stalls'] < self::MAX_STALLED_TICKS ) {
			return;
		}
		$state['stalls']    = 0;
		$state['truncated'] = true;
		if ( 'pages' === $state['phase'] && ! empty( $state['queue'] ) ) {
			array_shift( $state['queue'] );
		} elseif ( 'extra' === $state['phase'] && ! empty( $state['extra'] ) ) {
			array_shift( $state['extra'] );
		} elseif ( 'targets' === $state['phase'] ) {
			// The item it dies on is the next one this side asks about.
			$count = count( $state['targets'] );
			while ( $state['cursor'] < $count ) {
				$i = (int) $state['cursor'];
				++$state['cursor'];
				if ( $state['targets'][ $i ]['internal'] && 'embed' !== $state['targets'][ $i ]['kind'] ) {
					$state['targets'][ $i ]['result'] = array(
						'status' => null,
						'error'  => 'not_asked',
						'via'    => null,
					);
					return;
				}
			}
			// Past the targets: the form address it dies on goes unresolved,
			// as `skip_rest()` leaves one (left out of `form_actions`).
			$left = self::actions_left( $state );
			if ( $left ) {
				unset( $state['actions'][ $left[0] ] );
			}
		} elseif ( 'recheck' === $state['phase'] && ! empty( $state['recheck'] ) ) {
			// Not asked again: its first answer stands, without `rechecked`.
			array_shift( $state['recheck'] );
		} else {
			$state['phase'] = 'report';
		}
	}

	/**
	 * A tick returned: its mark goes, so the next tick starts counting afresh.
	 *
	 * @param array $state Run state.
	 * @return void
	 */
	public static function settled( array &$state ) {
		unset( $state['mark'] );
		$state['stalls'] = 0;
	}

	/**
	 * Internal form addresses still to resolve in the targets phase.
	 *
	 * @param array $state Run state.
	 * @return string[]
	 */
	private static function actions_left( array $state ) {
		$out = array();
		foreach ( isset( $state['actions'] ) ? (array) $state['actions'] : array() as $url => $result ) {
			if ( false === $result ) {
				$out[] = (string) $url;
			}
		}
		return $out;
	}

	/**
	 * Work through the phases until the tick's budget or the run's end.
	 *
	 * @param array $state        Run state, changed in place.
	 * @param float $tick_started microtime() at the tick's start.
	 * @return bool Whether the tick ran out of time with work left.
	 */
	public static function work( array &$state, $tick_started ) {
		while ( 'report' !== $state['phase'] ) {
			if ( self::tick_over( $tick_started ) ) {
				return true;
			}
			if ( self::now() - (int) $state['started'] > (int) $state['budgets']['seconds'] && 'targets' !== $state['phase'] ) {
				$state['truncated'] = true;
				self::skip_rest( $state );
				$state['phase'] = 'report';
				break;
			}
			if ( class_exists( Maintenance_Mode::class ) ) {
				$mode = Maintenance_Mode::current();
				if ( ! empty( $mode['on'] ) ) {
					$state['reason'] = 'maintenance';
					$state['phase']  = 'report';
					break;
				}
			}
			switch ( $state['phase'] ) {
				case 'vantage':
					self::choose_vantage( $state );
					break;
				case 'discover':
					self::discover( $state );
					break;
				case 'pages':
					self::next_page( $state );
					break;
				case 'extra':
					self::next_extra( $state );
					break;
				case 'targets':
					self::next_target( $state );
					break;
				case 'recheck':
					if ( self::now() < (int) $state['recheck_at'] ) {
						return false;
					}
					self::next_recheck( $state );
					break;
				default:
					$state['phase'] = 'report';
			}
		}
		return false;
	}

	// -----------------------------------------------------------------
	// Phases
	// -----------------------------------------------------------------

	/**
	 * Ask the homepage the way(s) the hub allowed and settle the vantage.
	 *
	 * @param array $state Run state.
	 * @return void
	 */
	private static function choose_vantage( array &$state ) {
		$home  = self::home();
		$asked = $state['vantage']['asked'];
		$local = 'public' === $asked ? null : self::fetch_page( $state, $home, 'local' );
		$pub   = 'local' === $asked ? null : self::fetch_page( $state, $home, 'public' );

		$state['vantage']['local']  = null === $local ? null : self::vantage_fact( $local );
		$state['vantage']['public'] = null === $pub ? null : self::vantage_fact( $pub );
		$local_ok                   = null !== $local && null !== $local['status'] && empty( $local['challenge'] );
		$public_ok                  = null !== $pub && null !== $pub['status'] && empty( $pub['challenge'] );

		if ( ( null !== $local && ! empty( $local['maintenance'] ) ) || ( null !== $pub && ! empty( $pub['maintenance'] ) ) ) {
			$state['reason'] = 'maintenance';
			$state['phase']  = 'report';
			return;
		}

		if ( 'auto' === $asked ) {
			if ( $local_ok && $public_ok ) {
				$state['vantage']['used'] = 'local';
				if ( self::differs( $home, $local['body'], $pub['body'] ) ) {
					$state['vantage']['used']     = 'public';
					$state['vantage']['switched'] = 'differs';
				}
			} elseif ( $local_ok ) {
				$state['vantage']['used'] = 'local';
				if ( null !== $pub && ! empty( $pub['challenge'] ) ) {
					$state['vantage']['switched'] = 'challenged';
				}
				$state['vantage']['down'][] = 'public';
			} elseif ( $public_ok ) {
				$state['vantage']['used']     = 'public';
				$state['vantage']['switched'] = 'local_unavailable';
				$state['vantage']['down'][]   = 'local';
			} else {
				$state['reason'] = 'cannot_reach_itself';
				$state['phase']  = 'report';
				return;
			}
		} else {
			$own = 'local' === $asked ? $local : $pub;
			if ( null === $own || null === $own['status'] ) {
				$state['reason'] = 'cannot_reach_itself';
				$state['phase']  = 'report';
				return;
			}
			$state['vantage']['used']   = $asked;
			$state['vantage']['down'][] = 'local' === $asked ? 'public' : 'local';
		}

		$used = 'local' === $state['vantage']['used'] ? $local : $pub;
		// The homepage first, then what the sitemap claims (queued already),
		// then what the crawl finds: on a truncated run, the pages the site
		// itself calls important are the ones that got checked.
		self::record_page( $state, Page_Parser::normalize( $home ), $used, 'home' );
		$state['phase'] = 'pages';
	}

	/**
	 * Queue what WordPress itself publishes, in-process (no sitemap request).
	 *
	 * @param array $state Run state.
	 * @return void
	 */
	private static function discover( array &$state ) {
		$found            = self::sitemap( (int) $state['budgets']['pages'] );
		$state['sitemap'] = array(
			'source' => $found['source'],
			'count'  => count( $found['urls'] ),
		);
		foreach ( $found['urls'] as $url ) {
			$url = Page_Parser::normalize( $url );
			if ( Page_Parser::excluded( $url, $state['exclusions'] ) ) {
				$state['excluded'][ $url ] = 1;
				continue;
			}
			if ( self::internal( $url ) && ! isset( $state['queued'][ $url ] ) && Page_Parser::normalize( self::home() ) !== $url ) {
				$state['queued'][ $url ] = 'sitemap';
				$state['queue'][]        = $url;
			}
		}
		$state['phase'] = 'vantage';
	}

	/**
	 * Fetch the next queued page and take in what it names.
	 *
	 * @param array $state Run state.
	 * @return void
	 */
	private static function next_page( array &$state ) {
		if ( empty( $state['queue'] ) ) {
			$state['phase'] = 'extra';
			return;
		}
		if ( count( $state['pages'] ) >= (int) $state['budgets']['pages'] || count( $state['targets'] ) >= (int) $state['budgets']['targets'] ) {
			$state['truncated'] = true;
			$state['queue']     = array();
			$state['phase']     = 'extra';
			return;
		}
		$url    = array_shift( $state['queue'] );
		$source = isset( $state['queued'][ $url ] ) && is_string( $state['queued'][ $url ] ) ? $state['queued'][ $url ] : 'crawl';
		$answer = self::fetch_page( $state, $url, $state['vantage']['used'] );
		if ( ! empty( $answer['maintenance'] ) ) {
			$state['reason'] = 'maintenance';
			$state['phase']  = 'report';
			return;
		}
		if ( self::gave_up( $state, null === $answer['status'] && self::unanswered( $answer['error'] ) ) ) {
			if ( 'report' !== $state['phase'] ) {
				array_unshift( $state['queue'], $url ); // Asked again through the public address.
			}
			return;
		}
		self::record_page( $state, $url, $answer, $source );
	}

	/**
	 * Fetch the hub's extra pages (where its forms are), for their forms only.
	 *
	 * @param array $state Run state.
	 * @return void
	 */
	private static function next_extra( array &$state ) {
		while ( ! empty( $state['extra'] ) ) {
			$url = Page_Parser::normalize( (string) array_shift( $state['extra'] ) );
			if ( ! self::internal( $url ) || isset( $state['page_index'][ $url ] ) ) {
				continue;
			}
			$answer = self::fetch_page( $state, $url, $state['vantage']['used'] );
			if ( self::gave_up( $state, null === $answer['status'] && self::unanswered( $answer['error'] ) ) ) {
				if ( 'report' !== $state['phase'] ) {
					array_unshift( $state['extra'], $url );
				}
				return;
			}
			self::record_page( $state, $url, $answer, 'extra', false );
			return;
		}
		// Internal form addresses join the targets phase, results kept apart.
		foreach ( $state['actions'] as $url => $result ) {
			if ( null === $result ) {
				$state['actions'][ $url ] = false; // Marker: still to resolve.
			}
		}
		$state['phase'] = 'targets';
	}

	/**
	 * Resolve the next internal target (then the internal form addresses).
	 *
	 * @param array $state Run state.
	 * @return void
	 */
	private static function next_target( array &$state ) {
		$overtime = self::now() - (int) $state['started'] > (int) $state['budgets']['seconds'];
		$count    = count( $state['targets'] );
		while ( $state['cursor'] < $count ) {
			$i = (int) $state['cursor'];
			++$state['cursor'];
			$target = $state['targets'][ $i ];
			if ( ! $target['internal'] || 'embed' === $target['kind'] ) {
				continue; // The hub's to ask.
			}
			if ( $overtime ) {
				$state['truncated']               = true;
				$state['targets'][ $i ]['result'] = array(
					'status' => null,
					'error'  => 'not_asked',
					'via'    => null,
				);
				continue;
			}
			$result                           = self::resolve( $state, $target['url'], $target['kind'] );
			$state['targets'][ $i ]['result'] = $result;
			if ( self::gave_up( $state, null === $result['status'] && self::unanswered( $result['error'] ), $i ) ) {
				return;
			}
			if ( self::is_temporary( $result ) ) {
				$state['recheck'][] = $i;
			}
			return;
		}
		foreach ( $state['actions'] as $url => $result ) {
			if ( false !== $result ) {
				continue;
			}
			if ( $overtime ) {
				unset( $state['actions'][ $url ] );
				continue;
			}
			$state['actions'][ $url ] = self::resolve( $state, $url, 'action' );
			return;
		}
		if ( ! empty( $state['recheck'] ) ) {
			$state['recheck']    = array_slice( $state['recheck'], 0, self::RECHECK_MAX );
			$state['recheck_at'] = self::now() + self::RECHECK_DELAY;
			$state['phase']      = 'recheck';
			return;
		}
		$state['phase'] = 'report';
	}

	/**
	 * Ask a usually-temporary failure once more; the second answer stands.
	 *
	 * @param array $state Run state.
	 * @return void
	 */
	private static function next_recheck( array &$state ) {
		if ( empty( $state['recheck'] ) ) {
			$state['phase'] = 'report';
			return;
		}
		$i      = (int) array_shift( $state['recheck'] );
		$target = $state['targets'][ $i ];
		$result = self::probe_both( $state, $target['url'] );
		if ( null !== $result['status'] || ! self::unanswered( $result['error'] ) ) {
			$result['rechecked']              = true;
			$state['targets'][ $i ]['result'] = $result;
		} else {
			$state['targets'][ $i ]['result']['rechecked'] = true;
		}
	}

	// -----------------------------------------------------------------
	// Pages and targets
	// -----------------------------------------------------------------

	/**
	 * Record one fetched page and take in what it names.
	 *
	 * @param array  $state   Run state.
	 * @param string $url     Its address.
	 * @param array  $answer  `fetch_page()` answer.
	 * @param string $source  `home|sitemap|crawl|extra`.
	 * @param bool   $walk    Take in its targets (not for the hub's extra pages).
	 * @return void
	 */
	private static function record_page( array &$state, $url, array $answer, $source, $walk = true ) {
		$index                       = count( $state['pages'] );
		$state['page_index'][ $url ] = $index;
		$state['queued'][ $url ]     = $source;
		$state['pages'][]            = array(
			'url'     => $url,
			'status'  => $answer['status'],
			'bytes'   => strlen( (string) $answer['body'] ),
			'vantage' => $answer['vantage'],
			'source'  => $source,
			'error'   => $answer['error'],
		);
		$body                        = (string) $answer['body'];
		if ( '' === $body || null === $answer['status'] || $answer['status'] < 200 || $answer['status'] >= 300 ) {
			return;
		}
		// Relative addresses are read against the address that answered: after
		// `/about` → 301 → `/about/`, `team/` is `/about/team/`, as a browser
		// reads it. `request()` follows only hops on the site, so it is ours.
		$base = isset( $answer['url'] ) && '' !== (string) $answer['url'] && self::internal( (string) $answer['url'] ) ? (string) $answer['url'] : $url;
		if ( Page_Parser::has_form( $body ) ) {
			self::keep_form_page( $state, $index, $body );
			foreach ( Page_Parser::form_actions( $base, $body ) as $action ) {
				if ( self::internal( $action ) && ! array_key_exists( $action, $state['actions'] ) && count( $state['actions'] ) < 100 ) {
					$state['actions'][ $action ] = null;
				}
			}
		}
		if ( ! $walk ) {
			return;
		}
		$seen = array();
		foreach ( Page_Parser::targets( $base, $body ) as $item ) {
			$target = $item['url'];
			if ( isset( $state['excluded'][ $target ] ) || Page_Parser::excluded( $target, $state['exclusions'] ) ) {
				$state['excluded'][ $target ] = 1;
				continue;
			}
			if ( isset( $state['index'][ $target ] ) ) {
				$t = $state['index'][ $target ];
				if ( $item['embedded'] ) {
					$state['targets'][ $t ]['embedded'] = true;
				}
				if ( isset( $seen[ $target ] ) || in_array( $index, $state['targets'][ $t ]['pages_seen'], true ) ) {
					continue;
				}
				$seen[ $target ]                        = true;
				$state['targets'][ $t ]['pages_seen'][] = $index;
				++$state['targets'][ $t ]['occurrences'];
				if ( count( $state['targets'][ $t ]['found_on'] ) < self::MAX_FOUND_ON ) {
					$state['targets'][ $t ]['found_on'][] = $index;
				}
				continue;
			}
			if ( count( $state['targets'] ) >= (int) $state['budgets']['targets'] ) {
				$state['truncated'] = true;
				break;
			}
			$seen[ $target ]           = true;
			$internal                  = self::internal( $target );
			$state['index'][ $target ] = count( $state['targets'] );
			$state['targets'][]        = array(
				'url'         => $target,
				'kind'        => $item['kind'],
				'internal'    => $internal,
				'embedded'    => (bool) $item['embedded'],
				'found_on'    => array( $index ),
				'pages_seen'  => array( $index ),
				'occurrences' => 1,
				'anchor'      => $item['label'],
				'result'      => null,
			);
			if ( 'link' === $item['kind'] && $internal && ! isset( $state['queued'][ $target ] )
				&& Page_Parser::is_page( $target ) && count( $state['queued'] ) < (int) $state['budgets']['pages'] * 4 ) {
				$state['queued'][ $target ] = 'crawl';
				$state['queue'][]           = $target;
			}
		}
	}

	/**
	 * Keep a page that holds a form, for the hub's form parser.
	 *
	 * @param array  $state Run state.
	 * @param int    $index The page's index.
	 * @param string $body  Its markup.
	 * @return void
	 */
	private static function keep_form_page( array &$state, $index, $body ) {
		if ( count( $state['forms'] ) >= self::MAX_FORM_PAGES ) {
			$state['forms_cut'] = true;
			return;
		}
		$cut = strlen( $body ) > self::FORM_PAGE_BYTES;
		$raw = substr( $body, 0, self::FORM_PAGE_BYTES );
		if ( function_exists( 'gzencode' ) ) {
			$packed   = base64_encode( (string) gzencode( $raw, 6 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- transport encoding of a page for the hub.
			$encoding = 'gzip';
		} else {
			$packed   = base64_encode( $raw ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- transport encoding of a page for the hub.
			$encoding = 'plain';
		}
		if ( (int) $state['forms_size'] + strlen( $packed ) > self::FORMS_TOTAL ) {
			$state['forms_cut'] = true;
			return;
		}
		$state['forms_size'] += strlen( $packed );
		$state['forms'][]     = array(
			'page'      => $index,
			'encoding'  => $encoding,
			'html'      => $packed,
			'truncated' => $cut,
		);
	}

	/**
	 * Prove one internal address, cheapest way first.
	 *
	 * @param array  $state Run state.
	 * @param string $url   Address.
	 * @param string $kind  `link|image|action`.
	 * @return array `{status, error, via}`.
	 */
	private static function resolve( array &$state, $url, $kind ) {
		if ( isset( $state['page_index'][ $url ] ) ) {
			$page = $state['pages'][ $state['page_index'][ $url ] ];
			// A page that answered well, or failed for a visitor, is settled;
			// one that failed only at the origin is asked publicly below.
			if ( null !== $page['status'] && ( $page['status'] < 400 || 'public' === $page['vantage'] || in_array( 'public', $state['vantage']['down'], true ) ) ) {
				return array(
					'status' => $page['status'],
					'error'  => null,
					'via'    => 'page',
				);
			}
		}
		if ( self::on_disk( $url ) ) {
			return array(
				'status' => 200,
				'error'  => null,
				'via'    => 'disk',
			);
		}
		if ( 'image' !== $kind && self::published_post( $url ) ) {
			return array(
				'status' => 200,
				'error'  => null,
				'via'    => 'post',
			);
		}
		return self::probe_both( $state, $url );
	}

	/**
	 * HEAD (then GET) through the run's vantage; a `local` failure is asked again publicly.
	 *
	 * @param array  $state Run state.
	 * @param string $url   Address.
	 * @return array `{status, error, via, challenge?}`.
	 */
	private static function probe_both( array &$state, $url ) {
		$used   = $state['vantage']['used'];
		$result = self::probe( $state, $url, $used );
		if ( 'local' === $used && ! self::passes( $result ) && ! in_array( 'public', $state['vantage']['down'], true ) ) {
			$second = self::probe( $state, $url, 'public' );
			if ( ! empty( $second['challenge'] ) ) {
				return $result; // The CDN would not let the server in; the origin's answer stands.
			}
			return $second;
		}
		return $result;
	}

	/**
	 * Whether a file under one of the site's own folders is on disk.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function on_disk( $url ) {
		$path = (string) Page_Parser::parse_url( $url, PHP_URL_PATH );
		if ( '' === $path || '/' === substr( $path, -1 ) ) {
			return false;
		}
		foreach ( self::folders() as $base_url => $base_dir ) {
			$base_path = rtrim( (string) Page_Parser::parse_url( $base_url, PHP_URL_PATH ), '/' ) . '/';
			if ( ! Page_Parser::same_site( $url, (string) Page_Parser::parse_url( $base_url, PHP_URL_HOST ) ) || 0 !== strpos( $path, $base_path ) ) {
				continue;
			}
			$relative = rawurldecode( substr( $path, strlen( $base_path ) ) );
			if ( '' === $relative || false !== strpos( $relative, "\0" ) ) {
				return false;
			}
			$root = realpath( $base_dir );
			$file = realpath( rtrim( $base_dir, '/\\' ) . '/' . $relative );
			if ( false === $root || false === $file ) {
				return false;
			}
			$root = rtrim( str_replace( '\\', '/', $root ), '/' ) . '/';
			$file = str_replace( '\\', '/', $file );
			return 0 === strpos( $file, $root ) && is_file( $file );
		}
		return false;
	}

	/**
	 * Whether the address is a published, unprotected post.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	private static function published_post( $url ) {
		if ( isset( self::$test['posts'] ) ) {
			return in_array( $url, self::$test['posts'], true );
		}
		if ( ! function_exists( 'url_to_postid' ) ) {
			return false;
		}
		$id = (int) url_to_postid( $url );
		if ( $id <= 0 ) {
			return false;
		}
		$post = get_post( $id );
		return $post && 'publish' === $post->post_status && '' === (string) $post->post_password;
	}

	/**
	 * Whether the two homepages name different sets of addresses.
	 *
	 * @param string $home        Home address.
	 * @param string $local       Origin markup.
	 * @param string $public_html Public markup.
	 * @return bool
	 */
	public static function differs( $home, $local, $public_html ) {
		$a     = array_unique( array_column( Page_Parser::targets( $home, (string) $local ), 'url' ) );
		$b     = array_unique( array_column( Page_Parser::targets( $home, (string) $public_html ), 'url' ) );
		$diff  = count( array_diff( $a, $b ) ) + count( array_diff( $b, $a ) );
		$union = count( array_unique( array_merge( $a, $b ) ) );
		return $diff > max( 3, (int) ceil( $union * 0.1 ) );
	}

	/**
	 * What the site publishes, from WordPress itself.
	 *
	 * @param int $limit Most addresses.
	 * @return array `{source: core|posts|none, urls}`.
	 */
	private static function sitemap( $limit ) {
		if ( isset( self::$test['sitemap'] ) ) {
			return self::$test['sitemap'];
		}
		$urls = array();
		try {
			if ( function_exists( 'wp_sitemaps_get_server' ) ) {
				$server = wp_sitemaps_get_server();
				if ( $server && method_exists( $server, 'sitemaps_enabled' ) && $server->sitemaps_enabled() && isset( $server->registry ) ) {
					foreach ( $server->registry->get_providers() as $provider ) {
						$subtypes = array_keys( (array) $provider->get_object_subtypes() );
						foreach ( $subtypes ? $subtypes : array( '' ) as $subtype ) {
							foreach ( (array) $provider->get_url_list( 1, $subtype ) as $entry ) {
								if ( isset( $entry['loc'] ) ) {
									$urls[] = (string) $entry['loc'];
								}
								if ( count( $urls ) >= $limit ) {
									break 3;
								}
							}
						}
					}
					if ( $urls ) {
						return array(
							'source' => 'core',
							'urls'   => array_values( array_unique( $urls ) ),
						);
					}
				}
			}
			if ( function_exists( 'get_posts' ) ) {
				$types = array_diff( array_values( get_post_types( array( 'public' => true ) ) ), array( 'attachment' ) );
				$ids   = get_posts(
					array(
						'post_type'        => $types,
						'post_status'      => 'publish',
						'has_password'     => false,
						'numberposts'      => $limit,
						'orderby'          => 'modified',
						'fields'           => 'ids',
						'suppress_filters' => false,
					)
				);
				foreach ( (array) $ids as $id ) {
					$link = get_permalink( $id );
					if ( $link ) {
						$urls[] = (string) $link;
					}
				}
				if ( $urls ) {
					return array(
						'source' => 'posts',
						'urls'   => array_values( array_unique( $urls ) ),
					);
				}
			}
		} catch ( \Throwable $e ) {
			return array(
				'source' => 'none',
				'urls'   => array(),
			);
		}
		return array(
			'source' => 'none',
			'urls'   => array(),
		);
	}

	// -----------------------------------------------------------------
	// Requests
	// -----------------------------------------------------------------

	/**
	 * GET a page: `{status, body, error, vantage, challenge, maintenance}`.
	 *
	 * @param array  $state   Run state.
	 * @param string $url     Address.
	 * @param string $vantage `local|public`.
	 * @return array
	 */
	private static function fetch_page( array &$state, $url, $vantage ) {
		$answer = self::request( $state, 'GET', $url, $vantage, self::PAGE_READ );
		$type   = strtolower( (string) $answer['type'] );
		if ( '' !== $type && false === strpos( $type, 'text/html' ) && false === strpos( $type, 'application/xhtml+xml' ) ) {
			$answer['body'] = '';
		}
		return $answer;
	}

	/**
	 * Check one address exists: HEAD, then GET on a refusal (the hub's `_probe`).
	 *
	 * @param array  $state   Run state.
	 * @param string $url     Address.
	 * @param string $vantage `local|public`.
	 * @return array `{status, error, via, challenge?}`.
	 */
	private static function probe( array &$state, $url, $vantage ) {
		$head = self::request( $state, 'HEAD', $url, $vantage, 0 );
		if ( null !== $head['status'] && $head['status'] < 400 ) {
			return self::result( $head );
		}
		$get = self::request( $state, 'GET', $url, $vantage, 65536 );
		if ( null === $get['status'] && null !== $head['status'] ) {
			return self::result( $head );
		}
		return self::result( $get );
	}

	/**
	 * The wire shape of one answer.
	 *
	 * @param array $answer `request()` answer.
	 * @return array
	 */
	private static function result( array $answer ) {
		$out = array(
			'status' => $answer['status'],
			'error'  => $answer['error'],
			'via'    => $answer['vantage'],
		);
		if ( ! empty( $answer['challenge'] ) ) {
			$out['challenge'] = true;
		}
		return $out;
	}

	/**
	 * One request, its redirects followed only while they stay on the site.
	 *
	 * The HTTP layer follows nothing (`request_once()`): a loopback request
	 * pins the address it was made for to 127.0.0.1, and a redirect to
	 * another host or port must never inherit that pin — nor may a public
	 * one take the site to an address it would not ask about itself. So each
	 * hop is checked like a link (`internal()`); a redirect off the site is
	 * the answer (a 3xx, which passes), never fetched from here.
	 *
	 * @param array  $state   Run state.
	 * @param string $method  `GET|HEAD`.
	 * @param string $url     Address.
	 * @param string $vantage `local|public`.
	 * @param int    $read    Bytes of the body to keep.
	 * @return array `{status, body, type, error, vantage, challenge, maintenance, url}` — `url` is
	 *               the address that gave this answer (the last hop followed), the base
	 *               a page's relative links are read against.
	 */
	private static function request( array &$state, $method, $url, $vantage, $read ) {
		for ( $hop = 0; ; $hop++ ) {
			$answer        = self::request_once( $state, $method, $url, $vantage, $read );
			$answer['url'] = $url;
			$location      = isset( $answer['location'] ) ? (string) $answer['location'] : '';
			unset( $answer['location'] );
			if ( null === $answer['status'] || $answer['status'] < 300 || $answer['status'] >= 400 || '' === $location ) {
				return $answer;
			}
			$next = Page_Parser::absolute( $url, $location );
			if ( '' === $next || ! self::internal( $next ) ) {
				return $answer;
			}
			if ( $hop >= self::MAX_REDIRECTS ) {
				$answer['status'] = null;
				$answer['body']   = '';
				$answer['error']  = 'too_many_redirects';
				return $answer;
			}
			$url = $next;
		}
	}

	/**
	 * One request: paced, counted, signed out, through the vantage asked, no redirect followed.
	 *
	 * @param array  $state   Run state.
	 * @param string $method  `GET|HEAD`.
	 * @param string $url     Address.
	 * @param string $vantage `local|public`.
	 * @param int    $read    Bytes of the body to keep.
	 * @return array `{status, body, type, error, vantage, challenge, maintenance, location}`.
	 */
	private static function request_once( array &$state, $method, $url, $vantage, $read ) {
		self::pace( 'local' === $vantage ? self::LOCAL_GAP_MS : (int) $state['public_gap'], $vantage );
		++$state['requests'][ $vantage ];
		if ( isset( self::$test['request'] ) ) {
			$answer = call_user_func( self::$test['request'], $method, $url, $vantage );
			return array_merge(
				array(
					'status'      => null,
					'body'        => '',
					'type'        => 'text/html',
					'error'       => null,
					'vantage'     => $vantage,
					'challenge'   => false,
					'maintenance' => false,
				),
				$answer,
				array( 'vantage' => $vantage )
			);
		}
		$args = array(
			'method'      => $method,
			'timeout'     => self::TIMEOUT,
			'redirection' => 0, // Followed one hop at a time in `request()`.
			// At 127.0.0.1 the certificate is the origin's, often one only the
			// CDN in front trusts; publicly it is what a visitor's browser checks.
			'sslverify'   => 'local' !== $vantage,
			'headers'     => array( 'Cache-Control' => 'no-cache' ),
			'user-agent'  => sprintf( 'Bulwarden/%s (link check)', defined( 'BULW_VERSION' ) ? BULW_VERSION : '0' ),
		);
		if ( $read > 0 ) {
			$args['limit_response_size'] = $read;
		}
		if ( 'local' === $vantage ) {
			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
			$port = wp_parse_url( $url, PHP_URL_PORT );
			if ( ! $port ) {
				$port = 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) ? 443 : 80;
			}
			self::$resolve  = sprintf( '%s:%d:127.0.0.1', $host, $port );
			self::$resolved = false;
			add_action( 'http_api_curl', array( __CLASS__, 'pin_loopback' ), 10, 3 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's.
		}
		$response = wp_remote_request( $url, $args );
		if ( 'local' === $vantage ) {
			remove_action( 'http_api_curl', array( __CLASS__, 'pin_loopback' ), 10 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's.
			self::$resolve = '';
			if ( ! self::$resolved ) {
				// Without curl the request went to the public address: not a loopback answer.
				return array(
					'status'      => null,
					'body'        => '',
					'type'        => '',
					'error'       => 'no_answer',
					'vantage'     => $vantage,
					'challenge'   => false,
					'maintenance' => false,
					'no_curl'     => true,
				);
			}
		}
		if ( is_wp_error( $response ) ) {
			return array(
				'status'      => null,
				'body'        => '',
				'type'        => '',
				'error'       => self::error_id( $response->get_error_message() ),
				'vantage'     => $vantage,
				'challenge'   => false,
				'maintenance' => false,
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = 'HEAD' === $method ? '' : (string) wp_remote_retrieve_body( $response );
		if ( $read > 0 ) {
			$body = substr( $body, 0, $read );
		}
		$location  = wp_remote_retrieve_header( $response, 'location' );
		$mitigated = strtolower( (string) wp_remote_retrieve_header( $response, 'cf-mitigated' ) );
		$challenge = false !== strpos( $mitigated, 'challenge' )
			|| ( in_array( $status, array( 403, 503 ), true ) && ( false !== strpos( $body, 'challenge-platform' ) || false !== strpos( $body, '/cdn-cgi/challenge' ) ) );
		return array(
			'status'      => $status > 0 ? $status : null,
			'body'        => $body,
			'type'        => (string) wp_remote_retrieve_header( $response, 'content-type' ),
			'error'       => $status > 0 ? null : 'no_answer',
			'vantage'     => $vantage,
			'challenge'   => $challenge,
			'maintenance' => 'on' === strtolower( (string) wp_remote_retrieve_header( $response, 'x-bulwarden-maintenance' ) ),
			'location'    => is_array( $location ) ? (string) reset( $location ) : (string) $location,
		);
	}

	/**
	 * `http_api_curl`: send the loopback request to 127.0.0.1, keeping the host name.
	 *
	 * @param resource|\CurlHandle $handle Curl handle.
	 * @param array                $args   Request arguments.
	 * @param string               $url    Address.
	 */
	public static function pin_loopback( $handle, $args = array(), $url = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- core's hook signature.
		if ( '' === self::$resolve || ! defined( 'CURLOPT_RESOLVE' ) ) {
			return;
		}
		curl_setopt( $handle, CURLOPT_RESOLVE, array( self::$resolve ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- inside core's own curl hook.
		self::$resolved = true;
	}

	/**
	 * Keep the gap between two requests of one vantage.
	 *
	 * @param int    $gap_ms  Milliseconds.
	 * @param string $vantage Vantage.
	 * @return void
	 */
	private static function pace( $gap_ms, $vantage ) {
		if ( isset( self::$test['request'] ) || $gap_ms <= 0 ) {
			return;
		}
		$now = microtime( true );
		if ( isset( self::$last[ $vantage ] ) ) {
			$wait = $gap_ms / 1000 - ( $now - self::$last[ $vantage ] );
			if ( $wait > 0 ) {
				usleep( (int) ( $wait * 1000000 ) );
			}
		}
		self::$last[ $vantage ] = microtime( true );
	}

	/**
	 * An error id for a transport failure (cURL's number, read off core's message).
	 *
	 * @param string $message WP_Error message.
	 * @return string
	 */
	public static function error_id( $message ) {
		if ( preg_match( '/cURL error (\d+)/', (string) $message, $m ) ) {
			$code = (int) $m[1];
			if ( 28 === $code ) {
				return 'timeout';
			}
			if ( 6 === $code ) {
				return 'dns';
			}
			if ( in_array( $code, array( 35, 51, 58, 60, 77 ), true ) ) {
				return 'tls';
			}
			if ( 47 === $code ) {
				return 'too_many_redirects';
			}
		}
		if ( false !== stripos( (string) $message, 'redirect' ) ) {
			return 'too_many_redirects';
		}
		if ( false !== stripos( (string) $message, 'timed out' ) ) {
			return 'timeout';
		}
		return 'no_answer';
	}

	// -----------------------------------------------------------------
	// Giving up, temporary failures
	// -----------------------------------------------------------------

	/**
	 * Count an unanswered request; past `ABORT_AFTER` in a row, stop asking that way.
	 *
	 * Through `local`, the run moves to `public` (unless the hub forbade it).
	 * Through `public` (or with no way left), the run stops: what it had not
	 * asked is `not_asked`, and the silences that led there are not findings —
	 * they are what a host's rate limiter looks like.
	 *
	 * @param array    $state      Run state.
	 * @param bool     $unanswered Whether this request went unanswered.
	 * @param int|null $target     Index of the target it was about, if any.
	 * @return bool Whether the run stopped.
	 */
	private static function gave_up( array &$state, $unanswered, $target = null ) {
		if ( ! $unanswered ) {
			$state['streak'] = array();
			return false;
		}
		$state['streak'][] = $target;
		if ( count( $state['streak'] ) < self::ABORT_AFTER ) {
			return false;
		}
		$used = $state['vantage']['used'];
		if ( 'local' === $used && 'auto' === $state['vantage']['asked'] && ! in_array( 'public', $state['vantage']['down'], true ) ) {
			$state['vantage']['down'][]   = 'local';
			$state['vantage']['used']     = 'public';
			$state['vantage']['switched'] = 'local_unavailable';
			foreach ( $state['streak'] as $i ) {
				if ( null !== $i ) {
					$state['targets'][ $i ]['result'] = null; // Asked again through the public address.
					$state['cursor']                  = min( (int) $state['cursor'], (int) $i );
				}
			}
			$state['streak'] = array();
			return true;
		}
		foreach ( $state['streak'] as $i ) {
			if ( null !== $i ) {
				$state['targets'][ $i ]['result'] = array(
					'status' => null,
					'error'  => 'not_asked',
					'via'    => null,
				);
			}
		}
		$state['truncated'] = true;
		$state['reason']    = count( array_filter( $state['pages'], array( __CLASS__, 'answered' ) ) ) ? 'stopped_answering' : 'cannot_reach_itself';
		self::skip_rest( $state );
		$state['phase'] = 'report';
		return true;
	}

	/**
	 * Mark everything internal not yet asked as `not_asked`.
	 *
	 * @param array $state Run state.
	 * @return void
	 */
	private static function skip_rest( array &$state ) {
		foreach ( $state['targets'] as $i => $target ) {
			if ( $target['internal'] && 'embed' !== $target['kind'] && null === $target['result'] ) {
				$state['targets'][ $i ]['result'] = array(
					'status' => null,
					'error'  => 'not_asked',
					'via'    => null,
				);
			}
		}
		foreach ( $state['actions'] as $url => $result ) {
			if ( ! is_array( $result ) ) {
				unset( $state['actions'][ $url ] );
			}
		}
		$state['queue']   = array();
		$state['recheck'] = array();
	}

	/**
	 * Whether a page entry got an answer.
	 *
	 * @param array $page Page entry.
	 * @return bool
	 */
	private static function answered( $page ) {
		return null !== $page['status'];
	}

	/**
	 * Whether an error id means nobody answered.
	 *
	 * @param string|null $error Error id.
	 * @return bool
	 */
	private static function unanswered( $error ) {
		return in_array( $error, array( 'no_answer', 'timeout' ), true );
	}

	/**
	 * Whether a result passes (a status below 400).
	 *
	 * @param array $result Result.
	 * @return bool
	 */
	private static function passes( array $result ) {
		return null !== $result['status'] && $result['status'] < 400;
	}

	/**
	 * Whether a failure is the kind often gone a minute later.
	 *
	 * @param array $result Result.
	 * @return bool
	 */
	private static function is_temporary( array $result ) {
		if ( null !== $result['status'] ) {
			return in_array( (int) $result['status'], self::TEMPORARY_STATUSES, true );
		}
		return self::unanswered( $result['error'] );
	}

	// -----------------------------------------------------------------
	// The result
	// -----------------------------------------------------------------

	/**
	 * Build the result, hand it to the hub, keep it for `status`, audit it.
	 *
	 * @param array       $control Control row.
	 * @param array|null  $state   Run state, or null when it was lost.
	 * @param string|null $reason  Failure reason id, or null.
	 * @return void
	 */
	private static function finish( array $control, $state, $reason ) {
		$run     = isset( $control['run'] ) ? (string) $control['run'] : '';
		$payload = self::payload( $run, $state, $reason );
		self::write_json( self::file_name( 'result', $control ), $payload );
		self::delete_file( self::file_name( 'run', $control ) );
		self::unschedule( $run );

		$posted = false;
		if ( ! empty( $control['result_url'] ) && ! empty( $control['token'] ) && self::callback_allowed( (string) $control['result_url'] ) ) {
			$posted = self::post( (string) $control['result_url'], (string) $control['token'], $payload );
		}
		$control['state']       = 'failed' === $payload['state'] ? 'failed' : 'done';
		$control['phase']       = 'done';
		$control['progress_at'] = self::now();
		$control['finished_at'] = self::now();
		$control['posted']      = $posted;
		if ( $posted ) {
			$control['token'] = '';
		}
		self::save_control( $control );

		if ( class_exists( Audit_Log::class ) && defined( Audit_Log::class . '::LINKS_CHECKED' ) ) {
			Audit_Log::record(
				Audit_Log::LINKS_CHECKED,
				array(
					'run'     => $run,
					'state'   => $payload['state'],
					'reason'  => $payload['reason'],
					'pages'   => count( $payload['pages'] ),
					'targets' => count( $payload['targets'] ),
					'vantage' => $payload['vantage']['used'],
					'posted'  => $posted,
				)
			);
		}
	}

	/**
	 * The wire shape of a finished run.
	 *
	 * @param string      $run    Run id.
	 * @param array|null  $state  Run state.
	 * @param string|null $reason Failure reason id.
	 * @return array
	 */
	public static function payload( $run, $state, $reason ) {
		$failed = in_array( $reason, array( 'cannot_reach_itself', 'maintenance', 'exception' ), true ) || ! is_array( $state );
		$out    = array(
			'run'             => $run,
			'format'          => 1,
			'agent_version'   => defined( 'BULW_VERSION' ) ? BULW_VERSION : '',
			'state'           => $failed ? 'failed' : 'done',
			'reason'          => is_array( $state ) || null !== $reason ? $reason : 'exception',
			'truncated'       => is_array( $state ) && ! empty( $state['truncated'] ),
			'vantage'         => array(
				'asked'    => 'auto',
				'used'     => null,
				'switched' => null,
				'local'    => null,
				'public'   => null,
			),
			'sitemap'         => array(
				'source' => 'none',
				'count'  => 0,
			),
			'pages'           => array(),
			'targets'         => array(),
			'form_actions'    => array(),
			'forms'           => array(),
			'forms_truncated' => false,
			'excluded'        => 0,
			'requests'        => array(
				'local'  => 0,
				'public' => 0,
			),
			'seconds'         => 0,
		);
		if ( ! is_array( $state ) ) {
			return $out;
		}
		$out['vantage']         = array(
			'asked'    => $state['vantage']['asked'],
			'used'     => $state['vantage']['used'],
			'switched' => $state['vantage']['switched'],
			'local'    => $state['vantage']['local'],
			'public'   => $state['vantage']['public'],
		);
		$out['sitemap']         = $state['sitemap'];
		$out['pages']           = $state['pages'];
		$out['forms']           = $state['forms'];
		$out['forms_truncated'] = ! empty( $state['forms_cut'] );
		$out['excluded']        = count( $state['excluded'] );
		$out['requests']        = $state['requests'];
		$out['seconds']         = max( 0, self::now() - (int) $state['started'] );
		foreach ( $state['targets'] as $target ) {
			unset( $target['pages_seen'] );
			$out['targets'][] = $target;
		}
		foreach ( $state['actions'] as $url => $result ) {
			if ( is_array( $result ) ) {
				$out['form_actions'][] = array_merge( array( 'url' => $url ), $result );
			}
		}
		return $out;
	}

	/**
	 * POST the result to the hub with the run's bearer token.
	 *
	 * @param string $url     Result address.
	 * @param string $token   Bearer token.
	 * @param array  $payload Result.
	 * @return bool Whether the hub took it.
	 */
	private static function post( $url, $token, array $payload ) {
		if ( isset( self::$test['post'] ) ) {
			return (bool) call_user_func( self::$test['post'], $url, $token, $payload );
		}
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 60,
				'headers' => array(
					'X-JGM-Key'         => (string) Settings_Store::get( 'client.api_key' ),
					'X-JGM-Links-Token' => $token,
					'Content-Type'      => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return false;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		return $code >= 200 && $code < 300;
	}

	// -----------------------------------------------------------------
	// Control row, files, cron
	// -----------------------------------------------------------------

	/**
	 * The control row, or an empty array.
	 *
	 * @return array
	 */
	private static function control() {
		wp_cache_delete( self::OPTION, 'options' );
		$row = get_option( self::OPTION, array() );
		if ( ! is_array( $row ) ) {
			return array();
		}
		// A finished result is kept only `RESULT_TTL`.
		if ( isset( $row['finished_at'] ) && (int) $row['finished_at'] < self::now() - self::RESULT_TTL ) {
			self::delete_file( self::file_name( 'result', $row ) );
			delete_option( self::OPTION );
			return array();
		}
		return $row;
	}

	/**
	 * Write the control row (not autoloaded).
	 *
	 * @param array $row Control row.
	 * @return void
	 */
	private static function save_control( array $row ) {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $row, '', 'no' );
			return;
		}
		update_option( self::OPTION, $row, false );
	}

	/**
	 * Whether a run is running and has moved recently.
	 *
	 * @param array $control Control row.
	 * @return bool
	 */
	private static function is_live( array $control ) {
		return ! empty( $control['run'] ) && 'running' === ( isset( $control['state'] ) ? $control['state'] : '' )
			&& (int) $control['progress_at'] >= self::now() - self::STALE_AFTER;
	}

	/**
	 * Schedule the next tick.
	 *
	 * @param string $run   Run id.
	 * @param int    $delay Seconds from now.
	 * @return bool Whether the event is on the schedule.
	 */
	private static function schedule_tick( $run, $delay ) {
		$args = array( $run, 'now' );
		if ( ! wp_next_scheduled( self::CRON_HOOK, $args ) ) {
			wp_schedule_single_event( self::now() + max( 0, (int) $delay ), self::CRON_HOOK, $args );
		}
		return (bool) wp_next_scheduled( self::CRON_HOOK, $args );
	}

	/**
	 * Queue the fallback that resumes a tick which never came back.
	 *
	 * @param string $run Run id.
	 * @return void
	 */
	private static function arm_watchdog( $run ) {
		$args = array( $run, 'watchdog' );
		$next = wp_next_scheduled( self::CRON_HOOK, $args );
		if ( $next ) {
			wp_unschedule_event( $next, self::CRON_HOOK, $args );
		}
		wp_schedule_single_event( self::now() + self::WATCHDOG, self::CRON_HOOK, $args );
	}

	/**
	 * Remove a run's events.
	 *
	 * @param string $run Run id.
	 * @return void
	 */
	private static function unschedule( $run ) {
		if ( '' === (string) $run ) {
			return;
		}
		foreach ( array( 'now', 'watchdog' ) as $kind ) {
			$args = array( $run, $kind );
			$next = wp_next_scheduled( self::CRON_HOOK, $args );
			while ( $next ) {
				wp_unschedule_event( $next, self::CRON_HOOK, $args );
				$next = wp_next_scheduled( self::CRON_HOOK, $args );
			}
		}
	}

	/**
	 * Remove a run's events and working state.
	 *
	 * @param string $run Run id.
	 * @return void
	 */
	private static function clear_ticks( $run ) {
		self::unschedule( $run );
		// Every run's files, not only this one's: one run lives at a time, and
		// a run that died between writes leaves nothing behind this way.
		$dir = self::work_dir();
		if ( '' === $dir ) {
			return;
		}
		$names = array_merge(
			array( 'run.json', 'result.json', 'run.json.tmp', 'result.json.tmp' ),
			array_map( 'basename', (array) glob( $dir . '/run-*.json*' ) ),
			array_map( 'basename', (array) glob( $dir . '/result-*.json*' ) )
		);
		foreach ( $names as $name ) {
			self::delete_file( $name );
		}
	}

	/**
	 * Ask for the next tick right away.
	 *
	 * @param float $tick_started microtime() of the calling tick, 0 outside one.
	 * @return void
	 */
	private static function kick( $tick_started ) {
		if ( isset( self::$test['request'] ) ) {
			return;
		}
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() && class_exists( Cron_Kick::class ) ) {
			Cron_Kick::successor( site_url(), $tick_started );
		} elseif ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Take the tick lease (a `flock` in the work folder), or false.
	 *
	 * @return resource|false|true
	 */
	private static function lease() {
		if ( isset( self::$test['request'] ) ) {
			return true;
		}
		$dir = self::work_dir();
		if ( '' === $dir ) {
			return false;
		}
		$handle = fopen( $dir . '/tick.lock', 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- a lock file.
		if ( ! $handle ) {
			return false;
		}
		if ( ! flock( $handle, LOCK_EX | LOCK_NB ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return false;
		}
		return $handle;
	}

	/**
	 * Give the lease back.
	 *
	 * @param resource|true $handle Lease.
	 * @return void
	 */
	private static function release( $handle ) {
		if ( is_resource( $handle ) ) {
			flock( $handle, LOCK_UN );
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
	}

	/**
	 * `uploads/bulw-links`, created and denied to the web; '' when it cannot be.
	 *
	 * @return string
	 */
	public static function work_dir() {
		if ( isset( self::$test['dir'] ) ) {
			return self::$test['dir'];
		}
		$uploads = wp_upload_dir( null, false );
		if ( empty( $uploads['basedir'] ) ) {
			return '';
		}
		$base = rtrim( str_replace( '\\', '/', $uploads['basedir'] ), '/' ) . '/bulw-links';
		if ( ! is_dir( $base ) && ! wp_mkdir_p( $base ) ) {
			return '';
		}
		$guards = array(
			'.htaccess'  => "Require all denied\nDeny from all\n",
			'index.html' => '',
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<authorization>\n\t\t\t<deny users=\"*\" />\n\t\t</authorization>\n\t</system.webServer>\n</configuration>\n",
		);
		foreach ( $guards as $name => $contents ) {
			if ( ! file_exists( $base . '/' . $name ) ) {
				file_put_contents( $base . '/' . $name, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		return $base;
	}

	/**
	 * Save the run state.
	 *
	 * @param array        $state Run state.
	 * @param array|string $files The control row, or its `files` key.
	 * @return bool
	 */
	private static function save_state( array $state, $files ) {
		return self::write_json( self::file_name( 'run', $files ), $state );
	}

	/**
	 * The name of a run's state (`run`) or result (`result`) file.
	 *
	 * Random per run (`files` in the control row, 1.72.0): the folder is
	 * denied to the web only by `.htaccess`/`web.config`, which nginx and
	 * `AllowOverride None` ignore, and a fixed name made the result — form
	 * pages included — one guess away. A control row from before (no key)
	 * keeps the old fixed name so a run in flight across an update finishes.
	 *
	 * @param string       $kind  `run` or `result`.
	 * @param array|string $files The control row, or its `files` key.
	 * @return string
	 */
	private static function file_name( $kind, $files ) {
		if ( is_array( $files ) ) {
			$files = isset( $files['files'] ) ? (string) $files['files'] : '';
		}
		return preg_match( '/^[a-f0-9]{32}$/', (string) $files ) ? sprintf( '%s-%s.json', $kind, $files ) : $kind . '.json';
	}

	/**
	 * Write a JSON file in the work folder, whole or not at all.
	 *
	 * @param string $name File name.
	 * @param array  $data Data.
	 * @return bool
	 */
	private static function write_json( $name, array $data ) {
		$dir = self::work_dir();
		if ( '' === $dir ) {
			return false;
		}
		$json = wp_json_encode( $data, JSON_PARTIAL_OUTPUT_ON_ERROR );
		if ( ! is_string( $json ) ) {
			return false;
		}
		$temp = $dir . '/' . $name . '.tmp';
		if ( false === file_put_contents( $temp, $json ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return false;
		}
		return rename( $temp, $dir . '/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
	}

	/**
	 * Read a JSON file from the work folder, or null.
	 *
	 * @param string $name File name.
	 * @return array|null
	 */
	private static function read_json( $name ) {
		$dir = self::work_dir();
		if ( '' === $dir || ! is_file( $dir . '/' . $name ) ) {
			return null;
		}
		$data = json_decode( (string) file_get_contents( $dir . '/' . $name ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Delete a file in the work folder.
	 *
	 * @param string $name File name.
	 * @return void
	 */
	private static function delete_file( $name ) {
		$dir = self::work_dir();
		if ( '' !== $dir && is_file( $dir . '/' . $name ) ) {
			wp_delete_file( $dir . '/' . $name );
		}
	}

	// -----------------------------------------------------------------
	// Small things
	// -----------------------------------------------------------------

	/**
	 * Whether the result address is on the paired hub (host, and port when both name one).
	 *
	 * Absence grants, as for every callback: a site that never learned a hub
	 * address is not refused.
	 *
	 * @param string $url Result address.
	 * @return bool
	 */
	public static function callback_allowed( $url ) {
		$parts  = wp_parse_url( (string) $url );
		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || empty( $parts['host'] ) || isset( $parts['user'] ) ) {
			return false;
		}
		$hub = (string) Settings_Store::get( 'client.hub_url' );
		if ( '' === $hub ) {
			return true;
		}
		$hub_parts = wp_parse_url( $hub );
		if ( strtolower( isset( $hub_parts['host'] ) ? $hub_parts['host'] : '' ) !== strtolower( $parts['host'] ) ) {
			return false;
		}
		if ( isset( $hub_parts['port'], $parts['port'] ) && (int) $hub_parts['port'] !== (int) $parts['port'] ) {
			return false;
		}
		return true;
	}

	/**
	 * The fact the hub reads about one vantage: `ok` or an error id.
	 *
	 * @param array $answer `request()` answer.
	 * @return string
	 */
	private static function vantage_fact( array $answer ) {
		if ( ! empty( $answer['challenge'] ) ) {
			return 'challenge';
		}
		if ( ! empty( $answer['no_curl'] ) ) {
			return 'no_curl';
		}
		return null === $answer['status'] ? (string) $answer['error'] : 'ok';
	}

	/**
	 * The site's own folders that serve files, address => path.
	 *
	 * @return array
	 */
	private static function folders() {
		if ( isset( self::$test['folders'] ) ) {
			return self::$test['folders'];
		}
		$out     = array();
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['baseurl'] ) && ! empty( $uploads['basedir'] ) ) {
			$out[ $uploads['baseurl'] ] = $uploads['basedir'];
		}
		$out[ content_url() ]  = WP_CONTENT_DIR;
		$out[ includes_url() ] = ABSPATH . WPINC;
		return $out;
	}

	/**
	 * The home address with a trailing slash.
	 *
	 * @return string
	 */
	private static function home() {
		return isset( self::$test['home'] ) ? self::$test['home'] : home_url( '/' );
	}

	/**
	 * The home address's host.
	 *
	 * @return string
	 */
	private static function host() {
		return strtolower( (string) Page_Parser::parse_url( self::home(), PHP_URL_HOST ) );
	}

	/**
	 * Whether the site itself asks about an address: its own host on a port
	 * it serves on (`Page_Parser::same_origin()`). Anything else is the hub's
	 * to probe, like any external link — the host name alone let a page name
	 * a private service on this machine's other ports.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	private static function internal( $url ) {
		return Page_Parser::same_origin( $url, self::host(), self::ports() );
	}

	/**
	 * The ports the site serves on: the one its home and site addresses name,
	 * or 80 and 443 for one that names none (`http://` links on an `https://`
	 * site stay internal). A lab site on `localhost:8081` has only 8081.
	 *
	 * @return int[]
	 */
	private static function ports() {
		$addresses = array( self::home() );
		if ( ! isset( self::$test['home'] ) && function_exists( 'site_url' ) ) {
			$addresses[] = site_url( '/' );
		}
		$ports = array();
		foreach ( $addresses as $address ) {
			$port  = Page_Parser::parse_url( $address, PHP_URL_PORT );
			$ports = array_merge( $ports, $port ? array( (int) $port ) : array( 80, 443 ) );
		}
		return array_values( array_unique( $ports ) );
	}

	/**
	 * Unix time (tests move it).
	 *
	 * @return int
	 */
	private static function now() {
		return isset( self::$test['now'] ) ? (int) self::$test['now'] : time();
	}

	/**
	 * Whether this tick has used its budget.
	 *
	 * @param float $started microtime() at the tick's start.
	 * @return bool
	 */
	private static function tick_over( $started ) {
		$budget = defined( 'BULW_LINK_TICK_BUDGET' ) ? (float) BULW_LINK_TICK_BUDGET : (float) self::TICK_BUDGET;
		if ( isset( self::$test['tick_budget'] ) ) {
			$budget = (float) self::$test['tick_budget'];
		}
		return microtime( true ) - (float) $started >= $budget;
	}

	/**
	 * An integer clamped to [min, max], the default when absent or not a number.
	 *
	 * @param mixed $value Value.
	 * @param array $spec  [default, min, max].
	 * @return int
	 */
	private static function clamp( $value, array $spec ) {
		if ( ! is_numeric( $value ) ) {
			return (int) $spec[0];
		}
		return max( (int) $spec[1], min( (int) $spec[2], (int) $value ) );
	}

	/**
	 * A bounded list of non-empty strings.
	 *
	 * @param mixed $values Values.
	 * @param int   $count  Most kept.
	 * @param int   $length Longest kept.
	 * @return string[]
	 */
	private static function strings( $values, $count, $length ) {
		$out = array();
		foreach ( is_array( $values ) ? $values : array() as $value ) {
			if ( ! is_string( $value ) ) {
				continue;
			}
			$value = trim( $value );
			if ( '' !== $value && strlen( $value ) <= $length ) {
				$out[] = $value;
			}
			if ( count( $out ) >= $count ) {
				break;
			}
		}
		return $out;
	}
}
