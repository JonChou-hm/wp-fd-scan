<?php
/**
 * Heuristic malware signature scanning (scan Layer B).
 *
 * Walks the site's files looking for the code patterns remote-control scripts and injected
 * malicious code actually use. Every pattern is deliberately narrow — a decoder on
 * its own is common and honest, a decoder feeding straight into code execution
 * is not — because a heuristic scanner earns its keep only while agencies keep
 * reading its output. The checksum verifier (Layer A) is the high-confidence
 * half of the scan.
 *
 * **This class ships no patterns (1.42.0).** The table is the hub's
 * (`sites/scanner_builtins.json` there), fetched by `Rule_Sync` and merged with
 * the hub's own additions by `Rule_Set`. Until 1.42.0 it lived in this file,
 * and a file holding several dozen remote-control script fingerprints is exactly what a
 * hosting provider's malware scanner quarantines — sites were suspended over
 * this plugin's own detector. What stays here is the walk: the chunking, the
 * per-file caps, the media gate and the structural `php_in_uploads` check.
 *
 * @package JGMaintenance
 */

namespace JGMaintenance\Scan;

defined( 'ABSPATH' ) || exit;

/**
 * Scans individual files for malware signatures.
 */
class Signature_Scanner {

	/**
	 * Skip files larger than this (bytes). Malware is small; multi-megabyte PHP
	 * is almost always a legitimate generated/vendored file, and scanning it
	 * costs far more than it finds.
	 */
	const MAX_FILE_SIZE = 3145728; // 3 MB

	/** Read files in chunks this size, with an overlap so a pattern can't hide on a boundary. */
	const CHUNK_SIZE = 262144; // 256 KB

	/**
	 * Bytes of each window carried into the next (1.72.1; was 1 KB).
	 *
	 * What has to fit is the longest *match*, not the longest pattern: a
	 * match that starts more than this many bytes before a chunk boundary and
	 * ends after it is cut short in the first window and starts before the
	 * second, so neither sees it. The hub's built-in rules bridge one to three
	 * KB of code between their two halves (`.{0,3000}` and the like), and with
	 * 1 KB such a match on a boundary was missed outright. 32 KB is ten times
	 * the longest built-in reach and costs an eighth of a chunk re-read, only
	 * on files over 256 KB. A match that starts inside the overlap is found
	 * whole in the next window; each rule still reports once per file (`$seen`).
	 */
	const CHUNK_OVERLAP = 32768;

	/**
	 * Minimum identifier letters (a-zA-Z) required in the readable run after a bare
	 * `<?php`/`<?=` tag before it's treated as real PHP hidden in an uploads file.
	 * Real code always has letters (a function name, a keyword, at least a
	 * superglobal like $_GET); structured-but-coincidental binary (a gamma curve,
	 * an ICC colour profile) that happens to land in printable ASCII usually
	 * doesn't.
	 */
	const MIN_LETTERS_AFTER_TAG = 3;

