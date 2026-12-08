<?php
namespace AcademyChatgpt\Platforms\Chatgpt\Messages;

use AcademyChatgpt\Platforms\Chatgpt\Messages\Abstracts\Message;
use AcademyChatgpt\Exceptions\InvalidValueException;
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
class SystemMessage extends Message {
	protected array $defaults = [
		'character_limit' => 100,
		'html' => false,
	];
	protected string $role = 'system';
	protected string $content = '
		You are a helpful assistant that writes content for an online course. Write a {type} based on the user\'s request. Write it in {language}, use a {tone} tone, and keep it within {character_limit} characters. Follow any specific instructions in the request.
	';

	public function get( array $input ): array {
		// The React generator sends `is_html`; older callers send `html`. Both
		// arrive as strings ("false" must stay false), so boolval() is not enough.
		if ( wp_validate_boolean( $input['html'] ?? $input['is_html'] ?? false ) ) {
			$this->content .= '  Please use some html formatting tag if needed.';
		} else {
			$this->content .= ' Please respond in plaintext format, without using markdown, quotation marks, or HTML formatting.';
		}
		return parent::get( $input );
	}
	public function validate_character_limit( string $limit ): bool {
		if ( intval( $limit ) <= 0 ) {
			throw new InvalidValueException( esc_html__( 'Character length must be greater than zero.', 'academy' ) );
		}
		return true;
	}
}
