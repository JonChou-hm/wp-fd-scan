<?php

namespace GSTEAM;

/**
 * Protect direct access
 */
defined('ABSPATH') || exit;

class Sortable {

	public function __construct() {
		
		// Add sortable menu in admin
		add_action('admin_menu', [$this, 'gs_team_sortable']);
		
		// Set object_type if not set & Redirect to the correct page
		add_action('admin_init', [$this, 'maybe_redirect']);
		
		// Update team members order via AJAX
		add_action('wp_ajax_update_team_members_order', array($this, 'update_team_members_order'));
		
		// Update taxonomy order via AJAX
		add_action('wp_ajax_update_taxonomy_order', array($this, 'update_taxonomy_order'));
		
		// Update team filters order via AJAX
		add_action('wp_ajax_update_team_filters_order', array($this, 'update_team_filters_order'));
		
		// Enqueue admin scripts for sorting
		add_action('admin_enqueue_scripts', array($this, 'sort_scripts'));
		
		// Set custom order for posts
		add_filter('posts_orderby', array($this, 'order_posts'));
	}

	/**
	 * Update taxonomy order
	 */
	public function update_taxonomy_order() {

		if (!$this->is_pro()) wp_send_json_error();

		if (empty($_POST['_nonce']) || !wp_verify_nonce($_POST['_nonce'], '_gsteam_update_order_gs_') || !current_user_can('publish_pages')) {
			wp_send_json_error(__('Unauthorised Request', 'gsteam'), 401);
		}

		global $wpdb;

		$order = explode(',', sanitize_text_field($_POST['order']));
		$counter = 0;

		$taxonomies = get_object_taxonomies('gs_team');

		foreach ($order as $term_id) {
			// Only GS Team terms; never reorder another plugin's or WordPress's terms.
			$term = get_term((int) $term_id);
			if (!$term || is_wp_error($term) || !in_array($term->taxonomy, $taxonomies, true)) continue;
			$wpdb->update($wpdb->terms, array('term_order' => $counter), array('term_id' => (int) $term_id));
			$counter++;
		}

		return wp_send_json_success();
	}

	/**
	 * Update Team Filters Order
	 */
	public function update_team_filters_order() {

		if (!$this->is_pro()) wp_send_json_error();

		if (empty($_POST['_nonce']) || !wp_verify_nonce($_POST['_nonce'], '_gsteam_update_order_gs_') || !current_user_can('publish_pages')) {
			wp_send_json_error(__('Unauthorised Request', 'gsteam'), 401);
		}

		$order = array_map('sanitize_key', explode(',', sanitize_text_field(wp_unslash($_POST['order'] ?? ''))));
		update_option('gs_team_filters_order', $order);

		wp_send_json_success();
	}

	/**
	 * Order Posts
	 */
	public function order_posts($orderby) {
		
		global $wpdb;
		global $wp_query;
		
		if ( ! isset($wp_query) || ! is_main_query() ) return $orderby;

		if ( is_post_type_archive('gs_team') ) {
			$orderby = "{$wpdb->posts}.menu_order, {$wpdb->posts}.post_date DESC";
		}

		return ($orderby);
	}

	/**
	 * Enqueue Sortable Scripts
	 */
	public function sort_scripts($hook) {

		if ( $hook != 'gs_team_page_sort_gs_team' ) return;

		plugin()->scripts->wp_enqueue_style('gs-team-sort');

		// WordPress's page transition fades the previous page over this one on reload.
		wp_dequeue_style( 'wp-view-transitions-admin' );
		plugin()->scripts->wp_enqueue_script('gs-team-sort');

		if ( $this->is_pro() ) {

			if ( empty($_GET['object_type']) || $_GET['object_type'] == 'gs_team' ) {
				$action = 'update_team_members_order';
			} else if ( $_GET['object_type'] == 'gs_team_filters' ) {
				$action = 'update_team_filters_order';
			} else {
				$action = 'update_taxonomy_order';
			}

			$data = [
				'nonce' => wp_create_nonce('_gsteam_update_order_gs_'),
				'action' => $action
			];

			wp_localize_script('gs-team-sort', '_gsteam_sort_data', $data);
		}

		add_fs_script('gs-team-sort');
	}

