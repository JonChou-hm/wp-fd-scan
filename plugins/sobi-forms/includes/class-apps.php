<?php
/**
 * Optional add-on apps registry and enablement.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Apps store: which optional features are turned on for this site.
 */
class Sobiforms_Apps {

	const OPTION_ENABLED = 'sobiforms_enabled_apps';

	/**
	 * All registered apps (filterable for Pro / third-party extensions).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function registry() {
		$apps = array(
			'spam-protection' => array(
				'slug'                  => 'spam-protection',
				'name'                  => __( 'Spam Protection', 'sobi-forms' ),
				'description'           => __( 'Protect against spam with rate limiting, Akismet, and Turnstile.', 'sobi-forms' ),
				'category'              => 'core-settings',
				'tier'                  => 'free',
				'icon'                  => 'shield',
				'settings_callback'     => array( 'Sobiforms_Apps_Antispam', 'render_settings' ),
			),
			'smtp' => array(
				'slug'                    => 'smtp',
				'name'                    => __( 'Custom SMTP', 'sobi-forms' ),
				'description'             => __( 'Configure SMTP to improve email deliverability.', 'sobi-forms' ),
				'category'                => 'core-settings',
				'tier'                => 'free',
				'icon'                => 'unseen',
				'settings_callback'   => array( 'Sobiforms_Apps_Smtp', 'render_settings' ),
			),
			'webhooks' => array(
				'slug'              => 'webhooks',
				'name'              => __( 'Webhooks', 'sobi-forms' ),
				'description'       => __( 'Use webhooks to connect your forms and trigger automated workflows.', 'sobi-forms' ),
				'category'          => 'integrations',
				'tier'              => 'free',
				'icon'              => 'webhook',
				'settings_callback' => array( 'Sobiforms_Apps_Webhooks', 'render_settings' ),
			),
			'brevo' => array(
				'slug'                    => 'brevo',
				'name'                    => __( 'Brevo', 'sobi-forms' ),
				'description'             => __( 'Add form submissions to Brevo contact lists.', 'sobi-forms' ),
				'category'                => 'integrations',
				'tier'                    => 'free',
				'icon'                    => 'mail',
				'logo_url'                => SOBIFORMS_URL . 'assets/images/brevo-icon.svg',
				'settings_callback'       => array( 'Sobiforms_Apps_Brevo', 'render_settings' ),
				'header_actions_callback' => array( 'Sobiforms_Apps_Brevo', 'render_disconnect_button' ),
			),
			'mailchimp' => array(
				'slug'                    => 'mailchimp',
				'name'                    => __( 'Mailchimp', 'sobi-forms' ),
				'description'             => __( 'Add form submissions to Mailchimp audiences.', 'sobi-forms' ),
				'category'                => 'integrations',
				'tier'                    => 'free',
				'icon'                    => 'mail',
				'logo_url'                => SOBIFORMS_URL . 'assets/images/mailchimp-icon.svg',
				'settings_callback'       => array( 'Sobiforms_Apps_Mailchimp', 'render_settings' ),
				'header_actions_callback' => array( 'Sobiforms_Apps_Mailchimp', 'render_disconnect_button' ),
			),
			'exports' => array(
				'slug'                     => 'exports',
				'name'                     => __( 'Export submissions', 'sobi-forms' ),
				'description'              => __( 'Export submissions as CSV or JSON.', 'sobi-forms' ),
				'category'                 => 'core-settings',
				'tier'                     => 'free',
				'icon'                     => 'download',
				'settings_callback' => array( 'Sobiforms_Apps_Exports', 'render_settings' ),
			),
		);

		// Teasers in Settings → Pro when each capability is not licensed (core-only or Pro inactive).
		// Licensed Pro overrides matching slugs via sobiforms_apps_registry.
		// Keep menu order: Inbox Pro → White Label → User roles.
		if ( ! sobiforms_has_feature( 'advanced_inbox' ) ) {
			$apps['inbox-pro'] = array(
				'slug'              => 'inbox-pro',
				'name'              => __( 'Inbox Pro', 'sobi-forms' ),
				'description'       => __( 'Organize and process submissions like a lightweight CRM.', 'sobi-forms' ),
				'category'          => 'core-settings',
				'tier'              => 'pro',
				'icon'              => 'inbox',
				'locked'            => true,
				'settings_callback' => array( 'Sobiforms_Apps_Admin', 'render_inbox_pro_teaser' ),
			);
			$apps['portal'] = array(
				'slug'              => 'portal',
				'name'              => __( 'Client Portal', 'sobi-forms' ),
				'description'       => __( 'A dedicated inbox outside wp-admin — magic-link access, no WordPress accounts.', 'sobi-forms' ),
				'category'          => 'core-settings',
				'tier'              => 'pro',
				'icon'              => 'globe',
				'locked'            => true,
				'settings_callback' => array( 'Sobiforms_Apps_Admin', 'render_portal_teaser' ),
			);
		}

		if ( ! sobiforms_has_feature( 'white_label' ) ) {
			$apps['white-label'] = array(
				'slug'              => 'white-label',
				'name'              => __( 'White Label', 'sobi-forms' ),
				'description'       => __( 'Rename Sobi Forms and hide promotional links.', 'sobi-forms' ),
				'category'          => 'core-settings',
				'tier'              => 'pro',
				'icon'              => 'paintbrush-vertical',
				'locked'            => true,
				'settings_callback' => array( 'Sobiforms_Apps_Admin', 'render_white_label_teaser' ),
			);
		}

		if ( ! sobiforms_has_feature( 'advanced_inbox' ) ) {
			$apps['wp-access'] = array(
				'slug'              => 'wp-access',
				'name'              => __( 'User roles', 'sobi-forms' ),
				'description'       => __( 'Grant Editors and other roles access to forms and the inbox', 'sobi-forms' ),
				'category'          => 'core-settings',
				'tier'              => 'pro',
				'icon'              => 'user-round-key',
				'locked'            => true,
				'settings_callback' => array( 'Sobiforms_Apps_Admin', 'render_user_roles_teaser' ),
			);
		}

		/**
		 * Register or override apps in the Sobi Forms app store.
		 *
		 * @param array<string, array<string, mixed>> $apps App slug => definition.
		 */
		$apps = apply_filters( 'sobiforms_apps_registry', $apps );

