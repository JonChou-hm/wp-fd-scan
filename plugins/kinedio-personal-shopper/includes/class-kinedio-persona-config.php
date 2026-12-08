<?php
/**
 * "Personal shopper" options (assistant voice) — admin selects and defaults.
 * The text sent to the model is built from these keys (e.g. cacheable system block).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Persona_Config
 */
class Kinedio_Persona_Config {

	const OPTION_REGISTER = 'kinedio_persona_register';
	const OPTION_LENGTH   = 'kinedio_persona_length';
	const OPTION_ADVICE   = 'kinedio_persona_advice';
	const OPTION_EMOJI    = 'kinedio_persona_emoji';

	/**
	 * Allowed values per option.
	 *
	 * @param string $which register|length|advice|emoji.
	 * @return string[]
	 */
	public static function allowed_values( $which ) {
		switch ( $which ) {
			case 'register':
				return array( 'elegant', 'cordial', 'energetic' );
			case 'length':
				return array( 'short', 'balanced', 'guided' );
			case 'advice':
				return array( 'informative', 'light_consultative', 'action_oriented' );
			case 'emoji':
				return array( 'none', 'sparse', 'moderate' );
			default:
				return array();
		}
	}

	/**
	 * Sanitizes a persona option against its allowed values.
	 *
	 * @param string $which register|length|advice|emoji.
	 * @param mixed  $raw   Raw value.
	 * @return string
	 */
	public static function sanitize( $which, $raw ) {
		$s  = is_string( $raw ) ? sanitize_key( $raw ) : '';
		$ok = self::allowed_values( $which );
		if ( in_array( $s, $ok, true ) ) {
			return $s;
		}
		$defaults = self::defaults();
		return isset( $defaults[ $which ] ) ? $defaults[ $which ] : $ok[0];
	}

	/**
	 * Callback for register_setting: register (tone).
	 *
	 * @param mixed $raw Value.
	 * @return string
	 */
	public static function sanitize_option_register( $raw ) {
		return self::sanitize( 'register', $raw );
	}

	/**
	 * Callback for register_setting: length.
	 *
	 * @param mixed $raw Value.
	 * @return string
	 */
	public static function sanitize_option_length( $raw ) {
		return self::sanitize( 'length', $raw );
	}

	/**
	 * Callback for register_setting: advice.
	 *
	 * @param mixed $raw Value.
	 * @return string
	 */
	public static function sanitize_option_advice( $raw ) {
		return self::sanitize( 'advice', $raw );
	}

	/**
	 * Callback for register_setting: emoji.
	 *
	 * @param mixed $raw Value.
	 * @return string
	 */
	public static function sanitize_option_emoji( $raw ) {
		return self::sanitize( 'emoji', $raw );
	}

	/**
	 * Recommended defaults (balanced profile).
	 *
	 * @return array<string,string>
	 */
	public static function defaults() {
		return array(
			'register' => 'cordial',
			'length'   => 'balanced',
			'advice'   => 'light_consultative',
			'emoji'    => 'sparse',
		);
	}

	/**
	 * Current values (with defaults).
	 *
	 * @return array{register:string,length:string,advice:string,emoji:string}
	 */
	public static function get_all() {
		$d = self::defaults();
		return array(
			'register' => self::sanitize( 'register', get_option( self::OPTION_REGISTER, $d['register'] ) ),
			'length'   => self::sanitize( 'length', get_option( self::OPTION_LENGTH, $d['length'] ) ),
			'advice'   => self::sanitize( 'advice', get_option( self::OPTION_ADVICE, $d['advice'] ) ),
			'emoji'    => self::sanitize( 'emoji', get_option( self::OPTION_EMOJI, $d['emoji'] ) ),
		);
	}

