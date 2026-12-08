<?php
/**
 * AI assistant access (MCP) through the WordPress Abilities API.
 *
 * Fillnova registers "abilities" (list forms, create a form, read entries…).
 * The official MCP Adapter plugin exposes them to AI clients such as Claude,
 * ChatGPT, Cursor or VS Code. Everything is off until the site owner turns it
 * on, every call runs as a signed-in WordPress user with the Fillnova
 * capability, and reading entries, editing and deleting each need their own
 * switch (least privilege).
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fillnova_MCP
 */
class Fillnova_MCP {

	const ADAPTER = 'mcp-adapter/mcp-adapter.php';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
		add_action( 'mcp_adapter_init', array( __CLASS__, 'server' ) );
		add_action( 'fillnova_settings_after_mcp', array( __CLASS__, 'settings_panel' ) );
	}

	/**
	 * Is the feature on?
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) fillnova_get_setting( 'mcp_enabled' );
	}

	/**
	 * Capability for all abilities.
	 *
	 * @return string
	 */
	protected static function cap() {
		return apply_filters( 'fillnova_capability', 'manage_options' );
	}

	/**
	 * Ability category.
	 */
	public static function category() {
		if ( ! function_exists( 'wp_register_ability_category' ) || ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( 'fillnova' ) ) ) {
			return;
		}
		wp_register_ability_category(
			'fillnova',
			array(
				'label'       => __( 'Fillnova forms', 'fillnova' ),
				'description' => __( 'Create and manage Fillnova forms and read their entries.', 'fillnova' ),
			)
		);
	}

	/**
	 * Ability definitions: name => [ label, description, group, input props, callback, annotations ].
	 * group: read | entries | write | delete.
	 *
	 * @return array
	 */
	protected static function definitions() {
		$id = array(
			'type'        => 'integer',
			'description' => 'Form ID.',
			'minimum'     => 1,
		);
		return array(
			'list-forms'           => array( __( 'List forms', 'fillnova' ), __( 'Lists Fillnova forms with ID, title, status, style and entry count.', 'fillnova' ), 'read', array( 'search' => array( 'type' => 'string', 'description' => 'Optional text to search in form titles.' ) ), 'list_forms' ),
			'get-form'             => array( __( 'Get a form', 'fillnova' ), __( 'Returns one form with all its fields and settings.', 'fillnova' ), 'read', array( 'form_id' => $id ), 'get_form', array( 'form_id' ) ),
			'get-embed-code'       => array( __( 'Get embed code', 'fillnova' ), __( 'Returns the shortcode, direct link and iFrame code for a form.', 'fillnova' ), 'read', array( 'form_id' => $id ), 'embed', array( 'form_id' ) ),
			'get-form-stats'       => array( __( 'Get form stats', 'fillnova' ), __( 'Returns entry counts (total, unread) and the date of the latest entry. No personal data.', 'fillnova' ), 'read', array( 'form_id' => $id ), 'stats', array( 'form_id' ) ),
			'list-templates'       => array( __( 'List templates', 'fillnova' ), __( 'Lists the ready-made form templates.', 'fillnova' ), 'read', array(), 'templates' ),
			'create-form'          => array( __( 'Create a form', 'fillnova' ), __( 'Creates a new draft form from a template ID, from a plain-language description (uses one Fillnova AI form), or from a list of fields.', 'fillnova' ), 'write', array( 'title' => array( 'type' => 'string' ), 'template' => array( 'type' => 'string', 'description' => 'Template ID from list-templates.' ), 'description' => array( 'type' => 'string', 'description' => 'Describe the form; Fillnova AI builds it.' ), 'fields' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ), 'description' => 'Field objects: {type, label, required, options:[{label,value}]}.' ), 'settings' => array( 'type' => 'object' ) ), 'create_form' ),
			'update-form'          => array( __( 'Update a form', 'fillnova' ), __( 'Changes a form’s title, fields, settings or status (publish / draft).', 'fillnova' ), 'write', array( 'form_id' => $id, 'title' => array( 'type' => 'string' ), 'fields' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ), 'settings' => array( 'type' => 'object' ), 'status' => array( 'type' => 'string', 'enum' => array( 'publish', 'draft' ) ) ), 'update_form', array( 'form_id' ) ),
			'duplicate-form'       => array( __( 'Duplicate a form', 'fillnova' ), __( 'Makes a copy of a form (without entries).', 'fillnova' ), 'write', array( 'form_id' => $id ), 'duplicate_form', array( 'form_id' ) ),
			'list-entries'         => array( __( 'List entries', 'fillnova' ), __( 'Lists submitted entries of a form, newest first.', 'fillnova' ), 'entries', array( 'form_id' => $id, 'page' => array( 'type' => 'integer', 'minimum' => 1 ), 'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ), 'search' => array( 'type' => 'string' ) ), 'list_entries', array( 'form_id' ) ),
			'get-entry'            => array( __( 'Get an entry', 'fillnova' ), __( 'Returns one entry with its answers.', 'fillnova' ), 'entries', array( 'entry_id' => array( 'type' => 'integer', 'minimum' => 1 ) ), 'get_entry', array( 'entry_id' ) ),
			'delete-form'          => array( __( 'Delete a form', 'fillnova' ), __( 'Permanently deletes a form and all its entries.', 'fillnova' ), 'delete', array( 'form_id' => $id ), 'delete_form', array( 'form_id' ) ),
			'delete-entry'         => array( __( 'Delete an entry', 'fillnova' ), __( 'Permanently deletes one entry.', 'fillnova' ), 'delete', array( 'entry_id' => array( 'type' => 'integer', 'minimum' => 1 ) ), 'delete_entry', array( 'entry_id' ) ),
		);
	}

	/**
	 * Is a group allowed right now?
	 *
	 * @param string $group Group.
	 * @return bool
	 */
	public static function group_allowed( $group ) {
		if ( ! self::enabled() ) {
			return false;
		}
		switch ( $group ) {
			case 'entries':
				return (bool) fillnova_get_setting( 'mcp_entries' );
			case 'write':
				return (bool) fillnova_get_setting( 'mcp_write' );
			case 'delete':
				return (bool) fillnova_get_setting( 'mcp_delete' );
		}
		return true;
	}

	/**
	 * Register abilities (only those allowed by the switches).
	 */
	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) || ! self::enabled() ) {
			return;
		}
		foreach ( self::definitions() as $name => $d ) {
			if ( ! self::group_allowed( $d[2] ) ) {
				continue;
			}
			$group    = $d[2];
			$callback = $d[4];
			wp_register_ability(
				'fillnova/' . $name,
				array(
					'label'               => $d[0],
					'description'         => $d[1],
					'category'            => 'fillnova',
					'input_schema'        => array(
						'type'                 => 'object',
						'properties'           => $d[3] ? $d[3] : new stdClass(),
						'required'             => isset( $d[5] ) ? $d[5] : array(),
						'additionalProperties' => false,
					),
					'output_schema'       => array( 'type' => 'object' ),
					'permission_callback' => function () use ( $group ) {
						return current_user_can( self::cap() ) && self::group_allowed( $group );
					},
					'execute_callback'    => function ( $input = array() ) use ( $callback ) {
						$input = is_array( $input ) ? $input : array();
						$out   = call_user_func( array( __CLASS__, 'do_' . $callback ), $input );
						do_action( 'fillnova_mcp_ability_executed', $callback, $input, is_wp_error( $out ) );
						return $out;
					},
					'meta'                => array(
						'show_in_rest' => true,
						'public'       => true,
						'mcp'          => array( 'public' => true ),
						'annotations'  => array(
							'readonly'    => in_array( $group, array( 'read', 'entries' ), true ),
							'destructive' => 'delete' === $group,
							'idempotent'  => in_array( $group, array( 'read', 'entries', 'delete' ), true ),
						),
					),
				)
			);
		}
	}

	/**
	 * Own MCP server "fillnova" when the MCP Adapter plugin is active.
	 *
	 * @param object $adapter Adapter.
	 */
	public static function server( $adapter ) {
		if ( ! self::enabled() || ! is_object( $adapter ) || ! method_exists( $adapter, 'create_server' ) || ! function_exists( 'wp_get_abilities' ) ) {
			return;
		}
		$transport = class_exists( '\\WP\\MCP\\Transport\\HttpTransport' ) ? '\\WP\\MCP\\Transport\\HttpTransport' : ( class_exists( '\\WP\\MCP\\Transport\\Http\\RestTransport' ) ? '\\WP\\MCP\\Transport\\Http\\RestTransport' : '' );
		$errors    = 'WP\\MCP\\Infrastructure\\ErrorHandling\\NullMcpErrorHandler';
		$observe   = 'WP\\MCP\\Infrastructure\\Observability\\NullMcpObservabilityHandler';
		if ( ! $transport || ! class_exists( $errors ) || ! class_exists( $observe ) ) {
			return;
		}
		$tools = array();
		foreach ( wp_get_abilities() as $ability ) {
			if ( is_object( $ability ) && method_exists( $ability, 'get_name' ) && 0 === strpos( $ability->get_name(), 'fillnova/' ) ) {
				$tools[] = $ability->get_name();
			}
		}
		if ( ! $tools ) {
			return;
		}
		try {
			$adapter->create_server(
				'fillnova',
				'fillnova/v1',
				'mcp',
				__( 'Fillnova MCP Server', 'fillnova' ),
				__( 'Create and manage Fillnova forms.', 'fillnova' ),
				FILLNOVA_VERSION,
				array( $transport ),
				$errors,
				$observe,
				$tools,
				array(),
				array(),
				function () {
					return is_user_logged_in() && current_user_can( self::cap() );
				}
			);
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- An incompatible adapter must never break the site.
		}
	}

	/* ------------------------------------------------------------------ */
	/* Ability callbacks                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Short form summary.
	 *
	 * @param WP_Post $p Post.
	 * @return array
	 */
	protected static function summary( $p ) {
		$form = Fillnova_Forms::get( $p->ID );
		return array(
			'id'      => (int) $p->ID,
			'title'   => $p->post_title,
			'status'  => $p->post_status,
			'style'   => $form ? $form['settings']['mode'] : 'standard',
			'fields'  => $form ? count( $form['fields'] ) : 0,
			'entries' => Fillnova_Entries::count( $p->ID ),
			'updated' => mysql_to_rfc3339( $p->post_modified_gmt ),
		);
	}

	/**
	 * Load a form or fail.
	 *
	 * @param array $in Input.
	 * @return array|WP_Error
	 */
	protected static function form( $in ) {
		$form = isset( $in['form_id'] ) ? Fillnova_Forms::get( absint( $in['form_id'] ) ) : null;
		return $form ? $form : new WP_Error( 'fillnova_not_found', __( 'Form not found.', 'fillnova' ) );
	}

	/**
	 * List forms.
	 *
	 * @param array $in Input.
	 * @return array
	 */
	public static function do_list_forms( $in ) {
		$q   = isset( $in['search'] ) ? (string) $in['search'] : '';
		$out = array();
		foreach ( Fillnova_Forms::all() as $p ) {
			if ( '' === $q || false !== stripos( $p->post_title, $q ) ) {
				$out[] = self::summary( $p );
			}
		}
		return array( 'forms' => $out );
	}

	/**
	 * Get form.
	 *
	 * @param array $in Input.
	 * @return array|WP_Error
	 */
	public static function do_get_form( $in ) {
		return self::form( $in );
	}

	/**
	 * Embed code.
	 *
	 * @param array $in Input.
	 * @return array|WP_Error
	 */
	public static function do_embed( $in ) {
		$form = self::form( $in );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		return array(
			'shortcode' => '[fillnova id="' . $form['id'] . '"]',
			'link'      => Fillnova_Share::url( $form['id'] ),
			'iframe'    => Fillnova_Share::iframe_code( $form['id'] ),
		);
	}

	/**
	 * Stats.
	 *
	 * @param array $in Input.
	 * @return array|WP_Error
	 */
	public static function do_stats( $in ) {
		$form = self::form( $in );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$latest = Fillnova_Entries::query(
			array(
				'form_id'  => $form['id'],
				'per_page' => 1,
			)
		);
		return array(
			'form_id'      => $form['id'],
			'entries'      => Fillnova_Entries::count( $form['id'] ),
			'unread'       => Fillnova_Entries::count( $form['id'], 'unread' ),
			'latest_entry' => ! empty( $latest['items'][0]['created_at'] ) ? $latest['items'][0]['created_at'] : null,
		);
	}

	/**
	 * Templates.
	 *
	 * @return array
	 */
	public static function do_templates() {
		$out = array();
		foreach ( Fillnova_Templates::catalog() as $t ) {
			$out[] = array(
				'id'          => $t['id'],
				'name'        => $t['name'],
				'category'    => $t['category'],
				'description' => $t['description'],
				'fields'      => $t['count'],
				'pro'         => $t['pro'],
			);
		}
		return array( 'templates' => $out );
	}

	/**
	 * Create a draft form.
	 *
	 * @param array $in Input.
	 * @return array|WP_Error
	 */
	public static function do_create_form( $in ) {
		$data = null;
		if ( ! empty( $in['template'] ) ) {
			$data = Fillnova_Templates::get( sanitize_key( $in['template'] ) );
			if ( ! $data ) {
				return new WP_Error( 'fillnova_template', __( 'Template not found. Use list-templates to see the IDs.', 'fillnova' ) );
			}
			$data = array(
				'title'    => $data['name'],
				'fields'   => $data['fields'],
				'settings' => isset( $data['settings'] ) ? $data['settings'] : array(),
			);
		} elseif ( ! empty( $in['description'] ) ) {
			$data = Fillnova_AI::generate( (string) $in['description'] );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
		} elseif ( ! empty( $in['fields'] ) && is_array( $in['fields'] ) ) {
			$data = array(
				'fields'   => $in['fields'],
				'settings' => isset( $in['settings'] ) && is_array( $in['settings'] ) ? $in['settings'] : array(),
			);
		} else {
			return new WP_Error( 'fillnova_input', __( 'Give a template ID, a description or a list of fields.', 'fillnova' ) );
		}
		$id = Fillnova_Forms::save(
			array(
				'title'    => ! empty( $in['title'] ) ? (string) $in['title'] : ( isset( $data['title'] ) ? $data['title'] : '' ),
				'fields'   => isset( $data['fields'] ) ? $data['fields'] : array(),
				'settings' => isset( $data['settings'] ) ? $data['settings'] : array(),
				'status'   => 'draft',
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$form              = Fillnova_Forms::get( $id );
		$form['edit_link'] = admin_url( 'admin.php?page=fillnova-builder&id=' . $id );
		return $form;
	}

	/**
	 * Update form.
	 *
	 * @param array $in Input.
	 * @return array|WP_Error
	 */
	public static function do_update_form( $in ) {
		$form = self::form( $in );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$id = Fillnova_Forms::save(
			array(
				'id'       => $form['id'],
				'title'    => isset( $in['title'] ) ? (string) $in['title'] : $form['title'],
				'fields'   => isset( $in['fields'] ) && is_array( $in['fields'] ) ? $in['fields'] : $form['fields'],
				'settings' => isset( $in['settings'] ) && is_array( $in['settings'] ) ? array_merge( $form['settings'], $in['settings'] ) : $form['settings'],
				'status'   => isset( $in['status'] ) ? $in['status'] : $form['status'],
			)
		);
		return is_wp_error( $id ) ? $id : Fillnova_Forms::get( $id );
	}

	/**
	 * Duplicate.
	 *
	 * @param array $in Input.
	 * @return array|WP_Error
	 */
	public static function do_duplicate_form( $in ) {
		$form = self::form( $in );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$new = Fillnova_Forms::duplicate( $form['id'] );
		return is_wp_error( $new ) ? $new : array( 'form_id' => (int) $new );
	}

	/**
	 * Entries.
	 *
	 * @param array $in Input.
	 * @return array|WP_Error
	 */
	public static function do_list_entries( $in ) {
		$form = self::form( $in );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$res = Fillnova_Entries::query(
			array(
				'form_id'  => $form['id'],
				'page'     => isset( $in['page'] ) ? max( 1, absint( $in['page'] ) ) : 1,
				'per_page' => isset( $in['per_page'] ) ? min( 50, max( 1, absint( $in['per_page'] ) ) ) : 20,
				'search'   => isset( $in['search'] ) ? sanitize_text_field( $in['search'] ) : '',
			)
		);
		return array(
			'total'   => $res['total'],
			'entries' => array_map( array( __CLASS__, 'entry_out' ), $res['items'] ),
		);
	}

	/**
	 * Entry for output (no IP / user agent).
	 *
	 * @param array $e Entry.
	 * @return array
	 */
	protected static function entry_out( $e ) {
		return array(
			'id'         => (int) $e['id'],
			'form_id'    => (int) $e['form_id'],
			'status'     => $e['status'],
			'created_at' => $e['created_at'],
			'answers'    => isset( $e['data'] ) ? $e['data'] : array(),
		);
	}

	/**
	 * One entry.
	 *
	 * @param array $in Input.
	 * @return array|WP_Error
	 */
	public static function do_get_entry( $in ) {
		$e = isset( $in['entry_id'] ) ? Fillnova_Entries::get( absint( $in['entry_id'] ) ) : null;
		return $e ? self::entry_out( $e ) : new WP_Error( 'fillnova_not_found', __( 'Entry not found.', 'fillnova' ) );
	}

	/**
	 * Delete form.
	 *
	 * @param array $in Input.
	 * @return array|WP_Error
	 */
	public static function do_delete_form( $in ) {
		$form = self::form( $in );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		Fillnova_Forms::delete( $form['id'] );
		return array( 'deleted' => true );
	}

	/**
	 * Delete entry.
	 *
	 * @param array $in Input.
	 * @return array|WP_Error
	 */
	public static function do_delete_entry( $in ) {
		$e = isset( $in['entry_id'] ) ? Fillnova_Entries::get( absint( $in['entry_id'] ) ) : null;
		if ( ! $e ) {
			return new WP_Error( 'fillnova_not_found', __( 'Entry not found.', 'fillnova' ) );
		}
		Fillnova_Entries::delete( $e['id'] );
		return array( 'deleted' => true );
	}

	/* ------------------------------------------------------------------ */
	/* Settings panel                                                      */
	/* ------------------------------------------------------------------ */

	/**
	 * Status, install steps and client configuration.
	 */
	public static function settings_panel() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$abilities = function_exists( 'wp_register_ability' );
		$installed = file_exists( WP_PLUGIN_DIR . '/' . self::ADAPTER );
		$active    = is_plugin_active( self::ADAPTER );
		$count     = 0;
		foreach ( self::definitions() as $d ) {
			$count += self::group_allowed( $d[2] ) ? 1 : 0;
		}
		$endpoint = rest_url( 'fillnova/v1/mcp' );
		$checks   = array(
			array( $abilities, __( 'WordPress Abilities API (WordPress 6.9 or newer)', 'fillnova' ) ),
			array( $active, $installed ? __( 'MCP Adapter plugin is active', 'fillnova' ) : __( 'MCP Adapter plugin installed and active', 'fillnova' ) ),
			array( self::enabled(), __( 'AI assistants allowed (switch above)', 'fillnova' ) ),
		);
		?>
		<div class="fy-mcp">
			<h3><?php esc_html_e( 'Status', 'fillnova' ); ?></h3>
			<ul class="fy-mcp-checks">
				<?php foreach ( $checks as $c ) : ?>
					<li class="<?php echo $c[0] ? 'is-ok' : 'is-todo'; ?>"><span class="dashicons dashicons-<?php echo $c[0] ? 'yes-alt' : 'marker'; ?>"></span><?php echo esc_html( $c[1] ); ?></li>
				<?php endforeach; ?>
			</ul>
			<?php /* translators: %d: number of abilities */ ?>
			<p class="fy-help"><?php echo esc_html( sprintf( _n( '%d Fillnova ability is available to AI assistants.', '%d Fillnova abilities are available to AI assistants.', $count, 'fillnova' ), $count ) ); ?></p>

			<?php if ( ! $active ) : ?>
				<h3><?php esc_html_e( 'Install the MCP Adapter', 'fillnova' ); ?></h3>
				<p class="fy-help"><?php esc_html_e( 'The official MCP Adapter connects compatible AI clients to WordPress abilities.', 'fillnova' ); ?></p>
				<ol class="fy-mcp-steps">
					<li><?php echo wp_kses_post( sprintf( /* translators: %s: link */ __( 'Download the latest %s release (the zip file).', 'fillnova' ), '<a href="https://github.com/WordPress/mcp-adapter/releases/latest" target="_blank" rel="noopener">MCP Adapter</a>' ) ); ?></li>
					<li><?php esc_html_e( 'Open Plugins → Add New Plugin → Upload Plugin.', 'fillnova' ); ?></li>
					<li><?php esc_html_e( 'Install and activate the uploaded plugin, then come back here.', 'fillnova' ); ?></li>
				</ol>
			<?php endif; ?>

			<h3><?php esc_html_e( 'Connect your AI client', 'fillnova' ); ?></h3>
			<ol class="fy-mcp-steps">
				<li><?php echo wp_kses_post( sprintf( /* translators: %s: profile link */ __( 'Create an Application Password in %s (Users → Profile → Application Passwords).', 'fillnova' ), '<a href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">' . esc_html__( 'your profile', 'fillnova' ) . '</a>' ) ); ?></li>
				<li><?php esc_html_e( 'Add this to your AI client’s MCP settings (Claude Desktop, Cursor, VS Code…) and replace the username and password:', 'fillnova' ); ?></li>
			</ol>
			<?php
			$config = array(
				'mcpServers' => array(
					'fillnova' => array(
						'command' => 'npx',
						'args'    => array( '-y', '@automattic/mcp-wordpress-remote@latest' ),
						'env'     => array(
							'WP_API_URL'      => $endpoint,
							'WP_API_USERNAME' => 'your-wordpress-username',
							'WP_API_PASSWORD' => 'your-application-password',
						),
					),
				),
			);
			?>
			<div class="fy-mcp-code"><textarea readonly rows="12"><?php echo esc_textarea( wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea><button type="button" class="fy-btn fy-btn-sm fy-copy" data-copy="<?php echo esc_attr( wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?>"><?php esc_html_e( 'Copy', 'fillnova' ); ?></button></div>
			<p class="fy-help"><?php esc_html_e( 'Try asking: “List my Fillnova forms”, “Create a draft contact form for a bakery”, or “How many entries did my survey get this week?”.', 'fillnova' ); ?></p>
			<p class="fy-help"><strong><?php esc_html_e( 'Security:', 'fillnova' ); ?></strong> <?php esc_html_e( 'AI clients sign in as a WordPress user and can only do what that user may do in Fillnova. Reading entries, editing and deleting are off until you switch them on. New forms are always drafts.', 'fillnova' ); ?></p>
		</div>
		<?php
	}
}
