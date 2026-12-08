<?php
/**
 * Event Builder - Top / Bottom Meta drag-drop helper.
 *
 * Provides a reusable drag-drop meta options structure (Left / Right / disabled)
 * and shared rendering for the Top Meta and Bottom Meta areas used across the
 * Event, Location, Organizer and Taxonomy widgets.
 *
 * This mirrors the Portfolio plugin helper logic without touching it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use Zeventra\Helper;

if ( ! function_exists( 'zozo_eb_get_dragdrop_meta_options' ) ) {
	/**
	 * Return the drag-drop meta options for Top Meta / Bottom Meta controls.
	 *
	 * Always keeps the "Left" and "Right" drop areas (required) and puts the
	 * available fields inside the "disabled" area by default.
	 *
	 * @param array $default_fields Fields available to drag into Left / Right.
	 * @return array
	 */
	function zozo_eb_get_dragdrop_meta_options( $default_fields = array() ) {

		if ( ! is_array( $default_fields ) ) {
			$default_fields = array();
		}

		return array(
			esc_html__( 'Left', 'zeventra' )     => array(),
			esc_html__( 'Right', 'zeventra' )    => array(),
			esc_html__( 'disabled', 'zeventra' ) => $default_fields,
		);
	}
}

if ( ! function_exists( 'zozo_eb_get_meta_default_fields' ) ) {
	/**
	 * Default fields per widget context for the Top / Bottom meta controls.
	 *
	 * @param string $context event|location|organizer|taxonomy.
	 * @return array
	 */
	function zozo_eb_get_meta_default_fields( $context = 'event' ) {

		switch ( $context ) {

			case 'location':
				return array(
					'loc_state'     => esc_html__( 'Location State', 'zeventra' ),
					'loc_city'      => esc_html__( 'Location City', 'zeventra' ),
					'loc_country'   => esc_html__( 'Location Country', 'zeventra' ),
					'loc_latitude'  => esc_html__( 'Location Latitude', 'zeventra' ),
					'loc_longitude' => esc_html__( 'Location Longitude', 'zeventra' ),
					'description'   => esc_html__( 'Description', 'zeventra' ),
					'more'          => esc_html__( 'Read More', 'zeventra' ),
				);

			case 'organizer':
				return array(
					'designation' => esc_html__( 'Designation', 'zeventra' ),
					'phone'       => esc_html__( 'Phone', 'zeventra' ),
					'email'       => esc_html__( 'Email', 'zeventra' ),
					'website'     => esc_html__( 'Website', 'zeventra' ),
					'social'      => esc_html__( 'Social', 'zeventra' ),
					'description' => esc_html__( 'Description', 'zeventra' ),
					'more'        => esc_html__( 'Read More', 'zeventra' ),
				);

			case 'taxonomy':
				return array(
					'count'       => esc_html__( 'Count', 'zeventra' ),
					'description' => esc_html__( 'Description', 'zeventra' ),
					'more'        => esc_html__( 'Read More', 'zeventra' ),
				);

			case 'event':
			default:
				return array(
					'title'             => esc_html__( 'Title', 'zeventra' ),
					'date'              => esc_html__( 'Date', 'zeventra' ),
					'event_start_date' => esc_html__( 'Start Date', 'zeventra' ),
					'event_end_date'   => esc_html__( 'End Date', 'zeventra' ),
					'event_time'        => esc_html__( 'Event Time', 'zeventra' ),
					'event_price'       => esc_html__( 'Event Price', 'zeventra' ),
					'available_tickets' => esc_html__( 'Available Tickets', 'zeventra' ),
					'category'          => esc_html__( 'Category', 'zeventra' ),
					'tag'               => esc_html__( 'Tag', 'zeventra' ),
					'label'             => esc_html__( 'Label', 'zeventra' ),
					'organizer'         => esc_html__( 'Organizer', 'zeventra' ),
					'location'          => esc_html__( 'Location', 'zeventra' ),
					'author'            => esc_html__( 'Author', 'zeventra' ),
					'more'              => esc_html__( 'Read More', 'zeventra' ),
					'book_now'          => esc_html__( 'Book Now', 'zeventra' ),
				);
		}
	}
}

if ( ! function_exists( 'zozo_eb_render_meta' ) ) {
	/**
	 * Render a Top Meta or Bottom Meta block (Left + Right items).
	 *
	 * Disabled items are never rendered.
	 *
	 * @param mixed  $meta_setting Raw control value (JSON string or array).
	 * @param string $position     top|bottom.
	 * @param string $context      event|location|organizer|taxonomy.
	 * @param mixed  $object       Post ID (event) or WP_Term (location/organizer/taxonomy).
	 * @param array  $settings     Widget settings.
	 * @return string
	 */
	function zozo_eb_render_meta( $meta_setting, $position, $context, $object, $settings = array() ) {

		$elements = $meta_setting;

		if ( is_string( $elements ) && '' !== $elements ) {
			$decoded  = json_decode( $elements, true );
			$elements = ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) ? $decoded : array();
		}

		if ( ! is_array( $elements ) ) {
			return '';
		}

		$elements = array_change_key_case( $elements, CASE_LOWER );

		$pos_class  = ( 'top' === $position ) ? 'top-meta' : 'bottom-meta';
		$list_class = ( 'top' === $position ) ? 'top-meta-list' : 'bottom-meta-list';

		$inner   = '';
		$has_out = false;

		foreach ( array( 'left', 'right' ) as $side ) {

			if ( empty( $elements[ $side ] ) || ! is_array( $elements[ $side ] ) ) {
				continue;
			}

			$side_html = '';

			foreach ( $elements[ $side ] as $element => $label ) {
				$el_html = zozo_eb_render_meta_element( $element, $context, $object, $settings );
				if ( '' !== $el_html ) {
					$side_html .= '<li style="list-style:none;margin:0;display:inline-flex;align-items:center;">' . $el_html . '</li>';
				}
			}

			if ( '' !== $side_html ) {
				$has_out    = true;
				$side_style = 'display:flex;flex-wrap:wrap;align-items:center;gap:12px;margin:0;padding:0;list-style:none;flex:1;';
				if ( 'right' === $side ) {
					$side_style .= 'justify-content:flex-end;';
				} else {
				    $side_style .= 'justify-content:flex-start;';
				}
				$inner .= '<ul class="nav zozo-ec-meta-list ' . esc_attr( $list_class ) . ' meta-' . esc_attr( $side ) . '">' . $side_html . '</ul>';
			}
		}

		if ( ! $has_out ) {
			return '';
		}

		return '<div class="zozo-ec-meta-class ' . esc_attr( $pos_class ) . ' clearfix">' . $inner . '</div>';
	}
}