	/**
	 * Metadata for the admin UI: value => label + short description.
	 *
	 * @param string $which register|length|advice|emoji.
	 * @return array<string,array{label:string,description:string}>
	 */
	public static function choice_specs( $which ) {
		switch ( $which ) {
			case 'register':
				return array(
					'elegant'   => array(
						'label'       => __( 'Elegant and understated', 'kinedio-personal-shopper' ),
						'description' => __( 'Polished phrasing, boutique tone, few interjections.', 'kinedio-personal-shopper' ),
					),
					'cordial'   => array(
						'label'       => __( 'Cordial and clear', 'kinedio-personal-shopper' ),
						'description' => __( 'Customer-friendly, plain explanations, no catalog-engine jargon.', 'kinedio-personal-shopper' ),
					),
					'energetic' => array(
						'label'       => __( 'Energetic but professional', 'kinedio-personal-shopper' ),
						'description' => __( 'Enthusiastic without being pushy; always grounded in data read via the tools.', 'kinedio-personal-shopper' ),
					),
				);
			case 'length':
				return array(
					'short'    => array(
						'label'       => __( 'Short', 'kinedio-personal-shopper' ),
						'description' => __( 'Few paragraphs and tight lists; invites the shopper to ask for more details or other results when the search is paginated.', 'kinedio-personal-shopper' ),
					),
					'balanced' => array(
						'label'       => __( 'Balanced', 'kinedio-personal-shopper' ),
						'description' => __( 'Summarizes and compares when the data allows; closes with a helpful follow-up question.', 'kinedio-personal-shopper' ),
					),
					'guided'   => array(
						'label'       => __( 'More guided', 'kinedio-personal-shopper' ),
						'description' => __( 'One extra orienting step (e.g. price band or category), without inventing filters missing from the snapshot.', 'kinedio-personal-shopper' ),
					),
				);
			case 'advice':
				return array(
					'informative'        => array(
						'label'       => __( 'Informative', 'kinedio-personal-shopper' ),
						'description' => __( 'Describes and compares without pushing a purchase; cart/checkout only when the shopper asks or after a confirmed addition.', 'kinedio-personal-shopper' ),
					),
					'light_consultative' => array(
						'label'       => __( 'Light consultative', 'kinedio-personal-shopper' ),
						'description' => __( 'Suggests natural next steps (e.g. available sizes or colors) using tool data only.', 'kinedio-personal-shopper' ),
					),
					'action_oriented'    => array(
						'label'       => __( 'Action-oriented', 'kinedio-personal-shopper' ),
						'description' => __( 'Often proposes concrete next steps (details, next page of results), always anchored to information the store actually exposes (searches and product pages).', 'kinedio-personal-shopper' ),
					),
				);
			case 'emoji':
				return array(
					'none'     => array(
						'label'       => __( 'No emoji', 'kinedio-personal-shopper' ),
						'description' => __( 'Text only; suited to formal or B2B contexts.', 'kinedio-personal-shopper' ),
					),
					'sparse'   => array(
						'label'       => __( 'Rare emoji', 'kinedio-personal-shopper' ),
						'description' => __( 'At most one emoji occasionally, never instead of catalog information.', 'kinedio-personal-shopper' ),
					),
					'moderate' => array(
						'label'       => __( 'Moderate emoji', 'kinedio-personal-shopper' ),
						'description' => __( 'Up to 1–2 emoji per message, never replacing names or prices read from the tools.', 'kinedio-personal-shopper' ),
					),
				);
			default:
				return array();
		}
	}

	/**
	 * Settings section title (admin).
	 *
	 * @return string
	 */
	public static function section_title() {
		return __( 'Assistant voice', 'kinedio-personal-shopper' );
	}

	/**
	 * Field label by option key.
	 *
	 * @param string $option_key kinedio_persona_* DB key.
	 * @return string
	 */
	public static function field_label( $option_key ) {
		switch ( $option_key ) {
			case self::OPTION_REGISTER:
				return __( 'Register (how it talks to the customer)', 'kinedio-personal-shopper' );
			case self::OPTION_LENGTH:
				return __( 'Reply length', 'kinedio-personal-shopper' );
			case self::OPTION_ADVICE:
				return __( 'Advice style', 'kinedio-personal-shopper' );
			case self::OPTION_EMOJI:
				return __( 'Emoji and exclamations', 'kinedio-personal-shopper' );
			default:
				return '';
		}
	}

	/**
	 * Description below the section title.
	 *
	 * @return string
	 */
	public static function section_intro() {
		return __( 'These settings control how the assistant replies in chat: how it talks, how long it goes on, what kind of advice it offers, and whether it uses emoji.', 'kinedio-personal-shopper' );
	}