	/**
	 * Update Team Members Order
	 */
	public function update_team_members_order() {

		if (empty($_POST['_nonce']) || !wp_verify_nonce($_POST['_nonce'], '_gsteam_update_order_gs_') || !current_user_can('publish_pages')) {
			wp_send_json_error(__('Unauthorised Request', 'gsteam'), 401);
		}

		global $wpdb;

		$order = array_map('absint', explode(',', sanitize_text_field(wp_unslash($_POST['order'] ?? ''))));
		$counter = 0;

		foreach ($order as $post_id) {
			// Only team members; never reorder other posts or pages.
			if ('gs_team' !== get_post_type($post_id)) continue;
			$wpdb->update($wpdb->posts, array('menu_order' => $counter), array('ID' => (int) $post_id));
			$counter++;
		}

		return wp_send_json_success();
	}

	/**
	 * Check if PRO version is active
	 */
	public function is_pro() {
		return gtm_fs()->is_paying_or_trial();
	}

	/**
	 * Redirect to the correct page
	 */
	public function maybe_redirect() {
		if ( isset($_GET['post_type']) && $_GET['post_type'] == 'gs_team' && isset($_GET['page']) && $_GET['page'] === 'sort_gs_team' && empty($_GET['object_type']) ) {
			wp_redirect( $this->get_url_with_object_type() );
			exit;
		}
	}

	/**
	 * Add Sortable Menu
	 */
	public function gs_team_sortable() {
		add_submenu_page(
			'edit.php?post_type=gs_team',
			'Sort Order',
			'Sort Order',
			'publish_pages',
			'sort_gs_team',
			[$this, 'gs_team_sortable_callback']
		);
	}

	/**
	 * Get the full URL
	 */
	public function get_full_url() {
		// Get the protocol
		$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";

		// Get the host
		$host = $_SERVER['HTTP_HOST'];

		// Get the request URI
		$uri = $_SERVER['REQUEST_URI'];

		// Combine them to get the full URL
		$full_url = $protocol . $host . $uri;

		return $full_url;
	}

	/**
	 * Get the URL with object type
	 */
	public function get_url_with_object_type( $object = 'gs_team' ) {
		return add_query_arg( 'object_type', $object, $this->get_full_url() );
	}

	/**
	 * Sortable Callback
	 */
	public function gs_team_sortable_callback() {

		$object_type = isset($_GET['object_type']) ? sanitize_key( $_GET['object_type'] ) : 'gs_team';

		// With nothing to sort, the upgrade prompt would only block the Add button.
		$has_items = $object_type !== 'gs_team' || $this->has_members();
		$locked    = ! $this->is_pro() && $has_items;

		if ( $locked ) $this->pro_prompt();

		?>

		<div class="wrap">

			<div class="gs-plugins--sort-page">

				<div class="gs-plugins--sort-links">
					<a class="<?php echo $object_type === 'gs_team' ? 'gs-sort-active' : ''; ?>" href="<?php echo esc_url( $this->get_url_with_object_type('gs_team') ); ?>"><?php esc_html_e( 'Team Members', 'gsteam' ); ?></a>
					<a class="<?php echo $object_type === 'gs_team_filters' ? 'gs-sort-active' : ''; ?>" href="<?php echo esc_url( $this->get_url_with_object_type('gs_team_filters') ); ?>"><?php esc_html_e( 'Team Filters', 'gsteam' ); ?></a>
				</div>

				<div class="gs-plugins--sort-content<?php echo $locked ? ' gs-team-sort--locked' : ''; ?>"<?php echo $locked ? ' inert' : ''; ?>>

					<?php if ( $object_type === 'gs_team_filters' ) : ?>

						<?php $this->sort_team_filters(); ?>

					<?php else : ?>

						<?php $this->sort_team_members(); ?>

					<?php endif; ?>

				</div>

			</div>

		</div>

		<?php
	}

	/**
	 * Whether there are any team members to sort
	 */
	private function has_members() {
		return ( new \WP_Query( 'post_type=gs_team&post_status=any&posts_per_page=1&fields=ids' ) )->have_posts();
	}