if ( ! function_exists( 'zozo_eb_render_meta_element' ) ) {
	/**
	 * Render a single meta element for the given context.
	 *
	 * @param string $element  Element key.
	 * @param string $context  event|location|organizer|taxonomy.
	 * @param mixed  $object   Post ID (event) or WP_Term (others).
	 * @param array  $settings Widget settings.
	 * @return string
	 */
	function zozo_eb_render_meta_element( $element, $context, $object, $settings = array() ) {

		$output = '';

		$show_meta_labels = isset($settings['show_meta_labels']) && $settings['show_meta_labels'] === 'yes' ? true : false;

		if ( 'event' === $context ) {

			$post_id = is_numeric( $object ) ? (int) $object : get_the_ID();

			switch ( $element ) {

				case 'title':
					$output = '<h3 class="post-title"><a href="' . esc_url( get_permalink( $post_id ) ) . '">' . esc_html( zozo_eb_get_plain_post_title( $post_id ) ) . '</a></h3>';
					break;

				case 'event_start_date':

					$data    = zozo_eb_get_occurrence_data( $post_id );
					$display = ! empty( $data['current'] ) ? $data['current'] : $data['next'];

					if ( ! empty( $display['start'] ) ) {
						$output = '<div class="post-start-date">';
						if ( $show_meta_labels ) {
							$output .= '<span class="meta-label">' . esc_html__( 'Start Date: ', 'zeventra' ) . '</span>';
						}
						$output .= '<span class="meta-value">';
						$output .= esc_html( date_i18n( get_option( 'date_format' ), $display['start'] ) );
						$output .= '</span>';
						$output .= '</div>';
					}

					break;

				case 'event_end_date':

					$data    = zozo_eb_get_occurrence_data( $post_id );
					$display = ! empty( $data['current'] ) ? $data['current'] : $data['next'];

					if ( ! empty( $display['end'] ) ) {
						$output = '<div class="post-end-date">';
						if ( $show_meta_labels ) {
							$output .= '<span class="meta-label">' . esc_html__( 'End Date: ', 'zeventra' ) . '</span>';
						}
						$output .= '<span class="meta-value">';
						$output .= esc_html( date_i18n( get_option( 'date_format' ), $display['end'] ) );
						$output .= '</span>';
						$output .= '</div>';
					}

					break;

				case 'date':
					$output = '<div class="post-date">' . esc_html( zozo_eb_get_display_event_date( $post_id ) ) . '</div>';
					if ( function_exists( 'zozo_eb_is_event_ended' ) && zozo_eb_is_event_ended( $post_id ) ) {
						$output .= zozo_eb_get_event_ended_html( $post_id, 'meta', array( 'class' => 'zozo-eb-event-ended-notice zozo-eb-event-ended-inline' ) );
					}
					break;

				case 'event_time':
					$output = zozo_eb_get_event_time_html( $post_id, $settings );
					break;

				case 'event_price':
					$output = zozo_eb_get_event_price_html( $post_id, $settings );
					break;

				case 'available_tickets':
					$output = zozo_eb_get_available_tickets_html( $post_id, $settings );
					break;

				case 'category':
					$terms = get_the_terms( $post_id, 'zozo_event_category' );
					if ( $terms && ! is_wp_error( $terms ) ) {
						$output  = '<div class="eb-post-category">';
						$output .= '<a href="' . esc_url( get_term_link( $terms[0] ) ) . '">' . esc_html( $terms[0]->name ) . '</a>';
						$output .= '</div>';
					}
					break;

				case 'tag':
					$tags = get_the_terms( $post_id, 'zozo_event_tag' );
					if ( $tags && ! is_wp_error( $tags ) ) {
						$output = '<div class="eb-post-tag">';
						foreach ( $tags as $tag ) {
							$output .= '<a href="' . esc_url( get_term_link( $tag ) ) . '">' . esc_html( $tag->name ) . '</a> ';
						}
						$output .= '</div>';
					}
					break;

				case 'label':
					$labels = get_the_terms( $post_id, 'zozo_event_label' );
					if ( $labels && ! is_wp_error( $labels ) ) {
						$output = '<div class="post-label">';
						foreach ( $labels as $label ) {
							$color   = get_term_meta( $label->term_id, 'term_color', true ) ?: '';
							$output .= '<span class="label-name" style="background-color:' . esc_attr( $color ) . ';">' . esc_html( $label->name ) . '</span>';
						}
						$output .= '</div>';
					}
					break;

				case 'organizer':
					$organizers = get_the_terms( $post_id, 'zozo_organizer' );
					if ( $organizers && ! is_wp_error( $organizers ) ) {
						$output = '<div class="post-organizer">';
						foreach ( $organizers as $organizer ) {
							$output .= zozo_eb_get_organizer_thumb_html( $organizer );
							$output .= '<a href="' . esc_url( get_term_link( $organizer ) ) . '" class="organizer-link">';
							$output .= '<span class="organizer-name">' . esc_html( $organizer->name ) . '</span>';
							$output .= '</a>';
						}
						$output .= '</div>';
					}
					break;

				case 'location':
					$locations = get_the_terms( $post_id, 'zozo_location' );
					if ( $locations && ! is_wp_error( $locations ) ) {
						$output = '<div class="post-location">';
						$output .= zozo_eb_get_location_icon_html( $settings );
						foreach ( $locations as $location ) {
							$output .= '<span class="location-name">' . esc_html( $location->name ) . '</span>';
						}
						$output .= '</div>';
					} else {
						$free = function_exists( 'zozo_eb_get_event_location_label' )
							? zozo_eb_get_event_location_label( $post_id )
							: '';
						if ( '' !== $free ) {
							$output  = '<div class="post-location">';
							$output .= zozo_eb_get_location_icon_html( $settings );
							$output .= '<span class="location-name">' . esc_html( $free ) . '</span>';
							$output .= '</div>';
						}
					}
					break;

				case 'author':
					$output  = '<div class="post-author">';
					$output .= '<span class="author-name">' . esc_html( get_the_author() ) . '</span>';
					$output .= '</div>';
					break;

				case 'more':
					$output = zozo_eb_render_meta_readmore( get_permalink( $post_id ), $settings );
					break;

				case 'book_now':
					$output = zozo_eb_render_meta_book_now( $post_id, $settings );
					break;	
			}

			return $output;
		}

		// Term based contexts.
		if ( ! is_object( $object ) || empty( $object->term_id ) ) {
			return '';
		}

		$term      = $object;
		$term_link = get_term_link( $term );
		$term_link = is_wp_error( $term_link ) ? '' : $term_link;

		if ( 'location' === $context ) {

			switch ( $element ) {

				case 'location':
					$output = '<a class="location-name" href="' . esc_url( $term_link ) . '">' . esc_html( $term->name ) . '</a>';
					break;

				case 'loc_state':
					$val = get_term_meta( $term->term_id, 'location_state', true );
					if ( $val ) {
						$output = '<div class="post-location loc-state">' . esc_html__( 'State: ', 'zeventra' ) . esc_html( $val ) . '</div>';
					}
					break;

				case 'loc_city':
					$val = get_term_meta( $term->term_id, 'location_city', true );
					if ( $val ) {
						$output = '<div class="post-location loc-city">' . esc_html__( 'City: ', 'zeventra' ) . esc_html( $val ) . '</div>';
					}
					break;

				case 'loc_country':
					$val = get_term_meta( $term->term_id, 'location_country', true );
					if ( $val ) {
						$output = '<div class="post-location loc-country">' . esc_html__( 'Country: ', 'zeventra' ) . esc_html( $val ) . '</div>';
					}
					break;

				case 'loc_latitude':
					$val = get_term_meta( $term->term_id, 'location_latitude', true );
					if ( $val ) {
						$output = '<div class="post-location loc-latitude">';
						$output .= esc_html__( 'Latitude: ', 'zeventra' ) . esc_html( $val );
						$output .= '</div>';
					}
					break;

				case 'loc_longitude':
					$val = get_term_meta( $term->term_id, 'location_longitude', true );
					if ( $val ) {
						$output = '<div class="post-location loc-longitude">';
						$output .= esc_html__( 'Longitude: ', 'zeventra' ) . esc_html( $val );
						$output .= '</div>';
					}
					break;

				case 'description':
					if ( ! empty( $term->description ) ) {
						$output = '<div class="post-location loc-description">' . esc_html( wp_trim_words( wp_strip_all_tags( $term->description ), 20, '...' ) ) . '</div>';
					}
					break;

				case 'more':
					$output = zozo_eb_render_meta_readmore( $term_link, $settings );
					break;
			}

			return $output;
		}

		if ( 'organizer' === $context ) {

			switch ( $element ) {

				case 'org_name':
					$output = '<h3 class="el-organizer-name"><a href="' . esc_url( $term_link ) . '">' . esc_html( $term->name ) . '</a></h3>';
					break;

				case 'designation':
					$val = get_term_meta( $term->term_id, 'organizer_designation', true );
					if ( $val ) {
						$output = '<div class="el-organizer-designation">' . esc_html( $val ) . '</div>';
					}
					break;

				case 'phone':
					$val = get_term_meta( $term->term_id, 'organizer_tel', true );
					if ( $val ) {
						$output = '<div class="post-organizer post-phone">' . esc_html( $val ) . '</div>';
					}
					break;

				case 'email':
					$val = get_term_meta( $term->term_id, 'organizer_email', true );
					if ( $val ) {
						$output = '<div class="post-organizer post-email"><a href="mailto:' . esc_attr( $val ) . '">' . esc_html( $val ) . '</a></div>';
					}
					break;

				case 'website':
					$url   = get_term_meta( $term->term_id, 'organizer_page_url', true );
					$label = get_term_meta( $term->term_id, 'organizer_page_label', true );
					if ( $url ) {
						$output = '<div class="post-organizer post-website"><a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( $label ?: $url ) . '</a></div>';
					}
					break;

				case 'social':
					$facebook  = get_term_meta( $term->term_id, 'organizer_facebook', true );
					$instagram = get_term_meta( $term->term_id, 'organizer_instagram', true );
					$linkedin  = get_term_meta( $term->term_id, 'organizer_linkedin', true );
					$twitter   = get_term_meta( $term->term_id, 'organizer_twitter', true );
					if ( $facebook || $instagram || $linkedin || $twitter ) {
						$output = '<div class="organizer-social">';
						if ( $facebook ) {
							$output .= '<a href="' . esc_url( $facebook ) . '" class="facebook"><i class="fab fa-facebook-f"></i></a>';
						}
						if ( $instagram ) {
							$output .= '<a href="' . esc_url( $instagram ) . '" class="instagram"><i class="fab fa-instagram"></i></a>';
						}
						if ( $linkedin ) {
							$output .= '<a href="' . esc_url( $linkedin ) . '" class="linkedin"><i class="fab fa-linkedin-in"></i></a>';
						}
						if ( $twitter ) {
							$output .= '<a href="' . esc_url( $twitter ) . '" class="twitter"><i class="fab fa-x-twitter"></i></a>';
						}
						$output .= '</div>';
					}
					break;

				case 'description':
					if ( ! empty( $term->description ) ) {
						$desc_length = ! empty( $settings['organizer_description_length'] ) ? absint( $settings['organizer_description_length'] ) : 20;
						$output      = '<div class="post-organizer organizer-description">' . esc_html( wp_trim_words( wp_strip_all_tags( $term->description ), $desc_length, '...' ) ) . '</div>';
					}
					break;

				case 'more':
					$output = zozo_eb_render_meta_readmore( $term_link, $settings );
					break;
			}

			return $output;
		}

		if ( 'taxonomy' === $context ) {

			switch ( $element ) {

				case 'count':
					$output = '<div class="taxonomy-count">' . esc_html( $term->count ) . '</div>';
					break;

				case 'description':
					if ( ! empty( $term->description ) ) {
						$output = '<div class="taxonomy-description">' . esc_html( wp_trim_words( wp_strip_all_tags( $term->description ), 20, '...' ) ) . '</div>';
					}
					break;

				case 'more':
					$output = zozo_eb_render_meta_readmore( $term_link, $settings );
					break;
			}

			return $output;
		}

		return $output;
	}
}

