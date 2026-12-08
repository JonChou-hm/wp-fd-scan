<?php
/**
 * SEORANKLINK Connector 1.5.0 — "Bot visits" in the SEORANKLINK account.
 *
 * Only when the site owner turns it on in the account (the account answers the hourly download with "bots": 1).
 * The plugin notes requests of known search and AI bots (time, bot, IP address, path, status code) in a small file
 * in wp-content/uploads/seoranklink/ and sends them with the next download. Visitors are never noted.
 * The account checks each bot by its published IP ranges and does not keep IP addresses.
 *
 * @package SEORANKLINK_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Known bots, the same ids as in the account; more exact names first. */
const SRL_AF_BOTS = array(
	7  => 'Claude-SearchBot',
	8  => 'Claude-User',
	6  => 'ClaudeBot',
	4  => 'OAI-SearchBot',
	5  => 'ChatGPT-User',
	3  => 'GPTBot',
	10 => 'Perplexity-User',
	9  => 'PerplexityBot',
	1  => 'Googlebot',
	2  => 'bingbot',
	11 => 'Applebot',
	12 => 'YandexBot',
	13 => 'DuckDuckBot',
	14 => 'meta-external',
	15 => 'Bytespider',
	16 => 'CCBot',
	17 => 'Amazonbot',
	18 => 'MistralAI-User',
);
const SRL_AF_BV_MAX = 2000000;

/**
 * Bot id by User-Agent, 0 for anything else.
 *
 * @param string $ua User-Agent.
 * @return int Bot id.
 */
function srl_af_bot_of( $ua ) {
	$ua = (string) $ua;
	if ( '' === $ua || strlen( $ua ) > 1000 ) {
		return 0;
	}
	foreach ( SRL_AF_BOTS as $id => $n ) {
		if ( false !== stripos( $ua, $n ) ) {
			return $id;
		}
	}
	return 0;
}

/**
 * The file with bot requests (the name depends on this site's connection, so it cannot be guessed).
 *
 * @return string Path or ''.
 */
function srl_af_bv_file() {
	$conn = srl_af_conn();
	if ( ! $conn ) {
		return '';
	}
	$up  = wp_upload_dir( null, false );
	$dir = trailingslashit( (string) $up['basedir'] ) . 'seoranklink';
	if ( ! is_dir( $dir ) ) {
		if ( ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );  // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		@file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );  // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
	return $dir . '/bv-' . substr( hash( 'sha256', (string) $conn['s'] . (string) $conn['k'] ), 0, 24 ) . '.log';
}

/**
 * Notes a request of a known bot after the page is sent (with its status code).
 */
function srl_af_bot_hit() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$st = srl_af_state();
	if ( empty( $st['bots'] ) ) {
		return;
	}
	$bot = srl_af_bot_of( isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '' );
	if ( ! $bot ) {
		return;
	}
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return;
	}
	$path = isset( $_SERVER['REQUEST_URI'] ) ? substr( (string) preg_replace( '/[\x00-\x20\x7F]+/', '', esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ), 0, 500 ) : '';
	if ( '' === $path ) {
		return;
	}
	if ( '/' !== $path[0] ) {
		$path = (string) wp_parse_url( $path, PHP_URL_PATH ) . ( wp_parse_url( $path, PHP_URL_QUERY ) ? '?' . wp_parse_url( $path, PHP_URL_QUERY ) : '' );
		if ( '' === $path || '/' !== $path[0] ) {
			return;
		}
	}
	$t = time();
	add_action(
		'shutdown',
		function () use ( $bot, $ip, $path, $t ) {
			$f = srl_af_bv_file();
			if ( '' === $f || ( is_file( $f ) && filesize( $f ) > SRL_AF_BV_MAX ) ) {
				return;
			}
			$code = (int) http_response_code();
			if ( $code < 100 ) {
				$code = 200;
			}
			@file_put_contents( $f, $t . "\t" . $bot . "\t" . $ip . "\t" . $code . "\t" . $path . "\n", FILE_APPEND | LOCK_EX );  // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		},
		999
	);
}
add_action( 'template_redirect', 'srl_af_bot_hit', 0 );

/**
 * Rows for the download: [[last time, bot, ip, path, code, count], …] up to ~100 KB, and the file part they came from.
 *
 * @return array [rows, position].
 */
function srl_af_bv_take() {
	$f = srl_af_bv_file();
	if ( '' === $f || ! is_file( $f ) ) {
		return array( array(), 0 );
	}
	$st = srl_af_state();
	if ( empty( $st['bots'] ) ) {
		wp_delete_file( $f );
		return array( array(), 0 );
	}
	$fh = fopen( $f, 'rb' );  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $fh ) {
		return array( array(), 0 );
	}
	$agg = array();
	$pos = 0;
	$sz  = 0;
	while ( false !== ( $ln = fgets( $fh, 1200 ) ) ) {  // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		$x = explode( "\t", rtrim( $ln, "\n" ), 5 );
		if ( 5 === count( $x ) ) {
			$k = $x[1] . "\t" . $x[2] . "\t" . $x[4] . "\t" . $x[3] . "\t" . gmdate( 'Ymd', (int) $x[0] );
			if ( ! isset( $agg[ $k ] ) ) {
				if ( $sz > 100000 || count( $agg ) >= 4000 ) {
					break;
				}
				$agg[ $k ] = array( (int) $x[0], (int) $x[1], $x[2], $x[4], (int) $x[3], 0 );
				$sz       += strlen( $x[4] ) + 40;
			}
			++$agg[ $k ][5];
			if ( $agg[ $k ][0] < (int) $x[0] ) {
				$agg[ $k ][0] = (int) $x[0];
			}
		}
		$pos = ftell( $fh );
	}
	fclose( $fh );  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	return array( array_values( $agg ), $pos );
}

/**
 * The account has the rows: drops the sent part of the file (lines written meanwhile stay).
 *
 * @param int $pos End of the sent part.
 */
function srl_af_bv_done( $pos ) {
	$f = srl_af_bv_file();
	if ( '' === $f || $pos <= 0 ) {
		return;
	}
	$fh = fopen( $f, 'c+b' );  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $fh ) {
		return;
	}
	if ( flock( $fh, LOCK_EX ) ) {
		fseek( $fh, $pos );
		$rest = stream_get_contents( $fh );
		ftruncate( $fh, 0 );
		rewind( $fh );
		if ( false !== $rest && '' !== $rest ) {
			fwrite( $fh, $rest );  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		}
		fflush( $fh );
		flock( $fh, LOCK_UN );
	}
	fclose( $fh );  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
}
