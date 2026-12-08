<?php
/**
 * Notice Capture Class
 *
 * Captures admin notices using output buffering.
 *
 * @package Notice_Vault
 * @subpackage Notices
 */

namespace Notice_Vault\Notices;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notice Capture Class
 *
 * Hooks into admin_notices and captures output.
 *
 * @since 1.0.0
 */
class Notice_Capture {

	/**
	 * Notice Storage instance.
	 *
	 * @var \Notice_Vault\Notices\Notice_Storage
	 */
	protected $storage;

	/**
	 * Constructor.
	 *
	 * @param \Notice_Vault\Notices\Notice_Storage $storage Notice Storage instance.
	 */
	public function __construct( $storage ) {
		$this->storage = $storage;
	}

	/**
	 * Whether capture is active.
	 *
	 * @var bool
	 */
	private $is_capturing = false;

	/**
	 * Output-buffer nesting level recorded when we open our buffer, so end_capture()
	 * only cleans the buffer it actually started. If another plugin opens a buffer
	 * between our priority-0 and priority-9999 callbacks and leaves it open, the
	 * levels won't match and ob_get_clean() would otherwise pop the wrong buffer.
	 *
	 * @var int
	 */
	private $ob_level = 0;

	/**
	 * Whether the orphaned-buffer safety net has been registered this request.
	 *
	 * @since 1.0.6
	 * @var bool
	 */
	private $safety_net_registered = false;

	/**
	 * Whether the buffer currently open came from a hook that is not a dedicated
	 * notice hook, so only notice-shaped chunks may be vaulted.
	 *
	 * @since 1.0.6
	 * @var bool
	 */
	private $strict_capture = false;

	/**
	 * Cached settings to avoid repeated get_option calls.
	 *
	 * @var array|null
	 */
	private $settings = null;

	/**
	 * Cached hash index for fast duplicate checks.
	 *
	 * @var array|null
	 */
	private $hash_index = null;

	/**
	 * Get cached settings.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	private function get_settings() {
		if ( null === $this->settings ) {
			$this->settings = get_option( 'notice_vault_settings', array() );
		}
		return $this->settings;
	}

	/**
	 * Start output buffering to capture notices.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function start_capture() {
		$this->begin_capture( false );
	}

	/**
	 * Open a capture buffer.
	 *
	 * Strictness is a property of the buffer, not a sticky flag: it is set as the
	 * buffer opens and cleared as it closes. Holding it on the instance across
	 * buffers would mean a removed end-callback left strict mode latched on, which
	 * would silently disable the whole `other` (Non-standard Notices) bucket for
	 * the rest of the request.
	 *
	 * @since 1.0.6
	 * @param bool $strict Vault only notice-shaped chunks, passing the rest through.
	 * @return void
	 */
	private function begin_capture( $strict ) {
		// Don't capture if user can't see notices.
		if ( ! $this->should_capture() ) {
			return;
		}

		// Never stack a second buffer on top of one we already own. The notice
		// hooks each bracket their own region, but if an earlier end_capture()
		// was prevented from running we would otherwise open a buffer per hook
		// and lose track of all but the last.
		if ( $this->is_capturing ) {
			return;
		}

		$this->strict_capture = (bool) $strict;
		$this->is_capturing   = true;
		ob_start();
		$this->ob_level = ob_get_level();

		$this->register_safety_net();
	}

	/**
	 * Arrange for our buffer to be closed even if end_capture() never runs.
	 *
	 * A plugin calling `remove_all_actions( 'admin_notices' )` from inside that
	 * same hook (at any priority above our 0) strips our priority-9999
	 * end_capture() before it fires, leaving the buffer open for the rest of the
	 * request. Any later `ob_get_clean()` elsewhere then pops OUR buffer and
	 * receives page output that was never its own.
	 *
	 * end_capture() already refuses to pop a buffer that isn't ours; this is the
	 * missing opposite guarantee — that ours never outlives the notice region.
	 *
	 * @since 1.0.6
	 * @return void
	 */
	private function register_safety_net() {
		if ( $this->safety_net_registered ) {
			return;
		}

		$this->safety_net_registered = true;

		// Earliest reliable points after the notice region, then a final backstop.
		// close_orphaned_buffer() is idempotent, so registering all three is free.
		add_action( 'in_admin_footer', array( $this, 'close_orphaned_buffer' ), 0 );
		add_action( 'admin_footer', array( $this, 'close_orphaned_buffer' ), 0 );
		add_action( 'shutdown', array( $this, 'close_orphaned_buffer' ), 0 );
	}