if ( ! function_exists( 'zozo_eb_render_meta_readmore' ) ) {
	/**
	 * Render a read more button matching the widget markup.
	 *
	 * @param string $link     Target link.
	 * @param array  $settings Widget settings.
	 * @return string
	 */
	function zozo_eb_render_meta_readmore( $link, $settings = array() ) {

		$icon_position = ! empty( $settings['readmore_icon_position'] ) ? $settings['readmore_icon_position'] : 'after';
		$readmore_text = ! empty( $settings['readmore_text'] ) ? $settings['readmore_text'] : esc_html__( 'Read More', 'zeventra' );

		ob_start();

		echo '<div class="ec-read-more">';
		echo '<a class="eb-readmore-btn icon-' . esc_attr( $icon_position ) . '" href="' . esc_url( $link ?: '#' ) . '">';

		if ( ! empty( $settings['readmore_icon']['value'] ) && 'before' === $icon_position ) {
			echo '<span class="eb-btn-icon">';
			\Elementor\Icons_Manager::render_icon( $settings['readmore_icon'], array( 'aria-hidden' => 'true' ) );
			echo '</span>';
		}

		if ( ! empty( $readmore_text ) ) {
			echo '<span class="eb-btn-text">' . esc_html( $readmore_text ) . '</span>';
		}

		if ( ! empty( $settings['readmore_icon']['value'] ) && 'after' === $icon_position ) {
			echo '<span class="eb-btn-icon">';
			\Elementor\Icons_Manager::render_icon( $settings['readmore_icon'], array( 'aria-hidden' => 'true' ) );
			echo '</span>';
		}

		echo '</a>';
		echo '</div>';

		return ob_get_clean();
	}

	if ( ! function_exists( 'zozo_eb_render_meta_book_now' ) ) {

		function zozo_eb_render_meta_book_now( $post_id, $settings = array() ) {

			$post_id = absint( $post_id );

			if ( ! $post_id ) {
				return '';
			}

			/*
			* Only show Book Now when booking is enabled.
			*/
			if (
				! class_exists( 'Zeventra_EB_Booking_Functions' ) ||
				! Zeventra_EB_Booking_Functions::is_booking_enabled( $post_id )
			) {
				return '';
			}

			$button_text = ! empty( $settings['book_now_text'] )
				? $settings['book_now_text']
				: esc_html__( 'Book Now', 'zeventra' );

			$icon_position = ! empty( $settings['book_now_icon_position'] )
				? $settings['book_now_icon_position']
				: 'after';

			$book_now = Zeventra_EB_Booking_Functions::get_book_now_element(
				$post_id,
				array(
					'class' => 'zozo-book-now-btn eb-book-now-btn icon-' . $icon_position,
					'id'    => 'zozo-event-book',
				)
			);

			if ( empty( $book_now['should_render'] ) ) {
				return '';
			}

			ob_start();
			?>

			<div class="ec-book-now">

				<?php echo wp_kses( $book_now['open'], Helper::get_allowed_tags() ); ?>

					<?php if (
						! empty( $settings['book_now_icon']['value'] ) &&
						'before' === $icon_position
					) : ?>

						<span class="eb-btn-icon">
							<?php
							\Elementor\Icons_Manager::render_icon(
								$settings['book_now_icon'],
								array( 'aria-hidden' => 'true' )
							);
							?>
						</span>

					<?php endif; ?>

					<?php if ( ! empty( $button_text ) ) : ?>
						<span class="eb-btn-text">
							<?php echo esc_html( $button_text ); ?>
						</span>
					<?php endif; ?>

					<?php if (
						! empty( $settings['book_now_icon']['value'] ) &&
						'after' === $icon_position
					) : ?>

						<span class="eb-btn-icon">
							<?php
							\Elementor\Icons_Manager::render_icon(
								$settings['book_now_icon'],
								array( 'aria-hidden' => 'true' )
							);
							?>
						</span>

					<?php endif; ?>

				<?php echo wp_kses( $book_now['close'], Helper::get_allowed_tags() ); ?>

			</div>

			<?php
			return ob_get_clean();
		}
	}
}

