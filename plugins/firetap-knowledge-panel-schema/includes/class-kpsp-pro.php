<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'KPSP_Pro' ) ) {
	class KPSP_Pro {
		const OPTION_TEMPLATES = 'kpsp_pro_templates';
		const OPTION_ENTITIES  = 'kpsp_pro_entities';
		const OPTION_SETTINGS  = 'kpsp_pro_settings';
		const OPTION_HISTORY   = 'kpsp_pro_history';

		/**
		 * @var KPSP_Pro|null
		 */
		private static $instance = null;

		public static function boot() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		private function __construct() {
			add_action( 'admin_menu', array( $this, 'register_submenus' ), 20 );
			add_action( 'admin_menu', array( $this, 'reorder_submenus' ), 999 );
			add_action( 'wp_ajax_kpsp_fetch_ai_models', array( $this, 'ajax_fetch_ai_models' ) );
			add_action( 'wp_ajax_kpsp_generate_search_copy', array( $this, 'ajax_generate_search_copy' ) );
			add_action( 'admin_post_kpsp_pro_save_template', array( $this, 'handle_save_template' ) );
			add_action( 'admin_post_kpsp_pro_delete_template', array( $this, 'handle_delete_template' ) );
			add_action( 'admin_post_kpsp_pro_save_entity', array( $this, 'handle_save_entity' ) );
			add_action( 'admin_post_kpsp_pro_delete_entity', array( $this, 'handle_delete_entity' ) );
			add_action( 'admin_post_kpsp_pro_save_settings', array( $this, 'handle_save_settings' ) );
			add_action( 'admin_post_kpsp_pro_import_pack', array( $this, 'handle_import_pack' ) );
			add_action( 'admin_post_kpsp_pro_restore_snapshot', array( $this, 'handle_restore_snapshot' ) );
			add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
			add_action( 'save_post', array( $this, 'save_post_override' ) );
			add_filter( 'pre_get_document_title', array( $this, 'filter_document_title' ), 20 );
			add_action( 'wp_head', array( $this, 'output_meta_tags' ), 1 );
			add_filter( 'the_content', array( $this, 'render_ai_visibility_blocks' ), 25 );
			add_filter( 'kpsp_schema_graph', array( $this, 'extend_schema_graph' ), 10, 2 );
		}

		public function register_submenus() {
			add_submenu_page(
				'kpsp-schema-settings',
				'Schema Dashboard',
				'Dashboard',
				$this->get_feature_capability( 'dashboard' ),
				'kpsp-pro-dashboard',
				array( $this, 'render_dashboard_page' )
			);

			add_submenu_page(
				'kpsp-schema-settings',
				'Main Settings',
				'Main Settings',
				$this->get_feature_capability( 'settings' ),
				'kpsp-schema-settings',
				'kpsp_admin_page'
			);

			add_submenu_page(
				'kpsp-schema-settings',
				'Schema Templates',
				'Templates',
				$this->get_feature_capability( 'templates' ),
				'kpsp-pro-templates',
				array( $this, 'render_templates_page' )
			);

			add_submenu_page(
				'kpsp-schema-settings',
				'Schema Entities',
				'Entities',
				$this->get_feature_capability( 'entities' ),
				'kpsp-pro-entities',
				array( $this, 'render_entities_page' )
			);

			add_submenu_page(
				'kpsp-schema-settings',
				'Schema Validation',
				'Validation',
				$this->get_feature_capability( 'validation' ),
				'kpsp-pro-validation',
				array( $this, 'render_validation_page' )
			);

			add_submenu_page(
				'kpsp-schema-settings',
				'Schema Settings',
				'Settings',
				$this->get_feature_capability( 'settings' ),
				'kpsp-pro-settings',
				array( $this, 'render_settings_page' )
			);
		}

		public function reorder_submenus() {
			global $submenu;

			if ( empty( $submenu['kpsp-schema-settings'] ) || ! is_array( $submenu['kpsp-schema-settings'] ) ) {
				return;
			}

			$desired = array(
				'kpsp-pro-dashboard',
				'kpsp-schema-settings',
				'edit.php?post_type=faq_group',
				'edit.php?post_type=review_group',
				'kpsp-pro-templates',
				'kpsp-pro-entities',
				'kpsp-pro-validation',
				'kpsp-pro-settings',
			);

			$indexed = array();
			foreach ( $submenu['kpsp-schema-settings'] as $item ) {
				if ( isset( $item[2] ) ) {
					$indexed[ $item[2] ] = $item;
				}
			}

			$ordered = array();
			foreach ( $desired as $slug ) {
				if ( isset( $indexed[ $slug ] ) ) {
					$ordered[] = $indexed[ $slug ];
					unset( $indexed[ $slug ] );
				}
			}

			foreach ( $indexed as $item ) {
				$ordered[] = $item;
			}

			$submenu['kpsp-schema-settings'] = $ordered;
		}

		public function render_templates_page() {
			if ( ! $this->can_access_feature( 'templates' ) ) {
				return;
			}

			$templates    = $this->get_templates();
			$template_id  = isset( $_GET['template_id'] ) ? sanitize_key( wp_unslash( $_GET['template_id'] ) ) : '';
			$preset_key   = isset( $_GET['preset'] ) ? sanitize_key( wp_unslash( $_GET['preset'] ) ) : '';
			$rule_preset  = isset( $_GET['rule_preset'] ) ? sanitize_key( wp_unslash( $_GET['rule_preset'] ) ) : '';
			$current      = $template_id ? $this->get_template( $template_id ) : $this->get_empty_template();
			if ( ! $template_id && $preset_key ) {
				$current = $this->get_preset_template( $preset_key );
			}
			if ( ! $template_id && $rule_preset ) {
				$current['conditions'] = $this->get_condition_preset( $rule_preset );
			}
			$preview      = $this->build_template_node( $current, $this->get_preview_post() );
			$preview_json = ! empty( $preview ) ? wp_json_encode( $preview, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '';

			$this->render_shell_start( 'Templates', 'Reusable schema templates with field mapping, conditions, preview, entity linking, and one-click starter presets.' );
			$this->render_notice();
			?>
			<div class="kpsp-pro-card">
				<div class="kpsp-pro-section-head">
					<div>
						<h2>Prebuilt Templates</h2>
						<p>Start from a ready-made schema structure and then fine-tune the fields only where needed.</p>
					</div>
				</div>
				<div class="kpsp-pro-preset-grid">
					<?php foreach ( $this->get_preset_templates() as $key => $preset ) : ?>
						<a class="kpsp-pro-preset" href="<?php echo esc_url( admin_url( 'admin.php?page=kpsp-pro-templates&preset=' . rawurlencode( $key ) ) ); ?>">
							<span class="dashicons <?php echo esc_attr( $preset['icon'] ); ?>"></span>
							<strong><?php echo esc_html( $preset['name'] ); ?></strong>
							<em><?php echo esc_html( $preset['type'] ); ?></em>
							<small><?php echo esc_html( $preset['description'] ); ?></small>
						</a>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="kpsp-pro-grid">
				<div class="kpsp-pro-card">
					<div class="kpsp-pro-section-head">
						<div>
							<h2>Saved Templates</h2>
							<p>Your reusable schema library for advanced assignments and overrides.</p>
						</div>
						<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=kpsp-pro-templates' ) ); ?>">New Blank Template</a>
					</div>
					<table class="widefat striped">
						<thead>
							<tr><th>Name</th><th>Type</th><th>Status</th><th>Actions</th></tr>
						</thead>
						<tbody>
							<?php if ( empty( $templates ) ) : ?>
								<tr><td colspan="4">No templates yet.</td></tr>
							<?php else : ?>
								<?php foreach ( $templates as $template ) : ?>
									<tr>
										<td><?php echo esc_html( $template['name'] ); ?></td>
										<td><?php echo esc_html( $template['type'] ); ?></td>
										<td><?php echo esc_html( $template['status'] ); ?></td>
										<td>
											<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=kpsp-pro-templates&template_id=' . rawurlencode( $template['id'] ) ) ); ?>">Edit</a>
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
												<?php wp_nonce_field( 'kpsp_pro_delete_template' ); ?>
												<input type="hidden" name="action" value="kpsp_pro_delete_template">
												<input type="hidden" name="template_id" value="<?php echo esc_attr( $template['id'] ); ?>">
												<button type="submit" class="button button-small">Delete</button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>

				<div class="kpsp-pro-card">
					<div class="kpsp-pro-section-head">
						<div>
							<h2><?php echo $current['id'] ? 'Edit Template' : 'Template Builder'; ?></h2>
							<p><?php echo $preset_key && ! $template_id ? 'Preset loaded. Review the fields below and save it as your own template.' : 'Build a schema template once and reuse it across matching pages.'; ?></p>
						</div>
					</div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'kpsp_pro_save_template' ); ?>
						<input type="hidden" name="action" value="kpsp_pro_save_template">
						<input type="hidden" name="template_id" value="<?php echo esc_attr( $current['id'] ); ?>">

						<div class="kpsp-pro-tabs">
							<button type="button" class="button button-secondary kpsp-pro-tab is-active" data-panel="general">General</button>
							<button type="button" class="button button-secondary kpsp-pro-tab" data-panel="fields">Fields</button>
							<button type="button" class="button button-secondary kpsp-pro-tab" data-panel="mapping">Mapping</button>
							<button type="button" class="button button-secondary kpsp-pro-tab" data-panel="conditions">Conditions</button>
							<button type="button" class="button button-secondary kpsp-pro-tab" data-panel="preview">Preview</button>
						</div>

						<div class="kpsp-pro-panel is-active" data-panel="general">
							<p><label>Name<br><input type="text" class="regular-text" name="name" value="<?php echo esc_attr( $current['name'] ); ?>"></label></p>
							<p><label>Schema Type<br><?php $this->render_type_select( 'type', $current['type'] ); ?></label></p>
							<p><label>Description<br><textarea class="large-text" rows="3" name="description"><?php echo esc_textarea( $current['description'] ); ?></textarea></label></p>
							<p><label>Status<br>
								<select name="status">
									<option value="publish" <?php selected( $current['status'], 'publish' ); ?>>Publish</option>
									<option value="draft" <?php selected( $current['status'], 'draft' ); ?>>Draft</option>
								</select>
							</label></p>
							<p><label>Linked Entities</label></p>
							<?php foreach ( $this->get_entity_link_fields() as $property ) : ?>
								<p><label><?php echo esc_html( $property ); ?><br><?php $this->render_entity_select( 'entities[' . $property . ']', $current['entities'][ $property ] ?? '' ); ?></label></p>
							<?php endforeach; ?>
						</div>

						<div class="kpsp-pro-panel" data-panel="fields">
							<?php foreach ( $this->get_fields_for_type( $current['type'] ) as $field ) : ?>
								<p><label><?php echo esc_html( $field ); ?><br><textarea class="large-text" rows="2" name="fields[<?php echo esc_attr( $field ); ?>]"><?php echo esc_textarea( $this->form_value( $current['fields'][ $field ] ?? '' ) ); ?></textarea></label></p>
							<?php endforeach; ?>
						</div>

						<div class="kpsp-pro-panel" data-panel="mapping">
							<p class="description">Use tokens like <code>{{site.name}}</code>, <code>{{site.url}}</code>, <code>{{post.title}}</code>, <code>{{post.content}}</code>, <code>{{post.excerpt}}</code>, <code>{{post.image}}</code>, <code>{{author.name}}</code>, <code>{{post.datePublished}}</code>, <code>{{post.dateModified}}</code>, <code>{{post.url}}</code>, <code>{{post.slug}}</code>, <code>{{post.type}}</code>, <code>{{post.id}}</code>, <code>{{meta.custom_key}}</code>, Woo tokens like <code>{{woo.price}}</code>, <code>{{woo.currency}}</code>, <code>{{woo.sku}}</code>, <code>{{woo.gtin}}</code>, <code>{{woo.stock}}</code>, and entity tokens like <code>{{entity.ent_xxx.url}}</code>.</p>
							<?php foreach ( $this->get_fields_for_type( $current['type'] ) as $field ) : ?>
								<p><label><?php echo esc_html( $field ); ?><br><input type="text" class="large-text" name="mapping[<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( $current['mapping'][ $field ] ?? '' ); ?>"></label></p>
							<?php endforeach; ?>
						</div>

						<div class="kpsp-pro-panel" data-panel="conditions">
							<p><label>Include match mode<br>
								<select name="conditions[mode]">
									<option value="all" <?php selected( $current['conditions']['mode'], 'all' ); ?>>All rules must match</option>
									<option value="any" <?php selected( $current['conditions']['mode'], 'any' ); ?>>Any rule may match</option>
								</select>
							</label></p>
							<h3>Rule Presets</h3>
							<p class="description">Quick-start common assignment patterns for service pages, editorial content, product pages, videos, and local landing pages.</p>
							<div class="kpsp-pro-preset-grid">
								<?php foreach ( $this->get_condition_presets() as $condition_key => $condition_preset ) : ?>
									<a class="kpsp-pro-preset" href="<?php echo esc_url( admin_url( 'admin.php?page=kpsp-pro-templates&rule_preset=' . rawurlencode( $condition_key ) . ( $preset_key ? '&preset=' . rawurlencode( $preset_key ) : '' ) ) ); ?>">
										<span class="dashicons <?php echo esc_attr( $condition_preset['icon'] ); ?>"></span>
										<strong><?php echo esc_html( $condition_preset['name'] ); ?></strong>
										<small><?php echo esc_html( $condition_preset['description'] ); ?></small>
									</a>
								<?php endforeach; ?>
							</div>
							<p class="description">For custom taxonomy rules, use <code>taxonomy:term-slug</code>. For meta checks, enter the meta key name. Featured image rules use <code>1</code> for yes and <code>0</code> for no.</p>
							<h3>Include Rules</h3>
							<?php $this->render_rules_editor( $current['conditions']['include'], 'conditions[include]' ); ?>
							<h3>Exclude Rules</h3>
							<?php $this->render_rules_editor( $current['conditions']['exclude'], 'conditions[exclude]' ); ?>
						</div>

						<div class="kpsp-pro-panel" data-panel="preview">
							<textarea class="large-text code kpsp-pro-preview" rows="18" readonly><?php echo esc_textarea( $preview_json ); ?></textarea>
							<p><button type="button" class="button kpsp-pro-copy">Copy JSON-LD</button></p>
						</div>

						<?php submit_button( $current['id'] ? 'Update Template' : 'Create Template' ); ?>
					</form>
				</div>
			</div>
			<?php
			$this->render_shell_end();
		}

		public function render_entities_page() {
			if ( ! $this->can_access_feature( 'entities' ) ) {
				return;
			}

			$entities   = $this->get_entities();
			$entity_id  = isset( $_GET['entity_id'] ) ? sanitize_key( wp_unslash( $_GET['entity_id'] ) ) : '';
			$current    = $entity_id ? $this->get_entity( $entity_id ) : $this->get_empty_entity();

			$this->render_shell_start( 'Entities', 'Link organizations, people, and brands using reusable entities with @id references.' );
			$this->render_notice();
			?>
			<div class="kpsp-pro-grid">
				<div class="kpsp-pro-card">
					<h2>Saved Entities</h2>
					<table class="widefat striped">
						<thead><tr><th>Name</th><th>Type</th><th>Actions</th></tr></thead>
						<tbody>
							<?php if ( empty( $entities ) ) : ?>
								<tr><td colspan="3">No entities yet.</td></tr>
							<?php else : ?>
								<?php foreach ( $entities as $entity ) : ?>
									<tr>
										<td><?php echo esc_html( $entity['name'] ); ?></td>
										<td><?php echo esc_html( $entity['type'] ); ?></td>
										<td>
											<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=kpsp-pro-entities&entity_id=' . rawurlencode( $entity['id'] ) ) ); ?>">Edit</a>
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
												<?php wp_nonce_field( 'kpsp_pro_delete_entity' ); ?>
												<input type="hidden" name="action" value="kpsp_pro_delete_entity">
												<input type="hidden" name="entity_id" value="<?php echo esc_attr( $entity['id'] ); ?>">
												<button type="submit" class="button button-small">Delete</button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>

				<div class="kpsp-pro-card">
					<h2><?php echo $current['id'] ? 'Edit Entity' : 'New Entity'; ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'kpsp_pro_save_entity' ); ?>
						<input type="hidden" name="action" value="kpsp_pro_save_entity">
						<input type="hidden" name="entity_id" value="<?php echo esc_attr( $current['id'] ); ?>">
						<p><label>Name<br><input type="text" class="regular-text" name="name" value="<?php echo esc_attr( $current['name'] ); ?>"></label></p>
						<p><label>Type<br>
							<select name="type">
								<?php foreach ( array( 'Organization', 'Person', 'Brand', 'Service', 'LocalBusiness', 'Place' ) as $type ) : ?>
									<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $current['type'], $type ); ?>><?php echo esc_html( $type ); ?></option>
								<?php endforeach; ?>
							</select>
						</label></p>
						<p><label>Description<br><textarea class="large-text" rows="3" name="description"><?php echo esc_textarea( $current['description'] ); ?></textarea></label></p>
						<p><label>URL<br><input type="url" class="large-text" name="properties[url]" value="<?php echo esc_attr( $current['properties']['url'] ); ?>"></label></p>
						<p><label>Image URL<br><input type="url" class="large-text" name="properties[image]" value="<?php echo esc_attr( $current['properties']['image'] ?? '' ); ?>"></label></p>
						<p><label>Expertise / Knows About<br><textarea class="large-text" rows="4" name="properties[knowsAbout]"><?php echo esc_textarea( $this->form_value( $current['properties']['knowsAbout'] ?? '' ) ); ?></textarea></label></p>
						<p><label>Area Served<br><textarea class="large-text" rows="4" name="properties[areaServed]"><?php echo esc_textarea( $this->form_value( $current['properties']['areaServed'] ?? '' ) ); ?></textarea></label></p>
						<p><label>sameAs URLs (one per line)<br><textarea class="large-text" rows="5" name="properties[sameAs]"><?php echo esc_textarea( $this->form_value( $current['properties']['sameAs'] ) ); ?></textarea></label></p>
						<p><label>Wikipedia URL<br><input type="url" class="large-text" name="properties[wikipedia]" value="<?php echo esc_attr( $current['properties']['wikipedia'] ); ?>"></label></p>
						<p><label>Wikidata URL<br><input type="url" class="large-text" name="properties[wikidata]" value="<?php echo esc_attr( $current['properties']['wikidata'] ); ?>"></label></p>
						<?php submit_button( $current['id'] ? 'Update Entity' : 'Create Entity' ); ?>
					</form>
				</div>
			</div>
			<?php
			$this->render_shell_end();
		}

		public function render_dashboard_page() {
			if ( ! $this->can_access_feature( 'dashboard' ) ) {
				return;
			}

			$force_refresh = isset( $_GET['kpsp_refresh'] ) && '1' === sanitize_key( wp_unslash( $_GET['kpsp_refresh'] ) );
			$dashboard     = $this->get_dashboard_audit( $force_refresh );
			$ai_visibility = $this->get_ai_visibility_audit_snapshot();
			$bot_access    = $this->get_bot_access_checker();
			$this->render_shell_start( 'Dashboard', 'Monitor schema coverage across your site, surface missing fields, and catch duplicate or conflicting markup before it becomes an SEO issue.' );
			$this->render_notice();
			?>
			<div class="kpsp-pro-grid">
				<div class="kpsp-pro-card">
					<div class="kpsp-pro-section-head">
						<div>
							<h2>Schema Health Overview</h2>
							<p><?php echo ! empty( $dashboard['is_live_audit'] ) ? 'Based on live JSON-LD discovered on selected public URLs.' : 'Fast overview loaded from local plugin data. Run a full audit when you want live URL diagnostics.'; ?></p>
						</div>
						<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=kpsp-pro-dashboard&kpsp_refresh=1' ) ); ?>"><?php echo ! empty( $dashboard['is_live_audit'] ) ? 'Refresh Audit' : 'Run Full Audit'; ?></a>
					</div>
					<?php if ( ! empty( $dashboard['generated_at'] ) ) : ?>
						<p class="description">Last updated: <?php echo esc_html( $this->format_snapshot_time( $dashboard['generated_at'] ) ); ?></p>
					<?php endif; ?>
					<div class="kpsp-pro-statgrid">
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $dashboard['summary']['urls_scanned'] ); ?></strong><span>URLs Scanned</span></div>
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $dashboard['summary']['urls_with_schema'] ); ?></strong><span>URLs With Schema</span></div>
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $dashboard['summary']['total_nodes'] ); ?></strong><span>Schema Nodes</span></div>
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $dashboard['summary']['urls_with_warnings'] ); ?></strong><span>URLs With Warnings</span></div>
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $dashboard['summary']['duplicate_conflicts'] ); ?></strong><span>Duplicate Conflicts</span></div>
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $dashboard['summary']['fetch_errors'] ); ?></strong><span>Fetch Errors</span></div>
					</div>
				</div>

				<div class="kpsp-pro-card">
					<h2>Type Coverage</h2>
					<?php if ( empty( $dashboard['type_counts'] ) ) : ?>
						<p>No schema types detected yet.</p>
					<?php else : ?>
						<div class="kpsp-pro-pilllist">
							<?php foreach ( $dashboard['type_counts'] as $type => $count ) : ?>
								<span class="kpsp-pro-pill"><?php echo esc_html( $type . ' (' . $count . ')' ); ?></span>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<div class="kpsp-pro-card">
				<div class="kpsp-pro-section-head">
					<div>
						<h2>URL Diagnostics</h2>
						<p>Warnings include missing required properties, duplicate <code>@id</code> values, and possible type conflicts.</p>
					</div>
				</div>
				<?php if ( empty( $dashboard['items'] ) ) : ?>
					<p>Full URL diagnostics are loaded on demand so the dashboard stays fast on hosted sites. Click <strong>Run Full Audit</strong> when you want live page checks.</p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr><th>URL</th><th>Status</th><th>Nodes</th><th>Warnings</th><th>Inspector</th></tr>
						</thead>
						<tbody>
							<?php foreach ( $dashboard['items'] as $item ) : ?>
								<tr>
									<td><a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noreferrer noopener"><?php echo esc_html( $item['url'] ); ?></a></td>
									<td><?php echo esc_html( $item['status'] ); ?></td>
									<td><?php echo esc_html( (string) $item['node_count'] ); ?></td>
									<td><?php echo ! empty( $item['warnings'] ) ? esc_html( implode( ' | ', array_slice( $item['warnings'], 0, 3 ) ) ) : 'No issues detected'; ?></td>
									<td><a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=kpsp-pro-validation&inspect_url=' . rawurlencode( $item['url'] ) ) ); ?>">Inspect</a></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
			<?php
			$this->render_shell_end();
		}

		public function render_validation_page() {
			if ( ! $this->can_access_feature( 'validation' ) ) {
				return;
			}

			$json           = isset( $_POST['kpsp_pro_json_input'] ) ? wp_unslash( $_POST['kpsp_pro_json_input'] ) : '';
			$inspect_url    = isset( $_REQUEST['inspect_url'] ) ? esc_url_raw( wp_unslash( $_REQUEST['inspect_url'] ) ) : '';
			$result         = null;
			$inspection     = null;
			if ( isset( $_POST['kpsp_pro_validate_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kpsp_pro_validate_nonce'] ) ), 'kpsp_pro_validate_json' ) ) {
				$result = $this->validate_json_text( $json );
			}
			if ( $inspect_url ) {
				$inspection = $this->inspect_url_schema( $inspect_url, true );
			}

			$this->render_shell_start( 'Validation', 'Inspect the live schema on any URL, validate raw JSON-LD, and review missing properties or duplicate conflicts from a single workspace.' );
			?>
			<div class="kpsp-pro-grid">
				<div class="kpsp-pro-card">
					<h2>URL Inspector</h2>
					<form method="get">
						<input type="hidden" name="page" value="kpsp-pro-validation">
						<p><label>Inspect URL<br><input type="url" class="large-text" name="inspect_url" value="<?php echo esc_attr( $inspect_url ); ?>" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>"></label></p>
						<?php submit_button( 'Inspect Live URL', 'secondary', 'submit', false ); ?>
					</form>
					<?php if ( is_array( $inspection ) ) : ?>
						<div class="kpsp-pro-result <?php echo empty( $inspection['error'] ) ? 'is-valid' : 'is-invalid'; ?>">
							<p><?php echo empty( $inspection['error'] ) ? esc_html( 'Fetched live JSON-LD from the URL successfully.' ) : esc_html( $inspection['error'] ); ?></p>
						</div>
						<?php if ( empty( $inspection['error'] ) ) : ?>
							<div class="kpsp-pro-statgrid">
								<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $inspection['node_count'] ); ?></strong><span>Nodes</span></div>
								<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) count( $inspection['diagnostics']['warnings'] ) ); ?></strong><span>Warnings</span></div>
								<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) count( $inspection['diagnostics']['duplicate_ids'] ) ); ?></strong><span>Duplicate IDs</span></div>
								<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) count( $inspection['diagnostics']['type_conflicts'] ) ); ?></strong><span>Type Conflicts</span></div>
								<div class="kpsp-pro-stat"><strong><?php echo esc_html( empty( $inspection['diagnostics']['warnings'] ) ? 'Ready' : 'Review' ); ?></strong><span>Rich Result Readiness</span></div>
							</div>
							<?php if ( ! empty( $inspection['diagnostics']['warnings'] ) ) : ?>
								<h3>Warnings</h3>
								<div class="kpsp-pro-listbox">
									<?php foreach ( $inspection['diagnostics']['warnings'] as $warning ) : ?>
										<div class="kpsp-pro-listitem"><?php echo esc_html( $warning ); ?></div>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
							<h3>Visual Graph Preview</h3>
							<?php $this->render_visual_graph_preview( $inspection['nodes'] ); ?>
							<h3>Discovered Nodes</h3>
							<textarea class="large-text code kpsp-pro-preview" rows="18" readonly><?php echo esc_textarea( wp_json_encode( $inspection['nodes'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></textarea>
						<?php endif; ?>
					<?php endif; ?>
				</div>

				<div class="kpsp-pro-card">
					<h2>Raw JSON-LD Validator</h2>
					<form method="post">
						<?php wp_nonce_field( 'kpsp_pro_validate_json', 'kpsp_pro_validate_nonce' ); ?>
						<textarea class="large-text code" rows="18" name="kpsp_pro_json_input"><?php echo esc_textarea( $json ); ?></textarea>
						<?php submit_button( 'Validate JSON-LD', 'secondary', 'submit', false ); ?>
					</form>
					<?php if ( is_array( $result ) ) : ?>
						<div class="kpsp-pro-result <?php echo $result['valid'] ? 'is-valid' : 'is-invalid'; ?>">
							<?php if ( $result['valid'] ) : ?>
								<p>JSON is valid.</p>
							<?php else : ?>
								<p><?php echo esc_html( implode( ' | ', $result['errors'] ) ); ?></p>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
			<?php
			$this->render_shell_end();
		}

		public function render_settings_page() {
			if ( ! $this->can_access_feature( 'settings' ) ) {
				return;
			}

			$settings = $this->get_settings();
			$export   = wp_json_encode( $this->get_export_pack(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			$history  = $this->get_history();
			$ai_visibility = $this->get_ai_visibility_audit_snapshot();
			$this->render_shell_start( 'Settings', 'Advanced output controls for templates, entities, validation, and per-page schema settings.' );
			$this->render_notice();
			?>
			<div class="kpsp-pro-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'kpsp_pro_save_settings' ); ?>
					<input type="hidden" name="action" value="kpsp_pro_save_settings">
					<div class="kpsp-pro-section-head">
						<div>
							<h2>Core Controls</h2>
							<p>Set the main audit, duplication, and cache behavior for the schema engine.</p>
						</div>
					</div>
					<div class="kpsp-pro-settings-grid">
						<p><label><input type="checkbox" name="settings[enable_output]" value="1" <?php checked( $settings['enable_output'], '1' ); ?>> Enable advanced schema output</label></p>
						<p><label><input type="checkbox" name="settings[enable_meta_description]" value="1" <?php checked( $settings['enable_meta_description'], '1' ); ?>> <?php esc_html_e( 'Enable meta description output', 'firetap-knowledge-panel-schema' ); ?></label><br><span class="description"><?php esc_html_e( 'Off by default, including after upgrading. Turn on only if FireTap should supply your site\'s meta descriptions. Leave off when your theme or another SEO plugin supplies them. This also controls Open Graph and Twitter descriptions, including video pages; schema descriptions and SEO titles are unaffected.', 'firetap-knowledge-panel-schema' ); ?></span></p>
						<p><label><input type="checkbox" name="settings[duplicate_protection]" value="1" <?php checked( $settings['duplicate_protection'], '1' ); ?>> Prevent duplicate schema nodes by <code>@id</code></label></p>
						<p><label>Cache TTL (seconds)<br><input type="number" name="settings[cache_ttl]" value="<?php echo esc_attr( (string) $settings['cache_ttl'] ); ?>" min="0"></label></p>
						<p><label>Brand Title Color<br><input type="color" name="settings[brand_title_color]" value="<?php echo esc_attr( $settings['brand_title_color'] ); ?>"></label></p>
						<p><label>Brand Accent Color<br><input type="color" name="settings[brand_accent_color]" value="<?php echo esc_attr( $settings['brand_accent_color'] ); ?>"></label></p>
					</div>
					<hr>
					<div class="kpsp-pro-section-head">
						<div>
							<h2>Entity Confidence Defaults</h2>
							<p>Set the default organization, service, location, author, and topic relationships the plugin should use to enrich schema across the site. Individual pages can override these values.</p>
						</div>
					</div>
					<div class="kpsp-pro-settings-grid">
						<p><label><input type="checkbox" name="settings[entity_confidence_enabled]" value="1" <?php checked( $settings['entity_confidence_enabled'], '1' ); ?>> Enable entity confidence enrichment by default</label></p>
						<p><label>Primary Organization<br><?php $this->render_entity_select( 'settings[entity_confidence_org]', $settings['entity_confidence_org'] ); ?></label></p>
						<p><label>Primary Service<br><?php $this->render_entity_select( 'settings[entity_confidence_service]', $settings['entity_confidence_service'] ); ?></label></p>
						<p><label>Primary Location<br><?php $this->render_entity_select( 'settings[entity_confidence_location]', $settings['entity_confidence_location'] ); ?></label></p>
						<p><label>Primary Author / Expert<br><?php $this->render_entity_select( 'settings[entity_confidence_author]', $settings['entity_confidence_author'] ); ?></label></p>
						<p><label>Global Topic Signals<br><textarea class="large-text" rows="4" name="settings[entity_confidence_topics]" placeholder="personal injury&#10;compensation claims&#10;Manchester"><?php echo esc_textarea( $settings['entity_confidence_topics'] ); ?></textarea></label></p>
					</div>
					<?php $bot_access = $this->get_bot_access_checker(); ?>
					<div style="margin-top:18px;padding:18px;border:1px solid #dceafe;border-radius:18px;background:linear-gradient(180deg,#fff,#f8fbff);">
						<h3 style="margin-top:0;">Bot Access Checker</h3>
						<p style="margin-bottom:12px;">Use this quick checker to see whether major AI and search bots appear allowed or blocked by your current robots rules.</p>
						<div class="kpsp-pro-pilllist">
							<?php foreach ( $bot_access['bots'] as $bot_name => $bot_status ) : ?>
								<span class="kpsp-pro-pill"><?php echo esc_html( $bot_name . ': ' . ( $bot_status['allowed'] ? 'Allowed' : 'Blocked' ) ); ?></span>
							<?php endforeach; ?>
						</div>
					</div>
					<hr>
					<div class="kpsp-pro-section-head">
						<div>
							<h2>White Label</h2>
							<p>Choose the admin shell title and tagline shown in the modern sidebar.</p>
						</div>
					</div>
					<div class="kpsp-pro-settings-grid">
						<p><label>Sidebar Title<br><input type="text" class="regular-text" name="settings[white_label_name]" value="<?php echo esc_attr( $settings['white_label_name'] ); ?>" placeholder="Schema Settings"></label></p>
						<p><label>Sidebar Tagline<br><input type="text" class="large-text" name="settings[white_label_tagline]" value="<?php echo esc_attr( $settings['white_label_tagline'] ); ?>" placeholder="Manage templates, entities, validation, and page-level schema settings."></label></p>
					</div>
					<hr>
					<div class="kpsp-pro-section-head">
						<div>
							<h2>Feature Permissions</h2>
							<p>Assign safe capabilities per module so agencies and clients only access the areas they need.</p>
						</div>
					</div>
					<div class="kpsp-pro-settings-grid">
						<p><label>Dashboard Access<br><?php $this->render_capability_select( 'settings[dashboard_cap]', $settings['dashboard_cap'] ); ?></label></p>
						<p><label>Templates Access<br><?php $this->render_capability_select( 'settings[templates_cap]', $settings['templates_cap'] ); ?></label></p>
						<p><label>Entities Access<br><?php $this->render_capability_select( 'settings[entities_cap]', $settings['entities_cap'] ); ?></label></p>
						<p><label>Validation Access<br><?php $this->render_capability_select( 'settings[validation_cap]', $settings['validation_cap'] ); ?></label></p>
						<p><label>Settings Access<br><?php $this->render_capability_select( 'settings[settings_cap]', $settings['settings_cap'] ); ?></label></p>
					</div>
					<hr>
					<div class="kpsp-pro-section-head">
						<div>
							<h2>Global FAQ Style</h2>
							<p>Save one FAQ style preset here and reuse it in any FAQ Group by selecting <strong>Use Global FAQ Style</strong>.</p>
						</div>
					</div>
					<div class="kpsp-pro-settings-grid">
						<p><label>FAQ Title Color<br><input type="color" name="settings[faq_title_color]" value="<?php echo esc_attr( $settings['faq_title_color'] ); ?>"></label></p>
						<p><label>FAQ Answer Color<br><input type="color" name="settings[faq_answer_color]" value="<?php echo esc_attr( $settings['faq_answer_color'] ); ?>"></label></p>
						<p><label>FAQ Background<br><input type="color" name="settings[faq_background]" value="<?php echo esc_attr( $settings['faq_background'] ); ?>"></label></p>
						<p><label>FAQ Accent/Button Color<br><input type="color" name="settings[faq_accent_color]" value="<?php echo esc_attr( $settings['faq_accent_color'] ); ?>"></label></p>
						<p><label>FAQ Title Size<br><input type="text" name="settings[faq_title_size]" value="<?php echo esc_attr( $settings['faq_title_size'] ); ?>" placeholder="18px"></label></p>
						<p><label>FAQ Answer Size<br><input type="text" name="settings[faq_answer_size]" value="<?php echo esc_attr( $settings['faq_answer_size'] ); ?>" placeholder="15px"></label></p>
						<p><label>FAQ Read More After<br><input type="number" name="settings[faq_read_more_after]" value="<?php echo esc_attr( (string) $settings['faq_read_more_after'] ); ?>" min="1"></label></p>
					</div>
					<hr>
					<div class="kpsp-pro-section-head">
						<div>
							<h2>Commerce And Local Defaults</h2>
							<p>Set reusable merchant and local business values for product schema, shipping, returns, geo, and service area support.</p>
						</div>
					</div>
					<div class="kpsp-pro-settings-grid">
						<p><label>Default Currency<br><input type="text" class="regular-text" name="settings[merchant_currency]" value="<?php echo esc_attr( $settings['merchant_currency'] ); ?>" placeholder="GBP"></label></p>
						<p><label>Shipping Rate<br><input type="text" class="regular-text" name="settings[merchant_shipping_rate]" value="<?php echo esc_attr( $settings['merchant_shipping_rate'] ); ?>" placeholder="0.00"></label></p>
						<p><label>Return Days<br><input type="number" class="small-text" name="settings[merchant_return_days]" value="<?php echo esc_attr( (string) $settings['merchant_return_days'] ); ?>" min="1"></label></p>
						<p><label>Merchant Brand Name<br><input type="text" class="regular-text" name="settings[merchant_brand_name]" value="<?php echo esc_attr( $settings['merchant_brand_name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></label></p>
						<p><label>GTIN Meta Key<br><input type="text" class="regular-text" name="settings[merchant_gtin_meta_key]" value="<?php echo esc_attr( $settings['merchant_gtin_meta_key'] ); ?>" placeholder="_gtin"></label></p>
						<p><label>Return Policy URL<br><input type="url" class="large-text" name="settings[merchant_return_policy_url]" value="<?php echo esc_attr( $settings['merchant_return_policy_url'] ); ?>"></label></p>
						<p><label>Geo Latitude<br><input type="text" class="regular-text" name="settings[local_geo_latitude]" value="<?php echo esc_attr( $settings['local_geo_latitude'] ); ?>" placeholder="51.5074"></label></p>
						<p><label>Geo Longitude<br><input type="text" class="regular-text" name="settings[local_geo_longitude]" value="<?php echo esc_attr( $settings['local_geo_longitude'] ); ?>" placeholder="-0.1278"></label></p>
						<p><label>Area Served<br><textarea class="large-text" rows="3" name="settings[local_area_served]" placeholder="London&#10;Manchester&#10;Birmingham"><?php echo esc_textarea( $settings['local_area_served'] ); ?></textarea></label></p>
						<p><label>Opening Hours<br><textarea class="large-text" rows="4" name="settings[local_opening_hours]" placeholder="Monday|09:00|17:00&#10;Tuesday|09:00|17:00"><?php echo esc_textarea( $settings['local_opening_hours'] ); ?></textarea></label></p>
						<p><label>Holiday Hours<br><textarea class="large-text" rows="4" name="settings[local_holiday_hours]" placeholder="2026-12-25|Closed&#10;2026-12-26|10:00|14:00"><?php echo esc_textarea( $settings['local_holiday_hours'] ); ?></textarea></label></p>
					</div>
					<hr>
					<div class="kpsp-pro-section-head">
						<div>
							<h2>AI FAQ Generator</h2>
							<p>Connect Ollama or a cloud AI provider for page-level FAQ drafting with admin approval and brand-safe review controls.</p>
						</div>
					</div>
					<div class="kpsp-pro-settings-grid">
						<p><label>Provider<br>
							<select name="settings[ai_faq_provider]" id="kpsp-ai-provider">
								<option value="ollama" <?php selected( $settings['ai_faq_provider'], 'ollama' ); ?>>Ollama (Local)</option>
								<option value="openai" <?php selected( $settings['ai_faq_provider'], 'openai' ); ?>>OpenAI / ChatGPT</option>
								<option value="anthropic" <?php selected( $settings['ai_faq_provider'], 'anthropic' ); ?>>Anthropic Claude</option>
								<option value="gemini" <?php selected( $settings['ai_faq_provider'], 'gemini' ); ?>>Google Gemini</option>
								<option value="openrouter" <?php selected( $settings['ai_faq_provider'], 'openrouter' ); ?>>OpenRouter</option>
								<option value="groq" <?php selected( $settings['ai_faq_provider'], 'groq' ); ?>>Groq</option>
								<option value="perplexity" <?php selected( $settings['ai_faq_provider'], 'perplexity' ); ?>>Perplexity</option>
							</select>
						</label></p>
						<p><label>Model<br>
							<select class="regular-text" name="settings[ai_faq_model]" id="kpsp-ai-model" data-current-model="<?php echo esc_attr( $settings['ai_faq_model'] ); ?>">
								<option value="<?php echo esc_attr( $settings['ai_faq_model'] ); ?>"><?php echo esc_html( $settings['ai_faq_model'] ? $settings['ai_faq_model'] : 'Select a provider first' ); ?></option>
							</select>
						</label><span class="description" id="kpsp-ai-model-status" style="display:block;margin-top:8px;">Models load from the selected provider so you can choose newer supported options.</span></p>
						<p><label>Timeout (seconds)<br><input type="number" class="small-text" name="settings[ai_faq_timeout]" value="<?php echo esc_attr( (string) $settings['ai_faq_timeout'] ); ?>" min="5"></label></p>
						<p data-kpsp-provider-key="openai"><label>OpenAI API Key<br><input type="password" class="large-text" id="kpsp-ai-key-openai" name="settings[ai_faq_openai_api_key]" value="<?php echo esc_attr( $settings['ai_faq_openai_api_key'] ); ?>" autocomplete="off"></label></p>
						<p data-kpsp-provider-key="anthropic"><label>Anthropic API Key<br><input type="password" class="large-text" id="kpsp-ai-key-anthropic" name="settings[ai_faq_anthropic_api_key]" value="<?php echo esc_attr( $settings['ai_faq_anthropic_api_key'] ); ?>" autocomplete="off"></label></p>
						<p data-kpsp-provider-key="gemini"><label>Gemini API Key<br><input type="password" class="large-text" id="kpsp-ai-key-gemini" name="settings[ai_faq_gemini_api_key]" value="<?php echo esc_attr( $settings['ai_faq_gemini_api_key'] ); ?>" autocomplete="off"></label></p>
						<p data-kpsp-provider-key="openrouter"><label>OpenRouter API Key<br><input type="password" class="large-text" id="kpsp-ai-key-openrouter" name="settings[ai_faq_openrouter_api_key]" value="<?php echo esc_attr( $settings['ai_faq_openrouter_api_key'] ); ?>" autocomplete="off"></label></p>
						<p data-kpsp-provider-key="groq"><label>Groq API Key<br><input type="password" class="large-text" id="kpsp-ai-key-groq" name="settings[ai_faq_groq_api_key]" value="<?php echo esc_attr( $settings['ai_faq_groq_api_key'] ); ?>" autocomplete="off"></label></p>
						<p data-kpsp-provider-key="perplexity"><label>Perplexity API Key<br><input type="password" class="large-text" id="kpsp-ai-key-perplexity" name="settings[ai_faq_perplexity_api_key]" value="<?php echo esc_attr( $settings['ai_faq_perplexity_api_key'] ); ?>" autocomplete="off"></label></p>
					</div>
					<script>
						jQuery(function($){
							var provider = $('#kpsp-ai-provider');
							var model = $('#kpsp-ai-model');
							var status = $('#kpsp-ai-model-status');
							var nonce = '<?php echo esc_js( wp_create_nonce( 'kpsp_fetch_ai_models' ) ); ?>';
							function keyForProvider(name){
								var map = {
									openai: $('#kpsp-ai-key-openai').val(),
									anthropic: $('#kpsp-ai-key-anthropic').val(),
									gemini: $('#kpsp-ai-key-gemini').val(),
									openrouter: $('#kpsp-ai-key-openrouter').val(),
									groq: $('#kpsp-ai-key-groq').val(),
									perplexity: $('#kpsp-ai-key-perplexity').val(),
									ollama: ''
								};
								return map[name] || '';
							}
							function syncVisibleKey(){
								var current = provider.val();
								$('[data-kpsp-provider-key]').hide();
								if(current !== 'ollama'){
									$('[data-kpsp-provider-key="' + current + '"]').show();
								}
							}
							function loadModels(){
								var current = provider.val();
								var apiKey = keyForProvider(current);
								status.text('Loading available models...').css('color','#64748b');
								$.post(ajaxurl,{
									action:'kpsp_fetch_ai_models',
									nonce:nonce,
									provider:current,
									api_key:apiKey
								}).done(function(response){
									var currentModel = model.data('current-model') || model.val();
									model.empty();
									if(response && response.success && response.data && response.data.models && response.data.models.length){
										$.each(response.data.models,function(_,item){
											var selected = item.id === currentModel ? ' selected' : '';
											model.append('<option value="' + $('<div>').text(item.id).html() + '"' + selected + '>' + $('<div>').text(item.label).html() + '</option>');
										});
										if(!model.val() && currentModel){
											model.append('<option value="' + $('<div>').text(currentModel).html() + '" selected>' + $('<div>').text(currentModel + ' (saved)').html() + '</option>');
										}
										status.text(response.data.message || 'Latest provider models loaded.').css('color','#1967d2');
									}else{
										model.append('<option value="' + $('<div>').text(currentModel).html() + '">' + $('<div>').text(currentModel || 'No models available').html() + '</option>');
										status.text(response && response.data && response.data.message ? response.data.message : 'Could not load models right now.').css('color','#b45309');
									}
								}).fail(function(xhr){
									var currentModel = model.data('current-model') || model.val();
									model.empty().append('<option value="' + $('<div>').text(currentModel).html() + '">' + $('<div>').text(currentModel || 'No models available').html() + '</option>');
									status.text(xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : 'Could not load provider models automatically right now.').css('color','#b91c1c');
								});
							}
							syncVisibleKey();
							loadModels();
							provider.on('change', function(){
								model.data('current-model','');
								syncVisibleKey();
								loadModels();
							});
							$('#kpsp-ai-key-openai,#kpsp-ai-key-anthropic,#kpsp-ai-key-gemini,#kpsp-ai-key-openrouter,#kpsp-ai-key-groq,#kpsp-ai-key-perplexity').on('change blur', function(){
								if($(this).is(':visible')){
									loadModels();
								}
							});
						});
					</script>
					<hr>
					<div class="kpsp-pro-section-head">
						<div>
							<h2>Global Video Branding</h2>
							<p>Set reusable colours, typography, and panel styling for all video pages. Individual videos can inherit these or override them.</p>
						</div>
					</div>
					<div class="kpsp-pro-settings-grid">
						<p><label>Video Title Color<br><input type="color" name="settings[video_title_color]" value="<?php echo esc_attr( $settings['video_title_color'] ); ?>"></label></p>
						<p><label>Video Title Size<br><input type="text" class="regular-text" name="settings[video_title_size]" value="<?php echo esc_attr( $settings['video_title_size'] ); ?>" placeholder="clamp(34px,5vw,68px)"></label></p>
						<p><label>Video Title Font Family<br><input type="text" class="regular-text" name="settings[video_title_font_family]" value="<?php echo esc_attr( $settings['video_title_font_family'] ); ?>" placeholder="Avenir Next, Segoe UI, sans-serif"></label></p>
						<p><label>Video Title Weight<br><input type="text" class="regular-text" name="settings[video_title_weight]" value="<?php echo esc_attr( $settings['video_title_weight'] ); ?>" placeholder="800"></label></p>
						<p><label>Body Text Color<br><input type="color" name="settings[video_body_color]" value="<?php echo esc_attr( $settings['video_body_color'] ); ?>"></label></p>
						<p><label>Body Text Size<br><input type="text" class="regular-text" name="settings[video_body_size]" value="<?php echo esc_attr( $settings['video_body_size'] ); ?>" placeholder="17px"></label></p>
						<p><label>Body Font Family<br><input type="text" class="regular-text" name="settings[video_body_font_family]" value="<?php echo esc_attr( $settings['video_body_font_family'] ); ?>" placeholder="Avenir Next, Segoe UI, sans-serif"></label></p>
						<p><label>Body Line Height<br><input type="text" class="regular-text" name="settings[video_body_line_height]" value="<?php echo esc_attr( $settings['video_body_line_height'] ); ?>" placeholder="1.8"></label></p>
						<p><label>Accent Color<br><input type="color" name="settings[video_accent_color]" value="<?php echo esc_attr( $settings['video_accent_color'] ); ?>"></label></p>
						<p><label>Page Background<br><input type="color" name="settings[video_page_background]" value="<?php echo esc_attr( $settings['video_page_background'] ); ?>"></label></p>
						<p><label>Panel Background<br><input type="color" name="settings[video_panel_background]" value="<?php echo esc_attr( $settings['video_panel_background'] ); ?>"></label></p>
						<p><label>Meta Chip Background<br><input type="color" name="settings[video_meta_background]" value="<?php echo esc_attr( $settings['video_meta_background'] ); ?>"></label></p>
						<p><label>Panel Border Color<br><input type="color" name="settings[video_border_color]" value="<?php echo esc_attr( $settings['video_border_color'] ); ?>"></label></p>
						<p><label>Border Radius<br><input type="text" class="regular-text" name="settings[video_border_radius]" value="<?php echo esc_attr( $settings['video_border_radius'] ); ?>" placeholder="28px"></label></p>
						<p><label>Player Radius<br><input type="text" class="regular-text" name="settings[video_player_radius]" value="<?php echo esc_attr( $settings['video_player_radius'] ); ?>" placeholder="32px"></label></p>
						<p><label>Panel Shadow<br><input type="text" class="large-text" name="settings[video_panel_shadow]" value="<?php echo esc_attr( $settings['video_panel_shadow'] ); ?>" placeholder="0 18px 48px rgba(15,23,42,.08)"></label></p>
						<p><label>Content Max Width<br><input type="text" class="regular-text" name="settings[video_shell_width]" value="<?php echo esc_attr( $settings['video_shell_width'] ); ?>" placeholder="1240px"></label></p>
						<p><label>Back Button Text<br><input type="text" class="regular-text" name="settings[video_back_button_text]" value="<?php echo esc_attr( $settings['video_back_button_text'] ); ?>" placeholder="Back to Videos"></label></p>
						<p><label>Back Button Link<br><input type="url" class="regular-text" name="settings[video_back_button_link]" value="<?php echo esc_attr( $settings['video_back_button_link'] ); ?>" placeholder="https://example.com/videos/"></label></p>
					</div>
					<?php submit_button( 'Save Settings' ); ?>
				</form>
			</div>
			<div class="kpsp-pro-grid">
				<div class="kpsp-pro-card">
					<h2>Export Schema Pack</h2>
					<p>Export templates, entities, advanced settings, and post-level overrides as one reusable pack.</p>
					<textarea class="large-text code kpsp-pro-preview" rows="20" readonly><?php echo esc_textarea( $export ); ?></textarea>
				</div>
				<div class="kpsp-pro-card">
					<h2>Import Schema Pack</h2>
					<p>Paste a previously exported pack to restore templates, entities, settings, and saved overrides.</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'kpsp_pro_import_pack' ); ?>
						<input type="hidden" name="action" value="kpsp_pro_import_pack">
						<p><label>Schema Pack JSON<br><textarea class="large-text code" rows="18" name="kpsp_pro_import_json"></textarea></label></p>
						<?php submit_button( 'Import Pack', 'secondary' ); ?>
					</form>
				</div>
			</div>

			<div class="kpsp-pro-grid">
				<div class="kpsp-pro-card">
					<div class="kpsp-pro-section-head">
						<div>
							<h2>AI Visibility Audit</h2>
							<p>Checks whether recent pages look indexable, crawlable, and snippet-eligible for AI search workflows.</p>
						</div>
					</div>
					<div class="kpsp-pro-statgrid">
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $ai_visibility['summary']['pages_checked'] ); ?></strong><span>Pages Checked</span></div>
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $ai_visibility['summary']['indexable'] ); ?></strong><span>Indexable</span></div>
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $ai_visibility['summary']['snippet_ready'] ); ?></strong><span>Snippet Eligible</span></div>
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $ai_visibility['summary']['crawlable'] ); ?></strong><span>Crawlable</span></div>
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $ai_visibility['summary']['answer_blocks'] ); ?></strong><span>Answer Blocks</span></div>
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $ai_visibility['summary']['source_blocks'] ); ?></strong><span>Source Blocks</span></div>
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $ai_visibility['summary']['entity_layers'] ); ?></strong><span>Entity Layers</span></div>
						<div class="kpsp-pro-stat"><strong><?php echo esc_html( (string) $ai_visibility['summary']['entity_ready'] ); ?></strong><span>Entity Ready</span></div>
					</div>
					<?php if ( ! empty( $ai_visibility['items'] ) ) : ?>
						<table class="widefat striped" style="margin-top:18px;">
							<thead><tr><th>Page</th><th>Indexable</th><th>Snippet</th><th>Crawlable</th><th>Entity Layer</th><th>Warnings</th></tr></thead>
							<tbody>
								<?php foreach ( $ai_visibility['items'] as $item ) : ?>
									<tr>
										<td><a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noreferrer noopener"><?php echo esc_html( $item['title'] ); ?></a></td>
										<td><?php echo esc_html( $item['indexable'] ? 'Yes' : 'No' ); ?></td>
										<td><?php echo esc_html( $item['snippet_ready'] ? 'Yes' : 'No' ); ?></td>
										<td><?php echo esc_html( $item['crawlable'] ? 'Yes' : 'No' ); ?></td>
										<td><?php echo esc_html( $item['entity_ready'] ? 'Connected (' . (string) $item['entity_reference_count'] . ')' : ( $item['entity_layer_enabled'] ? 'Partial (' . (string) $item['entity_reference_count'] . ')' : 'Off' ) ); ?></td>
										<td><?php echo ! empty( $item['warnings'] ) ? esc_html( implode( ' | ', $item['warnings'] ) ) : 'No issues detected'; ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<div class="kpsp-pro-card">
					<div class="kpsp-pro-section-head">
						<div>
							<h2>Bot Access Checker</h2>
							<p>Shows whether major AI and search bots appear allowed or blocked by your robots rules.</p>
						</div>
					</div>
					<div class="kpsp-pro-pilllist">
						<?php foreach ( $bot_access['bots'] as $bot_name => $bot_status ) : ?>
							<span class="kpsp-pro-pill"><?php echo esc_html( $bot_name . ': ' . ( $bot_status['allowed'] ? 'Allowed' : 'Blocked' ) ); ?></span>
						<?php endforeach; ?>
					</div>
					<p style="margin-top:16px;"><strong>robots.txt preview</strong></p>
					<textarea class="large-text code kpsp-pro-preview" rows="10" readonly><?php echo esc_textarea( $bot_access['robots_txt'] ); ?></textarea>
				</div>
			</div>
			<div class="kpsp-pro-card">
				<div class="kpsp-pro-section-head">
					<div>
						<h2>Snapshot History</h2>
						<p>Automatic backups are stored before major configuration changes so you can roll back quickly.</p>
					</div>
				</div>
				<table class="widefat striped">
					<thead>
						<tr><th>Snapshot</th><th>Created</th><th>Summary</th><th>Action</th></tr>
					</thead>
					<tbody>
						<?php if ( empty( $history ) ) : ?>
							<tr><td colspan="4">No snapshots yet. Saving templates, entities, settings, or imports will create them automatically.</td></tr>
						<?php else : ?>
							<?php foreach ( $history as $snapshot ) : ?>
								<tr>
									<td><?php echo esc_html( $snapshot['label'] ); ?></td>
									<td><?php echo esc_html( $this->format_snapshot_time( $snapshot['created_at'] ) ); ?></td>
									<td><?php echo esc_html( $this->summarize_snapshot( $snapshot ) ); ?></td>
									<td>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<?php wp_nonce_field( 'kpsp_pro_restore_snapshot' ); ?>
											<input type="hidden" name="action" value="kpsp_pro_restore_snapshot">
											<input type="hidden" name="snapshot_id" value="<?php echo esc_attr( $snapshot['id'] ); ?>">
											<button type="submit" class="button button-secondary">Restore</button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
			<?php
			$this->render_shell_end();
		}

		private function render_shell_start( $title, $description ) {
			$settings     = $this->get_settings();
			$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'kpsp-pro-templates';
			$nav_items    = array(
				'kpsp-pro-dashboard'  => 'Dashboard',
				'kpsp-pro-templates'  => 'Templates',
				'kpsp-pro-entities'   => 'Entities',
				'kpsp-pro-validation' => 'Validation',
				'kpsp-pro-settings'   => 'Settings',
			);
			?>
			<div class="wrap">
				<style>
					.kpsp-pro-layout{display:grid;grid-template-columns:280px minmax(0,1fr);gap:28px;align-items:start;margin-top:20px}
					.kpsp-pro-sidebar{background:
						radial-gradient(circle at top right,rgba(112,214,255,.18),transparent 26%),
						linear-gradient(180deg,#0b1b33 0%,#10284b 55%,#15345d 100%);
						border-radius:28px;padding:22px;position:sticky;top:32px;box-shadow:0 28px 70px rgba(15,23,42,.20);border:1px solid rgba(255,255,255,.08)}
					.kpsp-pro-brand{color:#fff;margin-bottom:22px;padding:6px 2px 18px;border-bottom:1px solid rgba(255,255,255,.08)}
					.kpsp-pro-brand h2{color:#fff;margin:0 0 8px;font-size:28px;line-height:1.05;letter-spacing:-.03em}
					.kpsp-pro-brand p{color:#bfdbfe;margin:0;line-height:1.6;font-size:13px}
					.kpsp-pro-nav a{display:flex;align-items:center;gap:12px;padding:13px 14px;border-radius:16px;color:#dceafe;text-decoration:none;margin-bottom:10px;background:rgba(255,255,255,.04);border:1px solid transparent;transition:all .18s ease}
					.kpsp-pro-nav a .dashicons{font-size:18px;width:18px;height:18px}
					.kpsp-pro-nav a.is-active,.kpsp-pro-nav a:hover{background:linear-gradient(180deg,rgba(255,255,255,.16),rgba(255,255,255,.08));border-color:rgba(147,197,253,.34);color:#fff;transform:translateX(2px)}
					.kpsp-pro-main{position:relative}
					.kpsp-pro-main:before{content:"";position:absolute;inset:-18px -18px auto -18px;height:280px;background:radial-gradient(circle at top left,rgba(59,130,246,.10),transparent 46%),radial-gradient(circle at top right,rgba(14,165,233,.10),transparent 30%);pointer-events:none}
					.kpsp-pro-main > *{position:relative}
					.kpsp-pro-main h1{margin:0 0 10px;font-size:42px;line-height:.98;letter-spacing:-.04em;color:#0f172a}
					.kpsp-pro-main > p:first-of-type{max-width:820px;margin:0 0 22px;color:#475569;font-size:15px;line-height:1.7}
					.kpsp-pro-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:22px}
					.kpsp-pro-card{background:linear-gradient(180deg,rgba(255,255,255,.96),rgba(248,250,252,.98));border:1px solid #dbe4f0;border-radius:24px;padding:26px;box-shadow:0 24px 60px rgba(15,23,42,.08);margin-bottom:22px;backdrop-filter:blur(12px)}
					.kpsp-pro-card h2,.kpsp-pro-card h3{color:#0f172a}
					.kpsp-pro-card table.widefat{border:1px solid #e2e8f0;border-radius:18px;overflow:hidden;box-shadow:none}
					.kpsp-pro-card table.widefat thead th{background:#f8fafc;color:#334155;border-bottom:1px solid #e2e8f0}
					.kpsp-pro-card table.widefat td{vertical-align:top}
					.kpsp-pro-card hr{border:0;border-top:1px solid #e2e8f0;margin:28px 0}
					.kpsp-pro-tabs{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:22px}
					.kpsp-pro-tab{border-radius:999px !important;padding:9px 16px !important;border-color:#cbd5e1 !important;background:#fff !important;color:#334155 !important;box-shadow:0 8px 20px rgba(15,23,42,.04)}
					.kpsp-pro-tab.is-active{background:linear-gradient(180deg,#2563eb,#1d4ed8) !important;border-color:#1d4ed8 !important;color:#fff !important;box-shadow:0 14px 28px rgba(37,99,235,.24)}
					.kpsp-pro-panel{display:none}
					.kpsp-pro-panel.is-active{display:block}
					.kpsp-pro-result{margin-top:16px;padding:14px 16px;border-radius:16px;border:1px solid transparent}
					.kpsp-pro-result.is-valid{background:#ecfdf5;color:#166534;border-color:#bbf7d0}
					.kpsp-pro-result.is-invalid{background:#fef2f2;color:#991b1b;border-color:#fecaca}
					.kpsp-pro-rules .row{display:grid;grid-template-columns:1fr 1fr 2fr;gap:12px;margin-bottom:12px}
					.kpsp-pro-section-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;margin-bottom:18px}
					.kpsp-pro-section-head h2{margin:0 0 6px;font-size:24px;letter-spacing:-.03em}
					.kpsp-pro-section-head p{margin:0;color:#64748b;max-width:720px;line-height:1.7}
					.kpsp-pro-preset-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px}
					.kpsp-pro-preset{display:flex;flex-direction:column;gap:8px;padding:20px;border:1px solid #dbeafe;border-radius:20px;text-decoration:none;background:linear-gradient(180deg,#ffffff,#f8fbff);color:#15345d;box-shadow:0 16px 34px rgba(37,99,235,.07);transition:all .18s ease}
					.kpsp-pro-preset:hover{border-color:#60a5fa;transform:translateY(-2px);box-shadow:0 22px 40px rgba(37,99,235,.12)}
					.kpsp-pro-preset .dashicons{font-size:24px;color:#1967d2}
					.kpsp-pro-preset em{font-style:normal;color:#1967d2;font-weight:700}
					.kpsp-pro-preset small{color:#6b7280;line-height:1.6}
					.kpsp-pro-statgrid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:16px}
					.kpsp-pro-stat{padding:20px;border:1px solid #dbeafe;border-radius:20px;background:linear-gradient(180deg,#ffffff,#f8fbff);box-shadow:inset 0 1px 0 rgba(255,255,255,.7)}
					.kpsp-pro-stat strong{display:block;font-size:30px;line-height:1;color:#0d2344;letter-spacing:-.04em}
					.kpsp-pro-stat span{display:block;margin-top:9px;color:#64748b;font-weight:700;font-size:12px;letter-spacing:.02em;text-transform:uppercase}
					.kpsp-pro-pilllist{display:flex;flex-wrap:wrap;gap:10px}
					.kpsp-pro-pill{display:inline-flex;align-items:center;padding:11px 15px;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-weight:800;border:1px solid #dbeafe;box-shadow:0 8px 16px rgba(37,99,235,.06)}
					.kpsp-pro-listbox{display:grid;gap:10px}
					.kpsp-pro-listitem{padding:13px 15px;border-radius:16px;background:#fff7ed;border:1px solid #fed7aa;color:#9a3412}
					.kpsp-pro-settings-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px}
					.kpsp-pro-settings-grid > p{margin:0;padding:18px;border:1px solid #e2e8f0;border-radius:20px;background:rgba(255,255,255,.86);box-shadow:0 12px 26px rgba(15,23,42,.04)}
					.kpsp-pro-settings-grid label{display:block;font-weight:700;color:#0f172a;line-height:1.6}
					.kpsp-pro-settings-grid input[type="text"],
					.kpsp-pro-settings-grid input[type="url"],
					.kpsp-pro-settings-grid input[type="number"],
					.kpsp-pro-settings-grid input[type="password"],
					.kpsp-pro-settings-grid select,
					.kpsp-pro-settings-grid textarea,
					.kpsp-pro-card input[type="text"],
					.kpsp-pro-card input[type="url"],
					.kpsp-pro-card input[type="number"],
					.kpsp-pro-card input[type="password"],
					.kpsp-pro-card select,
					.kpsp-pro-card textarea{width:100%;max-width:100%;margin-top:8px;padding:12px 14px;border:1px solid #cbd5e1;border-radius:14px;background:#fff;color:#0f172a;box-shadow:inset 0 1px 2px rgba(15,23,42,.03)}
					.kpsp-pro-card input[type="color"]{margin-top:8px;border:1px solid #cbd5e1;border-radius:14px;background:#fff;padding:3px;width:64px;height:44px}
					.kpsp-pro-card input:focus,
					.kpsp-pro-card select:focus,
					.kpsp-pro-card textarea:focus{border-color:#60a5fa;box-shadow:0 0 0 3px rgba(96,165,250,.22);outline:none}
					.kpsp-pro-card .button,
					.kpsp-pro-card .button-secondary{border-radius:999px !important;padding:8px 16px !important;border-color:#cbd5e1 !important;background:#fff !important;color:#0f172a !important}
					.kpsp-pro-card .button-primary{border-radius:999px !important;padding:8px 18px !important;border-color:#1d4ed8 !important;background:linear-gradient(180deg,#2563eb,#1d4ed8) !important;color:#fff !important;box-shadow:0 14px 24px rgba(37,99,235,.20)}
					.kpsp-pro-card .button:hover,
					.kpsp-pro-card .button-secondary:hover{border-color:#93c5fd !important;background:#f8fbff !important;color:#0f172a !important}
					.kpsp-pro-graph{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin:16px 0}
					.kpsp-pro-graph-card{padding:18px;border:1px solid #dceafe;border-radius:18px;background:linear-gradient(180deg,#ffffff,#f8fbff);box-shadow:0 10px 24px rgba(37,99,235,.04)}
					.kpsp-pro-graph-card strong{display:block;color:#0d2344;font-size:16px;margin-bottom:8px}
					.kpsp-pro-graph-card code{display:block;word-break:break-all;color:#1d4ed8;margin-bottom:10px}
					.kpsp-pro-graph-card ul{margin:0;padding-left:18px;color:#4b5563}
					.kpsp-pro-graph-card li{margin:0 0 6px}
					.notice.kpsp-pro-notice,.updated.kpsp-pro-notice,.error.kpsp-pro-notice{border-radius:16px;border-left-width:4px;box-shadow:0 12px 28px rgba(15,23,42,.06)}
					@media (max-width:1024px){.kpsp-pro-layout{grid-template-columns:1fr}.kpsp-pro-sidebar{position:static}}
					@media (max-width:900px){.kpsp-pro-rules .row{grid-template-columns:1fr}}
				</style>
				<div class="kpsp-pro-layout">
					<aside class="kpsp-pro-sidebar">
						<div class="kpsp-pro-brand">
							<h2><?php echo esc_html( $settings['white_label_name'] ); ?></h2>
							<p><?php echo esc_html( $settings['white_label_tagline'] ); ?></p>
						</div>
						<nav class="kpsp-pro-nav">
							<?php foreach ( $nav_items as $page_slug => $label ) : ?>
								<a class="<?php echo $current_page === $page_slug ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $page_slug ) ); ?>">
									<span class="dashicons dashicons-arrow-right-alt2"></span>
									<span><?php echo esc_html( $label ); ?></span>
								</a>
							<?php endforeach; ?>
						</nav>
					</aside>
					<div class="kpsp-pro-main">
						<h1><?php echo esc_html( $title ); ?></h1>
						<p><?php echo esc_html( $description ); ?></p>
			<?php
		}

		private function render_shell_end() {
			?>
				<script>
					document.querySelectorAll('.kpsp-pro-tab').forEach(function(button){
						button.addEventListener('click',function(){
							var wrap=button.closest('form');
							if(!wrap){return;}
							wrap.querySelectorAll('.kpsp-pro-tab').forEach(function(tab){tab.classList.remove('is-active');});
							wrap.querySelectorAll('.kpsp-pro-panel').forEach(function(panel){panel.classList.remove('is-active');});
							button.classList.add('is-active');
							var panel=wrap.querySelector('.kpsp-pro-panel[data-panel="'+button.getAttribute('data-panel')+'"]');
							if(panel){panel.classList.add('is-active');}
						});
					});
					document.querySelectorAll('.kpsp-pro-copy').forEach(function(button){
						button.addEventListener('click',function(){
							var field=button.closest('.kpsp-pro-panel').querySelector('.kpsp-pro-preview');
							if(!field){return;}
							field.select();
							document.execCommand('copy');
						});
					});
				</script>
					</div>
				</div>
			</div>
			<?php
		}

		public function register_metabox() {
			$post_types = get_post_types( array( 'public' => true ), 'names' );

			foreach ( $post_types as $post_type ) {
				add_meta_box( 'kpsp-pro-override', 'FireTap SEO', array( $this, 'render_metabox' ), $post_type, 'normal', 'default' );
			}
		}

		public function render_metabox( $post ) {
			$override  = get_post_meta( $post->ID, '_kpsp_pro_override', true );
			$override  = is_array( $override ) ? $override : array();
			$override  = wp_parse_args(
				$override,
				array(
					'disable_global'     => 0,
					'template_mode'      => 'inherit',
					'selected_templates' => array(),
					'custom_json'        => '',
					'template_overrides' => array(),
					'focus_keyphrase'    => '',
					'seo_title'          => '',
					'meta_description'   => '',
					'answer_block_enabled' => 0,
					'answer_block_title'   => '',
					'answer_block_summary' => '',
					'answer_block_position'=> 'top',
					'entity_confidence_enabled' => '',
					'primary_org_entity'       => '',
					'primary_service_entity'   => '',
					'primary_location_entity'  => '',
					'primary_author_entity'    => '',
					'entity_confidence_topics' => '',
					'source_block_enabled' => 0,
					'source_author_name'   => '',
					'source_author_url'    => '',
					'source_reviewer_name' => '',
					'source_reviewer_url'  => '',
					'source_last_updated'  => '',
					'source_citations'     => '',
					'about_entity'         => '',
					'reviewed_by_entity'   => '',
				)
			);
			$templates = $this->get_templates();
			wp_nonce_field( 'kpsp_pro_save_post_override', 'kpsp_pro_post_override_nonce' );
			?>
			<?php
			$enabled_mode       = ! empty( $override['disable_global'] ) ? 'disabled' : 'enabled';
			$template_mode      = isset( $override['template_mode'] ) && 'selected' === $override['template_mode'] ? 'selected' : 'inherit';
			$selected_templates = ! empty( $override['selected_templates'] ) && is_array( $override['selected_templates'] ) ? $override['selected_templates'] : array();
			$search_title       = isset( $override['seo_title'] ) && '' !== trim( (string) $override['seo_title'] ) ? (string) $override['seo_title'] : $this->get_effective_meta_title( $post );
			$search_description = $this->get_effective_meta_description( $post );
			$search_slug        = get_post_field( 'post_name', $post->ID );
			$search_domain      = wp_parse_url( home_url(), PHP_URL_HOST );
			$search_date        = get_the_date( 'M j, Y', $post );
			$search_yoast_note  = defined( 'WPSEO_VERSION' ) && '' === trim( (string) $override['seo_title'] ) && '' === trim( (string) $override['meta_description'] ) && ( '' !== trim( (string) get_post_meta( $post->ID, '_yoast_wpseo_title', true ) ) || '' !== trim( (string) get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true ) ) );
			?>
			<style>
				.kpsp-postapp{border:1px solid #dbe4f0;border-radius:24px;overflow:hidden;background:linear-gradient(180deg,#ffffff,#f8fbff);box-shadow:0 24px 60px rgba(15,23,42,.08)}
				.kpsp-postapp__head{padding:20px 22px;background:radial-gradient(circle at top right,rgba(96,165,250,.16),transparent 28%),linear-gradient(180deg,#f8fafc,#eef4ff);border-bottom:1px solid #e5e7eb}
				.kpsp-postapp__head h3{margin:0 0 6px;font-size:20px;letter-spacing:-.03em}
				.kpsp-postapp__head p{margin:0;color:#64748b;line-height:1.6}
				.kpsp-postapp__body{display:grid;grid-template-columns:240px minmax(0,1fr)}
				.kpsp-postnav{background:linear-gradient(180deg,#0b1b33,#15345d);padding:16px}
				.kpsp-postnav button{display:flex;width:100%;text-align:left;align-items:center;gap:10px;padding:12px 13px;margin-bottom:9px;border:1px solid transparent;border-radius:14px;background:rgba(255,255,255,.04);color:#dceafe;cursor:pointer;transition:all .18s ease}
				.kpsp-postnav button.is-active,.kpsp-postnav button:hover{background:linear-gradient(180deg,rgba(255,255,255,.15),rgba(255,255,255,.08));border-color:rgba(147,197,253,.28);color:#fff;transform:translateX(2px)}
				.kpsp-postpanel{display:none;padding:24px}
				.kpsp-postpanel.is-active{display:block}
				.kpsp-optionrow{display:grid;grid-template-columns:minmax(220px,280px) minmax(0,1fr);gap:18px;padding:18px 0;border-bottom:1px dashed #dbe4f0}
				.kpsp-optionrow:last-child{border-bottom:0}
				.kpsp-optionrow h4{margin:0 0 4px;font-size:14px;color:#0f172a}
				.kpsp-optionrow p{margin:0;color:#64748b;line-height:1.6}
				.kpsp-toggle{display:inline-flex;border:1px solid #cbd5e1;border-radius:14px;overflow:hidden;box-shadow:0 10px 20px rgba(15,23,42,.04)}
				.kpsp-toggle label{position:relative}
				.kpsp-toggle input{position:absolute;opacity:0;pointer-events:none}
				.kpsp-toggle span{display:inline-block;padding:11px 17px;background:#fff;color:#374151;cursor:pointer;font-weight:700}
				.kpsp-toggle input:checked + span{background:#ef4444;color:#fff}
				.kpsp-toggle label:first-child input:checked + span{background:#1967d2}
				.kpsp-cardlist{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
				.kpsp-cardcheck{border:1px solid #dceafe;border-radius:18px;padding:16px;background:linear-gradient(180deg,#fff,#f8fbff);box-shadow:0 12px 26px rgba(37,99,235,.06)}
				.kpsp-cardcheck strong{display:block;margin-bottom:4px}
				.kpsp-cardcheck em{display:block;font-style:normal;color:#1967d2;margin-bottom:6px;font-weight:700}
				.kpsp-overridebox{padding:14px;border:1px solid #e5e7eb;border-radius:16px;margin-bottom:12px;background:#f9fafb}
				.kpsp-faq-override-row{padding:14px;border:1px solid #dceafe;border-radius:16px;background:#fff;margin-bottom:12px}
				.kpsp-faq-override-row label{display:block;margin-bottom:8px}
				.kpsp-search-grid{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(320px,.9fr);gap:18px}
				.kpsp-search-card{background:linear-gradient(180deg,#fff,#f8fbff);border:1px solid #dceafe;border-radius:18px;padding:18px;box-shadow:0 12px 26px rgba(37,99,235,.05)}
				.kpsp-search-card h4{margin:0 0 8px;font-size:16px;color:#0f172a}
				.kpsp-search-card p{margin:0 0 14px;color:#64748b;line-height:1.6}
				.kpsp-search-preview{max-width:520px;padding:18px;border-radius:20px;background:#fff;border:1px solid #e5e7eb;box-shadow:0 18px 36px rgba(15,23,42,.06)}
				.kpsp-search-preview__site{font-size:14px;color:#3c4043;margin-bottom:6px}
				.kpsp-search-preview__url{font-size:12px;color:#5f6368;margin-bottom:10px;word-break:break-all}
				.kpsp-search-preview__title{font-size:27px;line-height:1.3;color:#1a0dab;margin-bottom:8px}
				.kpsp-search-preview__meta{font-size:14px;color:#4d5156;line-height:1.6}
				.kpsp-search-actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:10px}
				.kpsp-search-actions .button{border-radius:999px !important}
				.kpsp-search-status{display:none;padding:12px 14px;border-radius:14px;background:#eff6ff;color:#1967d2;border:1px solid #bfdbfe;line-height:1.6}
				.kpsp-search-counter{display:flex;justify-content:space-between;gap:12px;margin-top:6px;font-size:12px;color:#64748b}
				.kpsp-search-counter strong{color:#0f172a}
				.kpsp-search-note{margin-top:12px;padding:12px 14px;border-radius:14px;background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;line-height:1.6}
				.kpsp-visibility-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
				.kpsp-visibility-card{background:linear-gradient(180deg,#fff,#f8fbff);border:1px solid #dceafe;border-radius:18px;padding:18px;box-shadow:0 12px 26px rgba(37,99,235,.05)}
				.kpsp-visibility-card h4{margin:0 0 8px;font-size:16px;color:#0f172a}
				.kpsp-visibility-card p{margin:0 0 14px;color:#64748b;line-height:1.6}
				.kpsp-visibility-card label{display:block;margin-bottom:12px}
				.kpsp-visibility-checks{display:grid;gap:10px}
				.kpsp-postpanel input[type="text"],.kpsp-postpanel textarea,.kpsp-postpanel select{width:100%;max-width:100%;padding:12px 14px;border:1px solid #cbd5e1;border-radius:14px;background:#fff;box-shadow:inset 0 1px 2px rgba(15,23,42,.03)}
				.kpsp-postpanel input[type="text"]:focus,.kpsp-postpanel textarea:focus,.kpsp-postpanel select:focus{border-color:#60a5fa;box-shadow:0 0 0 3px rgba(96,165,250,.22);outline:none}
				@media (max-width:900px){.kpsp-postapp__body,.kpsp-visibility-grid,.kpsp-search-grid{grid-template-columns:1fr}.kpsp-optionrow{grid-template-columns:1fr}}
			</style>
			<div class="kpsp-postapp">
				<div class="kpsp-postapp__head">
					<h3>FireTap SEO</h3>
					<p>Manage search appearance, AI FAQs, schema, and AI visibility in one cleaner editor panel.</p>
				</div>
				<div class="kpsp-postapp__body">
					<div class="kpsp-postnav">
						<button type="button" class="kpsp-posttab is-active" data-panel="search"><span class="dashicons dashicons-search"></span><span>Search</span></button>
						<button type="button" class="kpsp-posttab" data-panel="general"><span class="dashicons dashicons-admin-generic"></span><span>General</span></button>
						<button type="button" class="kpsp-posttab" data-panel="faqs"><span class="dashicons dashicons-editor-help"></span><span>AI FAQs</span></button>
						<button type="button" class="kpsp-posttab" data-panel="templates"><span class="dashicons dashicons-screenoptions"></span><span>Templates</span></button>
						<button type="button" class="kpsp-posttab" data-panel="custom"><span class="dashicons dashicons-editor-code"></span><span>Custom JSON</span></button>
						<button type="button" class="kpsp-posttab" data-panel="overrides"><span class="dashicons dashicons-edit-page"></span><span>Overrides</span></button>
						<button type="button" class="kpsp-posttab" data-panel="visibility"><span class="dashicons dashicons-visibility"></span><span>AI Visibility</span></button>
					</div>
					<div>
						<div class="kpsp-postpanel is-active" data-panel="search">
							<div class="kpsp-search-grid">
								<div class="kpsp-search-card">
									<h4>Search Appearance</h4>
									<p>Set the title and meta description shown on search results. If FireTap is left empty, the preview falls back to Yoast or the normal post content.</p>
									<?php if ( ! $this->is_meta_description_enabled() ) : ?>
										<div class="kpsp-search-note"><?php esc_html_e( 'FireTap meta description output is off in Settings > Core Controls. You can still save and preview descriptions here; they will only be published by FireTap when output is enabled.', 'firetap-knowledge-panel-schema' ); ?></div>
									<?php endif; ?>
									<p><label>Focus Keyphrase<br><input type="text" name="kpsp_pro_override[focus_keyphrase]" value="<?php echo esc_attr( $override['focus_keyphrase'] ); ?>" placeholder="e.g. personal injury claims advice"></label></p>
									<p><label>SEO Title<br><input type="text" id="kpsp-search-title" name="kpsp_pro_override[seo_title]" value="<?php echo esc_attr( $search_title ); ?>" placeholder="Add a custom SEO title"></label></p>
									<div class="kpsp-search-actions">
										<button type="button" class="button button-secondary" id="kpsp-generate-seo-title">Generate SEO Title</button>
									</div>
									<div class="kpsp-search-counter"><span>Recommended 50-65 characters</span><strong id="kpsp-search-title-count"><?php echo esc_html( (string) strlen( wp_strip_all_tags( $search_title ) ) ); ?></strong></div>
									<p><label>Slug<br><input type="text" value="<?php echo esc_attr( $search_slug ); ?>" readonly></label></p>
									<p><label>Meta Description<br><textarea id="kpsp-search-description" rows="5" name="kpsp_pro_override[meta_description]" placeholder="Add a short summary for search results"><?php echo esc_textarea( $search_description ); ?></textarea></label></p>
									<div class="kpsp-search-actions">
										<button type="button" class="button button-secondary" id="kpsp-generate-meta-description">Generate Meta Description</button>
									</div>
									<div class="kpsp-search-counter"><span>Recommended 140-160 characters</span><strong id="kpsp-search-description-count"><?php echo esc_html( (string) strlen( wp_strip_all_tags( $search_description ) ) ); ?></strong></div>
									<div class="kpsp-search-status" id="kpsp-search-status"></div>
									<?php if ( $search_yoast_note ) : ?>
										<div class="kpsp-search-note">Yoast values are currently being used as the fallback on this post. Add FireTap values only if you want FireTap to take over the title or description.</div>
									<?php endif; ?>
								</div>
								<div class="kpsp-search-card">
									<h4>Google Preview</h4>
									<p>This preview updates live as you edit the title and description.</p>
									<div class="kpsp-search-preview">
										<div class="kpsp-search-preview__site"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></div>
										<div class="kpsp-search-preview__url"><?php echo esc_html( $search_domain . '/' . ltrim( (string) $search_slug, '/' ) ); ?></div>
										<div class="kpsp-search-preview__title" id="kpsp-search-preview-title"><?php echo esc_html( $search_title ); ?></div>
										<div class="kpsp-search-preview__meta"><span><?php echo esc_html( $search_date ); ?></span> - <span id="kpsp-search-preview-description"><?php echo esc_html( $search_description ); ?></span></div>
									</div>
								</div>
							</div>
						</div>

						<div class="kpsp-postpanel" data-panel="general">
							<div class="kpsp-optionrow">
								<div>
									<h4>Enable Templates</h4>
									<p>Turn template-based schema on or off for this post.</p>
								</div>
								<div class="kpsp-toggle">
									<label>
										<input type="radio" name="kpsp_pro_override[enabled_mode]" value="enabled" <?php checked( $enabled_mode, 'enabled' ); ?>>
										<span>Yes</span>
									</label>
									<label>
										<input type="radio" name="kpsp_pro_override[enabled_mode]" value="disabled" <?php checked( $enabled_mode, 'disabled' ); ?>>
										<span>No</span>
									</label>
								</div>
							</div>
							<div class="kpsp-optionrow">
								<div>
									<h4>Template Source</h4>
									<p>Either inherit all matching global templates or choose exactly which ones to load here.</p>
								</div>
								<div class="kpsp-toggle">
									<label>
										<input type="radio" name="kpsp_pro_override[template_mode]" value="inherit" <?php checked( $template_mode, 'inherit' ); ?>>
										<span>Inherit</span>
									</label>
									<label>
										<input type="radio" name="kpsp_pro_override[template_mode]" value="selected" <?php checked( $template_mode, 'selected' ); ?>>
										<span>Select</span>
									</label>
								</div>
							</div>
						</div>

						<div class="kpsp-postpanel" data-panel="faqs">
							<?php
							if ( class_exists( 'KPSP_FAQ_Display' ) ) {
								KPSP_FAQ_Display::boot()->render_page_faq_metabox( $post );
							} else {
								echo '<p>AI FAQ tools are not available right now.</p>';
							}
							?>
						</div>

						<div class="kpsp-postpanel" data-panel="templates">
							<?php if ( empty( $templates ) ) : ?>
								<p>No templates found yet. Create them in Templates first.</p>
							<?php else : ?>
								<div class="kpsp-cardlist">
									<?php foreach ( $templates as $template ) : ?>
										<label class="kpsp-cardcheck">
											<input type="checkbox" name="kpsp_pro_override[selected_templates][]" value="<?php echo esc_attr( $template['id'] ); ?>" <?php checked( in_array( $template['id'], $selected_templates, true ) ); ?>>
											<strong><?php echo esc_html( $template['name'] ); ?></strong>
											<em><?php echo esc_html( $template['type'] ); ?></em>
											<span><?php echo esc_html( $template['description'] ? $template['description'] : 'Reusable schema template.' ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</div>

						<div class="kpsp-postpanel" data-panel="custom">
							<p><label>Custom JSON-LD<br><textarea class="large-text code" rows="10" name="kpsp_pro_override[custom_json]"><?php echo esc_textarea( $override['custom_json'] ?? '' ); ?></textarea></label></p>
							<p class="description">Use this only when you want to inject custom schema on this post in addition to, or instead of, the selected templates.</p>
						</div>

						<div class="kpsp-postpanel" data-panel="overrides">
							<?php if ( empty( $templates ) ) : ?>
								<p>No templates available to override yet.</p>
							<?php else : ?>
								<?php foreach ( $templates as $template ) : ?>
									<div class="kpsp-overridebox">
										<strong><?php echo esc_html( $template['name'] . ' (' . $template['type'] . ')' ); ?></strong>
										<?php if ( 'FAQ' === $template['type'] ) : ?>
											<?php $faq_rows = $this->parse_faq_override_rows( $override['template_overrides'][ $template['id'] ]['mainEntity'] ?? '' ); ?>
											<div class="kpsp-faq-override-wrapper" data-template-id="<?php echo esc_attr( $template['id'] ); ?>">
												<?php foreach ( $faq_rows as $faq_index => $faq_row ) : ?>
													<div class="kpsp-faq-override-row">
														<label>Question<br><input type="text" class="large-text" name="kpsp_pro_override[template_overrides][<?php echo esc_attr( $template['id'] ); ?>][faq_items][<?php echo esc_attr( (string) $faq_index ); ?>][q]" value="<?php echo esc_attr( $faq_row['q'] ); ?>"></label>
														<label>Answer<br><textarea class="large-text" rows="3" name="kpsp_pro_override[template_overrides][<?php echo esc_attr( $template['id'] ); ?>][faq_items][<?php echo esc_attr( (string) $faq_index ); ?>][a]"><?php echo esc_textarea( $faq_row['a'] ); ?></textarea></label>
														<button type="button" class="button kpsp-remove-faq-override">Remove</button>
													</div>
												<?php endforeach; ?>
											</div>
											<p><button type="button" class="button button-secondary kpsp-add-faq-override" data-template-id="<?php echo esc_attr( $template['id'] ); ?>">Add FAQ</button></p>
										<?php else : ?>
											<?php foreach ( $this->get_fields_for_type( $template['type'] ) as $field ) : ?>
												<p><label><?php echo esc_html( $field ); ?><br><input type="text" class="large-text" name="kpsp_pro_override[template_overrides][<?php echo esc_attr( $template['id'] ); ?>][<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( $override['template_overrides'][ $template['id'] ][ $field ] ?? '' ); ?>"></label></p>
											<?php endforeach; ?>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>

						<div class="kpsp-postpanel" data-panel="visibility">
							<div class="kpsp-visibility-grid">
								<div class="kpsp-visibility-card">
									<h4>Entity Confidence Layer</h4>
									<p>Strengthen organization, service, location, author, and topical relationships so search and AI systems can understand who this page is about and how it connects across the site.</p>
									<div class="kpsp-visibility-checks">
										<label><input type="checkbox" name="kpsp_pro_override[entity_confidence_enabled]" value="1" <?php checked( $this->is_entity_confidence_enabled_for_post( $override ) ); ?>> Enable entity confidence enrichment on this page</label>
									</div>
									<label>Primary Organization<br><?php $this->render_entity_select( 'kpsp_pro_override[primary_org_entity]', $override['primary_org_entity'] ); ?></label>
									<label>Primary Service<br><?php $this->render_entity_select( 'kpsp_pro_override[primary_service_entity]', $override['primary_service_entity'] ); ?></label>
									<label>Primary Location<br><?php $this->render_entity_select( 'kpsp_pro_override[primary_location_entity]', $override['primary_location_entity'] ); ?></label>
									<label>Primary Author / Expert<br><?php $this->render_entity_select( 'kpsp_pro_override[primary_author_entity]', $override['primary_author_entity'] ); ?></label>
									<label>Topic Signals<br><textarea class="large-text" rows="4" name="kpsp_pro_override[entity_confidence_topics]" placeholder="family law&#10;divorce solicitor&#10;London office"><?php echo esc_textarea( $override['entity_confidence_topics'] ); ?></textarea></label>
								</div>

								<div class="kpsp-visibility-card">
									<h4>Citation-Ready Answer Block</h4>
									<p>Add a short answer summary near the top of the page so AI search systems and users can find the main answer quickly.</p>
									<div class="kpsp-visibility-checks">
										<label><input type="checkbox" name="kpsp_pro_override[answer_block_enabled]" value="1" <?php checked( ! empty( $override['answer_block_enabled'] ) ); ?>> Enable answer block on this page</label>
									</div>
									<label>Answer Block Title<br><input type="text" name="kpsp_pro_override[answer_block_title]" value="<?php echo esc_attr( $override['answer_block_title'] ); ?>" placeholder="Quick Answer"></label>
									<label>Answer Summary<br><textarea class="large-text" rows="6" name="kpsp_pro_override[answer_block_summary]" placeholder="Add a short, direct answer that summarises the page clearly for users and AI systems."><?php echo esc_textarea( $override['answer_block_summary'] ); ?></textarea></label>
									<label>Position<br>
										<select name="kpsp_pro_override[answer_block_position]">
											<option value="top" <?php selected( $override['answer_block_position'], 'top' ); ?>>Top of content</option>
											<option value="bottom" <?php selected( $override['answer_block_position'], 'bottom' ); ?>>Bottom of content</option>
										</select>
									</label>
								</div>

								<div class="kpsp-visibility-card">
									<h4>Source Attribution Block</h4>
									<p>Show visible trust signals such as author, reviewer, last updated date, and citations for sensitive or evidence-heavy content.</p>
									<div class="kpsp-visibility-checks">
										<label><input type="checkbox" name="kpsp_pro_override[source_block_enabled]" value="1" <?php checked( ! empty( $override['source_block_enabled'] ) ); ?>> Show source attribution block on this page</label>
									</div>
									<label>Author Name<br><input type="text" name="kpsp_pro_override[source_author_name]" value="<?php echo esc_attr( $override['source_author_name'] ); ?>" placeholder="Jane Smith"></label>
									<label>Author URL<br><input type="url" name="kpsp_pro_override[source_author_url]" value="<?php echo esc_attr( $override['source_author_url'] ); ?>" placeholder="https://example.com/author/jane-smith/"></label>
									<label>Reviewer Name<br><input type="text" name="kpsp_pro_override[source_reviewer_name]" value="<?php echo esc_attr( $override['source_reviewer_name'] ); ?>" placeholder="Reviewed by John Doe"></label>
									<label>Reviewer URL<br><input type="url" name="kpsp_pro_override[source_reviewer_url]" value="<?php echo esc_attr( $override['source_reviewer_url'] ); ?>" placeholder="https://example.com/reviewer/john-doe/"></label>
									<label>Last Updated<br><input type="date" name="kpsp_pro_override[source_last_updated]" value="<?php echo esc_attr( $override['source_last_updated'] ); ?>"></label>
									<label>Citation Links<br><textarea class="large-text" rows="5" name="kpsp_pro_override[source_citations]" placeholder="https://source-one.example&#10;https://source-two.example"><?php echo esc_textarea( $override['source_citations'] ); ?></textarea></label>
									<label>About Entity<br><?php $this->render_entity_select( 'kpsp_pro_override[about_entity]', $override['about_entity'] ); ?></label>
									<label>Reviewed By Entity<br><?php $this->render_entity_select( 'kpsp_pro_override[reviewed_by_entity]', $override['reviewed_by_entity'] ); ?></label>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
			<script>
				(function(){
					var root=document.currentScript.previousElementSibling;
					if(!root){return;}
					var tabs=root.querySelectorAll('.kpsp-posttab');
					var panels=root.querySelectorAll('.kpsp-postpanel');
					tabs.forEach(function(tab){
						tab.addEventListener('click',function(){
							var key=tab.getAttribute('data-panel');
							tabs.forEach(function(item){item.classList.remove('is-active');});
							panels.forEach(function(panel){panel.classList.remove('is-active');});
							tab.classList.add('is-active');
							var panel=root.querySelector('.kpsp-postpanel[data-panel="'+key+'"]');
							if(panel){panel.classList.add('is-active');}
						});
					});
					var titleInput = root.querySelector('#kpsp-search-title');
					var descInput = root.querySelector('#kpsp-search-description');
					var titlePreview = root.querySelector('#kpsp-search-preview-title');
					var descPreview = root.querySelector('#kpsp-search-preview-description');
					var titleCount = root.querySelector('#kpsp-search-title-count');
					var descCount = root.querySelector('#kpsp-search-description-count');
					var searchStatus = root.querySelector('#kpsp-search-status');
					function setSearchStatus(message, isError){
						if(!searchStatus){return;}
						searchStatus.textContent = message;
						searchStatus.style.display = message ? 'block' : 'none';
						searchStatus.style.background = isError ? '#fff1f2' : '#eff6ff';
						searchStatus.style.color = isError ? '#b91c1c' : '#1967d2';
						searchStatus.style.borderColor = isError ? '#fecdd3' : '#bfdbfe';
					}
					function updateSearchPreview(){
						if(titleInput && titlePreview){
							var titleValue = titleInput.value.trim();
							titlePreview.textContent = titleValue || '<?php echo esc_js( get_the_title( $post ) ); ?>';
							if(titleCount){titleCount.textContent = titleValue.length;}
						}
						if(descInput && descPreview){
							var descValue = descInput.value.trim();
							descPreview.textContent = descValue || '<?php echo esc_js( wp_trim_words( wp_strip_all_tags( $search_description ), 28, '' ) ); ?>';
							if(descCount){descCount.textContent = descValue.length;}
						}
					}
					if(titleInput){titleInput.addEventListener('input', updateSearchPreview);}
					if(descInput){descInput.addEventListener('input', updateSearchPreview);}
					updateSearchPreview();
					function normaliseSearchAjaxPayload(response){
						if(typeof response === 'string'){
							var rawResponse = response.trim();
							if(rawResponse.slice(-1) === '0' && rawResponse.charAt(0) === '{'){
								rawResponse = rawResponse.slice(0, -1);
							}
							response = JSON.parse(rawResponse);
						}
						if(response && response.data && typeof response.data === 'string'){
							response.data = JSON.parse(response.data);
						}
						return response;
					}
					function generateSearchCopy(type){
						setSearchStatus(type === 'title' ? 'Generating SEO title...' : 'Generating meta description...', false);
						var focusInput = root.querySelector('input[name="kpsp_pro_override[focus_keyphrase]"]');
						jQuery.post(ajaxurl,{
							action:'kpsp_generate_search_copy',
							nonce:'<?php echo esc_js( wp_create_nonce( 'kpsp_generate_search_copy' ) ); ?>',
							post_id:'<?php echo esc_js( (string) $post->ID ); ?>',
							field:type,
							focus_keyphrase:focusInput ? focusInput.value : ''
						}).done(function(response){
							try {
								response = normaliseSearchAjaxPayload(response);
							} catch (e) {
								var rawResponse = typeof response === 'string' ? response : '';
								var raw = rawResponse.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
								setSearchStatus(raw || 'Could not generate search copy.', true);
								return;
							}
							if(!response || !response.success || !response.data || !response.data.text){
								var fallback = 'Could not generate search copy.';
								if(response && response.data && response.data.message){
									fallback = response.data.message;
								} else if (response && typeof response === 'object') {
									try {
										fallback = JSON.stringify(response);
									} catch (e) {}
								}
								setSearchStatus(fallback, true);
								return;
							}
							if(type === 'title' && titleInput){
								titleInput.value = response.data.text;
							}
							if(type === 'description' && descInput){
								descInput.value = response.data.text;
							}
							updateSearchPreview();
							setSearchStatus(response.data.message || 'Generated successfully.', false);
						}).fail(function(xhr){
							var message = 'Could not generate search copy.';
							if(xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message){
								message = xhr.responseJSON.data.message;
							}
							setSearchStatus(message, true);
						});
					}
					var titleButton = root.querySelector('#kpsp-generate-seo-title');
					var descButton = root.querySelector('#kpsp-generate-meta-description');
					if(titleButton){titleButton.addEventListener('click', function(){ generateSearchCopy('title'); });}
					if(descButton){descButton.addEventListener('click', function(){ generateSearchCopy('description'); });}
					root.querySelectorAll('.kpsp-add-faq-override').forEach(function(button){
						button.addEventListener('click',function(){
							var templateId = button.getAttribute('data-template-id');
							var wrapper = root.querySelector('.kpsp-faq-override-wrapper[data-template-id="'+templateId+'"]');
							if(!wrapper){return;}
							var index = wrapper.querySelectorAll('.kpsp-faq-override-row').length;
							var row = document.createElement('div');
							row.className = 'kpsp-faq-override-row';
							row.innerHTML =
								'<label>Question<br><input type="text" class="large-text" name="kpsp_pro_override[template_overrides]['+templateId+'][faq_items]['+index+'][q]"></label>' +
								'<label>Answer<br><textarea class="large-text" rows="3" name="kpsp_pro_override[template_overrides]['+templateId+'][faq_items]['+index+'][a]"></textarea></label>' +
								'<button type="button" class="button kpsp-remove-faq-override">Remove</button>';
							wrapper.appendChild(row);
						});
					});
					root.addEventListener('click', function(event){
						if(event.target && event.target.classList.contains('kpsp-remove-faq-override')){
							event.preventDefault();
							var row = event.target.closest('.kpsp-faq-override-row');
							if(row){row.remove();}
						}
					});
				}());
			</script>
			<?php
		}

		public function save_post_override( $post_id ) {
			if ( ! isset( $_POST['kpsp_pro_post_override_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kpsp_pro_post_override_nonce'] ) ), 'kpsp_pro_save_post_override' ) ) {
				return;
			}

			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}

			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}

			$raw = isset( $_POST['kpsp_pro_override'] ) && is_array( $_POST['kpsp_pro_override'] ) ? wp_unslash( $_POST['kpsp_pro_override'] ) : array();

			$data = array(
				'disable_global'     => ( isset( $raw['enabled_mode'] ) && 'disabled' === $raw['enabled_mode'] ) ? 1 : 0,
				'template_mode'      => ( isset( $raw['template_mode'] ) && 'selected' === $raw['template_mode'] ) ? 'selected' : 'inherit',
				'selected_templates' => array(),
				'custom_json'        => isset( $raw['custom_json'] ) ? trim( (string) $raw['custom_json'] ) : '',
				'template_overrides' => array(),
				'focus_keyphrase'    => isset( $raw['focus_keyphrase'] ) ? sanitize_text_field( (string) $raw['focus_keyphrase'] ) : '',
				'seo_title'          => isset( $raw['seo_title'] ) ? sanitize_text_field( (string) $raw['seo_title'] ) : '',
				'meta_description'   => isset( $raw['meta_description'] ) ? sanitize_textarea_field( (string) $raw['meta_description'] ) : '',
				'answer_block_enabled' => ! empty( $raw['answer_block_enabled'] ) ? 1 : 0,
				'answer_block_title'   => isset( $raw['answer_block_title'] ) ? sanitize_text_field( (string) $raw['answer_block_title'] ) : '',
				'answer_block_summary' => isset( $raw['answer_block_summary'] ) ? wp_kses_post( (string) $raw['answer_block_summary'] ) : '',
				'answer_block_position'=> isset( $raw['answer_block_position'] ) && 'bottom' === $raw['answer_block_position'] ? 'bottom' : 'top',
				'entity_confidence_enabled' => ! empty( $raw['entity_confidence_enabled'] ) ? 1 : 0,
				'primary_org_entity'       => isset( $raw['primary_org_entity'] ) ? sanitize_key( (string) $raw['primary_org_entity'] ) : '',
				'primary_service_entity'   => isset( $raw['primary_service_entity'] ) ? sanitize_key( (string) $raw['primary_service_entity'] ) : '',
				'primary_location_entity'  => isset( $raw['primary_location_entity'] ) ? sanitize_key( (string) $raw['primary_location_entity'] ) : '',
				'primary_author_entity'    => isset( $raw['primary_author_entity'] ) ? sanitize_key( (string) $raw['primary_author_entity'] ) : '',
				'entity_confidence_topics' => isset( $raw['entity_confidence_topics'] ) ? sanitize_textarea_field( (string) $raw['entity_confidence_topics'] ) : '',
				'source_block_enabled' => ! empty( $raw['source_block_enabled'] ) ? 1 : 0,
				'source_author_name'   => isset( $raw['source_author_name'] ) ? sanitize_text_field( (string) $raw['source_author_name'] ) : '',
				'source_author_url'    => isset( $raw['source_author_url'] ) ? esc_url_raw( (string) $raw['source_author_url'] ) : '',
				'source_reviewer_name' => isset( $raw['source_reviewer_name'] ) ? sanitize_text_field( (string) $raw['source_reviewer_name'] ) : '',
				'source_reviewer_url'  => isset( $raw['source_reviewer_url'] ) ? esc_url_raw( (string) $raw['source_reviewer_url'] ) : '',
				'source_last_updated'  => isset( $raw['source_last_updated'] ) ? sanitize_text_field( (string) $raw['source_last_updated'] ) : '',
				'source_citations'     => isset( $raw['source_citations'] ) ? implode( "\n", array_filter( array_map( 'esc_url_raw', preg_split( '/\r\n|\r|\n/', (string) $raw['source_citations'] ) ) ) ) : '',
				'about_entity'         => isset( $raw['about_entity'] ) ? sanitize_key( (string) $raw['about_entity'] ) : '',
				'reviewed_by_entity'   => isset( $raw['reviewed_by_entity'] ) ? sanitize_key( (string) $raw['reviewed_by_entity'] ) : '',
			);

			if ( ! empty( $raw['selected_templates'] ) && is_array( $raw['selected_templates'] ) ) {
				$data['selected_templates'] = array_values( array_filter( array_map( 'sanitize_key', $raw['selected_templates'] ) ) );
			}

			if ( ! empty( $raw['template_overrides'] ) && is_array( $raw['template_overrides'] ) ) {
				foreach ( $raw['template_overrides'] as $template_id => $fields ) {
					if ( ! is_array( $fields ) ) {
						continue;
					}

					if ( ! empty( $fields['faq_items'] ) && is_array( $fields['faq_items'] ) ) {
						$faq_lines = array();
						foreach ( $fields['faq_items'] as $faq_item ) {
							$question = isset( $faq_item['q'] ) ? sanitize_text_field( (string) $faq_item['q'] ) : '';
							$answer   = isset( $faq_item['a'] ) ? sanitize_textarea_field( (string) $faq_item['a'] ) : '';
							if ( '' === $question || '' === $answer ) {
								continue;
							}
							$faq_lines[] = $question . ' | ' . $answer;
						}
						if ( ! empty( $faq_lines ) ) {
							$data['template_overrides'][ sanitize_key( (string) $template_id ) ]['mainEntity'] = implode( "\n", $faq_lines );
						}
						unset( $fields['faq_items'] );
					}

					foreach ( $fields as $field => $value ) {
						if ( '' === trim( (string) $value ) ) {
							continue;
						}

						$data['template_overrides'][ sanitize_key( (string) $template_id ) ][ $this->sanitize_schema_key( $field ) ] = sanitize_text_field( (string) $value );
					}
				}
			}

			$validation = $this->validate_json_text( $data['custom_json'] );
			if ( ! $validation['valid'] ) {
				$data['custom_json'] = '';
			}

			update_post_meta( $post_id, '_kpsp_pro_override', $data );
			$this->clear_diagnostics_cache();
		}

		public function ajax_generate_search_copy() {
			while ( ob_get_level() > 0 ) {
				ob_end_clean();
			}
			ob_start();
			check_ajax_referer( 'kpsp_generate_search_copy', 'nonce' );

			$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
			$field   = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
			$focus   = isset( $_POST['focus_keyphrase'] ) ? sanitize_text_field( wp_unslash( $_POST['focus_keyphrase'] ) ) : '';

			if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
				wp_send_json_error( array( 'message' => 'You do not have permission to generate search copy for this post.' ), 403 );
			}

			$post = get_post( $post_id );
			if ( ! $post instanceof WP_Post ) {
				wp_send_json_error( array( 'message' => 'Post not found.' ), 404 );
			}

			if ( ! in_array( $field, array( 'title', 'description' ), true ) ) {
				wp_send_json_error( array( 'message' => 'Unknown search copy type requested.' ), 400 );
			}

			$buffer_level = ob_get_level();
			$previous_handler = set_error_handler(
				static function( $severity, $message, $file, $line ) {
					throw new ErrorException( $message, 0, $severity, $file, $line );
				}
			);

			try {
				$text = $this->generate_search_copy_with_ai( $post, $field, $focus );
				$unexpected_output = trim( (string) ob_get_clean() );
			} catch ( Throwable $e ) {
				$unexpected_output = trim( (string) ob_get_clean() );
				restore_error_handler();
				$message = $e->getMessage();
				if ( '' !== $unexpected_output ) {
					$message .= ' | Output: ' . wp_strip_all_tags( $unexpected_output );
				}
				wp_send_json_error( array( 'message' => $message ), 500 );
			}

			restore_error_handler();

			if ( ob_get_level() > $buffer_level ) {
				while ( ob_get_level() > $buffer_level ) {
					ob_end_clean();
				}
			}

			if ( '' !== $unexpected_output ) {
				wp_send_json_error( array( 'message' => wp_strip_all_tags( $unexpected_output ) ), 500 );
			}

			if ( is_wp_error( $text ) ) {
				wp_send_json_error( array( 'message' => $text->get_error_message() ), 400 );
			}

			wp_send_json_success(
				array(
					'text'    => $text,
					'message' => 'title' === $field ? 'SEO title generated.' : 'Meta description generated.',
				)
			);
		}

		public function filter_document_title( $title ) {
			if ( is_admin() || ! is_singular() ) {
				return $title;
			}

			$post = get_queried_object();
			if ( ! $post instanceof WP_Post ) {
				return $title;
			}

			$meta_title = $this->get_effective_meta_title( $post );
			return '' !== $meta_title ? $meta_title : $title;
		}

		public function output_meta_tags() {
			if ( is_admin() || ! is_singular() ) {
				return;
			}

			$post = get_queried_object();
			if ( ! $post instanceof WP_Post ) {
				return;
			}

			if ( $this->should_defer_meta_output_to_yoast( $post ) ) {
				return;
			}

			$meta_title       = $this->get_effective_meta_title( $post );
			$meta_description = $this->is_meta_description_enabled() ? $this->get_effective_meta_description( $post ) : '';

			if ( '' === $meta_title && '' === $meta_description ) {
				return;
			}

			if ( '' !== $meta_description ) {
				echo "\n" . '<meta name="description" content="' . esc_attr( $meta_description ) . '">' . "\n";
				echo '<meta property="og:description" content="' . esc_attr( $meta_description ) . '">' . "\n";
				echo '<meta name="twitter:description" content="' . esc_attr( $meta_description ) . '">' . "\n";
			}

			if ( '' !== $meta_title ) {
				echo '<meta property="og:title" content="' . esc_attr( $meta_title ) . '">' . "\n";
				echo '<meta name="twitter:title" content="' . esc_attr( $meta_title ) . '">' . "\n";
			}
		}

		private function get_effective_meta_title( $post ) {
			if ( ! $post instanceof WP_Post ) {
				return '';
			}

			$override = get_post_meta( $post->ID, '_kpsp_pro_override', true );
			$override = is_array( $override ) ? $override : array();
			$title    = isset( $override['seo_title'] ) ? sanitize_text_field( (string) $override['seo_title'] ) : '';

			if ( '' !== trim( $title ) ) {
				return $title;
			}

			$yoast_title = get_post_meta( $post->ID, '_yoast_wpseo_title', true );
			$yoast_title = sanitize_text_field( (string) $yoast_title );
			if ( '' !== trim( $yoast_title ) ) {
				return $this->replace_yoast_title_variables( $yoast_title, $post );
			}

			return get_the_title( $post );
		}

		private function is_meta_description_enabled() {
			$settings = $this->get_settings();
			return in_array( $settings['enable_meta_description'], array( '1', 1, true ), true );
		}

		/**
		 * Extract readable text without executing builder or third-party shortcodes.
		 */
		private function clean_meta_description_text( $text ) {
			$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
			// Divi wrappers must be removed before strip_shortcodes(), which would
			// otherwise remove the readable text inside registered Divi modules too.
			$attributes = '(?:[^\]"\']|"[^"]*"|\'[^\']*\')*';
			$text = preg_replace( '/\[et_pb_code\b' . $attributes . '\].*?\[\/et_pb_code\s*\]/is', ' ', $text );
			$text = preg_replace( '/\[\/?et_pb_[a-z0-9_]+\b' . $attributes . '\]/i', ' ', $text );
			$text = strip_shortcodes( $text );
			$text = preg_replace( '/<\/?(?:p|div|h[1-6]|li|br|hr)\b[^>]*>/i', ' ', $text );
			$text = wp_strip_all_tags( $text );
			return trim( preg_replace( '/[\s\x{00a0}]+/u', ' ', wp_check_invalid_utf8( $text, true ) ) );
		}

		private function get_effective_meta_description( $post ) {
			if ( ! $post instanceof WP_Post ) {
				return '';
			}

			$override         = get_post_meta( $post->ID, '_kpsp_pro_override', true );
			$override         = is_array( $override ) ? $override : array();
			$plugin_meta_desc = isset( $override['meta_description'] ) ? $this->clean_meta_description_text( $override['meta_description'] ) : '';

			if ( '' !== trim( $plugin_meta_desc ) ) {
				return $plugin_meta_desc;
			}

			$yoast_meta_desc = get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true );
			$yoast_meta_desc = $this->clean_meta_description_text( $this->replace_yoast_title_variables( $yoast_meta_desc, $post ) );
			if ( '' !== trim( $yoast_meta_desc ) ) {
				return $yoast_meta_desc;
			}

			// Video descriptions use the same output path so the standalone
			// template cannot add a second tag or bypass the global setting.
			if ( 'kpsp_video' === $post->post_type ) {
				$video_description = $this->clean_meta_description_text( get_post_meta( $post->ID, '_kpsp_video_description', true ) );
				if ( '' !== $video_description ) {
					return $video_description;
				}
			}

			foreach ( array( $post->post_excerpt, $post->post_content ) as $source ) {
				$description = $this->clean_meta_description_text( $source );
				if ( '' !== $description ) {
					return wp_trim_words( $description, 28, '' );
				}
			}

			return '';
		}

		private function should_defer_meta_output_to_yoast( $post ) {
			if ( ! $post instanceof WP_Post ) {
				return false;
			}

			if ( ! defined( 'WPSEO_VERSION' ) ) {
				return false;
			}

			$override = get_post_meta( $post->ID, '_kpsp_pro_override', true );
			$override = is_array( $override ) ? $override : array();

			$plugin_title = isset( $override['seo_title'] ) ? trim( (string) $override['seo_title'] ) : '';
			$plugin_desc  = isset( $override['meta_description'] ) ? trim( (string) $override['meta_description'] ) : '';
			$yoast_title  = trim( (string) get_post_meta( $post->ID, '_yoast_wpseo_title', true ) );
			$yoast_desc   = trim( (string) get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true ) );

			return ( '' === $plugin_title && '' !== $yoast_title ) || ( '' === $plugin_desc && '' !== $yoast_desc );
		}

		private function replace_yoast_title_variables( $text, $post ) {
			$replacements = array(
				'%%title%%'     => get_the_title( $post ),
				'%%sitename%%'  => get_bloginfo( 'name' ),
				'%%sep%%'       => '-',
				'%%excerpt%%'   => wp_trim_words( $this->clean_meta_description_text( $post->post_excerpt ? $post->post_excerpt : $post->post_content ), 20, '' ),
				'%%primary_category%%' => '',
			);

			return trim( strtr( (string) $text, $replacements ) );
		}

		private function generate_search_copy_with_ai( $post, $field, $focus_keyphrase = '' ) {
			$settings = $this->get_ai_provider_settings();
			$prompt   = 'title' === $field ? $this->build_ai_seo_title_prompt( $post, $focus_keyphrase ) : $this->build_ai_meta_description_prompt( $post, $focus_keyphrase );
			$text     = $this->request_ai_text_completion( $settings, $prompt );

			if ( is_wp_error( $text ) ) {
				return $text;
			}

			$text = $this->clean_ai_search_copy( $text, $field );
			if ( '' === $text ) {
				return new WP_Error( 'kpsp_ai_empty', 'The AI provider did not return usable search copy.' );
			}

			return $text;
		}

		private function build_ai_seo_title_prompt( $post, $focus_keyphrase = '' ) {
			$content = wp_strip_all_tags( $post->post_excerpt ? $post->post_excerpt : $post->post_content );
			$content = preg_replace( '/\s+/', ' ', (string) $content );
			$content = trim( $content );
			$content = function_exists( 'mb_substr' ) ? mb_substr( $content, 0, 900 ) : substr( $content, 0, 900 );

			return "You are an expert SEO copywriter.\n" .
				"Write one compelling SEO title for a WordPress page.\n" .
				"Keep it between 50 and 65 characters when possible.\n" .
				"Make it natural, high click-through, and not spammy.\n" .
				"Return only the title text with no quotation marks, numbering, or explanation.\n\n" .
				"Page title: " . get_the_title( $post ) . "\n" .
				( $focus_keyphrase ? "Focus keyphrase: {$focus_keyphrase}\n" : '' ) .
				"Summary: " . $content;
		}

		private function build_ai_meta_description_prompt( $post, $focus_keyphrase = '' ) {
			$content = wp_strip_all_tags( apply_filters( 'the_content', $post->post_content ) );
			$content = preg_replace( '/\s+/', ' ', (string) $content );
			$content = trim( $content );
			$content = function_exists( 'mb_substr' ) ? mb_substr( $content, 0, 1400 ) : substr( $content, 0, 1400 );

			return "You are an expert SEO copywriter.\n" .
				"Write one concise meta description for a WordPress page.\n" .
				"Keep it around 140 to 160 characters.\n" .
				"Make it clear, useful, and persuasive without sounding spammy.\n" .
				"Return only the description text with no quotation marks, numbering, or explanation.\n\n" .
				"Page title: " . get_the_title( $post ) . "\n" .
				( $focus_keyphrase ? "Focus keyphrase: {$focus_keyphrase}\n" : '' ) .
				"Page content: " . $content;
		}

		private function clean_ai_search_copy( $text, $field ) {
			$text = wp_strip_all_tags( (string) $text );
			$text = preg_replace( '/\s+/', ' ', $text );
			$text = trim( (string) $text );
			$text = trim( $text, "\"' \t\n\r\0\x0B" );

			if ( 'title' === $field ) {
				return function_exists( 'mb_substr' ) ? trim( mb_substr( $text, 0, 68 ) ) : trim( substr( $text, 0, 68 ) );
			}

			return function_exists( 'mb_substr' ) ? trim( mb_substr( $text, 0, 165 ) ) : trim( substr( $text, 0, 165 ) );
		}

		private function get_ai_provider_settings() {
			$settings = $this->get_settings();
			$provider = isset( $settings['ai_faq_provider'] ) ? sanitize_key( $settings['ai_faq_provider'] ) : 'ollama';
			$model    = isset( $settings['ai_faq_model'] ) ? sanitize_text_field( $settings['ai_faq_model'] ) : 'llama3.1:8b';
			$model    = $this->normalize_ai_provider_model( $provider, $model );

			return array(
				'provider' => $provider,
				'endpoint' => isset( $settings['ai_faq_endpoint'] ) ? esc_url_raw( $settings['ai_faq_endpoint'] ) : 'http://localhost:11434/api/generate',
				'model'    => $model,
				'timeout'  => isset( $settings['ai_faq_timeout'] ) ? max( 5, absint( $settings['ai_faq_timeout'] ) ) : 45,
				'keys'     => array(
					'openai'     => isset( $settings['ai_faq_openai_api_key'] ) ? sanitize_text_field( $settings['ai_faq_openai_api_key'] ) : '',
					'anthropic'  => isset( $settings['ai_faq_anthropic_api_key'] ) ? sanitize_text_field( $settings['ai_faq_anthropic_api_key'] ) : '',
					'gemini'     => isset( $settings['ai_faq_gemini_api_key'] ) ? sanitize_text_field( $settings['ai_faq_gemini_api_key'] ) : '',
					'openrouter' => isset( $settings['ai_faq_openrouter_api_key'] ) ? sanitize_text_field( $settings['ai_faq_openrouter_api_key'] ) : '',
					'groq'       => isset( $settings['ai_faq_groq_api_key'] ) ? sanitize_text_field( $settings['ai_faq_groq_api_key'] ) : '',
					'perplexity' => isset( $settings['ai_faq_perplexity_api_key'] ) ? sanitize_text_field( $settings['ai_faq_perplexity_api_key'] ) : '',
					'custom'     => isset( $settings['ai_faq_custom_api_key'] ) ? sanitize_text_field( $settings['ai_faq_custom_api_key'] ) : '',
				),
			);
		}

		private function normalize_ai_provider_model( $provider, $model ) {
			$provider = sanitize_key( (string) $provider );
			$model    = trim( sanitize_text_field( (string) $model ) );

			if ( 'groq' === $provider ) {
				$map = array(
					'groq/compound'       => 'llama-3.3-70b-versatile',
					'groq-compound'       => 'llama-3.3-70b-versatile',
					'compound'            => 'llama-3.3-70b-versatile',
					'openai/gpt-oss-20b'  => 'llama-3.3-70b-versatile',
					'openai/gpt-oss-120b' => 'llama-3.3-70b-versatile',
				);

				if ( isset( $map[ $model ] ) ) {
					return $map[ $model ];
				}

				if ( '' === $model || false !== strpos( $model, '/' ) ) {
					return 'llama-3.3-70b-versatile';
				}
			}

			if ( 'gemini' === $provider && '' === $model ) {
				return 'gemini-2.5-flash';
			}

			return $model;
		}

		private function request_ai_text_completion( $settings, $prompt ) {
			switch ( $settings['provider'] ) {
				case 'openai':
					return $this->request_openai_compatible_text( 'https://api.openai.com/v1/chat/completions', $settings['keys']['openai'], $settings['model'], $prompt, (int) $settings['timeout'] );
				case 'anthropic':
					return $this->request_anthropic_text( $settings, $prompt );
				case 'gemini':
					return $this->request_gemini_text( $settings, $prompt );
				case 'openrouter':
					return $this->request_openai_compatible_text( 'https://openrouter.ai/api/v1/chat/completions', $settings['keys']['openrouter'], $settings['model'], $prompt, (int) $settings['timeout'] );
				case 'groq':
					return $this->request_openai_compatible_text( 'https://api.groq.com/openai/v1/chat/completions', $settings['keys']['groq'], $settings['model'], $prompt, (int) $settings['timeout'] );
				case 'perplexity':
					return $this->request_openai_compatible_text( 'https://api.perplexity.ai/chat/completions', $settings['keys']['perplexity'], $settings['model'], $prompt, (int) $settings['timeout'] );
				case 'custom_openai':
					return $this->request_openai_compatible_text( $settings['endpoint'], $settings['keys']['custom'], $settings['model'], $prompt, (int) $settings['timeout'] );
				case 'ollama':
				default:
					return $this->request_ollama_text( $settings, $prompt );
			}
		}

		private function request_ollama_text( $settings, $prompt ) {
			if ( empty( $settings['endpoint'] ) ) {
				return new WP_Error( 'kpsp_ai_missing_endpoint', 'Please save your Ollama endpoint URL first.' );
			}

			$response = wp_remote_post(
				$settings['endpoint'],
				array(
					'timeout' => (int) $settings['timeout'],
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode(
						array(
							'model'  => $settings['model'],
							'prompt' => $prompt,
							'stream' => false,
						)
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( ! empty( $body['response'] ) ) {
				return trim( (string) $body['response'] );
			}

			return new WP_Error( 'kpsp_ai_empty', 'The AI provider did not return any usable text.' );
		}

		private function request_openai_compatible_text( $endpoint, $api_key, $model, $prompt, $timeout, $extra_headers = array() ) {
			if ( empty( $endpoint ) ) {
				return new WP_Error( 'kpsp_ai_missing_endpoint', 'Please save the provider endpoint URL first.' );
			}
			if ( empty( $api_key ) ) {
				return new WP_Error( 'kpsp_ai_missing_key', 'Please save the provider API key first.' );
			}

			$headers = array_merge(
				array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $api_key,
				),
				$extra_headers
			);

			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => $timeout,
					'headers' => $headers,
					'body'    => wp_json_encode(
						array(
							'model'       => $model,
							'messages'    => array(
								array(
									'role'    => 'system',
									'content' => 'You are an expert SEO copywriter. Return only the requested final text with no explanation.',
								),
								array(
									'role'    => 'user',
									'content' => $prompt,
								),
							),
							'temperature' => 0.4,
						)
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body        = json_decode( wp_remote_retrieve_body( $response ), true );
			$status_code = (int) wp_remote_retrieve_response_code( $response );
			if ( $status_code >= 400 ) {
				$error_message = '';
				if ( ! empty( $body['error']['message'] ) ) {
					$error_message = (string) $body['error']['message'];
				} elseif ( ! empty( $body['message'] ) ) {
					$error_message = (string) $body['message'];
				}
				if ( '' === $error_message ) {
					$error_message = 'The AI provider returned an error while generating search copy.';
				}
				return new WP_Error( 'kpsp_ai_provider_error', $error_message );
			}

			if ( isset( $body['choices'][0]['message']['content'] ) ) {
				$content = $body['choices'][0]['message']['content'];
				if ( is_string( $content ) ) {
					return trim( $content );
				}
				if ( is_array( $content ) ) {
					$parts = array();
					foreach ( $content as $part ) {
						if ( is_array( $part ) && isset( $part['text'] ) ) {
							$parts[] = (string) $part['text'];
						}
					}
					return trim( implode( '', $parts ) );
				}
			}

			if ( ! empty( $body['error']['message'] ) ) {
				return new WP_Error( 'kpsp_ai_provider_error', (string) $body['error']['message'] );
			}

			return new WP_Error( 'kpsp_ai_empty', 'The AI provider did not return any usable text.' );
		}

		private function request_anthropic_text( $settings, $prompt ) {
			if ( empty( $settings['keys']['anthropic'] ) ) {
				return new WP_Error( 'kpsp_ai_missing_key', 'Please save your Anthropic API key first.' );
			}

			$response = wp_remote_post(
				'https://api.anthropic.com/v1/messages',
				array(
					'timeout' => (int) $settings['timeout'],
					'headers' => array(
						'Content-Type'      => 'application/json',
						'x-api-key'         => $settings['keys']['anthropic'],
						'anthropic-version' => '2023-06-01',
					),
					'body'    => wp_json_encode(
						array(
							'model'      => $settings['model'],
							'max_tokens' => 220,
							'system'     => 'You are an expert SEO copywriter. Return only the requested final text with no explanation.',
							'messages'   => array(
								array(
									'role'    => 'user',
									'content' => $prompt,
								),
							),
						)
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( isset( $body['content'][0]['text'] ) ) {
				return trim( (string) $body['content'][0]['text'] );
			}

			return new WP_Error( 'kpsp_ai_empty', 'The AI provider did not return any usable text.' );
		}

		private function request_gemini_text( $settings, $prompt ) {
			if ( empty( $settings['keys']['gemini'] ) ) {
				return new WP_Error( 'kpsp_ai_missing_key', 'Please save your Gemini API key first.' );
			}

			$model    = $settings['model'] ? $settings['model'] : 'gemini-2.5-flash';
			$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => (int) $settings['timeout'],
					'headers' => array(
						'Content-Type'   => 'application/json',
						'x-goog-api-key' => $settings['keys']['gemini'],
					),
					'body'    => wp_json_encode(
						array(
							'contents'          => array(
								array(
									'parts' => array(
										array(
											'text' => $prompt,
										),
									),
								),
							),
							'systemInstruction' => array(
								'parts' => array(
									array(
										'text' => 'You are an expert SEO copywriter. Return only the requested final text with no explanation.',
									),
								),
							),
						)
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( isset( $body['candidates'][0]['content']['parts'][0]['text'] ) ) {
				return trim( (string) $body['candidates'][0]['content']['parts'][0]['text'] );
			}

			return new WP_Error( 'kpsp_ai_empty', 'The AI provider did not return any usable text.' );
		}

		private function enrich_visibility_entity_connections( $node, $override ) {
			if ( ! is_array( $node ) ) {
				return $node;
			}

			$config = $this->get_entity_confidence_config( $override );

			if ( $config['enabled'] ) {
				if ( empty( $node['publisher'] ) && ! empty( $config['organization'] ) ) {
					$node['publisher'] = $this->build_entity_reference( $config['organization'] );
				}

				if ( empty( $node['brand'] ) && ! empty( $config['organization'] ) && $this->node_supports_property( $node, 'brand' ) ) {
					$node['brand'] = $this->build_entity_reference( $config['organization'] );
				}

				if ( empty( $node['provider'] ) && ! empty( $config['organization'] ) && $this->node_supports_property( $node, 'provider' ) ) {
					$node['provider'] = $this->build_entity_reference( $config['organization'] );
				}

				if ( empty( $node['about'] ) && ! empty( $config['service'] ) ) {
					$node['about'] = $this->build_entity_reference( $config['service'] );
				}

				if ( empty( $node['mentions'] ) && ! empty( $config['service'] ) && $this->node_supports_property( $node, 'mentions' ) ) {
					$node['mentions'] = array( $this->build_entity_reference( $config['service'] ) );
				}

				if ( empty( $node['contentLocation'] ) && ! empty( $config['location'] ) && $this->node_supports_property( $node, 'contentLocation' ) ) {
					$node['contentLocation'] = $this->build_entity_reference( $config['location'] );
				}

				if ( empty( $node['areaServed'] ) && ! empty( $config['location'] ) && $this->node_supports_property( $node, 'areaServed' ) ) {
					$node['areaServed'] = $this->build_entity_reference( $config['location'] );
				}

				if ( empty( $node['author'] ) && ! empty( $config['author'] ) ) {
					$node['author'] = $this->build_entity_reference( $config['author'] );
				}

				if ( empty( $node['knowsAbout'] ) && ! empty( $config['topics'] ) && $this->node_supports_property( $node, 'knowsAbout' ) ) {
					$node['knowsAbout'] = $config['topics'];
				}

				if ( empty( $node['keywords'] ) && ! empty( $config['topics'] ) && $this->node_supports_property( $node, 'keywords' ) ) {
					$node['keywords'] = implode( ', ', $config['topics'] );
				}
			}

			if ( ! empty( $override['about_entity'] ) ) {
				$entity = $this->get_entity( $override['about_entity'] );
				if ( ! empty( $entity['name'] ) ) {
					$node['about'] = array(
						'@type' => $entity['type'],
						'name'  => $entity['name'],
					);
				}
			}

			if ( ! empty( $override['reviewed_by_entity'] ) ) {
				$entity = $this->get_entity( $override['reviewed_by_entity'] );
				if ( ! empty( $entity['name'] ) ) {
					$node['reviewedBy'] = array(
						'@type' => $entity['type'],
						'name'  => $entity['name'],
					);
				}
			}

			if ( empty( $node['author'] ) && ! empty( $override['source_author_name'] ) ) {
				$node['author'] = array(
					'@type' => 'Person',
					'name'  => sanitize_text_field( (string) $override['source_author_name'] ),
				);
				if ( ! empty( $override['source_author_url'] ) ) {
					$node['author']['url'] = esc_url_raw( (string) $override['source_author_url'] );
				}
			}

			return $node;
		}

		private function get_entity_confidence_config( $override ) {
			$settings = $this->get_settings();
			$enabled  = array_key_exists( 'entity_confidence_enabled', $override )
				? ! empty( $override['entity_confidence_enabled'] )
				: ( '1' === $settings['entity_confidence_enabled'] );

			$config = array(
				'enabled'      => $enabled,
				'organization' => $this->get_override_or_setting_entity( $override, 'primary_org_entity', $settings['entity_confidence_org'] ),
				'service'      => $this->get_override_or_setting_entity( $override, 'primary_service_entity', $settings['entity_confidence_service'] ),
				'location'     => $this->get_override_or_setting_entity( $override, 'primary_location_entity', $settings['entity_confidence_location'] ),
				'author'       => $this->get_override_or_setting_entity( $override, 'primary_author_entity', $settings['entity_confidence_author'] ),
				'topics'       => $this->parse_line_list( $this->get_override_or_setting_text( $override, 'entity_confidence_topics', $settings['entity_confidence_topics'] ) ),
			);

			$config['reference_count'] = count(
				array_filter(
					array(
						$config['organization'],
						$config['service'],
						$config['location'],
						$config['author'],
					)
				)
			) + count( $config['topics'] );

			return $config;
		}

		private function get_override_or_setting_entity( $override, $key, $fallback ) {
			if ( ! empty( $override[ $key ] ) ) {
				return sanitize_key( (string) $override[ $key ] );
			}

			return sanitize_key( (string) $fallback );
		}

		private function get_override_or_setting_text( $override, $key, $fallback ) {
			if ( isset( $override[ $key ] ) && '' !== trim( (string) $override[ $key ] ) ) {
				return (string) $override[ $key ];
			}

			return (string) $fallback;
		}

		private function parse_line_list( $value ) {
			if ( is_array( $value ) ) {
				return array_values( array_filter( array_map( 'sanitize_text_field', $value ) ) );
			}

			return array_values(
				array_filter(
					array_map(
						'sanitize_text_field',
						array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $value ) )
					)
				)
			);
		}

		private function build_entity_reference( $entity_id ) {
			$entity = $this->get_entity( $entity_id );

			if ( empty( $entity['name'] ) ) {
				return array();
			}

			$reference = array(
				'@type' => $entity['type'],
				'name'  => $entity['name'],
			);

			if ( ! empty( $entity['properties']['url'] ) ) {
				$reference['url'] = esc_url_raw( (string) $entity['properties']['url'] );
			}

			return $reference;
		}

		private function node_supports_property( $node, $property ) {
			if ( empty( $node['@type'] ) ) {
				return true;
			}

			$types = is_array( $node['@type'] ) ? $node['@type'] : array( $node['@type'] );
			$map   = array(
				'brand'           => array( 'Product', 'Service', 'SoftwareApplication', 'Vehicle' ),
				'provider'        => array( 'Service', 'Course', 'Event', 'SoftwareApplication' ),
				'mentions'        => array( 'Article', 'BlogPosting', 'NewsArticle', 'WebPage', 'FAQPage', 'QAPage', 'HowTo' ),
				'contentLocation' => array( 'Article', 'BlogPosting', 'NewsArticle', 'WebPage', 'VideoObject' ),
				'areaServed'      => array( 'Organization', 'LocalBusiness', 'Service', 'ProfessionalService', 'LegalService', 'Store' ),
				'knowsAbout'      => array( 'Organization', 'Person', 'LocalBusiness', 'Service' ),
				'keywords'        => array( 'Article', 'BlogPosting', 'NewsArticle', 'WebPage', 'FAQPage', 'QAPage', 'HowTo', 'Service', 'Product' ),
			);

			if ( empty( $map[ $property ] ) ) {
				return true;
			}

			return (bool) array_intersect( $types, $map[ $property ] );
		}

		private function is_entity_confidence_enabled_for_post( $override ) {
			$config = $this->get_entity_confidence_config( is_array( $override ) ? $override : array() );
			return $config['enabled'];
		}

		public function render_ai_visibility_blocks( $content ) {
			if ( is_admin() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
				return $content;
			}

			$post = get_post();
			if ( ! $post instanceof WP_Post ) {
				return $content;
			}

			$override = get_post_meta( $post->ID, '_kpsp_pro_override', true );
			$override = is_array( $override ) ? $override : array();
			$before   = '';
			$after    = '';

			if ( ! empty( $override['answer_block_enabled'] ) && ! empty( $override['answer_block_summary'] ) ) {
				$title   = ! empty( $override['answer_block_title'] ) ? $override['answer_block_title'] : 'Quick Answer';
				$summary = wpautop( wp_kses_post( $override['answer_block_summary'] ) );
				$block   = '<div class="kpsp-answer-block"><div class="kpsp-answer-block__label">' . esc_html( $title ) . '</div><div class="kpsp-answer-block__body">' . $summary . '</div></div>';
				if ( isset( $override['answer_block_position'] ) && 'bottom' === $override['answer_block_position'] ) {
					$after .= $block;
				} else {
					$before .= $block;
				}
			}

			if ( ! empty( $override['source_block_enabled'] ) ) {
				$source_block = $this->build_source_attribution_block( $post, $override );
				if ( '' !== $source_block ) {
					$after .= $source_block;
				}
			}

			if ( '' === $before && '' === $after ) {
				return $content;
			}

			$styles = '<style>
				.kpsp-answer-block,.kpsp-source-block{margin:28px 0;padding:22px 24px;border:1px solid rgba(37,99,235,.12);border-radius:22px;background:linear-gradient(180deg,#ffffff,#f8fbff);box-shadow:0 16px 38px rgba(15,23,42,.05)}
				.kpsp-answer-block__label{display:inline-flex;margin-bottom:12px;padding:7px 12px;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-size:12px;font-weight:800;letter-spacing:.02em;text-transform:uppercase}
				.kpsp-answer-block__body{color:#334155;font-size:16px;line-height:1.8}
				.kpsp-source-block__title{margin:0 0 12px;font-size:18px;color:#0f172a}
				.kpsp-source-block__meta{display:grid;gap:8px;color:#475569}
				.kpsp-source-block__meta strong{color:#0f172a}
				.kpsp-source-block__citations{margin:14px 0 0;padding-left:18px}
				.kpsp-source-block__citations li{margin:0 0 8px}
			</style>';

			return $styles . $before . $content . $after;
		}

		private function build_source_attribution_block( $post, $override ) {
			$author_name   = isset( $override['source_author_name'] ) ? trim( (string) $override['source_author_name'] ) : '';
			$author_url    = isset( $override['source_author_url'] ) ? trim( (string) $override['source_author_url'] ) : '';
			$reviewer_name = isset( $override['source_reviewer_name'] ) ? trim( (string) $override['source_reviewer_name'] ) : '';
			$reviewer_url  = isset( $override['source_reviewer_url'] ) ? trim( (string) $override['source_reviewer_url'] ) : '';
			$last_updated  = isset( $override['source_last_updated'] ) ? trim( (string) $override['source_last_updated'] ) : '';
			$citations     = isset( $override['source_citations'] ) ? array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $override['source_citations'] ) ) ) : array();

			if ( '' === $author_name && '' === $reviewer_name && '' === $last_updated && empty( $citations ) ) {
				return '';
			}

			$rows = array();
			if ( '' !== $author_name ) {
				$author_markup = '' !== $author_url ? '<a href="' . esc_url( $author_url ) . '">' . esc_html( $author_name ) . '</a>' : esc_html( $author_name );
				$rows[]        = '<div><strong>Author:</strong> ' . $author_markup . '</div>';
			}
			if ( '' !== $reviewer_name ) {
				$reviewer_markup = '' !== $reviewer_url ? '<a href="' . esc_url( $reviewer_url ) . '">' . esc_html( $reviewer_name ) . '</a>' : esc_html( $reviewer_name );
				$rows[]          = '<div><strong>Reviewer:</strong> ' . $reviewer_markup . '</div>';
			}
			if ( '' !== $last_updated ) {
				$rows[] = '<div><strong>Last updated:</strong> ' . esc_html( $last_updated ) . '</div>';
			}

			$citation_markup = '';
			if ( ! empty( $citations ) ) {
				$items = array();
				foreach ( $citations as $citation ) {
					$items[] = '<li><a href="' . esc_url( $citation ) . '" target="_blank" rel="noreferrer noopener">' . esc_html( $citation ) . '</a></li>';
				}
				$citation_markup = '<ul class="kpsp-source-block__citations">' . implode( '', $items ) . '</ul>';
			}

			return '<div class="kpsp-source-block"><h3 class="kpsp-source-block__title">Sources and Attribution</h3><div class="kpsp-source-block__meta">' . implode( '', $rows ) . $citation_markup . '</div></div>';
		}

		public function extend_schema_graph( $graph, $context ) {
			$settings = $this->get_settings();
			if ( '1' !== $settings['enable_output'] ) {
				return $graph;
			}

			$post      = get_queried_object();
			$post      = $post instanceof WP_Post ? $post : null;
			$override  = $post ? get_post_meta( $post->ID, '_kpsp_pro_override', true ) : array();
			$override  = is_array( $override ) ? $override : array();
			$templates = $this->get_templates();
			$seen      = array();

			foreach ( $graph as $node ) {
				if ( is_array( $node ) && ! empty( $node['@id'] ) ) {
					$seen[ (string) $node['@id'] ] = true;
				}
			}

			if ( ! empty( $override['disable_global'] ) ) {
				$templates = array();
			}

			foreach ( $templates as $template ) {
				if ( 'selected' === ( $override['template_mode'] ?? 'inherit' ) ) {
					$selected_templates = ! empty( $override['selected_templates'] ) && is_array( $override['selected_templates'] ) ? $override['selected_templates'] : array();
					if ( ! in_array( $template['id'], $selected_templates, true ) ) {
						continue;
					}
				}

				if ( 'publish' !== $template['status'] ) {
					continue;
				}

				if ( ! $this->matches_conditions( $template['conditions'], $post ) ) {
					continue;
				}

				$node = $this->build_template_node( $template, $post );
				if ( empty( $node ) ) {
					continue;
				}

				if ( ! empty( $override['template_overrides'][ $template['id'] ] ) ) {
					foreach ( $override['template_overrides'][ $template['id'] ] as $field => $value ) {
						$node[ $field ] = $value;
					}
				}

				$node = $this->enrich_visibility_entity_connections( $node, $override );

				$errors = $this->validate_schema_node( $node, $template['type'] );
				if ( ! empty( $errors ) ) {
					continue;
				}

				$graph = $this->append_node( $graph, $seen, $node, '1' === $settings['duplicate_protection'] );
				$graph = $this->append_linked_entities( $graph, $seen, $template, '1' === $settings['duplicate_protection'] );
			}

			if ( ! empty( $override['custom_json'] ) ) {
				$decoded = $this->validate_json_text( $override['custom_json'] );
				if ( $decoded['valid'] && is_array( $decoded['data'] ) ) {
					$nodes = isset( $decoded['data']['@graph'] ) && is_array( $decoded['data']['@graph'] ) ? $decoded['data']['@graph'] : array( $decoded['data'] );
					foreach ( $nodes as $node ) {
						if ( is_array( $node ) && ! empty( $node['@type'] ) ) {
							$node  = $this->enrich_visibility_entity_connections( $node, $override );
							$graph = $this->append_node( $graph, $seen, $node, '1' === $settings['duplicate_protection'] );
						}
					}
				}
			}

			return $graph;
		}

		public function handle_save_template() {
			$this->guard_admin_action( 'kpsp_pro_save_template', 'templates' );

			$template = array(
				'id'          => isset( $_POST['template_id'] ) ? sanitize_key( wp_unslash( $_POST['template_id'] ) ) : '',
				'name'        => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'type'        => isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : 'Organization',
				'description' => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
				'status'      => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'publish',
				'fields'      => $this->sanitize_fields( $_POST['fields'] ?? array() ),
				'mapping'     => $this->sanitize_mapping( $_POST['mapping'] ?? array() ),
				'conditions'  => $this->sanitize_conditions( $_POST['conditions'] ?? array() ),
				'entities'    => $this->sanitize_entities( $_POST['entities'] ?? array() ),
			);

			$errors = $this->validate_template( $template );
			if ( ! empty( $errors ) ) {
				$this->redirect_with_notice( 'kpsp-pro-templates', 'error', implode( ' ', $errors ) );
			}

			$is_update                     = ! empty( $template['id'] );
			$templates                     = $this->get_templates();
			$template['id']                = $template['id'] ? $template['id'] : 'tpl_' . wp_generate_uuid4();
			$this->add_history_snapshot( ( $is_update ? 'Template updated: ' : 'Template created: ' ) . $template['name'] );
			$templates[ $template['id'] ] = $template;
			update_option( self::OPTION_TEMPLATES, $templates, false );
			$this->clear_diagnostics_cache();

			$this->redirect_with_notice( 'kpsp-pro-templates', 'updated', 'Template saved.', array( 'template_id' => $template['id'] ) );
		}

		public function handle_delete_template() {
			$this->guard_admin_action( 'kpsp_pro_delete_template', 'templates' );
			$template_id = isset( $_POST['template_id'] ) ? sanitize_key( wp_unslash( $_POST['template_id'] ) ) : '';
			$templates   = $this->get_templates();
			if ( isset( $templates[ $template_id ]['name'] ) ) {
				$this->add_history_snapshot( 'Template deleted: ' . $templates[ $template_id ]['name'] );
			}
			unset( $templates[ $template_id ] );
			update_option( self::OPTION_TEMPLATES, $templates, false );
			$this->clear_diagnostics_cache();
			$this->redirect_with_notice( 'kpsp-pro-templates', 'updated', 'Template deleted.' );
		}

		public function handle_save_entity() {
			$this->guard_admin_action( 'kpsp_pro_save_entity', 'entities' );

			$entity = array(
				'id'          => isset( $_POST['entity_id'] ) ? sanitize_key( wp_unslash( $_POST['entity_id'] ) ) : '',
				'name'        => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'type'        => isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : 'Organization',
				'description' => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
				'properties'  => $this->sanitize_fields( $_POST['properties'] ?? array() ),
			);

			if ( '' === $entity['name'] ) {
				$this->redirect_with_notice( 'kpsp-pro-entities', 'error', 'Entity name is required.' );
			}

			$is_update                  = ! empty( $entity['id'] );
			$entities                   = $this->get_entities();
			$entity['id']               = $entity['id'] ? $entity['id'] : 'ent_' . wp_generate_uuid4();
			$this->add_history_snapshot( ( $is_update ? 'Entity updated: ' : 'Entity created: ' ) . $entity['name'] );
			$entities[ $entity['id'] ] = $entity;
			update_option( self::OPTION_ENTITIES, $entities, false );
			$this->clear_diagnostics_cache();

			$this->redirect_with_notice( 'kpsp-pro-entities', 'updated', 'Entity saved.', array( 'entity_id' => $entity['id'] ) );
		}

		public function handle_delete_entity() {
			$this->guard_admin_action( 'kpsp_pro_delete_entity', 'entities' );
			$entity_id = isset( $_POST['entity_id'] ) ? sanitize_key( wp_unslash( $_POST['entity_id'] ) ) : '';
			$entities  = $this->get_entities();
			if ( isset( $entities[ $entity_id ]['name'] ) ) {
				$this->add_history_snapshot( 'Entity deleted: ' . $entities[ $entity_id ]['name'] );
			}
			unset( $entities[ $entity_id ] );
			update_option( self::OPTION_ENTITIES, $entities, false );
			$this->clear_diagnostics_cache();
			$this->redirect_with_notice( 'kpsp-pro-entities', 'updated', 'Entity deleted.' );
		}

		public function handle_save_settings() {
			$this->guard_admin_action( 'kpsp_pro_save_settings', 'settings' );
			$raw = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();
			$this->add_history_snapshot( 'Settings updated' );
			update_option(
				self::OPTION_SETTINGS,
				array(
					'enable_output'        => ! empty( $raw['enable_output'] ) ? '1' : '0',
					'enable_meta_description' => isset( $raw['enable_meta_description'] ) && '1' === $raw['enable_meta_description'] ? '1' : '0',
					'duplicate_protection' => ! empty( $raw['duplicate_protection'] ) ? '1' : '0',
					'cache_ttl'            => isset( $raw['cache_ttl'] ) ? absint( $raw['cache_ttl'] ) : 600,
					'brand_title_color'    => sanitize_hex_color( isset( $raw['brand_title_color'] ) ? $raw['brand_title_color'] : '#0d2344' ),
					'brand_accent_color'   => sanitize_hex_color( isset( $raw['brand_accent_color'] ) ? $raw['brand_accent_color'] : '#1967d2' ),
					'entity_confidence_enabled' => ! empty( $raw['entity_confidence_enabled'] ) ? '1' : '0',
					'entity_confidence_org'     => isset( $raw['entity_confidence_org'] ) ? sanitize_key( $raw['entity_confidence_org'] ) : '',
					'entity_confidence_service' => isset( $raw['entity_confidence_service'] ) ? sanitize_key( $raw['entity_confidence_service'] ) : '',
					'entity_confidence_location'=> isset( $raw['entity_confidence_location'] ) ? sanitize_key( $raw['entity_confidence_location'] ) : '',
					'entity_confidence_author'  => isset( $raw['entity_confidence_author'] ) ? sanitize_key( $raw['entity_confidence_author'] ) : '',
					'entity_confidence_topics'  => isset( $raw['entity_confidence_topics'] ) ? sanitize_textarea_field( $raw['entity_confidence_topics'] ) : '',
					'white_label_name'     => isset( $raw['white_label_name'] ) ? sanitize_text_field( $raw['white_label_name'] ) : 'Schema Settings',
					'white_label_tagline'  => isset( $raw['white_label_tagline'] ) ? sanitize_text_field( $raw['white_label_tagline'] ) : 'Manage templates, entities, validation, and page-level schema settings.',
					'dashboard_cap'        => $this->sanitize_capability( $raw['dashboard_cap'] ?? 'manage_options' ),
					'templates_cap'        => $this->sanitize_capability( $raw['templates_cap'] ?? 'manage_options' ),
					'entities_cap'         => $this->sanitize_capability( $raw['entities_cap'] ?? 'manage_options' ),
					'validation_cap'       => $this->sanitize_capability( $raw['validation_cap'] ?? 'manage_options' ),
					'settings_cap'         => $this->sanitize_capability( $raw['settings_cap'] ?? 'manage_options' ),
					'faq_title_color'      => sanitize_hex_color( isset( $raw['faq_title_color'] ) ? $raw['faq_title_color'] : '#0d2344' ),
					'faq_answer_color'     => sanitize_hex_color( isset( $raw['faq_answer_color'] ) ? $raw['faq_answer_color'] : '#4b5563' ),
					'faq_background'       => sanitize_hex_color( isset( $raw['faq_background'] ) ? $raw['faq_background'] : '#ffffff' ),
					'faq_accent_color'     => sanitize_hex_color( isset( $raw['faq_accent_color'] ) ? $raw['faq_accent_color'] : '#1967d2' ),
					'faq_title_size'       => isset( $raw['faq_title_size'] ) ? sanitize_text_field( $raw['faq_title_size'] ) : '18px',
					'faq_answer_size'      => isset( $raw['faq_answer_size'] ) ? sanitize_text_field( $raw['faq_answer_size'] ) : '15px',
					'faq_read_more_after'  => max( 1, isset( $raw['faq_read_more_after'] ) ? absint( $raw['faq_read_more_after'] ) : 4 ),
					'merchant_currency'         => isset( $raw['merchant_currency'] ) ? strtoupper( sanitize_text_field( $raw['merchant_currency'] ) ) : 'GBP',
					'merchant_shipping_rate'    => isset( $raw['merchant_shipping_rate'] ) ? sanitize_text_field( $raw['merchant_shipping_rate'] ) : '0.00',
					'merchant_return_days'      => max( 1, isset( $raw['merchant_return_days'] ) ? absint( $raw['merchant_return_days'] ) : 30 ),
					'merchant_brand_name'       => isset( $raw['merchant_brand_name'] ) ? sanitize_text_field( $raw['merchant_brand_name'] ) : get_bloginfo( 'name' ),
					'merchant_gtin_meta_key'    => isset( $raw['merchant_gtin_meta_key'] ) ? sanitize_key( $raw['merchant_gtin_meta_key'] ) : '_gtin',
					'merchant_return_policy_url'=> isset( $raw['merchant_return_policy_url'] ) ? esc_url_raw( $raw['merchant_return_policy_url'] ) : '',
					'local_geo_latitude'        => isset( $raw['local_geo_latitude'] ) ? sanitize_text_field( $raw['local_geo_latitude'] ) : '',
					'local_geo_longitude'       => isset( $raw['local_geo_longitude'] ) ? sanitize_text_field( $raw['local_geo_longitude'] ) : '',
					'local_area_served'         => isset( $raw['local_area_served'] ) ? sanitize_textarea_field( $raw['local_area_served'] ) : '',
					'local_opening_hours'       => isset( $raw['local_opening_hours'] ) ? sanitize_textarea_field( $raw['local_opening_hours'] ) : '',
					'local_holiday_hours'       => isset( $raw['local_holiday_hours'] ) ? sanitize_textarea_field( $raw['local_holiday_hours'] ) : '',
					'ai_faq_provider'           => isset( $raw['ai_faq_provider'] ) ? sanitize_key( $raw['ai_faq_provider'] ) : 'ollama',
					'ai_faq_endpoint'           => isset( $raw['ai_faq_endpoint'] ) ? esc_url_raw( $raw['ai_faq_endpoint'] ) : 'http://localhost:11434/api/generate',
					'ai_faq_model'              => isset( $raw['ai_faq_model'] ) ? sanitize_text_field( $raw['ai_faq_model'] ) : 'llama3.1:8b',
					'ai_faq_timeout'            => max( 5, isset( $raw['ai_faq_timeout'] ) ? absint( $raw['ai_faq_timeout'] ) : 45 ),
					'ai_faq_openai_api_key'     => isset( $raw['ai_faq_openai_api_key'] ) ? sanitize_text_field( $raw['ai_faq_openai_api_key'] ) : '',
					'ai_faq_anthropic_api_key'  => isset( $raw['ai_faq_anthropic_api_key'] ) ? sanitize_text_field( $raw['ai_faq_anthropic_api_key'] ) : '',
					'ai_faq_gemini_api_key'     => isset( $raw['ai_faq_gemini_api_key'] ) ? sanitize_text_field( $raw['ai_faq_gemini_api_key'] ) : '',
					'ai_faq_openrouter_api_key' => isset( $raw['ai_faq_openrouter_api_key'] ) ? sanitize_text_field( $raw['ai_faq_openrouter_api_key'] ) : '',
					'ai_faq_groq_api_key'       => isset( $raw['ai_faq_groq_api_key'] ) ? sanitize_text_field( $raw['ai_faq_groq_api_key'] ) : '',
					'ai_faq_perplexity_api_key' => isset( $raw['ai_faq_perplexity_api_key'] ) ? sanitize_text_field( $raw['ai_faq_perplexity_api_key'] ) : '',
					'ai_faq_custom_api_key'     => isset( $raw['ai_faq_custom_api_key'] ) ? sanitize_text_field( $raw['ai_faq_custom_api_key'] ) : '',
					'video_title_color'         => sanitize_hex_color( isset( $raw['video_title_color'] ) ? $raw['video_title_color'] : '#020617' ),
					'video_title_size'          => isset( $raw['video_title_size'] ) ? sanitize_text_field( $raw['video_title_size'] ) : 'clamp(34px,5vw,68px)',
					'video_title_font_family'   => isset( $raw['video_title_font_family'] ) ? sanitize_text_field( $raw['video_title_font_family'] ) : 'Avenir Next, Segoe UI, sans-serif',
					'video_title_weight'        => isset( $raw['video_title_weight'] ) ? sanitize_text_field( $raw['video_title_weight'] ) : '800',
					'video_body_color'          => sanitize_hex_color( isset( $raw['video_body_color'] ) ? $raw['video_body_color'] : '#475569' ),
					'video_body_size'           => isset( $raw['video_body_size'] ) ? sanitize_text_field( $raw['video_body_size'] ) : '17px',
					'video_body_font_family'    => isset( $raw['video_body_font_family'] ) ? sanitize_text_field( $raw['video_body_font_family'] ) : 'Avenir Next, Segoe UI, sans-serif',
					'video_body_line_height'    => isset( $raw['video_body_line_height'] ) ? sanitize_text_field( $raw['video_body_line_height'] ) : '1.8',
					'video_accent_color'        => sanitize_hex_color( isset( $raw['video_accent_color'] ) ? $raw['video_accent_color'] : '#1d4ed8' ),
					'video_page_background'     => sanitize_hex_color( isset( $raw['video_page_background'] ) ? $raw['video_page_background'] : '#f8fafc' ),
					'video_panel_background'    => sanitize_hex_color( isset( $raw['video_panel_background'] ) ? $raw['video_panel_background'] : '#ffffff' ),
					'video_meta_background'     => sanitize_hex_color( isset( $raw['video_meta_background'] ) ? $raw['video_meta_background'] : '#eff6ff' ),
					'video_border_color'        => sanitize_hex_color( isset( $raw['video_border_color'] ) ? $raw['video_border_color'] : '#cbd5e1' ),
					'video_border_radius'       => isset( $raw['video_border_radius'] ) ? sanitize_text_field( $raw['video_border_radius'] ) : '28px',
					'video_player_radius'       => isset( $raw['video_player_radius'] ) ? sanitize_text_field( $raw['video_player_radius'] ) : '32px',
					'video_panel_shadow'        => isset( $raw['video_panel_shadow'] ) ? sanitize_text_field( $raw['video_panel_shadow'] ) : '0 18px 48px rgba(15,23,42,.08)',
					'video_shell_width'         => isset( $raw['video_shell_width'] ) ? sanitize_text_field( $raw['video_shell_width'] ) : '1240px',
					'video_back_button_text'    => isset( $raw['video_back_button_text'] ) ? sanitize_text_field( $raw['video_back_button_text'] ) : 'Back to Videos',
					'video_back_button_link'    => isset( $raw['video_back_button_link'] ) ? esc_url_raw( $raw['video_back_button_link'] ) : '',
				),
				false
			);
			$this->clear_diagnostics_cache();

			$this->redirect_with_notice( 'kpsp-pro-settings', 'updated', 'Settings saved.' );
		}

		public function handle_import_pack() {
			$this->guard_admin_action( 'kpsp_pro_import_pack', 'settings' );

			$json = isset( $_POST['kpsp_pro_import_json'] ) ? wp_unslash( $_POST['kpsp_pro_import_json'] ) : '';
			$data = json_decode( trim( (string) $json ), true );

			if ( ! is_array( $data ) ) {
				$this->redirect_with_notice( 'kpsp-pro-settings', 'error', 'Import failed. Please paste valid JSON.' );
			}
			$this->add_history_snapshot( 'Schema pack imported' );

			if ( isset( $data['templates'] ) && is_array( $data['templates'] ) ) {
				update_option( self::OPTION_TEMPLATES, $data['templates'], false );
			}
			if ( isset( $data['entities'] ) && is_array( $data['entities'] ) ) {
				update_option( self::OPTION_ENTITIES, $data['entities'], false );
			}
			if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
				update_option( self::OPTION_SETTINGS, wp_parse_args( $data['settings'], $this->get_settings() ), false );
			}
			if ( isset( $data['core_options'] ) && is_array( $data['core_options'] ) ) {
				foreach ( $data['core_options'] as $option_name => $option_value ) {
					if ( 0 === strpos( (string) $option_name, 'kpsp_' ) ) {
						update_option( $option_name, $option_value, false );
					}
				}
			}
			if ( isset( $data['post_overrides'] ) && is_array( $data['post_overrides'] ) ) {
				foreach ( $data['post_overrides'] as $post_id => $override ) {
					$post_id = absint( $post_id );
					if ( $post_id > 0 && get_post( $post_id ) && is_array( $override ) ) {
						update_post_meta( $post_id, '_kpsp_pro_override', $override );
					}
				}
			}
			$this->clear_diagnostics_cache();

			$this->redirect_with_notice( 'kpsp-pro-settings', 'updated', 'Schema pack imported.' );
		}

		public function handle_restore_snapshot() {
			$this->guard_admin_action( 'kpsp_pro_restore_snapshot', 'settings' );

			$snapshot_id = isset( $_POST['snapshot_id'] ) ? sanitize_key( wp_unslash( $_POST['snapshot_id'] ) ) : '';
			$snapshot    = $this->get_snapshot( $snapshot_id );

			if ( empty( $snapshot['payload'] ) || ! is_array( $snapshot['payload'] ) ) {
				$this->redirect_with_notice( 'kpsp-pro-settings', 'error', 'Snapshot could not be restored.' );
			}

			$payload = $snapshot['payload'];

			if ( isset( $payload['templates'] ) && is_array( $payload['templates'] ) ) {
				update_option( self::OPTION_TEMPLATES, $payload['templates'], false );
			}
			if ( isset( $payload['entities'] ) && is_array( $payload['entities'] ) ) {
				update_option( self::OPTION_ENTITIES, $payload['entities'], false );
			}
			if ( isset( $payload['settings'] ) && is_array( $payload['settings'] ) ) {
				update_option( self::OPTION_SETTINGS, $payload['settings'], false );
			}
			if ( isset( $payload['core_options'] ) && is_array( $payload['core_options'] ) ) {
				foreach ( $payload['core_options'] as $option_name => $option_value ) {
					if ( 0 === strpos( (string) $option_name, 'kpsp_' ) ) {
						update_option( $option_name, $option_value, false );
					}
				}
			}
			if ( isset( $payload['post_overrides'] ) && is_array( $payload['post_overrides'] ) ) {
				foreach ( $payload['post_overrides'] as $post_id => $override ) {
					$post_id = absint( $post_id );
					if ( $post_id > 0 && get_post( $post_id ) && is_array( $override ) ) {
						update_post_meta( $post_id, '_kpsp_pro_override', $override );
					}
				}
			}

			$this->add_history_snapshot( 'Snapshot restored: ' . ( $snapshot['label'] ?? $snapshot_id ) );
			$this->clear_diagnostics_cache();
			$this->redirect_with_notice( 'kpsp-pro-settings', 'updated', 'Snapshot restored.' );
		}

		private function get_export_pack() {
			return array(
				'plugin'         => 'firetap-knowledge-panel-schema',
				'version'        => defined( 'KPSP_VERSION' ) ? KPSP_VERSION : '',
				'exported_at'    => gmdate( DATE_W3C ),
				'core_options'   => $this->get_core_option_pack(),
				'templates'      => $this->get_templates(),
				'entities'       => $this->get_entities(),
				'settings'       => $this->get_settings(),
				'post_overrides' => $this->get_all_post_overrides(),
			);
		}

		private function get_core_option_pack() {
			global $wpdb;

			$rows = $wpdb->get_results(
				"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'kpsp\_%'",
				ARRAY_A
			);
			$options = array();

			foreach ( $rows as $row ) {
				$name = isset( $row['option_name'] ) ? (string) $row['option_name'] : '';
				if ( in_array( $name, array( self::OPTION_TEMPLATES, self::OPTION_ENTITIES, self::OPTION_SETTINGS, self::OPTION_HISTORY ), true ) ) {
					continue;
				}
				$options[ $name ] = maybe_unserialize( $row['option_value'] );
			}

			return $options;
		}

		private function get_all_post_overrides() {
			$overrides = array();
			$posts     = get_posts(
				array(
					'post_type'      => 'any',
					'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
					'posts_per_page' => -1,
					'meta_key'       => '_kpsp_pro_override',
					'fields'         => 'ids',
				)
			);

			foreach ( $posts as $post_id ) {
				$override = get_post_meta( (int) $post_id, '_kpsp_pro_override', true );
				if ( is_array( $override ) && ! empty( $override ) ) {
					$overrides[ (int) $post_id ] = $override;
				}
			}

			return $overrides;
		}

		private function get_dashboard_audit( $force_refresh = false ) {
			$settings  = $this->get_settings();
			$cache_key = 'kpsp_pro_dashboard_audit';
			if ( ! $force_refresh ) {
				$cached = get_transient( $cache_key );
				if ( is_array( $cached ) ) {
					return $cached;
				}
				return $this->get_fast_dashboard_snapshot();
			}

			$items       = array();
			$type_counts = array();
			$summary     = array(
				'urls_scanned'        => 0,
				'urls_with_schema'    => 0,
				'total_nodes'         => 0,
				'urls_with_warnings'  => 0,
				'duplicate_conflicts' => 0,
				'fetch_errors'        => 0,
			);

			foreach ( $this->get_dashboard_audit_urls() as $url ) {
				$inspection = $this->inspect_url_schema( $url, true );
				$summary['urls_scanned']++;

				if ( ! empty( $inspection['error'] ) ) {
					$summary['fetch_errors']++;
					$items[] = array(
						'url'        => $url,
						'status'     => 'Fetch error',
						'node_count' => 0,
						'warnings'   => array( $inspection['error'] ),
					);
					continue;
				}

				if ( $inspection['node_count'] > 0 ) {
					$summary['urls_with_schema']++;
				}
				$summary['total_nodes'] += $inspection['node_count'];
				if ( ! empty( $inspection['diagnostics']['warnings'] ) ) {
					$summary['urls_with_warnings']++;
				}
				$summary['duplicate_conflicts'] += count( $inspection['diagnostics']['duplicate_ids'] ) + count( $inspection['diagnostics']['type_conflicts'] );

				foreach ( $inspection['diagnostics']['type_counts'] as $type => $count ) {
					if ( ! isset( $type_counts[ $type ] ) ) {
						$type_counts[ $type ] = 0;
					}
					$type_counts[ $type ] += $count;
				}

				$items[] = array(
					'url'        => $url,
					'status'     => empty( $inspection['diagnostics']['warnings'] ) ? 'Healthy' : 'Needs review',
					'node_count' => $inspection['node_count'],
					'warnings'   => $inspection['diagnostics']['warnings'],
				);
			}

			arsort( $type_counts );

			$payload = array(
				'summary'     => $summary,
				'type_counts' => $type_counts,
				'items'       => $items,
				'is_live_audit' => true,
				'generated_at'  => current_time( 'mysql' ),
			);

			set_transient( $cache_key, $payload, max( 60, (int) $settings['cache_ttl'] ) );
			return $payload;
		}

		private function get_fast_dashboard_snapshot() {
			$summary = array(
				'urls_scanned'        => 0,
				'urls_with_schema'    => count( $this->get_templates() ),
				'total_nodes'         => count( $this->get_templates() ) + count( $this->get_entities() ),
				'urls_with_warnings'  => 0,
				'duplicate_conflicts' => 0,
				'fetch_errors'        => 0,
			);

			$type_counts = array(
				'Templates' => count( $this->get_templates() ),
				'Entities'  => count( $this->get_entities() ),
				'FAQ Groups' => (int) wp_count_posts( 'faq_group' )->publish,
				'Review Groups' => (int) wp_count_posts( 'review_group' )->publish,
				'Video Pages' => (int) wp_count_posts( 'kpsp_video' )->publish,
			);

			return array(
				'summary'       => $summary,
				'type_counts'   => array_filter( $type_counts ),
				'items'         => array(),
				'is_live_audit' => false,
				'generated_at'  => current_time( 'mysql' ),
			);
		}

		private function get_dashboard_audit_urls() {
			$urls  = array( home_url( '/' ) );
			$posts = get_posts(
				array(
					'post_type'      => array( 'post', 'page', 'kpsp_video' ),
					'post_status'    => 'publish',
					'posts_per_page' => 6,
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);

			foreach ( $posts as $post ) {
				$permalink = get_permalink( $post );
				if ( $permalink ) {
					$urls[] = $permalink;
				}
			}

			return array_values( array_unique( array_filter( $urls ) ) );
		}

		private function get_ai_visibility_audit_snapshot() {
			$posts = get_posts(
				array(
					'post_type'      => array( 'post', 'page', 'kpsp_video' ),
					'post_status'    => 'publish',
					'posts_per_page' => 8,
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);

			$summary = array(
				'pages_checked' => 0,
				'indexable'     => 0,
				'snippet_ready' => 0,
				'crawlable'     => 0,
				'answer_blocks' => 0,
				'source_blocks' => 0,
				'entity_layers' => 0,
				'entity_ready'  => 0,
			);
			$items   = array();

			foreach ( $posts as $post ) {
				$item = $this->inspect_post_ai_visibility( $post );
				$summary['pages_checked']++;
				$summary['indexable']     += $item['indexable'] ? 1 : 0;
				$summary['snippet_ready'] += $item['snippet_ready'] ? 1 : 0;
				$summary['crawlable']     += $item['crawlable'] ? 1 : 0;
				$summary['answer_blocks'] += $item['answer_block'] ? 1 : 0;
				$summary['source_blocks'] += $item['source_block'] ? 1 : 0;
				$summary['entity_layers'] += $item['entity_layer_enabled'] ? 1 : 0;
				$summary['entity_ready']  += $item['entity_ready'] ? 1 : 0;
				$items[]                   = $item;
			}

			return array(
				'summary' => $summary,
				'items'   => $items,
			);
		}

		private function inspect_post_ai_visibility( $post ) {
			$override      = get_post_meta( $post->ID, '_kpsp_pro_override', true );
			$override      = is_array( $override ) ? $override : array();
			$noindex       = '1' === (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true );
			$nosnippet     = '1' === (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-nosnippet', true );
			$blog_public   = '1' === (string) get_option( 'blog_public', '1' );
			$url           = get_permalink( $post );
			$crawlable     = $blog_public && ! $this->is_path_blocked_by_robots( wp_parse_url( $url, PHP_URL_PATH ) );
			$indexable     = 'publish' === $post->post_status && $blog_public && ! $noindex;
			$snippet_ready = $indexable && ! $nosnippet;
			$entity_config = $this->get_entity_confidence_config( $override );
			$warnings      = array();

			if ( ! $blog_public ) {
				$warnings[] = 'Search engines are discouraged sitewide.';
			}
			if ( $noindex ) {
				$warnings[] = 'Yoast noindex is enabled.';
			}
			if ( $nosnippet ) {
				$warnings[] = 'Snippet display is restricted.';
			}
			if ( ! $crawlable ) {
				$warnings[] = 'Path appears blocked by robots rules.';
			}
			if ( empty( $override['answer_block_enabled'] ) ) {
				$warnings[] = 'No answer block added yet.';
			}
			if ( empty( $override['source_block_enabled'] ) ) {
				$warnings[] = 'No source attribution block added yet.';
			}
			if ( ! $entity_config['enabled'] ) {
				$warnings[] = 'Entity confidence layer is not enabled.';
			} elseif ( $entity_config['reference_count'] < 2 ) {
				$warnings[] = 'Entity confidence layer needs more linked entities.';
			}
			if ( empty( $entity_config['organization'] ) ) {
				$warnings[] = 'No primary organization linked.';
			}
			if ( empty( $entity_config['author'] ) && empty( $override['source_author_name'] ) ) {
				$warnings[] = 'No author or expert entity linked.';
			}
			if ( empty( $entity_config['service'] ) && empty( $entity_config['location'] ) && empty( $entity_config['topics'] ) ) {
				$warnings[] = 'No service, location, or topic signals linked.';
			}

			return array(
				'title'         => get_the_title( $post ),
				'url'           => $url,
				'indexable'     => $indexable,
				'snippet_ready' => $snippet_ready,
				'crawlable'     => $crawlable,
				'answer_block'  => ! empty( $override['answer_block_enabled'] ),
				'source_block'  => ! empty( $override['source_block_enabled'] ),
				'entity_layer_enabled'   => $entity_config['enabled'],
				'entity_ready'           => $entity_config['enabled'] && $entity_config['reference_count'] >= 2,
				'entity_reference_count' => $entity_config['reference_count'],
				'warnings'      => $warnings,
			);
		}

		private function get_bot_access_checker() {
			$robots = $this->get_effective_robots_txt();
			$bots   = array(
				'Googlebot'       => array( 'allowed' => ! $this->robots_blocks_user_agent( $robots, 'Googlebot' ) ),
				'Google-Extended' => array( 'allowed' => ! $this->robots_blocks_user_agent( $robots, 'Google-Extended' ) ),
				'OAI-Searchbot'   => array( 'allowed' => ! $this->robots_blocks_user_agent( $robots, 'OAI-Searchbot' ) ),
			);

			return array(
				'bots'       => $bots,
				'robots_txt' => $robots,
			);
		}

		private function get_effective_robots_txt() {
			$public  = (bool) get_option( 'blog_public', 1 );
			$output  = $public ? "User-agent: *\nDisallow:" : "User-agent: *\nDisallow: /";
			$filtered = apply_filters( 'robots_txt', $output, $public );
			return is_string( $filtered ) ? trim( $filtered ) : trim( $output );
		}

		private function robots_blocks_user_agent( $robots_txt, $user_agent ) {
			$rules       = preg_split( '/\r\n|\r|\n/', (string) $robots_txt );
			$matched     = false;
			$disallow_all = false;

			foreach ( $rules as $line ) {
				$line = trim( $line );
				if ( '' === $line || 0 === strpos( $line, '#' ) ) {
					continue;
				}

				if ( preg_match( '/^User-agent:\s*(.+)$/i', $line, $match ) ) {
					$agent   = trim( $match[1] );
					$matched = '*' === $agent || 0 === strcasecmp( $agent, $user_agent );
					continue;
				}

				if ( $matched && preg_match( '/^Disallow:\s*(.*)$/i', $line, $match ) ) {
					$path = trim( $match[1] );
					if ( '/' === $path ) {
						$disallow_all = true;
					}
				}

				if ( $matched && preg_match( '/^Allow:\s*\/$/i', $line ) ) {
					$disallow_all = false;
				}
			}

			return $disallow_all;
		}

		private function is_path_blocked_by_robots( $path ) {
			$path = (string) $path;
			if ( '' === $path ) {
				$path = '/';
			}

			return $this->robots_blocks_user_agent( $this->get_effective_robots_txt(), 'Googlebot' ) && '/' === substr( $path, 0, 1 );
		}

		private function inspect_url_schema( $url, $fresh = false ) {
			$url = esc_url_raw( trim( (string) $url ) );
			if ( '' === $url ) {
				return array( 'error' => 'A valid URL is required.', 'nodes' => array(), 'node_count' => 0, 'diagnostics' => $this->empty_diagnostics() );
			}

			$cache_key = 'kpsp_inspect_' . md5( $url );
			if ( ! $fresh ) {
				$cached = get_transient( $cache_key );
				if ( is_array( $cached ) ) {
					return $cached;
				}
			}

			$response = wp_remote_get(
				$url,
				array(
					'timeout'    => 8,
					'user-agent' => 'FireTap Schema Inspector/' . ( defined( 'KPSP_VERSION' ) ? KPSP_VERSION : '1.0' ),
				)
			);

			if ( is_wp_error( $response ) ) {
				return array( 'error' => $response->get_error_message(), 'nodes' => array(), 'node_count' => 0, 'diagnostics' => $this->empty_diagnostics() );
			}

			$html = wp_remote_retrieve_body( $response );
			if ( ! is_string( $html ) || '' === $html ) {
				return array( 'error' => 'The URL returned no HTML to inspect.', 'nodes' => array(), 'node_count' => 0, 'diagnostics' => $this->empty_diagnostics() );
			}

			$nodes      = $this->extract_schema_nodes_from_html( $html );
			$diagnostics = $this->diagnose_schema_nodes( $nodes );
			$result      = array(
				'error'       => '',
				'nodes'       => $nodes,
				'node_count'  => count( $nodes ),
				'diagnostics' => $diagnostics,
			);

			set_transient( $cache_key, $result, max( 60, (int) $this->get_settings()['cache_ttl'] ) );
			return $result;
		}

		private function extract_schema_nodes_from_html( $html ) {
			$nodes = array();
			if ( ! preg_match_all( '/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $matches ) ) {
				return $nodes;
			}

			foreach ( $matches[1] as $chunk ) {
				$decoded = json_decode( trim( (string) $chunk ), true );
				if ( JSON_ERROR_NONE !== json_last_error() || ! $decoded ) {
					continue;
				}
				$nodes = array_merge( $nodes, $this->flatten_schema_payload( $decoded ) );
			}

			return array_values( array_filter( $nodes, 'is_array' ) );
		}

		private function flatten_schema_payload( $payload ) {
			$nodes = array();
			if ( isset( $payload['@graph'] ) && is_array( $payload['@graph'] ) ) {
				foreach ( $payload['@graph'] as $node ) {
					if ( is_array( $node ) ) {
						$nodes[] = $node;
					}
				}
				return $nodes;
			}

			if ( isset( $payload[0] ) && is_array( $payload[0] ) ) {
				foreach ( $payload as $node ) {
					if ( is_array( $node ) ) {
						$nodes[] = $node;
					}
				}
				return $nodes;
			}

			if ( is_array( $payload ) ) {
				$nodes[] = $payload;
			}

			return $nodes;
		}

		private function diagnose_schema_nodes( $nodes ) {
			$diagnostics = $this->empty_diagnostics();
			$id_counts   = array();
			$type_names  = array();
			$required    = $this->get_required_fields_by_schema_type();

			foreach ( $nodes as $index => $node ) {
				$type = isset( $node['@type'] ) ? $node['@type'] : 'Unknown';
				$type = is_array( $type ) ? implode( ', ', $type ) : (string) $type;

				if ( ! isset( $diagnostics['type_counts'][ $type ] ) ) {
					$diagnostics['type_counts'][ $type ] = 0;
				}
				$diagnostics['type_counts'][ $type ]++;

				if ( ! empty( $node['@id'] ) ) {
					$id = (string) $node['@id'];
					if ( ! isset( $id_counts[ $id ] ) ) {
						$id_counts[ $id ] = 0;
					}
					$id_counts[ $id ]++;
				}

				$name_key = strtolower( trim( $type . '|' . ( isset( $node['name'] ) ? (string) $node['name'] : ( isset( $node['headline'] ) ? (string) $node['headline'] : '' ) ) ) );
				if ( '' !== $name_key && ! isset( $type_names[ $name_key ] ) ) {
					$type_names[ $name_key ] = 0;
				}
				if ( '' !== $name_key ) {
					$type_names[ $name_key ]++;
				}

				if ( isset( $required[ $type ] ) ) {
					foreach ( $required[ $type ] as $field ) {
						if ( ! isset( $node[ $field ] ) || $this->is_blank_value( $node[ $field ] ) ) {
							$diagnostics['warnings'][] = sprintf( '%s node #%d is missing "%s".', $type, $index + 1, $field );
						}
					}
				}
			}

			foreach ( $id_counts as $id => $count ) {
				if ( $count > 1 ) {
					$diagnostics['duplicate_ids'][] = $id;
					$diagnostics['warnings'][]      = sprintf( 'Duplicate @id detected: %s', $id );
				}
			}

			foreach ( $type_names as $signature => $count ) {
				if ( $count > 1 ) {
					$diagnostics['type_conflicts'][] = $signature;
					$diagnostics['warnings'][]       = sprintf( 'Possible duplicate/conflicting node detected for %s.', str_replace( '|', ' / ', $signature ) );
				}
			}

			return $diagnostics;
		}

		private function get_required_fields_by_schema_type() {
			$map = array();
			foreach ( $this->get_schema_types() as $config ) {
				$map[ $config['schema_type'] ] = $config['required'];
			}

			$map['FAQPage']       = array( 'mainEntity' );
			$map['PodcastSeries'] = array( 'name' );

			return $map;
		}

		private function empty_diagnostics() {
			return array(
				'warnings'      => array(),
				'duplicate_ids' => array(),
				'type_conflicts'=> array(),
				'type_counts'   => array(),
			);
		}

		private function clear_diagnostics_cache() {
			delete_transient( 'kpsp_pro_dashboard_audit' );
		}

		public function ajax_fetch_ai_models() {
			check_ajax_referer( 'kpsp_fetch_ai_models', 'nonce' );

			if ( ! $this->can_access_feature( 'settings' ) ) {
				wp_send_json_error( array( 'message' => 'You do not have permission to load AI models.' ), 403 );
			}

			$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : 'ollama';
			$api_key  = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
			$models   = $this->fetch_ai_models_for_provider( $provider, $api_key );

			if ( is_wp_error( $models ) ) {
				wp_send_json_error( array( 'message' => $models->get_error_message() ), 400 );
			}

			wp_send_json_success(
				array(
					'models'  => $models,
					'message' => empty( $models ) ? 'No models were returned for this provider yet.' : 'Latest models loaded for ' . ucfirst( str_replace( '_', ' ', $provider ) ) . '.',
				)
			);
		}

		private function fetch_ai_models_for_provider( $provider, $api_key = '' ) {
			switch ( $provider ) {
				case 'openai':
					return $this->fetch_openai_style_models( 'https://api.openai.com/v1/models', $api_key, true );
				case 'anthropic':
					return $this->fetch_anthropic_models( $api_key );
				case 'gemini':
					return $this->fetch_gemini_models( $api_key );
				case 'openrouter':
					return $this->fetch_openai_style_models( 'https://openrouter.ai/api/v1/models', $api_key, false );
				case 'groq':
					return $this->fetch_openai_style_models( 'https://api.groq.com/openai/v1/models', $api_key, true );
				case 'perplexity':
					return $this->get_perplexity_model_fallbacks();
				case 'ollama':
				default:
					return $this->fetch_ollama_models();
			}
		}

		private function fetch_openai_style_models( $endpoint, $api_key, $use_bearer ) {
			if ( empty( $api_key ) ) {
				return new WP_Error( 'kpsp_ai_missing_key', 'Add and save the API key for this provider to load its latest models.' );
			}

			$headers = array();
			if ( $use_bearer ) {
				$headers['Authorization'] = 'Bearer ' . $api_key;
			} else {
				$headers['Authorization'] = 'Bearer ' . $api_key;
			}

			$response = wp_remote_get(
				$endpoint,
				array(
					'timeout' => 12,
					'headers' => $headers,
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( empty( $body['data'] ) || ! is_array( $body['data'] ) ) {
				return new WP_Error( 'kpsp_ai_model_list_empty', 'This provider did not return a model list.' );
			}

			$models = array();
			foreach ( $body['data'] as $item ) {
				if ( empty( $item['id'] ) ) {
					continue;
				}
				$models[] = array(
					'id'      => sanitize_text_field( $item['id'] ),
					'label'   => sanitize_text_field( $item['id'] ),
					'created' => isset( $item['created'] ) ? (int) $item['created'] : 0,
				);
			}

			usort(
				$models,
				static function( $a, $b ) {
					return $b['created'] <=> $a['created'];
				}
			);

			return array_map(
				static function( $item ) {
					unset( $item['created'] );
					return $item;
				},
				$models
			);
		}

		private function fetch_anthropic_models( $api_key ) {
			if ( empty( $api_key ) ) {
				return new WP_Error( 'kpsp_ai_missing_key', 'Add and save the Anthropic API key to load the latest Claude models.' );
			}

			$response = wp_remote_get(
				'https://api.anthropic.com/v1/models',
				array(
					'timeout' => 12,
					'headers' => array(
						'x-api-key'         => $api_key,
						'anthropic-version' => '2023-06-01',
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( empty( $body['data'] ) || ! is_array( $body['data'] ) ) {
				return new WP_Error( 'kpsp_ai_model_list_empty', 'Anthropic did not return a model list.' );
			}

			$models = array();
			foreach ( $body['data'] as $item ) {
				if ( empty( $item['id'] ) ) {
					continue;
				}
				$label    = ! empty( $item['display_name'] ) ? $item['display_name'] : $item['id'];
				$models[] = array(
					'id'    => sanitize_text_field( $item['id'] ),
					'label' => sanitize_text_field( $label ),
				);
			}

			return $models;
		}

		private function fetch_gemini_models( $api_key ) {
			if ( empty( $api_key ) ) {
				return new WP_Error( 'kpsp_ai_missing_key', 'Add and save the Gemini API key to load the latest Gemini models.' );
			}

			$response = wp_remote_get(
				'https://generativelanguage.googleapis.com/v1beta/models?key=' . rawurlencode( $api_key ),
				array(
					'timeout' => 12,
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( empty( $body['models'] ) || ! is_array( $body['models'] ) ) {
				return new WP_Error( 'kpsp_ai_model_list_empty', 'Gemini did not return a model list.' );
			}

			$models = array();
			foreach ( $body['models'] as $item ) {
				$methods = isset( $item['supportedGenerationMethods'] ) && is_array( $item['supportedGenerationMethods'] ) ? $item['supportedGenerationMethods'] : array();
				if ( empty( $item['name'] ) || ! in_array( 'generateContent', $methods, true ) ) {
					continue;
				}
				$id       = str_replace( 'models/', '', (string) $item['name'] );
				$label    = ! empty( $item['displayName'] ) ? $item['displayName'] : $id;
				$models[] = array(
					'id'    => sanitize_text_field( $id ),
					'label' => sanitize_text_field( $label ),
				);
			}

			return $models;
		}

		private function fetch_ollama_models() {
			$response = wp_remote_get(
				'http://localhost:11434/api/tags',
				array(
					'timeout' => 6,
				)
			);

			if ( is_wp_error( $response ) ) {
				return array(
					array(
						'id'    => 'llama3.1:8b',
						'label' => 'llama3.1:8b',
					),
				);
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( empty( $body['models'] ) || ! is_array( $body['models'] ) ) {
				return array(
					array(
						'id'    => 'llama3.1:8b',
						'label' => 'llama3.1:8b',
					),
				);
			}

			$models = array();
			foreach ( $body['models'] as $item ) {
				if ( empty( $item['name'] ) ) {
					continue;
				}
				$models[] = array(
					'id'    => sanitize_text_field( $item['name'] ),
					'label' => sanitize_text_field( $item['name'] ),
				);
			}

			return $models;
		}

		private function get_perplexity_model_fallbacks() {
			return array(
				array( 'id' => 'sonar', 'label' => 'Sonar' ),
				array( 'id' => 'sonar-reasoning', 'label' => 'Sonar Reasoning' ),
				array( 'id' => 'sonar-deep-research', 'label' => 'Sonar Deep Research' ),
			);
		}

		private function can_access_feature( $feature ) {
			return current_user_can( $this->get_feature_capability( $feature ) );
		}

		private function get_feature_capability( $feature ) {
			$settings = $this->get_settings();
			$key      = sanitize_key( (string) $feature ) . '_cap';
			return $this->sanitize_capability( $settings[ $key ] ?? 'manage_options' );
		}

		private function get_templates() {
			$templates = get_option( self::OPTION_TEMPLATES, array() );
			return is_array( $templates ) ? $templates : array();
		}

		private function get_template( $template_id ) {
			$templates = $this->get_templates();
			return isset( $templates[ $template_id ] ) ? wp_parse_args( $templates[ $template_id ], $this->get_empty_template() ) : $this->get_empty_template();
		}

		private function get_entities() {
			$entities = get_option( self::OPTION_ENTITIES, array() );
			return is_array( $entities ) ? $entities : array();
		}

		private function get_entity( $entity_id ) {
			$entities = $this->get_entities();
			return isset( $entities[ $entity_id ] ) ? wp_parse_args( $entities[ $entity_id ], $this->get_empty_entity() ) : $this->get_empty_entity();
		}

		private function get_settings() {
			$settings = get_option( self::OPTION_SETTINGS, array() );
			$settings = is_array( $settings ) ? $settings : array();

			return wp_parse_args(
				$settings,
				array(
					'enable_output'        => '1',
					'enable_meta_description' => '0',
					'duplicate_protection' => '1',
					'cache_ttl'            => 600,
					'brand_title_color'    => '#0d2344',
					'brand_accent_color'   => '#1967d2',
					'entity_confidence_enabled' => '1',
					'entity_confidence_org'     => '',
					'entity_confidence_service' => '',
					'entity_confidence_location'=> '',
					'entity_confidence_author'  => '',
					'entity_confidence_topics'  => '',
					'white_label_name'     => 'Schema Settings',
					'white_label_tagline'  => 'Manage templates, entities, validation, and page-level schema settings.',
					'dashboard_cap'        => 'manage_options',
					'templates_cap'        => 'manage_options',
					'entities_cap'         => 'manage_options',
					'validation_cap'       => 'manage_options',
					'settings_cap'         => 'manage_options',
					'faq_title_color'      => '#0d2344',
					'faq_answer_color'     => '#4b5563',
					'faq_background'       => '#ffffff',
					'faq_accent_color'     => '#1967d2',
					'faq_title_size'       => '18px',
					'faq_answer_size'      => '15px',
					'faq_read_more_after'  => 4,
					'merchant_currency'         => 'GBP',
					'merchant_shipping_rate'    => '0.00',
					'merchant_return_days'      => 30,
					'merchant_brand_name'       => get_bloginfo( 'name' ),
					'merchant_gtin_meta_key'    => '_gtin',
					'merchant_return_policy_url'=> '',
					'local_geo_latitude'        => '',
					'local_geo_longitude'       => '',
					'local_area_served'         => '',
					'local_opening_hours'       => '',
					'local_holiday_hours'       => '',
					'ai_faq_provider'           => 'ollama',
					'ai_faq_endpoint'           => 'http://localhost:11434/api/generate',
					'ai_faq_model'              => 'llama3.1:8b',
					'ai_faq_timeout'            => 45,
					'ai_faq_openai_api_key'     => '',
					'ai_faq_anthropic_api_key'  => '',
					'ai_faq_gemini_api_key'     => '',
					'ai_faq_openrouter_api_key' => '',
					'ai_faq_groq_api_key'       => '',
					'ai_faq_perplexity_api_key' => '',
					'ai_faq_custom_api_key'     => '',
					'video_title_color'         => '#020617',
					'video_title_size'          => 'clamp(34px,5vw,68px)',
					'video_title_font_family'   => 'Avenir Next, Segoe UI, sans-serif',
					'video_title_weight'        => '800',
					'video_body_color'          => '#475569',
					'video_body_size'           => '17px',
					'video_body_font_family'    => 'Avenir Next, Segoe UI, sans-serif',
					'video_body_line_height'    => '1.8',
					'video_accent_color'        => '#1d4ed8',
					'video_page_background'     => '#f8fafc',
					'video_panel_background'    => '#ffffff',
					'video_meta_background'     => '#eff6ff',
					'video_border_color'        => '#cbd5e1',
					'video_border_radius'       => '28px',
					'video_player_radius'       => '32px',
					'video_panel_shadow'        => '0 18px 48px rgba(15,23,42,.08)',
					'video_shell_width'         => '1240px',
					'video_back_button_text'    => 'Back to Videos',
					'video_back_button_link'    => '',
				)
			);
		}

		private function get_empty_template() {
			return array(
				'id'          => '',
				'name'        => '',
				'type'        => 'Organization',
				'description' => '',
				'status'      => 'publish',
				'fields'      => array(),
				'mapping'     => array(),
				'conditions'  => array(
					'mode'    => 'all',
					'include' => array(
						array(
							'type'     => 'sitewide',
							'operator' => 'equals',
							'value'    => '1',
						),
					),
					'exclude' => array(),
				),
				'entities'    => array(),
			);
		}

		private function get_preset_templates() {
			return array(
				'local-business' => array(
					'name'        => 'Local Business Starter',
					'type'        => 'LocalBusiness',
					'icon'        => 'dashicons-store',
					'description' => 'Business details, address, opening hours and contact points.',
					'fields'      => array(
						'name'      => '{{site.name}}',
						'url'       => '{{site.url}}',
						'telephone' => get_option( 'kpsp_org_phone', '' ),
						'address'   => wp_json_encode(
							array(
								'@type'           => 'PostalAddress',
								'streetAddress'   => '',
								'addressLocality' => '',
								'postalCode'      => '',
								'addressCountry'  => 'GB',
							),
							JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
						),
						'image'     => get_option( 'kpsp_org_logo', '' ),
					),
					'mapping'     => array(),
				),
				'article'        => array(
					'name'        => 'Article Starter',
					'type'        => 'Article',
					'icon'        => 'dashicons-media-document',
					'description' => 'Blog and editorial content with headline, author and publisher support.',
					'fields'      => array(
						'headline'         => '{{post.title}}',
						'datePublished'    => '{{post.datePublished}}',
						'dateModified'     => '{{post.dateModified}}',
						'description'      => '{{post.excerpt}}',
						'image'            => '{{post.image}}',
						'mainEntityOfPage' => '{{post.url}}',
					),
					'mapping'     => array(
						'author' => '{{author.name}}',
					),
				),
				'service'        => array(
					'name'        => 'Service Starter',
					'type'        => 'Service',
					'icon'        => 'dashicons-admin-tools',
					'description' => 'Ideal for agency, SEO and local service pages.',
					'fields'      => array(
						'name'        => '{{post.title}}',
						'description' => '{{post.excerpt}}',
						'serviceType' => '',
						'areaServed'  => '',
					),
					'mapping'     => array(),
				),
				'product'        => array(
					'name'        => 'Product Starter',
					'type'        => 'Product',
					'icon'        => 'dashicons-cart',
					'description' => 'Product markup with image, offers and brand linking.',
					'fields'      => array(
						'name'        => '{{post.title}}',
						'description' => '{{post.excerpt}}',
						'image'       => '{{post.image}}',
						'offers'      => wp_json_encode(
							array(
								'@type'         => 'Offer',
								'price'         => '',
								'priceCurrency' => 'GBP',
								'availability'  => 'https://schema.org/InStock',
								'url'           => '{{post.url}}',
							),
							JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
						),
					),
					'mapping'     => array(),
				),
				'merchant-product' => array(
					'name'        => 'Merchant Product Pro',
					'type'        => 'Product',
					'icon'        => 'dashicons-products',
					'description' => 'Commerce-ready product schema with shipping, returns, GTIN, and pros/cons support.',
					'fields'      => array(
						'name'                    => '{{post.title}}',
						'description'             => '{{post.excerpt}}',
						'image'                   => '{{post.image}}',
						'sku'                     => '{{meta._sku}}',
						'gtin'                    => '{{meta._gtin}}',
						'brand'                   => '{{site.name}}',
						'offers'                  => wp_json_encode(
							array(
								'@type'         => 'Offer',
								'price'         => '',
								'priceCurrency' => 'GBP',
								'availability'  => 'https://schema.org/InStock',
								'url'           => '{{post.url}}',
							),
							JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
						),
						'shippingDetails'         => '',
						'hasMerchantReturnPolicy' => '',
						'positiveNotes'           => "Fast setup\nHigh quality support\nWorks well for service businesses",
						'negativeNotes'           => "Needs configuration\nPremium features may cost extra",
					),
					'mapping'     => array(),
				),
				'faq'            => array(
					'name'        => 'FAQ Starter',
					'type'        => 'FAQ',
					'icon'        => 'dashicons-editor-help',
					'description' => 'Simple question and answer schema using one line per item.',
					'fields'      => array(
						'mainEntity' => "What services do you offer? | We provide tailored digital marketing services.\nHow quickly can you start? | Most projects can start within a few working days.",
					),
					'mapping'     => array(),
				),
				'qa-page'        => array(
					'name'        => 'Q&A Starter',
					'type'        => 'QAPage',
					'icon'        => 'dashicons-format-chat',
					'description' => 'Question and answer pages using one line per accepted answer.',
					'fields'      => array(
						'mainEntity' => "How long does setup take? | Most setups are completed within one week.\nWhat do you need from us? | Access details, goals, and any brand guidelines.",
					),
					'mapping'     => array(),
				),
				'howto'          => array(
					'name'        => 'HowTo Starter',
					'type'        => 'HowTo',
					'icon'        => 'dashicons-list-view',
					'description' => 'Step-by-step instructions for tutorials and processes.',
					'fields'      => array(
						'name'        => '{{post.title}}',
						'description' => '{{post.excerpt}}',
						'step'        => "Audit the current setup\nCollect stakeholder inputs\nImplement the agreed changes\nReview the result and publish",
					),
					'mapping'     => array(),
				),
				'dataset'        => array(
					'name'        => 'Dataset Starter',
					'type'        => 'Dataset',
					'icon'        => 'dashicons-database',
					'description' => 'Structured data for reports, indexes, and downloadable datasets.',
					'fields'      => array(
						'name'        => '{{post.title}}',
						'description' => '{{post.excerpt}}',
						'url'         => '{{post.url}}',
						'keywords'    => 'seo, schema, analytics',
					),
					'mapping'     => array(),
				),
				'location-page'  => array(
					'name'        => 'Location Page Pro',
					'type'        => 'LocalBusiness',
					'icon'        => 'dashicons-location',
					'description' => 'Location landing page schema with geo, opening hours, and area served support.',
					'fields'      => array(
						'name'                      => '{{site.name}}',
						'url'                       => '{{post.url}}',
						'telephone'                 => get_option( 'kpsp_org_phone', '' ),
						'address'                   => wp_json_encode(
							array(
								'@type'           => 'PostalAddress',
								'streetAddress'   => '',
								'addressLocality' => '',
								'postalCode'      => '',
								'addressCountry'  => 'GB',
							),
							JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
						),
						'geo'                       => '',
						'areaServed'                => '',
						'openingHoursSpecification' => '',
					),
					'mapping'     => array(),
				),
				'person'         => array(
					'name'        => 'Person Starter',
					'type'        => 'Person',
					'icon'        => 'dashicons-businessperson',
					'description' => 'Founder, author or key team member schema.',
					'fields'      => array(
						'name'        => '{{author.name}}',
						'description' => '{{post.excerpt}}',
						'url'         => '{{post.url}}',
						'image'       => '{{post.image}}',
					),
					'mapping'     => array(),
				),
				'job-posting'    => array(
					'name'        => 'Job Posting Starter',
					'type'        => 'JobPosting',
					'icon'        => 'dashicons-id',
					'description' => 'Recruitment pages with job details and hiring organization.',
					'fields'      => array(
						'title'              => '{{post.title}}',
						'description'        => '{{post.content}}',
						'datePosted'         => '{{post.datePublished}}',
						'validThrough'       => '',
						'employmentType'     => '',
						'hiringOrganization' => wp_json_encode( array( '@type' => 'Organization', 'name' => '{{site.name}}', 'sameAs' => '{{site.url}}' ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
						'jobLocation'        => wp_json_encode( array( '@type' => 'Place', 'address' => array( '@type' => 'PostalAddress', 'addressCountry' => 'GB' ) ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					),
					'mapping'     => array(),
				),
				'recipe'         => array(
					'name'        => 'Recipe Starter',
					'type'        => 'Recipe',
					'icon'        => 'dashicons-carrot',
					'description' => 'Recipe pages with ingredients, instructions and image.',
					'fields'      => array(
						'name'               => '{{post.title}}',
						'description'        => '{{post.excerpt}}',
						'image'              => '{{post.image}}',
						'recipeIngredient'   => "[\"2 eggs\",\"200g flour\",\"1 cup milk\"]",
						'recipeInstructions' => "Mix ingredients\nBake for 25 minutes\nServe warm",
					),
					'mapping'     => array(),
				),
			);
		}

		private function get_preset_template( $preset_key ) {
			$presets = $this->get_preset_templates();
			if ( ! isset( $presets[ $preset_key ] ) ) {
				return $this->get_empty_template();
			}

			$preset = $presets[ $preset_key ];

			return array(
				'id'          => '',
				'name'        => $preset['name'],
				'type'        => $preset['type'],
				'description' => $preset['description'],
				'status'      => 'publish',
				'fields'      => $preset['fields'],
				'mapping'     => $preset['mapping'],
				'conditions'  => array(
					'mode'    => 'all',
					'include' => array(
						array(
							'type'     => 'sitewide',
							'operator' => 'equals',
							'value'    => '1',
						),
					),
					'exclude' => array(),
				),
				'entities'    => array(),
			);
		}

		private function get_empty_entity() {
			return array(
				'id'          => '',
				'name'        => '',
				'type'        => 'Organization',
				'description' => '',
				'properties'  => array(
					'url'       => '',
					'image'     => '',
					'knowsAbout'=> '',
					'areaServed'=> '',
					'sameAs'    => '',
					'wikipedia' => '',
					'wikidata'  => '',
				),
			);
		}

		private function get_preview_post() {
			$post = get_posts( array( 'post_type' => 'any', 'post_status' => 'publish', 'numberposts' => 1 ) );
			return ! empty( $post ) ? $post[0] : null;
		}

		private function get_entity_link_fields() {
			return array( 'publisher', 'brand', 'founder', 'provider', 'author', 'organizer', 'worksFor', 'about', 'mentions', 'reviewedBy' );
		}

		private function get_condition_presets() {
			return array(
				'service-pages' => array(
					'name'        => 'Service Pages',
					'icon'        => 'dashicons-admin-tools',
					'description' => 'Targets pages that look like service or solution landing pages.',
					'conditions'  => array(
						'mode'    => 'all',
						'include' => array(
							array(
								'type'     => 'post_type',
								'operator' => 'equals',
								'value'    => 'page',
							),
							array(
								'type'     => 'url_contains',
								'operator' => 'contains',
								'value'    => 'service',
							),
						),
						'exclude' => array(),
					),
				),
				'blog-posts'    => array(
					'name'        => 'Blog Posts',
					'icon'        => 'dashicons-media-document',
					'description' => 'Assigns templates to standard editorial blog content.',
					'conditions'  => array(
						'mode'    => 'all',
						'include' => array(
							array(
								'type'     => 'post_type',
								'operator' => 'equals',
								'value'    => 'post',
							),
						),
						'exclude' => array(),
					),
				),
				'video-library' => array(
					'name'        => 'Video Library',
					'icon'        => 'dashicons-video-alt3',
					'description' => 'Good for dedicated video entries and pages with featured media.',
					'conditions'  => array(
						'mode'    => 'any',
						'include' => array(
							array(
								'type'     => 'post_type',
								'operator' => 'equals',
								'value'    => 'kpsp_video',
							),
							array(
								'type'     => 'has_thumbnail',
								'operator' => 'equals',
								'value'    => '1',
							),
						),
						'exclude' => array(),
					),
				),
				'product-pages' => array(
					'name'        => 'Product Pages',
					'icon'        => 'dashicons-cart',
					'description' => 'Targets product or shop-style URLs with product-focused slugs.',
					'conditions'  => array(
						'mode'    => 'any',
						'include' => array(
							array(
								'type'     => 'post_type',
								'operator' => 'equals',
								'value'    => 'product',
							),
							array(
								'type'     => 'url_contains',
								'operator' => 'contains',
								'value'    => 'product',
							),
						),
						'exclude' => array(),
					),
				),
				'local-pages'   => array(
					'name'        => 'Local Pages',
					'icon'        => 'dashicons-location-alt',
					'description' => 'Useful for area pages, city pages, and location-specific landing pages.',
					'conditions'  => array(
						'mode'    => 'any',
						'include' => array(
							array(
								'type'     => 'url_contains',
								'operator' => 'contains',
								'value'    => 'location',
							),
							array(
								'type'     => 'url_contains',
								'operator' => 'contains',
								'value'    => 'city',
							),
						),
						'exclude' => array(),
					),
				),
				'author-pages'  => array(
					'name'        => 'Author Led Content',
					'icon'        => 'dashicons-businessperson',
					'description' => 'Targets content from a named author or contributor relationship.',
					'conditions'  => array(
						'mode'    => 'all',
						'include' => array(
							array(
								'type'     => 'author',
								'operator' => 'contains',
								'value'    => '',
							),
						),
						'exclude' => array(),
					),
				),
			);
		}

		private function get_condition_preset( $preset_key ) {
			$presets = $this->get_condition_presets();
			return isset( $presets[ $preset_key ]['conditions'] ) ? $presets[ $preset_key ]['conditions'] : $this->get_empty_template()['conditions'];
		}

		private function get_schema_types() {
			return array(
				'Organization'       => array( 'schema_type' => 'Organization', 'required' => array( 'name', 'url' ), 'optional' => array( 'logo', 'image', 'sameAs', 'founder', 'brand', 'contactPoint', 'description' ) ),
				'LocalBusiness'      => array( 'schema_type' => 'LocalBusiness', 'required' => array( 'name', 'address' ), 'optional' => array( 'url', 'telephone', 'priceRange', 'image', 'openingHoursSpecification', 'sameAs', 'geo' ) ),
				'Person'             => array( 'schema_type' => 'Person', 'required' => array( 'name' ), 'optional' => array( 'url', 'image', 'jobTitle', 'worksFor', 'sameAs', 'description' ) ),
				'Brand'              => array( 'schema_type' => 'Brand', 'required' => array( 'name' ), 'optional' => array( 'url', 'logo', 'sameAs', 'description' ) ),
				'Article'            => array( 'schema_type' => 'Article', 'required' => array( 'headline', 'datePublished', 'author' ), 'optional' => array( 'dateModified', 'image', 'publisher', 'description', 'mainEntityOfPage' ) ),
				'Service'            => array( 'schema_type' => 'Service', 'required' => array( 'name', 'provider' ), 'optional' => array( 'description', 'areaServed', 'serviceType', 'offers', 'brand' ) ),
				'Product'            => array( 'schema_type' => 'Product', 'required' => array( 'name' ), 'optional' => array( 'image', 'description', 'brand', 'offers', 'sku', 'gtin', 'mpn', 'category', 'material', 'color', 'size', 'aggregateRating', 'review', 'shippingDetails', 'hasMerchantReturnPolicy', 'positiveNotes', 'negativeNotes' ) ),
				'Review'             => array( 'schema_type' => 'Review', 'required' => array( 'author', 'reviewRating', 'itemReviewed' ), 'optional' => array( 'datePublished', 'reviewBody' ) ),
				'FAQ'                => array( 'schema_type' => 'FAQPage', 'required' => array( 'mainEntity' ), 'optional' => array() ),
				'QAPage'             => array( 'schema_type' => 'QAPage', 'required' => array( 'mainEntity' ), 'optional' => array() ),
				'HowTo'              => array( 'schema_type' => 'HowTo', 'required' => array( 'name', 'step' ), 'optional' => array( 'description', 'image', 'tool', 'supply', 'totalTime', 'estimatedCost' ) ),
				'Dataset'            => array( 'schema_type' => 'Dataset', 'required' => array( 'name', 'description' ), 'optional' => array( 'url', 'creator', 'license', 'keywords', 'distribution' ) ),
				'Recipe'             => array( 'schema_type' => 'Recipe', 'required' => array( 'name', 'recipeIngredient', 'recipeInstructions' ), 'optional' => array( 'image', 'author', 'description', 'cookTime', 'prepTime', 'recipeYield', 'nutrition' ) ),
				'VideoObject'        => array( 'schema_type' => 'VideoObject', 'required' => array( 'name', 'thumbnailUrl', 'uploadDate' ), 'optional' => array( 'description', 'embedUrl', 'contentUrl', 'duration', 'publisher' ) ),
				'Event'              => array( 'schema_type' => 'Event', 'required' => array( 'name', 'startDate', 'location' ), 'optional' => array( 'endDate', 'description', 'image', 'offers', 'organizer', 'eventAttendanceMode', 'eventStatus' ) ),
				'JobPosting'         => array( 'schema_type' => 'JobPosting', 'required' => array( 'title', 'description', 'datePosted', 'hiringOrganization', 'jobLocation' ), 'optional' => array( 'validThrough', 'employmentType', 'baseSalary', 'identifier' ) ),
				'Course'             => array( 'schema_type' => 'Course', 'required' => array( 'name', 'provider' ), 'optional' => array( 'description', 'hasCourseInstance', 'offers', 'image' ) ),
				'Book'               => array( 'schema_type' => 'Book', 'required' => array( 'name', 'author' ), 'optional' => array( 'image', 'isbn', 'bookFormat', 'publisher', 'datePublished' ) ),
				'SoftwareApplication'=> array( 'schema_type' => 'SoftwareApplication', 'required' => array( 'name', 'applicationCategory' ), 'optional' => array( 'operatingSystem', 'offers', 'aggregateRating', 'softwareVersion', 'downloadUrl' ) ),
				'Podcast'            => array( 'schema_type' => 'PodcastSeries', 'required' => array( 'name' ), 'optional' => array( 'description', 'url', 'image', 'publisher', 'sameAs' ) ),
				'Movie'              => array( 'schema_type' => 'Movie', 'required' => array( 'name' ), 'optional' => array( 'description', 'image', 'director', 'actor', 'dateCreated', 'duration' ) ),
				'VehicleListing'     => array( 'schema_type' => 'Vehicle', 'required' => array( 'name' ), 'optional' => array( 'brand', 'model', 'vehicleModelDate', 'mileageFromOdometer', 'offers', 'image', 'color', 'bodyType' ) ),
			);
		}

		private function get_fields_for_type( $type ) {
			$types = $this->get_schema_types();
			if ( ! isset( $types[ $type ] ) ) {
				return array();
			}

			return array_merge( $types[ $type ]['required'], $types[ $type ]['optional'] );
		}

		private function build_template_node( $template, $post = null ) {
			if ( empty( $template['type'] ) ) {
				return array();
			}

			$types = $this->get_schema_types();
			if ( ! isset( $types[ $template['type'] ] ) ) {
				return array();
			}

			$node = array(
				'@type' => $types[ $template['type'] ]['schema_type'],
				'@id'   => $this->build_template_node_id( $template, $post ),
			);

			foreach ( $template['fields'] as $field => $value ) {
				$resolved = $this->resolve_template_value( $field, $value, $template['mapping'], $post );
				if ( '' === $resolved || array() === $resolved ) {
					continue;
				}
				$node[ $field ] = $resolved;
			}

			if ( ! empty( $node['sameAs'] ) && is_string( $node['sameAs'] ) ) {
				$node['sameAs'] = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $node['sameAs'] ) ) ) );
			}

			if ( 'FAQ' === $template['type'] && ! empty( $node['mainEntity'] ) && is_string( $node['mainEntity'] ) ) {
				$items = preg_split( '/\r\n|\r|\n/', $node['mainEntity'] );
				$faq   = array();

				foreach ( $items as $item ) {
					if ( false === strpos( $item, '|' ) ) {
						continue;
					}

					list( $question, $answer ) = array_map( 'trim', explode( '|', $item, 2 ) );
					if ( $question && $answer ) {
						$faq[] = array(
							'@type'          => 'Question',
							'name'           => $question,
							'acceptedAnswer' => array(
								'@type' => 'Answer',
								'text'  => $answer,
							),
						);
					}
				}

				$node['mainEntity'] = $faq;
			}

			if ( 'QAPage' === $template['type'] && ! empty( $node['mainEntity'] ) && is_string( $node['mainEntity'] ) ) {
				$items = preg_split( '/\r\n|\r|\n/', $node['mainEntity'] );
				$qa    = array();

				foreach ( $items as $item ) {
					if ( false === strpos( $item, '|' ) ) {
						continue;
					}

					list( $question, $answer ) = array_map( 'trim', explode( '|', $item, 2 ) );
					if ( $question && $answer ) {
						$qa[] = array(
							'@type'          => 'Question',
							'name'           => $question,
							'acceptedAnswer' => array(
								'@type' => 'Answer',
								'text'  => $answer,
							),
						);
					}
				}

				$node['mainEntity'] = $qa;
			}

			if ( 'HowTo' === $template['type'] && ! empty( $node['step'] ) && is_string( $node['step'] ) ) {
				$steps = array();
				foreach ( preg_split( '/\r\n|\r|\n/', $node['step'] ) as $step_text ) {
					$step_text = trim( $step_text );
					if ( '' === $step_text ) {
						continue;
					}
					$steps[] = array(
						'@type' => 'HowToStep',
						'text'  => $step_text,
					);
				}
				$node['step'] = $steps;
			}

			if ( in_array( $template['type'], array( 'Product', 'LocalBusiness', 'Service' ), true ) ) {
				$node = $this->enrich_commerce_and_local_node( $node, $template['type'], $post );
			}

			if ( 'Review' === $template['type'] && ! empty( $node['reviewRating'] ) && ! is_array( $node['reviewRating'] ) ) {
				$node['reviewRating'] = array(
					'@type'       => 'Rating',
					'ratingValue' => $node['reviewRating'],
				);
			}

			foreach ( $template['entities'] as $property => $entity_id ) {
				if ( '' === $entity_id ) {
					continue;
				}

				$node[ $property ] = array(
					'@id' => home_url( '/#entity-' . sanitize_title( (string) $entity_id ) ),
				);
			}

			return $node;
		}

		private function build_template_node_id( $template, $post ) {
			$base = $post instanceof WP_Post ? get_permalink( $post ) : home_url( '/' );
			return trailingslashit( $base ) . '#schema-' . sanitize_title( (string) $template['id'] );
		}

		private function resolve_template_value( $field, $value, $mapping, $post ) {
			if ( isset( $mapping[ $field ] ) && '' !== trim( (string) $mapping[ $field ] ) ) {
				return $this->resolve_mapping_token( $mapping[ $field ], $post );
			}

			if ( is_array( $value ) ) {
				return $value;
			}

			$resolved = $this->replace_tokens( (string) $value, $post );
			$decoded  = json_decode( $resolved, true );

			return JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ? $decoded : $resolved;
		}

		private function resolve_mapping_token( $token, $post ) {
			$token = trim( (string) $token );
			if ( preg_match( '/^\{\{meta\.([a-zA-Z0-9_\-]+)\}\}$/', $token, $matches ) && $post instanceof WP_Post ) {
				return get_post_meta( $post->ID, $matches[1], true );
			}
			if ( preg_match( '/^\{\{entity\.([a-zA-Z0-9_\-]+)\.([a-zA-Z0-9_]+)\}\}$/', $token, $matches ) ) {
				$entity = $this->get_entity( sanitize_key( $matches[1] ) );
				if ( ! empty( $entity['properties'][ $matches[2] ] ) ) {
					return $entity['properties'][ $matches[2] ];
				}
				if ( 'name' === $matches[2] ) {
					return $entity['name'] ?? '';
				}
			}

			return $this->replace_tokens( $token, $post );
		}

		private function replace_tokens( $value, $post ) {
			$woo = $this->get_woocommerce_product_data( $post );
			$replacements = array(
				'{{site.name}}'          => get_bloginfo( 'name' ),
				'{{site.url}}'           => home_url( '/' ),
				'{{post.title}}'         => $post instanceof WP_Post ? get_the_title( $post ) : '',
				'{{post.content}}'       => $post instanceof WP_Post ? wp_strip_all_tags( apply_filters( 'the_content', $post->post_content ) ) : '',
				'{{post.excerpt}}'       => $post instanceof WP_Post ? wp_strip_all_tags( has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( $post->post_content, 55 ) ) : '',
				'{{post.image}}'         => $post instanceof WP_Post && has_post_thumbnail( $post ) ? wp_get_attachment_image_url( get_post_thumbnail_id( $post ), 'full' ) : '',
				'{{author.name}}'        => $post instanceof WP_Post ? get_the_author_meta( 'display_name', (int) $post->post_author ) : '',
				'{{post.datePublished}}' => $post instanceof WP_Post ? get_post_time( DATE_W3C, false, $post ) : '',
				'{{post.dateModified}}'  => $post instanceof WP_Post ? get_post_modified_time( DATE_W3C, false, $post ) : '',
				'{{post.url}}'           => $post instanceof WP_Post ? get_permalink( $post ) : home_url( '/' ),
				'{{post.slug}}'          => $post instanceof WP_Post ? $post->post_name : '',
				'{{post.type}}'          => $post instanceof WP_Post ? $post->post_type : '',
				'{{post.id}}'            => $post instanceof WP_Post ? (string) $post->ID : '',
				'{{woo.price}}'          => $woo['price'],
				'{{woo.currency}}'       => $woo['currency'],
				'{{woo.sku}}'            => $woo['sku'],
				'{{woo.gtin}}'           => $woo['gtin'],
				'{{woo.stock}}'          => $woo['availability'],
				'{{woo.brand}}'          => $woo['brand'],
			);

			return strtr( (string) $value, $replacements );
		}

		private function get_woocommerce_product_data( $post ) {
			$settings = $this->get_settings();
			$data     = array(
				'price'        => '',
				'currency'     => $settings['merchant_currency'],
				'sku'          => '',
				'gtin'         => '',
				'availability' => 'https://schema.org/InStock',
				'brand'        => $settings['merchant_brand_name'],
			);

			if ( ! $post instanceof WP_Post ) {
				return $data;
			}

			$data['sku']  = (string) get_post_meta( $post->ID, '_sku', true );
			$data['gtin'] = (string) get_post_meta( $post->ID, $settings['merchant_gtin_meta_key'], true );

			if ( class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' ) && 'product' === $post->post_type ) {
				$product = wc_get_product( $post->ID );
				if ( $product ) {
					$data['price']        = (string) $product->get_price();
					$data['currency']     = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : $data['currency'];
					$data['sku']          = $product->get_sku() ? $product->get_sku() : $data['sku'];
					$data['availability'] = $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock';
				}
			} else {
				$data['price'] = (string) get_post_meta( $post->ID, '_price', true );
			}

			return $data;
		}

		private function matches_conditions( $conditions, $post ) {
			$conditions    = wp_parse_args( is_array( $conditions ) ? $conditions : array(), array( 'mode' => 'all', 'include' => array(), 'exclude' => array() ) );
			$include_match = $this->match_group( $conditions['include'], $conditions['mode'], $post );
			if ( ! $include_match ) {
				return false;
			}

			return ! $this->match_group( $conditions['exclude'], 'any', $post );
		}

		private function match_group( $rules, $mode, $post ) {
			if ( empty( $rules ) || ! is_array( $rules ) ) {
				return false;
			}

			$matches = array();
			foreach ( $rules as $rule ) {
				$matches[] = $this->match_rule( $rule, $post );
			}

			return 'any' === $mode ? in_array( true, $matches, true ) : ! in_array( false, $matches, true );
		}

		private function match_rule( $rule, $post ) {
			$type     = isset( $rule['type'] ) ? $rule['type'] : '';
			$operator = isset( $rule['operator'] ) ? $rule['operator'] : 'equals';
			$value    = isset( $rule['value'] ) ? (string) $rule['value'] : '';

			switch ( $type ) {
				case 'sitewide':
					return true;
				case 'post_type':
					return $post instanceof WP_Post ? $this->compare_value( $post->post_type, $operator, $value ) : false;
				case 'category':
					if ( ! $post instanceof WP_Post ) {
						return false;
					}
					$terms = wp_get_post_terms( $post->ID, 'category', array( 'fields' => 'slugs' ) );
					foreach ( $terms as $term ) {
						if ( $this->compare_value( $term, $operator, $value ) ) {
							return true;
						}
					}
					return false;
				case 'post_tag':
					if ( ! $post instanceof WP_Post ) {
						return false;
					}
					$terms = wp_get_post_terms( $post->ID, 'post_tag', array( 'fields' => 'slugs' ) );
					foreach ( $terms as $term ) {
						if ( $this->compare_value( $term, $operator, $value ) ) {
							return true;
						}
					}
					return false;
				case 'taxonomy_term':
					if ( ! $post instanceof WP_Post || false === strpos( $value, ':' ) ) {
						return false;
					}
					list( $taxonomy, $term_slug ) = array_map( 'trim', explode( ':', $value, 2 ) );
					$terms = wp_get_post_terms( $post->ID, $taxonomy, array( 'fields' => 'slugs' ) );
					foreach ( $terms as $term ) {
						if ( $this->compare_value( $term, $operator, $term_slug ) ) {
							return true;
						}
					}
					return false;
				case 'specific_post':
					return $post instanceof WP_Post ? $this->compare_value( (string) $post->ID, $operator, $value ) : false;
				case 'author':
					return $post instanceof WP_Post ? $this->compare_value( get_the_author_meta( 'display_name', (int) $post->post_author ), $operator, $value ) : false;
				case 'page_template':
					return $post instanceof WP_Post ? $this->compare_value( (string) get_page_template_slug( $post ), $operator, $value ) : false;
				case 'meta_key':
					if ( ! $post instanceof WP_Post ) {
						return false;
					}
					$meta_value = get_post_meta( $post->ID, $value, true );
					return $this->compare_value( '' === trim( (string) $meta_value ) ? '' : '1', $operator, '1' );
				case 'has_thumbnail':
					return $post instanceof WP_Post ? $this->compare_value( has_post_thumbnail( $post ) ? '1' : '0', $operator, $value ) : false;
				case 'url_contains':
					global $wp;
					$current_url = home_url( isset( $wp->request ) ? $wp->request : '' );
					return $this->compare_value( $current_url, $operator, $value );
				default:
					return false;
			}
		}

		private function enrich_commerce_and_local_node( $node, $template_type, $post ) {
			$settings = $this->get_settings();

			if ( 'Product' === $template_type ) {
				$woo = $this->get_woocommerce_product_data( $post );

				if ( empty( $node['sku'] ) && '' !== $woo['sku'] ) {
					$node['sku'] = $woo['sku'];
				}
				if ( empty( $node['gtin'] ) && '' !== $woo['gtin'] ) {
					$node['gtin'] = $woo['gtin'];
				}
				if ( empty( $node['brand'] ) && '' !== $woo['brand'] ) {
					$node['brand'] = array(
						'@type' => 'Brand',
						'name'  => $woo['brand'],
					);
				} elseif ( ! empty( $node['brand'] ) && is_string( $node['brand'] ) ) {
					$node['brand'] = array(
						'@type' => 'Brand',
						'name'  => $node['brand'],
					);
				}

				if ( empty( $node['offers'] ) ) {
					$node['offers'] = array(
						'@type'         => 'Offer',
						'price'         => $woo['price'],
						'priceCurrency' => $woo['currency'],
						'availability'  => $woo['availability'],
						'url'           => $post instanceof WP_Post ? get_permalink( $post ) : home_url( '/' ),
					);
				} elseif ( is_array( $node['offers'] ) ) {
					if ( empty( $node['offers']['price'] ) && '' !== $woo['price'] ) {
						$node['offers']['price'] = $woo['price'];
					}
					if ( empty( $node['offers']['priceCurrency'] ) ) {
						$node['offers']['priceCurrency'] = $woo['currency'];
					}
					if ( empty( $node['offers']['availability'] ) ) {
						$node['offers']['availability'] = $woo['availability'];
					}
				}

				if ( empty( $node['shippingDetails'] ) ) {
					$node['shippingDetails'] = array(
						'@type'        => 'OfferShippingDetails',
						'shippingRate' => array(
							'@type'    => 'MonetaryAmount',
							'value'    => $settings['merchant_shipping_rate'],
							'currency' => $settings['merchant_currency'],
						),
					);
				}

				if ( empty( $node['hasMerchantReturnPolicy'] ) ) {
					$node['hasMerchantReturnPolicy'] = array(
						'@type'                 => 'MerchantReturnPolicy',
						'merchantReturnDays'    => (int) $settings['merchant_return_days'],
						'returnPolicyCategory'  => 'https://schema.org/MerchantReturnFiniteReturnWindow',
						'url'                   => $settings['merchant_return_policy_url'],
					);
				}

				if ( ! empty( $node['positiveNotes'] ) && is_string( $node['positiveNotes'] ) ) {
					$node['positiveNotes'] = $this->build_notes_item_list( $node['positiveNotes'] );
				}
				if ( ! empty( $node['negativeNotes'] ) && is_string( $node['negativeNotes'] ) ) {
					$node['negativeNotes'] = $this->build_notes_item_list( $node['negativeNotes'] );
				}
			}

			if ( in_array( $template_type, array( 'LocalBusiness', 'Service' ), true ) ) {
				if ( empty( $node['areaServed'] ) && '' !== trim( $settings['local_area_served'] ) ) {
					$node['areaServed'] = $this->build_area_served_list( $settings['local_area_served'] );
				} elseif ( ! empty( $node['areaServed'] ) && is_string( $node['areaServed'] ) ) {
					$node['areaServed'] = $this->build_area_served_list( $node['areaServed'] );
				}

				if ( empty( $node['geo'] ) && '' !== trim( $settings['local_geo_latitude'] ) && '' !== trim( $settings['local_geo_longitude'] ) ) {
					$node['geo'] = array(
						'@type'     => 'GeoCoordinates',
						'latitude'  => $settings['local_geo_latitude'],
						'longitude' => $settings['local_geo_longitude'],
					);
				}

				if ( empty( $node['openingHoursSpecification'] ) && '' !== trim( $settings['local_opening_hours'] ) ) {
					$node['openingHoursSpecification'] = $this->build_opening_hours_specification( $settings['local_opening_hours'], $settings['local_holiday_hours'] );
				} elseif ( ! empty( $node['openingHoursSpecification'] ) && is_string( $node['openingHoursSpecification'] ) ) {
					$node['openingHoursSpecification'] = $this->build_opening_hours_specification( $node['openingHoursSpecification'], '' );
				}
			}

			return $node;
		}

		private function build_notes_item_list( $text ) {
			$items = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $text ) ) ) );
			$list  = array();

			foreach ( $items as $index => $item ) {
				$list[] = array(
					'@type'    => 'ListItem',
					'position' => $index + 1,
					'name'     => $item,
				);
			}

			return array(
				'@type'           => 'ItemList',
				'itemListElement' => $list,
			);
		}

		private function build_area_served_list( $text ) {
			$areas = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $text ) ) ) );
			$list  = array();

			foreach ( $areas as $area ) {
				$list[] = array(
					'@type' => 'Place',
					'name'  => $area,
				);
			}

			return $list;
		}

		private function build_opening_hours_specification( $hours_text, $holiday_text ) {
			$hours = array();
			foreach ( preg_split( '/\r\n|\r|\n/', (string) $hours_text ) as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}
				$parts = array_map( 'trim', explode( '|', $line ) );
				if ( count( $parts ) < 3 ) {
					continue;
				}
				$hours[] = array(
					'@type'    => 'OpeningHoursSpecification',
					'dayOfWeek'=> 'https://schema.org/' . ucfirst( strtolower( $parts[0] ) ),
					'opens'    => $parts[1],
					'closes'   => $parts[2],
				);
			}

			foreach ( preg_split( '/\r\n|\r|\n/', (string) $holiday_text ) as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}
				$parts = array_map( 'trim', explode( '|', $line ) );
				if ( count( $parts ) < 2 ) {
					continue;
				}
				$entry = array(
					'@type'         => 'OpeningHoursSpecification',
					'validFrom'     => $parts[0],
					'validThrough'  => $parts[0],
				);
				if ( isset( $parts[1] ) && 'closed' === strtolower( $parts[1] ) ) {
					$entry['opens']  = '00:00';
					$entry['closes'] = '00:00';
				} elseif ( count( $parts ) >= 3 ) {
					$entry['opens']  = $parts[1];
					$entry['closes'] = $parts[2];
				}
				$hours[] = $entry;
			}

			return $hours;
		}

		private function compare_value( $actual, $operator, $expected ) {
			$actual   = strtolower( (string) $actual );
			$expected = strtolower( (string) $expected );
			switch ( $operator ) {
				case 'exists':
					return '' !== $actual;
				case 'not_exists':
					return '' === $actual;
				case 'contains':
					return false !== strpos( $actual, $expected );
				case 'not_contains':
					return false === strpos( $actual, $expected );
				case 'not_equals':
					return $actual !== $expected;
				case 'equals':
				default:
					return $actual === $expected;
			}
		}

		private function append_linked_entities( $graph, &$seen, $template, $protect_duplicates ) {
			foreach ( $template['entities'] as $entity_id ) {
				if ( '' === $entity_id ) {
					continue;
				}

				$entity = $this->get_entity( $entity_id );
				if ( empty( $entity['name'] ) ) {
					continue;
				}

				$node = array(
					'@type' => $entity['type'],
					'@id'   => home_url( '/#entity-' . sanitize_title( (string) $entity['id'] ) ),
					'name'  => $entity['name'],
				);

				if ( ! empty( $entity['properties']['url'] ) ) {
					$node['url'] = esc_url_raw( (string) $entity['properties']['url'] );
				}
				if ( ! empty( $entity['properties']['image'] ) ) {
					$node['image'] = esc_url_raw( (string) $entity['properties']['image'] );
				}
				if ( ! empty( $entity['description'] ) ) {
					$node['description'] = sanitize_text_field( (string) $entity['description'] );
				}
				if ( ! empty( $entity['properties']['knowsAbout'] ) ) {
					$topics = is_array( $entity['properties']['knowsAbout'] ) ? $entity['properties']['knowsAbout'] : array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $entity['properties']['knowsAbout'] ) ) );
					if ( ! empty( $topics ) ) {
						$node['knowsAbout'] = array_values( $topics );
					}
				}
				if ( ! empty( $entity['properties']['areaServed'] ) ) {
					$areas = is_array( $entity['properties']['areaServed'] ) ? $entity['properties']['areaServed'] : array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $entity['properties']['areaServed'] ) ) );
					if ( ! empty( $areas ) ) {
						$node['areaServed'] = array_values( $areas );
					}
				}

				$same_as = array();
				if ( ! empty( $entity['properties']['sameAs'] ) ) {
					$same_as = is_array( $entity['properties']['sameAs'] ) ? $entity['properties']['sameAs'] : array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $entity['properties']['sameAs'] ) ) );
				}
				if ( ! empty( $entity['properties']['wikipedia'] ) ) {
					$same_as[] = esc_url_raw( (string) $entity['properties']['wikipedia'] );
				}
				if ( ! empty( $entity['properties']['wikidata'] ) ) {
					$same_as[] = esc_url_raw( (string) $entity['properties']['wikidata'] );
				}
				if ( ! empty( $same_as ) ) {
					$node['sameAs'] = array_values( array_unique( $same_as ) );
				}

				$graph = $this->append_node( $graph, $seen, $node, $protect_duplicates );
			}

			return $graph;
		}

		private function append_node( $graph, &$seen, $node, $protect_duplicates ) {
			if ( ! $protect_duplicates ) {
				$graph[] = $node;
				return $graph;
			}

			$key = ! empty( $node['@id'] ) ? (string) $node['@id'] : md5( wp_json_encode( $node ) );
			if ( isset( $seen[ $key ] ) ) {
				return $graph;
			}

			$seen[ $key ] = true;
			$graph[]      = $node;

			return $graph;
		}

		private function validate_template( $template ) {
			$errors = array();

			if ( '' === $template['name'] ) {
				$errors[] = 'Template name is required.';
			}

			if ( ! isset( $this->get_schema_types()[ $template['type'] ] ) ) {
				$errors[] = 'A valid schema type is required.';
			}

			if ( empty( $template['conditions']['include'] ) ) {
				$errors[] = 'At least one include rule is required.';
			}

			return $errors;
		}

		private function validate_schema_node( $node, $type ) {
			$types  = $this->get_schema_types();
			$errors = array();

			if ( ! isset( $types[ $type ] ) ) {
				return array( 'Unsupported schema type.' );
			}

			foreach ( $types[ $type ]['required'] as $required ) {
				if ( ! isset( $node[ $required ] ) || $this->is_blank_value( $node[ $required ] ) ) {
					$errors[] = $type . ' requires "' . $required . '".';
				}
			}

			return $errors;
		}

		private function validate_json_text( $json ) {
			$json = trim( (string) $json );
			if ( '' === $json ) {
				return array( 'valid' => true, 'errors' => array(), 'data' => null );
			}

			$data = json_decode( $json, true );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				return array( 'valid' => false, 'errors' => array( json_last_error_msg() ), 'data' => null );
			}

			return array( 'valid' => true, 'errors' => array(), 'data' => $data );
		}

		private function sanitize_fields( $fields ) {
			$clean = array();
			if ( ! is_array( $fields ) ) {
				return $clean;
			}

			foreach ( $fields as $field => $value ) {
				$key = $this->sanitize_schema_key( $field );
				if ( is_array( $value ) ) {
					$clean[ $key ] = $value;
					continue;
				}

				$raw     = wp_unslash( $value );
				$decoded = json_decode( (string) $raw, true );
				$clean[ $key ] = JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ? $decoded : sanitize_textarea_field( (string) $raw );
			}

			return $clean;
		}

		private function sanitize_mapping( $mapping ) {
			$clean = array();
			if ( ! is_array( $mapping ) ) {
				return $clean;
			}
			foreach ( $mapping as $field => $value ) {
				$clean[ $this->sanitize_schema_key( $field ) ] = sanitize_text_field( wp_unslash( $value ) );
			}
			return $clean;
		}

		private function sanitize_conditions( $conditions ) {
			$include = array();
			$exclude = array();
			foreach ( array( 'include', 'exclude' ) as $group ) {
				if ( empty( $conditions[ $group ] ) || ! is_array( $conditions[ $group ] ) ) {
					continue;
				}
				foreach ( $conditions[ $group ] as $rule ) {
					if ( empty( $rule['type'] ) ) {
						continue;
					}
					${$group}[] = array(
						'type'     => sanitize_key( (string) $rule['type'] ),
						'operator' => sanitize_key( (string) ( $rule['operator'] ?? 'equals' ) ),
						'value'    => sanitize_text_field( (string) ( $rule['value'] ?? '' ) ),
					);
				}
			}

			return array(
				'mode'    => isset( $conditions['mode'] ) && 'any' === $conditions['mode'] ? 'any' : 'all',
				'include' => $include,
				'exclude' => $exclude,
			);
		}

		private function sanitize_entities( $entities ) {
			$clean = array();
			if ( ! is_array( $entities ) ) {
				return $clean;
			}

			foreach ( $entities as $property => $entity_id ) {
				if ( '' === trim( (string) $entity_id ) ) {
					continue;
				}
				$clean[ $this->sanitize_schema_key( $property ) ] = sanitize_key( (string) $entity_id );
			}

			return $clean;
		}

		private function sanitize_schema_key( $key ) {
			return preg_replace( '/[^A-Za-z0-9_]/', '', (string) $key );
		}

		private function sanitize_capability( $capability ) {
			$capability = sanitize_key( (string) $capability );
			$allowed    = array_keys( $this->get_capability_options() );
			return in_array( $capability, $allowed, true ) ? $capability : 'manage_options';
		}

		private function get_capability_options() {
			return array(
				'manage_options' => 'Administrators only',
				'edit_pages'     => 'Editors and above',
				'publish_posts'  => 'Authors and above',
			);
		}

		private function render_capability_select( $name, $selected ) {
			echo '<select name="' . esc_attr( $name ) . '">';
			foreach ( $this->get_capability_options() as $value => $label ) {
				echo '<option value="' . esc_attr( $value ) . '" ' . selected( $selected, $value, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
		}

		private function add_history_snapshot( $label ) {
			$history = $this->get_history();
			array_unshift(
				$history,
				array(
					'id'         => 'snap_' . wp_generate_uuid4(),
					'label'      => sanitize_text_field( $label ),
					'created_at' => gmdate( DATE_W3C ),
					'payload'    => $this->get_export_pack(),
				)
			);
			$history = array_slice( $history, 0, 20 );
			update_option( self::OPTION_HISTORY, $history, false );
		}

		private function get_history() {
			$history = get_option( self::OPTION_HISTORY, array() );
			return is_array( $history ) ? $history : array();
		}

		private function get_snapshot( $snapshot_id ) {
			foreach ( $this->get_history() as $snapshot ) {
				if ( isset( $snapshot['id'] ) && $snapshot_id === $snapshot['id'] ) {
					return $snapshot;
				}
			}

			return array();
		}

		private function summarize_snapshot( $snapshot ) {
			$payload        = isset( $snapshot['payload'] ) && is_array( $snapshot['payload'] ) ? $snapshot['payload'] : array();
			$template_count = isset( $payload['templates'] ) && is_array( $payload['templates'] ) ? count( $payload['templates'] ) : 0;
			$entity_count   = isset( $payload['entities'] ) && is_array( $payload['entities'] ) ? count( $payload['entities'] ) : 0;
			$override_count = isset( $payload['post_overrides'] ) && is_array( $payload['post_overrides'] ) ? count( $payload['post_overrides'] ) : 0;

			return sprintf( '%d templates, %d entities, %d post overrides', $template_count, $entity_count, $override_count );
		}

		private function format_snapshot_time( $date_string ) {
			$timestamp = strtotime( (string) $date_string );
			if ( ! $timestamp ) {
				return 'Unknown';
			}

			return wp_date( 'Y-m-d H:i', $timestamp );
		}

		private function render_visual_graph_preview( $nodes ) {
			if ( empty( $nodes ) || ! is_array( $nodes ) ) {
				echo '<p>No schema nodes detected for this URL.</p>';
				return;
			}

			echo '<div class="kpsp-pro-graph">';
			foreach ( $nodes as $node ) {
				$type = isset( $node['@type'] ) ? $node['@type'] : 'Unknown';
				$type = is_array( $type ) ? implode( ', ', $type ) : (string) $type;
				$id   = isset( $node['@id'] ) ? (string) $node['@id'] : '';
				$meta = array();

				foreach ( array( 'name', 'headline', 'url', 'description' ) as $key ) {
					if ( empty( $node[ $key ] ) || is_array( $node[ $key ] ) ) {
						continue;
					}
					$meta[] = sprintf( '<li><strong>%s:</strong> %s</li>', esc_html( $key ), esc_html( wp_trim_words( (string) $node[ $key ], 16 ) ) );
				}

				echo '<div class="kpsp-pro-graph-card">';
				echo '<strong>' . esc_html( $type ) . '</strong>';
				if ( '' !== $id ) {
					echo '<code>' . esc_html( $id ) . '</code>';
				}
				if ( ! empty( $meta ) ) {
					echo '<ul>' . implode( '', $meta ) . '</ul>';
				} else {
					echo '<p>Node detected with no previewable text fields.</p>';
				}
				echo '</div>';
			}
			echo '</div>';
		}

		private function render_type_select( $name, $selected ) {
			echo '<select name="' . esc_attr( $name ) . '">';
			foreach ( array_keys( $this->get_schema_types() ) as $type ) {
				echo '<option value="' . esc_attr( $type ) . '" ' . selected( $selected, $type, false ) . '>' . esc_html( $type ) . '</option>';
			}
			echo '</select>';
		}

		private function render_entity_select( $name, $selected ) {
			echo '<select name="' . esc_attr( $name ) . '"><option value="">None</option>';
			foreach ( $this->get_entities() as $entity ) {
				echo '<option value="' . esc_attr( $entity['id'] ) . '" ' . selected( $selected, $entity['id'], false ) . '>' . esc_html( $entity['name'] . ' (' . $entity['type'] . ')' ) . '</option>';
			}
			echo '</select>';
		}

		private function render_rules_editor( $rules, $name ) {
			$rules = ! empty( $rules ) ? $rules : array(
				array(
					'type'     => 'sitewide',
					'operator' => 'equals',
					'value'    => '1',
				),
			);
			?>
			<div class="kpsp-pro-rules">
				<?php foreach ( $rules as $index => $rule ) : ?>
					<div class="row">
						<select name="<?php echo esc_attr( $name . '[' . $index . '][type]' ); ?>">
							<?php foreach ( $this->get_rule_types() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $rule['type'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<select name="<?php echo esc_attr( $name . '[' . $index . '][operator]' ); ?>">
							<?php foreach ( $this->get_rule_operators() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $rule['operator'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<input type="text" class="regular-text" name="<?php echo esc_attr( $name . '[' . $index . '][value]' ); ?>" value="<?php echo esc_attr( $rule['value'] ); ?>">
					</div>
				<?php endforeach; ?>
			</div>
			<?php
		}

		private function get_rule_types() {
			return array(
				'sitewide'      => 'Sitewide',
				'post_type'     => 'Post Type',
				'category'      => 'Category',
				'post_tag'      => 'Tag',
				'taxonomy_term' => 'Custom Taxonomy Term',
				'author'        => 'Author Name',
				'page_template' => 'Page Template',
				'meta_key'      => 'Meta Key Exists',
				'has_thumbnail' => 'Has Featured Image',
				'specific_post' => 'Specific Post/Page ID',
				'url_contains'  => 'URL Contains',
			);
		}

		private function get_rule_operators() {
			return array(
				'exists'       => 'Exists',
				'not_exists'   => 'Does Not Exist',
				'equals'       => 'Equals',
				'not_equals'   => 'Not Equals',
				'contains'     => 'Contains',
				'not_contains' => 'Not Contains',
			);
		}

		private function form_value( $value ) {
			return is_array( $value ) ? wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : (string) $value;
		}

		private function parse_faq_override_rows( $value ) {
			$rows = array();
			$value = trim( (string) $value );
			if ( '' === $value ) {
				return array(
					array(
						'q' => '',
						'a' => '',
					),
				);
			}

			foreach ( preg_split( '/\r\n|\r|\n/', $value ) as $line ) {
				if ( false === strpos( $line, '|' ) ) {
					continue;
				}
				list( $question, $answer ) = array_map( 'trim', explode( '|', $line, 2 ) );
				$rows[] = array(
					'q' => $question,
					'a' => $answer,
				);
			}

			return ! empty( $rows ) ? $rows : array(
				array(
					'q' => '',
					'a' => '',
				),
			);
		}

		private function guard_admin_action( $nonce_action, $feature = 'settings' ) {
			if ( ! $this->can_access_feature( $feature ) ) {
				wp_die( 'You do not have permission to access this page.' );
			}

			check_admin_referer( $nonce_action );
		}

		private function redirect_with_notice( $page, $type, $message, $extra = array() ) {
			$args = array_merge(
				array(
					'page'              => $page,
					'kpsp_pro_notice'   => $message,
					'kpsp_pro_notice_t' => $type,
				),
				$extra
			);
			wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
			exit;
		}

		private function render_notice() {
			if ( empty( $_GET['kpsp_pro_notice'] ) ) {
				return;
			}

			$type    = isset( $_GET['kpsp_pro_notice_t'] ) && 'error' === $_GET['kpsp_pro_notice_t'] ? 'notice-error' : 'notice-success';
			$message = sanitize_text_field( wp_unslash( $_GET['kpsp_pro_notice'] ) );
			echo '<div class="notice kpsp-pro-notice ' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
		}

		private function is_blank_value( $value ) {
			if ( is_array( $value ) ) {
				return empty( $value );
			}

			return '' === trim( (string) $value );
		}
	}

	KPSP_Pro::boot();
}