	/**
	 * Upgrade prompt shown over the page for free users
	 */
	private function pro_prompt() {
		?>

		<div class="gs-team-sort-pro" role="note">
			<div class="gs-team-sort-pro--card">
				<span class="gs-team-sort-pro--icon" aria-hidden="true"><span class="dashicons dashicons-lock"></span></span>
				<p><strong><?php esc_html_e( 'Drag members and filters into any order.', 'gsteam' ); ?></strong> <?php esc_html_e( 'Custom order is part of Pro.', 'gsteam' ); ?></p>
				<a class="button button-primary" href="<?php echo esc_url( pricing_url( 'sort-order' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Unlock custom order', 'gsteam' ); ?></a>
			</div>
		</div>

		<?php
	}

	/**
	 * Page title with the saving spinner
	 */
	private function page_title( $title, $subtitle ) {
		?>

		<h2 class="gs-plugin-title"><span><?php echo esc_html( $title ); ?></span> <img src="<?php echo esc_url( GSTEAM_PLUGIN_URI . '/assets/img/loader.svg' ); ?>" id="loading-animation" alt="" /></h2>
		<p class="gs-plugin-subtitle"><?php echo esc_html( $subtitle ); ?></p>

		<?php
	}

	/**
	 * Note shown when there is nothing to sort
	 */
	private function empty_note( $title, $text, $actions ) {
		?>

		<div class="gs-team-sort-empty">
			<span class="gs-team-sort-empty--icon" aria-hidden="true"><span class="dashicons dashicons-sort"></span></span>
			<h3><?php echo esc_html( $title ); ?></h3>
			<p><?php echo esc_html( $text ); ?></p>
			<div class="gs-team-sort-empty--actions">
				<?php foreach ( $actions as $index => $action ) : ?>
					<a class="button<?php echo 0 === $index ? ' button-primary' : ''; ?>" href="<?php echo esc_url( $action['url'] ); ?>"><?php echo esc_html( $action['label'] ); ?></a>
				<?php endforeach; ?>
			</div>
		</div>

		<?php
	}

	/**
	 * Side panel: a title, a line of text, optional steps and the help links
	 */
	private function side_panel( $title, $text, $steps, $docs_url ) {
		?>

		<div class="gs-team-sort--side">
			<div class="gs-team-sort--side-content">

				<h3><?php echo esc_html( $title ); ?></h3>
				<p><?php echo esc_html( $text ); ?></p>

				<?php if ( ! empty( $steps ) ) : ?>
					<ol>
						<?php foreach ( $steps as $step ) : ?>
							<li><?php echo wp_kses_post( $step ); ?></li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>

				<div class="gs-team-sort--side-links">
					<a href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-book-alt" aria-hidden="true"></span><?php esc_html_e( 'Documentation', 'gsteam' ); ?></a>
					<a href="https://www.gsplugins.com/contact/" target="_blank" rel="noopener"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span><?php esc_html_e( 'Contact Support', 'gsteam' ); ?></a>
				</div>

			</div>
		</div>

		<?php
	}