if ( ! function_exists( 'zozo_eb_get_event_content_text' ) ) {
	/**
	 * Get plain-text event description.
	 *
	 * @param int      $post_id Event ID (0 = current post).
	 * @param int|null $length  Word limit. Null/0 returns full content.
	 * @param string   $more    Trim more string.
	 * @return string
	 */
	function zozo_eb_get_event_content_text( $post_id = 0, $length = null, $more = '...' ) {

		$post_id = $post_id ? absint( $post_id ) : get_the_ID();

		if ( ! $post_id ) {
			return '';
		}

		/*
		 * Get only the actual WordPress post content.
		 *
		 * Do NOT use:
		 * - the_content()
		 * - apply_filters( 'the_content' )
		 * - Elementor frontend rendering
		 *
		 * This prevents the Event Single Template from being
		 * rendered inside the Event Excerpt widget.
		 */
		$content = (string) get_post_field(
			'post_content',
			$post_id
		);

		if ( '' === trim( $content ) ) {
			return '';
		}

		/*
		 * Remove shortcodes.
		 *
		 * This prevents shortcode output from injecting
		 * additional event/template content.
		 */
		$content = strip_shortcodes( $content );

		/*
		 * Convert HTML to plain text.
		 */
		$content = wp_strip_all_tags( $content );

		/*
		 * Normalize whitespace.
		 */
		$content = preg_replace(
			'/\s+/u',
			' ',
			$content
		);

		$content = trim( $content );

		/*
		 * Full content.
		 */
		if (
			null === $length ||
			(int) $length <= 0
		) {
			return $content;
		}

		/*
		 * Excerpt.
		 */
		return wp_trim_words(
			$content,
			(int) $length,
			$more
		);
	}
}

