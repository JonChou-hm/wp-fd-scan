<?php
/**
 * Server-rendered cache-rule administration views.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Admin;

use BasilCache\Rules\Rule;

/**
 * Renders rule lists and accessible rule forms with late escaping.
 */
final class RuleView {

	/**
	 * Render explanatory cascade guidance and the create-rule link.
	 *
	 * @param string $page_url Canonical Rules screen URL.
	 */
	public function render_intro( string $page_url ): void {
		print '<p>';
		print esc_html__(
			'Rules apply only to otherwise eligible anonymous HTML requests.',
			'basil'
		);
		print ' ';
		print esc_html__(
			'Higher priority wins. Equal priority uses specificity, then the newer rule.',
			'basil'
		);
		print '</p>';
		print '<p>';
		print esc_html__(
			'Specificity descends from exact content through paths and categories to the site.',
			'basil'
		);
		print ' ';
		print esc_html__(
			'AND combines specificity. An exclusion vetoes a match without adding specificity.',
			'basil'
		);
		print '</p>';
		$create_url = wp_nonce_url(
			add_query_arg( 'basil_cache_view', 'create', $page_url ),
			'basil_cache_rule_view',
			'basil_cache_view_nonce'
		);
		print '<p><a class="button button-primary" href="';
		print esc_url( $create_url );
		print '">';
		print esc_html__( 'Add Rule', 'basil' );
		print '</a></p>';
	}

	/**
	 * Render a stable operation result notice.
	 *
	 * @param string $result Stable controller result code.
	 */
	public function render_result( string $result ): void {
		$messages = array(
			'created'  => __( 'Rule created.', 'basil' ),
			'updated'  => __( 'Rule updated.', 'basil' ),
			'deleted'  => __( 'Rule deleted.', 'basil' ),
			'enabled'  => __( 'Rule enabled.', 'basil' ),
			'disabled' => __( 'Rule disabled.', 'basil' ),
		);
		if ( ! isset( $messages[ $result ] ) ) {
			return;
		}

		$this->notice( 'success', $messages[ $result ] );
	}

	/**
	 * Render one escaped validation or persistence error.
	 *
	 * @param string $message Translated plain-text message.
	 */
	public function render_error( string $message ): void {
		$this->notice( 'error', $message );
	}

	/**
	 * Render all stored rules with protected row actions.
	 *
	 * @param array  $rules    Canonical rules in creation order.
	 * @param string $page_url Canonical Rules screen URL.
	 * @phpstan-param list<Rule> $rules
	 */
	public function render_list( array $rules, string $page_url ): void {
		if ( array() === $rules ) {
			print '<p>';
			print esc_html__(
				'No rules exist. Unmatched requests bypass the page cache.',
				'basil'
			);
			print '</p>';

			return;
		}

		print '<table class="widefat striped"><thead><tr>';
		print '<th scope="col">' . esc_html__( 'Rule', 'basil' ) . '</th>';
		print '<th scope="col">' . esc_html__( 'State', 'basil' ) . '</th>';
		print '<th scope="col">' . esc_html__( 'Priority', 'basil' ) . '</th>';
		print '<th scope="col">' . esc_html__( 'Action', 'basil' ) . '</th>';
		print '<th scope="col">' . esc_html__( 'Matches', 'basil' ) . '</th>';
		print '<th scope="col">' . esc_html__( 'Unless', 'basil' ) . '</th>';
		print '<th scope="col">' . esc_html__( 'Actions', 'basil' ) . '</th>';
		print '</tr></thead><tbody>';
		foreach ( $rules as $rule ) {
			$this->render_rule_row( $rule, $page_url );
		}
		print '</tbody></table>';
	}

