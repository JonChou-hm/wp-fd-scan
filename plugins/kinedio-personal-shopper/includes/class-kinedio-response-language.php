<?php
/**
 * Admin reply-language policy (v1: prompt + session block, no text detection).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the admin "AI reply language" setting and builds per-turn session lines for Claude.
 *
 * Naming note (intentional asymmetry):
 * - Stored option {@see self::OPTION_POLICY} values: `user`, `site` (admin select).
 * - Runtime policy in prompts and turn logs: `user_message`, `site` (see {@see self::resolve()}).
 *
 * `user` in the database matches the admin label "User language"; `user_message` is clearer for
 * the model and in logs (follow the shopper's message, not a generic "user locale").
 *
 * Locales in the session block are always derived at runtime from the store (WPLANG / Site Language)
 * and, when available, the browser hint sent by the chat frontend — never hardcoded to a language.
 *
 * When debugging: grep options for `user`; grep logs/prompts for `user_message`.
 *
 * @package Kinedio
 */
class Kinedio_Response_Language {

	/**
	 * WP options key for admin policy (user | site).
	 */
	const OPTION_POLICY = 'kinedio_response_language';

	/**
	 * Sentinel for user_message policy: reply language comes from the latest shopper message.
	 */
	const REPLY_LOCALE_MATCH_MESSAGE = 'match_latest_user_message';

	/**
	 * Read sanitized admin policy.
	 *
	 * @return string user|site
	 */
	public static function get_admin_policy() {
		$raw = get_option( self::OPTION_POLICY, 'user' );
		return in_array( (string) $raw, array( 'user', 'site' ), true ) ? (string) $raw : 'user';
	}

	/**
	 * Resolve locales and policy label for the current HTTP turn.
	 *
	 * @return array{policy:string,reply_locale:string,client_locale_hint:string,store_locale:string}
	 */
	public static function resolve() {
		$i18n   = Kinedio_I18n::provider();
		$store  = $i18n->get_store_locale();
		$client = $i18n->get_user_locale();

		if ( 'site' === self::get_admin_policy() ) {
			return array(
				'policy'             => 'site',
				'reply_locale'       => $store,
				'client_locale_hint' => $client,
				'store_locale'       => $store,
			);
		}

		// User-language policy: do NOT set REPLY_LOCALE to the browser/site locale.
		// That value is only a fallback hint when the shopper's message has no clear language.
		return array(
			'policy'             => 'user_message',
			'reply_locale'       => self::REPLY_LOCALE_MATCH_MESSAGE,
			'client_locale_hint' => $client,
			'store_locale'       => $store,
		);
	}

	/**
	 * Per-turn session lines appended to the non-cacheable system block.
	 *
	 * @param array $resolved Output of resolve().
	 * @return string
	 */
	public static function format_session_lines( array $resolved ) {
		$policy      = isset( $resolved['policy'] ) ? (string) $resolved['policy'] : 'user_message';
		$reply       = isset( $resolved['reply_locale'] ) ? (string) $resolved['reply_locale'] : '';
		$client_hint = isset( $resolved['client_locale_hint'] ) ? (string) $resolved['client_locale_hint'] : '';
		$store       = isset( $resolved['store_locale'] ) ? (string) $resolved['store_locale'] : '';

		$lines   = array();
		$lines[] = 'REPLY_LANGUAGE_POLICY: ' . $policy;
		$lines[] = 'REPLY_LOCALE: ' . $reply;

		if ( 'site' === $policy ) {
			$lines[] = 'STORE_DEFAULT_LOCALE: ' . $store;
			$lines[] = 'USER_LOCALE (client hint, ignore for reply language): ' . $client_hint;
			$lines[] = '';
			$lines[] = 'REPLY_LANGUAGE_RULES:';
			$lines[] = '- Mandatory: write ALL shopper-facing text (especially finalize_shop_reply.user_visible_text) in the language of REPLY_LOCALE (= STORE_DEFAULT_LOCALE from WordPress Site Language / WPLANG).';
			$lines[] = '- Do this even when the shopper writes in another language, and even when product titles, descriptions, taxonomy labels, welcome text, or prior assistant turns are in another language.';
			$lines[] = '- USER_LOCALE is informational only; NEVER switch reply language to match the shopper\'s message or the browser locale when REPLY_LANGUAGE_POLICY is site.';
			$lines[] = '- Keep search_catalog and other tool arguments using canonical taxonomy and product slugs from the snapshot; do not translate slugs.';
		} else {
			// Keep store/browser locales out of "reply" fields; label them as non-authoritative.
			$lines[] = 'AMBIGUOUS_MESSAGE_FALLBACK_LOCALE: ' . $client_hint;
			$lines[] = 'STORE_DEFAULT_LOCALE (catalog/slugs only — NOT reply language): ' . $store;
			$lines[] = '';
			$lines[] = 'REPLY_LANGUAGE_RULES:';
			$lines[] = '- Highest priority for this turn: reply language = natural language of the shopper\'s LATEST user message.';
			$lines[] = '- Mandatory: write ALL shopper-facing text (especially finalize_shop_reply.user_visible_text) in that message language.';
			$lines[] = '- REPLY_LOCALE is match_latest_user_message (not a fixed locale like it_IT / en_US). Detect language from the latest message.';
			$lines[] = '- Example: if the latest message is English, reply entirely in English even when STORE_DEFAULT_LOCALE, taxonomy labels, product titles, welcome text, or AMBIGUOUS_MESSAGE_FALLBACK_LOCALE are another language.';
			$lines[] = '- AMBIGUOUS_MESSAGE_FALLBACK_LOCALE and STORE_DEFAULT_LOCALE must NOT override a clear message language. Use AMBIGUOUS_MESSAGE_FALLBACK_LOCALE only when the latest message is too short or ambiguous (e.g. "ok", "yes", a product name or SKU alone); if that hint is also unusable, fall back to STORE_DEFAULT_LOCALE.';
			$lines[] = '- Keep search_catalog and other tool arguments using canonical slugs; do not translate slugs.';
			$lines[] = '';
			$lines[] = 'CRITICAL THIS TURN (user_message policy): If the latest shopper message has a clear natural language, that language wins over every other locale signal in this session, including AMBIGUOUS_MESSAGE_FALLBACK_LOCALE and STORE_DEFAULT_LOCALE.';
		}

		return implode( "\n", $lines );
	}
}