if ( ! function_exists( 'zozo_eb_get_event_content_html' ) ) {
	/**
	 * Full filtered event content HTML (post_content via the_content).
	 *
	 * @param int $post_id Event ID (0 = current post).
	 * @return string
	 */
	function zozo_eb_get_event_content_html( $post_id = 0 ) {
		$post_id = $post_id ? absint( $post_id ) : get_the_ID();
		if ( ! $post_id ) {
			return '';
		}

		return apply_filters( 'the_content', (string) get_post_field( 'post_content', $post_id ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core content filter.
	}
}

if ( ! function_exists( 'zozo_eb_get_meta_icon_html' ) ) {
	/**
	 * Optional icon markup for an event meta row.
	 *
	 * Icons render only when the widget registers the switcher and it is enabled,
	 * so callers that do not pass that setting stay unchanged.
	 *
	 * @param array  $settings       Widget settings.
	 * @param string $switch_key     Switcher control ID.
	 * @param string $icon_key       Icons control ID.
	 * @param string $fallback_class Font Awesome classes used when no custom icon is chosen.
	 * @return string
	 */
	function zozo_eb_get_meta_icon_html( $settings, $switch_key, $icon_key, $fallback_class ) {
		$settings = is_array( $settings ) ? $settings : array();

		if ( ! isset( $settings[ $switch_key ] ) || 'yes' !== $settings[ $switch_key ] ) {
			return '';
		}

		$icon = isset( $settings[ $icon_key ] ) && is_array( $settings[ $icon_key ] ) ? $settings[ $icon_key ] : array();

		if ( ! empty( $icon['value'] ) && class_exists( '\Elementor\Icons_Manager' ) ) {
			ob_start();
			\Elementor\Icons_Manager::render_icon(
				$icon,
				array(
					'aria-hidden' => 'true',
					'class'       => 'eb-meta-icon__glyph',
				)
			);
			$rendered = ob_get_clean();
			if ( is_string( $rendered ) && '' !== trim( $rendered ) ) {
				return '<span class="eb-meta-icon">' . $rendered . '</span>';
			}
		}

		return '<span class="eb-meta-icon"><i class="' . esc_attr( $fallback_class ) . '" aria-hidden="true"></i></span>';
	}
}

if ( ! function_exists( 'zozo_eb_get_event_time_html' ) ) {
	/**
	 * Event time markup using the plugin's existing time meta / format.
	 *
	 * Reuses the same meta keys and format used on the Event Single view.
	 * Renders nothing when no time is available.
	 *
	 * @param int   $post_id  Event ID.
	 * @param array $settings Widget settings. Icon is omitted when the switcher is absent.
	 * @return string
	 */
	function zozo_eb_get_event_time_html( $post_id, $settings = array() ) {
		$icon = zozo_eb_get_meta_icon_html( $settings, 'show_event_time_icon', 'event_time_icon', 'fa-regular fa-clock' );

		if ( function_exists( 'zozo_eb_get_active_occurrence' ) ) {
			$active = zozo_eb_get_active_occurrence( $post_id );
			if ( $active ) {
				$time = zozo_eb_format_occurrence_time( $active );
				if ( '' !== $time ) {
					return '<div class="eb-event-time">' . $icon . '<span class="eb-event-time-value">' . esc_html( $time ) . '</span></div>';
				}
			}
			if ( function_exists( 'zozo_eb_is_event_ended' ) && zozo_eb_is_event_ended( $post_id ) ) {
				return '<div class="eb-event-time eb-event-time-ended">' . $icon . '<span class="eb-event-time-value">' . esc_html__( 'Event Ended', 'zeventra' ) . '</span></div>';
			}
		} elseif ( function_exists( 'zozo_eb_get_next_occurrence' ) ) {
			$next = zozo_eb_get_next_occurrence( $post_id );
			if ( $next ) {
				$time = zozo_eb_format_occurrence_time( $next );
				if ( '' !== $time ) {
					return '<div class="eb-event-time">' . $icon . '<span class="eb-event-time-value">' . esc_html( $time ) . '</span></div>';
				}
			}
			if ( function_exists( 'zozo_eb_is_event_ended' ) && zozo_eb_is_event_ended( $post_id ) ) {
				return '<div class="eb-event-time eb-event-time-ended">' . $icon . '<span class="eb-event-time-value">' . esc_html__( 'Event Ended', 'zeventra' ) . '</span></div>';
			}
		}

		$start = get_post_meta( $post_id, '_zozo_start_time', true );
		$end   = get_post_meta( $post_id, '_zozo_end_time', true );

		if ( empty( $start ) && empty( $end ) ) {
			return '';
		}

		if ( function_exists( 'zozo_eb_format_event_time_range' ) ) {
			$time = zozo_eb_format_event_time_range( $start, $end );
		} elseif ( ! empty( $start ) && ! empty( $end ) ) {
			$time = $start . ' - ' . $end;
		} else {
			$time = ! empty( $start ) ? $start : $end;
		}

		if ( '' === $time ) {
			return '';
		}

		return '<div class="eb-event-time">' . $icon . '<span class="eb-event-time-value">' . esc_html( $time ) . '</span></div>';
	}
}

if ( ! function_exists( 'zozo_eb_get_event_price_html' ) ) {
	/**
	 * Event price markup using the existing booking settings.
	 *
	 * Free booking type => "Free".
	 * Paid booking type => currency symbol + price (via existing currency settings).
	 * Renders nothing when booking is disabled or price unavailable.
	 *
	 * @param int   $post_id  Event ID.
	 * @param array $settings Widget settings. Icon is omitted when the switcher is absent.
	 * @return string
	 */
	function zozo_eb_get_event_price_html( $post_id, $settings = array() ) {

		if ( ! class_exists( 'Zeventra_EB_Booking_Functions' ) ) {
			return '';
		}

		if ( ! Zeventra_EB_Booking_Functions::is_booking_enabled( $post_id ) ) {
			return '';
		}

		$price = Zeventra_EB_Booking_Functions::get_event_ticket_price( $post_id );

		if ( $price <= 0 ) {
			$price_html = esc_html__( 'Free', 'zeventra' );
		} else {
			$price_html = esc_html( zozo_eb_format_event_price( $price, $post_id ) );
		}

		$icon = zozo_eb_get_meta_icon_html( $settings, 'show_event_price_icon', 'event_price_icon', 'fa-solid fa-tag' );

		return '<div class="eb-event-price">' . $icon . '<span class="eb-event-price-value">' . $price_html . '</span></div>';
	}
}

if ( ! function_exists( 'zozo_eb_get_widget_image_url' ) ) {
	/**
	 * Resolve an Elementor Group_Control_Image_Size setting to an image URL,
	 * including real resizing for the "custom" option (via Elementor).
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param array  $settings      Widget settings.
	 * @param string $prefix        Control name prefix (default 'thumbnail').
	 * @return string
	 */
	function zozo_eb_get_widget_image_url( $attachment_id, $settings, $prefix = 'thumbnail' ) {
		$size = isset( $settings[ $prefix . '_size' ] ) ? $settings[ $prefix . '_size' ] : 'full';

		if (
			'custom' === $size
			&& ! empty( $settings[ $prefix . '_custom_dimension' ] )
			&& class_exists( '\Elementor\Group_Control_Image_Size' )
		) {
			$src = \Elementor\Group_Control_Image_Size::get_attachment_image_src( $attachment_id, $prefix, $settings );
			if ( ! empty( $src ) ) {
				return $src;
			}
		}

		if ( 'custom' === $size ) {
			$size = 'full';
		}

		$url = wp_get_attachment_image_url( $attachment_id, $size );

		return $url ? $url : '';
	}
}

if ( ! function_exists( 'zozo_eb_get_widget_image_html' ) ) {
	/**
	 * Image tag for an Elementor Group_Control_Image_Size setting, honoring
	 * the "custom" width/height option. Named sizes keep using
	 * wp_get_attachment_image() (srcset etc.) unchanged.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param array  $settings      Widget settings.
	 * @param string $prefix        Control name prefix (default 'thumbnail').
	 * @param array  $attr          Optional img attributes.
	 * @return string
	 */
	function zozo_eb_get_widget_image_html( $attachment_id, $settings, $prefix = 'thumbnail', $attr = array() ) {
		$size = isset( $settings[ $prefix . '_size' ] ) ? $settings[ $prefix . '_size' ] : 'full';

		if ( 'custom' === $size && ! empty( $settings[ $prefix . '_custom_dimension' ] ) ) {
			$src = zozo_eb_get_widget_image_url( $attachment_id, $settings, $prefix );

			if ( $src ) {
				if ( ! isset( $attr['alt'] ) ) {
					$attr['alt'] = trim( wp_strip_all_tags( get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) );
				}

				$attr_html = '';
				foreach ( $attr as $name => $value ) {
					$attr_html .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
				}

				return '<img src="' . esc_url( $src ) . '"' . $attr_html . ' />';
			}

			$size = 'full';
		}

		if ( 'custom' === $size ) {
			$size = 'full';
		}

		return wp_get_attachment_image( $attachment_id, $size, false, $attr );
	}
}

if ( ! function_exists( 'zozo_eb_get_organizer_thumb_html' ) ) {
	/**
	 * Small circular organizer profile image markup.
	 *
	 * Uses the existing organizer profile image term meta. Returns empty string
	 * when no image is available.
	 *
	 * @param WP_Term $organizer Organizer term.
	 * @return string
	 */
	function zozo_eb_get_organizer_thumb_html( $organizer ) {

		if ( ! is_object( $organizer ) || empty( $organizer->term_id ) ) {
			return '';
		}

		$thumb_id = get_term_meta( $organizer->term_id, 'organizer_thumbnail', true );
		$img_url  = '';

		if ( ! empty( $thumb_id ) ) {
			$img_url = wp_get_attachment_image_url( $thumb_id, 'thumbnail' );
		}

		if ( ! empty( $img_url ) ) {
			return '<img class="organizer-thumb" src="' . esc_url( $img_url ) . '" alt="' . esc_attr( $organizer->name ) . '" style="width:28px;height:28px;border-radius:50%;object-fit:cover;vertical-align:middle;margin-right:6px;display:inline-block;" />';
		}

		// Graceful fallback when organizer image is missing.
		$initial = ! empty( $organizer->name ) ? mb_substr( $organizer->name, 0, 1 ) : '?';

		return '<span class="organizer-thumb organizer-thumb-fallback" aria-hidden="true" style="width:28px;height:28px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;vertical-align:middle;margin-right:6px;background:#e5e7eb;color:#374151;font-size:12px;font-weight:600;line-height:1;">' . esc_html( strtoupper( $initial ) ) . '</span>';
	}
}

if ( ! function_exists( 'zozo_eb_get_location_icon_html' ) ) {
	/**
	 * Location pin icon markup, controlled by the "Show Location Icon" switcher.
	 *
	 * @param array $settings Widget settings.
	 * @return string
	 */
	function zozo_eb_get_location_icon_html( $settings = array() ) {

		$show = isset( $settings['show_location_icon'] ) ? $settings['show_location_icon'] : 'yes';

		if ( 'yes' !== $show ) {
			return '';
		}

		$icon = isset( $settings['location_icon'] ) && is_array( $settings['location_icon'] ) ? $settings['location_icon'] : array();

		if ( ! empty( $icon['value'] ) && class_exists( '\Elementor\Icons_Manager' ) ) {
			ob_start();
			\Elementor\Icons_Manager::render_icon(
				$icon,
				array(
					'aria-hidden' => 'true',
					'class'       => 'location-pin-icon',
				)
			);
			$rendered = ob_get_clean();
			if ( is_string( $rendered ) && '' !== trim( $rendered ) ) {
				return $rendered;
			}
		}

		return '<i class="fa-solid fa-location-dot location-pin-icon"></i>';
	}
}

if ( ! function_exists( 'zozo_eb_is_element_in_meta' ) ) {
	/**
	 * Check whether a meta element is placed inside Top Meta or Bottom Meta
	 * (Left or Right drop areas).
	 *
	 * Used to avoid rendering an element twice (e.g. Title) when it has been
	 * dragged into a meta area.
	 *
	 * @param array  $settings Widget settings.
	 * @param string $element  Element key to look for.
	 * @return bool
	 */
	function zozo_eb_is_element_in_meta( $settings, $element ) {

		if ( ! is_array( $settings ) ) {
			return false;
		}

		foreach ( array( 'top_meta', 'bottom_meta' ) as $meta_key ) {

			if ( empty( $settings[ $meta_key ] ) ) {
				continue;
			}

			$value = $settings[ $meta_key ];

			if ( is_string( $value ) ) {
				$decoded = json_decode( $value, true );
				$value   = ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) ? $decoded : array();
			}

			if ( ! is_array( $value ) ) {
				continue;
			}

			$value = array_change_key_case( $value, CASE_LOWER );

			foreach ( array( 'left', 'right' ) as $side ) {
				if ( ! empty( $value[ $side ] ) && is_array( $value[ $side ] ) ) {
					$keys = array_map( 'strtolower', array_keys( $value[ $side ] ) );
					if ( in_array( strtolower( $element ), $keys, true ) ) {
						return true;
					}
				}
			}
		}

		return false;
	}
}

if ( ! function_exists( 'zozo_eb_get_available_tickets_html' ) ) {
	/**
	 * Available tickets markup, calculated live from existing booking data.
	 *
	 * Available = Event Capacity - existing booking count (via existing helpers).
	 * Never cached. Renders nothing when booking is disabled or capacity is
	 * unlimited/empty.
	 *
	 * @param int   $post_id  Event ID.
	 * @param array $settings Widget settings. Icon is omitted when the switcher is absent.
	 * @return string
	 */
	function zozo_eb_get_available_tickets_html( $post_id, $settings = array() ) {

		if ( ! class_exists( 'Zeventra_EB_Booking_Functions' ) ) {
			return '';
		}

		if ( ! Zeventra_EB_Booking_Functions::is_booking_enabled( $post_id ) ) {
			return '';
		}

		$capacity = Zeventra_EB_Booking_Functions::get_capacity( $post_id );

		if ( empty( $capacity ) ) {
			return '';
		}

		if ( Zeventra_EB_Booking_Functions::is_event_sold_out( $post_id ) ) {
			$text = esc_html__( 'Sold Out', 'zeventra' );
		} else {
			$available = Zeventra_EB_Booking_Functions::get_available_seats( $post_id );
			$text      = sprintf(
				/* translators: %d: number of available tickets. */
				esc_html__( 'Available Tickets: %d', 'zeventra' ),
				absint( $available )
			);
		}

		$icon = zozo_eb_get_meta_icon_html( $settings, 'show_available_tickets_icon', 'available_tickets_icon', 'fa-solid fa-ticket' );

		return '<div class="eb-available-tickets">' . $icon . '<span class="eb-available-tickets-value">' . esc_html( $text ) . '</span></div>';
	}
}

if ( ! function_exists( 'zozo_eb_get_time_format_setting' ) ) {
	/**
	 * Get plugin event time format setting (12 or 24).
	 *
	 * @return string '12' or '24'
	 */
	function zozo_eb_get_time_format_setting() {
		$fmt  = Helper::get_options( 'zozo_event_time_format', '24' );
		return ( '12' === $fmt ) ? '12' : '24';
	}
}

if ( ! function_exists( 'zozo_eb_normalize_event_time_string' ) ) {
	/**
	 * Normalize a stored event time to H:i:s without timezone shifting.
	 *
	 * @param string $time Raw time value from meta.
	 * @return string Empty string when unparseable.
	 */
	function zozo_eb_normalize_event_time_string( $time ) {
		$time = is_string( $time ) ? trim( $time ) : '';
		if ( '' === $time ) {
			return '';
		}

		if ( preg_match( '/^(\d{1,2}):(\d{2})(?::(\d{2}))?\s*(am|pm)?$/i', $time, $m ) ) {
			$hour   = (int) $m[1];
			$minute = (int) $m[2];
			$second = isset( $m[3] ) && '' !== $m[3] ? (int) $m[3] : 0;

			if ( ! empty( $m[4] ) ) {
				$ampm = strtolower( $m[4] );
				if ( 'pm' === $ampm && $hour < 12 ) {
					$hour += 12;
				} elseif ( 'am' === $ampm && 12 === $hour ) {
					$hour = 0;
				}
			}

			if ( $hour > 23 || $minute > 59 || $second > 59 ) {
				return '';
			}

			return sprintf( '%02d:%02d:%02d', $hour, $minute, $second );
		}

		try {
			$dt = new DateTime( $time, wp_timezone() );
			return $dt->format( 'H:i:s' );
		} catch ( Exception $e ) {
			return '';
		}
	}
}

if ( ! function_exists( 'zozo_eb_format_event_time' ) ) {
	/**
	 * Format a stored event time string for display.
	 * Accepts HH:MM (24h), HH:MM:SS, or already-formatted 12h strings.
	 *
	 * Uses the WordPress timezone for parse+display so the clock value is never shifted.
	 *
	 * @param string $time Raw time value from meta.
	 * @return string
	 */
function zozo_eb_format_event_time( $time ) {

    $normalized = zozo_eb_normalize_event_time_string( $time );

    if ( '' === $normalized ) {
        return is_string( $time ) ? trim( $time ) : '';
    }

    try {

        $dt = new DateTime(
            '1970-01-01 ' . $normalized,
            wp_timezone()
        );

    } catch ( Exception $e ) {

        return $time;
    }

    return $dt->format(
        ( '12' === zozo_eb_get_time_format_setting() )
            ? 'g:i A'
            : 'H:i'
    );
}
}

if ( ! function_exists( 'zozo_eb_format_event_time_range' ) ) {
	/**
	 * Format start–end event times for display.
	 *
	 * @param string $start Start time meta.
	 * @param string $end   End time meta.
	 * @return string
	 */
	function zozo_eb_format_event_time_range( $start, $end ) {
		$start_fmt = zozo_eb_format_event_time( $start );
		$end_fmt   = zozo_eb_format_event_time( $end );

		if ( $start_fmt && $end_fmt ) {
			return $start_fmt . ' - ' . $end_fmt;
		}

		return $start_fmt ? $start_fmt : $end_fmt;
	}
}

if ( ! function_exists( 'zozo_eb_get_plain_post_title' ) ) {
	/**
	 * Plain-text post title for JSON, email subjects, PDFs, and HTML escaping.
	 *
	 * Uses the saved post_title (not get_the_title()) so WordPress display
	 * filters that convert & to &#038; are not applied. Decodes entities
	 * once for titles that already contain entities in storage. Callers that
	 * embed the title in HTML must escape separately (e.g. esc_html()).
	 *
	 * Do not use for taxonomy term names — use $term->name with context-aware escaping.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	function zozo_eb_get_plain_post_title( $post_id = 0 ) {
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			$post_id = absint( get_the_ID() );
		}
		if ( ! $post_id ) {
			return '';
		}

		$title = get_post_field( 'post_title', $post_id, 'raw' );
		if ( ! is_string( $title ) || '' === $title ) {
			return '';
		}

		$title = wp_strip_all_tags( $title );

		return html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}

if ( ! function_exists( 'zozo_eb_get_fullcalendar_event_title' ) ) {
	/**
	 * Alias for FullCalendar event title payloads.
	 *
	 * @param int $post_id Event post ID.
	 * @return string
	 */
	function zozo_eb_get_fullcalendar_event_title( $post_id ) {
		return zozo_eb_get_plain_post_title( $post_id );
	}
}

if ( ! function_exists( 'zozo_eb_current_user_can_create_events' ) ) {
	/**
	 * Whether the current user may create zozo_event posts from the frontend calendar.
	 *
	 * Event management is administrator-managed. Frontend create/edit UI requires
	 * `manage_options` so ordinary roles cannot manage events even if custom
	 * event capabilities were granted historically.
	 *
	 * @return bool
	 */
	function zozo_eb_current_user_can_create_events() {
		return is_user_logged_in() && current_user_can( 'manage_options' );
	}
}

if ( ! function_exists( 'zozo_eb_format_fullcalendar_datetime' ) ) {
	/**
	 * Format an occurrence timestamp for FullCalendar as a floating wall-clock datetime.
	 *
	 * Returns Y-m-d\TH:i:s in the WordPress timezone with no UTC offset / Z suffix,
	 * so FullCalendar displays the same clock time saved in the event editor.
	 *
	 * @param int $timestamp Unix timestamp (site-timezone based).
	 * @return string
	 */
	function zozo_eb_format_fullcalendar_datetime( $timestamp ) {
		$timestamp = (int) $timestamp;
		if ( $timestamp <= 0 ) {
			return '';
		}

		try {
			$dt = new DateTime( '@' . $timestamp );
			$dt->setTimezone( wp_timezone() );
			return $dt->format( 'Y-m-d\TH:i:s' );
		} catch ( Exception $e ) {
			return wp_date( 'Y-m-d\TH:i:s', $timestamp );
		}
	}
}

if ( ! function_exists( 'zozo_eb_get_fullcalendar_time_format' ) ) {
	/**
	 * FullCalendar eventTimeFormat object for JS localization.
	 *
	 * @return array
	 */
	function zozo_eb_get_fullcalendar_time_format() {
		if ( '12' === zozo_eb_get_time_format_setting() ) {
			return array(
				'hour'     => 'numeric',
				'minute'   => '2-digit',
				'meridiem' => 'short',
				'hour12'   => true,
			);
		}

		return array(
			'hour'     => '2-digit',
			'minute'   => '2-digit',
			'hour12'   => false,
			'meridiem' => false,
		);
	}
}

if ( ! function_exists( 'zozo_eb_get_full_calendar_page_url' ) ) {
	/**
	 * Resolve configured Full Calendar page URL, or empty when not found.
	 *
	 * @return string
	 */
	function zozo_eb_get_full_calendar_page_url() {

		if ( class_exists( 'Zeventra_EB_Booking_Pages' ) ) {
			$page_id = (int) Zeventra_EB_Booking_Pages::get_page_id( Zeventra_EB_Booking_Pages::SHORTCODE_FULL_CALENDAR );
			if ( $page_id ) {
				$permalink = get_permalink( $page_id );
				return $permalink ? (string) $permalink : '';
			}
			return '';
		}

		$opts    = get_option( 'zozo_eventcalendar', array() );
		$page_id = isset( $opts['zozo_full_calendar_page'] ) ? absint( $opts['zozo_full_calendar_page'] ) : 0;

		if ( ! $page_id || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}

		$page = get_post( $page_id );

		if (
			! $page ||
			(
				! has_shortcode( $page->post_content, 'event_builder_full_calendar' ) &&
				! has_shortcode( $page->post_content, 'event_builder_full_calendar2' )
			)
		) {
			return '';
		}

		return get_permalink( $page_id );
	}
}

if ( ! function_exists( 'zozo_eb_get_default_currency_symbol' ) ) {
	/**
	 * Resolve the plugin/global currency symbol for UI display.
	 *
	 * @return string
	 */
	function zozo_eb_get_default_currency_symbol() {
		$opts = get_option( 'zozo_eventcalendar', array() );
		$code = ! empty( $opts['dashboard_currency'] ) ? $opts['dashboard_currency'] : 'USD';

		if ( class_exists( 'Zeventra_EB_Booking_Functions' ) && method_exists( 'Zeventra_EB_Booking_Functions', 'get_currency_symbol' ) ) {
			return Zeventra_EB_Booking_Functions::get_currency_symbol( $code );
		}

		$symbols = array(
			'USD' => '$',
			'EUR' => '€',
			'GBP' => '£',
			'INR' => '₹',
			'AUD' => 'A$',
			'CAD' => 'C$',
		);

		return isset( $symbols[ $code ] ) ? $symbols[ $code ] : '$';
	}
}

if ( ! function_exists( 'zozo_eb_get_event_currency_code' ) ) {
	/**
	 * Resolve currency code for a specific event.
	 *
	 * Uses the event's configured currency when set; otherwise falls back to the
	 * plugin dashboard currency for backward compatibility.
	 *
	 * @param int $post_id Event ID.
	 * @return string
	 */
	function zozo_eb_get_event_currency_code( $post_id ) {
		$post_id = absint( $post_id );

		if ( ! $post_id ) {
			return 'USD';
		}

		$currency = get_post_meta( $post_id, '_zozo_currency', true );

		if ( is_string( $currency ) && '' !== $currency ) {
			return $currency;
		}

		$opts = get_option( 'zozo_eventcalendar', array() );

		return ! empty( $opts['dashboard_currency'] ) ? $opts['dashboard_currency'] : 'USD';
	}
}

if ( ! function_exists( 'zozo_eb_get_event_currency_symbol' ) ) {
	/**
	 * Currency symbol for a specific event.
	 *
	 * @param int $post_id Event ID.
	 * @return string
	 */
	function zozo_eb_get_event_currency_symbol( $post_id ) {
		$code = zozo_eb_get_event_currency_code( $post_id );

		if ( class_exists( 'Zeventra_EB_Booking_Functions' ) && method_exists( 'Zeventra_EB_Booking_Functions', 'get_currency_symbol' ) ) {
			return Zeventra_EB_Booking_Functions::get_currency_symbol( $code );
		}

		if ( class_exists( 'Zeventra_EB_Currency' ) && method_exists( 'Zeventra_EB_Currency', 'get_currency_symbol' ) ) {
			return Zeventra_EB_Currency::get_currency_symbol( $code );
		}

		return zozo_eb_get_default_currency_symbol();
	}
}

if ( ! function_exists( 'zozo_eb_format_event_price' ) ) {
	/**
	 * Format a price amount using the event's configured currency.
	 *
	 * @param float $amount  Amount.
	 * @param int   $post_id Event ID.
	 * @return string
	 */
	function zozo_eb_format_event_price( $amount, $post_id ) {
		return zozo_eb_get_event_currency_symbol( $post_id ) . number_format_i18n( (float) $amount, 2 );
	}
}

if ( ! function_exists( 'zozo_eb_parse_price_to_float' ) ) {
	/**
	 * Strip currency symbols and format noise, returning a numeric float.
	 * Supports $, €, £, ₹, A$, C$, and any other non-numeric prefix/suffix.
	 *
	 * @param mixed $value Raw stored price.
	 * @return float
	 */
	function zozo_eb_parse_price_to_float( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (float) $value;
		}

		$value = trim( wp_strip_all_tags( (string) $value ) );

		if ( '' === $value || 'free' === strtolower( $value ) ) {
			return 0.0;
		}

		if ( is_numeric( $value ) ) {
			return (float) $value;
		}

		// Keep digits, dots, and commas only.
		$clean = preg_replace( '/[^0-9.,]/', '', $value );
		$clean = is_string( $clean ) ? $clean : '';

		if ( '' === $clean ) {
			return 0.0;
		}

		$has_dot   = false !== strpos( $clean, '.' );
		$has_comma = false !== strpos( $clean, ',' );

		if ( $has_dot && $has_comma ) {
			if ( strrpos( $clean, ',' ) > strrpos( $clean, '.' ) ) {
				$clean = str_replace( '.', '', $clean );
				$clean = str_replace( ',', '.', $clean );
			} else {
				$clean = str_replace( ',', '', $clean );
			}
		} elseif ( $has_comma ) {
			$parts = explode( ',', $clean );
			if ( 2 === count( $parts ) && strlen( $parts[1] ) <= 2 ) {
				$clean = $parts[0] . '.' . $parts[1];
			} else {
				$clean = str_replace( ',', '', $clean );
			}
		}

		$clean = preg_replace( '/[^0-9.]/', '', $clean );
		$clean = is_string( $clean ) ? $clean : '';

		if ( '' === $clean || '.' === $clean ) {
			return 0.0;
		}

		// Collapse multiple decimal points: keep first.
		if ( substr_count( $clean, '.' ) > 1 ) {
			$parts = explode( '.', $clean );
			$dec   = array_pop( $parts );
			$clean = implode( '', $parts ) . '.' . $dec;
		}

		return (float) $clean;
	}
}

