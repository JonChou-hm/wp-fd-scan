<?php
/**
 * Credit-saving Anti-Spam Shield for Miaalo Connector.
 * Blocks links/URLs, cold-outreach/AI sales pitches, spam keywords,
 * identical duplicate repeats, and bot floods before any outbound API call.
 *
 * @package FairShare\MiaaloConnector
 */

namespace FairShare\MiaaloConnector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Spam_Guard {

	/**
	 * Built-in high-confidence spam phrases frequently used by contact-form bots.
	 *
	 * @var string[]
	 */
	private static $default_keywords = array(
		'buy followers',
		'buy backlinks',
		'seo services',
		'seo audit',
		'ai audit tools',
		'turn ai tools away',
		'guest post',
		'domain authority',
		'link building',
		'crypto recovery',
		'bitcoin investment',
		'forex trading',
		'online casino',
		'slot gacor',
		'viagra',
		'cialis',
		'escort service',
		'porn',
		'adult dating',
		'telegram @',
		'whatsapp blast',
		'bulk whatsapp software',
		'rank #1 on google',
		'first page of google',
		'unsubscribe from your',
		'pass the link along',
		'send you the link',
		'costs nothing to use',
	);

	/**
	 * Register optional frontend paste/link guard script when enabled.
	 */
	public static function register_frontend_hooks() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend_guard' ) );
	}

	/**
	 * Enqueue a lightweight frontend guard that prevents pasting links into form inputs.
	 */
	public static function enqueue_frontend_guard() {
		$settings = get_option( Plugin::OPTION_KEY, array() );
		if ( empty( $settings['spam_enabled'] ) || empty( $settings['spam_frontend_guard'] ) ) {
			return;
		}

		wp_register_script( 'miaalo-spam-guard', false, array(), Plugin::VERSION, true );
		wp_enqueue_script( 'miaalo-spam-guard' );

		$warning = __( 'Links and URLs are not allowed in this form.', 'miaalo-connector' );
		wp_localize_script(
			'miaalo-spam-guard',
			'miaaloSpamGuardConfig',
			array(
				'warning' => $warning,
			)
		);

		$js = '
		(function() {
			if (typeof miaaloSpamGuardConfig === "undefined") return;
			var selector = ".wpforms-form input[type=\"text\"], .wpforms-form textarea, .et_pb_contact_form input[type=\"text\"], .et_pb_contact_form textarea, .wpcf7-form input[type=\"text\"], .wpcf7-form textarea, .elementor-form input[type=\"text\"], .elementor-form textarea, .gform_wrapper input[type=\"text\"], .gform_wrapper textarea, .frm-fluent-form input[type=\"text\"], .frm-fluent-form textarea, .forminator-custom-form input[type=\"text\"], .forminator-custom-form textarea";
			var urlPattern = /(https?:\/\/|www\.|<a\s+href|\[url=|\b[a-z0-9-]+\.(com|net|org|in|co|io|ru|xyz|top|click|site|online|shop|vip|info|biz|me|ly|gg|tk|ml|ga|cf)\b)/i;

			document.addEventListener("paste", function(e) {
				var target = e.target;
				if (!target || !target.matches || !target.matches(selector)) return;
				var clip = (e.clipboardData || window.clipboardData);
				if (!clip) return;
				var pasted = clip.getData("text") || "";
				if (urlPattern.test(pasted)) {
					e.preventDefault();
					if (typeof target.setCustomValidity === "function") {
						target.setCustomValidity(miaaloSpamGuardConfig.warning);
						if (typeof target.reportValidity === "function") {
							target.reportValidity();
						}
						setTimeout(function() { target.setCustomValidity(""); }, 3000);
					}
				}
			}, true);

			document.addEventListener("input", function(e) {
				var target = e.target;
				if (!target || !target.matches || !target.matches(selector)) return;
				if (typeof target.setCustomValidity === "function") {
					if (urlPattern.test(target.value || "")) {
						target.setCustomValidity(miaaloSpamGuardConfig.warning);
					} else {
						target.setCustomValidity("");
					}
				}
			}, true);
		})();
		';

		wp_add_inline_script( 'miaalo-spam-guard', $js );
	}

	/**
	 * Inspect normalized form fields against active Anti-Spam Shield rules.
	 *
	 * @param array  $settings          Plugin settings.
	 * @param array  $normalized_fields Normalized submission fields.
	 * @param string $provider          Form builder provider slug.
	 * @param int    $form_id           Form or post ID.
	 * @param int    $entry_id          Submission entry ID.
	 * @return array{blocked:bool,reason:string}
	 */
	public static function inspect( array $settings, array $normalized_fields, $provider = '', $form_id = 0, $entry_id = 0 ) {
		if ( empty( $settings['spam_enabled'] ) ) {
			return array(
				'blocked' => false,
				'reason'  => '',
			);
		}

		$block_urls     = ! isset( $settings['spam_block_urls'] ) || ! empty( $settings['spam_block_urls'] );
		$block_pitches  = ! isset( $settings['spam_block_pitches'] ) || ! empty( $settings['spam_block_pitches'] );
		$block_keywords = ! isset( $settings['spam_block_keywords'] ) || ! empty( $settings['spam_block_keywords'] );
		$use_wp_keys    = ! isset( $settings['spam_use_wp_keys'] ) || ! empty( $settings['spam_use_wp_keys'] );
		$cooldown_sec   = isset( $settings['spam_cooldown_sec'] ) ? absint( $settings['spam_cooldown_sec'] ) : 60;

		$combined_text = '';
		$message_text  = '';
		$phone_val     = '';
		$email_val     = '';

		foreach ( $normalized_fields as $fid => $field ) {
			$type  = strtolower( (string) ( $field['type'] ?? '' ) );
			$label = strtolower( (string) ( $field['label'] ?? $fid ) );
			$val   = trim( (string) ( $field['value'] ?? '' ) );

			if ( '' === $val ) {
				continue;
			}

			$is_email_field = ( 'email' === $type || false !== strpos( $label, 'email' ) || false !== strpos( (string) $fid, 'email' ) );
			$is_phone_field = ( 'phone' === $type || 'tel' === $type || false !== strpos( $label, 'phone' ) || false !== strpos( $label, 'mobile' ) || false !== strpos( $label, 'whatsapp' ) );
			$is_msg_field   = ( 'textarea' === $type || false !== strpos( $label, 'message' ) || false !== strpos( $label, 'comment' ) || false !== strpos( $label, 'enquiry' ) || strlen( $val ) > 80 );

			if ( $is_email_field && '' === $email_val ) {
				$email_val = strtolower( sanitize_email( $val ) );
			}
			if ( $is_phone_field && '' === $phone_val ) {
				$phone_val = preg_replace( '/\D/', '', $val );
			}
			if ( $is_msg_field ) {
				$message_text .= ' ' . $val;
			}

			// 1. Link / URL detection (skip pure email address values in email fields).
			if ( $block_urls ) {
				$text_to_scan = $is_email_field ? preg_replace( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', '', $val ) : $val;
				$url_match    = self::detect_link( $text_to_scan );
				if ( '' !== $url_match ) {
					return array(
						'blocked' => true,
						'reason'  => sprintf( 'Link / URL blocked ("%s")', self::truncate( $url_match, 60 ) ),
					);
				}
			}

			$combined_text .= ' ' . $val;
		}

		$combined_lower = strtolower( trim( $combined_text ) );
		$message_body   = trim( '' !== $message_text ? $message_text : $combined_text );

		// 2. Built-in + custom spam keyword matching.
		if ( $block_keywords && '' !== $combined_lower ) {
			$keywords = self::$default_keywords;

			if ( ! empty( $settings['spam_custom_keywords'] ) ) {
				$raw_custom = preg_split( '/[\r\n,]+/', (string) $settings['spam_custom_keywords'] );
				if ( is_array( $raw_custom ) ) {
					foreach ( $raw_custom as $kw ) {
						$kw = strtolower( trim( $kw ) );
						if ( '' !== $kw ) {
							$keywords[] = $kw;
						}
					}
				}
			}

			foreach ( $keywords as $kw ) {
				if ( '' !== $kw && false !== strpos( $combined_lower, $kw ) ) {
					return array(
						'blocked' => true,
						'reason'  => sprintf( 'Spam keyword matched ("%s")', self::truncate( $kw, 40 ) ),
					);
				}
			}
		}

		// 3. Smart cold-outreach & AI/SEO sales pitch heuristic (requires 2+ signals to prevent false positives).
		if ( $block_pitches && '' !== $message_body ) {
			$pitch_signals = self::detect_cold_pitch_signals( $message_body );
			if ( count( $pitch_signals ) >= 2 ) {
				return array(
					'blocked' => true,
					'reason'  => sprintf( 'Cold-outreach / bot pitch detected (%s)', implode( ', ', $pitch_signals ) ),
				);
			}
		}

		// 4. WordPress native Disallowed Comment Keys (Settings -> Discussion).
		if ( $use_wp_keys && '' !== $combined_lower ) {
			$disallowed = trim( (string) get_option( 'disallowed_keys', '' ) );
			if ( '' !== $disallowed ) {
				$words = explode( "\n", $disallowed );
				foreach ( $words as $word ) {
					$word = strtolower( trim( $word ) );
					if ( '' === $word ) {
						continue;
					}
					if ( false !== strpos( $combined_lower, $word ) ) {
						return array(
							'blocked' => true,
							'reason'  => sprintf( 'WordPress Disallowed Key matched ("%s")', self::truncate( $word, 40 ) ),
						);
					}
				}
			}
		}

		// 5. Fair duplicate & bot-burst protection:
		// - Blocks identical repeat message from the same sender within the cooldown window.
		// - Blocks bot bursts (4+ submissions from the same IP/phone within 2 minutes).
		if ( $cooldown_sec > 0 ) {
			$ip = self::get_client_ip();

			if ( '' !== $phone_val ) {
				$sender_type = 'phone';
				$sender_id   = $phone_val;
			} elseif ( '' !== $email_val ) {
				$sender_type = 'email';
				$sender_id   = $email_val;
			} else {
				$sender_type = 'IP';
				$sender_id   = $ip;
			}

			if ( '' !== $sender_id ) {
				$normalized_msg = preg_replace( '/\s+/', ' ', strtolower( $message_body ) );
				$dup_key        = 'miaalo_dup_' . md5( $provider . '|' . absint( $form_id ) . '|' . $sender_id . '|' . $normalized_msg );
				if ( get_transient( $dup_key ) ) {
					return array(
						'blocked' => true,
						'reason'  => sprintf( 'Duplicate identical message from same %s (%s) within %ds', $sender_type, self::truncate( $sender_id, 24 ), $cooldown_sec ),
					);
				}
				set_transient( $dup_key, 1, $cooldown_sec );

				$burst_key   = 'miaalo_burst_' . md5( $provider . '|' . absint( $form_id ) . '|' . $sender_id );
				$burst_count = absint( get_transient( $burst_key ) ) + 1;
				set_transient( $burst_key, $burst_count, 120 );
				if ( $burst_count > 3 ) {
					return array(
						'blocked' => true,
						'reason'  => sprintf( 'Bot flood burst (%d rapid submissions from same %s within 2m)', $burst_count, $sender_type ),
					);
				}
			}
		}

		return array(
			'blocked' => false,
			'reason'  => '',
		);
	}

	/**
	 * Detect multi-signal cold-outreach / AI-generated sales pitch spam (even without URLs).
	 *
	 * @param string $text Message body.
	 * @return string[] List of matched signal labels.
	 */
	private static function detect_cold_pitch_signals( $text ) {
		$signals = array();

		// Signal 1: "Reply 'list' / 'yes' / 'info'" or "pass/send you the link" bait.
		if ( preg_match( '/(?:\breply\s+(?:with\s+)?["\']?(?:list|yes|info|more|link|audit|details|interested)["\']?|\b(?:pass|send|share|drop)\s+(?:you\s+)?(?:the\s+)?link\b|\bpass\s+the\s+link\s+along\b)/i', $text ) ) {
			$signals[] = 'reply-for-link bait';
		}

		// Signal 2: Unsolicited website/AI/SEO audit pitch terminology.
		if ( preg_match( '/\b(?:ai\s+audit|audit\s+tools?|seo\s+audit|site\s+audit|website\s+audit|readable\s+words|home\s*page|security\s+settings|turn\s+ai\s+tools|what\s+ai\s+can\s+and\s+cannot|organic\s+traffic|google\s+rankings?|search\s+engines?|backlinks?)\b/i', $text ) ) {
			$signals[] = 'website/AI audit pitch';
		}

		// Signal 3: Unsolicited outreach framing ("without you knowing", "test stores", "short list", "costs nothing").
		if ( preg_match( '/\b(?:without\s+you\s+knowing|costs\s+nothing\s+to\s+use|kept\s+a\s+short\s+list|our\s+own\s+test|for\s+online\s+stores|no\s+obligation|free\s+of\s+charge|quick\s+question\s+about\s+your\s+(?:site|website|store)|increase\s+your\s+(?:traffic|sales|leads)|boost\s+your\s+(?:seo|ranking|traffic))\b/i', $text ) ) {
			$signals[] = 'cold-outreach phrasing';
		}

		// Signal 4: Long unsolicited sales pitch (> 280 chars) mentioning tools/stores/audits/links.
		if ( strlen( $text ) > 280 && preg_match( '/\b(?:audit|tools?|link|ranking|traffic|store|website|free|list)\b/i', $text ) ) {
			$signals[] = 'long promotional pitch';
		}

		return $signals;
	}

	/**
	 * Detect URLs, HTML links, BBCode links, and bare domains in text.
	 *
	 * @param string $text Text to inspect.
	 * @return string Matched URL/domain or empty string.
	 */
	private static function detect_link( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return '';
		}

		$patterns = array(
			'/\bhttps?:\/\/[^\s<>"\']+/i',
			'/\bftp:\/\/[^\s<>"\']+/i',
			'/\bwww\.[a-z0-9\-]+\.[a-z]{2,}[^\s<>"\']*/i',
			'/<a\s+[^>]*href\s*=/i',
			'/\[url(?:=[^\]]*)?\]/i',
			'/\b(?:bit\.ly|tinyurl\.com|t\.me|wa\.me|goo\.gl|rb\.gy|cutt\.ly|shorturl\.at)\/[^\s]+/i',
			'/(?<![@\w])[a-z0-9\-]{2,}\.(?:com|net|org|in|co|io|ru|xyz|top|click|site|online|shop|vip|info|biz|me|ly|gg|tk|ml|ga|cf|pro|store|agency|digital)(?:\/[^\s]*)?\b/i',
		);

		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $text, $matches ) ) {
				return (string) ( $matches[0] ?? 'URL' );
			}
		}

		return '';
	}

	/**
	 * Store a blocked spam submission with full details for admin review.
	 *
	 * @param string $reason            Reason the submission was blocked.
	 * @param array  $normalized_fields Full normalized form fields.
	 * @param string $provider          Form builder provider slug.
	 * @param int    $form_id           Form or post ID.
	 * @param int    $entry_id          Entry ID.
	 */
	public static function log_blocked( $reason, array $normalized_fields, $provider = '', $form_id = 0, $entry_id = 0 ) {
		$fields_summary = array();
		foreach ( $normalized_fields as $fid => $field ) {
			$val = isset( $field['value'] ) ? trim( (string) $field['value'] ) : '';
			if ( '' === $val ) {
				continue;
			}
			$label = ! empty( $field['label'] ) ? sanitize_text_field( (string) $field['label'] ) : sanitize_text_field( (string) $fid );
			$fields_summary[] = array(
				'label' => ucfirst( $label ),
				'value' => sanitize_textarea_field( self::truncate( $val, 500 ) ),
			);
		}

		$record = array(
			'timestamp' => current_time( 'mysql' ),
			'provider'  => '' !== $provider ? sanitize_key( $provider ) : 'form',
			'form_id'   => absint( $form_id ),
			'entry_id'  => absint( $entry_id ),
			'reason'    => sanitize_text_field( $reason ),
			'ip'        => self::get_client_ip(),
			'fields'    => $fields_summary,
		);

		$logs = get_option( Plugin::SPAM_LOG_KEY, array() );
		if ( ! is_array( $logs ) ) {
			$logs = array();
		}
		array_unshift( $logs, $record );
		$logs = array_slice( $logs, 0, 50 );
		update_option( Plugin::SPAM_LOG_KEY, $logs, false );

		$count = absint( get_option( Plugin::SPAM_COUNT_KEY, 0 ) );
		update_option( Plugin::SPAM_COUNT_KEY, $count + 1, false );
	}

	/**
	 * Safely read client IP address for flood protection and spam review.
	 *
	 * @return string
	 */
	private static function get_client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Truncate a string safely.
	 *
	 * @param string $text   Input string.
	 * @param int    $length Max length.
	 * @return string
	 */
	private static function truncate( $text, $length = 100 ) {
		$text = (string) $text;
		if ( strlen( $text ) <= $length ) {
			return $text;
		}
		return substr( $text, 0, $length ) . '...';
	}
}
