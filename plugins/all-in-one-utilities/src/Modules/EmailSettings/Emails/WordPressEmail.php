<?php
/**
 * Base for WordPress core's own emails.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\EmailSettings\Emails;

use WordTenance\AllInOneUtilities\Emails\Email;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An email WordPress core itself builds and sends: this plugin rewrites
 * it through core's own filter for that email, rather than sending a
 * second one. Core passes most of these subjects through `sprintf()` (to
 * insert the site name), so a literal `%` is escaped there.
 */
abstract class WordPressEmail extends Email {

	/**
	 * Overwrite a core email array's subject, message, and headers.
	 *
	 * @param array<string,mixed>  $email   Core's email array (to/subject/message/headers).
	 * @param array<string,string> $values  Variable values.
	 * @param array<string,mixed>  $context Extra context.
	 * @param bool                 $sprintf Whether core runs the subject through sprintf().
	 * @return array<string,mixed>
	 */
	protected function rewrite( array $email, array $values, array $context, bool $sprintf = true ): array {

		$content = $this->compose( $values, $context );

		$email['subject'] = $sprintf ? str_replace( '%', '%%', $content['subject'] ) : $content['subject'];
		$email['message'] = $content['message'];
		$email['headers'] = $content['headers'];

		return $email;
	}

	/**
	 * The site name, decoded.
	 *
	 * @return string
	 */
	protected static function site_name(): string {
		return wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
	}
}