if ( ! function_exists( 'zozo_eb_get_event_numeric_price' ) ) {
	/**
	 * Resolve an event's numeric ticket price.
	 *
	 * Booking Ticket Price is the only price source.
	 *
	 * @param int $post_id Event ID.
	 * @return float|null Null when no price meta exists.
	 */
	function zozo_eb_get_event_numeric_price( $post_id ) {
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return null;
		}

		$ticket = get_post_meta( $post_id, '_zozo_ticket_price', true );

		if ( '' !== $ticket && false !== $ticket && null !== $ticket ) {
			return zozo_eb_parse_price_to_float( $ticket );
		}

		return null;
	}
}

if ( ! function_exists( 'zozo_eb_get_event_ids_by_price_filter' ) ) {
	/**
	 * Return event IDs matching a free or min/max price filter.
	 * Compares numeric ticket prices (no stored-value migration).
	 *
	 * @param float|null $min_price Minimum price.
	 * @param float|null $max_price Maximum price.
	 * @param bool       $free_only Only free (numeric 0) events.
	 * @return int[]
	 */
	function zozo_eb_get_event_ids_by_price_filter( $min_price = null, $max_price = null, $free_only = false ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Controlled archive filter lookup.
		$rows = $wpdb->get_results(
			"SELECT pm.post_id, pm.meta_key, pm.meta_value
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE p.post_type = 'zozo_event'
			AND p.post_status = 'publish'
			AND pm.meta_key = '_zozo_ticket_price'"
		);

		$by_post = array();

		if ( ! empty( $rows ) ) {
			foreach ( $rows as $row ) {
				$pid = (int) $row->post_id;
				if ( ! isset( $by_post[ $pid ] ) ) {
					$by_post[ $pid ] = array();
				}
				$by_post[ $pid ][ $row->meta_key ] = $row->meta_value;
			}
		}

		$min = null !== $min_price ? (float) $min_price : 0.0;
		$max = null !== $max_price ? (float) $max_price : 999999.0;
		$ids = array();

		foreach ( $by_post as $post_id => $metas ) {
			$price = null;

			if ( isset( $metas['_zozo_ticket_price'] ) && '' !== $metas['_zozo_ticket_price'] ) {
				$price = zozo_eb_parse_price_to_float( $metas['_zozo_ticket_price'] );
			}

			if ( null === $price ) {
				continue;
			}

			if ( $free_only ) {
				if ( 0.0 === (float) $price ) {
					$ids[] = (int) $post_id;
				}
				continue;
			}

			if ( $price >= $min && $price <= $max ) {
				$ids[] = (int) $post_id;
			}
		}

		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}
}