	/**
	 * Close a buffer this instance opened but never got to close.
	 *
	 * Flushes verbatim instead of processing: by the time this runs the notice
	 * region is long past, so classifying and re-emitting here would place the
	 * notices in the wrong part of the page. Nothing is lost — the markup
	 * reaches the page exactly as the originating plugin wrote it.
	 *
	 * @since 1.0.6
	 * @return void
	 */
	public function close_orphaned_buffer() {
		if ( ! $this->is_capturing ) {
			return;
		}

		// Only ever touch the stack when ours is the buffer on top. If another
		// plugin has one open above ours, leave it alone and try again later.
		if ( ob_get_level() !== $this->ob_level ) {
			return;
		}

		$this->is_capturing   = false;
		$this->strict_capture = false;
		$this->ob_level       = 0;

		ob_end_flush();
	}

	/**
	 * End output buffering and process captured notices.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function end_capture() {
		if ( ! $this->is_capturing ) {
			return;
		}

		// Only clean the buffer if ours is still the one on top. If another plugin
		// opened a buffer between our start and end callbacks and left it open, the
		// levels won't match — popping now would grab the wrong buffer. Leave ours
		// open AND leave is_capturing set, so the safety net on in_admin_footer /
		// admin_footer / shutdown still closes it once the stack unwinds. Clearing
		// the flag here used to orphan the buffer for good: nothing could close it,
		// and a later ob_get_clean() elsewhere received page output it never wrote.
		if ( ob_get_level() !== $this->ob_level ) {
			return;
		}

		$this->is_capturing = false;

		// Get captured content.
		$content = ob_get_clean();

		// Process the captured notices.
		$this->process_notices( $content );

		// Strictness belongs to the buffer that just closed.
		$this->strict_capture = false;
	}

	/**
	 * Begin capture for `in_admin_header`, in notice-only mode.
	 *
	 * Plugins have been migrating promotional banners from `admin_notices` to
	 * `in_admin_header`, which fires earlier in admin-header.php (line 277 vs 313)
	 * and so sat entirely outside the capture buffer. Elementor's Pro banner is the
	 * common example.
	 *
	 * That hook is NOT a notices hook, though — WooCommerce renders its admin
	 * navigation there — so capture runs in strict mode and anything that isn't
	 * notice-shaped is handed straight back to the page untouched.
	 *
	 * @since 1.0.6
	 * @return void
	 */
	public function start_header_capture() {
		$this->begin_capture( true );
	}

	/**
	 * Check if we should capture notices.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	private function should_capture() {
		// Don't capture on AJAX requests.
		if ( wp_doing_ajax() ) {
			return false;
		}

		// Don't capture on REST API requests.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}

		// Only capture for users who can actually READ the vault afterwards.
		//
		// The popup (Notice_Popup::render_popup/enqueue_assets) and the admin-bar
		// counter (Admin_Toolbar::add_toolbar_item) are both gated on
		// `manage_options`. Capturing without the same gate meant an Editor,
		// Author, Contributor or Shop Manager had notices pulled off their
		// dashboard and no surface left to read them on — silently destroying
		// them for every non-administrator role.
		//
		// This gate lives here rather than in Plugin::define_notice_hooks() on
		// purpose: that runs on `plugins_loaded`, before the current user is
		// reliably established, whereas should_capture() runs when the notice
		// hooks actually fire — long after `init`.
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Process captured notices.
	 *
	 * @since 1.0.0
	 * @param string $content Captured HTML content.
	 * @return void
	 */
	private function process_notices( $content ) {
		$content = (string) $content;

		if ( '' === $content ) {
			return;
		}

		// Whitespace only: nothing to classify, but still the page's own bytes.
		if ( '' === trim( $content ) ) {
			self::passthrough( $content );
			return;
		}

		// Split content into individual notices.
		$notices = $this->extract_notices( $content );

		// Build hash index once for all notices in this batch.
		$this->build_hash_index();

		foreach ( $notices as $notice_html ) {
			$this->process_single_notice( $notice_html );
		}
	}

