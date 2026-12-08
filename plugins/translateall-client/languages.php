<?php
defined( 'ABSPATH' ) || exit;

function ledtranslate_primary_locale() {
	$locale = get_option( 'WPLANG' );
	if ( false === $locale && is_multisite() ) {
		$locale = get_site_option( 'WPLANG' );
	}
	if ( false === $locale ) {
		$locale = defined( 'WPLANG' ) ? WPLANG : ( $GLOBALS['wp_local_package'] ?? '' );
	}
	return is_string( $locale ) && '' !== $locale ? $locale : 'en_US';
}

function ledtranslate_base_languages() {
	$primary = ledtranslate_primary_locale();
	$catalog = ledtranslate_language_catalog();
	$record = $catalog[ $primary ] ?? array();
	$languages = array(
		'nl' => array( 'name' => $record['name'] ?? $primary, 'locale' => $primary, 'tag' => str_replace( '_', '-', $primary ) ),
		'fr' => array( 'name' => 'Français', 'locale' => 'fr_FR', 'tag' => 'fr-FR' ),
		'de' => array( 'name' => 'Deutsch', 'locale' => 'de_DE', 'tag' => 'de-DE' ),
		'en' => array( 'name' => 'English', 'locale' => 'en_US', 'tag' => 'en-US' ),
		'nl-nl' => array( 'name' => 'Nederlands', 'locale' => 'nl_NL', 'tag' => 'nl-NL' ),
	);
	if ( str_starts_with( $primary, 'nl_' ) ) {
		unset( $languages['nl-nl'] );
	}
	return $languages;
}

function ledtranslate_registered_languages() {
	return ledtranslate_base_languages() + (array) get_option( 'ledtranslate_extra_languages', array() );
}

function ledtranslate_available_languages() {
	$all = ledtranslate_registered_languages();
	return array_filter( $all, static fn( $entry, $code ) => $code === 'nl' || $entry['locale'] !== $all['nl']['locale'], ARRAY_FILTER_USE_BOTH );
}

function ledtranslate_language_config() {
	$languages = ledtranslate_available_languages();
	$targets = array_diff_key( $languages, array( 'nl' => true ) );
	$target = get_option( 'ledtranslate_free_language', '' );
	$target = isset( $targets[ $target ] ) ? $target : array_key_first( $targets );
	$selected = array_intersect_key( $languages, array( 'nl' => true ) + ( $target ? array( $target => true ) : array() ) );
	$active = apply_filters( 'ledtranslate_active_languages', $selected, $languages );
	$active = array_diff_key( $active, ledtranslate_disabled_languages() );
	$order = (array) get_option( 'ledtranslate_language_order', array() );
	$ordered = array_replace( array_intersect_key( $order, $active ), $active );
	return array( 'nl' => $languages['nl'] ) + $ordered;
}

function ledtranslate_disabled_languages() {
	$disabled = (array) get_option( 'ledtranslate_disabled_languages', array() );
	unset( $disabled['nl'] );
	return $disabled;
}

function ledtranslate_set_language_enabled( $code, $enabled ) {
	$available = ledtranslate_available_languages();
	if ( 'nl' === $code || ! isset( $available[ $code ] ) ) {
		return 'invalid_mode';
	}
	$disabled = ledtranslate_disabled_languages();
	if ( $enabled ) {
		if ( apply_filters( 'ledtranslate_target_picker_enabled', true ) ) {
			update_option( 'ledtranslate_free_language', $code, false );
		}
		unset( $disabled[ $code ] );
	} else {
		if ( ! isset( ledtranslate_language_config()[ $code ] ) ) {
			return 'invalid_mode';
		}
		$disabled[ $code ] = true;
	}
	update_option( 'ledtranslate_disabled_languages', $disabled, false );
	return $enabled ? 'enabled' : 'disabled';
}

function ledtranslate_trash_language( $code ) {
	$inactive = ledtranslate_disabled_languages();
	if ( 'nl' === $code || ! isset( ledtranslate_available_languages()[ $code ] ) ||
		( ! isset( ledtranslate_language_config()[ $code ] ) && true !== ( $inactive[ $code ] ?? null ) ) ) {
		return 'invalid_mode';
	}
	// Reserve the language code and retain its translations for a later restore.
	$inactive[ $code ] = 'trash';
	update_option( 'ledtranslate_disabled_languages', $inactive, false );
	return 'trashed';
}