	/**
	 * Render a create or edit form that remains usable without JavaScript.
	 *
	 * @param RuleFormData $form     Retained, individually sanitized fields.
	 * @param string       $page_url Canonical Rules screen URL.
	 */
	public function render_form( RuleFormData $form, string $page_url ): void {
		$is_edit = '' !== $form->id;
		print '<h2>';
		print $is_edit
			? esc_html__( 'Edit rule', 'basil' )
			: esc_html__( 'Add rule', 'basil' );
		print '</h2>';
		print '<form method="post" action="' . esc_url( $page_url ) . '">';
		print '<input type="hidden" name="basil_cache_rule_action" value="save">';
		print '<input type="hidden" name="basil_cache_rule_id" value="';
		print esc_attr( $form->id ) . '">';
		wp_nonce_field( 'basil_cache_rules', 'basil_cache_rule_nonce' );

		print '<table class="form-table" role="presentation"><tbody>';
		$this->text_row(
			'basil-cache-rule-name',
			'basil_cache_rule_name',
			__( 'Name', 'basil' ),
			$form->name,
			__( 'A concise label used only in Basil administration.', 'basil' ),
			'text',
			true
		);
		$this->text_row(
			'basil-cache-rule-priority',
			'basil_cache_rule_priority',
			__( 'Priority', 'basil' ),
			$form->priority,
			__( 'Signed 32-bit integer. Larger values win before specificity.', 'basil' ),
			'number',
			true
		);
		print '<tr><th scope="row">' . esc_html__( 'Enabled', 'basil' ) . '</th><td>';
		print '<label><input type="checkbox" name="basil_cache_rule_enabled" value="1" ';
		print checked( $form->enabled, true, false ) . '> ';
		print esc_html__( 'Allow this rule to participate in resolution', 'basil' );
		print '</label></td></tr>';
		$this->render_action_row( $form );
		$this->render_profile_row( $form );
		print '</tbody></table>';

		$this->render_tree_field(
			'match',
			__( 'Match', 'basil' ),
			$form->match_json,
			true
		);

		print '<fieldset><legend><strong>';
		print esc_html__( 'Exceptions', 'basil' ) . '</strong></legend>';
		print '<label><input type="checkbox" name="basil_cache_unless_enabled" value="1" ';
		print checked( $form->unless_enabled, true, false );
		print ' data-basil-cache-unless-toggle> ';
		print esc_html__( 'Exclude requests matching an unless tree', 'basil' );
		print '</label>';
		print '<div data-basil-cache-unless-fields>';
		$this->render_tree_field(
			'unless',
			__( 'Unless', 'basil' ),
			$form->unless_json,
			false
		);
		print '</div></fieldset>';

		print '<p class="description">';
		print esc_html__(
			'Path globs are case-sensitive; * matches zero or more characters, including slashes.',
			'basil'
		);
		print ' ';
		print esc_html__(
			'Categories include singular content assigned to them or their descendants.',
			'basil'
		);
		print '</p>';
		print '<p class="description">';
		print esc_html__(
			'Trees allow five group levels and 100 leaves. Match cannot be empty.',
			'basil'
		);
		print '</p>';
		print '<noscript><p class="notice notice-info">';
		print esc_html__(
			'JavaScript is unavailable. Edit JSON directly; server validation is unchanged.',
			'basil'
		);
		print '</p></noscript>';

		submit_button(
			$is_edit ? __( 'Update Rule', 'basil' ) : __( 'Create Rule', 'basil' ),
			'primary',
			'submit',
			false
		);
		print ' <a class="button" href="' . esc_url( $page_url ) . '">';
		print esc_html__( 'Cancel', 'basil' );
		print '</a></form>';
	}

	/**
	 * Render one canonical rule table row.
	 *
	 * @param Rule   $rule     Stored rule.
	 * @param string $page_url Rules screen URL.
	 */
	private function render_rule_row( Rule $rule, string $page_url ): void {
		$edit_url = wp_nonce_url(
			add_query_arg(
				array(
					'basil_cache_view'    => 'edit',
					'basil_cache_rule_id' => $rule->id,
				),
				$page_url
			),
			'basil_cache_rule_view',
			'basil_cache_view_nonce'
		);
		print '<tr><th scope="row">' . esc_html( $rule->name );
		print '<br><small>';
		print esc_html(
			sprintf(
				/* translators: %d: rule creation sequence. */
				__( 'Created order: %d', 'basil' ),
				$rule->creation_sequence
			)
		);
		print '</small></th><td>';
		print $rule->enabled
			? esc_html__( 'Enabled', 'basil' )
			: esc_html__( 'Disabled', 'basil' );
		print '</td><td>' . esc_html( (string) $rule->priority ) . '</td><td>';
		print esc_html( $this->action_summary( $rule ) );
		print '</td><td>' . esc_html( $this->tree_summary( $rule->match_tree ) ) . '</td><td>';
		print null === $rule->unless_tree
			? esc_html__( 'None', 'basil' )
			: esc_html( $this->tree_summary( $rule->unless_tree ) );
		print '</td><td><a class="button button-small" href="' . esc_url( $edit_url ) . '">';
		print esc_html__( 'Edit', 'basil' ) . '</a> ';
		$this->render_row_action_form(
			$rule,
			$page_url,
			$rule->enabled ? 'disable' : 'enable',
			$rule->enabled ? __( 'Disable', 'basil' ) : __( 'Enable', 'basil' )
		);
		print ' ';
		$this->render_row_action_form(
			$rule,
			$page_url,
			'delete',
			__( 'Delete', 'basil' )
		);
		print '</td></tr>';
	}

