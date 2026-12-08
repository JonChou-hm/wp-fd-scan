<?php
/**
 * Header and footer templates for classic themes.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Integration;

use Hosturia\Builder\Rendering\AllowedHtml;
use Hosturia\Builder\Contracts\ThemeAdapterInterface;
use Hosturia\Builder\ThemeBuilder\LocationRenderer;

defined( 'ABSPATH' ) || exit;

/**
 * Any classic (PHP) theme.
 *
 * Popular themes (GeneratePress, Astra, Kadence, OceanWP) print their header
 * and footer from an action: only that action is replaced, so the theme's
 * layout wrappers stay intact. The list can be extended with the
 * hosturia_builder/theme_compat filter.
 *
 * Other themes: like Elementor, the builder prints its own header.php /
 * footer.php and the theme's file runs into a discarded buffer, so nothing
 * is printed twice.
 */
final class ClassicThemeAdapter implements ThemeAdapterInterface {

	/**
	 * Constructor.
	 *
	 * @param LocationRenderer $locations Location renderer.
	 */
	public function __construct( private readonly LocationRenderer $locations ) {}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'classic';
	}

	/**
	 * {@inheritDoc}
	 */
	public function supports_current_theme(): bool {
		return ! wp_is_block_theme() && ! current_theme_supports( 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$compat = self::compat()[ get_template() ] ?? null;

		foreach ( array( 'header', 'footer' ) as $location ) {
			$html = $this->locations->html( $location );
			if ( null === $html ) {
				continue;
			}

			if ( is_array( $compat[ $location ] ?? null ) ) {
				$this->replace_hook( (array) $compat[ $location ], $html );
				continue;
			}

			add_action( 'get_' . $location, fn( $name ) => $this->replace_file( $location, (string) $name ) );
		}
	}

	/**
	 * Hooks of known themes: what to clear and where to print.
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public static function compat(): array {
		/**
		 * Theme compatibility: theme folder => { header|footer: { hook, clear: [hooks], remove: [[hook, callback, priority]] } }.
		 *
		 * @param array $compat Known themes.
		 */
		return (array) apply_filters(
			'hosturia_builder/theme_compat',
			array(
				'generatepress' => array(
					'header' => array(
						'hook'   => 'generate_header',
						'clear'  => array( 'generate_header' ),
						'remove' => array(
							array( 'generate_before_header', 'generate_top_bar', 5 ),
							array( 'generate_before_header', 'generate_add_navigation_before_header', 5 ),
							array( 'generate_after_header', 'generate_add_navigation_after_header', 5 ),
						),
					),
					'footer' => array(
						'hook'  => 'generate_footer',
						'clear' => array( 'generate_footer' ),
					),
				),
				'astra'         => array(
					'header' => array(
						'hook'  => 'astra_header',
						'clear' => array( 'astra_header' ),
					),
					'footer' => array(
						'hook'  => 'astra_footer',
						'clear' => array( 'astra_footer' ),
					),
				),
				'kadence'       => array(
					'header' => array(
						'hook'  => 'kadence_header',
						'clear' => array( 'kadence_header' ),
					),
					'footer' => array(
						'hook'  => 'kadence_footer',
						'clear' => array( 'kadence_footer' ),
					),
				),
				'oceanwp'       => array(
					'header' => array(
						'hook'  => 'ocean_header',
						'clear' => array( 'ocean_header' ),
					),
					'footer' => array(
						'hook'  => 'ocean_footer',
						'clear' => array( 'ocean_footer' ),
					),
				),
			)
		);
	}

	/**
	 * Known theme: clear its header/footer action and print ours there.
	 *
	 * @param array<string, mixed> $rule Compat rule.
	 * @param string               $html Location HTML ('' = hidden on this page).
	 */
	private function replace_hook( array $rule, string $html ): void {
		foreach ( (array) ( $rule['clear'] ?? array() ) as $hook ) {
			remove_all_actions( (string) $hook );
		}
		foreach ( (array) ( $rule['remove'] ?? array() ) as $remove ) {
			remove_action( (string) $remove[0], $remove[1], (int) ( $remove[2] ?? 10 ) );
		}

		add_action(
			(string) $rule['hook'],
			static function () use ( $html ): void {
				echo wp_kses( $html, AllowedHtml::tags() );
			}
		);
	}

	/**
	 * Other themes: print our header.php/footer.php, then run the theme's
	 * file into a discarded buffer (its wp_head/wp_footer hooks were already
	 * printed by ours, so they are removed first).
	 *
	 * @param string $location header or footer.
	 * @param string $name     Name passed to get_header()/get_footer().
	 */
	private function replace_file( string $location, string $name ): void {
		require HOSTURIA_BUILDER_PATH . 'templates/' . $location . '.php';

		$files   = '' === $name ? array() : array( $location . '-' . $name . '.php' );
		$files[] = $location . '.php';

		remove_all_actions( 'header' === $location ? 'wp_head' : 'wp_footer' );
		ob_start();
		locate_template( $files, true );
		ob_end_clean();
	}
}