function ledtranslate_save_language_order( $codes ) {
	$targets = ledtranslate_language_config();
	unset( $targets['nl'] );
	if ( ! is_array( $codes ) || count( $targets ) !== count( $codes ) ) {
		return 'invalid_mode';
	}
	$order = array();
	foreach ( $codes as $code ) {
		if ( ! is_string( $code ) || ! isset( $targets[ $code ] ) || isset( $order[ $code ] ) ) {
			return 'invalid_mode';
		}
		$order[ $code ] = true;
	}
	// Retain the positions of targets that are temporarily inactive.
	$previous = (array) get_option( 'ledtranslate_language_order', array() );
	$pending = array_keys( $order );
	$merged = array();
	foreach ( array_keys( $previous + $order ) as $code ) {
		$merged[ isset( $order[ $code ] ) ? array_shift( $pending ) : $code ] = true;
	}
	update_option( 'ledtranslate_language_order', $merged, false );
	return 'order_saved';
}

function ledtranslate_languages() {
	return array_map( static fn( $entry ) => $entry['name'], ledtranslate_language_config() );
}

function ledtranslate_public_language_config( $page, $current = 'nl' ) {
	return apply_filters( 'ledtranslate_visible_languages', ledtranslate_language_config(), $page, $current );
}

function ledtranslate_language_catalog() {
	static $catalog;
	return $catalog ??= (array) json_decode( file_get_contents( __DIR__ . '/language-catalog.json' ), true );
}

function ledtranslate_language_slug( $slug ) {
	return is_string( $slug ) && preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/D', $slug ) && strlen( $slug ) <= 12 ? $slug : '';
}

function ledtranslate_language_address_available( $code, $languages ) {
	return ledtranslate_language_slug( $code ) && ! isset( $languages[ $code ] ) &&
		! in_array( explode( '-', $code )[0], array( 'wp', 'api', 'app', 'feed', 'rss', 'rss2', 'rpc', 'amp' ), true ) &&
		! get_page_by_path( $code, OBJECT, array( 'page', 'post', 'product' ) ) &&
		! url_to_postid( home_url( '/' . $code . '/' ) );
}

function ledtranslate_choose_free_language( $locale ) {
	$languages = ledtranslate_available_languages();
	if ( $locale !== '' && $locale !== $languages['nl']['locale'] ) {
		$existing = array_search( $locale, array_map( static fn( $entry ) => $entry['locale'], $languages ), true );
		if ( $existing !== false ) {
			return $existing;
		}
		$record = ledtranslate_language_catalog()[ $locale ] ?? null;
		if ( ! $record && $locale !== 'nl' && isset( $languages[ $locale ] ) ) {
			return $locale;
		}
		if ( $record ) {
			$variant = strtolower( str_replace( '_', '-', $locale ) );
			$short_variant = preg_replace( '/-informal$/D', '-inf', $variant );
			$fallback = $record['code'] . '-' . substr( hash( 'sha256', $locale ), 0, 8 );
			$registered = ledtranslate_registered_languages();
			foreach ( array_unique( array( $record['code'], $short_variant, $fallback ) ) as $code ) {
				if ( ledtranslate_language_address_available( $code, $registered ) ) {
					return ledtranslate_register_language( $locale, $code );
				}
			}
			return new WP_Error( 'ledtranslate_language_conflict', __( 'No available language slug was found.', 'translateall-client' ) );
		}
	}
	return new WP_Error( 'ledtranslate_invalid_locale', __( 'Choose a target language from the list.', 'translateall-client' ) );
}

function ledtranslate_path_language( $path ) {
	if ( ! is_string( $path ) || ! preg_match( '~^/([a-z0-9-]+)(?=/|$)~D', $path, $parts ) ) {
		return '';
	}
	return ledtranslate_target( $parts[1] );
}

function ledtranslate_language_tag( $code ) {
	return ledtranslate_language_config()[ $code ]['tag'] ?? '';
}

function ledtranslate_language_rtl( $code ) {
	$lang = explode( '-', ledtranslate_language_tag( $code ) )[0];
	if ( preg_match( '/-(?:arab|hebr|thaa|nkoo|adlm)(?:-|$)/i', ledtranslate_language_tag( $code ) ) ) {
		return true;
	}
	return ! preg_match( '/-latn(?:-|$)/i', ledtranslate_language_tag( $code ) ) && in_array( $lang, array( 'ar', 'fa', 'he', 'ur', 'ps', 'sd', 'ug', 'yi', 'dv', 'ckb' ), true );
}