	/**
	 * Split the captured buffer into its top-level chunks, byte for byte.
	 *
	 * Delegates to Notice_Splitter, which returns slices of the original string
	 * rather than a DOM re-serialization. Joining the chunks reproduces the
	 * buffer exactly, so a chunk handed back to the dashboard is the originating
	 * plugin's own markup, and nothing is ever dropped on the floor: inline
	 * scripts and styles, image-only banners, hidden inputs, and the empty mount
	 * nodes JavaScript admin apps render into all come back as chunks. The old
	 * DOMDocument pass skipped every child without visible text, which deleted
	 * exactly those from administrators' pages, and libxml rewrote what it did
	 * keep (it ate `</p>` inside inline scripts, lowercased SVG attributes).
	 *
	 * Every chunk is returned regardless of its CSS classes or whether it has
	 * visible text; process_single_notice() decides what to do with each one.
	 *
	 * @since 1.0.0
	 * @param string $html Captured buffer.
	 * @return string[] Top-level chunks, in order.
	 */
	private function extract_notices( $html ) {
		return Notice_Splitter::split( $html );
	}

	/**
	 * Process a single notice.
	 *
	 * @since 1.0.0
	 * @param string $notice_html Notice HTML.
	 * @return void
	 */
	private function process_single_notice( $notice_html ) {
		// A chunk with no visible text — an inline <script> or <style>, an image-only
		// banner, a hidden input, the empty mount node a JavaScript admin app renders
		// into, a comment, whitespace — cannot be meaningfully vaulted: the stored
		// allowlist would reduce it to nothing. It is still part of the page another
		// plugin drew, so it always goes back exactly as written. This runs before
		// the strict-mode check on purpose: in_admin_header carries exactly this
		// shape (Elementor's admin top bar and Editor One sidebar are empty divs).
		if ( '' === trim( wp_strip_all_tags( $notice_html ) ) ) {
			self::passthrough( $notice_html );
			return;
		}

		// Captured from a hook that also carries admin interface: only vault the
		// chunks that are actually notices, and return the rest to the page
		// exactly as it was written.
		if ( $this->strict_capture && ! Notice_Classifier::is_notice_shaped( $notice_html ) ) {
			self::passthrough( $notice_html );
			return;
		}

		// Classify notice type.
		$type = Notice_Classifier::classify( $notice_html );

		$settings = $this->get_settings();
		$key      = 'notice_' . $type;

		// Check if we should handle this notice type.
		if ( ! isset( $settings[ $key ] ) ) {
			// Output the notice normally.
			self::passthrough( $notice_html );
			return;
		}

		// Get action for this notice type.
		$action = $settings[ $key ];

		// The legacy "hide" rule (drop notice entirely) was removed in favor of the
		// non-destructive "popup" behaviour, so any leftover value is treated as
		// "popup". The Upgrader::migrate_remove_hide_rule() migration rewrites the
		// stored value the next time settings are read, so this alias is just a
		// runtime safety net for the brief window before that runs.
		if ( 'hide' === $action ) {
			$action = 'popup';
		}

		if ( 'nothing' === $action ) {
			// Do nothing - output normally.
			self::passthrough( $notice_html );
			return;
		}

		if ( 'popup' === $action ) {
			// Store for popup display. If the store genuinely fails (e.g. the database
			// rejects the row) fall back to rendering on the dashboard — a notice must
			// never vanish from both surfaces just because we couldn't persist it.
			if ( ! $this->store_notice( $notice_html, $type ) ) {
				self::passthrough( $notice_html );
			}
			// Stored (or deliberately vetoed) — don't output to dashboard.
			return;
		}
	}

