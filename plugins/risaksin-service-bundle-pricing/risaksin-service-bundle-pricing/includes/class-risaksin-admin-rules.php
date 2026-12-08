<?php
/**
 * Admin: Discounts tab (list, add, edit, delete, turn on/off).
 *
 * @package RisaksinServiceBundlePricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class RISAKSIN_Admin_Rules
 */
class RISAKSIN_Admin_Rules {

	/**
	 * Error from a failed save, shown above the form.
	 *
	 * @var WP_Error|null
	 */
	protected $error = null;

	/**
	 * Values from a failed save, so the form keeps what was entered.
	 *
	 * @var array|null
	 */
	protected $posted = null;

	/**
	 * Run an action. Called on the page's load hook, before output.
	 *
	 * @param string $action save_rule, delete_rule or toggle_rule.
	 */
	public function handle( $action ) {
		if ( 'save_rule' === $action ) {
			$this->save();
		} elseif ( 'delete_rule' === $action ) {
			$this->delete();
		} elseif ( 'toggle_rule' === $action ) {
			$this->toggle();
		}
	}

	/**
	 * Save the submitted discount.
	 */
	protected function save() {
		check_admin_referer( 'risaksin_save_rule' );

		$id  = isset( $_POST['rule'] ) ? sanitize_key( wp_unslash( $_POST['rule'] ) ) : '';
		$raw = array(
			'label'        => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
			'active'       => ! empty( $_POST['active'] ),
			'priority'     => isset( $_POST['priority'] ) ? intval( wp_unslash( $_POST['priority'] ) ) : 10,
			'requires_all' => isset( $_POST['requires_all'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['requires_all'] ) ) : array(),
			'requires_any' => isset( $_POST['requires_any'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['requires_any'] ) ) : array(),
			'excludes'     => isset( $_POST['excludes'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['excludes'] ) ) : array(),
			'min_groups'   => isset( $_POST['min_groups'] ) ? absint( wp_unslash( $_POST['min_groups'] ) ) : 0,
			'discounts'    => isset( $_POST['discounts'] ) && is_array( $_POST['discounts'] ) ? map_deep( wp_unslash( $_POST['discounts'] ), 'sanitize_text_field' ) : array(),
			'extra'        => isset( $_POST['risaksin_extra'] ) && is_array( $_POST['risaksin_extra'] ) ? map_deep( wp_unslash( $_POST['risaksin_extra'] ), 'sanitize_text_field' ) : array(),
		);

		$result = RISAKSIN_Store::save_rule( $id, $raw );
		if ( is_wp_error( $result ) ) {
			$this->error  = $result;
			$this->posted = RISAKSIN_Store::sanitize_rule( $raw );
			return;
		}

		RISAKSIN_Admin::redirect( 'discounts', 'rule_saved' );
	}

