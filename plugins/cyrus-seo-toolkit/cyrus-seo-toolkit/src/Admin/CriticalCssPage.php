<?php
/**
 * Admin screen that generates critical CSS per template.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Admin;

use Seooptimierung\Toolkit\Frontend\CriticalCss;
use Seooptimierung\Toolkit\Support\Ajax;
use Seooptimierung\Toolkit\Support\CriticalCssStore;

/**
 * Generating critical CSS needs a rendered page — real layout, real box
 * positions. Instead of sending pages to an outside service, the work runs
 * in the administrator's own browser: the screen loads sample pages of the
 * site in a hidden frame (same site, so the browser allows reading their
 * styles), finds out which template each one uses, and collects the CSS
 * rules that apply to what is visible on the first screen, at a desktop and
 * a phone width. Only the result is sent back and stored, per template.
 *
 * Nothing runs on its own: generation starts with a click, and the
 * generated CSS is used only as described in Frontend\CriticalCss.
 */
final class CriticalCssPage {

	/**
	 * Submenu page slug.
	 */
	public const PAGE_SLUG = 'seooptimierung-critical-css';

	/**
	 * Capability required to use this screen.
	 */
	private const CAPABILITY = 'seo_wp_manage_settings';

	/**
	 * Nonce action for the AJAX save and the forms.
	 */
	private const NONCE_ACTION = 'seo_wp_critical_css';

	/**
	 * Registers the page, its AJAX save handler and its form handlers.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
		add_action( 'wp_ajax_seo_wp_critical_css_save', array( $this, 'handle_save_ajax' ) );
		add_action( 'admin_post_seo_wp_critical_css_manage', array( $this, 'handle_manage' ) );
	}

	/**
	 * Adds the submenu page.
	 */
	public function add_menu(): void {
		add_submenu_page(
			Settings::PAGE_SLUG,
			__( 'Critical CSS', 'cyrus-seo-toolkit' ),
			__( 'Critical CSS', 'cyrus-seo-toolkit' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Loads the stylesheet and the generator script on this page only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function maybe_enqueue_assets( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, self::PAGE_SLUG ) ) {
			return;
		}

		wp_enqueue_style( 'seo-wp-admin', plugins_url( 'assets/admin/admin.css', \Seooptimierung\Toolkit\FILE ), array(), \Seooptimierung\Toolkit\VERSION );
		wp_enqueue_script( 'seo-wp-critical-css', plugins_url( 'assets/admin/critical-css.js', \Seooptimierung\Toolkit\FILE ), array(), \Seooptimierung\Toolkit\VERSION, true );

		$stored = CriticalCssStore::all();

		wp_localize_script(
			'seo-wp-critical-css',
			'seoWpCriticalCss',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( self::NONCE_ACTION ),
				'probeParam' => CriticalCss::PROBE_PARAM,
				'samples'    => $this->sample_urls(),
				'force'      => '' === $stored['force'] ? array() : explode( "\n", $stored['force'] ),
				'maxBytes'   => CriticalCssStore::MAX_BYTES,
				'i18n'       => array(
					/* translators: 1: number of sample pages, 2: pages done so far. */
					'probing'    => __( 'Finding the templates of %1$d sample pages… (%2$d/%1$d)', 'cyrus-seo-toolkit' ),
					/* translators: 1: template key, 2: number done, 3: number in total. */
					'generating' => __( 'Generating critical CSS for %1$s… (%2$d/%3$d)', 'cyrus-seo-toolkit' ),
					/* translators: %d: number of templates. */
					'saved'      => __( 'Done: critical CSS saved for %d template(s). Reloading…', 'cyrus-seo-toolkit' ),
					'noKey'      => __( 'The page did not report its template. Is the plugin active on the front end, and are you still logged in?', 'cyrus-seo-toolkit' ),
					/* translators: %s: template key. */
					'tooBig'     => __( 'The result is larger than the limit and was not saved: %s', 'cyrus-seo-toolkit' ),
					/* translators: %s: template key. */
					'empty'      => __( 'No CSS found for %s (its stylesheets may come from another domain).', 'cyrus-seo-toolkit' ),
					/* translators: %s: error message or address. */
					'error'      => __( 'Something went wrong: %s', 'cyrus-seo-toolkit' ),
					/* translators: %s: page address. */
					'timeout'    => __( 'The page took too long to load: %s', 'cyrus-seo-toolkit' ),
				),
			)
		);
	}