	/**
	 * Hand a notice back to the dashboard exactly as it was emitted.
	 *
	 * Notices routed to the dashboard are re-emitted verbatim: the chunk is a
	 * byte slice of the original buffer (see Notice_Splitter), not a DOM
	 * re-serialization. This markup is another plugin's own `admin_notices`
	 * output, which WordPress would have printed unfiltered had Notice Vault not
	 * buffered it; running it through
	 * wp_kses_post() strips `<script>`, `on*` handlers, `<iframe>` and `style`,
	 * which silently breaks setup/consent notices that wire their buttons with
	 * inline JS — and only while this plugin is active. Sanitizing is still
	 * applied to the separate copy stored for the popup, where the originating
	 * plugin's scripts are absent and the markup is untrusted.
	 *
	 * @since 1.0.5
	 * @param string $notice_html Original captured notice markup.
	 * @return void
	 */
	private static function passthrough( $notice_html ) {
		// Deliberately unescaped: see the method docblock. This is verbatim
		// re-emission of markup WordPress itself was about to print.
		echo $notice_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Build hash index for fast duplicate checking.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function build_hash_index() {
		if ( null !== $this->hash_index ) {
			return;
		}

		$this->hash_index = array();

		// Hash column only — far cheaper than get_all() (which hydrates full rows). Built
		// once per request (never reset), so the four notice hooks share one index.
		foreach ( $this->storage->get_hashes() as $hash ) {
			$this->hash_index[ $hash ] = true;
		}
	}

	/**
	 * Store notice.
	 *
	 * @since 1.0.0
	 * @param string $html Notice HTML.
	 * @param string $type Notice type.
	 * @return bool True when the notice is accounted for (persisted, already in the
	 *              vault, or deliberately vetoed by a filter). False only when the
	 *              store failed unexpectedly, in which case the caller must render
	 *              the notice on the dashboard instead of dropping it.
	 */
	private function store_notice( $html, $type ) {
		// Strict allowlist so links and basic formatting survive the round-trip
		// but no scripts/iframes/inline handlers ever do. This is intentionally
		// tighter than wp_kses_post — captured notices originate from third-party
		// plugins and we want to keep the trust surface small.
		//
		// Sanitize BEFORE extracting the plain text. Extracting from the raw markup
		// pulled the notice's own dismiss button along with it, so an accessible
		// control's `<span class="screen-reader-text">Dismiss this notice.</span>`
		// became the first 20 characters of every preview — and, because $content
		// feeds dedup_hash(), part of the notice's identity too.
		$safe_html = self::sanitize_notice_html( $html );

		// Plain text fallback for the toolbar preview / when JS can't render the HTML.
		$content = Notice_Classifier::extract_content( $safe_html );

		// Dedupe on a normalized signature of the text (type + lowercased content with
		// digit runs collapsed) instead of the exact HTML, so a notice that differs only
		// in volatile values (a countdown like "expires in 29 days", a changing count,
		// a date, a version number) maps to one entry instead of flooding the per-user
		// cap on every page load.
		$hash = self::dedup_hash( $type, $content );

		// Fast O(1) duplicate check using hash index. Already in the vault — the
		// notice is accounted for, so the dashboard stays clean.
		if ( isset( $this->hash_index[ $hash ] ) ) {
			return true;
		}

		// Prepare notice data.
		$notice = array(
			'type'    => $type,
			'content' => $content,
			'html'    => $safe_html,
			'hash'    => $hash,
		);

		// Store the notice. $reason distinguishes a deliberate veto from a real
		// failure so we only fall back to the dashboard for the latter.
		$reason = null;
		$stored = $this->storage->store( $notice, $reason );

		// 'vetoed'    — a filter deliberately declined the capture.
		// 'duplicate' — another request already stored this exact notice.
		// Both mean the notice is accounted for; only a real failure falls back.
		if ( false === $stored && ! in_array( $reason, array( 'vetoed', 'duplicate' ), true ) ) {
			// Persisting failed — leave the hash index untouched so an identical
			// notice later in the request can still be retried or rendered.
			return false;
		}

		// Update hash index.
		$this->hash_index[ $hash ] = true;

		return true;
	}

	/**
	 * Build the normalized dedupe hash for a captured notice.
	 *
	 * Collapses only volatile *time* values — relative durations ("29 days"),
	 * clock times ("14:32"), and dates ("2026-06-18") — so a recurring countdown or
	 * timestamp dedupes to one entry instead of accumulating. Dotted version
	 * strings ("6.4.1") match the date pattern and collapse too, which is intended:
	 * an update nag that only bumps its version is the same notice. Other numbers
	 * (order IDs, ticket numbers, counts) are left intact so genuinely distinct
	 * notices stay distinct. The type is prefixed so different types never collapse.
	 * Public so the upgrade migration can re-hash existing rows with the same logic.
	 *
	 * @since 1.0.4
	 * @param string $type    Notice type (e.g. success, error).
	 * @param string $content Plain-text notice content (already tag-stripped).
	 * @return string 32-char md5 of the normalized signature.
	 */
	public static function dedup_hash( $type, $content ) {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $content ) : strtolower( (string) $content );

		// Clock times: 14:32 or 14:32:05.
		$text = preg_replace( '/\b\d{1,2}:\d{2}(?::\d{2})?\b/', '#t', $text );
		// Dates: 2026-06-18, 06/18/2026, 18.06.2026.
		$text = preg_replace( '/\b\d{1,4}[\/.\-]\d{1,2}[\/.\-]\d{1,4}\b/', '#d', $text );
		// Relative durations such as 29 days, 3 hours, or 2 weeks ago.
		$text = preg_replace( '/\b\d+\s*(second|minute|hour|day|week|month|year)s?\b/', '#r', $text );

		$text = preg_replace( '/\s+/', ' ', (string) $text );
		return md5( (string) $type . '|' . trim( (string) $text ) );
	}