	/**
	 * Delete a discount from a nonce-protected link.
	 */
	protected function delete() {
		$id = isset( $_GET['rule'] ) ? sanitize_key( wp_unslash( $_GET['rule'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce for this discount is checked on the next line.
		check_admin_referer( 'risaksin_delete_rule_' . $id );

		RISAKSIN_Admin::redirect( 'discounts', RISAKSIN_Store::delete_rule( $id ) ? 'rule_deleted' : 'not_found' );
	}

	/**
	 * Turn a discount on or off from a nonce-protected link.
	 */
	protected function toggle() {
		$id = isset( $_GET['rule'] ) ? sanitize_key( wp_unslash( $_GET['rule'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce for this discount is checked on the next line.
		check_admin_referer( 'risaksin_toggle_rule_' . $id );

		$result = RISAKSIN_Store::toggle_rule( $id );

		if ( false === $result ) {
			RISAKSIN_Admin::redirect( 'discounts', 'not_found' );
		}
		RISAKSIN_Admin::redirect( 'discounts', 'rule_' . $result );
	}

	/**
	 * Render the tab: the form when adding or editing, otherwise the list.
	 */
	public function render() {
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		$groups = RISAKSIN_Store::get_groups();

		if ( empty( $groups ) ) {
			echo '<div class="risaksin-empty"><p><strong>' . esc_html__( 'Create your first bundle discount.', 'risaksin-service-bundle-pricing' ) . '</strong></p>';
			echo '<p>' . esc_html__( 'A bundle discount gives money off when certain services are in the cart together, for example "General waste" and "Cardboard recycling". Pick what goes in the bundle and the percentage off; it takes one step.', 'risaksin-service-bundle-pricing' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( RISAKSIN_Admin::page_url( array( 'action' => 'quick' ) ) ) . '">' . esc_html__( 'Create a bundle', 'risaksin-service-bundle-pricing' ) . '</a> ';
			echo '<a class="button" href="' . esc_url(
				RISAKSIN_Admin::page_url(
					array(
						'tab'    => 'groups',
						'action' => 'new',
					)
				)
			) . '">' . esc_html__( 'Set up service groups yourself', 'risaksin-service-bundle-pricing' ) . '</a></p></div>';
			return;
		}

		if ( null !== $this->posted || in_array( $action, array( 'new', 'edit' ), true ) ) {
			$this->render_form( $groups );
			return;
		}

		$this->render_list( $groups );
	}

	/**
	 * List of discounts, highest priority first.
	 *
	 * @param array $groups All service groups.
	 */
	protected function render_list( array $groups ) {
		$rules = RISAKSIN_Store::get_rules();

		echo '<p class="risaksin-intro">' . esc_html__( 'Only one discount applies to a cart: the matching discount with the highest priority. Each service in the cart then gets the percentage you set for it.', 'risaksin-service-bundle-pricing' ) . '</p>';

		if ( empty( $rules ) ) {
			echo '<div class="risaksin-empty"><p><strong>' . esc_html__( 'No discounts yet.', 'risaksin-service-bundle-pricing' ) . '</strong></p>';
			echo '<p><a class="button button-primary" href="' . esc_url( RISAKSIN_Admin::page_url( array( 'action' => 'quick' ) ) ) . '">' . esc_html__( 'Create a bundle', 'risaksin-service-bundle-pricing' ) . '</a> ';
			echo '<a class="button" href="' . esc_url( RISAKSIN_Admin::page_url( array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add discount', 'risaksin-service-bundle-pricing' ) . '</a></p></div>';
			return;
		}

		usort(
			$rules,
			function ( $a, $b ) {
				return ( (int) ( $b['priority'] ?? 10 ) ) <=> ( (int) ( $a['priority'] ?? 10 ) );
			}
		);

		echo '<table class="widefat striped risaksin-table"><thead><tr>';
		echo '<th scope="col" class="risaksin-col-status">' . esc_html__( 'Status', 'risaksin-service-bundle-pricing' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Name', 'risaksin-service-bundle-pricing' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Applies when', 'risaksin-service-bundle-pricing' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Discount', 'risaksin-service-bundle-pricing' ) . '</th>';
		echo '<th scope="col" class="risaksin-col-priority">' . esc_html__( 'Priority', 'risaksin-service-bundle-pricing' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $rules as $rule ) {
			$id         = isset( $rule['id'] ) ? (string) $rule['id'] : '';
			$active     = ! empty( $rule['active'] );
			$edit_url   = RISAKSIN_Admin::page_url(
				array(
					'action' => 'edit',
					'rule'   => $id,
				)
			);
			$toggle_url = wp_nonce_url(
				RISAKSIN_Admin::page_url(
					array(
						'risaksin_action' => 'toggle_rule',
						'rule'            => $id,
					)
				),
				'risaksin_toggle_rule_' . $id
			);
			$delete_url = wp_nonce_url(
				RISAKSIN_Admin::page_url(
					array(
						'risaksin_action' => 'delete_rule',
						'rule'            => $id,
					)
				),
				'risaksin_delete_rule_' . $id
			);
			$label      = isset( $rule['label'] ) && '' !== $rule['label'] ? (string) $rule['label'] : $id;

			echo '<tr' . ( $active ? '' : ' class="risaksin-inactive"' ) . '>';

			echo '<td class="risaksin-col-status"><span class="risaksin-status risaksin-status--' . ( $active ? 'on' : 'off' ) . '">' . esc_html( $active ? __( 'On', 'risaksin-service-bundle-pricing' ) : __( 'Off', 'risaksin-service-bundle-pricing' ) ) . '</span><br>';
			/* translators: %s: discount name */
			$toggle_label = $active ? sprintf( __( 'Turn off %s', 'risaksin-service-bundle-pricing' ), $label ) : sprintf( __( 'Turn on %s', 'risaksin-service-bundle-pricing' ), $label );
			echo '<a href="' . esc_url( $toggle_url ) . '" aria-label="' . esc_attr( $toggle_label ) . '">' . esc_html( $active ? __( 'Turn off', 'risaksin-service-bundle-pricing' ) : __( 'Turn on', 'risaksin-service-bundle-pricing' ) ) . '</a></td>';

			echo '<td class="column-primary"><strong><a href="' . esc_url( $edit_url ) . '">' . esc_html( $label ) . '</a></strong>';
			/* translators: %s: discount name */
			echo '<div class="row-actions"><span class="edit"><a href="' . esc_url( $edit_url ) . '" aria-label="' . esc_attr( sprintf( __( 'Edit %s', 'risaksin-service-bundle-pricing' ), $label ) ) . '">' . esc_html__( 'Edit', 'risaksin-service-bundle-pricing' ) . '</a> | </span>';
			/* translators: %s: discount name */
			echo '<span class="trash"><a href="' . esc_url( $delete_url ) . '" class="submitdelete" aria-label="' . esc_attr( sprintf( __( 'Delete %s', 'risaksin-service-bundle-pricing' ), $label ) ) . '" onclick="return window.confirm(\'' . esc_js( __( 'Delete this discount?', 'risaksin-service-bundle-pricing' ) ) . '\');">' . esc_html__( 'Delete', 'risaksin-service-bundle-pricing' ) . '</a></span></div></td>';

			echo '<td>';
			$this->render_lines( $this->condition_lines( $rule, $groups ) );
			echo '</td><td>';
			$this->render_lines( $this->discount_lines( $rule, $groups ) );
			echo '</td>';

			echo '<td class="risaksin-col-priority">' . esc_html( (string) ( isset( $rule['priority'] ) ? (int) $rule['priority'] : 10 ) ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Add / edit form.
	 *
	 * @param array $groups All service groups.
	 */
	protected function render_form( array $groups ) {
		$id   = isset( $_GET['rule'] ) ? sanitize_key( wp_unslash( $_GET['rule'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		$rule = '' !== $id ? RISAKSIN_Store::get_rule( $id ) : null;

		if ( '' !== $id && null === $rule && null === $this->posted ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'That discount no longer exists.', 'risaksin-service-bundle-pricing' ) . '</p></div>';
			echo '<p><a href="' . esc_url( RISAKSIN_Admin::page_url() ) . '">' . esc_html__( 'Back to discounts', 'risaksin-service-bundle-pricing' ) . '</a></p>';
			return;
		}
		if ( null === $rule ) {
			$id = '';
		}

		if ( null !== $this->posted ) {
			$values = $this->posted;
		} elseif ( null !== $rule ) {
			$values = $rule;
		} else {
			$values = array(
				'label'      => '',
				'active'     => true,
				'priority'   => 10,
				'conditions' => array(),
				'discounts'  => array(),
			);
		}

		$conditions   = isset( $values['conditions'] ) && is_array( $values['conditions'] ) ? $values['conditions'] : array();
		$requires_all = isset( $conditions['requires_all'] ) ? (array) $conditions['requires_all'] : array();
		$requires_any = array();
		if ( ! empty( $conditions['requires_any'] ) ) {
			foreach ( (array) $conditions['requires_any'] as $bucket ) {
				$requires_any = array_merge( $requires_any, (array) $bucket );
			}
		}
		$excludes   = isset( $conditions['excludes'] ) ? (array) $conditions['excludes'] : array();
		$min_groups = isset( $conditions['min_groups'] ) ? (int) $conditions['min_groups'] : 0;
		$discounts  = isset( $values['discounts'] ) ? (array) $values['discounts'] : array();

		echo '<h2>' . esc_html( '' === $id ? __( 'Add discount', 'risaksin-service-bundle-pricing' ) : __( 'Edit discount', 'risaksin-service-bundle-pricing' ) ) . '</h2>';

		if ( $this->error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $this->error->get_error_message() ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url(
			RISAKSIN_Admin::page_url(
				array_filter(
					array(
						'action' => '' === $id ? 'new' : 'edit',
						'rule'   => $id,
					)
				)
			)
		) . '">';
		wp_nonce_field( 'risaksin_save_rule' );
		echo '<input type="hidden" name="risaksin_action" value="save_rule">';
		echo '<input type="hidden" name="rule" value="' . esc_attr( $id ) . '">';

		echo '<table class="form-table" role="presentation"><tbody>';

		// Name.
		echo '<tr><th scope="row"><label for="risaksin-label">' . esc_html__( 'Name', 'risaksin-service-bundle-pricing' ) . '</label></th><td>';
		echo '<input type="text" id="risaksin-label" name="label" class="regular-text" value="' . esc_attr( isset( $values['label'] ) ? $values['label'] : '' ) . '" required>';
		echo '<p class="description">' . esc_html__( 'Customers see this in the cart, for example "Waste + recycling bundle".', 'risaksin-service-bundle-pricing' ) . '</p></td></tr>';

		// Active.
		echo '<tr><th scope="row">' . esc_html__( 'Status', 'risaksin-service-bundle-pricing' ) . '</th><td>';
		echo '<label><input type="checkbox" name="active" value="1"' . checked( ! empty( $values['active'] ), true, false ) . '> ' . esc_html__( 'Turn this discount on', 'risaksin-service-bundle-pricing' ) . '</label></td></tr>';

		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'When does it apply?', 'risaksin-service-bundle-pricing' ) . '</h3>';
		echo '<p class="description risaksin-intro">' . esc_html__( 'Fill in one or more of these. The discount applies only when the cart meets all of them.', 'risaksin-service-bundle-pricing' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';

		$this->render_group_select( 'requires_all', __( 'Cart contains all of', 'risaksin-service-bundle-pricing' ), __( 'Every one of these services must be in the cart.', 'risaksin-service-bundle-pricing' ), $requires_all, $groups );
		$this->render_group_select( 'requires_any', __( '…and at least one of', 'risaksin-service-bundle-pricing' ), __( 'At least one of these services must also be in the cart.', 'risaksin-service-bundle-pricing' ), $requires_any, $groups );
		$this->render_group_select( 'excludes', __( 'Cart does not contain', 'risaksin-service-bundle-pricing' ), __( 'The discount does not apply if any of these services are in the cart.', 'risaksin-service-bundle-pricing' ), $excludes, $groups );

		echo '<tr><th scope="row"><label for="risaksin-min-groups">' . esc_html__( 'Minimum number of different services', 'risaksin-service-bundle-pricing' ) . '</label></th><td>';
		echo '<input type="number" id="risaksin-min-groups" name="min_groups" class="small-text" min="0" step="1" value="' . esc_attr( (string) $min_groups ) . '">';
		echo '<p class="description">' . esc_html__( 'For example 2 = any two different services. Leave at 0 to ignore.', 'risaksin-service-bundle-pricing' ) . '</p></td></tr>';

		/**
		 * Print extra condition rows (<tr> elements) in the discount form.
		 * Name the fields risaksin_extra[...]; they reach the risaksin_sanitize_rule filter.
		 *
		 * @since 0.1.0
		 *
		 * @param array $values Rule being edited (or the values just submitted).
		 * @param array $groups All service groups.
		 */
		do_action( 'risaksin_rule_form_conditions', $values, $groups );

		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'How much off?', 'risaksin-service-bundle-pricing' ) . '</h3>';
		echo '<p class="description risaksin-intro">' . esc_html__( 'Set a percentage for each service that should get money off. Leave a service at 0 to charge it at full price.', 'risaksin-service-bundle-pricing' ) . '</p>';
		echo '<table class="widefat striped risaksin-discount-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Service', 'risaksin-service-bundle-pricing' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Percentage off', 'risaksin-service-bundle-pricing' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $groups as $slug => $group ) {
			$slug     = (string) $slug;
			$field_id = 'risaksin-discount-' . $slug;
			$value    = isset( $discounts[ $slug ] ) ? (float) $discounts[ $slug ] : 0;
			echo '<tr><td><label for="' . esc_attr( $field_id ) . '">' . esc_html( $group['label'] ) . '</label></td>';
			echo '<td><input type="number" id="' . esc_attr( $field_id ) . '" name="discounts[' . esc_attr( $slug ) . ']" class="risaksin-percent" min="0" max="100" step="0.01" value="' . esc_attr( (string) $value ) . '"> %</td></tr>';
		}
		echo '</tbody></table>';

		/**
		 * Print extra discount settings below the percentage table.
		 * Name the fields risaksin_extra[...]; they reach the risaksin_sanitize_rule filter.
		 *
		 * @since 0.1.0
		 *
		 * @param array $values Rule being edited (or the values just submitted).
		 * @param array $groups All service groups.
		 */
		do_action( 'risaksin_rule_form_discounts', $values, $groups );

		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="risaksin-priority">' . esc_html__( 'Priority', 'risaksin-service-bundle-pricing' ) . '</label></th><td>';
		echo '<input type="number" id="risaksin-priority" name="priority" class="small-text" step="1" value="' . esc_attr( (string) ( isset( $values['priority'] ) ? (int) $values['priority'] : 10 ) ) . '">';
		echo '<p class="description">' . esc_html__( 'If several discounts match a cart, the one with the highest priority wins. If priorities are equal, the more specific discount wins. Give bigger bundles a higher number.', 'risaksin-service-bundle-pricing' ) . '</p></td></tr>';
		echo '</tbody></table>';

		echo '<p class="submit">';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Save discount', 'risaksin-service-bundle-pricing' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( RISAKSIN_Admin::page_url() ) . '">' . esc_html__( 'Cancel', 'risaksin-service-bundle-pricing' ) . '</a>';
		echo '</p></form>';
	}

	/**
	 * A form row with a multi-select of service groups.
	 *
	 * @param string   $name        Field name.
	 * @param string   $label       Row label.
	 * @param string   $description Help text.
	 * @param string[] $selected    Selected group slugs.
	 * @param array    $groups      All service groups.
	 */
	protected function render_group_select( $name, $label, $description, array $selected, array $groups ) {
		$field_id = 'risaksin-' . str_replace( '_', '-', $name );

		echo '<tr><th scope="row"><label for="' . esc_attr( $field_id ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<select id="' . esc_attr( $field_id ) . '" name="' . esc_attr( $name ) . '[]" class="wc-enhanced-select risaksin-select" multiple="multiple" data-placeholder="' . esc_attr__( 'Choose services…', 'risaksin-service-bundle-pricing' ) . '">';
		foreach ( $groups as $slug => $group ) {
			$slug = (string) $slug;
			echo '<option value="' . esc_attr( $slug ) . '"' . selected( in_array( $slug, $selected, true ), true, false ) . '>' . esc_html( $group['label'] ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html( $description ) . '</p></td></tr>';
	}

	/**
	 * Plain-language lines describing when a rule applies.
	 *
	 * @param array $rule   Rule.
	 * @param array $groups All service groups.
	 * @return string[]
	 */
	protected function condition_lines( array $rule, array $groups ) {
		$conditions = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : array();
		$lines      = array();

		if ( ! empty( $conditions['requires_all'] ) ) {
			/* translators: %s: list of service names */
			$lines[] = sprintf( __( 'Has: %s', 'risaksin-service-bundle-pricing' ), implode( ', ', RISAKSIN_Admin::group_names( (array) $conditions['requires_all'], $groups ) ) );
		}
		if ( ! empty( $conditions['requires_any'] ) ) {
			foreach ( (array) $conditions['requires_any'] as $bucket ) {
				/* translators: %s: list of service names */
				$lines[] = sprintf( __( 'Plus one of: %s', 'risaksin-service-bundle-pricing' ), implode( ', ', RISAKSIN_Admin::group_names( (array) $bucket, $groups ) ) );
			}
		}
		if ( ! empty( $conditions['excludes'] ) ) {
			/* translators: %s: list of service names */
			$lines[] = sprintf( __( 'Without: %s', 'risaksin-service-bundle-pricing' ), implode( ', ', RISAKSIN_Admin::group_names( (array) $conditions['excludes'], $groups ) ) );
		}
		if ( ! empty( $conditions['min_groups'] ) ) {
			$count = (int) $conditions['min_groups'];
			/* translators: %d: number of services */
			$lines[] = sprintf( _n( 'At least %d service', 'At least %d different services', $count, 'risaksin-service-bundle-pricing' ), $count );
		}

		/**
		 * Filter the lines that describe when a discount applies, in the list of discounts.
		 *
		 * @since 0.1.0
		 *
		 * @param string[] $lines  Plain-text lines.
		 * @param array    $rule   Rule.
		 * @param array    $groups All service groups.
		 */
		$lines = array_filter( (array) apply_filters( 'risaksin_rule_condition_lines', $lines, $rule, $groups ), 'is_string' );

		if ( empty( $lines ) ) {
			$lines[] = __( 'No conditions set', 'risaksin-service-bundle-pricing' );
		}
		return $lines;
	}

	/**
	 * Lines listing the percentage per service.
	 *
	 * @param array $rule   Rule.
	 * @param array $groups All service groups.
	 * @return string[]
	 */
	protected function discount_lines( array $rule, array $groups ) {
		$lines = array();
		foreach ( isset( $rule['discounts'] ) ? (array) $rule['discounts'] : array() as $slug => $percent ) {
			if ( (float) $percent <= 0 ) {
				continue;
			}
			$names = RISAKSIN_Admin::group_names( array( (string) $slug ), $groups );
			/* translators: 1: service name, 2: discount percentage */
			$lines[] = sprintf( __( '%1$s: %2$s%% off', 'risaksin-service-bundle-pricing' ), $names[0], RISAKSIN_Admin::format_percent( (float) $percent ) );
		}

		/**
		 * Filter the lines that describe a discount's amounts, in the list of discounts.
		 *
		 * @since 0.1.0
		 *
		 * @param string[] $lines  Plain-text lines.
		 * @param array    $rule   Rule.
		 * @param array    $groups All service groups.
		 */
		$lines = array_filter( (array) apply_filters( 'risaksin_rule_discount_lines', $lines, $rule, $groups ), 'is_string' );

		if ( empty( $lines ) ) {
			$lines[] = __( 'No discount set', 'risaksin-service-bundle-pricing' );
		}
		return $lines;
	}

	/**
	 * Print lines as a compact list.
	 *
	 * @param string[] $lines Lines of text.
	 */
	protected function render_lines( array $lines ) {
		echo '<ul class="risaksin-lines">';
		foreach ( $lines as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}
		echo '</ul>';
	}
}