	/**
	 * Sort Team Members
	 */
	public function sort_team_members() {

		$sortable = new \WP_Query('post_type=gs_team&posts_per_page=-1&orderby=menu_order&order=ASC');

		$strong = function( $text ) {
			return '<strong>' . esc_html( $text ) . '</strong>';
		};

		/* translators: 1: setting name, 2: value to choose. */
		$set_text = __( 'Set %1$s to %2$s.', 'gsteam' );

		$this->page_title(
			__( 'Custom Order for Members', 'gsteam' ),
			__( 'Drag the members into the order you want. It saves automatically.', 'gsteam' )
		);

		?>

		<div class="gs-team-sort--wrap">

			<div class="gs-team-sort--area">

				<?php if ( $sortable->have_posts() ) : ?>

					<ul id="sortable-list">
						<?php while ( $sortable->have_posts() ) :

							$sortable->the_post();
							$term_obj_list = get_the_terms( get_the_ID(), 'gs_team_group' );
							$terms_string  = '';

							if ( is_array( $term_obj_list ) || is_object( $term_obj_list ) ) {
								$terms_string = join( '</span><span>', wp_list_pluck( $term_obj_list, 'name' ) );
							}

							if ( ! empty( $terms_string ) ) $terms_string = '<span>' . $terms_string . '</span>';

							$designation = get_post_meta( get_the_ID(), '_gs_des', true );

							?>

							<li id="<?php the_ID(); ?>">
								<div class="sortable-content sortable-icon"><svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 28 28" aria-hidden="true"><path d="M28 14c0 0.266-0.109 0.516-0.297 0.703l-4 4c-0.187 0.187-0.438 0.297-0.703 0.297-0.547 0-1-0.453-1-1v-2h-6v6h2c0.547 0 1 0.453 1 1 0 0.266-0.109 0.516-0.297 0.703l-4 4c-0.187 0.187-0.438 0.297-0.703 0.297s-0.516-0.109-0.703-0.297l-4-4c-0.187-0.187-0.297-0.438-0.297-0.703 0-0.547 0.453-1 1-1h2v-6h-6v2c0 0.547-0.453 1-1 1-0.266 0-0.516-0.109-0.703-0.297l-4-4c-0.187-0.187-0.297-0.438-0.297-0.703s0.109-0.516 0.297-0.703l4-4c0.187-0.187 0.438-0.297 0.703-0.297 0.547 0 1 0.453 1 1v2h6v-6h-2c-0.547 0-1-0.453-1-1 0-0.266 0.109-0.516 0.297-0.703l4-4c0.187-0.187 0.438-0.297 0.703-0.297s0.516 0.109 0.703 0.297l4 4c0.187 0.187 0.297 0.438 0.297 0.703 0 0.547-0.453 1-1 1h-2v6h6v-2c0-0.547 0.453-1 1-1 0.266 0 0.516 0.109 0.703 0.297l4 4c0.187 0.187 0.297 0.438 0.297 0.703z"/></svg></div>
								<div class="sortable-content sortable-thumbnail"><span><?php member_thumbnail( 'thumbnail', true ); ?></span></div>
								<div class="sortable-content sortable-title">
									<?php the_title(); ?>
									<?php if ( get_post_status() !== 'publish' ) : ?><em class="sortable-status"><?php echo esc_html( get_post_status_object( get_post_status() )->label ); ?></em><?php endif; ?>
									<?php if ( $designation ) : ?><small><?php echo esc_html( $designation ); ?></small><?php endif; ?>
								</div>
								<div class="sortable-content sortable-group"><?php echo wp_kses_post( $terms_string ); ?></div>
							</li>

						<?php endwhile; wp_reset_postdata(); ?>
					</ul>

				<?php else : ?>

					<?php $this->empty_note(
						__( 'No team members yet', 'gsteam' ),
						__( 'Add your team members first, then drag them into the order you want.', 'gsteam' ),
						[
							[ 'label' => __( 'Add New Member', 'gsteam' ), 'url' => admin_url( 'post-new.php?post_type=gs_team' ) ],
							[ 'label' => __( 'Install Demo Data', 'gsteam' ), 'url' => admin_url( 'edit.php?post_type=gs_team&page=gs-team-shortcode#/demo-data' ) ],
						]
					); ?>

				<?php endif; ?>

			</div>

			<?php $this->side_panel(
				__( 'Query Settings for Members', 'gsteam' ),
				__( 'Turn on your custom order in a shortcode.', 'gsteam' ),
				[
					sprintf( __( 'Create or edit a shortcode from %s.', 'gsteam' ), $strong( __( 'GS Team > Team Shortcode', 'gsteam' ) ) ),
					sprintf( __( 'Open the %s tab.', 'gsteam' ), $strong( __( 'Query', 'gsteam' ) ) ),
					sprintf( $set_text, $strong( __( 'Order By', 'gsteam' ) ), $strong( __( 'Custom Order', 'gsteam' ) ) ),
					sprintf( $set_text, $strong( __( 'Order', 'gsteam' ) ), $strong( 'ASC' ) ),
				],
				'https://docs.gsplugins.com/gs-team-members/manage-gs-team-member/sort-order/'
			); ?>

		</div>

		<?php
	}