function ledtranslate_register_language( $locale, $code = '', $name = '' ) {
	$catalog = ledtranslate_language_catalog();
	$all = ledtranslate_registered_languages();
	$record = $catalog[ $locale ] ?? array();
	if ( ! preg_match( '/^[a-z]{2,3}(?:_[A-Za-z0-9]{2,12}){0,4}$/D', $locale ) ||
		( ! $record && $name === '' ) || in_array( $locale, array_column( $all, 'locale' ), true ) ) {
		return new WP_Error( 'ledtranslate_invalid_locale', __( 'Choose a new WordPress language or enter a code and name for a custom language.', 'translateall-client' ) );
	}
	$primary = $record['code'] ?? strtolower( explode( '_', $locale )[0] );
	$variant = strtolower( str_replace( '_', '-', $locale ) );
	$code = $code ?: ( isset( $all[ $primary ] ) ? $variant : $primary );
	$tag = preg_replace( '/-(formal|informal|in-formal)$/D', '', $variant );
	if ( ! ledtranslate_language_address_available( $code, $all ) || ( ! $record && ! ledtranslate_language_slug( $tag ) ) ) {
		return new WP_Error( 'ledtranslate_language_conflict', __( 'Choose an available language slug of up to 12 characters, such as it or pt-br.', 'translateall-client' ) );
	}
	$name = ledtranslate_plain( $name ?: ( $record['name'] ?? '' ) );
	if ( $name === '' || strlen( $name ) > 120 ) {
		return new WP_Error( 'ledtranslate_language_name', __( 'Give the language a name of up to 120 bytes.', 'translateall-client' ) );
	}
	$extras = (array) get_option( 'ledtranslate_extra_languages', array() );
	$extras[ $code ] = array( 'name' => $name, 'locale' => $locale, 'tag' => $tag );
	update_option( 'ledtranslate_extra_languages', $extras, false );
	return $code;
}

add_action( 'admin_menu', static function () {
	add_submenu_page( 'ledshop-vertalen', __( 'Languages', 'translateall-client' ), __( 'Languages', 'translateall-client' ), 'manage_options', 'ledshop-vertalen-talen', 'ledtranslate_languages_page' );
}, 21 );