	/** Extensions always worth scanning, wherever they live. */
	const SCAN_EXTENSIONS = array( 'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'phar', 'inc', 'js', 'html', 'htm', 'htaccess' );

	/**
	 * Media in uploads that the table reads only from the first PHP open tag on
	 * (1.37.4).
	 *
	 * Every uploads file is read, whatever its name, because the attack worth
	 * finding there is PHP hidden in an image. Running the whole table over the
	 * image to find it was the scan's single largest cost: on the big-data lab
	 * site, 9,249 JPEGs (1.5 GB) took 220 of the walk's 234 seconds, eighty-odd
	 * regexes over compressed bytes, none of which can mean anything there
	 * before PHP has been opened — bytes ahead of the first tag are never run,
	 * even under a handler that executes `.jpg`, and a browser refuses to run a
	 * script served as an image. So these are read for `MEDIA_ARM` first, and
	 * the table runs from the chunk that holds it onward; 4% of that site's
	 * media holds one by coincidence and is read in full, which is the price of
	 * matching the short tag too.
	 *
	 * Binary formats only. Anything a browser or an interpreter reads as text —
	 * svg, html, js, css, txt, csv, json, xml — keeps the whole table, and so
	 * does any extension not listed. A hub rule scoped to one of these
	 * extensions runs regardless: somebody asked for exactly this.
	 */
	const MEDIA_EXTENSIONS = array(
		'jpg',
		'jpeg',
		'jpe',
		'png',
		'gif',
		'webp',
		'avif',
		'heic',
		'heif',
		'bmp',
		'tif',
		'tiff',
		'ico',
		'psd',
		'mp4',
		'm4v',
		'mov',
		'webm',
		'mkv',
		'avi',
		'wmv',
		'flv',
		'mpg',
		'mpeg',
		'3gp',
		'mp3',
		'm4a',
		'wav',
		'ogg',
		'oga',
		'opus',
		'flac',
		'aac',
		'wma',
		'pdf',
		'doc',
		'docx',
		'xls',
		'xlsx',
		'ppt',
		'pptx',
		'odt',
		'ods',
		'odp',
		'zip',
		'gz',
		'tgz',
		'bz2',
		'xz',
		'7z',
		'rar',
		'tar',
		'woff',
		'woff2',
		'ttf',
		'otf',
		'eot',
	);

	/**
	 * A PHP open tag in any form PHP will run: `<?php`, `<?=`, or the short `<?`
	 * followed by whitespace, which runs wherever `short_open_tag` is on.
	 */
	const MEDIA_ARM = '/<\?(?:php|=|\s)/i';

	/**
	 * The signature table this scan actually runs — the hub's, see `Rule_Set`.
	 *
	 * @return array
	 */
	private static function patterns() {
		// Guarded like `Plugin::safe_init`: an interrupted manual file swap can
		// leave this file next to an older tree with no `Rule_Set` in it, or one
		// from before 1.42.0 whose `patterns()` still wants the table this file
		// no longer has. A scan that fatals mid-walk is worse than one with no
		// signatures, and `status()` — the method that came with the change —
		// is what tells the two `Rule_Set`s apart.
		if ( ! method_exists( __NAMESPACE__ . '\Rule_Set', 'status' ) ) {
			return array();
		}
		return Rule_Set::patterns();
	}

	/**
	 * Whether the hub has withdrawn a signature raised outside the table.
	 *
	 * Guarded like `patterns()`, and for the same reason: a missing `Rule_Set`
	 * must degrade to "nothing is withdrawn", never to a fatal inside a scan.
	 *
	 * @param string $id Finding id.
	 * @return bool
	 */
	private static function withdrawn( $id ) {
		if ( ! class_exists( __NAMESPACE__ . '\Rule_Set' ) ) {
			return false;
		}
		return Rule_Set::is_withdrawn( $id );
	}

	/**
	 * Whether a file is worth scanning at all.
	 *
	 * Anything with a scannable extension qualifies; so does *every* file under
	 * wp-content/uploads, because that is precisely where PHP hides inside a
	 * `.jpg`. Media files elsewhere are skipped.
	 *
	 * @param string $path       Absolute path.
	 * @param bool   $in_uploads Whether the path is under the uploads dir.
	 * @return bool
	 */
	public static function should_scan( $path, $in_uploads = false ) {
		$size = @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $size || $size > self::MAX_FILE_SIZE || 0 === $size ) {
			return false;
		}
		if ( $in_uploads ) {
			return true;
		}
		// `x.php.tmp`, `x.php.bak`, `x.php.suspected`: Apache's `AddHandler`
		// runs a file as PHP when *any* of its extensions is `.php`, and these
		// are also what a half-finished drop or a renamed shell is left as.
		// wp2shell left `.w2s_pre_<hex>.php.tmp` in the web root (1.41.0).
		if ( preg_match( '/\.(?:php\d?|phtml|phar)\.[a-z0-9_-]{1,16}$/i', basename( $path ) ) ) {
			return true;
		}
		$ext = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( '' === $ext ) {
			// Extensionless dotfiles like .htaccess report an empty extension.
			$ext = ltrim( strtolower( basename( $path ) ), '.' );
		}
		return in_array( $ext, self::SCAN_EXTENSIONS, true );
	}

