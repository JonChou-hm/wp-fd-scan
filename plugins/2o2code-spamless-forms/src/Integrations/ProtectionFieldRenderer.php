<?php
/**
 * Renders generic protection fields.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Integrations;

defined( 'ABSPATH' ) || exit;

use TwoOTwoCode\ZeroSpamForms\Engine\Token\FormTokenService;

/**
 * Renders local hidden fields used by generic checks.
 */
final class ProtectionFieldRenderer {
	public const HONEYPOT_FIELD   = 'twootwocode_zsf_hp';
	public const TOKEN_FIELD      = 'twootwocode_zsf_token';
	public const STARTED_AT_FIELD = 'twootwocode_zsf_started_at';

	/**
	 * Frontend script handle.
	 */
	private const SCRIPT_HANDLE = 'twootwocode-zsf-protection-token';

	/**
	 * Token service.
	 *
	 * @var FormTokenService
	 */
	private $token_service;

	/**
	 * Constructor.
	 *
	 * @param FormTokenService $token_service Token service.
	 */
	public function __construct( FormTokenService $token_service ) {
		$this->token_service = $token_service;
	}

	/**
	 * Render hidden protection fields.
	 *
	 * @param string   $form_id   Generic form identifier.
	 * @param int|null $issued_at Issued timestamp.
	 */
	public function render_fields( string $form_id, ?int $issued_at = null ): string {
		$issued_at = null === $issued_at ? time() : max( 1, $issued_at );
		$token     = $this->token_service->create_token( $form_id, $issued_at );

		$this->enqueue_asset();

		return "\n"
			. '<input type="hidden" name="' . $this->esc_attr( self::HONEYPOT_FIELD ) . '" value="" autocomplete="off" />' . "\n"
			. '<input type="hidden" name="' . $this->esc_attr( self::TOKEN_FIELD ) . '" value="" data-zsf-token="' . $this->esc_attr( $token ) . '" autocomplete="off" />' . "\n"
			. '<input type="hidden" name="' . $this->esc_attr( self::STARTED_AT_FIELD ) . '" value="' . $this->esc_attr( (string) $issued_at ) . '" autocomplete="off" />' . "\n";
	}

	/**
	 * Enqueue the tiny local token helper only when fields are rendered.
	 */
	private function enqueue_asset(): void {
		if ( ! function_exists( 'wp_register_script' ) || ! function_exists( 'wp_enqueue_script' ) || ! defined( 'TWOOTWOCODE_ZSF_URL' ) ) {
			return;
		}

		wp_register_script(
			self::SCRIPT_HANDLE,
			TWOOTWOCODE_ZSF_URL . 'assets/frontend/protection-token.js',
			array(),
			defined( 'TWOOTWOCODE_ZSF_VERSION' ) ? TWOOTWOCODE_ZSF_VERSION : '1.0.0',
			true
		);

		wp_enqueue_script( self::SCRIPT_HANDLE );
	}

	/**
	 * Escape an attribute value with a safe fallback for unit tests.
	 *
	 * @param string $value Raw value.
	 */
	private function esc_attr( string $value ): string {
		if ( function_exists( 'esc_attr' ) ) {
			return esc_attr( $value );
		}

		return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
	}
}