if ( ! function_exists( 'zozo_eb_apply_price_filter_to_query_args' ) ) {
	/**
	 * Apply free/price range constraints onto WP_Query args via post__in.
	 *
	 * @param array      $args       Query args.
	 * @param bool       $free_event Free filter active.
	 * @param bool       $filter_price Price range active.
	 * @param float|null $min_price Min.
	 * @param float|null $max_price Max.
	 * @return array
	 */
	function zozo_eb_apply_price_filter_to_query_args( $args, $free_event, $filter_price, $min_price = null, $max_price = null ) {
		if ( ! $free_event && ! $filter_price ) {
			return $args;
		}

		$price_ids = zozo_eb_get_event_ids_by_price_filter(
			$min_price,
			$max_price,
			(bool) $free_event
		);

		if ( empty( $price_ids ) ) {
			$args['post__in'] = array( 0 );
			return $args;
		}

		if ( ! empty( $args['post__in'] ) && is_array( $args['post__in'] ) ) {
			$intersect = array_values( array_intersect( array_map( 'absint', $args['post__in'] ), $price_ids ) );
			$args['post__in'] = ! empty( $intersect ) ? $intersect : array( 0 );
		} else {
			$args['post__in'] = $price_ids;
		}

		return $args;
	}
}

if ( ! function_exists( 'zozo_eb_get_location_thumbnail_id' ) ) {
	/**
	 * Location term thumbnail attachment ID (canonical: location_thumbnail).
	 *
	 * Falls back to legacy thumbnail_id if present so older term meta still works.
	 *
	 * @param int $term_id Location term ID.
	 * @return int Attachment ID or 0.
	 */
	function zozo_eb_get_location_thumbnail_id( $term_id ) {
		$term_id = absint( $term_id );
		if ( ! $term_id ) {
			return 0;
		}

		$canonical = absint( get_term_meta( $term_id, 'location_thumbnail', true ) );
		if ( $canonical > 0 ) {
			return $canonical;
		}

		// Legacy key used by an older sidebar read path (never written by current admin UI).
		return absint( get_term_meta( $term_id, 'thumbnail_id', true ) );
	}
}

