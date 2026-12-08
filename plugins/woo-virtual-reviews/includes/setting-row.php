<?php

namespace WooVR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Intentional wvr_ / WVR_ / WooVR prefixes.

class Setting_Row {

	public static function output_fields( $options ) {
		$data = Data::instance();
		foreach ( $options as $option ) {
			if ( ! isset( $option['type'] ) ) {
				continue;
			}

			$custom_attributes = array();

			if ( ! empty( $option['custom_attributes'] ) && is_array( $option['custom_attributes'] ) ) {
				foreach ( $option['custom_attributes'] as $attribute => $attribute_value ) {
					$custom_attributes[] = esc_attr( $attribute ) . '="' . esc_attr( $attribute_value ) . '"';
				}
			}
			$custom_attributes = implode( ' ', $custom_attributes );

			$type        = $option['type'];
			$id          = $option['id'] ?? $type;
			$title       = $option['title'] ?? '';
			$description = $option['desc'] ?? '';
			$multiple    = 'multiselect' === $type ? '[]' : '';

			$_id          = isset( $option['id'] ) ? str_replace( '_', '-', $id ) : '';
			$_class       = isset( $option['class'] ) ? 'wvr_params-' . $option['class'] : '';
			$_name        = isset( $option['id'] ) ? "wvr_params[{$id}]{$multiple}" : '';
			$_value       = $data->get_param( $id );
			$_placeholder = $option['placeholder'] ?? '';
			$value        = '' !== $data->get_param( $id ) && false !== $data->get_param( $id ) ? $data->get_param( $id ) : ( $option['value'] ?? '' );

			if ( '' === $_value || false === $_value ) {
				$_value = $option['value'] ?? '';
			}

			switch ( $type ) {

				case 'title':
					echo ! empty( $title ) ? '<h2>' . esc_html( $title ) . '</h2>' : '';
					if ( ! empty( $description ) ) {
						echo '<div id="' . esc_attr( sanitize_title( $id ) ) . '-description">';
						echo wp_kses_post( wpautop( wptexturize( $description ) ) );
						echo '</div>';
					}
					echo '<table class="form-table">' . "\n\n";
					break;

				case 'sectionend':
					echo '</table>';
					break;

				case 'text':
				case 'password':
				case 'datetime':
				case 'datetime-local':
				case 'date':
				case 'month':
				case 'time':
				case 'week':
				case 'number':
				case 'email':
				case 'url':
				case 'tel':
				case 'color':
					$_class .= 'color' === $type ? ' wvr-color-picker' : '';
					$type    = 'color' === $type ? 'text' : $type;
					?>
                    <tr valign="top">
                        <th scope="row" class="titledesc">
                            <label for="<?php echo esc_attr( $_id ); ?>"><?php echo esc_html( $title ); ?></label>
                        </th>
                        <td class="<?php echo esc_attr( sanitize_title( $type ) ); ?>">
                            <div class="wvr_params-<?php echo esc_attr( $_id ); ?>-field">
								<?php
								printf(
									'<input type="%s" id="%s" class="%s" name="%s" value="%s" placeholder="%s" %s>',
									esc_attr( $type ),
									esc_attr( $_id ),
									esc_attr( $_class ),
									esc_attr( $_name ),
									esc_attr( is_array( $_value ) ? '' : $_value ),
									esc_attr( $_placeholder ),
									$custom_attributes // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from esc_attr() pairs.
								);
								do_action( 'wvr_params_after_field_' . $id );
								?>
                            </div>
                            <p class="wvr_params-description">
								<?php
								if ( ! empty( $description ) ) {
									echo wp_kses_post( $description );
								}
								?>
                            </p>
                        </td>
                    </tr>
					<?php
					break;

				case 'checkbox':
					?>
                    <tr valign="top">
                        <th scope="row" class="titledesc">
                            <label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></label>
                        </th>
                        <td class="<?php echo esc_attr( sanitize_title( $type ) ); ?>">
                            <div class="vi-ui toggle checkbox">
								<?php
								printf(
									'<input type="%s" id="%s" class="%s" name="%s" value="1" %s %s>',
									esc_attr( $type ),
									esc_attr( $_id ),
									esc_attr( $_class ),
									esc_attr( $_name ),
									$custom_attributes, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from esc_attr() pairs.
									Data::is_enabled( $_value ) ? 'checked' : ''
								);
								do_action( 'wvr_params_after_field_' . $id );
								?>
                                <label></label>
                            </div>
                            <p class="wvr_params-description">
								<?php
								if ( ! empty( $description ) ) {
									echo wp_kses_post( $description );
								}
								?>
                            </p>
                        </td>
                    </tr>
					<?php
					break;

				case 'select':
				case 'multiselect':
					$_class = empty( $_class ) ? 'vi-ui ui selection dropdown fluid wvr-dropdown' : $_class;
					?>
                    <tr valign="top">
                        <th scope="row" class="titledesc">
                            <label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></label>
                        </th>
                        <td class="<?php echo esc_attr( sanitize_title( $type ) ); ?>">
                            <div>
                                <select
									<?php
									printf( 'name="%s" id="%s" class="%s" %s', esc_attr( $_name ), esc_attr( $_id ), esc_attr( $_class ), $custom_attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $custom_attributes built from esc_attr() pairs.
									echo 'multiselect' === $type ? ' multiple="multiple"' : '';
									?>
                                >
									<?php
									foreach ( $option['options'] as $key => $page_name ) {
										$selected = is_array( $value ) ? ( in_array( $key, $value, true ) ? 'selected' : '' ) : ( (string) $key === (string) $value ? 'selected' : '' );
										printf(
											'<option value="%s" %s>%s</option>',
											esc_attr( $key ),
											esc_attr( $selected ),
											esc_html( $page_name )
										);
									}
									?>
                                </select>
                            </div>
                            <p class="wvr_params-description">
								<?php
								if ( ! empty( $description ) ) {
									echo wp_kses_post( $description );
								}
								?>
                            </p>
                        </td>
                    </tr>
					<?php
					break;

				case 'textarea':
					?>
                    <tr valign="top">
                        <th scope="row" class="titledesc">
                            <label for="<?php echo esc_attr( $_id ); ?>"><?php echo esc_html( $title ); ?></label>
                        </th>
                        <td class="<?php echo esc_attr( sanitize_title( $type ) ); ?>">
                            <div class="wvr_params-<?php echo esc_attr( $_id ); ?>-field">
								<?php
								if ( is_array( $_value ) && isset( $_value['default'] ) ) {
									$_value = $_value['default'];
								}
								if ( is_array( $_value ) ) {
									$separator = isset( $option['separator'] ) ? $option['separator'] : "\n";
									$_value    = implode( $separator, array_map( 'strval', $_value ) );
								}

								printf(
									'<textarea id="%s" class="%s" name="%s" placeholder="%s" %s>%s</textarea>',
									esc_attr( $_id ),
									esc_attr( $_class ),
									esc_attr( $_name ),
									esc_attr( $_placeholder ),
									$custom_attributes, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from esc_attr() pairs.
									esc_textarea( (string) $_value )
								);
								do_action( 'wvr_params_after_field_' . $id );
								?>
                            </div>
                            <p class="wvr_params-description">
								<?php
								if ( ! empty( $description ) ) {
									echo wp_kses_post( $description );
								}
								?>
                            </p>
                        </td>
                    </tr>
					<?php
					break;

				case 'radio':
					?>
                    <tr valign="top">
                        <th scope="row" class="titledesc">
                            <label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></label>
                        </th>
                        <td class="<?php echo esc_attr( sanitize_title( $type ) ); ?>">
                            <div>
								<?php
								foreach ( $option['options'] as $radio_option ) {
									$__value  = $radio_option['value'] ?? '';
									$has_icon = ! empty( $radio_option['icon'] ) ? ' has-icon' : '';
									printf(
										'<span class="radio-element"><input type="radio" name="%s" class="%s" value="%s" %s><label class="%s"></label></span>',
										esc_attr( $_name ),
										esc_attr( $_class . $has_icon ),
										esc_attr( $__value ),
										checked( (string) $value, (string) $__value, false ),
										esc_attr( $radio_option['label'] ?? $radio_option['icon'] ?? '' )
									);
								}
								?>
                            </div>
                            <p class="wvr_params-description">
								<?php
								if ( ! empty( $description ) ) {
									echo wp_kses_post( $description );
								}
								?>
                            </p>
                        </td>
                    </tr>
					<?php
					break;

                case 'pro_url':
	                ?>
                    <tr valign="top">
                        <th scope="row" class="titledesc">
                            <label for="<?php echo esc_attr( $_id ); ?>"><?php echo esc_html( $title ); ?></label>
                        </th>
                        <td class="<?php echo esc_attr( sanitize_title( $type ) ); ?>">
                            <div class="wvr_params-pro-field">
                                <a href="https://villatheme.com/extensions/faview-virtual-reviews-for-woocommerce" class="button vi-ui yellow small" target="_blank">
                                    <?php esc_html_e('Upgrade to open this feature', 'woo-virtual-reviews'); ?>
                                </a>
                            </div>
                            <p class="wvr_params-description">
				                <?php
				                if ( ! empty( $description ) ) {
					                echo wp_kses_post( $description );
				                }
				                ?>
                            </p>
                        </td>
                    </tr>
	                <?php
                    break;

				default:
					do_action( 'wvr_params_admin_field_' . $type, $option );
					break;
			}
		}
	}
}