	/**
	 * Render a protected enable, disable, or delete form.
	 *
	 * @param Rule   $rule     Stored rule.
	 * @param string $page_url Rules screen URL.
	 * @param string $action   Allowlisted controller action.
	 * @param string $label    Translated button label.
	 */
	private function render_row_action_form(
		Rule $rule,
		string $page_url,
		string $action,
		string $label
	): void {
		print '<form class="basil-cache-inline-form" method="post" action="';
		print esc_url( $page_url ) . '">';
		print '<input type="hidden" name="basil_cache_rule_action" value="';
		print esc_attr( $action ) . '">';
		print '<input type="hidden" name="basil_cache_rule_id" value="';
		print esc_attr( $rule->id ) . '">';
		wp_nonce_field( 'basil_cache_rules', 'basil_cache_rule_nonce', false );
		print '<button class="button button-small" type="submit">';
		print esc_html( $label ) . '</button></form>';
	}

	/**
	 * Render cache or bypass action controls.
	 *
	 * @param RuleFormData $form Retained form fields.
	 */
	private function render_action_row( RuleFormData $form ): void {
		print '<tr><th scope="row"><label for="basil-cache-rule-action">';
		print esc_html__( 'Action', 'basil' ) . '</label></th><td>';
		print '<select id="basil-cache-rule-action" name="basil_cache_rule_cache_action" ';
		print 'data-basil-cache-action>';
		print '<option value="cache" ' . selected( $form->action, Rule::ACTION_CACHE, false ) . '>';
		print esc_html__( 'Cache matching pages', 'basil' ) . '</option>';
		print '<option value="bypass" ';
		print selected( $form->action, Rule::ACTION_BYPASS, false ) . '>';
		print esc_html__( 'Always bypass matching pages', 'basil' ) . '</option>';
		print '</select><p class="description">';
		print esc_html__(
			'A bypass rule can override broader cache rules when its priority or specificity wins.',
			'basil'
		);
		print '</p></td></tr>';
	}

	/**
	 * Render named and custom cache profile controls.
	 *
	 * @param RuleFormData $form Retained form fields.
	 */
	private function render_profile_row( RuleFormData $form ): void {
		print '<tr data-basil-cache-profile-row><th scope="row">';
		print '<label for="basil-cache-rule-profile">';
		print esc_html__( 'Cache profile', 'basil' ) . '</label></th><td>';
		print '<select id="basil-cache-rule-profile" name="basil_cache_rule_profile" ';
		print 'data-basil-cache-profile>';
		print '<option value="lite" ' . selected( $form->profile_type, 'lite', false ) . '>';
		print esc_html__( 'Lite — server 1 hour, browser 0', 'basil' ) . '</option>';
		print '<option value="aggressive" ';
		print selected( $form->profile_type, 'aggressive', false ) . '>';
		print esc_html__( 'Aggressive — server 1 day, browser 5 minutes', 'basil' ) . '</option>';
		print '<option value="custom" ' . selected( $form->profile_type, 'custom', false ) . '>';
		print esc_html__( 'Custom', 'basil' ) . '</option></select>';
		print '<fieldset data-basil-cache-custom-profile><legend class="screen-reader-text">';
		print esc_html__( 'Custom profile values', 'basil' ) . '</legend><p>';
		print '<label for="basil-cache-server-ttl">';
		print esc_html__( 'Server TTL in seconds, or never', 'basil' ) . '</label><br>';
		print '<input class="small-text" id="basil-cache-server-ttl" ';
		print 'name="basil_cache_rule_server_ttl" type="text" value="';
		print esc_attr( $form->server_ttl ) . '"></p><p>';
		print '<label for="basil-cache-browser-ttl">';
		print esc_html__( 'Browser max-age in seconds', 'basil' ) . '</label><br>';
		print '<input class="small-text" id="basil-cache-browser-ttl" ';
		print 'name="basil_cache_rule_browser_ttl" type="number" min="0" max="31536000" value="';
		print esc_attr( $form->browser_ttl ) . '"></p></fieldset>';
		print '</td></tr>';
	}