	/**
	 * Allowlist for the HTML version of a captured notice. Preserves structure and
	 * styling (the `notice notice-*` wrapper and its classes, which wp-admin CSS
	 * colours) plus the call-to-action — links and native form controls, so a
	 * notice's button or form still works in the popup. wp_kses still strips
	 * scripts, iframes, inline event handlers, `style`, and javascript: URLs.
	 *
	 * @since 1.0.0
	 * @param string $html Raw captured notice HTML.
	 * @return string
	 */
	public static function sanitize_notice_html( $html ) {
		// Drop <script> and <style> blocks (tag + body) up front: wp_kses removes the
		// tags but would otherwise leave their inner text as visible content.
		$html = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', (string) $html );

		// Remove the captured notice's OWN dismiss/close control. Third-party notices
		// (Elementor, Essential Blocks, …) render their own ✕ server-side, so it gets
		// captured with the body. Inside the vault that button is dead — the originating
		// plugin's JS never loads — and it visually duplicates Notice Vault's own
		// dismiss, so we strip it before the allowlist runs.
		$html = self::strip_dismiss_controls( $html );

		// Attributes shared by structural/text tags. `style` is intentionally NOT
		// allowed (a CSS-injection vector); wp_kses strips on* handlers itself.
		// `id` is deliberately NOT allowed. Stored notices are rendered inside the
		// popup, whose controls are bound with document-level delegation, so an
		// injected `id="notice-vault-clear-all"` would let captured markup wire
		// itself to Notice Vault's own destructive actions. `class` survives (it
		// carries the notice's styling) but is filtered below for the same reason.
		$common = array(
			'class' => true,
		);

		$allowed = array(
			// Structure & layout — keeps the notice's WordPress styling intact.
			'div'        => $common,
			'p'          => $common,
			'span'       => $common,
			'br'         => array( 'class' => true ),
			'hr'         => array( 'class' => true ),
			'pre'        => $common,
			'blockquote' => $common,
			'h1'         => $common,
			'h2'         => $common,
			'h3'         => $common,
			'h4'         => $common,
			// Text formatting.
			'strong'     => $common,
			'b'          => $common,
			'em'         => $common,
			'i'          => $common,
			'u'          => $common,
			'code'       => $common,
			'small'      => $common,
			// Links.
			'a'          => array(
				'href'   => true,
				'title'  => true,
				'rel'    => true,
				'target' => true,
				'class'  => true,
			),
			// Lists.
			'ul'         => $common,
			'ol'         => $common,
			'li'         => $common,
			// Tables (some plugins format notice data in a table).
			'table'      => $common,
			'thead'      => $common,
			'tbody'      => $common,
			'tfoot'      => $common,
			'tr'         => $common,
			'th'         => $common,
			'td'         => $common,
			// `label` is inert text, so it stays — without `for`. Label activation
			// dispatches a click to the labelled control even when that control is
			// not rendered, so a stored <label for="notice-vault-confirm-yes"> ran
			// the popup's clear-all with no dialog. `form`/`input`/`button`/`select`/
			// `option` are deliberately NOT allowed: the originating plugin's JS is
			// absent in the vault so the controls are dead anyway, while a live
			// <form action> pointing at an external origin, rendered inside the
			// authenticated admin popup, is a phishing / credential-exfil surface.
			'label'      => $common,
		);

		return self::harden_links( self::strip_plugin_hook_classes( wp_kses( (string) $html, $allowed ) ) );
	}

