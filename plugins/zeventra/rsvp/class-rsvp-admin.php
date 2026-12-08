<?php
/**
 * RSVP admin metabox on events and read-only RSVP detail view.
 *
 * @package Zeventra
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_RSVP_Admin' ) ) {

	/**
	 * Admin UI for RSVP summaries (separate from booking attendees).
	 */
	class Zeventra_EB_RSVP_Admin {

		/**
		 * Event meta: RSVP form enabled for this event.
		 */
		const META_ENABLE = '_zozo_enable_rsvp';

		/**
		 * Constructor.
		 */
		public function __construct() {
			add_action( 'add_meta_boxes', array( $this, 'register_metaboxes' ) );
			add_action( 'add_meta_boxes', array( $this, 'register_rsvp_detail_metabox' ) );
			add_action( 'save_post_zozo_event', array( $this, 'save_event_rsvp_settings' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		}

		/**
		 * Whether RSVP is explicitly enabled for an event (layout element requires this).
		 *
		 * @param int $event_id Event ID.
		 * @return bool
		 */
		public static function is_rsvp_enabled( $event_id ) {
			$event_id = absint( $event_id );
			if ( ! $event_id || 'zozo_event' !== get_post_type( $event_id ) ) {
				return false;
			}
			return '1' === (string) get_post_meta( $event_id, self::META_ENABLE, true );
		}

		/**
		 * Whether public RSVP is unavailable for an event.
		 *
		 * True when meta is missing, empty, or not `'1'`. Only an explicit
		 * Enable RSVP Form save (`_zozo_enable_rsvp` = 1) allows the form.
		 *
		 * @param int $event_id Event ID.
		 * @return bool
		 */
		public static function is_rsvp_explicitly_disabled( $event_id ) {
			return ! self::is_rsvp_enabled( $event_id );
		}

		/**
		 * Enqueue RSVP options editor assets on event screens.
		 *
		 * @param string $hook Hook.
		 * @return void
		 */
		public function enqueue_admin_assets( $hook ) {
			if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
				return;
			}
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || 'zozo_event' !== $screen->post_type ) {
				return;
			}

			wp_enqueue_script( 'jquery-ui-sortable' );
			wp_enqueue_style(
				'zeventra-rsvp-admin',
				ZEVENTRA_PLUGIN_URL . 'rsvp/assets/rsvp-admin.css',
				array(),
				defined( 'ZEVENTRA_VERSION' ) ? ZEVENTRA_VERSION : '1.0.0'
			);
			wp_enqueue_script(
				'zeventra-rsvp-admin',
				ZEVENTRA_PLUGIN_URL . 'rsvp/assets/rsvp-admin.js',
				array( 'jquery', 'jquery-ui-sortable' ),
				defined( 'ZEVENTRA_VERSION' ) ? ZEVENTRA_VERSION : '1.0.0',
				true
			);
			wp_localize_script(
				'zeventra-rsvp-admin',
				'zeventraRsvpAdmin',
				array(
					'minOptions' => Zeventra_EB_RSVP_CPT::MIN_OPTIONS,
					'maxOptions' => Zeventra_EB_RSVP_CPT::MAX_OPTIONS,
					'i18n'       => array(
						'labelPlaceholder' => __( 'Response label', 'zeventra' ),
						'remove'           => __( 'Remove', 'zeventra' ),
						'removeConfirm'    => __( 'This option may already have responses. Removing it hides it from the form but keeps historical RSVP records. Continue?', 'zeventra' ),
						'minOptions'       => __( 'At least two response options are required.', 'zeventra' ),
						'duplicateLabel'   => __( 'Each response label must be unique.', 'zeventra' ),
						'emptyLabel'       => __( 'Response labels cannot be empty.', 'zeventra' ),
					),
				)
			);
		}

		/**
		 * Render RSVP settings fields for the Booking → RSVP subtab.
		 *
		 * @param WP_Post $post Event post.
		 * @return void
		 */
		public static function render_event_settings_fields( $post ) {
			if ( ! $post || empty( $post->ID ) ) {
				return;
			}

			$event_id = absint( $post->ID );
			$enabled  = self::is_rsvp_enabled( $event_id );
			$options  = Zeventra_EB_RSVP_CPT::get_event_options( $event_id );
			$archive  = Zeventra_EB_RSVP_CPT::get_options_archive( $event_id );
			$counts   = Zeventra_EB_RSVP_CPT::get_counts( $event_id );

			wp_nonce_field( 'zozo_event_rsvp_nonce', 'zozo_event_rsvp_nonce' );
			?>
			<div
				id="zozo-event-rsvp-settings"
				class="zozo-event-rsvp-settings zozo-event-booking-panel"
				data-rsvp-enabled="<?php echo $enabled ? '1' : '0'; ?>"
			>
				<input type="hidden" name="zozo_rsvp_options_present" value="1" />
				<input type="hidden" name="zozo_rsvp_options_json" id="zozo_rsvp_options_json" value="" />
				<div class="eventbuilder-control zozo-booking-field zozo-rsvp-master-toggle">
					<div class="checkbox_switch">
						<label class="customize-control-title" for="zozo_enable_rsvp">
							<?php esc_html_e( 'Enable RSVP Form', 'zeventra' ); ?>
						</label>
						<span class="description customize-control-description">
							<?php esc_html_e( 'Allow visitors to submit an RSVP for this event. RSVP is not a ticket purchase and does not reserve seats or start payment.', 'zeventra' ); ?>
						</span>
						<div class="eventbuilder-switch">
							<?php // Hidden 0 ensures OFF is posted when the checkbox is unchecked. ?>
							<input type="hidden" name="zozo_enable_rsvp" value="0" />
							<input
								type="checkbox"
								class="onoffswitch-checkbox"
								id="zozo_enable_rsvp"
								name="zozo_enable_rsvp"
								value="1"
								<?php checked( $enabled ); ?>
							/>
							<span class="slider round"></span>
						</div>
					</div>
				</div>

				<p class="zeventra-rsvp-disabled-note description" <?php echo $enabled ? 'hidden' : ''; ?>>
					<?php esc_html_e( 'RSVP is disabled for this event. Turn on Enable RSVP Form to configure display and response options. Existing responses and settings are preserved.', 'zeventra' ); ?>
				</p>

				<div class="zeventra-rsvp-settings-details" <?php echo $enabled ? '' : 'hidden'; ?>>

				<div class="eventbuilder-control zozo-booking-field">
					<label class="customize-control-title"><?php esc_html_e( 'RSVP Form Display', 'zeventra' ); ?></label>
					<span class="description customize-control-description">
						<?php esc_html_e( 'Placement is controlled by Layout & Display → Page sections. Add or move the “RSVP Form” element there. This toggle only enables or disables RSVP; it does not inject an extra form if the layout element is missing.', 'zeventra' ); ?>
					</span>
				</div>

				<div class="eventbuilder-control zozo-booking-field zeventra-rsvp-options-field">
					<label class="customize-control-title" id="zozo-rsvp-options-label">
						<?php esc_html_e( 'RSVP Response Options', 'zeventra' ); ?>
					</label>
					<span class="description customize-control-description">
						<?php esc_html_e( 'Add, rename, reorder, or remove options. Renaming keeps the same option identity so existing responses stay linked. Removing an option hides it from the form but does not delete historical responses.', 'zeventra' ); ?>
					</span>

					<ul
						id="zozo-rsvp-options-list"
						class="zeventra-rsvp-options-list"
						aria-labelledby="zozo-rsvp-options-label"
						data-min="<?php echo esc_attr( (string) Zeventra_EB_RSVP_CPT::MIN_OPTIONS ); ?>"
						data-max="<?php echo esc_attr( (string) Zeventra_EB_RSVP_CPT::MAX_OPTIONS ); ?>"
					>
						<?php foreach ( $options as $index => $opt ) : ?>
							<?php
							$opt_id    = $opt['id'];
							$opt_count = isset( $counts['by_id'][ $opt_id ] ) ? (int) $counts['by_id'][ $opt_id ] : 0;
							?>
							<li class="zeventra-rsvp-option-row" data-option-id="<?php echo esc_attr( $opt_id ); ?>">
								<span class="zeventra-rsvp-option-handle" aria-hidden="true">⋮⋮</span>
								<input type="hidden" name="zozo_rsvp_options[<?php echo esc_attr( (string) $index ); ?>][id]" value="<?php echo esc_attr( $opt_id ); ?>" class="zeventra-rsvp-option-id" />
								<label class="screen-reader-text" for="zozo-rsvp-option-label-<?php echo esc_attr( (string) $index ); ?>">
									<?php esc_html_e( 'Response label', 'zeventra' ); ?>
								</label>
								<input
									type="text"
									id="zozo-rsvp-option-label-<?php echo esc_attr( (string) $index ); ?>"
									name="zozo_rsvp_options[<?php echo esc_attr( (string) $index ); ?>][label]"
									value="<?php echo esc_attr( $opt['label'] ); ?>"
									class="zeventra-rsvp-option-label regular-text"
									maxlength="80"
									placeholder="Enter something like Yes or No or Interested etc."
								/>
								<span class="zeventra-rsvp-option-count" title="<?php esc_attr_e( 'Existing responses using this option', 'zeventra' ); ?>">
									<?php
									echo esc_html(
										sprintf(
											/* translators: %d: response count */
											_n( '%d response', '%d responses', $opt_count, 'zeventra' ),
											$opt_count
										)
									);
									?>
								</span>
								<button type="button" class="button-link-delete zeventra-rsvp-option-remove" data-has-responses="<?php echo $opt_count > 0 ? '1' : '0'; ?>">
									<i class="dashicons dashicons-trash"></i>
								</button>
							</li>
						<?php endforeach; ?>
					</ul>

					<p class="zeventra-rsvp-options-actions">
						<button type="button" class="button zeventra-rsvp-option-add">
							<?php esc_html_e( 'Add response option', 'zeventra' ); ?>
						</button>
					</p>
					<p class="zeventra-rsvp-options-error" role="alert" hidden></p>

					<?php if ( ! empty( $archive ) ) : ?>
						<details class="zeventra-rsvp-archive">
							<summary><?php esc_html_e( 'Removed options (historical)', 'zeventra' ); ?></summary>
							<ul>
								<?php foreach ( $archive as $aid => $alabel ) : ?>
									<?php
									$acount = isset( $counts['by_id'][ $aid ] ) ? (int) $counts['by_id'][ $aid ] : 0;
									?>
									<li>
										<?php echo esc_html( $alabel ); ?>
										<code><?php echo esc_html( $aid ); ?></code>
										<?php if ( $acount > 0 ) : ?>
											— <?php echo esc_html( (string) $acount ); ?>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ul>
						</details>
					<?php endif; ?>
				</div>

				<div class="eventbuilder-control zozo-booking-field">
					<label class="customize-control-title"><?php esc_html_e( 'When RSVP Is Disabled', 'zeventra' ); ?></label>
					<span class="description customize-control-description">
						<?php esc_html_e( 'The public form is hidden. Existing RSVP records stay in the admin and are not deleted. Re-enable this setting to show the form again without recreating responses.', 'zeventra' ); ?>
					</span>
				</div>

				</div><!-- .zeventra-rsvp-settings-details -->
			</div>
			<?php
		}

		/**
		 * Persist event-level RSVP enablement and response options.
		 *
		 * @param int $post_id Event post ID.
		 * @return void
		 */
		public function save_event_rsvp_settings( $post_id ) {
			if (
				! isset( $_POST['zozo_event_rsvp_nonce'] ) ||
				! wp_verify_nonce(
					sanitize_text_field( wp_unslash( $_POST['zozo_event_rsvp_nonce'] ) ),
					'zozo_event_rsvp_nonce'
				)
			) {
				return;
			}

			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}

			if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
				return;
			}

			if ( 'zozo_event' !== get_post_type( $post_id ) ) {
				return;
			}

			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}

			// Hidden input posts "0"; checked checkbox posts "1" (last value wins in PHP).
			$posted_raw = isset( $_POST['zozo_enable_rsvp'] )
				? sanitize_text_field( wp_unslash( $_POST['zozo_enable_rsvp'] ) )
				: '0';
			$posted_on  = ( '1' === $posted_raw );

			update_post_meta( $post_id, self::META_ENABLE, $posted_on ? '1' : '0' );

			/*
			 * Only persist response options while RSVP is enabled.
			 * When disabled, leave `_zozo_rsvp_options` / archive unchanged so
			 * hidden UI fields cannot clear saved configuration.
			 */
			if ( ! $posted_on ) {
				return;
			}

			if (
				! isset( $_POST['zozo_rsvp_options_present'] ) &&
				! isset( $_POST['zozo_rsvp_options_json'] ) &&
				! isset( $_POST['zozo_rsvp_options'] )
			) {
				return;
			}

			$raw = null;

			if ( isset( $_POST['zozo_rsvp_options_json'] ) && is_string( $_POST['zozo_rsvp_options_json'] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded then sanitized via sanitize_options_input.
				$json = trim( (string) wp_unslash( $_POST['zozo_rsvp_options_json'] ) );
				if ( '' !== $json ) {
					$decoded = json_decode( $json, true );
					if ( is_array( $decoded ) ) {
						$raw = $decoded;
					}
				}
			}

			if ( null === $raw && isset( $_POST['zozo_rsvp_options'] ) && is_array( $_POST['zozo_rsvp_options'] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in sanitize_options_input.
				$raw = wp_unslash( $_POST['zozo_rsvp_options'] );
			}

			if ( null === $raw ) {
				return;
			}

			$sanitized = Zeventra_EB_RSVP_CPT::sanitize_options_input( $raw );
			if ( $sanitized['ok'] ) {
				Zeventra_EB_RSVP_CPT::save_event_options( $post_id, $sanitized['options'] );
			}
			// Invalid options: leave previous configuration untouched.
		}

		/**
		 * Whether the current user may view RSVP admin data.
		 *
		 * @param int $event_id Optional event for edit_post check.
		 * @return bool
		 */
		private function user_can_view( $event_id = 0 ) {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'edit_events' ) ) {
				return true;
			}
			if ( $event_id && current_user_can( 'edit_post', $event_id ) ) {
				return true;
			}
			return false;
		}

		/**
		 * Event RSVP results in the main editor (near Event Attendees).
		 *
		 * @return void
		 */
		public function register_metaboxes() {
			add_meta_box(
				'zozo_event_rsvp_summary',
				__( 'RSVP Responses', 'zeventra' ),
				array( $this, 'render_event_metabox' ),
				'zozo_event',
				'normal',
				'default'
			);
		}

		/**
		 * Detail metabox on individual RSVP posts.
		 *
		 * @return void
		 */
		public function register_rsvp_detail_metabox() {
			add_meta_box(
				'zozo_rsvp_details',
				__( 'RSVP Details', 'zeventra' ),
				array( $this, 'render_rsvp_detail' ),
				Zeventra_EB_RSVP_CPT::POST_TYPE,
				'normal',
				'high'
			);
		}

		/**
		 * Event results: counts + searchable paginated table (main column).
		 *
		 * @param WP_Post $post Event post.
		 * @return void
		 */
		public function render_event_metabox( $post ) {
			$event_id = absint( $post->ID );
			if ( ! $this->user_can_view( $event_id ) ) {
				echo '<p>' . esc_html__( 'You do not have permission to view RSVPs.', 'zeventra' ) . '</p>';
				return;
			}

			if ( ! self::is_rsvp_enabled( $event_id ) ) {
				$list_url = add_query_arg(
					array(
						'post_type'       => Zeventra_EB_RSVP_CPT::POST_TYPE,
						'zozo_rsvp_event' => $event_id,
					),
					admin_url( 'edit.php' )
				);
				?>
				<div class="zeventra-rsvp-results zeventra-rsvp-results--disabled">
					<p class="zeventra-rsvp-admin-note">
						<?php esc_html_e( 'RSVP is disabled for this event. Existing responses are preserved and will be available again when RSVP is enabled.', 'zeventra' ); ?>
					</p>
					<p>
						<a class="button" href="<?php echo esc_url( $list_url ); ?>"><?php esc_html_e( 'View all RSVPs', 'zeventra' ); ?></a>
					</p>
				</div>
				<?php
				return;
			}

			$page = isset( $_GET['zozo_rsvp_page'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				? max( 1, absint( wp_unslash( $_GET['zozo_rsvp_page'] ) ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				: 1;
			$search = isset( $_GET['zozo_rsvp_s'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				? sanitize_text_field( wp_unslash( $_GET['zozo_rsvp_s'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				: '';

			$counts   = Zeventra_EB_RSVP_CPT::get_counts( $event_id );
			$active   = Zeventra_EB_RSVP_CPT::get_event_option_labels( $event_id );
			$archive  = Zeventra_EB_RSVP_CPT::get_options_archive( $event_id );
			$result   = Zeventra_EB_RSVP_CPT::query_for_event(
				$event_id,
				array(
					'page'     => $page,
					'per_page' => 20,
					'search'   => $search,
				)
			);
			$list_url = add_query_arg(
				array(
					'post_type'       => Zeventra_EB_RSVP_CPT::POST_TYPE,
					'zozo_rsvp_event' => $event_id,
				),
				admin_url( 'edit.php' )
			);
			$base_url = get_edit_post_link( $event_id, 'raw' );
			if ( ! $base_url ) {
				$base_url = admin_url( 'post.php?post=' . $event_id . '&action=edit' );
			}

			?>
			<div class="zeventra-rsvp-results zeventra-rsvp-results--main">
				<p class="zeventra-rsvp-admin-note">
					<?php esc_html_e( 'RSVP responses are separate from ticket sales, bookings, and capacity.', 'zeventra' ); ?>
				</p>

				<ul class="zeventra-rsvp-admin-counts">
					<?php foreach ( $active as $oid => $olabel ) : ?>
						<li>
							<strong><?php echo esc_html( $olabel ); ?>:</strong>
							<?php echo esc_html( (string) ( $counts['by_id'][ $oid ] ?? 0 ) ); ?>
						</li>
					<?php endforeach; ?>
					<?php foreach ( $archive as $oid => $olabel ) : ?>
						<?php
						$ocount = (int) ( $counts['by_id'][ $oid ] ?? 0 );
						if ( $ocount < 1 ) {
							continue;
						}
						?>
						<li class="zeventra-rsvp-count--historical">
							<strong><?php echo esc_html( $olabel ); ?>:</strong>
							<?php echo esc_html( (string) $ocount ); ?>
							<span class="description">(<?php esc_html_e( 'removed option', 'zeventra' ); ?>)</span>
						</li>
					<?php endforeach; ?>
					<li>
						<strong><?php esc_html_e( 'Total', 'zeventra' ); ?>:</strong>
						<?php echo esc_html( (string) $counts['total'] ); ?>
					</li>
				</ul>

				<?php
				/*
				 * Do not nest a <form> inside #post — HTML parsers close the outer
				 * event editor form early, which can drop later fields from Update.
				 */
				$search_url = add_query_arg(
					array(
						'post'   => $event_id,
						'action' => 'edit',
					),
					admin_url( 'post.php' )
				);
				?>
				<div class="zeventra-rsvp-search" data-base-url="<?php echo esc_url( $search_url ); ?>">
					<label class="screen-reader-text" for="zozo-rsvp-s"><?php esc_html_e( 'Search RSVPs', 'zeventra' ); ?></label>
					<input type="search" id="zozo-rsvp-s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search by name, email, or response…', 'zeventra' ); ?>" />
					<button type="button" class="button zeventra-rsvp-search-go"><?php esc_html_e( 'Search', 'zeventra' ); ?></button>
					<?php if ( '' !== $search ) : ?>
						<a class="button button-link" href="<?php echo esc_url( $base_url ); ?>#zozo_event_rsvp_summary"><?php esc_html_e( 'Clear', 'zeventra' ); ?></a>
					<?php endif; ?>
				</div>

				<p>
					<a class="button" href="<?php echo esc_url( $list_url ); ?>"><?php esc_html_e( 'View all RSVPs', 'zeventra' ); ?></a>
				</p>

				<?php if ( empty( $result['items'] ) ) : ?>
					<p class="zeventra-rsvp-empty">
						<?php
						echo esc_html(
							'' !== $search
								? __( 'No RSVPs match your search.', 'zeventra' )
								: __( 'No RSVPs yet.', 'zeventra' )
						);
						?>
					</p>
				<?php else : ?>
					<table class="widefat striped zeventra-rsvp-admin-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Name', 'zeventra' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Email', 'zeventra' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Response', 'zeventra' ); ?></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $result['items'] as $rsvp ) : ?>
							<?php
							$rid      = (int) $rsvp->ID;
							$name     = (string) get_post_meta( $rid, Zeventra_EB_RSVP_CPT::META_NAME, true );
							$email    = (string) get_post_meta( $rid, Zeventra_EB_RSVP_CPT::META_EMAIL, true );
							$response = (string) get_post_meta( $rid, Zeventra_EB_RSVP_CPT::META_RESPONSE, true );
							$label    = Zeventra_EB_RSVP_CPT::resolve_response_label( $response, $event_id, $rid );
							$edit     = get_edit_post_link( $rid );
							?>
							<tr>
								<td>
									<?php if ( $edit ) : ?>
										<a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( $name ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $name ); ?>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $email ); ?></td>
								<td><?php echo esc_html( $label ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>

					<?php if ( $result['pages'] > 1 ) : ?>
						<div class="tablenav zeventra-rsvp-pagination">
							<div class="tablenav-pages">
								<span class="displaying-num">
									<?php
									echo esc_html(
										sprintf(
											/* translators: %d: total RSVPs */
											_n( '%d item', '%d items', $result['total'], 'zeventra' ),
											$result['total']
										)
									);
									?>
								</span>
								<?php
								for ( $p = 1; $p <= $result['pages']; $p++ ) {
									$url = add_query_arg(
										array(
											'post'           => $event_id,
											'action'         => 'edit',
											'zozo_rsvp_page' => $p,
											'zozo_rsvp_s'    => $search,
										),
										admin_url( 'post.php' )
									);
									$url .= '#zozo_event_rsvp_summary';
									if ( $p === $result['page'] ) {
										echo '<span class="tablenav-pages-navspan button disabled" aria-current="page">' . esc_html( (string) $p ) . '</span> ';
									} else {
										echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html( (string) $p ) . '</a> ';
									}
								}
								?>
							</div>
						</div>
					<?php endif; ?>
				<?php endif; ?>
			</div>
			<?php
		}

		/**
		 * Read-only RSVP detail (admin only).
		 *
		 * @param WP_Post $post RSVP post.
		 * @return void
		 */
		public function render_rsvp_detail( $post ) {
			$rsvp_id = absint( $post->ID );
			if ( ! current_user_can( 'edit_post', $rsvp_id ) && ! current_user_can( 'manage_options' ) ) {
				echo '<p>' . esc_html__( 'You do not have permission to view this RSVP.', 'zeventra' ) . '</p>';
				return;
			}

			$event_id  = absint( get_post_meta( $rsvp_id, Zeventra_EB_RSVP_CPT::META_EVENT_ID, true ) );
			$name      = (string) get_post_meta( $rsvp_id, Zeventra_EB_RSVP_CPT::META_NAME, true );
			$email     = (string) get_post_meta( $rsvp_id, Zeventra_EB_RSVP_CPT::META_EMAIL, true );
			$response  = (string) get_post_meta( $rsvp_id, Zeventra_EB_RSVP_CPT::META_RESPONSE, true );
			$submitted = (string) get_post_meta( $rsvp_id, Zeventra_EB_RSVP_CPT::META_SUBMITTED_AT, true );
			$updated   = (string) get_post_meta( $rsvp_id, Zeventra_EB_RSVP_CPT::META_UPDATED_AT, true );
			$email_st  = (string) get_post_meta( $rsvp_id, Zeventra_EB_RSVP_CPT::META_EMAIL_STATUS, true );
			$label     = Zeventra_EB_RSVP_CPT::resolve_response_label( $response, $event_id, $rsvp_id );

			?>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Name', 'zeventra' ); ?></th>
					<td><?php echo esc_html( $name ); ?></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Email', 'zeventra' ); ?></th>
					<td><?php echo esc_html( $email ); ?></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Response', 'zeventra' ); ?></th>
					<td><?php echo esc_html( $label ); ?></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Event', 'zeventra' ); ?></th>
					<td>
						<?php
						if ( $event_id ) {
							$link  = get_edit_post_link( $event_id );
							$title = get_the_title( $event_id );
							if ( $link ) {
								echo '<a href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>';
							} else {
								echo esc_html( $title );
							}
						}
						?>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Submitted', 'zeventra' ); ?></th>
					<td><?php echo esc_html( $submitted ); ?></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Updated', 'zeventra' ); ?></th>
					<td><?php echo esc_html( $updated ); ?></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Confirmation email', 'zeventra' ); ?></th>
					<td><?php echo esc_html( $email_st ? $email_st : '—' ); ?></td>
				</tr>
			</table>
			<p class="description"><?php esc_html_e( 'RSVP records do not create bookings, tickets, or payments.', 'zeventra' ); ?></p>
			<?php
		}
	}

	new Zeventra_EB_RSVP_Admin();
}