	/**
	 * One sample address per kind of page, so that every template the site
	 * uses is likely to be hit at least once: front page, blog, the newest
	 * entry of each public post type, one page per page template, archives
	 * of post types and taxonomies, an author archive, search and 404.
	 *
	 * @return string[]
	 */
	private function sample_urls(): array {
		$urls = array( home_url( '/' ) );

		$posts_page = (int) get_option( 'page_for_posts' );
		if ( $posts_page > 0 ) {
			$urls[] = (string) get_permalink( $posts_page );
		}

		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}

			$latest = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			if ( array() !== $latest ) {
				$urls[] = (string) get_permalink( (int) $latest[0] );
			}

			$archive = get_post_type_archive_link( $type );
			if ( is_string( $archive ) && '' !== $archive ) {
				$urls[] = $archive;
			}
		}

		foreach ( array_keys( wp_get_theme()->get_page_templates() ) as $file ) {
			$pages = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_key'       => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin screen, runs on demand only.
					'meta_value'     => $file, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- admin screen, runs on demand only.
				)
			);
			if ( array() !== $pages ) {
				$urls[] = (string) get_permalink( (int) $pages[0] );
			}
		}

		foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $taxonomy ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'number'     => 1,
					'hide_empty' => true,
				)
			);
			if ( is_array( $terms ) && array() !== $terms ) {
				$link = get_term_link( $terms[0] );
				if ( is_string( $link ) ) {
					$urls[] = $link;
				}
			}
		}

		$authors = get_users(
			array(
				'has_published_posts' => array( 'post' ),
				'number'              => 1,
				'fields'              => 'ID',
			)
		);
		if ( array() !== $authors ) {
			$urls[] = get_author_posts_url( (int) $authors[0] );
		}

		$urls[] = add_query_arg( 's', 'a', home_url( '/' ) );
		$urls[] = home_url( '/seo-wp-critical-css-404-' . wp_generate_password( 8, false ) . '/' );

		return array_values( array_unique( array_filter( $urls ) ) );
	}

	/**
	 * Renders the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$stored   = CriticalCssStore::all();
		$theme    = CriticalCssStore::theme_signature();
		$settings = get_option( 'seo_wp_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$defer    = ! empty( $settings['defer_noncritical_css'] );

		echo '<div class="wrap seo-wp-critical-css">';
		echo '<h1>' . esc_html__( 'Critical CSS', 'cyrus-seo-toolkit' ) . '</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only banner after a redirect.
		if ( isset( $_GET['updated'] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Saved.', 'cyrus-seo-toolkit' ) . '</p></div>';
		}

		echo '<p>' . esc_html__( 'Critical CSS is the part of your stylesheets that the first screen of a page needs. It is placed directly in the page, so the visible part can be drawn before the stylesheet files have loaded. It depends on the template your theme uses for a page, so it is generated per template.', 'cyrus-seo-toolkit' ) . '</p>';
		echo '<p>' . esc_html__( 'The generator loads sample pages of your site in this browser window (hidden), at a desktop and a phone width, and keeps the rules that apply to what is visible. Nothing is sent to another service. Stylesheets from other domains (for example web fonts from a font service) cannot be read and keep loading as before.', 'cyrus-seo-toolkit' ) . '</p>';

		echo '<p><button type="button" class="button button-primary seo-wp-critical-generate-all">' . esc_html__( 'Generate critical CSS for all templates', 'cyrus-seo-toolkit' ) . '</button> ';
		echo '<span class="seo-wp-critical-status" aria-live="polite"></span></p>';
		echo '<ul class="seo-wp-critical-log"></ul>';

		$this->render_defer_state( $defer );
		$this->render_table( $stored['templates'], $theme );
		$this->render_force_form( $stored['force'] );

		echo '<div class="seo-wp-critical-frame-host" aria-hidden="true"></div>';
		echo '</div>';
	}

	/**
	 * Explains whether the other stylesheets are loaded non-blocking.
	 *
	 * @param bool $defer Whether the switch is on.
	 */
	private function render_defer_state( bool $defer ): void {
		$link = '<a href="' . esc_url( admin_url( 'admin.php?page=' . Settings::PAGE_SLUG . '&tab=performance' ) ) . '">' . esc_html__( 'Settings > Performance', 'cyrus-seo-toolkit' ) . '</a>';

		echo '<p class="description">';
		if ( $defer ) {
			printf(
				/* translators: %s: link to the performance settings. */
				esc_html__( 'The other stylesheets load non-blocking on pages that have critical CSS (switch in %s). Pages without critical CSS load them as before.', 'cyrus-seo-toolkit' ),
				$link // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_url()/esc_html__() above.
			);
		} else {
			printf(
				/* translators: %s: link to the performance settings. */
				esc_html__( 'The critical CSS is placed in the page; the other stylesheets still load as before. To load them non-blocking on pages that have critical CSS, switch on "Load all other stylesheets non-blocking" in %s — after checking a few pages.', 'cyrus-seo-toolkit' ),
				$link // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_url()/esc_html__() above.
			);
		}
		echo '</p>';
	}

	/**
	 * Lists the stored templates with their state and actions.
	 *
	 * @param array<string,array<string,mixed>> $templates Stored entries.
	 * @param string                            $theme     Current theme signature.
	 */
	private function render_table( array $templates, string $theme ): void {
		echo '<h2>' . esc_html__( 'Templates', 'cyrus-seo-toolkit' ) . '</h2>';

		if ( array() === $templates ) {
			echo '<p>' . esc_html__( 'No critical CSS generated yet.', 'cyrus-seo-toolkit' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped seo-wp-critical-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Template', 'cyrus-seo-toolkit' ) . '</th>';
		echo '<th>' . esc_html__( 'Generated from', 'cyrus-seo-toolkit' ) . '</th>';
		echo '<th>' . esc_html__( 'Size', 'cyrus-seo-toolkit' ) . '</th>';
		echo '<th>' . esc_html__( 'State', 'cyrus-seo-toolkit' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		foreach ( $templates as $key => $entry ) {
			$key     = (string) $key;
			$url     = isset( $entry['url'] ) ? (string) $entry['url'] : '';
			$enabled = ! empty( $entry['enabled'] );
			$current = ( $entry['theme'] ?? '' ) === $theme;

			if ( ! $current ) {
				$state = __( 'Outdated (theme changed) — not used; generate again', 'cyrus-seo-toolkit' );
			} elseif ( ! $enabled ) {
				$state = __( 'Switched off', 'cyrus-seo-toolkit' );
			} else {
				$state = __( 'In use', 'cyrus-seo-toolkit' );
			}

			printf(
				'<tr><td><code>%1$s</code></td><td><a href="%2$s" target="_blank" rel="noopener">%3$s</a></td><td>%4$s</td><td>%5$s<br /><span class="description">%6$s</span></td><td>',
				esc_html( $key ),
				esc_url( $url ),
				esc_html( (string) wp_parse_url( $url, PHP_URL_PATH ) ),
				esc_html( size_format( strlen( (string) ( $entry['css'] ?? '' ) ) ) ),
				esc_html( $state ),
				esc_html( isset( $entry['time'] ) ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['time'] ) : '' )
			);

			printf(
				'<button type="button" class="button seo-wp-critical-regenerate" data-url="%s">%s</button> ',
				esc_url( $url ),
				esc_html__( 'Generate again', 'cyrus-seo-toolkit' )
			);
			$this->manage_button( $key, $enabled ? 'disable' : 'enable', $enabled ? __( 'Switch off', 'cyrus-seo-toolkit' ) : __( 'Switch on', 'cyrus-seo-toolkit' ) );
			$this->manage_button( $key, 'delete', __( 'Delete', 'cyrus-seo-toolkit' ) );

			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Renders a small form button for switching or deleting one entry.
	 *
	 * @param string $key       Template key.
	 * @param string $operation enable, disable or delete.
	 * @param string $label     Button text.
	 */
	private function manage_button( string $key, string $operation, string $label ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline;">';
		echo '<input type="hidden" name="action" value="seo_wp_critical_css_manage" />';
		printf( '<input type="hidden" name="template" value="%s" />', esc_attr( $key ) );
		printf( '<input type="hidden" name="operation" value="%s" />', esc_attr( $operation ) );
		wp_nonce_field( self::NONCE_ACTION );
		printf( '<button type="submit" class="button-link%2$s">%1$s</button> ', esc_html( $label ), 'delete' === $operation ? ' button-link-delete' : '' );
		echo '</form>';
	}

	/**
	 * Renders the form for the always-included selectors.
	 *
	 * @param string $force Stored selector list.
	 */
	private function render_force_form( string $force ): void {
		echo '<h2>' . esc_html__( 'Always include', 'cyrus-seo-toolkit' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="seo_wp_critical_css_manage" />';
		echo '<input type="hidden" name="operation" value="force" />';
		wp_nonce_field( self::NONCE_ACTION );
		echo '<p class="description">' . esc_html__( 'One CSS selector per line, for example .site-header or .main-navigation. Rules for these elements are always taken into the critical CSS, even when they were not visible while the page was measured — useful for menus, sliders or banners that a script shows after loading. Generate again after changing this list.', 'cyrus-seo-toolkit' ) . '</p>';
		printf( '<textarea name="force" rows="5" class="large-text code">%s</textarea>', esc_textarea( $force ) );
		submit_button( __( 'Save list', 'cyrus-seo-toolkit' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * Stores the critical CSS the browser generated for one template.
	 */
	public function handle_save_ajax(): void {
		Ajax::run(
			'critical-css:save',
			self::NONCE_ACTION,
			function (): void {
				check_ajax_referer( self::NONCE_ACTION, 'nonce' );

				if ( ! current_user_can( self::CAPABILITY ) ) {
					Ajax::error( array( 'message' => __( 'You are not allowed to do this.', 'cyrus-seo-toolkit' ) ), 403 );
				}

				$key = isset( $_POST['template'] ) ? CriticalCssStore::clean_key( sanitize_text_field( wp_unslash( (string) $_POST['template'] ) ) ) : '';
				$url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['url'] ) ) : '';
				// Raw CSS is the intended content (same trust model as the
				// Customizer's "Additional CSS"); clean_css() strips what could
				// end the style element and enforces the size limit.
				$css = isset( $_POST['css'] ) ? CriticalCssStore::clean_css( wp_unslash( (string) $_POST['css'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by CriticalCssStore::clean_css().

				if ( '' === $key || '' === $css ) {
					Ajax::error( array( 'message' => __( 'Nothing to save.', 'cyrus-seo-toolkit' ) ), 400 );
				}

				if ( '' === $url || wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
					Ajax::error( array( 'message' => __( 'The page is not part of this site.', 'cyrus-seo-toolkit' ) ), 400 );
				}

				CriticalCssStore::save( $key, $css, $url, CriticalCssStore::theme_signature(), time() );

				Ajax::success( array( 'bytes' => strlen( $css ) ) );
			}
		);
	}

	/**
	 * Switches, deletes or saves the selector list.
	 */
	public function handle_manage(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cyrus-seo-toolkit' ) );
		}

		check_admin_referer( self::NONCE_ACTION );

		$operation = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		$key       = isset( $_POST['template'] ) ? CriticalCssStore::clean_key( sanitize_text_field( wp_unslash( (string) $_POST['template'] ) ) ) : '';

		switch ( $operation ) {
			case 'enable':
			case 'disable':
				CriticalCssStore::set_enabled( $key, 'enable' === $operation );
				break;
			case 'delete':
				CriticalCssStore::delete( $key );
				break;
			case 'force':
				CriticalCssStore::save_force( CriticalCssStore::clean_force( isset( $_POST['force'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['force'] ) ) : '' ) );
				break;
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::PAGE_SLUG,
					'updated' => 1,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