	/**
	 * Scan one file and return any findings.
	 *
	 * @param string $path       Absolute path.
	 * @param string $relative   Site-relative path (what gets reported).
	 * @param bool   $in_uploads Whether the file lives under wp-content/uploads.
	 * @return array List of finding arrays.
	 */
	public static function scan_file( $path, $relative, $in_uploads = false ) {
		$handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			return array();
		}

		$findings = self::scan_stream( $handle, $relative, $in_uploads );

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $findings;
	}

	/**
	 * Scan an already-open stream and return any findings.
	 *
	 * The whole of the scan: `scan_file()` is this plus opening the file, and
	 * every rule sees exactly the same bytes either way. Split out because a
	 * rule can only be trusted once it has been run against real payloads, and
	 * the corpora those come from (the wordpress.org SVN, a sample feed) must
	 * never be written to this machine's disk to be read — a remote-control script is
	 * quarantined within seconds of touching it, and a copy left behind is a
	 * live implant sitting in a checkout. A stream can be a socket, a
	 * memory buffer or a zip entry, so nothing has to land.
	 *
	 * The extension test behind `php_in_uploads` reads `$relative` rather than
	 * a filesystem path for the same reason; the two always name the same file
	 * and therefore carry the same extension.
	 *
	 * @param resource $handle     Open, readable stream positioned at the start.
	 * @param string   $relative   Site-relative path (what gets reported).
	 * @param bool     $in_uploads Whether the file lives under wp-content/uploads.
	 * @return array List of finding arrays.
	 */
	public static function scan_stream( $handle, $relative, $in_uploads = false ) {
		// `scan_file()` never passes a bad handle, but this is a public entry
		// point now: `feof()` on a non-resource is a TypeError on PHP 8, and a
		// scan that fatals mid-walk is worse than one that skips a file — the
		// `Plugin::safe_init` reasoning, applied to the one caller this class
		// does not own.
		if ( ! is_resource( $handle ) ) {
			return array();
		}

		$findings = array();
		$seen     = array();
		$patterns = self::applicable( self::patterns(), $relative );
		$carry    = '';

		// Media in uploads runs the table only from its first PHP tag on
		// (`MEDIA_EXTENSIONS`); a hub rule scoped to the extension always runs.
		$armed  = true;
		$scoped = array();
		$ext    = strtolower( (string) pathinfo( (string) $relative, PATHINFO_EXTENSION ) );
		if ( $in_uploads && in_array( $ext, self::MEDIA_EXTENSIONS, true ) ) {
			$armed = false;
			foreach ( $patterns as $rule ) {
				if ( ! empty( $rule['scope']['extensions'] ) && in_array( $ext, (array) $rule['scope']['extensions'], true ) ) {
					$scoped[] = $rule;
				}
			}
		}
		// Line number the current window starts on. Kept explicitly because a
		// match offset is relative to the window, not the file — without this,
		// every finding past the first 256 KB would report a wrong line.
		$base_line = 1;
		// A config file's secrets are kept from the agency's own rules
		// (`blind()`): null = no such file, '' = those rules do not run here.
		$guarded = class_exists( __NAMESPACE__ . '\Redactor' ) && Redactor::is_sensitive_path( $relative );
		$first   = true;

		while ( ! feof( $handle ) ) {
			$chunk = fread( $handle, self::CHUNK_SIZE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			$blind = null;
			if ( $guarded ) {
				$blind = $first && feof( $handle ) ? self::blind( $chunk, $relative ) : '';
			}
			$first = false;
			// Prepend the tail of the previous chunk so a signature straddling
			// the boundary is still matched exactly once.
			$text = $carry . $chunk;

			// The carry is the previous chunk's tail, so a tag on the boundary
			// arms this chunk; once armed, every chunk after it is read in full.
			if ( ! $armed && preg_match( self::MEDIA_ARM, $text ) ) {
				$armed = true;
			}

			foreach ( $armed ? $patterns : $scoped as $rule ) {
				if ( isset( $seen[ $rule['id'] ] ) ) {
					continue; // One finding per pattern per file is enough.
				}
				$subject = $text;
				if ( null !== $blind && ! empty( $rule['custom'] ) ) {
					if ( '' === $blind ) {
						continue;
					}
					$subject = $blind;
				}
				// `false` (the rule could not run on these bytes) is not a match
				// and not a clean answer either: `Rule_Set::match()` records it.
				if ( 1 === self::run_rule( $rule, $subject, $matches ) ) {
					$seen[ $rule['id'] ] = true;
					$findings[]          = self::finding(
						$rule,
						$relative,
						$base_line + self::newlines_before( $subject, (int) $matches[0][1] ),
						$matches[0][0],
						self::line_before( $subject, (int) $matches[0][1] ),
						$in_uploads
					);
				}
			}

			// PHP hidden inside a non-PHP file under uploads is unambiguous — but a bare
			// tag match is not: JPEG/PNG/WebP data is compressed binary, and a large
			// image has a real chance of containing the 3 bytes "<?=" by pure coincidence.
			// Requiring readable text after the tag isn't enough on its own, either: a
			// gamma curve or ICC colour profile is *structured* binary (bytes clustered in
			// a narrow range, e.g. a slow ramp like "<;<=>>==>>>>>") and can land entirely
			// inside the printable-ASCII range while still being nothing but noise — and
			// because it's copied verbatim into every thumbnail size WordPress generates
			// from the original, the same coincidental match then shows up identically
			// across a whole set of derivative files. Real injected PHP always contains
			// identifier letters — a function name, a keyword, or at minimum a superglobal
			// like $_GET — so on top of the printable-run requirement, require the run to
			// contain actual letters. Random/structured binary noise essentially never
			// does; an image-polyglot remote-control script (a real image with PHP appended, the actual
			// common attack) still does.
			// Raised from this logic rather than from the table, so the merge in
			// `Rule_Set` has no row to drop — but a signature an operator switched
			// off fleet-wide has to actually stop firing, whichever mechanism
			// raises it.
			if ( $in_uploads && ! isset( $seen['php_in_uploads'] ) && ! self::withdrawn( 'php_in_uploads' )
				&& self::is_non_php_extension( $relative )
				&& preg_match( '/<\?(?:php|=)([\x09\x0A\x0D\x20-\x7E]{10,})/i', $text, $m, PREG_OFFSET_CAPTURE )
				&& preg_match_all( '/[A-Za-z]/', $m[1][0] ) >= self::MIN_LETTERS_AFTER_TAG ) {
				$seen['php_in_uploads'] = true;
				$findings[]             = self::finding(
					array(
						'id'       => 'php_in_uploads',
						'severity' => 'critical',
						'label'    => 'PHP code inside a non-PHP file in the uploads folder',
					),
					$relative,
					$base_line + self::newlines_before( $text, (int) $m[0][1] ),
					$m[0][0],
					'',
					$in_uploads
				);
			}

			// Advance past everything except the overlap we're carrying forward.
			$consumed   = max( 0, strlen( $text ) - self::CHUNK_OVERLAP );
			$base_line += substr_count( substr( $text, 0, $consumed ), "\n" );
			$carry      = substr( $text, $consumed );
		}

		return $findings;
	}

	/**
	 * Run one table rule over one window: 1, 0, or false when it could not run.
	 *
	 * Through `Rule_Set::match()` (1.72.1), which retries a `u` rule over bytes
	 * that are not UTF-8 and records a rule that still failed; a `Rule_Set`
	 * from before it, left by an interrupted swap, gets the plain call.
	 *
	 * @param array      $rule    Rule as `Rule_Set::patterns()` returns it.
	 * @param string     $subject Window.
	 * @param array|null $matches Filled with offsets, as `preg_match()` does.
	 * @return int|false
	 */
	private static function run_rule( array $rule, $subject, &$matches ) {
		if ( method_exists( __NAMESPACE__ . '\Rule_Set', 'match' ) ) {
			return Rule_Set::match( $rule['pattern'], $subject, $matches, PREG_OFFSET_CAPTURE, $rule['id'] );
		}
		return @preg_match( $rule['pattern'], $subject, $matches, PREG_OFFSET_CAPTURE ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * The rules that apply to one file.
	 *
	 * A hub rule may carry a scope (1.31.0) — some extensions, some folders —
	 * and is only run where it says. Filtered once per file rather than per
	 * chunk, and never for a rule without one, which is every built-in.
	 *
	 * @param array  $patterns Merged table.
	 * @param string $relative Site-relative path.
	 * @return array
	 */
	private static function applicable( array $patterns, $relative ) {
		// An older `Rule_Set` merges no scoped rules, so it has nothing to filter.
		if ( ! method_exists( __NAMESPACE__ . '\Rule_Set', 'in_scope' ) ) {
			return $patterns;
		}
		$out = array();
		foreach ( $patterns as $rule ) {
			if ( Rule_Set::in_scope( $rule, $relative ) ) {
				$out[] = $rule;
			}
		}
		return $out;
	}

	/**
	 * Whether the file's extension is something other than a PHP one.
	 *
	 * @param string $path Absolute path.
	 * @return bool
	 */
	private static function is_non_php_extension( $path ) {
		$ext = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		return '' !== $ext && ! in_array( $ext, array( 'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'inc' ), true );
	}

	/**
	 * Build a finding row.
	 *
	 * @param array  $rule     Pattern rule (id, severity, label).
	 * @param string $relative Site-relative path.
	 * @param int    $line     1-based line number.
	 * @param string $matched  The matched text.
	 * @param string $before   The line up to the match.
	 * @param bool   $in_uploads Whether the file lives under the uploads folder.
	 * @return array
	 */
	private static function finding( array $rule, $relative, $line, $matched, $before = '', $in_uploads = false ) {
		// `wp-config.php` holds the site's database password and salts, and a
		// hub rule is a question anyone who can write one gets to ask of it.
		// The match is redacted before the excerpt is cut from it — see
		// `Redactor` — so what the hub stores says *what* matched and never the
		// secret next to it.
		// `$before` is the line up to the match, which is what says whether the
		// match starts inside a string (`Redactor::redact_in()`).
		// A data file — an export, a dump, a log, anything in uploads that is
		// not code — is redacted too, and cut shorter (`Redactor::is_data_path()`).
		$data = class_exists( __NAMESPACE__ . '\Redactor' ) && method_exists( __NAMESPACE__ . '\Redactor', 'is_data_path' )
			&& Redactor::is_data_path( $relative, $in_uploads );
		if ( $data || ( class_exists( __NAMESPACE__ . '\Redactor' ) && Redactor::is_sensitive_path( $relative ) ) ) {
			$matched = method_exists( __NAMESPACE__ . '\Redactor', 'redact_in' )
				? Redactor::redact_in( $before, $matched )
				: Redactor::redact( $matched );
		}
		$excerpt = self::excerpt( $matched );
		if ( $data ) {
			$excerpt = Redactor::redact_data( $excerpt );
		}
		return array(
			'type'     => 'signature',
			'id'       => $rule['id'],
			'severity' => $rule['severity'],
			'label'    => $rule['label'],
			'path'     => $relative,
			'line'     => $line,
			// Truncated and stripped of newlines: this is displayed in the hub,
			// and a matched blob can be arbitrarily long.
			'excerpt'  => $excerpt,
		);
	}

	/**
	 * A copy of a config file the agency's own rules may read (1.72.0), or ''
	 * when they may not read it at all.
	 *
	 * `Redactor` keeps a secret out of an excerpt, but not out of the *answer*:
	 * whether a rule fired, and on which line, is reported too. Up to
	 * `Rule_Set::MAX_RULES` custom rules such as `/DB_PASSWORD', 'a/` would
	 * read `wp-config.php` a character per rule per scan. So for the files
	 * `Redactor::is_sensitive_path()` names, a custom rule (`custom`, set by
	 * `Rule_Set::patterns()`) matches a copy in which every string literal is
	 * empty — except a constant's name in `define( 'NAME'`, which is what says
	 * where a value was — and every comment is gone. Newlines stay, so lines
	 * are still right. Code put into the file is still there to match; the
	 * values are not. The hub's built-in table reads the file as it is.
	 *
	 * PHP only, through PHP's own tokenizer (`'` in a comment, heredocs and
	 * escapes are its business, not a regex's), and only a file read in one
	 * chunk: a later chunk starts mid-file, where no tokenizer knows whether it
	 * is inside a string. Anything else in those paths (`.env`, `.htpasswd`, a
	 * dump, a file over `CHUNK_SIZE`, no tokenizer) gets '' and no custom rule.
	 *
	 * @param string $text     The whole file.
	 * @param string $relative Site-relative path.
	 * @return string
	 */
	private static function blind( $text, $relative ) {
		$ext = strtolower( (string) pathinfo( (string) $relative, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'inc' ), true ) || ! function_exists( 'token_get_all' ) ) {
			return '';
		}
		$tokens = @token_get_all( $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a broken file is still tokenized; its warnings are not ours.
		$out    = '';
		$recent = array( '', '' ); // The last two tokens that are not space or comment.
		foreach ( $tokens as $token ) {
			$id   = is_array( $token ) ? $token[0] : null;
			$part = is_array( $token ) ? $token[1] : $token;
			if ( T_CONSTANT_ENCAPSED_STRING === $id ) {
				$name  = '(' === $recent[1] && preg_match( '/\A(?:define|defined|constant|getenv|getenv_docker)\z/i', $recent[0] )
					&& preg_match( '/\A([\'"])[A-Z][A-Z0-9_]*\1\z/', $part );
				$quote = strcspn( $part, '\'"' );
				$out  .= $name ? $part : substr( $part, 0, $quote + 1 ) . str_repeat( "\n", substr_count( $part, "\n" ) ) . substr( $part, -1 );
			} elseif ( T_ENCAPSED_AND_WHITESPACE === $id || T_COMMENT === $id || T_DOC_COMMENT === $id ) {
				$out .= str_repeat( "\n", substr_count( $part, "\n" ) );
			} else {
				$out .= $part;
			}
			if ( T_WHITESPACE !== $id && T_COMMENT !== $id && T_DOC_COMMENT !== $id ) {
				$recent = array( $recent[1], $part );
			}
		}
		return '' === $out ? ' ' : $out;
	}

	/**
	 * The text from the start of the line holding `$offset` up to it.
	 *
	 * @param string $text   Haystack.
	 * @param int    $offset Byte offset.
	 * @return string
	 */
	private static function line_before( $text, $offset ) {
		$head  = substr( $text, 0, $offset );
		$break = strrpos( $head, "\n" );
		return false === $break ? $head : substr( $head, $break + 1 );
	}

	/**
	 * Shorten and flatten a matched snippet for display.
	 *
	 * @param string $matched Matched text.
	 * @return string
	 */
	private static function excerpt( $matched ) {
		$flat = preg_replace( '/\s+/', ' ', (string) $matched );
		return function_exists( 'mb_substr' ) ? mb_substr( $flat, 0, 200 ) : substr( $flat, 0, 200 );
	}

	/**
	 * Newlines before a byte offset within a string.
	 *
	 * @param string $text   Haystack.
	 * @param int    $offset Byte offset.
	 * @return int
	 */
	private static function newlines_before( $text, $offset ) {
		return substr_count( substr( $text, 0, $offset ), "\n" );
	}
}