	/**
	 * Get Team Filters Strings
	 */
	public static function get_team_filters_strings() {
		$translations = plugin()->builder->get_translation_srtings();
		$team_filters = [
			'search_by_name' => $translations['instant-search-by-name'],
			'search_by_company' => $translations['gs-member-srch-by-company'],
			'search_by_zip' => $translations['gs-member-srch-by-zip'],
			'gs_team_tag' => $translations['gs-member-srch-by-tag'],
			'filter_by_designation' => $translations['filter-by-designation'],
			'gs_team_language' => $translations['filter-by-language'],
			'gs_team_location' => $translations['filter-by-location'],
			'gs_team_gender' => $translations['filter-by-gender'],
			'gs_team_specialty' => $translations['filter-by-speciality'],
			'gs_team_extra_one' => $translations['filter-by-extra-one'],
			'gs_team_extra_two' => $translations['filter-by-extra-two'],
			'gs_team_extra_three' => $translations['filter-by-extra-three'],
			'gs_team_extra_four' => $translations['filter-by-extra-four'],
			'gs_team_extra_five' => $translations['filter-by-extra-five']
		];
		return $team_filters;
	}

	/**
	 * Get Team Filters
	 */
	public static function get_team_filters() {
		$defaults = [
			'search_by_name',
			'search_by_company',
			'search_by_zip',
			'gs_team_tag',
			'filter_by_designation',
			'gs_team_language',
			'gs_team_location',
			'gs_team_gender',
			'gs_team_specialty',
			'gs_team_extra_one',
			'gs_team_extra_two',
			'gs_team_extra_three',
			'gs_team_extra_four',
			'gs_team_extra_five',
		];
		$saved = get_option( 'gs_team_filters_order', $defaults );
		$filter_strings = self::get_team_filters_strings();
		return array_merge(array_flip($saved), $filter_strings);
	}

	/**
	 * Sort Team Filters
	 */
	public function sort_team_filters() {

		$filters = self::get_team_filters();

		$this->page_title(
			__( 'Custom Order for Filters', 'gsteam' ),
			__( 'Drag the search and filter fields into the order you want. It saves automatically.', 'gsteam' )
		);

		?>

		<div class="gs-team-sort--wrap">

			<div class="gs-team-sort--area">

				<ul id="sortable-list">
					<?php foreach ( $filters as $filter => $filter_title ) : ?>

						<li id="<?php echo esc_attr( $filter ); ?>">
							<div class="sortable-content sortable-icon"><svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 28 28" aria-hidden="true"><path d="M28 14c0 0.266-0.109 0.516-0.297 0.703l-4 4c-0.187 0.187-0.438 0.297-0.703 0.297-0.547 0-1-0.453-1-1v-2h-6v6h2c0.547 0 1 0.453 1 1 0 0.266-0.109 0.516-0.297 0.703l-4 4c-0.187 0.187-0.438 0.297-0.703 0.297s-0.516-0.109-0.703-0.297l-4-4c-0.187-0.187-0.297-0.438-0.297-0.703 0-0.547 0.453-1 1-1h2v-6h-6v2c0 0.547-0.453 1-1 1-0.266 0-0.516-0.109-0.703-0.297l-4-4c-0.187-0.187-0.297-0.438-0.297-0.703s0.109-0.516 0.297-0.703l4-4c0.187-0.187 0.438-0.297 0.703-0.297 0.547 0 1 0.453 1 1v2h6v-6h-2c-0.547 0-1-0.453-1-1 0-0.266 0.109-0.516 0.297-0.703l4-4c0.187-0.187 0.438-0.297 0.703-0.297s0.516 0.109 0.703 0.297l4 4c0.187 0.187 0.297 0.438 0.297 0.703 0 0.547-0.453 1-1 1h-2v6h6v-2c0-0.547 0.453-1 1-1 0.266 0 0.516 0.109 0.703 0.297l4 4c0.187 0.187 0.297 0.438 0.297 0.703z"/></svg></div>
							<div class="sortable-content sortable-title"><?php echo esc_html( $filter_title ); ?></div>
						</li>

					<?php endforeach; ?>
				</ul>

			</div>

			<?php $this->side_panel(
				__( 'Where This Order Is Used', 'gsteam' ),
				__( 'Every filter design shows its search and filter fields in this order. No shortcode change is needed.', 'gsteam' ),
				[],
				'https://docs.gsplugins.com/gs-team-members/manage-gs-team-member/sort-order/'
			); ?>

		</div>

		<?php
	}

}