	/**
	 * Render one JSON tree and its progressively enhanced editor container.
	 *
	 * @param string $role       Match or unless.
	 * @param string $label      Translated tree label.
	 * @param string $json       Retained JSON field.
	 * @param bool   $allow_site Whether the site leaf is valid.
	 */
	private function render_tree_field(
		string $role,
		string $label,
		string $json,
		bool $allow_site
	): void {
		$field_id       = 'basil-cache-' . $role . '-json';
		$description_id = $field_id . '-description';
		print '<div class="basil-cache-tree" data-basil-cache-tree="';
		print esc_attr( $role ) . '" data-basil-cache-allow-site="';
		print $allow_site ? '1' : '0';
		print '"><h3>' . esc_html( $label ) . '</h3>';
		print '<div data-basil-cache-tree-editor hidden></div>';
		print '<p id="' . esc_attr( $description_id ) . '" class="description">';
		print esc_html__(
			'Use the visual controls when available, or edit this canonical JSON directly.',
			'basil'
		);
		print '</p><textarea class="large-text code" id="' . esc_attr( $field_id ) . '" ';
		print 'name="basil_cache_' . esc_attr( $role ) . '_json" rows="14" spellcheck="false" ';
		print 'aria-describedby="' . esc_attr( $description_id ) . '" data-basil-cache-tree-json>';
		print esc_textarea( $json ) . '</textarea>';
		print '<p class="basil-cache-tree-error" role="alert" ';
		print 'data-basil-cache-tree-error hidden></p>';
		print '</div>';
	}

	/**
	 * Render one standard text or number row.
	 *
	 * @param string $id          Input ID.
	 * @param string $name        Input name.
	 * @param string $label       Translated label.
	 * @param string $value       Retained value.
	 * @param string $description Translated help text.
	 * @param string $type        Text or number.
	 * @param bool   $required    Whether HTML validation requires a value.
	 */
	private function text_row(
		string $id,
		string $name,
		string $label,
		string $value,
		string $description,
		string $type,
		bool $required
	): void {
		print '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">';
		print esc_html( $label ) . '</label></th><td><input class="regular-text" id="';
		print esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" type="';
		print esc_attr( $type ) . '" value="' . esc_attr( $value ) . '"';
		print $required ? ' required' : '';
		if ( 'number' === $type ) {
			print ' min="-2147483648" max="2147483647" step="1"';
		}
		print '><p class="description">' . esc_html( $description ) . '</p></td></tr>';
	}

	/**
	 * Return a compact action and profile summary.
	 *
	 * @param Rule $rule Stored rule.
	 */
	private function action_summary( Rule $rule ): string {
		if ( Rule::ACTION_BYPASS === $rule->action ) {
			return __( 'Bypass', 'basil' );
		}

		$type = is_array( $rule->profile ) && isset( $rule->profile['type'] )
			&& is_string( $rule->profile['type'] )
			? $rule->profile['type']
			: 'unknown';

		return sprintf(
			/* translators: %s: cache profile name. */
			__( 'Cache (%s)', 'basil' ),
			$type
		);
	}

	/**
	 * Return a bounded human-readable tree summary.
	 *
	 * @param array<string, mixed> $node Canonical group or leaf.
	 */
	private function tree_summary( array $node ): string {
		if (
			isset( $node['operator'], $node['conditions'] )
			&& is_string( $node['operator'] )
			&& is_array( $node['conditions'] )
		) {
			$parts = array();
			foreach ( array_slice( $node['conditions'], 0, 4 ) as $condition ) {
				if ( is_array( $condition ) && ! array_is_list( $condition ) ) {
					$parts[] = $this->tree_summary( $condition );
				}
			}
			if ( 4 < count( $node['conditions'] ) ) {
				$parts[] = __( '…', 'basil' );
			}

			return strtoupper( $node['operator'] ) . '(' . implode( ', ', $parts ) . ')';
		}

		$type = isset( $node['type'] ) && is_string( $node['type'] ) ? $node['type'] : '';

		return match ( $type ) {
			'site' => __( 'Entire eligible site', 'basil' ),
			'content' => sprintf(
				/* translators: %d: WordPress content ID. */
				__( 'Content #%d', 'basil' ),
				is_int( $node['content_id'] ?? null ) ? $node['content_id'] : 0
			),
			'post_type' => sprintf(
				/* translators: %s: WordPress post type name. */
				__( 'Post type: %s', 'basil' ),
				is_string( $node['post_type'] ?? null ) ? $node['post_type'] : ''
			),
			'category' => sprintf(
				/* translators: %d: category term ID. */
				__( 'Category #%d and descendants', 'basil' ),
				is_int( $node['category_id'] ?? null ) ? $node['category_id'] : 0
			),
			'path' => sprintf(
				/* translators: %s: URL path glob. */
				__( 'Path: %s', 'basil' ),
				is_string( $node['pattern'] ?? null ) ? $node['pattern'] : ''
			),
			default => __( 'Invalid tree', 'basil' ),
		};
	}

	/**
	 * Render one escaped WordPress notice.
	 *
	 * @param string $type    Notice type.
	 * @param string $message Translated plain text.
	 */
	private function notice( string $type, string $message ): void {
		$type = in_array( $type, array( 'error', 'success' ), true ) ? $type : 'error';
		print '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>';
		print esc_html( $message ) . '</p></div>';
	}
}