add_action( 'admin_post_ledtranslate_languages', static function () {
	if ( ledtranslate_request_method() !== 'POST' ) {
		wp_die( esc_html__( 'Use the settings form to save changes.', 'translateall-client' ), '', array( 'response' => 405 ) );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to change these settings.', 'translateall-client' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'ledtranslate_languages' );
	$mode = isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
	$input = static fn( $name ) => isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
	$status = 'saved';
	if ( $mode === 'add' ) {
		$locale = apply_filters( 'ledtranslate_registration_locale', $input( 'locale' ), $input( 'catalog' ) );
		$result = ledtranslate_register_language( $locale, strtolower( $input( 'code' ) ), $input( 'name' ) );
		if ( is_wp_error( $result ) ) {
			$status = $result->get_error_code();
		} elseif ( apply_filters( 'ledtranslate_select_registered_target', true ) ) {
			update_option( 'ledtranslate_free_language', $result, false );
		}
	} elseif ( $mode === 'free_language' ) {
		if ( ! apply_filters( 'ledtranslate_target_picker_enabled', true ) ) {
			$status = 'invalid_mode';
		} else {
			$result = ledtranslate_choose_free_language( $input( 'free_language' ) );
			if ( is_wp_error( $result ) ) {
				$status = $result->get_error_code();
			} else {
				ledtranslate_set_language_enabled( $result, true );
				$status = 'free_language_saved';
			}
		}
	} elseif ( in_array( $mode, array( 'disable', 'remove', 'enable' ), true ) ) {
		$status = ledtranslate_set_language_enabled( $input( 'code' ), 'enable' === $mode );
	} elseif ( 'trash' === $mode ) {
		$status = ledtranslate_trash_language( $input( 'code' ) );
	} elseif ( 'order' === $mode ) {
		$status = ledtranslate_save_language_order( isset( $_POST['order'] ) && is_array( $_POST['order'] ) ? map_deep( wp_unslash( $_POST['order'] ), 'sanitize_key' ) : null );
	} elseif ( $mode === 'preferences' ) {
		update_option( 'ledtranslate_browser_preference', array(
			'suggest' => $input( 'suggest' ) === '1',
			'remember' => $input( 'remember' ) === '1',
			'days' => max( 7, min( 365, absint( $input( 'days' ) ) ) ),
		), false );
		$status = 'preferences_saved';
	} else {
		$status = apply_filters( 'ledtranslate_language_action_result', 'invalid_mode', $mode );
	}
	wp_safe_redirect( add_query_arg( array( 'page' => 'ledshop-vertalen-talen', 'status' => $status ), admin_url( 'admin.php' ) ) );
	exit;
} );

function ledtranslate_language_actions( $code, $name, $state ) {
	$disable = 'active' === $state;
	$enable_label = 'trash' === $state ? __( 'Restore', 'translateall-client' ) : __( 'Enable', 'translateall-client' );
	/* translators: %s: Language name. */
	$disable_label = sprintf( __( 'Disable %s', 'translateall-client' ), $name );
	/* translators: %s: Language name. */
	$trash_label = sprintf( __( 'Remove %s', 'translateall-client' ), $name );
	/* translators: %s: Language name. */
	$confirm = sprintf( __( 'Move %s to the trash? Its saved translations will be available when you restore it.', 'translateall-client' ), $name );
	?>
	<form class="lt-language-actions" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
		<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'ledtranslate_languages' ) ); ?>">
		<input type="hidden" name="action" value="ledtranslate_languages">
		<input type="hidden" name="code" value="<?php echo esc_attr( $code ); ?>">
		<?php if ( $disable ) : ?>
			<button class="lt-button lt-language-icon" type="submit" name="mode" value="disable" aria-label="<?php echo esc_attr( $disable_label ); ?>" title="<?php echo esc_attr( $disable_label ); ?>">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M12 3v9m4.5-6.7a8 8 0 1 1-9 0"/></svg>
			</button>
		<?php else : ?>
			<button class="lt-button lt-button-compact" type="submit" name="mode" value="enable"><?php echo esc_html( $enable_label ); ?></button>
		<?php endif; ?>
		<?php if ( 'trash' !== $state ) : ?>
			<button class="lt-button lt-language-icon lt-language-trash" type="submit" name="mode" value="trash" aria-label="<?php echo esc_attr( $trash_label ); ?>" title="<?php echo esc_attr( $trash_label ); ?>" data-lt-confirm="<?php echo esc_attr( $confirm ); ?>">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 6h16M9 6V3h6v3m3 0-1 14H7L6 6m4 4v6m4-6v6"/></svg>
			</button>
		<?php endif; ?>
	</form>
	<?php
}

add_action( 'admin_enqueue_scripts', static function ( $hook ) {
	if ( get_plugin_page_hookname( 'ledshop-vertalen-talen', 'ledshop-vertalen' ) === $hook ) {
		wp_enqueue_script( 'ledtranslate-language-order', plugins_url( 'assets/language-order.js', __FILE__ ), array(), LEDTRANSLATE_VERSION . '.' . filemtime( __DIR__ . '/assets/language-order.js' ), true );
	}
} );

