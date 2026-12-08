<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VounceAI_Template {

	/**
	 * Render a PHP template with local variables.
	 *
	 * @param string $template Template name.
	 * @param array  $vars     Variables passed to template.
	 *
	 * @return string
	 */
	public static function render(
		$template,
		$vars = array()
	) {
		ob_start();

		try {

			// Only allow safe template names.
			$template = sanitize_file_name( $template );

			if ( ! empty( $vars ) ) {
				extract(
					$vars,
					EXTR_SKIP
				);
			}

			$template_file = self::template_path(
				$template
			);

			if ( file_exists( $template_file ) ) {
				include $template_file;
			}

		} catch ( Exception $e ) {

			echo esc_html(
				$e->getMessage()
			);
		}

		return (string) ob_get_clean();
	}

	/**
	 * Get template path.
	 *
	 * @param string $template Template name.
	 *
	 * @return string
	 */
	public static function template_path(
		$template
	) {
		return self::join_paths(
			dirname( __FILE__ ),
			'templates',
			$template . '.php'
		);
	}

	/**
	 * Join filesystem paths safely.
	 *
	 * @return string
	 */
	private static function join_paths() {
		return preg_replace(
			'~[/\\\\]+~',
			DIRECTORY_SEPARATOR,
			implode(
				DIRECTORY_SEPARATOR,
				func_get_args()
			)
		);
	}
}