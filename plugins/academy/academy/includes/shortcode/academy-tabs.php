<?php
namespace Academy\Shortcode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class AcademyTabs {

	public function __construct() {
		add_shortcode( 'academy_tabs', [
			$this,
			'academy_tabs',
		]);
	}

	/**
	 * A tab may only render one of Academy's own registered shortcodes (tag
	 * starting with "academy_", never academy_tabs itself), so the attribute
	 * can't be used to run an arbitrary shortcode.
	 *
	 * @param string $tag Requested shortcode tag.
	 * @return string The tag, or '' when it is not allowed.
	 */
	public static function allowed_tab_shortcode( $tag ) {
		$tag = sanitize_key( trim( (string) $tag ) );
		$ok  = '' !== $tag && 0 === strpos( $tag, 'academy_' ) && 'academy_tabs' !== $tag && shortcode_exists( $tag );

		/**
		 * Filters whether a shortcode may be rendered inside an academy_tabs tab.
		 *
		 * @param bool   $ok  Whether it is allowed.
		 * @param string $tag Shortcode tag.
		 */
		return apply_filters( 'academy/shortcode/tabs/allow_shortcode', $ok, $tag ) ? $tag : '';
	}

	public function academy_tabs( $attributes ) {
		$attributes = shortcode_atts(
			[
				'render_title' => '',
				'render_shortcode' => '',
			],
			$attributes,
			'academy_tabs'
		);

		$render_title     = sanitize_text_field( $attributes['render_title'] );
		$render_shortcode = sanitize_text_field( $attributes['render_shortcode'] );

		$title_lists     = explode( ',', $render_title );
		$shortcode_lists = explode( ',', $render_shortcode );

		$shortcode_lists_with_title = [];

		foreach ( $title_lists as $key => $title ) {
			$title = sanitize_text_field( $title );
			switch ( $title ) {
				case 'Course Content':
					$display_title = __( 'Course Content', 'academy' );
					break;
				case 'Announcement':
					$display_title = __( 'Announcement', 'academy' );
					break;
				case 'Lesson Comments':
					$display_title = __( 'Comments', 'academy' );
					break;
				default:
					$display_title = $title;
					break;
			}
			$display_titles[] = $display_title;
			$shortcode_lists_with_title[] = [
				'title' => $title,
				'shortcode' => isset( $shortcode_lists[ $key ] ) ? self::allowed_tab_shortcode( $shortcode_lists[ $key ] ) : '',
			];
		}//end foreach

		ob_start();
		\Academy\Helper::get_template( 'shortcode/tabs.php', [
			'title_lists' => $display_titles,
			'shortcode_lists_with_title' => $shortcode_lists_with_title,
		]);

		$output = ob_get_clean();

		return apply_filters( 'academy/templates/shortcode/tabs', $output );
	}
}