if ( ! function_exists( 'zozo_eb_get_valid_map_coordinates' ) ) {
	/**
	 * Parse and validate map latitude/longitude.
	 *
	 * @param mixed $lat Latitude.
	 * @param mixed $lng Longitude.
	 * @return array{lat:float,lng:float}|null Valid pair or null.
	 */
	function zozo_eb_get_valid_map_coordinates( $lat, $lng ) {
		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
			return null;
		}

		$lat_f = (float) $lat;
		$lng_f = (float) $lng;

		if ( $lat_f < -90 || $lat_f > 90 || $lng_f < -180 || $lng_f > 180 ) {
			return null;
		}

		return array(
			'lat' => $lat_f,
			'lng' => $lng_f,
		);
	}
}

if ( ! function_exists( 'zozo_eb_is_valid_latitude' ) ) {
	/**
	 * Whether a single latitude value is valid.
	 *
	 * @param mixed $lat Latitude.
	 * @return bool
	 */
	function zozo_eb_is_valid_latitude( $lat ) {
		if ( ! is_numeric( $lat ) ) {
			return false;
		}
		$lat_f = (float) $lat;
		return ( $lat_f >= -90 && $lat_f <= 90 );
	}
}

if ( ! function_exists( 'zozo_eb_is_valid_longitude' ) ) {
	/**
	 * Whether a single longitude value is valid.
	 *
	 * @param mixed $lng Longitude.
	 * @return bool
	 */
	function zozo_eb_is_valid_longitude( $lng ) {
		if ( ! is_numeric( $lng ) ) {
			return false;
		}
		$lng_f = (float) $lng;
		return ( $lng_f >= -180 && $lng_f <= 180 );
	}
}

if ( ! function_exists( 'zozo_eb_get_event_location_label' ) ) {
	/**
	 * Display label for an event location.
	 *
	 * Prefers the first `zozo_location` term name. Falls back to free-text
	 * `_zozo_location` (frontend create path) without creating taxonomy terms.
	 *
	 * @param int $post_id Event ID.
	 * @return string Escaped-ready plain text (not escaped here).
	 */
	function zozo_eb_get_event_location_label( $post_id ) {
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return '';
		}

		$terms = get_the_terms( $post_id, 'zozo_location' );
		if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
			return (string) $terms[0]->name;
		}

		$text = get_post_meta( $post_id, '_zozo_location', true );
		return is_string( $text ) ? trim( $text ) : '';
	}
}

if ( ! function_exists( 'zozo_eb_get_safe_term_url' ) ) {
	/**
	 * Term archive URL or empty string when get_term_link fails.
	 *
	 * @param WP_Term|int|string $term Term object or ID/slug.
	 * @param string             $taxonomy Optional taxonomy when $term is ID/slug.
	 * @return string
	 */
	function zozo_eb_get_safe_term_url( $term, $taxonomy = '' ) {
		$link = '' !== $taxonomy
			? get_term_link( $term, $taxonomy )
			: get_term_link( $term );

		if ( is_wp_error( $link ) || ! is_string( $link ) || '' === $link ) {
			return '';
		}

		return $link;
	}
}