		if ( ! is_array( $apps ) ) {
			return array();
		}

		$normalized = array();
		foreach ( $apps as $slug => $app ) {
			$slug = sanitize_key( $slug );
			if ( '' === $slug || ! is_array( $app ) ) {
				continue;
			}
			$app['slug'] = $slug;
			$normalized[ $slug ] = $app;
		}

		return $normalized;
	}

	/**
	 * App category definitions for Discover filters.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function categories() {
		$categories = array(
			'core-settings' => array(
				'slug' => 'core-settings',
				'name' => __( 'Core Settings', 'sobi-forms' ),
			),
			'integrations' => array(
				'slug' => 'integrations',
				'name' => __( 'Integrations', 'sobi-forms' ),
			),
		);

		/**
		 * Register or override app categories for Discover filters.
		 *
		 * @param array<string, array<string, string>> $categories Category slug => definition.
		 */
		$categories = apply_filters( 'sobiforms_apps_categories', $categories );

		if ( ! is_array( $categories ) ) {
			return array();
		}

		$normalized = array();
		foreach ( $categories as $slug => $category ) {
			$slug = sanitize_key( $slug );
			if ( '' === $slug || ! is_array( $category ) ) {
				continue;
			}
			$category['slug'] = $slug;
			$normalized[ $slug ] = $category;
		}

		return $normalized;
	}

	/**
	 * Categories that have at least one registered app.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function categories_in_use() {
		$used_slugs = array();
		foreach ( self::registry() as $app ) {
			$slug = sanitize_key( (string) ( $app['category'] ?? '' ) );
			if ( '' !== $slug ) {
				$used_slugs[ $slug ] = true;
			}
		}

		return array_filter(
			self::categories(),
			static function ( $slug ) use ( $used_slugs ) {
				return isset( $used_slugs[ $slug ] );
			},
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Registered apps that are not enabled.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_inactive() {
		return array_filter(
			self::registry(),
			static function ( $slug ) {
				return ! self::is_enabled( $slug );
			},
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Count apps in a category (all registered, or inactive only).
	 *
	 * @param string $category       Category slug, or `all`.
	 * @param bool   $inactive_only  When true, count only disabled apps.
	 * @return int
	 */
	public static function count_in_category( $category, $inactive_only = false ) {
		$category = sanitize_key( $category );
		$apps     = $inactive_only ? self::get_inactive() : self::registry();

		if ( 'all' === $category ) {
			return count( $apps );
		}

		$count = 0;
		foreach ( $apps as $app ) {
			if ( $category === sanitize_key( (string) ( $app['category'] ?? '' ) ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Inactive apps in a category.
	 *
	 * @param string $category Category slug, or `all`.
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_inactive_in_category( $category ) {
		$category = sanitize_key( $category );
		$inactive = self::get_inactive();

		if ( 'all' === $category ) {
			return $inactive;
		}

		return array_filter(
			$inactive,
			static function ( $app ) use ( $category ) {
				return $category === sanitize_key( (string) ( $app['category'] ?? '' ) );
			}
		);
	}

	/**
	 * Enabled app slugs persisted in options.
	 *
	 * @return string[]
	 */
	public static function get_enabled() {
		$stored = get_option( self::OPTION_ENABLED, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}

		$registry = self::registry();
		$enabled  = array();

		foreach ( $stored as $slug ) {
			$slug = sanitize_key( (string) $slug );
			if ( '' !== $slug && isset( $registry[ $slug ] ) ) {
				$enabled[] = $slug;
			}
		}

		return array_values( array_unique( $enabled ) );
	}

	/**
	 * @return int
	 */
	public static function count_enabled() {
		return count( self::get_enabled() );
	}

	/**
	 * Whether an app slug is enabled.
	 *
	 * @deprecated No longer used for runtime gating — use panel toggles (SMTP routing, global webhooks).
	 *
	 * @param string $slug App key.
	 * @return bool
	 */
	public static function is_enabled( $slug ) {
		$slug = sanitize_key( $slug );
		return in_array( $slug, self::get_enabled(), true );
	}

	/**
	 * Enable an app by slug.
	 *
	 * @deprecated Install flow removed — settings are always available. Kept for third-party BC only.
	 *
	 * @param string $slug App key.
	 * @return bool True when enabled (or already enabled).
	 */
	public static function enable( $slug ) {
		$slug = sanitize_key( $slug );
		if ( '' === $slug || ! isset( self::registry()[ $slug ] ) ) {
			return false;
		}

		$enabled = self::get_enabled();
		if ( in_array( $slug, $enabled, true ) ) {
			return true;
		}

		$enabled[] = $slug;

		/**
		 * Filter enabled app slugs before persisting.
		 *
		 * @param string[] $enabled Enabled slugs.
		 * @param string   $slug    Slug being enabled.
		 */
		$enabled = apply_filters( 'sobiforms_enabled_apps', $enabled, $slug );

		if ( ! is_array( $enabled ) ) {
			$enabled = array( $slug );
		}

		$enabled = array_values( array_unique( array_map( 'sanitize_key', $enabled ) ) );
		update_option( self::OPTION_ENABLED, $enabled, false );

		return true;
	}

	/**
	 * Disable an app by slug (settings data is kept).
	 *
	 * @deprecated Install flow removed — settings are always available. Kept for third-party BC only.
	 *
	 * @param string $slug App key.
	 * @return bool True when disabled (or already off).
	 */
	public static function disable( $slug ) {
		$slug = sanitize_key( $slug );
		if ( '' === $slug ) {
			return false;
		}

		$enabled = self::get_enabled();
		if ( ! in_array( $slug, $enabled, true ) ) {
			return true;
		}

		$enabled = array_values(
			array_filter(
				$enabled,
				static function ( $item ) use ( $slug ) {
					return $slug !== $item;
				}
			)
		);

		/**
		 * Filter enabled app slugs before persisting.
		 *
		 * @param string[] $enabled Enabled slugs after removal.
		 * @param string   $slug    Slug being disabled.
		 */
		$enabled = apply_filters( 'sobiforms_enabled_apps', $enabled, $slug );

		if ( ! is_array( $enabled ) ) {
			$enabled = array();
		}

		update_option( self::OPTION_ENABLED, array_values( array_unique( array_map( 'sanitize_key', $enabled ) ) ), false );

		return true;
	}

	/**
	 * Lookup a single app definition.
	 *
	 * @param string $slug App key.
	 * @return array<string, mixed>|null
	 */
	public static function get( $slug ) {
		$slug = sanitize_key( $slug );
		$apps = self::registry();

		return isset( $apps[ $slug ] ) ? $apps[ $slug ] : null;
	}
}
