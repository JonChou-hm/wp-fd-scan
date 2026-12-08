<?php
/**
 * Administration screen shell.
 *
 * @package EMIANO_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the administration screen.
 */
class EMIANO_SEO_Admin {

	/**
	 * Settings page hook suffix.
	 *
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * Whether the screen is grouped under EMIANO.
	 *
	 * @var bool
	 */
	private $grouped_menu = false;

	/**
	 * Registers administration hooks.
	 */
	public function __construct() {
		add_action( 'show_user_profile', array( $this, 'profile_field' ) );
		add_action( 'edit_user_profile', array( $this, 'profile_field' ) );
		add_action( 'personal_options_update', array( $this, 'save_profile' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save_profile' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'emiano_admin_plugins', array( $this, 'register_admin_plugin' ) );
		add_action( 'admin_menu', array( $this, 'add_emiano_menu' ), 9 );
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_menu', array( $this, 'remove_emiano_submenu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( EMIANO_SEO_PLUGIN_FILE ), array( $this, 'settings_link' ) );
	}

	/**
	 * Register this plugin for the shared admin menu.
	 *
	 * @param mixed $plugins Registered plugins.
	 * @return array
	 */
	public function register_admin_plugin( $plugins ) {
		$plugins              = is_array( $plugins ) ? $plugins : array();
		$plugins['emiano-seo'] = true;
		return $plugins;
	}

	/** Add the shared top-level menu when multiple plugins are active. */
	public function add_emiano_menu() {
		$plugins = apply_filters( 'emiano_admin_plugins', array() );
		if ( is_array( $plugins ) && count( $plugins ) >= 2 && ! isset( $GLOBALS['admin_page_hooks']['emiano'] ) ) {
			add_menu_page( 'EMIANO', 'EMIANO', 'manage_options', 'emiano', '__return_null', 'dashicons-smiley', 81 );
		}
	}

	/**
	 * Adds the page under EMIANO or Settings.
	 */
	public function register_page() {
		$plugins            = apply_filters( 'emiano_admin_plugins', array() );
		$this->grouped_menu = is_array( $plugins ) && count( $plugins ) >= 2;
		if ( $this->grouped_menu ) {
			$this->page_hook = add_submenu_page(
				'emiano',
				__( 'EMIANO SEO', 'emiano-seo' ),
				__( 'SEO', 'emiano-seo' ),
				'manage_options',
				'emiano-seo',
				array( $this, 'render_page' )
			);
			return;
		}

		$this->page_hook = add_options_page(
			__( 'EMIANO SEO', 'emiano-seo' ),
			__( 'EMIANO SEO', 'emiano-seo' ),
			'manage_options',
			'emiano-seo',
			array( $this, 'render_page' )
		);
	}

	/** Remove the duplicate submenu created by the shared top-level menu. */
	public function remove_emiano_submenu() {
		if ( $this->grouped_menu ) {
			remove_submenu_page( 'emiano', 'emiano' );
		}
	}

	/**
	 * Loads styles and scripts on plugin settings and user profile pages.
	 *
	 * @param string $hook_suffix Current administration page hook.
	 */
	public function enqueue_styles( $hook_suffix ) {
		$is_settings_page = '' !== $this->page_hook && $this->page_hook === $hook_suffix;
		if ( ! $is_settings_page && ! in_array( $hook_suffix, array( 'profile.php', 'user-edit.php' ), true ) ) {
			return;
		}

		// Read-only navigation does not require a nonce.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $is_settings_page && ( ! isset( $_GET['screen'] ) || ( is_string( $_GET['screen'] ) && in_array( sanitize_key( wp_unslash( $_GET['screen'] ) ), array( 'general', 'social' ), true ) ) ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'emiano_seo_media', EMIANO_SEO_PLUGIN_URL . 'assets/js/media.js', array( 'media-views' ), EMIANO_SEO_VERSION, true );
		}
		// Read-only navigation does not require a nonce.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $is_settings_page && isset( $_GET['screen'] ) && is_string( $_GET['screen'] ) && 'titles' === sanitize_key( wp_unslash( $_GET['screen'] ) ) ) {
			wp_enqueue_script( 'emiano_seo_variable_editor', EMIANO_SEO_PLUGIN_URL . 'assets/js/variable-editor.js', array(), EMIANO_SEO_VERSION, true );
			wp_localize_script( 'emiano_seo_variable_editor', 'emianoSeoVariables', EMIANO_SEO_Settings::variables() );
		}
		wp_enqueue_script( 'emiano_seo_admin', EMIANO_SEO_PLUGIN_URL . 'assets/js/admin.js', array(), EMIANO_SEO_VERSION, true );
		wp_enqueue_style( 'emiano_seo_admin', EMIANO_SEO_PLUGIN_URL . 'assets/css/admin.css', array(), EMIANO_SEO_VERSION );
	}

	/**
	 * Adds a settings link to the plugin row.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function settings_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=emiano-seo' ) ) . '">' . esc_html__( 'Settings', 'emiano-seo' ) . '</a>' );
		return $links;
	}

	/**
	 * Renders the navigation and the selected heading.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screens = array(
			'general'     => __( 'General', 'emiano-seo' ),
			'titles'      => __( 'Titles & Descriptions', 'emiano-seo' ),
			'social'      => __( 'Social', 'emiano-seo' ),
			'sitemap'     => __( 'Sitemap', 'emiano-seo' ),
			'schema'      => __( 'Structured Data', 'emiano-seo' ),
			'breadcrumbs' => __( 'Breadcrumbs', 'emiano-seo' ),
			'robots'      => __( 'Indexing', 'emiano-seo' ),
		);

		// Read-only navigation does not require a nonce.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$screen = isset( $_GET['screen'] ) && is_string( $_GET['screen'] ) ? sanitize_key( wp_unslash( $_GET['screen'] ) ) : 'general';
		if ( ! isset( $screens[ $screen ] ) ) {
			$screen = 'general';
		}
		?>
		<div class="wrap emiano-seo-wrap">
			<div class="emiano-seo-hero">
				<svg class="emiano-seo-wave" aria-hidden="true" focusable="false" viewBox="0 0 560 44" preserveAspectRatio="none"><path d="M0 26C90 8 190 44 300 24S480 8 560 22V44H0Z"/><path d="M0 34C100 20 200 48 320 32S490 20 560 30V44H0Z"/></svg>
				<span class="emiano-seo-hero-spark" aria-hidden="true"><svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M12 2l2 7 7 2-7 2-2 7-2-7-7-2 7-2z"/></svg></span>
				<h1>
					<span class="emiano-seo-wordmark"><?php esc_html_e( 'EMIANO', 'emiano-seo' ); ?></span>
					<span class="emiano-seo-title"><?php esc_html_e( 'SEO', 'emiano-seo' ); ?></span>
				</h1>
				<p class="emiano-seo-hero-description"><?php esc_html_e( 'Configure titles, social sharing, sitemaps, structured data, breadcrumbs, and indexing.', 'emiano-seo' ); ?></p>
			</div>
			<hr class="wp-header-end">
			<?php
			if ( $this->grouped_menu ) {
				settings_errors();
			}
			?>
			<div class="emiano-seo-nav-surface">
				<nav class="emiano-seo-nav">
					<?php foreach ( $screens as $key => $label ) : ?>
						<a class="emiano-seo-nav-link" href="<?php echo esc_url( add_query_arg( array( 'page' => 'emiano-seo', 'screen' => $key ), admin_url( 'admin.php' ) ) ); ?>"<?php if ( $screen === $key ) : ?> aria-current="page"<?php endif; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>
			</div>
			<?php
			$this->render_form( $screen );
			?>
		</div>
		<?php
	}
	/**
	 * Display theme overlap guidance for the current settings screen.
	 *
	 * @param string $screen Settings screen.
	 */
	private function theme_overlap_notice( $screen ) {
		if ( ! in_array( $screen, array( 'general', 'breadcrumbs' ), true ) ) {
			return;
		}
		$themes = array( 'cocoon-master' => 'Cocoon', 'cocoon' => 'Cocoon', 'swell' => 'SWELL', 'lightning' => 'Lightning' );
		$template = get_template();
		if ( ! isset( $themes[ $template ] ) ) {
			return;
		}
		if ( 'breadcrumbs' === $screen ) {
			/* translators: %s: Theme name. */
			$message = sprintf( __( "Your theme (%s) also displays breadcrumbs. If you add the EMIANO Breadcrumbs block, both will appear, so turn off the theme's breadcrumbs if needed.", 'emiano-seo' ), $themes[ $template ] );
		} elseif ( 'Cocoon' === $themes[ $template ] ) {
			/* translators: %s: Theme name. */
			$message = sprintf( __( 'Your theme (%s) also outputs meta description, Open Graph, X card, canonical, and JSON-LD tags. Turn these off in the theme settings, or turn off the matching items under Output below.', 'emiano-seo' ), $themes[ $template ] );
		} elseif ( 'swell' === $template ) {
			/* translators: %s: Theme name. */
			$message = sprintf( __( 'Your theme (%s) also outputs JSON-LD structured data. Turn it off in the theme settings, or turn off Structured data under Output below.', 'emiano-seo' ), $themes[ $template ] );
		} else {
			return;
		}
		echo '<div class="notice notice-info inline"><p>' . esc_html( $message ) . '</p></div>';
	}

	/** Register the shared Settings API option. */
	public function register_settings() {
		register_setting( 'emiano_seo', 'emiano_seo_settings', array( 'type' => 'array', 'sanitize_callback' => array( $this, 'sanitize_settings' ) ) );
	}

	/**
	 * Sanitize an HTTP or HTTPS URL with a host.
	 *
	 * @param mixed $value Submitted URL.
	 * @return string Sanitized URL, or an empty string.
	 */
	private function sanitize_http_url( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$url = trim( $value );
		$parts = wp_parse_url( $url );
		return preg_match( '#^https?://#', $url ) && ! empty( $parts['host'] ) ? esc_url_raw( $url ) : '';
	}

	/** Merge only the submitted screen's fields.
	 * @param array $input Submitted settings.
	 */
	public function sanitize_settings( $input ) {
		$saved = get_option( 'emiano_seo_settings', array() );
		$saved = is_array( $saved ) ? $saved : array();
		if ( ! is_array( $input ) || ! current_user_can( 'manage_options' ) ) {
			return $saved;
		}
		if ( isset( $input['screen'] ) && 'general' === $input['screen'] ) {
			foreach ( array( 'output_description', 'output_social', 'output_canonical', 'output_schema' ) as $field ) {
				$saved[ $field ] = ! empty( $input[ $field ] );
			}
			foreach ( array( 'org_type' => array( 'Organization', 'Corporation', 'NewsMediaOrganization', 'Person' ), 'parent_type' => array( 'Organization', 'Corporation' ) ) as $field => $choices ) {
				if ( isset( $input[ $field ] ) && in_array( $input[ $field ], $choices, true ) ) {
					$saved[ $field ] = $input[ $field ];
				}
			}
			foreach ( array( 'org_name', 'parent_name' ) as $field ) {
				if ( isset( $input[ $field ] ) && is_string( $input[ $field ] ) ) {
					$saved[ $field ] = sanitize_text_field( $input[ $field ] );
				}
			}
			$saved['parent_url'] = $this->sanitize_http_url( isset( $input['parent_url'] ) ? $input['parent_url'] : '' );
			$countries = EMIANO_SEO_Settings::countries();
			foreach ( array( 'org_', 'parent_' ) as $prefix ) {
				foreach ( array( 'alternate_name', 'legal_name' ) as $field ) {
					$key = $prefix . $field;
					if ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) ) {
						$saved[ $key ] = sanitize_text_field( $input[ $key ] );
					}
				}
				$key = $prefix . 'logo';
				if ( isset( $input[ $key ] ) ) {
					$saved[ $key ] = EMIANO_SEO_Settings::image_id( $input[ $key ] );
				}
				$key = $prefix . 'logo_url';
				$saved[ $key ] = $this->sanitize_http_url( isset( $input[ $key ] ) ? $input[ $key ] : '' );
				$key = $prefix . 'same_as';
				if ( isset( $input[ $key ] ) && ( is_string( $input[ $key ] ) || is_array( $input[ $key ] ) ) ) {
					$urls = array();
					$lines = is_array( $input[ $key ] ) ? $input[ $key ] : preg_split( '/\r\n|\r|\n/', $input[ $key ] );
					foreach ( $lines as $line ) {
						if ( ! is_string( $line ) ) {
							continue;
						}
						$url = $this->sanitize_http_url( $line );
						if ( '' !== $url ) {
							$urls[] = $url;
						}
					}
					$saved[ $key ] = array_values( array_unique( $urls ) );
				}
				$key = $prefix . 'address';
				if ( isset( $input[ $key ] ) && is_array( $input[ $key ] ) ) {
					foreach ( array( 'street', 'locality', 'region', 'postal', 'country' ) as $field ) {
						if ( ! isset( $input[ $key ][ $field ] ) || ! is_string( $input[ $key ][ $field ] ) ) {
							continue;
						}
						$value = $input[ $key ][ $field ];
						if ( 'country' === $field ) {
							if ( '' !== $value && ! isset( $countries[ $value ] ) ) {
								continue;
							}
						} else {
							$value = sanitize_text_field( $value );
						}
						$saved[ $key ][ $field ] = $value;
					}
				}
			}

			$choices = array( '｜', '|', '-', '–', '·', '»' );
			if ( isset( $input['separator'] ) && is_string( $input['separator'] ) ) {
				if ( in_array( $input['separator'], $choices, true ) ) {
					$saved['separator'] = sanitize_text_field( $input['separator'] );
				} elseif ( 'custom' === $input['separator'] && isset( $input['custom_separator'] ) && is_string( $input['custom_separator'] ) ) {
					$saved['separator'] = sanitize_text_field( $input['custom_separator'] );
					$saved['separator'] = implode( '', array_slice( preg_split( '//u', $saved['separator'], -1, PREG_SPLIT_NO_EMPTY ), 0, 20 ) );
				}
			}
			static $length_error_added = false;
			$previous = EMIANO_SEO_Settings::get();
			foreach ( array( 'title_length', 'description_length' ) as $field ) {
				$pair = array();
				$valid = true;
				foreach ( array( $field . '_min', $field ) as $key ) {
					$value = array_key_exists( $key, $input ) ? $input[ $key ] : $previous[ $key ];
					$pair[ $key ] = false;
					if ( '' === $value ) {
						$pair[ $key ] = '';
					} elseif ( is_int( $value ) || ( is_string( $value ) && preg_match( '/^[0-9]+$/D', $value ) ) ) {
						$pair[ $key ] = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => 999 ) ) );
					}
					if ( false === $pair[ $key ] ) {
						$valid = false;
					}
				}
				if ( ! $valid || ( '' !== $pair[ $field . '_min' ] && '' !== $pair[ $field ] && $pair[ $field . '_min' ] > $pair[ $field ] ) ) {
					if ( ! $length_error_added ) {
						add_settings_error( 'emiano_seo_settings', 'emiano_seo_length_range', __( 'The minimum length cannot be greater than the maximum length, or a value is invalid. The previous values were kept.', 'emiano-seo' ) );
						$length_error_added = true;
					}
					continue;
				}
				$saved = array_merge( $saved, $pair );
			}
		} elseif ( isset( $input['screen'], $input['templates'] ) && 'titles' === $input['screen'] && is_array( $input['templates'] ) ) {
			foreach ( EMIANO_SEO_Settings::types() as $type => $label ) {
				foreach ( array( 'title', 'description' ) as $field ) {
					if ( isset( $input['templates'][ $type ][ $field ] ) && is_string( $input['templates'][ $type ][ $field ] ) ) {
						$saved['templates'][ $type ][ $field ] = EMIANO_SEO_Settings::sanitize_template( $input['templates'][ $type ][ $field ] );
					}
				}
			}
		}
		if ( isset( $input['screen'] ) && 'social' === $input['screen'] ) {
			foreach ( array( 'x_card' => array( 'summary_large_image', 'summary' ), 'image_fallback' => array( 'default', 'first_image' ) ) as $field => $choices ) {
				if ( isset( $input[ $field ] ) && in_array( $input[ $field ], $choices, true ) ) {
					$saved[ $field ] = $input[ $field ];
				}
			}
			if ( isset( $input['x_site'] ) ) {
				$account = EMIANO_SEO_Settings::x_account( $input['x_site'] );
				if ( null !== $account ) {
					$saved['x_site'] = $account;
				}
			}
			if ( isset( $input['default_image'] ) ) {
				$saved['default_image'] = EMIANO_SEO_Settings::image_id( $input['default_image'] );
			}
		}
		if ( isset( $input['screen'] ) && 'sitemap' === $input['screen'] ) {
			foreach ( array( 'post_types', 'taxonomies' ) as $group ) {
				$key = 'sitemap_' . $group;
				$values = isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? array_filter( $input[ $key ], 'is_string' ) : array();
				$saved[ $key ] = array_values( array_intersect( array_keys( EMIANO_SEO_Sitemap::choices( $group ) ), $values ) );
			}
			$saved['sitemap_users'] = isset( $input['sitemap_users'] ) && '1' === $input['sitemap_users'];
			if ( isset( $input['sitemap_lastmod'] ) && in_array( $input['sitemap_lastmod'], array( 'modified', 'custom_field' ), true ) ) {
				$saved['sitemap_lastmod'] = $input['sitemap_lastmod'];
			}
			if ( isset( $input['sitemap_lastmod_field'] ) && is_string( $input['sitemap_lastmod_field'] ) ) {
				$saved['sitemap_lastmod_field'] = sanitize_text_field( $input['sitemap_lastmod_field'] );
			}
		}
		if ( isset( $input['screen'], $input['schema_article_types'] ) && 'schema' === $input['screen'] && is_array( $input['schema_article_types'] ) ) {
			foreach ( EMIANO_SEO_Settings::article_post_types() as $type => $object ) {
				if ( isset( $input['schema_article_types'][ $type ] ) && is_string( $input['schema_article_types'][ $type ] ) && isset( EMIANO_SEO_Settings::article_types()[ $input['schema_article_types'][ $type ] ] ) ) {
					$saved['schema_article_types'][ $type ] = sanitize_text_field( $input['schema_article_types'][ $type ] );
				}
			}
		}

		if ( isset( $input['screen'], $input['schema_article_authors'] ) && 'schema' === $input['screen'] && is_array( $input['schema_article_authors'] ) ) {
			foreach ( EMIANO_SEO_Settings::article_post_types() as $type => $object ) {
				if ( isset( $input['schema_article_authors'][ $type ] ) && in_array( $input['schema_article_authors'][ $type ], ( class_exists( 'EMIANO_SEO_Authors' ) ? array( 'author', 'publisher', 'select' ) : array( 'author', 'publisher' ) ), true ) ) {
					$saved['schema_article_authors'][ $type ] = $input['schema_article_authors'][ $type ];
				}
			}
		}

		if ( isset( $input['screen'] ) && 'breadcrumbs' === $input['screen'] ) {
			foreach ( array( 'breadcrumb_home', 'breadcrumb_separator' ) as $field ) {
				if ( isset( $input[ $field ] ) && is_string( $input[ $field ] ) ) {
					$saved[ $field ] = sanitize_text_field( $input[ $field ] );
				}
			}
			$saved['breadcrumb_author_page'] = EMIANO_SEO_Breadcrumbs::page_id( isset( $input['breadcrumb_author_page'] ) ? $input['breadcrumb_author_page'] : 0 );
		}
		if ( isset( $input['screen'] ) && 'schema' === $input['screen'] ) {
			$saved['schema_breadcrumb'] = isset( $input['schema_breadcrumb'] ) && '1' === $input['schema_breadcrumb'];
		}

		if ( isset( $input['screen'] ) && 'robots' === $input['screen'] ) {
			$types = EMIANO_SEO_Settings::types();
			unset( $types['home'] );
			$values = isset( $input['robots_noindex'] ) && is_array( $input['robots_noindex'] ) ? array_filter( $input['robots_noindex'], 'is_string' ) : array();
			$saved['robots_noindex'] = array_values( array_intersect( array_map( 'strval', array_keys( $types ) ), $values ) );
			$saved['robots_paged_noindex'] = isset( $input['robots_paged_noindex'] ) && '1' === $input['robots_paged_noindex'];
		}

		return $saved;
	}

	/**
	 * Open a settings card and its labelled control group.
	 *
	 * @param string $key   Section identifier and icon key.
	 * @param string $title Translated section title.
	 * @param string $class Optional card class.
	 */
	private function section_start( $key, $title, $class = '' ) {
		$id = 'emiano-seo-section-' . $key;
		?>
		<section class="emiano-seo-card<?php echo $class ? ' ' . esc_attr( $class ) : ''; ?>" aria-labelledby="<?php echo esc_attr( $id ); ?>">
			<h2 class="emiano-seo-section-title" id="<?php echo esc_attr( $id ); ?>"><?php $this->section_icon( $key ); ?><?php echo esc_html( $title ); ?></h2>
			<div class="emiano-seo-section-content" role="group" aria-labelledby="<?php echo esc_attr( $id ); ?>">
		<?php
	}

	/**
	 * Render a decorative section icon from fixed SVG paths.
	 *
	 * @param string $key Icon key.
	 */
	private function section_icon( $key ) {
		$paths = array(
			'separator'              => 'M9 4v16M15 4v16',
			'length-guideline'       => 'M4 8V4h16v4M12 4v16M8 20h8',
			'output'                 => 'M12 3v12m-4-4 4 4 4-4M4 16v5h16v-5',
			'publisher'              => 'M4 21V3h12v18M16 9h4v12M8 7h4M8 11h4M8 15h4M2 21h20',
			'display'                => 'M3 5h18v12H3zM8 21h8M12 17v4',
			'author-page-hierarchy'  => 'M12 3v6M5 15V9h14v6M3 15h4v6H3zM17 15h4v6h-4zM10 3h4',
			'article-type'           => 'M5 3h10l4 4v14H5zM14 3v5h5M8 12h8M8 16h6',
			'breadcrumbs'            => 'M3 12h18m-5-5 5 5-5 5M7 8l4 4-4 4',
			'noindex'                => 'M3 12s3-7 9-7 9 7 9 7-3 7-9 7-9-7-9-7M3 3l18 18',
			'sitemap-url'            => 'M10 13a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-2 2M14 11a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l2-2',
			'post_types'             => 'M4 3h12v14H4zM8 17v4h12V7h-4M7 7h6M7 11h6',
			'taxonomies'             => 'M3 3h8l10 10-8 8L3 11zM7 7h.01',
			'author-archives'        => 'M8 9a4 4 0 1 0 8 0 4 4 0 0 0-8 0M4 21v-2a8 6 0 0 1 16 0v2',
			'lastmod'                => 'M4 5h16v16H4zM8 3v4M16 3v4M4 10h16M8 14h3M8 17h6',
			'image_fallback'         => 'M3 4h18v16H3zM3 16l5-5 4 4 3-3 6 6M16 8h.01',
			'x_card'                 => 'M4 4l16 16M20 4 4 20',
			'variables'              => 'M8 4H6v6l-3 2 3 2v6h2M16 4h2v6l3 2-3 2v6h-2',
			'templates'              => 'M3 3h18v18H3zM3 9h18M9 9v12',
		);
		?>
		<span class="emiano-seo-section-icon" aria-hidden="true"><svg focusable="false" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="<?php echo esc_attr( $paths[ $key ] ); ?>" /></svg></span>
		<?php
	}

	/** Render the selected settings form.
	 * @param string $screen Selected screen.
	 */
	private function render_form( $screen ) {
		if ( ! in_array( $screen, array( 'general', 'titles', 'social', 'sitemap', 'schema', 'breadcrumbs', 'robots' ), true ) ) {
			return;
		}
		$settings = EMIANO_SEO_Settings::get();
		?>
		<form action="options.php" method="post">
			<?php settings_fields( 'emiano_seo' ); ?>
			<input type="hidden" name="emiano_seo_settings[screen]" value="<?php echo esc_attr( $screen ); ?>">
			<?php if ( 'general' === $screen ) : ?>
				<?php $this->section_start( 'separator', __( 'Separator', 'emiano-seo' ) ); ?>
				<?php
				$choices   = array( '｜', '|', '-', '–', '·', '»' );
				$is_custom = ! in_array( $settings['separator'], $choices, true );
				?>
				<select aria-labelledby="emiano-seo-section-separator" id="emiano-seo-separator" name="emiano_seo_settings[separator]">
					<?php foreach ( $choices as $separator ) : ?>
						<option value="<?php echo esc_attr( $separator ); ?>" <?php selected( $settings['separator'], $separator ); ?>><?php echo esc_html( $separator ); ?></option>
					<?php endforeach; ?>
					<option value="custom" <?php selected( $is_custom ); ?>><?php esc_html_e( 'Custom', 'emiano-seo' ); ?></option>
				</select>
				<input type="text" id="emiano-seo-custom-separator" name="emiano_seo_settings[custom_separator]" maxlength="20" value="<?php echo esc_attr( $is_custom ? $settings['separator'] : '' ); ?>" aria-label="<?php esc_attr_e( 'Custom separator', 'emiano-seo' ); ?>"<?php if ( ! $is_custom ) : ?> hidden<?php endif; ?>>
				</div></section>
				<?php $this->section_start( 'length-guideline', __( 'Length guideline', 'emiano-seo' ) ); ?>
				<?php foreach ( array( 'title_length' => __( 'Title', 'emiano-seo' ), 'description_length' => __( 'Description', 'emiano-seo' ) ) as $field => $label ) : ?>
					<div class="emiano-seo-length-row">
						<span class="emiano-seo-length-label"><?php echo esc_html( $label ); ?></span>
						<?php foreach ( array( $field . '_min' => __( 'Minimum', 'emiano-seo' ), $field => __( 'Maximum', 'emiano-seo' ) ) as $key => $bound ) : ?>
							<label for="emiano-seo-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $bound ); ?> <input type="number" min="1" max="999" step="1" id="emiano-seo-<?php echo esc_attr( $key ); ?>" name="emiano_seo_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>"></label>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'Leave a field empty to skip that check.', 'emiano-seo' ); ?></p>
				</div></section>
				<?php $this->section_start( 'output', __( 'Output', 'emiano-seo' ) ); ?>
				<?php $this->theme_overlap_notice( 'general' ); ?>
				<p class="description"><?php esc_html_e( 'Turn off anything your theme already outputs to avoid duplicate tags.', 'emiano-seo' ); ?></p>
				<?php foreach ( array( 'output_description' => __( 'Meta description', 'emiano-seo' ), 'output_social' => __( 'Social tags (Open Graph and X)', 'emiano-seo' ), 'output_canonical' => __( 'Canonical URL', 'emiano-seo' ), 'output_schema' => __( 'Structured data (JSON-LD)', 'emiano-seo' ) ) as $field => $label ) : ?>
					<p><label for="emiano-seo-<?php echo esc_attr( $field ); ?>"><input type="checkbox" id="emiano-seo-<?php echo esc_attr( $field ); ?>" name="emiano_seo_settings[<?php echo esc_attr( $field ); ?>]" value="1" <?php checked( $settings[ $field ] ); ?>> <?php echo esc_html( $label ); ?></label></p>
				<?php endforeach; ?>
				</div></section>
			<?php $this->organization_form( $settings ); ?>
			<?php elseif ( 'breadcrumbs' === $screen ) : ?>
				<?php $this->breadcrumbs_form( $settings ); ?>
			<?php elseif ( 'schema' === $screen ) : ?>
				<?php $this->schema_form(); ?>
			<?php elseif ( 'social' === $screen ) : ?>
				<?php $this->social_form( $settings ); ?>
			<?php elseif ( 'robots' === $screen ) : ?>
				<?php $this->robots_form( $settings ); ?>
			<?php elseif ( 'sitemap' === $screen ) : ?>
				<?php $this->sitemap_form( $settings ); ?>
			<?php else : ?>
				<?php $this->section_start( 'templates', __( 'Templates by page type', 'emiano-seo' ) ); ?>
				<?php foreach ( EMIANO_SEO_Settings::types() as $type => $label ) : ?>
					<details class="emiano-seo-fieldset emiano-seo-title-template"<?php if ( 'home' === $type ) : ?> open<?php endif; ?>><summary><?php echo esc_html( $label ); ?></summary>
						<table class="form-table" role="presentation">
							<?php foreach ( array( 'title' => __( 'Title', 'emiano-seo' ), 'description' => __( 'Description', 'emiano-seo' ) ) as $field => $field_label ) : ?>
								<tr>
									<th scope="row"><label for="emiano-seo-<?php echo esc_attr( $type . '-' . $field ); ?>"><?php echo esc_html( $field_label ); ?></label></th>
									<td><input type="text" class="large-text emiano-seo-variable-input" id="emiano-seo-<?php echo esc_attr( $type . '-' . $field ); ?>" name="emiano_seo_settings[templates][<?php echo esc_attr( $type ); ?>][<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( EMIANO_SEO_Settings::template( $type, $field ) ); ?>"></td>
								</tr>
							<?php endforeach; ?>
						</table>
					</details>
				<?php endforeach; ?>
					<div class="emiano-seo-variable-reference">
						<h3 id="emiano-seo-section-variables"><?php esc_html_e( 'Available variables', 'emiano-seo' ); ?></h3>
						<dl class="emiano-seo-variables">
						<?php foreach ( EMIANO_SEO_Settings::variables() as $variable => $description ) : ?>
							<dt><code><?php echo esc_html( $variable ); ?></code></dt><dd><?php echo esc_html( $description ); ?></dd>
						<?php endforeach; ?>
						</dl>
					</div>
				</div></section>
			<?php endif; ?>
			<?php submit_button(); ?>
		</form>
		<?php
	}
	/** Render publisher settings.
	 * @param array $settings Saved settings.
	 */
	private function organization_form( $settings ) {
		?>
		<?php $this->section_start( 'publisher', __( 'Publisher', 'emiano-seo' ) ); ?>
		<?php $this->organization_fields( $settings, 'org_' ); ?>
		<details class="emiano-seo-fieldset emiano-seo-parent-organization"><summary><?php esc_html_e( 'Parent organization', 'emiano-seo' ); ?></summary>
		<?php $this->organization_fields( $settings, 'parent_' ); ?>
		</details></div></section>
		<?php
	}

	/** Render shared organization fields.
	 * @param array  $settings Saved settings.
	 * @param string $prefix   Settings key prefix.
	 */
	private function organization_fields( $settings, $prefix ) {
		$is_publisher = 'org_' === $prefix;
		$is_person = $is_publisher && 'Person' === $settings['org_type'];
		$types = array( 'Organization' => __( 'Organization', 'emiano-seo' ), 'Corporation' => __( 'Corporation', 'emiano-seo' ) );
		if ( $is_publisher ) {
			$types += array( 'NewsMediaOrganization' => __( 'NewsMediaOrganization', 'emiano-seo' ), 'Person' => __( 'Person', 'emiano-seo' ) );
		}
		echo '<div class="emiano-seo-options-row">';
		foreach ( $types as $value => $label ) :
			?>
			<label class="emiano-seo-separator"><input type="radio" id="emiano-seo-field-<?php echo esc_attr( $prefix . 'type-' . $value ); ?>" name="emiano_seo_settings[<?php echo esc_attr( $prefix ); ?>type]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings[ $prefix . 'type' ], $value ); ?>> <?php echo esc_html( $label ); ?></label>
			<?php
		endforeach;
		echo '</div>';
		$fields = array( 'name' => __( 'Name', 'emiano-seo' ) );
		if ( ! $is_publisher ) {
			$fields['url'] = __( 'URL', 'emiano-seo' );
		}
		$fields += array( 'alternate_name' => __( 'Alternate name', 'emiano-seo' ), 'legal_name' => __( 'Legal name', 'emiano-seo' ) );
		foreach ( $fields as $field => $label ) :
			$key = $prefix . $field;
			?>
			<p<?php if ( $is_publisher && 'legal_name' === $field ) : ?> class="emiano-seo-org-only"<?php if ( $is_person ) : ?> hidden<?php endif; ?><?php endif; ?>><label for="emiano-seo-field-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label><br><input type="text"<?php if ( 'url' === $field ) : ?> inputmode="url" aria-describedby="emiano-seo-field-parent_url-warning"<?php endif; ?> class="regular-text" id="emiano-seo-field-<?php echo esc_attr( $key ); ?>" name="emiano_seo_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>"></p>
			<?php if ( 'url' === $field ) : ?>
				<p class="description emiano-seo-profile-urls-warning" id="emiano-seo-field-parent_url-warning" aria-live="polite" hidden><?php esc_html_e( 'This is not a valid URL. It will be removed when you save.', 'emiano-seo' ); ?></p>
			<?php endif; ?>
			<?php if ( $is_publisher && 'name' === $field ) : ?>
				<p class="description"><?php esc_html_e( 'Leave empty to use the site name.', 'emiano-seo' ); ?></p>
			<?php endif; ?>
		<?php endforeach; ?>
		<p><?php esc_html_e( 'Logo', 'emiano-seo' ); ?></p>
		<?php EMIANO_SEO_Settings::image_field( 'emiano_seo_settings[' . $prefix . 'logo]', $settings[ $prefix . 'logo' ], $is_publisher ? __( 'The logo and parent organization are not used for Person.', 'emiano-seo' ) : '', array( 'name' => 'emiano_seo_settings[' . $prefix . 'logo_url]', 'id' => 'emiano-seo-field-' . $prefix . 'logo_url', 'value' => $settings[ $prefix . 'logo_url' ] ) ); ?>
		<p><label for="emiano-seo-field-<?php echo esc_attr( $prefix ); ?>same_as"><?php esc_html_e( 'Profile URLs', 'emiano-seo' ); ?></label><br><textarea class="large-text" rows="3" id="emiano-seo-field-<?php echo esc_attr( $prefix ); ?>same_as" name="emiano_seo_settings[<?php echo esc_attr( $prefix ); ?>same_as]" aria-describedby="emiano-seo-field-<?php echo esc_attr( $prefix ); ?>same_as-warning"><?php echo esc_textarea( implode( "\n", $settings[ $prefix . 'same_as' ] ) ); ?></textarea></p>
		<p class="description"><?php esc_html_e( 'One URL per line, such as your Instagram or TikTok profile.', 'emiano-seo' ); ?></p>
		<p class="description emiano-seo-profile-urls-warning" id="emiano-seo-field-<?php echo esc_attr( $prefix ); ?>same_as-warning" aria-live="polite" hidden><?php esc_html_e( 'Some lines are not valid URLs. They will be removed when you save.', 'emiano-seo' ); ?></p>
		<details class="emiano-seo-fieldset emiano-seo-address<?php echo $is_publisher ? ' emiano-seo-org-only' : ''; ?>"<?php if ( $is_person ) : ?> hidden<?php endif; ?>><summary><?php esc_html_e( 'Address', 'emiano-seo' ); ?></summary>
		<?php foreach ( array( 'street' => __( 'Street address', 'emiano-seo' ), 'locality' => __( 'City', 'emiano-seo' ), 'region' => __( 'Region', 'emiano-seo' ), 'postal' => __( 'Postal code', 'emiano-seo' ), 'country' => __( 'Country', 'emiano-seo' ) ) as $field => $label ) : ?>
			<p><label for="emiano-seo-field-<?php echo esc_attr( $prefix . 'address-' . $field ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<?php if ( 'country' === $field ) : ?>
				<select class="regular-text" id="emiano-seo-field-<?php echo esc_attr( $prefix . 'address-' . $field ); ?>" name="emiano_seo_settings[<?php echo esc_attr( $prefix ); ?>address][<?php echo esc_attr( $field ); ?>]">
					<option value=""><?php esc_html_e( 'Select a country', 'emiano-seo' ); ?></option>
					<?php foreach ( EMIANO_SEO_Settings::countries() as $code => $country ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $settings[ $prefix . 'address' ][ $field ] ?? '', $code ); ?>><?php echo esc_html( $country . ' (' . $code . ')' ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php else : ?>
				<input type="text" class="regular-text" id="emiano-seo-field-<?php echo esc_attr( $prefix . 'address-' . $field ); ?>" name="emiano_seo_settings[<?php echo esc_attr( $prefix ); ?>address][<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( $settings[ $prefix . 'address' ][ $field ] ?? '' ); ?>">
			<?php endif; ?>
			</p>
		<?php endforeach; ?>
		</details>
		<?php
	}

	/** Render breadcrumb settings.
	 * @param array $settings Saved settings.
	 */
	private function breadcrumbs_form( $settings ) {
		?>
		<?php $this->section_start( 'display', __( 'Display', 'emiano-seo' ) ); ?>
		<p class="description"><?php esc_html_e( 'To show breadcrumbs, add the EMIANO Breadcrumbs block to a template in the Site Editor, or call emiano_seo_breadcrumbs() in your theme.', 'emiano-seo' ); ?></p>
		<?php $this->theme_overlap_notice( 'breadcrumbs' ); ?>
		<?php
		foreach ( array( 'breadcrumb_home' => __( 'Home label', 'emiano-seo' ), 'breadcrumb_separator' => __( 'Separator', 'emiano-seo' ) ) as $field => $label ) {
			?>
			<p><label for="emiano-seo-field-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<input type="text" id="emiano-seo-field-<?php echo esc_attr( $field ); ?>" name="emiano_seo_settings[<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( $settings[ $field ] ); ?>"<?php if ( 'breadcrumb_home' === $field ) : ?> placeholder="<?php echo esc_attr( __( 'Home', 'emiano-seo' ) ); ?>"<?php endif; ?>></p>
			<?php
		}
		?>
		</div></section>
		<?php $this->section_start( 'author-page-hierarchy', __( 'Author page hierarchy', 'emiano-seo' ) ); ?>
		<p><label for="emiano-seo-field-breadcrumb-author-page"><?php esc_html_e( 'Author listing page', 'emiano-seo' ); ?></label><br>
		<?php
		$dropdown = wp_dropdown_pages( array( 'name' => 'emiano_seo_settings[breadcrumb_author_page]', 'id' => 'emiano-seo-field-breadcrumb-author-page', 'selected' => absint( EMIANO_SEO_Breadcrumbs::page_id( $settings['breadcrumb_author_page'] ) ), 'show_option_none' => esc_html__( 'None', 'emiano-seo' ), 'option_none_value' => '0', 'post_status' => 'publish', 'echo' => 0 ) );
		echo wp_kses(
			$dropdown,
			array(
				'select' => array( 'name' => true, 'id' => true, 'class' => true ),
				'option' => array( 'value' => true, 'class' => true, 'selected' => true ),
			)
		);
		?>
		</p>
		<p class="description"><?php esc_html_e( 'The parent page shown in author page breadcrumbs. Example: Home › Authors › Author name', 'emiano-seo' ); ?></p>
		</div></section>
		<?php
	}

	/** Render article settings for each public post type. */
	private function schema_form() {
		$settings = EMIANO_SEO_Settings::get();
		?>
		<?php $this->section_start( 'article-type', __( 'Article type', 'emiano-seo' ) ); ?>
		<p class="description"><?php esc_html_e( 'Choose the structured data type for each post type. Individual posts can override this.', 'emiano-seo' ); ?></p>
		<p class="description"><?php esc_html_e( 'Structured data is output only when Type is not None.', 'emiano-seo' ); ?></p>
		<?php
		foreach ( EMIANO_SEO_Settings::article_post_types() as $type => $object ) {
			?>
			<div class="emiano-seo-article-row">
			<strong><?php echo esc_html( $object->labels->name ); ?></strong>
			<label for="emiano-seo-field-article-<?php echo esc_attr( $type ); ?>"><?php esc_html_e( 'Type', 'emiano-seo' ); ?><br>
			<select id="emiano-seo-field-article-<?php echo esc_attr( $type ); ?>" name="emiano_seo_settings[schema_article_types][<?php echo esc_attr( $type ); ?>]">
			<?php foreach ( EMIANO_SEO_Settings::article_types() as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( EMIANO_SEO_Settings::article_type( $type ), $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
			</select></label>
			<label for="emiano-seo-field-article-author-<?php echo esc_attr( $type ); ?>"><?php esc_html_e( 'Author', 'emiano-seo' ); ?><br>
			<select id="emiano-seo-field-article-author-<?php echo esc_attr( $type ); ?>" name="emiano_seo_settings[schema_article_authors][<?php echo esc_attr( $type ); ?>]">
				<option value="author" <?php selected( EMIANO_SEO_Settings::article_author( $type ), 'author' ); ?>><?php esc_html_e( 'Post author', 'emiano-seo' ); ?></option>
				<option value="publisher" <?php selected( EMIANO_SEO_Settings::article_author( $type ), 'publisher' ); ?>><?php esc_html_e( 'Publisher', 'emiano-seo' ); ?></option>
				<?php if ( class_exists( 'EMIANO_SEO_Authors' ) ) : ?>
				<option value="select" <?php selected( EMIANO_SEO_Settings::article_author( $type ), 'select' ); ?>><?php esc_html_e( 'Select per post', 'emiano-seo' ); ?></option>
				<?php endif; ?>
			</select></label>
			</div>
			<?php
		}
		?>
		</div></section>
		<?php $this->section_start( 'breadcrumbs', __( 'Breadcrumbs', 'emiano-seo' ) ); ?>
		<p><label for="emiano-seo-field-schema-breadcrumb"><input type="checkbox" id="emiano-seo-field-schema-breadcrumb" name="emiano_seo_settings[schema_breadcrumb]" value="1" <?php checked( $settings['schema_breadcrumb'] ); ?>> <?php esc_html_e( 'Output breadcrumb structured data (BreadcrumbList)', 'emiano-seo' ); ?></label></p>
		</div></section>
		<?php
	}

	/** Render search engine directives.
	 * @param array $settings Saved settings.
	 */
	private function robots_form( $settings ) {
		$this->section_start( 'noindex', __( 'Hide from search results (noindex)', 'emiano-seo' ) );
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			?>
			<p class="description"><?php esc_html_e( 'Search engine indexing is discouraged in Reading Settings. WordPress sets all pages to noindex, so these settings have no effect.', 'emiano-seo' ); ?></p>
			<?php
		}
		?>
		<p class="description"><?php esc_html_e( 'Checked page types are also removed from the sitemap.', 'emiano-seo' ); ?></p>
		<?php
		foreach ( EMIANO_SEO_Settings::types() as $type => $label ) {
			if ( 'home' === $type ) {
				continue;
			}
			?>
			<p><label for="emiano-seo-field-robots-<?php echo esc_attr( $type ); ?>"><input type="checkbox" id="emiano-seo-field-robots-<?php echo esc_attr( $type ); ?>" name="emiano_seo_settings[robots_noindex][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( (string) $type, array_map( 'strval', $settings['robots_noindex'] ), true ) ); ?>> <?php echo esc_html( $label ); ?></label></p>
			<?php
		}
		?>
		<p><label for="emiano-seo-field-robots-paged-noindex"><input type="checkbox" id="emiano-seo-field-robots-paged-noindex" name="emiano_seo_settings[robots_paged_noindex]" value="1" <?php checked( $settings['robots_paged_noindex'] ); ?>> <?php esc_html_e( 'Set the second and subsequent pages of listings to noindex', 'emiano-seo' ); ?></label></p>
		</div></section>
		<?php
	}

	/** Render Sitemap settings.
	 * @param array $settings Saved settings.
	 */
	private function sitemap_form( $settings ) {
		$sitemap_url = get_sitemap_url( 'index' );
		$removed = EMIANO_SEO_Sitemap::check_noindex_ids();
		$this->section_start( 'sitemap-url', __( 'Sitemap URL', 'emiano-seo' ) );
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			?>
			<p class="emiano-seo-sitemap-url">
			<span class="emiano-seo-sitemap-url-inactive"><?php echo esc_url( $sitemap_url ); ?></span>
			<button type="button" class="button" disabled><?php esc_html_e( 'Noindex active', 'emiano-seo' ); ?></button></p>
			<?php
		} else {
			if ( $sitemap_url ) {
				?>
				<p class="emiano-seo-sitemap-url">
				<a href="<?php echo esc_url( $sitemap_url ); ?>" target="_blank" rel="noopener"><?php echo esc_url( $sitemap_url ); ?></a>
				<button type="button" class="button" data-emiano-seo-copy="<?php echo esc_url( $sitemap_url ); ?>" data-emiano-seo-copied="<?php esc_attr_e( 'Copied', 'emiano-seo' ); ?>"><?php esc_html_e( 'Copy', 'emiano-seo' ); ?></button></p>
				<p><?php esc_html_e( 'Use this URL when you register your sitemap in Google Search Console or similar tools.', 'emiano-seo' ); ?></p>
				<?php
			}
		}
		if ( $removed > 0 ) {
			?>
			<div class="notice notice-info inline"><p><?php
				/* translators: %s: Formatted number of posts removed from the noindex list. */
				echo esc_html( sprintf( _n( 'Removed %s post from the noindex list. It is now included in the sitemap.', 'Removed %s posts from the noindex list. They are now included in the sitemap.', $removed, 'emiano-seo' ), number_format_i18n( $removed ) ) );
			?></p></div>
			<?php
		}
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			?>
			<p class="description"><?php esc_html_e( 'Search engine indexing is discouraged in Reading Settings. Sitemaps are not output with this setting.', 'emiano-seo' ); ?></p>
			<?php
		}
		?>
		</div></section>
		<?php
		foreach ( array( 'post_types' => __( 'Post types to include', 'emiano-seo' ), 'taxonomies' => __( 'Taxonomies to include', 'emiano-seo' ) ) as $group => $label ) {
			$choices = EMIANO_SEO_Sitemap::choices( $group );
			$key = 'sitemap_' . $group;
			$selected = isset( $settings[ $key ] ) ? $settings[ $key ] : array_keys( $choices );
			?>
			<?php $this->section_start( $group, $label ); ?>
			<div class="emiano-seo-options-row">
			<?php foreach ( $choices as $name => $type ) : ?>
				<label class="emiano-seo-separator" for="emiano-seo-field-<?php echo esc_attr( $group . '-' . $name ); ?>"><input type="checkbox" id="emiano-seo-field-<?php echo esc_attr( $group . '-' . $name ); ?>" name="emiano_seo_settings[<?php echo esc_attr( $key ); ?>][]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, $selected, true ) ); ?>> <?php echo esc_html( $type->labels->name ); ?></label>
			<?php endforeach; ?>
			</div>
			</div></section>
			<?php
		}
		?>
		<?php $this->section_start( 'author-archives', __( 'Author archives', 'emiano-seo' ) ); ?>
			<label for="emiano-seo-field-sitemap-users"><input type="checkbox" id="emiano-seo-field-sitemap-users" name="emiano_seo_settings[sitemap_users]" value="1" <?php checked( $settings['sitemap_users'] ); ?>> <?php esc_html_e( 'Include the author sitemap', 'emiano-seo' ); ?></label>
		</div></section>
		<?php $this->section_start( 'lastmod', __( 'Date used for lastmod', 'emiano-seo' ) ); ?>
			<div class="emiano-seo-sitemap-lastmod-row">
			<?php foreach ( array( 'modified' => __( 'Post modification date', 'emiano-seo' ), 'custom_field' => __( 'Custom field', 'emiano-seo' ) ) as $value => $label ) : ?>
				<label class="emiano-seo-separator" for="emiano-seo-field-sitemap-lastmod-<?php echo esc_attr( $value ); ?>"><input type="radio" id="emiano-seo-field-sitemap-lastmod-<?php echo esc_attr( $value ); ?>" name="emiano_seo_settings[sitemap_lastmod]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['sitemap_lastmod'], $value ); ?>> <?php echo esc_html( $label ); ?></label>
			<?php endforeach; ?>
				<input type="text" id="emiano-seo-field-sitemap-lastmod-field" name="emiano_seo_settings[sitemap_lastmod_field]" value="<?php echo esc_attr( $settings['sitemap_lastmod_field'] ); ?>" aria-label="<?php esc_attr_e( 'Custom field name', 'emiano-seo' ); ?>" aria-describedby="emiano-seo-field-sitemap-lastmod-help"<?php echo 'custom_field' !== $settings['sitemap_lastmod'] ? ' hidden' : ''; ?>>
			</div>
			<p class="description" id="emiano-seo-field-sitemap-lastmod-help"<?php echo 'custom_field' !== $settings['sitemap_lastmod'] ? ' hidden' : ''; ?>><?php esc_html_e( 'Accepted date formats: Y-m-d, Y-m-d H:i:s, Ymd. Posts with missing or invalid values have no lastmod.', 'emiano-seo' ); ?></p>
		</div></section>
		<?php
	}

	/** Render Social settings.
	 * @param array $settings Saved settings.
	 */
	private function social_form( $settings ) {
		$groups = array(
			'image_fallback' => array( 'label' => __( 'When no image is available', 'emiano-seo' ), 'choices' => array( 'default' => __( 'Use the fallback image', 'emiano-seo' ), 'first_image' => __( 'Use the first image in the content', 'emiano-seo' ) ) ),
			'x_card' => array( 'label' => __( 'X card', 'emiano-seo' ), 'choices' => array( 'summary_large_image' => __( 'Large image', 'emiano-seo' ), 'summary' => __( 'Small image', 'emiano-seo' ) ) ),
		);
		?>
		<?php
		foreach ( $groups as $field => $group ) {
			?>
			<?php $this->section_start( $field, 'image_fallback' === $field ? __( 'Images', 'emiano-seo' ) : __( 'X', 'emiano-seo' ) ); ?>
			<?php if ( 'image_fallback' === $field ) : ?>
				<p class="description"><?php esc_html_e( 'Open Graph tags are output on every page, so posts display correctly on Facebook, LINE, and other services. X also has the settings below.', 'emiano-seo' ); ?></p>
			<?php endif; ?>
			<p><strong><?php echo esc_html( $group['label'] ); ?></strong></p>
			<div class="emiano-seo-options-row">
			<?php foreach ( $group['choices'] as $value => $label ) : ?>
				<label class="emiano-seo-separator"><input type="radio" name="emiano_seo_settings[<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings[ $field ], $value ); ?>> <?php echo esc_html( $label ); ?></label>
			<?php endforeach; ?>
			</div>
			<?php
			if ( 'x_card' === $field ) {
				?>
				<p><label for="emiano-seo-field-x-site"><?php esc_html_e( 'Site X account', 'emiano-seo' ); ?></label><br>
				<input type="text" id="emiano-seo-field-x-site" name="emiano_seo_settings[x_site]" value="<?php echo esc_attr( $settings['x_site'] ); ?>" aria-describedby="emiano-seo-field-x-site-help"></p>
				<p class="description" id="emiano-seo-field-x-site-help"><?php esc_html_e( 'Enter @name or name. Use up to 15 letters, numbers, or underscores.', 'emiano-seo' ); ?></p>
				<?php
			} else {
				?>
				<p><?php esc_html_e( 'Fallback image', 'emiano-seo' ); ?></p>
				<?php EMIANO_SEO_Settings::image_field( 'emiano_seo_settings[default_image]', $settings['default_image'], __( 'Used when a post has no featured image or SNS image.', 'emiano-seo' ) ); ?>
				<?php
			}
			?>
			</div></section>
			<?php
		}
	}

	/** Render the user structured data and X account fields.
	 * @param WP_User $user Edited user.
	 */
	public function profile_field( $user ) {
		?>
		<table class="form-table emiano-seo-profile-fields"><tr>
			<th><label for="emiano-seo-field-job-title"><?php esc_html_e( 'Job title', 'emiano-seo' ); ?></label></th>
			<td><input type="text" class="regular-text" id="emiano-seo-field-job-title" name="emiano_seo_job_title" value="<?php echo esc_attr( get_user_meta( $user->ID, 'emiano_seo_job_title', true ) ); ?>" aria-describedby="emiano-seo-field-job-title-help">
			<p class="description" id="emiano-seo-field-job-title-help"><?php esc_html_e( 'Shown as jobTitle in article structured data. Do not include it in your name.', 'emiano-seo' ); ?></p></td>
		</tr><tr>
			<th><label for="emiano-seo-field-x-account"><?php esc_html_e( 'X account', 'emiano-seo' ); ?></label></th>
			<td><input type="text" class="regular-text" id="emiano-seo-field-x-account" name="emiano_seo_x_account" value="<?php echo esc_attr( get_user_meta( $user->ID, 'emiano_seo_x_account', true ) ); ?>" aria-describedby="emiano-seo-field-x-account-help">
			<p class="description" id="emiano-seo-field-x-account-help"><?php esc_html_e( 'Enter @name or name. Use up to 15 letters, numbers, or underscores.', 'emiano-seo' ); ?></p></td>
		</tr><tr>
			<th><label for="emiano-seo-field-user_same_as"><?php esc_html_e( 'Profile URLs', 'emiano-seo' ); ?></label></th>
			<td><textarea rows="3" class="large-text" id="emiano-seo-field-user_same_as" name="emiano_seo_same_as" aria-describedby="emiano-seo-field-user_same_as-help emiano-seo-field-user_same_as-warning"><?php echo esc_textarea( implode( "\n", (array) get_user_meta( $user->ID, 'emiano_seo_same_as', true ) ) ); ?></textarea>
			<p class="description" id="emiano-seo-field-user_same_as-help"><?php esc_html_e( 'One URL per line, such as your Instagram or TikTok profile.', 'emiano-seo' ); ?></p>
			<p class="description emiano-seo-profile-urls-warning" id="emiano-seo-field-user_same_as-warning" aria-live="polite" hidden><?php esc_html_e( 'Some lines are not valid URLs. They will be removed when you save.', 'emiano-seo' ); ?></p></td>
		</tr></table>
		<?php
	}

	/** Save user fields using the WordPress profile nonce.
	 * @param int $user_id Edited user ID.
	 */
	public function save_profile( $user_id ) {
		if ( ! current_user_can( 'edit_user', $user_id ) || ! isset( $_POST['_wpnonce'] ) || ! is_string( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'update-user_' . $user_id ) ) {
			return;
		}
		if ( isset( $_POST['emiano_seo_job_title'] ) && is_string( $_POST['emiano_seo_job_title'] ) ) {
			$job_title = sanitize_text_field( wp_unslash( $_POST['emiano_seo_job_title'] ) );
			if ( '' === $job_title ) {
				delete_user_meta( $user_id, 'emiano_seo_job_title' );
			} else {
				update_user_meta( $user_id, 'emiano_seo_job_title', $job_title );
			}
		}
		if ( isset( $_POST['emiano_seo_same_as'] ) && is_string( $_POST['emiano_seo_same_as'] ) ) {
			$urls = array();
			foreach ( preg_split( '/\r\n|\r|\n/', sanitize_textarea_field( wp_unslash( $_POST['emiano_seo_same_as'] ) ) ) as $line ) {
				$url = $this->sanitize_http_url( $line );
				if ( '' !== $url ) {
					$urls[] = $url;
				}
			}
			if ( $urls ) {
				update_user_meta( $user_id, 'emiano_seo_same_as', array_values( array_unique( $urls ) ) );
			} else {
				delete_user_meta( $user_id, 'emiano_seo_same_as' );
			}
		}
		if ( ! isset( $_POST['emiano_seo_x_account'] ) || ! is_string( $_POST['emiano_seo_x_account'] ) ) {
			return;
		}
		$account = EMIANO_SEO_Settings::x_account( sanitize_text_field( wp_unslash( $_POST['emiano_seo_x_account'] ) ) );
		if ( null === $account ) {
			return;
		}
		if ( '' === $account ) {
			delete_user_meta( $user_id, 'emiano_seo_x_account' );
		} else {
			update_user_meta( $user_id, 'emiano_seo_x_account', $account );
		}
	}

}