	/**
	 * Deterministic system-prompt fragment (English, no i18n) for the model.
	 * Depends only on sanitized option values: stable across requests with the same profile → cache-friendly.
	 *
	 * @return string Text to append to the rules block (includes a leading "\n\n" when non-empty).
	 */
	public static function build_system_prompt_fragment() {
		$p       = self::get_all();
		$lines   = array();
		$lines[] = 'VOICE_AND_STYLE_PROFILE (store policy — apply in shopper-facing text; output language still follows REPLY_LANGUAGE_POLICY / REPLY_LANGUAGE_RULES in the session block — never force USER_LOCALE or STORE_DEFAULT_LOCALE when policy is user_message and the shopper message has a clear language):';
		$lines[] = '- Tone/register: ' . self::system_line_register( $p['register'] );
		$lines[] = '- Typical reply length: ' . self::system_line_length( $p['length'] );
		$lines[] = '- Shopping guidance style: ' . self::system_line_advice( $p['advice'] );
		$lines[] = '- Emoji: ' . self::system_line_emoji( $p['emoji'] );
		$lines[] = '- These stylistic directives do not override tool accuracy, catalog pagination, cart guardrails, or CATALOG_ONLY_MODE.';

		$text = implode( "\n", $lines );
		/**
		 * Voice fragment appended to system (first cacheable block).
		 *
		 * @param string               $text Generated text.
		 * @param array<string,string> $p    Sanitized profile register|length|advice|emoji.
		 */
		$text = (string) apply_filters( 'kinedio_persona_system_prompt_fragment', $text, $p );
		$text = trim( $text );
		return '' === $text ? '' : "\n\n" . $text;
	}

	/**
	 * System prompt line for the register (tone) persona option.
	 *
	 * @param string $v elegant|cordial|energetic.
	 * @return string
	 */
	private static function system_line_register( $v ) {
		switch ( $v ) {
			case 'elegant':
				return 'Polished, understated boutique tone; refined wording; minimal filler or slang; stay warm without being casual.';
			case 'energetic':
				return 'Upbeat and encouraging while staying professional; enthusiasm must never exceed facts returned by tools.';
			case 'cordial':
			default:
				return 'Warm, clear, everyday language; approachable explanations without catalog-engine jargon (see shopper-facing language rules above).';
		}
	}

	/**
	 * System prompt line for the length persona option.
	 *
	 * @param string $v short|balanced|guided.
	 * @return string
	 */
	private static function system_line_length( $v ) {
		switch ( $v ) {
			case 'short':
				return 'Keep replies compact (short paragraphs, tight lists); invite the shopper to ask for deeper detail or the next catalog page when pagination applies.';
			case 'guided':
				return 'Add one extra orienting step when helpful (e.g. price band or category) using only filters/terms present in tool output or the taxonomy snapshot—never invent unavailable filters.';
			case 'balanced':
			default:
				return 'Summarize and compare when payloads allow; when natural, close with one useful follow-up question for the shopper.';
		}
	}

	/**
	 * System prompt line for the advice persona option.
	 *
	 * @param string $v informative|light_consultative|action_oriented.
	 * @return string
	 */
	private static function system_line_advice( $v ) {
		switch ( $v ) {
			case 'informative':
				return 'Describe and compare without pushing a purchase; mention cart/checkout only after a clear shopper request or a successful add they confirmed.';
			case 'action_oriented':
				return 'Often propose concrete next steps (open product details, refine within shown options, next page of the same search) always grounded in retrieved catalog data.';
			case 'light_consultative':
			default:
				return 'Offer light, natural guidance (e.g. available sizes/colours) strictly from tool output; avoid hard-sell.';
		}
	}

	/**
	 * System prompt line for the emoji persona option.
	 *
	 * @param string $v none|sparse|moderate.
	 * @return string
	 */
	private static function system_line_emoji( $v ) {
		switch ( $v ) {
			case 'none':
				return 'Do not use emojis in shopper-visible text.';
			case 'moderate':
				return 'At most 1–2 emojis per message when it helps tone; never replace or obscure product names or prices from tools.';
			case 'sparse':
			default:
				return 'Emojis rarely (at most one occasionally); never substitute emojis for catalog facts.';
		}
	}
}
