<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Rule_Accordion {

	public static function form_allowed_html() {
		$attrs = array(
			'class'       => true,
			'id'          => true,
			'name'        => true,
			'type'        => true,
			'value'       => true,
			'style'       => true,
			'multiple'    => true,
			'placeholder' => true,
			'hidden'      => true,
			'min'         => true,
			'max'         => true,
			'step'        => true,
			'checked'     => true,
			'selected'    => true,
			'disabled'    => true,
			'title'       => true,
			'data-*'      => true,
		);
		return array(
			'div'    => $attrs,
			'span'   => $attrs,
			'select' => $attrs,
			'input'  => $attrs,
		);
	}

	public static function field_open( $label, $requires_attr = '' ) {
		echo wp_kses( '<div class="hupiko-rule-field"' . $requires_attr . '>', self::form_allowed_html() );
		if ( '' !== $label ) {
			echo '<span class="hupiko-rule-label">' . esc_html( $label ) . '</span>';
		}
	}

	public static function field_close( $desc = '' ) {
		if ( '' !== $desc ) {
			echo '<p class="description">' . wp_kses_post( $desc ) . '</p>';
		}
		echo '</div>';
	}

	public static function scope_show( $for, $scope ) {
		return ' data-scope-show="' . esc_attr( $for ) . '"' . ( $for === $scope ? '' : ' hidden' );
	}

	public static function requires( $controller_id, $value = null ) {
		$attr = ' data-hupiko-requires="' . esc_attr( $controller_id ) . '"';
		if ( null !== $value ) {
			$attr .= ' data-hupiko-requires-value="' . esc_attr( $value ) . '"';
		}
		return $attr;
	}

	public static function cats_select( $name, $selected, $requires = '' ) {
		?>
		<?php  ?>
		<?php
		echo wp_kses(
			'<select class="wc-category-search" multiple="multiple" name="' . esc_attr( $name ) . '[]"'
			. ' style="width:100%;max-width:480px;" data-placeholder="' . esc_attr__( 'Search for a category…', 'hupiko' ) . '"'
			. ' data-action="woocommerce_json_search_categories" data-return_id="1" data-minimum_input_length="2"' . $requires . '>',
			self::form_allowed_html()
		);
		?>
			<?php foreach ( array_filter( array_map( 'absint', (array) $selected ) ) as $term_id ) :
				$term = get_term( $term_id, 'product_cat' );
				if ( ! $term || is_wp_error( $term ) ) {
					continue;
				}
				?>
				<option value="<?php echo (int) $term_id; ?>" selected><?php echo esc_html( $term->name ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	public static function tags_select( $name, $selected, $requires = '' ) {
		?>
		<?php  ?>
		<?php
		echo wp_kses(
			'<select class="wc-taxonomy-term-search" multiple="multiple" name="' . esc_attr( $name ) . '[]"'
			. ' style="width:100%;max-width:480px;" data-placeholder="' . esc_attr__( 'Search for a tag…', 'hupiko' ) . '"'
			. ' data-taxonomy="product_tag" data-return_id="1" data-minimum_input_length="2"' . $requires . '>',
			self::form_allowed_html()
		);
		?>
			<?php foreach ( array_filter( array_map( 'absint', (array) $selected ) ) as $term_id ) :
				$term = get_term( $term_id, 'product_tag' );
				if ( ! $term || is_wp_error( $term ) ) {
					continue;
				}
				?>
				<option value="<?php echo (int) $term_id; ?>" selected><?php echo esc_html( $term->name ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	public static function scope_chip( $scope, $cats, $tags = array() ) {
		if ( 'all' === $scope ) {
			return __( 'All products', 'hupiko' );
		}
		if ( 'tags' === $scope ) {
			$tag_names = array();
			foreach ( $tags as $tag_id ) {
				$term = get_term( $tag_id, 'product_tag' );
				if ( $term && ! is_wp_error( $term ) ) {
					$tag_names[] = $term->name;
				}
			}
			return ( $tag_names && count( $tag_names ) <= 2 )
				? implode( ', ', $tag_names )
				: sprintf( /* translators: %d: etiket sayısı */ _n( '%d tag', '%d tags', count( $tag_names ), 'hupiko' ), count( $tag_names ) );
		}
		$cat_names = array();
		foreach ( $cats as $cat_id ) {
			$term = get_term( $cat_id, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$cat_names[] = $term->name;
			}
		}
		return ( $cat_names && count( $cat_names ) <= 2 )
			? implode( ', ', $cat_names )
			: sprintf( /* translators: %d: kategori sayısı */ _n( '%d category', '%d categories', count( $cat_names ), 'hupiko' ), count( $cat_names ) );
	}

	public static function benefit_name( $scope, $cats, $tags, $deal ) {
		$names = self::scope_name_list( $scope, $cats, $tags );
		if ( '' === $names ) {
			return $deal;
		}
		if ( 'tags' === $scope ) {
			/* translators: 1: etiket adları, 2: teklif (örn. "4 Al 3 Öde") */
			return sprintf( __( '%2$s on products tagged %1$s', 'hupiko' ), $names, $deal );
		}
		if ( false !== strpos( $names, ',' ) ) {
			/* translators: 1: kategori adları, 2: teklif */
			return sprintf( __( '%2$s in the %1$s categories', 'hupiko' ), $names, $deal );
		}
		/* translators: 1: kategori adı, 2: teklif */
		return sprintf( __( '%2$s in the %1$s category', 'hupiko' ), $names, $deal );
	}

	public static function rule_title( $label, $scope, $cats, $tags, $deal, $pos ) {
		$label = trim( (string) $label );
		if ( '' !== $label ) {
			return $label;
		}
		if ( '' !== (string) $deal ) {
			return self::benefit_name( $scope, $cats, $tags, (string) $deal );
		}
		return sprintf( /* translators: %d: kural sırası */ __( 'Rule %d', 'hupiko' ), (int) $pos );
	}

	public static function anchor_id( $anchor, $key ) {
		return 'hupiko-rule-' . sanitize_key( (string) $anchor ) . '-' . sanitize_key( (string) $key );
	}

	public static function scope_covers( $upper, $lower ) {
		$u_scope = (string) ( $upper['scope'] ?? '' );
		$l_scope = (string) ( $lower['scope'] ?? '' );
		if ( 'all' === $u_scope ) {
			return true;
		}
		if ( $u_scope !== $l_scope || 'all' === $l_scope ) {
			return false;
		}
		$key = 'tags' === $l_scope ? 'tags' : 'cats';
		$low = (array) ( $lower[ $key ] ?? array() );
		$up  = (array) ( $upper[ $key ] ?? array() );
		return $low && $up && ! array_diff( $low, $up );
	}

	public static function shadow_short( $upper ) {
		if ( ! $upper ) {
			return '';
		}
		/* translators: %s: üstteki (gölgeleyen) kuralın adı */
		return sprintf( __( 'Rule %s above covers all its products.', 'hupiko' ), '' !== (string) ( $upper['label'] ?? '' ) ? $upper['label'] : '#' . (int) $upper['id'] );
	}

	private static function scope_name_list( $scope, $cats, $tags ) {
		if ( 'all' === $scope ) {
			return '';
		}
		$ids      = 'tags' === $scope ? $tags : $cats;
		$taxonomy = 'tags' === $scope ? 'product_tag' : 'product_cat';
		$names    = array();
		foreach ( array_filter( array_map( 'absint', (array) $ids ) ) as $term_id ) {
			$term = get_term( $term_id, $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) {
				$names[] = $term->name;
			}
		}
		return implode( ', ', $names );
	}

	public static function status_chip( $status, $title = '' ) {
		list( $class, $label ) = self::status_meta( $status );

		$title_attr = '' !== $title ? ' data-hk-tip="' . esc_attr( $title ) . '"' : '';
		return '<span class="hupiko-rule-status ' . esc_attr( $class ) . '"' . $title_attr . '>' . esc_html( $label ) . '</span>';
	}

	public static function status_meta( $status ) {
		switch ( $status ) {
			case 'incomplete':

				return array( 'is-incomplete', __( 'Incomplete', 'hupiko' ) );
			case 'shadowed':

				return array( 'is-shadowed', __( 'Shadowed', 'hupiko' ) );
			case 'inactive':
				return array( 'is-inactive', __( 'Inactive', 'hupiko' ) );
			case 'scheduled':
				return array( 'is-scheduled', __( 'Scheduled', 'hupiko' ) );
			case 'ended':
				return array( 'is-ended', __( 'Ended', 'hupiko' ) );
			default:
				return array( 'is-active', __( 'Active', 'hupiko' ) );
		}
	}

	public static function render_field( $cfg ) {
		$sorted = (array) $cfg['sorted_ids'];
		?>
		<tr>
			<td class="forminp hupiko-rules-cell" colspan="2" style="padding:0 8px 0 0;">
				<input type="hidden" name="<?php echo esc_attr( $cfg['ui_field'] ); ?>" value="1">
				<div class="hupiko-rules">
					<div class="hupiko-rules-sort">
						<?php
						$pos = 0;
						foreach ( $sorted as $rid ) {
							$pos++;
							self::render_panel( $cfg, $rid, false, $pos );
						}
						?>
					</div>
					<?php
					if ( count( $sorted ) < (int) $cfg['max_rules'] ) {
						self::render_panel( $cfg, (int) $cfg['next_id'], true, $pos + 1, 0 === $pos );
					}
					?>
				</div>
				<?php self::print_script(); ?>
			</td>
		</tr>
		<?php
	}

	private static function render_panel( $cfg, $rid, $is_new, $pos, $open = false ) {
		$p    = call_user_func( $cfg['prefix'], $rid );
		$name = $cfg['post_ns'] . '[' . (int) $rid . ']';

		$has_tags = ! empty( $cfg['has_tags'] );
		$enabled  = $is_new ? true : hupiko_on( $p . 'enabled' );
		$label    = $is_new ? '' : trim( (string) get_option( $p . 'label', '' ) );
		$order    = $is_new ? self::next_order_value( $cfg ) : (int) get_option( $p . 'order', $rid );
		$scopes   = $has_tags ? array( 'all', 'cats', 'tags' ) : array( 'all', 'cats' );
		$scope    = $is_new ? 'cats' : (string) get_option( $p . 'scope', 'cats' );
		$scope    = in_array( $scope, $scopes, true ) ? $scope : 'cats';
		$cats     = $is_new ? array() : array_filter( array_map( 'absint', (array) get_option( $p . 'cats', array() ) ) );
		$tags     = ( $has_tags && ! $is_new ) ? array_filter( array_map( 'absint', (array) get_option( $p . 'tags', array() ) ) ) : array();

		$deal_phrase = ( ! $is_new && ! empty( $cfg['deal_phrase'] ) )
			? (string) call_user_func( $cfg['deal_phrase'], $rid )
			: '';

		$auto_name = ( ! $is_new && '' === $label && '' !== $deal_phrase )
			? self::benefit_name( $scope, $cats, $tags, $deal_phrase )
			: '';

		$title = $is_new
			? __( '+ New Rule', 'hupiko' )
			: self::rule_title( $label, $scope, $cats, $tags, $deal_phrase, $pos );

		$status     = '';
		$status_on  = '';
		$status_off = 'inactive';
		if ( ! $is_new ) {
			$status = ! empty( $cfg['status'] )
				? (string) call_user_func( $cfg['status'], $rid, $enabled )
				: ( $enabled ? 'active' : 'inactive' );

			$status_on = ! empty( $cfg['status'] )
				? (string) call_user_func( $cfg['status'], $rid, true )
				: 'active';

			$status_off = ! empty( $cfg['status'] )
				? (string) call_user_func( $cfg['status'], $rid, false )
				: 'inactive';
		}
		$anchor = ! empty( $cfg['anchor'] ) ? self::anchor_id( $cfg['anchor'], $is_new ? 'new' : (int) $rid ) : '';
		$status_note = ( ! $is_new && ! empty( $cfg['status_note'] ) )
			? (string) call_user_func( $cfg['status_note'], $rid )
			: '';
		?>
		<details class="hupiko-rule<?php echo $is_new ? ' hupiko-rule-new' : ''; ?>"<?php echo '' !== $anchor ? ' id="' . esc_attr( $anchor ) . '"' : ''; ?><?php echo $open ? ' open' : ''; ?>>
			<summary>
				<?php if ( ! $is_new ) : ?>
					<span class="hupiko-rule-handle" title="<?php echo esc_attr__( 'Drag to reorder', 'hupiko' ); ?>" aria-hidden="true">
						<svg viewBox="0 0 10 16" width="10" height="16" fill="currentColor"><circle cx="2.5" cy="2.5" r="1.5"/><circle cx="7.5" cy="2.5" r="1.5"/><circle cx="2.5" cy="8" r="1.5"/><circle cx="7.5" cy="8" r="1.5"/><circle cx="2.5" cy="13.5" r="1.5"/><circle cx="7.5" cy="13.5" r="1.5"/></svg>
					</span>
				<?php endif; ?>
				<span class="hupiko-rule-title"><?php echo esc_html( $title ); ?></span>
				<?php if ( '' !== $status ) :
					list( $st_class, $st_label )     = self::status_meta( $status );
					list( $on_class, $on_label )     = self::status_meta( $status_on );
					list( $off_class, $off_label )   = self::status_meta( $status_off );
					?>
					<span class="hupiko-rule-status <?php echo esc_attr( $st_class ); ?>"
						data-on-class="<?php echo esc_attr( $on_class ); ?>" data-on-label="<?php echo esc_attr( $on_label ); ?>"
						data-off-class="<?php echo esc_attr( $off_class ); ?>" data-off-label="<?php echo esc_attr( $off_label ); ?>"<?php echo '' !== $status_note ? ' data-hk-tip="' . esc_attr( $status_note ) . '"' : ''; ?>><?php echo esc_html( $st_label ); ?></span>
				<?php endif; ?>
				<span class="hupiko-rule-actions">
					<?php

 ?>
					<?php if ( ! $is_new && '' === $auto_name ) : ?>
						<?php if ( '' !== $deal_phrase ) : ?>
							<span class="hupiko-rule-chip hupiko-rule-chip-offer"><?php echo esc_html( $deal_phrase ); ?></span>
						<?php endif; ?>
						<span class="hupiko-rule-chip"><?php echo esc_html( self::scope_chip( $scope, $cats, $tags ) ); ?></span>
					<?php endif; ?>
					<?php  ?>
					<?php if ( ! $is_new ) : ?>
						<?php  ?>
						<span class="hupiko-rule-delete-note"><?php echo esc_html__( 'Removed when you save', 'hupiko' ); ?></span>
					<?php endif; ?>
					<input type="checkbox" class="hupiko-rule-onoff" id="<?php echo esc_attr( $p . 'enabled' ); ?>"
						name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( $enabled ); ?>
						title="<?php echo esc_attr__( 'Enable this rule', 'hupiko' ); ?>" aria-label="<?php echo esc_attr__( 'Enable this rule', 'hupiko' ); ?>">
					<?php if ( ! $is_new ) : ?>
						<button type="button" class="hupiko-rule-remove"
							title="<?php echo esc_attr__( 'Delete rule', 'hupiko' ); ?>" aria-label="<?php echo esc_attr__( 'Delete rule', 'hupiko' ); ?>"
							data-undo-label="<?php echo esc_attr__( 'Undo delete', 'hupiko' ); ?>">
							<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/><path d="M6.5 7l1 12.2a1.5 1.5 0 0 0 1.5 1.3h6a1.5 1.5 0 0 0 1.5-1.3l1-12.2"/><path d="M10 11v6M14 11v6"/></svg>
						</button>
					<?php endif; ?>
				</span>
			</summary>
			<?php  ?>
			<input type="hidden" class="hupiko-rule-order" name="<?php echo esc_attr( $name ); ?>[order]" value="<?php echo esc_attr( $order ); ?>">
			<?php if ( ! $is_new ) : ?>
				<input type="hidden" class="hupiko-rule-delete-flag" name="<?php echo esc_attr( $name ); ?>[delete]" value="">
			<?php endif; ?>
			<div class="hupiko-rule-body">
				<?php if ( $is_new ) : ?>
					<p class="description hupiko-rule-new-note"><?php echo esc_html__( 'Name the rule, pick categories or choose "All products", then save. Empty panels are not saved.', 'hupiko' ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $status_note ) : ?>
					<p class="hupiko-rule-status-note"><?php echo esc_html( $status_note ); ?></p>
				<?php endif; ?>

				<?php self::field_open( __( 'Rule name', 'hupiko' ) ); ?>
					<?php
					echo wp_kses(
						'<input type="text" id="' . esc_attr( $p . 'label' ) . '" name="' . esc_attr( $name ) . '[label]"'
						. ' value="' . esc_attr( $label ) . '" style="min-width:300px;"' . self::requires( $p . 'enabled' ) . '>',
						self::form_allowed_html()
					);
					?>
				<?php self::field_close( $cfg['name_desc'] ); ?>

				<?php
 ?>
				<div class="hupiko-rule-cols">
					<?php self::field_open( __( 'Scope', 'hupiko' ) ); ?>
						<?php echo wp_kses( '<select class="hupiko-rule-scope" id="' . esc_attr( $p . 'scope' ) . '" name="' . esc_attr( $name ) . '[scope]"' . self::requires( $p . 'enabled' ) . '>', self::form_allowed_html() ); ?>
							<option value="cats" <?php selected( $scope, 'cats' ); ?>><?php echo esc_html__( 'Selected categories', 'hupiko' ); ?></option>
							<?php if ( $has_tags ) : ?>
								<option value="tags" <?php selected( $scope, 'tags' ); ?>><?php echo esc_html__( 'Selected tags', 'hupiko' ); ?></option>
							<?php endif; ?>
							<option value="all" <?php selected( $scope, 'all' ); ?>><?php echo esc_html__( 'All products', 'hupiko' ); ?></option>
						</select>
					<?php self::field_close( $cfg['scope_desc'] ); ?>

					<?php  ?>
					<?php self::field_open( __( 'Categories', 'hupiko' ), self::scope_show( 'cats', $scope ) ); ?>
						<?php self::cats_select( $name . '[cats]', $cats, self::requires( $p . 'scope', 'cats' ) ); ?>
					<?php self::field_close( __( 'Subcategories are included. If none are picked, the rule does not run anywhere.', 'hupiko' ) ); ?>

					<?php if ( $has_tags ) : ?>
						<?php self::field_open( __( 'Tags', 'hupiko' ), self::scope_show( 'tags', $scope ) ); ?>
							<?php self::tags_select( $name . '[tags]', $tags, self::requires( $p . 'scope', 'tags' ) ); ?>
						<?php self::field_close( __( 'Products carrying at least one of these tags. If none are picked, the rule does not run anywhere.', 'hupiko' ) ); ?>
					<?php endif; ?>
				</div>

				<?php call_user_func( $cfg['body'], $rid, $is_new, $p, $name ); ?>
			</div>
		</details>
		<?php
	}

	public static function render_simple_field( $cfg ) {
		$rows  = array_values( (array) $cfg['rows'] );
		$count = count( $rows );
		?>
		<tr>
			<th scope="row" class="titledesc"><?php echo esc_html( $cfg['title'] ); ?></th>
			<td class="forminp hupiko-rules-cell" style="padding-top:6px;">
				<div class="hupiko-rules-flat">
					<?php
					foreach ( $rows as $i => $row ) {
						self::render_simple_panel( $cfg, (int) $i, $row, false );
					}
					if ( $count < (int) $cfg['max'] ) {
						self::render_simple_panel( $cfg, $count, array(
							'title'   => $cfg['new_title'],
							'status'  => '',
							'offer'   => '',
							'enabled' => true,
						), true, 0 === $count );
					}
					?>
				</div>
				<?php if ( ! empty( $cfg['desc'] ) ) : ?>
					<p class="description"><?php echo wp_kses_post( $cfg['desc'] ); ?></p>
				<?php endif; ?>
				<?php self::print_simple_script(); ?>
			</td>
		</tr>
		<?php
	}

	private static function render_simple_panel( $cfg, $i, $row, $is_new, $open = false ) {
		$name    = $cfg['field_id'] . '[' . (int) $i . ']';
		$enabled = ! empty( $row['enabled'] );
		$status  = $is_new ? '' : (string) ( $row['status'] ?? '' );
		$title   = (string) $row['title'];
		$note    = $is_new ? '' : (string) ( $row['status_note'] ?? '' );
		$anchor  = ! empty( $cfg['anchor'] ) ? self::anchor_id( $cfg['anchor'], $is_new ? 'new' : (int) $i ) : '';
		?>
		<details class="hupiko-rule<?php echo $is_new ? ' hupiko-rule-new' : ''; ?>"<?php echo '' !== $anchor ? ' id="' . esc_attr( $anchor ) . '"' : ''; ?><?php echo $open ? ' open' : ''; ?>>
			<summary>
				<span class="hupiko-rule-title"><?php echo esc_html( $title ); ?></span>
				<?php if ( '' !== $status ) :
					list( $st_class, $st_label )   = self::status_meta( $status );
					list( $on_class, $on_label )   = self::status_meta( (string) ( $row['status_on'] ?? 'active' ) );
					list( $off_class, $off_label ) = self::status_meta( (string) ( $row['status_off'] ?? 'inactive' ) );
					?>
					<span class="hupiko-rule-status <?php echo esc_attr( $st_class ); ?>"
						data-on-class="<?php echo esc_attr( $on_class ); ?>" data-on-label="<?php echo esc_attr( $on_label ); ?>"
						data-off-class="<?php echo esc_attr( $off_class ); ?>" data-off-label="<?php echo esc_attr( $off_label ); ?>"<?php echo '' !== $note ? ' data-hk-tip="' . esc_attr( $note ) . '"' : ''; ?>><?php echo esc_html( $st_label ); ?></span>
				<?php endif; ?>
				<span class="hupiko-rule-actions">
					<?php if ( ! $is_new && '' !== (string) ( $row['offer'] ?? '' ) ) : ?>
						<span class="hupiko-rule-chip hupiko-rule-chip-offer"><?php echo esc_html( $row['offer'] ); ?></span>
					<?php endif; ?>
					<?php if ( ! $is_new ) : ?>
						<?php  ?>
						<span class="hupiko-rule-delete-note"><?php echo esc_html__( 'Removed when you save', 'hupiko' ); ?></span>
					<?php endif; ?>
					<input type="checkbox" class="hupiko-rule-onoff" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1"
						<?php checked( $enabled ); ?>
						title="<?php echo esc_attr__( 'Active', 'hupiko' ); ?>" aria-label="<?php echo esc_attr__( 'Active', 'hupiko' ); ?>">
					<?php if ( ! $is_new ) : ?>
						<button type="button" class="hupiko-rule-remove"
							title="<?php echo esc_attr( $cfg['delete_label'] ); ?>" aria-label="<?php echo esc_attr( $cfg['delete_label'] ); ?>"
							data-undo-label="<?php echo esc_attr__( 'Undo delete', 'hupiko' ); ?>">
							<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/><path d="M6.5 7l1 12.2a1.5 1.5 0 0 0 1.5 1.3h6a1.5 1.5 0 0 0 1.5-1.3l1-12.2"/><path d="M10 11v6M14 11v6"/></svg>
						</button>
					<?php endif; ?>
				</span>
			</summary>
			<div class="hupiko-rule-body">
				<?php if ( $is_new ) : ?>
					<p class="description hupiko-rule-new-note"><?php echo esc_html( $cfg['new_note'] ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $note ) : ?>
					<p class="hupiko-rule-status-note"><?php echo esc_html( $note ); ?></p>
				<?php endif; ?>
				<?php call_user_func( $cfg['body'], (int) $i, $is_new, $name ); ?>
			</div>
		</details>
		<?php
	}

	private static function print_simple_script() {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		$inline_js = <<<'HUPIKOJS'
		window.hupikoRuleRemoveLabel = window.hupikoRuleRemoveLabel || function ( btn, deleting ) {
			if ( undefined === btn.dataset.deleteLabel ) { btn.dataset.deleteLabel = btn.getAttribute( 'aria-label' ) || ''; }
			var l = deleting ? ( btn.dataset.undoLabel || btn.dataset.deleteLabel ) : btn.dataset.deleteLabel;
			btn.setAttribute( 'aria-label', l );
			btn.setAttribute( 'title', l );
		};
		if ( ! window.hupikoUnlocksUiBound ) {
		window.hupikoUnlocksUiBound = true;
		jQuery( function ( $ ) {
			$( '.hupiko-rules-flat' ).on( 'click', '.hupiko-rule-onoff', function ( e ) {
				e.stopPropagation();
			} );
			$( '.hupiko-rules-flat' ).on( 'change', '.hupiko-rule-onoff', function () {
				var $chip = $( this ).closest( 'summary' ).find( '.hupiko-rule-status' );
				if ( ! $chip.length || undefined === $chip.data( 'onClass' ) ) {
					return;
				}
				var on = this.checked;
				$chip.removeClass( $chip.data( 'onClass' ) + ' ' + $chip.data( 'offClass' ) )
					.addClass( on ? $chip.data( 'onClass' ) : $chip.data( 'offClass' ) )
					.text( on ? $chip.data( 'onLabel' ) : $chip.data( 'offLabel' ) );
			} );
			$( '.hupiko-rules-flat' ).on( 'click', '.hupiko-rule-remove', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				var $rule = $( this ).closest( 'details.hupiko-rule' );
				var del = ! $rule.hasClass( 'is-deleting' );
				$rule.toggleClass( 'is-deleting', del );
				if ( del ) { $rule.removeAttr( 'open' ); }
				hupikoRuleRemoveLabel( this, del );
				$( document ).trigger( 'hupiko:dirty' );
			} );
			var KEY = 'hupikoOpenUnlocks';
			function panelKey( el ) {
				var input = el.querySelector( 'input[name], select[name]' );
				var m     = input && input.name.match( /^(hupiko_[a-z_]+)\[(\d+)\]/ );
				return m ? m[ 1 ] + ':' + m[ 2 ] : '';
			}
			$( 'form' ).has( '.hupiko-rules-flat' ).on( 'submit', function () {
				$( '.hupiko-rules-flat details.hupiko-rule.is-deleting' ).each( function () {
					$( this ).find( 'input, select, textarea' ).prop( 'disabled', true );
				} );
				var open = [];
				$( '.hupiko-rules-flat details.hupiko-rule[open]' ).each( function () {
					var k = panelKey( this );
					if ( k ) {
						open.push( k );
					}
				} );
				try {
					sessionStorage.setItem( KEY, JSON.stringify( open ) );
				} catch ( err ) {}
			} );
			var saved = [];
			try {
				saved = JSON.parse( sessionStorage.getItem( KEY ) || '[]' );
				sessionStorage.removeItem( KEY );
			} catch ( err ) {}
			if ( saved.length ) {
				$( '.hupiko-rules-flat details.hupiko-rule' ).each( function () {
					if ( saved.indexOf( panelKey( this ) ) !== -1 ) {
						this.setAttribute( 'open', '' );
					}
				} );
			}
		} );
		}
HUPIKOJS;
		wp_print_inline_script_tag( $inline_js );
	}

	private static function next_order_value( $cfg ) {
		$max = 0;
		foreach ( (array) $cfg['sorted_ids'] as $id ) {
			$max = max( $max, (int) get_option( call_user_func( $cfg['prefix'], $id ) . 'order', $id ) );
		}
		return $max + 1;
	}

	private static function print_script() {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		$inline_js = <<<'HUPIKOJS'
		window.hupikoRuleRemoveLabel = window.hupikoRuleRemoveLabel || function ( btn, deleting ) {
			if ( undefined === btn.dataset.deleteLabel ) { btn.dataset.deleteLabel = btn.getAttribute( 'aria-label' ) || ''; }
			var l = deleting ? ( btn.dataset.undoLabel || btn.dataset.deleteLabel ) : btn.dataset.deleteLabel;
			btn.setAttribute( 'aria-label', l );
			btn.setAttribute( 'title', l );
		};
		if ( ! window.hupikoRulesUiBound ) {
		window.hupikoRulesUiBound = true;
		jQuery( function ( $ ) {
			$( '.hupiko-rules' ).on( 'change', 'select.hupiko-rule-scope', function () {
				var v = this.value;
				var $cols = $( this ).closest( '.hupiko-rule-cols' );
				$cols.find( '[data-scope-show]' ).each( function () {
					this.hidden = this.getAttribute( 'data-scope-show' ) !== v;
				} );
				$cols.find( '.select2-container' ).each( function () {
					if ( parseInt( this.style.width, 10 ) < 40 ) { this.style.width = '100%'; }
				} );
			} );
		} );
		jQuery( function ( $ ) {

			var $wrap = $( '.hupiko-rules-sort' );
			if ( ! $wrap.length || ! $.fn.sortable ) {
				return;
			}
			$wrap.sortable( {
				items: '> details.hupiko-rule',
				handle: '.hupiko-rule-handle',
				axis: 'y',
				placeholder: 'hupiko-rule-placeholder',
				forcePlaceholderSize: true,
				start: function ( e, ui ) {
					ui.item.removeAttr( 'open' );
				},
				update: function () {
					$( this ).find( '> details.hupiko-rule' ).each( function ( i ) {
						$( this ).find( 'input.hupiko-rule-order' ).val( i + 1 );
					} );
					$( document ).trigger( 'hupiko:dirty' );
				}
			} );
			$wrap.on( 'click', '.hupiko-rule-handle', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
			} );
		} );
		jQuery( function ( $ ) {
			$( '.hupiko-rules' ).on( 'click', '.hupiko-rule-onoff', function ( e ) {
				e.stopPropagation();
			} );
			$( '.hupiko-rules' ).on( 'change', '.hupiko-rule-onoff', function () {
				var $chip = $( this ).closest( 'summary' ).find( '.hupiko-rule-status' );
				if ( ! $chip.length || undefined === $chip.data( 'onClass' ) ) {
					return;
				}
				var on = this.checked;
				$chip.removeClass( $chip.data( 'onClass' ) + ' ' + $chip.data( 'offClass' ) )
					.addClass( on ? $chip.data( 'onClass' ) : $chip.data( 'offClass' ) )
					.text( on ? $chip.data( 'onLabel' ) : $chip.data( 'offLabel' ) );
			} );
		} );
		jQuery( function ( $ ) {
			$( '.hupiko-rules' ).on( 'click', '.hupiko-rule-remove', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				var $rule = $( this ).closest( 'details.hupiko-rule' );
				var $flag = $rule.find( 'input.hupiko-rule-delete-flag' );
				var del = ! $rule.hasClass( 'is-deleting' );
				$flag.val( del ? '1' : '' );
				$rule.toggleClass( 'is-deleting', del );
				if ( del ) { $rule.removeAttr( 'open' ); }
				hupikoRuleRemoveLabel( this, del );
				$( document ).trigger( 'hupiko:dirty' );
			} );
		} );
		jQuery( function ( $ ) {
			var KEY = 'hupikoOpenRules';
			function panelKey( el ) {
				var input = el.querySelector( 'input[name], select[name]' );
				var m     = input && input.name.match( /^(hupiko_[a-z_]+)\[(\d+)\]/ );
				return m ? m[ 1 ] + ':' + m[ 2 ] : '';
			}
			$( 'form' ).has( '.hupiko-rules' ).on( 'submit', function () {
				var open = [];
				$( '.hupiko-rules details.hupiko-rule[open]' ).each( function () {
					var k = panelKey( this );
					if ( k ) {
						open.push( k );
					}
				} );
				try {
					sessionStorage.setItem( KEY, JSON.stringify( open ) );
				} catch ( err ) {}
			} );
			var saved = [];
			try {
				saved = JSON.parse( sessionStorage.getItem( KEY ) || '[]' );
				sessionStorage.removeItem( KEY );
			} catch ( err ) {}
			if ( saved.length ) {
				$( '.hupiko-rules details.hupiko-rule' ).each( function () {
					if ( saved.indexOf( panelKey( this ) ) !== -1 ) {
						this.setAttribute( 'open', '' );
					}
				} );
			}
		} );
		}
HUPIKOJS;
		wp_print_inline_script_tag( $inline_js );
	}
}