	/**
	 * Remove class tokens that would bind captured markup to our own UI handlers.
	 *
	 * The popup script binds every control with document-level delegation
	 * (`$(document).on('click', '.notice-vault-close-popup', …)`), so a stored
	 * notice carrying one of those classes becomes a live control inside the
	 * popup — including the destructive clear-all confirm. Third-party classes are
	 * untouched, so the notice keeps its own styling; only the `notice-vault-`
	 * namespace is removed, and only from the copy stored for the popup.
	 *
	 * @since 1.0.6
	 * @param string $html Sanitized notice markup.
	 * @return string
	 */
	private static function strip_plugin_hook_classes( $html ) {
		$html = (string) $html;

		if ( false === stripos( $html, 'notice-vault-' ) ) {
			return $html;
		}

		// Whitespace lookbehind so `class=` inside a URL is never treated as an
		// attribute — the same anchoring harden_links() relies on.
		return (string) preg_replace_callback(
			'/(?<=\s)class\s*=\s*("([^"]*)"|\'([^\']*)\')/i',
			static function ( $matches ) {
				$quote = ( '"' === substr( $matches[1], 0, 1 ) ) ? '"' : "'";
				$value = isset( $matches[3] ) && '' !== $matches[3] ? $matches[3] : $matches[2];

				$tokens = preg_split( '/\s+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY );
				$tokens = is_array( $tokens ) ? $tokens : array();

				$kept = array();
				foreach ( $tokens as $token ) {
					if ( 0 !== stripos( $token, 'notice-vault-' ) ) {
						$kept[] = $token;
					}
				}

				return 'class=' . $quote . implode( ' ', $kept ) . $quote;
			},
			$html
		);
	}

	/**
	 * Add `rel="noopener noreferrer"` to any link that opens in a new tab.
	 *
	 * Captured notices come from third-party plugins, so a surviving
	 * `target="_blank"` would otherwise hand the opened page a reference to the
	 * authenticated admin window via `window.opener` (reverse tabnabbing).
	 *
	 * @since 1.0.5
	 * @param string $html Sanitized notice markup.
	 * @return string Markup with hardened links.
	 */
	private static function harden_links( $html ) {
		$html = (string) $html;

		if ( false === stripos( $html, 'target' ) ) {
			return $html;
		}

		return (string) preg_replace_callback(
			'/<a\b[^>]*>/i',
			static function ( $matches ) {
				$tag = $matches[0];

				// Only anchors that actually open a new browsing context. The attribute
				// must be whitespace-preceded, otherwise a URL carrying `target=_blank`
				// in its query string would masquerade as the attribute.
				if ( ! preg_match( '/(?<=\s)target\s*=\s*["\']?_blank\b/i', $tag ) ) {
					return $tag;
				}

				// Replace an existing rel, otherwise inject one before the closing >.
				//
				// The whitespace lookbehind is essential. A bare \brel also matches inside
				// an attribute VALUE — `<a href="https://x.test/?rel=next" target="_blank">`
				// — so the replace rewrote the middle of the href, producing broken markup
				// AND never adding the real rel, silently skipping the tabnabbing guard on
				// exactly those links. An HTML attribute is always whitespace-preceded, so
				// anchoring on \s matches every real rel and no URL fragment.
				if ( preg_match( '/(?<=\s)rel\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', $tag ) ) {
					return (string) preg_replace(
						'/(?<=\s)rel\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i',
						'rel="noopener noreferrer"',
						$tag
					);
				}

				return (string) preg_replace( '/\s*>$/', ' rel="noopener noreferrer">', $tag );
			},
			$html
		);
	}

	/**
	 * Remove a captured notice's own dismiss/close affordance.
	 *
	 * Third-party notices render their own close button server-side, so it is
	 * captured along with the notice body. In the vault that button is dead (the
	 * originating plugin's JS isn't present) and it duplicates Notice Vault's own
	 * dismiss control, producing a confusing second ✕. Only leaf close controls
	 * (`button`, `a`, `i`, `span`) whose class *ends* in `-dismiss`/`-close`, is the
	 * bare `close` token, or is the dashicons ✕ glyph are removed. The match is
	 * deliberately anchored to a class-token boundary so the dismissible wrapper
	 * (`is-dismissible`), `disclosure`, and content classes such as `close-date`
	 * are never matched — the notice body itself is never dropped.
	 *
	 * @since 1.0.4
	 * @param string $html Raw captured notice HTML.
	 * @return string
	 */
	private static function strip_dismiss_controls( $html ) {
		$html = (string) $html;

		// Cheap bail-out: no class attributes means nothing can match.
		if ( false === stripos( $html, 'class' ) ) {
			return $html;
		}

		// A class token that marks a close control. The trailing (?=[\s"']) anchors
		// the token to a boundary, so `is-dismissible`, `disclosure`, and
		// `close-date` are NOT matched.
		$signal = '(?:[-_]dismiss|[-_]close|\bclose|dashicons-no-alt|dashicons-dismiss)(?=[\s"\'])';

		// Paired elements: <button class="…-close">…</button>, plus <a>, <i>, <span>.
		$paired = '#<(button|a|i|span)\b[^>]*\sclass\s*=\s*["\'][^"\']*' . $signal . '[^"\']*["\'][^>]*>.*?</\1>#is';
		// Self-closing / void variants: <i class="…-close"/>.
		$void = '#<(?:button|a|i|span)\b[^>]*\sclass\s*=\s*["\'][^"\']*' . $signal . '[^"\']*["\'][^>]*/\s*>#is';

		// A few passes catch adjacent/sibling controls. Bail safely (return the
		// last good value) if PCRE fails, e.g. on a backtrack limit.
		for ( $i = 0; $i < 5; $i++ ) {
			$before   = $html;
			$stripped = preg_replace( $paired, '', $html );
			if ( null === $stripped ) {
				return $before;
			}
			$stripped = preg_replace( $void, '', $stripped );
			if ( null === $stripped ) {
				return $before;
			}
			$html = $stripped;
			if ( $html === $before ) {
				break;
			}
		}

		return $html;
	}
}