function ledtranslate_languages_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$show_target_picker = apply_filters( 'ledtranslate_target_picker_enabled', true );
	$config = ledtranslate_language_config();
	$sortable = count( $config ) > 2;
	$available = ledtranslate_available_languages();
	$inactive = array_intersect_key( ledtranslate_disabled_languages(), $available );
	$disabled = array_filter( $inactive, static fn( $state ) => 'trash' !== $state );
	$trashed = array_filter( $inactive, static fn( $state ) => 'trash' === $state );
	$catalog = ledtranslate_language_catalog();
	$active_target_locale = '';
	$free_choices = $catalog;
	foreach ( $available as $code => $entry ) {
		if ( $code === 'nl' ) {
			unset( $free_choices[ $entry['locale'] ] );
		} else {
			$free_choices[ $entry['locale'] ] ??= array( 'name' => $entry['name'], 'english' => $entry['name'] );
			if ( $show_target_picker && isset( $config[ $code ] ) ) {
				$active_target_locale = $entry['locale'];
			}
		}
	}
	uasort( $free_choices, static fn( $a, $b ) => strcasecmp( $a['english'], $b['english'] ) );
	$preferences = ledtranslate_preference_settings();
	$status = sanitize_key( ledtranslate_query_text( 'status' ) );
	$notices = array(
		'invalid_mode' => __( 'This language setting is unavailable. Refresh the page and try again.', 'translateall-client' ),
		'saved' => __( 'The language was added to the switcher and visual editor.', 'translateall-client' ),
		'free_language_saved' => __( 'Your free target language was saved.', 'translateall-client' ),
		'enabled' => __( 'Language enabled.', 'translateall-client' ),
		'order_saved' => __( 'Language order saved.', 'translateall-client' ),
		'disabled' => __( 'Language disabled. You can enable it again with its saved translations.', 'translateall-client' ),
		'trashed' => __( 'Language moved to the trash. You can restore it with its saved translations.', 'translateall-client' ),
		'preferences_saved' => __( 'Browser language settings saved.', 'translateall-client' ),
		'ledtranslate_invalid_locale' => __( 'Choose a target language from the list or enter a valid WordPress locale and name.', 'translateall-client' ),
		'ledtranslate_language_conflict' => __( 'The language slug is taken or invalid. Choose an available code of up to 12 characters.', 'translateall-client' ),
		'ledtranslate_language_name' => __( 'Enter a short name for the language.', 'translateall-client' ),
	);
	$notices = apply_filters( 'ledtranslate_language_notices', $notices );
	$success = apply_filters( 'ledtranslate_language_success_statuses', array( 'saved', 'free_language_saved', 'enabled', 'disabled', 'trashed', 'order_saved', 'preferences_saved' ) );
	$option_label = static function ( $entry, $locale ) {
		$name = $entry['english'] === $entry['name'] ? $entry['name'] : $entry['english'] . ' · ' . $entry['name'];
		return $name . ' (' . $locale . ')';
	};
	?>
	<div class="wrap lt-admin">
		<?php ledtranslate_admin_header( __( 'Languages', 'translateall-client' ), __( 'Manage your site languages, language URLs and browser language suggestions.', 'translateall-client' ), 'ledshop-vertalen-talen' ); ?>
		<?php if ( isset( $notices[ $status ] ) ) : ?>
			<div class="notice notice-<?php echo in_array( $status, $success, true ) ? 'success' : 'warning'; ?>"><p><?php echo esc_html( $notices[ $status ] ); ?></p></div>
		<?php endif; ?>
		<div class="lt-stack lt-form-area">
			<?php if ( $show_target_picker ) : ?>
				<section class="lt-card lt-stack" aria-labelledby="lt-free-title">
					<div>
						<h2 id="lt-free-title"><?php esc_html_e( 'Choose your free target language', 'translateall-client' ); ?></h2>
						<p><?php esc_html_e( 'Choose one additional language for manual translation and optional Free AI.', 'translateall-client' ); ?></p>
					</div>
					<form class="lt-stack" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
						<?php wp_nonce_field( 'ledtranslate_languages' ); ?>
						<input type="hidden" name="action" value="ledtranslate_languages">
						<input type="hidden" name="mode" value="free_language">
						<div class="lt-field">
							<label for="lt-free-language"><?php esc_html_e( 'Target language', 'translateall-client' ); ?></label>
							<select id="lt-free-language" name="free_language" required aria-describedby="lt-free-help">
								<?php if ( '' === $active_target_locale ) : ?><option value="" selected disabled><?php esc_html_e( 'Target language', 'translateall-client' ); ?></option><?php endif; ?>
								<?php foreach ( $free_choices as $locale => $entry ) : ?>
									<option value="<?php echo esc_attr( $locale ); ?>" <?php selected( $active_target_locale, $locale ); ?>><?php echo esc_html( $option_label( $entry, $locale ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<p id="lt-free-help" class="description"><?php esc_html_e( 'Changing the target language retains previously saved translations.', 'translateall-client' ); ?></p>
						</div>
						<div class="lt-form-actions">
							<button class="lt-button lt-primary" type="submit"><?php esc_html_e( 'Save target language', 'translateall-client' ); ?></button>
							<a class="lt-button" href="<?php echo esc_url( admin_url( 'admin.php?page=ledshop-vertalen' ) ); ?>"><?php esc_html_e( 'Open visual editor', 'translateall-client' ); ?></a>
						</div>
					</form>
				</section>
			<?php endif; ?>
			<section class="lt-card lt-stack" aria-labelledby="lt-languages-title">
				<h2 id="lt-languages-title"><?php esc_html_e( 'Active site languages', 'translateall-client' ); ?></h2>
				<p><a href="<?php echo esc_url( admin_url( 'options-general.php#WPLANG' ) ); ?>"><?php esc_html_e( 'The primary language is set in WordPress Settings → General.', 'translateall-client' ); ?></a></p>
				<?php if ( $sortable ) : ?>
					<p><?php esc_html_e( 'Drag a target language or use the arrows to change its position in the language switcher.', 'translateall-client' ); ?></p>
				<?php endif; ?>
				<div class="lt-table-scroll" role="region" aria-labelledby="lt-languages-title" tabindex="0">
					<table class="widefat striped" id="lt-language-list">
						<thead><tr><th scope="col"><?php esc_html_e( 'Language', 'translateall-client' ); ?></th><th scope="col"><?php esc_html_e( 'Language URL', 'translateall-client' ); ?></th><th scope="col"><?php esc_html_e( 'WordPress locale', 'translateall-client' ); ?></th><th scope="col"><?php esc_html_e( 'Action', 'translateall-client' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $config as $code => $entry ) : ?>
							<tr <?php if ( 'nl' !== $code && $sortable ) : ?>data-lt-target<?php endif; ?>>
								<th scope="row">
									<?php if ( 'nl' !== $code && $sortable ) : ?>
										<span class="lt-drag-language" draggable="true" aria-hidden="true">⠿</span>
										<input type="hidden" name="order[]" form="lt-save-language-order" value="<?php echo esc_attr( $code ); ?>">
									<?php endif; ?>
									<?php echo esc_html( $entry['name'] ); ?>
								</th>
								<td><?php echo esc_html( 'nl' === $code ? '/' : '/' . $code . '/' ); ?></td>
								<td><?php echo esc_html( $entry['locale'] ); ?></td>
								<td>
									<?php if ( 'nl' === $code ) : ?>
										<?php esc_html_e( 'Primary language', 'translateall-client' ); ?>
									<?php else : ?>
										<div class="lt-language-actions">
											<?php if ( $sortable ) : ?>
												<button type="button" class="button lt-move" data-direction="up" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: language name. */ __( 'Move %s up', 'translateall-client' ), $entry['name'] ) ); ?>">↑</button>
												<button type="button" class="button lt-move" data-direction="down" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: language name. */ __( 'Move %s down', 'translateall-client' ), $entry['name'] ) ); ?>">↓</button>
											<?php endif; ?>
											<?php ledtranslate_language_actions( $code, $entry['name'], 'active' ); ?>
										</div>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php if ( $sortable ) : ?>
					<form id="lt-save-language-order" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'ledtranslate_languages', '_wpnonce', false ); ?>
						<input type="hidden" name="action" value="ledtranslate_languages">
						<input type="hidden" name="mode" value="order">
						<button class="lt-button lt-primary" type="submit"><?php esc_html_e( 'Save language order', 'translateall-client' ); ?></button>
					</form>
				<?php endif; ?>
				<?php if ( $disabled ) : ?>
					<h3><?php esc_html_e( 'Disabled languages', 'translateall-client' ); ?></h3>
					<?php foreach ( array_intersect_key( $available, $disabled ) as $code => $entry ) : ?>
						<div class="lt-language-actions"><span><?php echo esc_html( $entry['name'] ); ?></span> <?php ledtranslate_language_actions( $code, $entry['name'], 'disabled' ); ?></div>
					<?php endforeach; ?>
				<?php endif; ?>
				<?php if ( $trashed ) : ?>
					<details class="lt-language-recovery">
						<summary><?php esc_html_e( 'Removed languages', 'translateall-client' ); ?></summary>
						<?php foreach ( array_intersect_key( $available, $trashed ) as $code => $entry ) : ?>
							<div class="lt-language-actions"><span><?php echo esc_html( $entry['name'] ); ?></span> <?php ledtranslate_language_actions( $code, $entry['name'], 'trash' ); ?></div>
						<?php endforeach; ?>
					</details>
				<?php endif; ?>
			</section>

			<section class="lt-card lt-stack" aria-labelledby="lt-add-title">
				<div>
					<h2 id="lt-add-title"><?php esc_html_e( 'Add language', 'translateall-client' ); ?></h2>
					<?php if ( $show_target_picker ) : ?><p><?php esc_html_e( 'Add a custom language if it is missing from the list. It becomes your active target language.', 'translateall-client' ); ?></p><?php endif; ?>
				</div>
				<form class="lt-stack" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<?php wp_nonce_field( 'ledtranslate_languages' ); ?>
					<input type="hidden" name="action" value="ledtranslate_languages">
					<input type="hidden" name="mode" value="add">
					<?php do_action( 'ledtranslate_language_registration_fields', $free_choices, $available, $option_label ); ?>
					<div class="lt-form-columns">
						<div class="lt-field">
							<label for="lt-custom-locale"><?php esc_html_e( 'Custom WordPress locale', 'translateall-client' ); ?></label>
							<input id="lt-custom-locale" name="locale" maxlength="60" placeholder="<?php esc_attr_e( 'For example, ast', 'translateall-client' ); ?>" <?php if ( $show_target_picker ) : ?>required<?php endif; ?>>
						</div>
						<div class="lt-field">
							<label for="lt-custom-name"><?php esc_html_e( 'Name in the language switcher', 'translateall-client' ); ?></label>
							<input id="lt-custom-name" name="name" maxlength="120" placeholder="<?php esc_attr_e( 'Use the name from the list', 'translateall-client' ); ?>">
						</div>
						<div class="lt-field">
							<label for="lt-custom-code"><?php esc_html_e( 'Language URL', 'translateall-client' ); ?></label>
							<input id="lt-custom-code" name="code" maxlength="12" placeholder="<?php esc_attr_e( 'Automatic', 'translateall-client' ); ?>">
						</div>
					</div>
					<div class="lt-form-actions"><button class="lt-button" type="submit"><?php esc_html_e( 'Add language', 'translateall-client' ); ?></button></div>
				</form>
				<?php do_action( 'ledtranslate_after_language_registration', $free_choices, $available ); ?>
				<p><?php esc_html_e( 'WordPress and WooCommerce built-in text uses the available language pack. Translate your own store text in the visual editor.', 'translateall-client' ); ?></p>
			</section>

			<section class="lt-card lt-stack" aria-labelledby="lt-browser-title">
				<h2 id="lt-browser-title"><?php esc_html_e( 'Browser language and preference', 'translateall-client' ); ?></h2>
				<form class="lt-stack" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<?php wp_nonce_field( 'ledtranslate_languages' ); ?>
					<input type="hidden" name="action" value="ledtranslate_languages">
					<input type="hidden" name="mode" value="preferences">
					<label class="lt-check"><input type="checkbox" name="suggest" value="1" <?php checked( $preferences['suggest'] ); ?>> <?php esc_html_e( 'Suggest a language on the first visit based on the browser language', 'translateall-client' ); ?></label>
					<label class="lt-check"><input type="checkbox" name="remember" value="1" <?php checked( $preferences['remember'] ); ?>> <?php esc_html_e( 'Remember the selected language for later visits, cart and checkout', 'translateall-client' ); ?></label>
					<div class="lt-field lt-field-limited">
						<label for="lt-preference-days"><?php esc_html_e( 'Remember selected language for (days)', 'translateall-client' ); ?></label>
						<input id="lt-preference-days" name="days" type="number" min="7" max="365" required value="<?php echo esc_attr( $preferences['days'] ); ?>">
					</div>
					<p class="description"><?php esc_html_e( 'Visitors choose their language. A language URL opened directly takes precedence over the remembered preference.', 'translateall-client' ); ?></p>
					<div class="lt-form-actions"><button class="lt-button" type="submit"><?php esc_html_e( 'Save language preference', 'translateall-client' ); ?></button></div>
				</form>
			</section>
		</div>
		<?php ledtranslate_admin_footer(); ?>
	</div>
	<?php
}

add_action( 'wp_enqueue_scripts', static function () {
	if ( count( ledtranslate_languages() ) <= 4 ) { return; }
	wp_register_style( 'ledtranslate-switcher', false, array(), LEDTRANSLATE_VERSION );
	wp_enqueue_style( 'ledtranslate-switcher' );
	wp_add_inline_style( 'ledtranslate-switcher', '.lt-language-select{position:relative}.lt-language-select summary{cursor:pointer}.lt-language-select .lt-language-options{position:absolute;z-index:1001;inset-inline-end:0;min-width:10rem;max-height:55vh;overflow:auto;background:#fff;color:#202020;border:1px solid #e3ded6;border-radius:8px;box-shadow:0 8px 20px #0002;padding:.35rem}.lt-language-options a{display:block;padding:.45rem .65rem;white-space:nowrap}.lt-language-options a[aria-current=page]{font-weight:700}' );
} );
