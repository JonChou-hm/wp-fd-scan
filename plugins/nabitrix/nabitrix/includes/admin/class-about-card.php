<?php
/**
 * "Made by" card.
 *
 * @package Nabitrix
 */

namespace Nabitrix\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Short information about the author, shown under the plugin's own admin pages only. Plain links: nothing
 * is loaded from or sent to another site.
 */
final class About_Card {

	/**
	 * Prints the card.
	 *
	 * @return void
	 */
	public static function render() {
		?>
		<aside class="nabitrix-panel nabitrix-about">
			<div>
				<h2><?php echo esc_html__( 'Made by Analog Bina Solutions', 'nabitrix' ); ?></h2>
				<p><?php echo esc_html__( 'Anabisolutions is a digital studio in Pekanbaru, Indonesia. Since 2017 we have built websites, WordPress themes and plugins, and custom applications.', 'nabitrix' ); ?></p>
			</div>
			<p class="nabitrix-about__links">
				<a class="button button-primary" href="<?php echo esc_url( 'https://anabisolutions.com/' ); ?>" target="_blank" rel="noopener noreferrer">
					<?php echo esc_html__( 'Visit anabisolutions.com', 'nabitrix' ); ?>
					<span class="screen-reader-text"><?php echo esc_html__( '(opens in a new tab)', 'nabitrix' ); ?></span>
				</a>
				<a class="button" href="<?php echo esc_url( 'mailto:hello@anabisolutions.com' ); ?>"><?php echo esc_html__( 'Contact us', 'nabitrix' ); ?></a>
			</p>
		</aside>
		<?php
	}
}
