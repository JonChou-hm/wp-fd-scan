<?php

/**
 * Protect direct access
 */
if ( ! defined( 'ABSPATH' ) ) die;

if ( ! class_exists( 'GS_Team_Common_Pages' ) ) {

    class GS_Team_Common_Pages {

		public $data = [];
        
        public function __construct( $data ) {
			$this->data = array_merge( $this->get_default_data(), $data );
            add_action( 'admin_menu', array( $this, 'admin_menu' ), 500 );
            add_action( 'admin_menu', array( $this, 'admin_menu_2' ), PHP_INT_MAX );
            add_action( 'admin_enqueue_scripts', array( $this, 'scripts') );
        }

        public function get_default_data() {
			return [
				'parent_slug' 		=> null,
				'lite_page_title' 	=> __('Lite Plugins by GS Plugins'),
				'pro_page_title' 	=> __('Premium Plugins by GS Plugins'),
				'help_page_title' 	=> __('Support & Documentation by GS Plugins'),
				'lite_page_slug' 	=> 'gs-plugins-premium',
				'pro_page_slug' 	=> 'gs-plugins-lite',
				'help_page_slug' 	=> 'gs-plugins-help',
				'utm_campaign' 		=> 'gs-plugins',
				'links' => []
			];
        }

        public function scripts( $hook ) {
			$pages = [ $this->data['pro_page_slug'], $this->data['lite_page_slug'], $this->data['help_page_slug'] ];
			foreach ( $pages as $page ) {
				if ( ! str_contains( $hook, '_' . $page ) ) continue;
				wp_enqueue_style( 'gs-team-common-pages', plugin_dir_url( __FILE__ ) . 'assets/gs-plugins-common-pages.min.css' );
				break;
			}

			if ( str_contains( $hook, '_' . $this->data['pro_page_slug'] ) || str_contains( $hook, '_' . $this->data['lite_page_slug'] ) ) {
				wp_register_script( 'gs-team-common-pages', false, [], false, true );
				wp_enqueue_script( 'gs-team-common-pages' );
				wp_add_inline_script( 'gs-team-common-pages', $this->get_filter_script() );
			}
        }

		/**
		 * Shows only the plugins with the chosen tag on the Pro and Lite pages.
		 */
		public function tracked_url( $url, $medium ) {

			$host = wp_parse_url( $url, PHP_URL_HOST );

			// Only GS Plugins sites use these tags.
			if ( ! is_string( $host ) || ! preg_match( '/(^|\.)gsplugins\.com$/', $host ) ) return $url;

			return add_query_arg( [
				'utm_source'   => 'plugin',
				'utm_medium'   => sanitize_key( $medium ),
				'utm_campaign' => sanitize_key( $this->data['utm_campaign'] ),
			], $url );
		}

		public function get_filter_script() {
			return "document.addEventListener('click',function(e){
				var button=e.target.closest('.gs-plugins--filter_btn');
				if(!button)return;
				var tag=button.getAttribute('data-filter');
				document.querySelectorAll('.gs-plugins--filter_btn').forEach(function(item){
					item.setAttribute('aria-pressed',item===button?'true':'false');
				});
				document.querySelectorAll('.gs-plugins--list .gs-plugins--single_wrapper').forEach(function(item){
					item.hidden=tag!=='all'&&item.getAttribute('data-tag')!==tag;
				});
			});";
		}

		/**
		 * Tags for the plugins on the Lite page, matching the Pro plugin tags.
		 *
		 * @param string $slug WordPress.org plugin slug.
		 * @return string
		 */
		public function get_free_plugin_tag( $slug ) {

			$tags = [
				'gs-woo-brands'                  => 'Woo',
				'gs-woo-variation-swatches'      => 'Woo',
				'gs-woocommerce-products-slider' => 'Woo',
				'gs-books-showcase'              => 'Content',
				'gs-coach'                       => 'Content',
				'gs-logo-slider'                 => 'Content',
				'gs-team-members'                => 'Content',
				'posts-grid'                     => 'Content',
				'gs-youtube-gallery'             => 'Social',
				'gs-pinterest-portfolio'         => 'Portfolio',
				'gs-portfolio'                   => 'Portfolio',
				'gs-projects'                    => 'Portfolio',
				'gs-testimonial'                 => 'Branding',
				'powerup'                        => 'Branding',
			];

			return isset( $tags[ $slug ] ) ? $tags[ $slug ] : '';
		}

		/**
		 * Filter buttons for a plugin list.
		 *
		 * @param array $labels One tag per plugin, empty for an untagged plugin.
		 */
		public function plugin_filters( $labels ) {

			$tags = [];

			foreach ( $labels as $label ) {
				if ( empty( $label ) ) continue;

				$slug = sanitize_title( $label );

				if ( ! isset( $tags[ $slug ] ) ) {
					$tags[ $slug ] = [ 'label' => $label, 'count' => 0 ];
				}

				$tags[ $slug ]['count']++;
			}

			if ( empty( $tags ) ) return;

			// Same button order on both pages; any new tag goes last.
			$order = array_flip( [ 'woo', 'content', 'social', 'portfolio', 'branding' ] );
			$tags  = array_replace( array_intersect_key( $order, $tags ), $tags );

			?>
			<div class="gs-plugins--filter" role="group" aria-label="<?php esc_attr_e( 'Filter plugins by tag' ); ?>">
				<button type="button" class="gs-plugins--filter_btn" data-filter="all" aria-pressed="true"><?php esc_html_e( 'All' ); ?> <span><?php echo esc_html( count( $labels ) ); ?></span></button>
				<?php foreach ( $tags as $slug => $tag ) : ?>
					<button type="button" class="gs-plugins--filter_btn" data-filter="<?php echo esc_attr( $slug ); ?>" aria-pressed="false"><?php echo esc_html( $tag['label'] ); ?> <span><?php echo esc_html( $tag['count'] ); ?></span></button>
				<?php endforeach; ?>
			</div>
			<?php
		}
                
        public function admin_menu() {

			// Help Page
			add_submenu_page( $this->data['parent_slug'], $this->data['help_page_title'],  __('Help & Usage'), 'publish_pages', $this->data['help_page_slug'], array( $this, 'display_help_page' ) );
        }

        public function admin_menu_2() {

            // Pro Plugins
			add_submenu_page( $this->data['parent_slug'], $this->data['pro_page_title'], __('GS Plugins Pro'), 'publish_pages', $this->data['pro_page_slug'], array( $this, 'display_pro_plugins' ) );

			// Lite Plugins
			add_submenu_page( $this->data['parent_slug'], $this->data['lite_page_title'], __('GS Plugins Lite'), 'publish_pages', $this->data['lite_page_slug'], array( $this, 'display_free_plugins' ) );
        }
        
        public function get_pro_plugins() {
			
			$plugins = get_transient( 'gsplugins-pro-plugins' );

			if ( $plugins !== false ) return (array) $plugins;

			$response = wp_remote_get( 'https://gsplugins.com/gs_plugins_list/products.json' );

			if ( ! is_wp_error($response) ) {
				if ( !empty($response) && $response['response']['code'] == 200 ) {
					$plugins = json_decode( $response['body'], true );
					set_transient( 'gsplugins-pro-plugins', $plugins, WEEK_IN_SECONDS / 2 );
				}
			}

			return (array) $plugins;

		}

		public function wp_star_rating( $args = [] ) {
			$defaults = [
				'rating' 	=> 0,
				'type' 		=> 'rating',
				'number' 	=> 0,
			];
			$r = wp_parse_args( $args, $defaults );
	
			// Non-english decimal places when the $rating is coming from a string
			$rating = str_replace( ',', '.', $r['rating'] );
	
			// Convert Percentage to star rating, 0..5 in .5 increments
			if ( 'percent' == $r['type'] ) {
				$rating = round( $rating / 10, 0 ) / 2;
			}
	
			// Calculate the number of each type of star needed
			$full_stars = floor( $rating );
			$half_stars = ceil( $rating - $full_stars );
			$empty_stars = 5 - $full_stars - $half_stars;
	
			if ( $r['number'] ) {
				/* translators: 1: The rating, 2: The number of ratings */
				$format = _n( '%1$s rating based on %2$s rating', '%1$s rating based on %2$s ratings', $r['number'] );
				$title = sprintf( $format, number_format_i18n( $rating, 1 ), number_format_i18n( $r['number'] ) );
			} else {
				/* translators: 1: The rating */
				$title = sprintf( __( '%s rating' ), number_format_i18n( $rating, 1 ) );
			}
	
			echo '<div class="star-rating" title="' . esc_attr( $title ) . '">';
			echo '<span class="screen-reader-text">' . esc_html( $title ) . '</span>';
			echo str_repeat( '<div class="star star-full"></div>', (int) $full_stars );
			echo str_repeat( '<div class="star star-half"></div>', (int) $half_stars );
			echo str_repeat( '<div class="star star-empty"></div>', (int) $empty_stars);
			echo '</div>';
		}

		public function plugin_single__compatibility( $plugin ) {
			if ( !empty($plugin["tested"]) && version_compare(substr($GLOBALS["wp_version"], 0, strlen($plugin["tested"])), $plugin["tested"], ">")) {
				echo '<span class="gs-plugins--com_untested">' . __( "<strong>Untested</strong> with your version of WordPress" ) . '</span>';
			} elseif (!empty($plugin["requires"]) && version_compare(substr($GLOBALS["wp_version"], 0, strlen($plugin["requires"])), $plugin["requires"], "<"))  {
				echo '<span class="gs-plugins--com_incompatible">' . __("Incompatible with your version of WordPress") . '</span>';
			} else {
				echo '<span class="gs-plugins--com_compatible">' . __("Compatible with your version of WordPress") . '</span>';
			}
		}

		public function plugin_single__action_links( $plugin, $details_link, $name ) {
			
			/* translators: 1: Plugin name and version. */
			$action_links[] = '<a href="' . esc_url( $details_link ) . '" aria-label="' . esc_attr( sprintf("More information about %s", $name ) ) . '" data-title="' . esc_attr( $name ) . '">' . __( 'More Details' ) . '</a>';
			$action_links = array();

			if ( current_user_can( "install_plugins") || current_user_can("update_plugins") ) {
				$status = install_plugin_install_status( $plugin );
				switch ($status["status"]) {
					case "install":
						if ( $status["url"] ) {
							/* translators: 1: Plugin name and version. */
							$action_links[] = '<a class="install-now button" href="' . esc_url($status['url']) . '" aria-label="' . esc_attr( sprintf("Install %s now", $name ) ) . '">' . __( 'Install Now' ) . '</a>';
						}
					break;
					case "update_available":
						if ($status["url"]) {
							/* translators: 1: Plugin name and version */
							$action_links[] = '<a class="button" href="' . esc_url($status['url']) . '" aria-label="' . esc_attr( sprintf( "Update %s now", $name ) ) . '">' . __( 'Update Now' ) . '</a>';
						}
					break;
					case "latest_installed":
					case "newer_installed":
						$action_links[] = '<span class="button button-disabled" title="' . esc_attr__( "This plugin is already installed and is up to date" ) . ' ">' . _x( 'Installed', 'plugin' ) . '</span>';
					break;
				}
			}

			return $action_links;
		}

		public function thousands_currency_format($num) {

			if($num>1000) {
		  
				  $x = round($num);
				  $x_number_format = number_format($x);
				  $x_array = explode(',', $x_number_format);
				  $x_parts = array('k', 'm', 'b', 't');
				  $x_count_parts = count($x_array) - 1;
				  $x_display = $x;
				  $x_display = $x_array[0] . ((int) $x_array[1][0] !== 0 ? '.' . $x_array[1][0] : '');
				  $x_display .= $x_parts[$x_count_parts - 1];
		  
				  return $x_display;
		  
			}
		  
			return $num;
		}

		public function plugin_single__icon_url( $plugin ) {
			if ( !empty($plugin["icons"]["svg"]) ) return $plugin["icons"]["svg"];
			if ( !empty( $plugin["icons"]["2x"]) ) return $plugin["icons"]["2x"];
			if ( !empty( $plugin["icons"]["1x"]) ) return $plugin["icons"]["1x"];
			return $plugin["icons"]["default"];
        }

		public function plugin_single( $plugin ) {
																			
			if ( is_object( $plugin) ) $plugin = (array) $plugin;
			
			$title 		= wp_kses_post( $plugin["name"] );
			$short_title = trim( preg_split( '/\s[–-]\s/u', html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) )[0] );
			$tag 		= $this->get_free_plugin_tag( $plugin['slug'] );
			$tag_slug 	= sanitize_title( $tag );
			$desc 		= wp_kses_post( $plugin["short_description"] );
			$author 	= wp_kses_post( $plugin["author"] );
			$version 	= wp_kses_post( $plugin["version"] );
			$name 		= strip_tags( $title . " " . $version );
			
			$plugin_icon_url 	= $this->plugin_single__icon_url( $plugin );
			$details_link 		= self_admin_url( "plugin-install.php?tab=plugin-information&amp;plugin=" . $plugin["slug"] . "&amp;TB_iframe=true&amp;width=600&amp;height=550" );
			$action_links 		= $this->plugin_single__action_links( $plugin, $details_link, $name );
			
			?>

            <div class="gs-plugins--single_wrapper <?php echo $tag_slug ? esc_attr( 'gs-plugins--cat-' . $tag_slug ) : ''; ?>" data-tag="<?php echo esc_attr( $tag_slug ); ?>">

				<div class="gs-plugins--single">

					<div class="gs-plugins--single_top">

						<a href="<?php echo esc_url( $details_link ); ?>" class="gs-plugins--single_icon" target="_blank"><img src="<?php echo esc_url( $plugin_icon_url ) ?>" /></a>
						
						<h4 class="gs-plugins--single_name"><a href="<?php echo esc_url( $details_link ); ?>" title="<?php echo esc_attr( $title ); ?>"><?php echo esc_html( $short_title ); ?></a></h4>

						<div class="gs-plugins--single_details">
							<div class="gs-plugins--single_authors"><cite>By <?php echo wp_kses_post( $author );?></cite></div>
							<div class="gs-plugins--single_desc"><?php echo wp_kses_post( $desc ); ?></div>
						</div>

						<?php if ( $tag ) : ?>
							<div class="gs-plugins--single_ribbon"><?php echo esc_html( $tag ); ?></div>
						<?php endif; ?>
						
					</div>
	
					<div class="gs-plugins--single_bottom">
	
						<div class="gs-plugins--single_info">
	
							<div class="vers column-rating">
								<?php $this->wp_star_rating( array( "rating" => $plugin["rating"], "type" => "percent", "number" => $plugin["num_ratings"] ) ); ?>
								<span class="num-ratings">
									(<?php echo number_format_i18n( $plugin["num_ratings"] ); ?>)
								</span>
							</div>
							
							<div class="gs-plugins--single_update">
								<strong><?php _e("Last Updated:"); ?></strong>
								<span title="<?php echo esc_attr($plugin["last_updated"]); ?>">
									<?php echo esc_html( sprintf( "%s ago", human_time_diff( strtotime( $plugin["last_updated"] ) ) ) ); ?>
								</span>
							</div>
		
							<div class="gs-plugins--single_compatibility">
								<?php $this->plugin_single__compatibility( $plugin ); ?>
							</div>
	
						</div>
	
						<div class="gs-plugins--single_downloaded">
							<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="10px" height="14px"><path fill-rule="evenodd" fill-opacity="0.251" fill="rgb(24, 24, 24)" d="M-0.000,14.000 L-0.000,12.000 L10.000,12.000 L10.000,14.000 L-0.000,14.000 ZM0.293,6.477 L1.862,4.908 L4.000,7.000 L4.000,-0.000 L6.000,-0.000 L6.000,7.000 L8.138,4.908 L9.707,6.477 L5.000,11.000 L0.293,6.477 Z"/></svg>
							<span><?php echo esc_html( $this->thousands_currency_format($plugin["downloaded"]) ); ?></span>
						</div>

						<ul class="gs-plugins--single_actions">
							<?php if ( $action_links ) echo wp_kses_post( '<li>' . implode("</li><li>", $action_links) . '</li>' ); ?>
						</ul>
	
					</div>

				</div>

            </div>

			<?php

		}

        public function get_free_plugins() {

			include( ABSPATH . "wp-admin/includes/plugin-install.php" );

			$plugins = get_transient( 'gsplugins_free_plugins' );
			if ( ! empty($plugins) ) return $plugins;

			global $tabs, $tab, $paged;

			$tabs 		= array();
			$tab 		= "search";
			$per_page 	= 20;
			$args 		= array(
				"author" 	=> "samdani",
				"page" 		=> $paged,
				"per_page" 	=> $per_page,
				"fields" 	=> array( "last_updated" => true, "downloaded" => true, "icons" => true ),
				"locale" 	=> get_locale(),
			);
			$arges 	= apply_filters( "install_plugins_table_api_args_$tab", $args );
			$api 	= plugins_api( "query_plugins", $arges );
			
			$plugins = $api->plugins;

			set_transient( 'gsplugins_free_plugins', $plugins, WEEK_IN_SECONDS / 2 );

			return $plugins;

		}

        public function get_logo() {
			include_once plugin_dir_path( __FILE__ ) . 'assets/gs-plugins-logo.svg';
		}

		public function plugin_single__pro( $plugin ) {

			$ribbon = '';
			$ribbon_class = '';
			$ribbon_slug = '';
			
			if ( !empty( $plugin['ribbon'] ) ) {
				$ribbon = $plugin['ribbon'];
				$ribbon_slug = sanitize_title( $ribbon );
				$ribbon_class = 'gs-plugins--cat-' . $ribbon_slug;
			}
			
			?>

			<div class="gs-plugins--single_wrapper <?php echo esc_attr( $ribbon_class ); ?>" data-tag="<?php echo esc_attr( $ribbon_slug ); ?>">
				<div class="gs-plugins--single">

					<div class="gs-plugins--single_top">
						<a href="<?php echo esc_url( $this->tracked_url( $plugin['permalink'], 'gs-plugins-pro' ) ); ?>" class="gs-plugins--single_icon" target="_blank"><img src="<?php echo esc_url( $plugin['thumbnail'] ); ?>" alt="Thumbnail"></a>
						<h4 class="gs-plugins--single_name"><a href="<?php echo esc_url( $this->tracked_url( $plugin['permalink'], 'gs-plugins-pro' ) ); ?>" target="_blank"><?php echo esc_html( $plugin['title'] ); ?></a></h4>
						<div class="gs-plugins--single_desc"><?php echo wp_kses_post( $plugin['description'] ); ?></div>
						<?php if ( ! empty( $ribbon ) ) : ?>
							<div class="gs-plugins--single_ribbon"><?php echo esc_html( $ribbon ); ?></div>
						<?php endif; ?>
					</div>

					<div class="gs-plugins--single_bottom">
						<div class="gs-plugins--single_left">
							<a class="button button_demo" href="<?php echo esc_url( $this->tracked_url( $plugin['demo_link'], 'gs-plugins-pro' ) ); ?>" target="_blank">
								<svg width="20" enable-background="new -0.709 -32.081 141.732 141.732" id="Livello_1" version="1.1" viewBox="-0.709 -32.081 141.732 141.732" xml:space="preserve" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><path fill="currentColor" d="M89.668,38.786c0-10.773-8.731-19.512-19.51-19.512S50.646,28.01,50.646,38.786c0,10.774,8.732,19.511,19.512,19.511   C80.934,58.297,89.668,49.561,89.668,38.786 M128.352,38.727c-13.315,17.599-34.426,28.972-58.193,28.972   c-23.77,0-44.879-11.373-58.194-28.972C25.279,21.129,46.389,9.756,70.158,9.756C93.927,9.756,115.036,21.129,128.352,38.727    M140.314,38.76C125.666,15.478,99.725,0,70.158,0S14.648,15.478,0,38.76c14.648,23.312,40.591,38.81,70.158,38.81   S125.666,62.072,140.314,38.76"/></svg>
								<span>Demo</span>
							</a>
							<a class="button button_docs" href="<?php echo esc_url( $this->tracked_url( $plugin['docs_link'], 'gs-plugins-pro' ) ); ?>" target="_blank">
								<svg width="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M22.78,10.37A1,1,0,0,0,22,10H20V9a3,3,0,0,0-3-3H10.72l-.32-1A3,3,0,0,0,7.56,3H4A3,3,0,0,0,1,6V18a3,3,0,0,0,3,3H18.4a3,3,0,0,0,2.92-2.35L23,11.22A1,1,0,0,0,22.78,10.37ZM5.37,18.22a1,1,0,0,1-1,.78H4a1,1,0,0,1-1-1V6A1,1,0,0,1,4,5H7.56a1,1,0,0,1,1,.68l.54,1.64A1,1,0,0,0,10,8h7a1,1,0,0,1,1,1v1H8a1,1,0,0,0-1,.78Zm14,0a1,1,0,0,1-1,.78H7.21a1.42,1.42,0,0,0,.11-.35L8.8,12h12Z"/></svg>
								<span>Docs</span>
							</a>
						</div>
						<div class="gs-plugins--single_right">
							<span class="gs-plugins--single_price"><?php echo esc_html( $plugin['display_price'] ); ?></span>
							<a class="button button_buy" href="<?php echo esc_url( $this->tracked_url( $plugin['permalink'], 'gs-plugins-pro' ) ); ?>" target="_blank">
								<svg width="20" class="feather feather-shopping-cart" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" viewBox="0 0 24 24" width="24" xmlns="http://www.w3.org/2000/svg"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
								<span>Buy Now</span>
							</a>
						</div>
					</div>
					
				</div>
			</div>

			<?php

		}

        public function display_free_plugins() {

			$plugins = $this->get_free_plugins();

			$labels = array_map( function( $plugin ) {
				$plugin = (array) $plugin;
				return $this->get_free_plugin_tag( $plugin['slug'] );
			}, $plugins );

			?>

			<div class="gs-plugins--list gs-plugins--list_free">

				<div class="gs-plugins--list_inner">

					<div class="gs-plugins--list_header">
	
						<div class="gs-plugins--list_logo"><?php $this->get_logo(); ?></div>
	
						<div class="gs-plugins--list_info">
							<h2 class="gs-plugins--list_brand">GS Plugins</h3>
							<p class="gs-plugins--list_desc">Recommended more free plugins</p>
						</div>
	
					</div>
	
					<div class="gs-plugins--list_items">
						<?php $this->plugin_filters( $labels ); ?>
						<div class="gs-plugins--list_items_row">
							<?php foreach ( $plugins as $plugin ) $this->plugin_single( $plugin ); ?>
						</div>
					</div>

				</div>

			</div>

			<?php

		}

		public function display_pro_plugins() {

			$plugins = $this->get_pro_plugins();

			?>

			<div class="gs-plugins--list gs-plugins--list_pro">

				<div class="gs-plugins--list_inner">

					<div class="gs-plugins--list_header">

						<div class="gs-plugins--list_logo"><?php $this->get_logo(); ?></div>

						<div class="gs-plugins--list_info">
							<h2 class="gs-plugins--list_brand">GS Plugins</h3>
							<p class="gs-plugins--list_desc">Unlock the power with Pro plugins.</p>
						</div>

					</div>

					<div class="gs-plugins--list_items">
						<?php $this->plugin_filters( array_map( function( $plugin ) { return isset( $plugin['ribbon'] ) ? $plugin['ribbon'] : ''; }, $plugins ) ); ?>
						<div class="gs-plugins--list_items_row">
							<?php foreach ( $plugins as $plugin ) $this->plugin_single__pro( $plugin ); ?>
						</div>
					</div>

				</div>

			</div>

			<?php

        }

		/**
		 * Cards for the Help page. Cards that need a link only show when it is set.
		 *
		 * @return array
		 */
		public function get_help_cards() {

			$links = $this->data['links'];

			$cards = [
				[
					'group'  => 'help',
					'title'  => 'Read the Docs',
					'colors' => [ '#3b8bff', '#0061d5' ],
					'text'   => 'Step-by-step guides for setup, settings and every feature.',
					'button' => 'Open Docs',
					'url'    => isset( $links['docs_link'] ) ? $links['docs_link'] : '',
					'icon'   => 'M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2zM22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7z',
				],
				[
					'group'  => 'help',
					'title'  => 'Get Support',
					'colors' => [ '#2fd3a0', '#0b8a60' ],
					'text'   => 'Stuck or found a bug? Send us a message and we\'ll help you sort it out.',
					'button' => 'Contact Support',
					'url'    => 'https://www.gsplugins.com/contact/',
					'icon'   => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
				],
				[
					'group'  => 'help',
					'title'  => 'See the Live Demo',
					'colors' => [ '#2dd4d9', '#0e8f97' ],
					'text'   => 'Browse real examples of every layout before you build your own.',
					'button' => 'Open Demo',
					'url'    => isset( $links['demo_link'] ) ? $links['demo_link'] : '',
					'icon'   => 'M3 4h18a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1zM8 21h8M12 17v4',
				],
				[
					'group'  => 'help',
					'title'  => 'Watch Tutorials',
					'colors' => [ '#ff7a7a', '#dc2626' ],
					'text'   => 'Short videos that show you how to set up and get the most from the plugin.',
					'button' => 'Watch Tutorials',
					'url'    => isset( $links['tutorial_link'] ) ? $links['tutorial_link'] : '',
					'icon'   => 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0zM10 8.5v7l6-3.5z',
				],
				[
					'group'  => 'more',
					'title'  => 'Leave a Review',
					'colors' => [ '#ffc24a', '#f08a00' ],
					'text'   => 'Enjoying the plugin? A quick review helps other people find it and helps us improve.',
					'button' => 'Write a Review',
					'url'    => isset( $links['rating_link'] ) ? $links['rating_link'] : '',
					'icon'   => 'M12 2.5l2.9 6 6.6.9-4.8 4.6 1.2 6.5-5.9-3.1-5.9 3.1 1.2-6.5-4.8-4.6 6.6-.9z',
				],
				[
					'group'  => 'more',
					'title'  => 'Buy Us a Coffee',
					'colors' => [ '#ab6bff', '#750bec' ],
					'text'   => 'If the plugin saves you time, a small donation helps us keep improving it.',
					'button' => 'Donate',
					'url'    => 'https://www.paypal.com/donate/?hosted_button_id=K7K8YF4U3SCNQ',
					'icon'   => 'M17 8h1a4 4 0 0 1 0 8h-1M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4zM6 2v2M10 2v2M14 2v2',
				],
				[
					'group'  => 'more',
					'title'  => 'Hire Us',
					'colors' => [ '#ff7aa8', '#e0316f' ],
					'text'   => 'Need a custom feature, plugin or website? Tell us what you\'re building.',
					'button' => 'See Services',
					'url'    => 'https://www.gsplugins.com/services/',
					'icon'   => 'M4 7h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2zM16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2',
				],
			];

			return array_filter( $cards, function( $card ) {
				return ! empty( $card['url'] );
			} );
		}

		public function display_help_page() {

			?>

			<div class="gs-plugins--list gs-plugins--help">

				<div class="gs-plugins--list_inner">

					<div class="gs-plugins--list_header">

						<div class="gs-plugins--list_logo"><?php $this->get_logo(); ?></div>

						<div class="gs-plugins--list_info">
							<h2 class="gs-plugins--list_brand">GS Plugins</h3>
							<p class="gs-plugins--list_desc">Have a question? Need any help?</p>
						</div>

					</div>

					<?php foreach ( [ 'help' => 'Get help', 'more' => 'More from GS Plugins' ] as $group => $heading ) : ?>
						<section class="gs-plugins--help_group">
							<h3 class="gs-plugins--help_title"><?php echo esc_html( $heading ); ?></h3>
							<div class="gs-plugins--help_grid">
								<?php foreach ( wp_list_filter( $this->get_help_cards(), [ 'group' => $group ] ) as $card ) : ?>
									<div class="gs-plugins--help_card" style="<?php echo esc_attr( '--help-from:' . $card['colors'][0] . ';--help-to:' . $card['colors'][1] ); ?>">
										<span class="gs-plugins--help_icon">
											<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?php echo esc_attr( $card['icon'] ); ?>"/></svg>
										</span>
										<h4><?php echo esc_html( $card['title'] ); ?></h4>
										<p><?php echo esc_html( $card['text'] ); ?></p>
										<a class="gs-plugins--help_btn<?php echo 'more' === $group ? ' is-secondary' : ''; ?>" href="<?php echo esc_url( $this->tracked_url( $card['url'], 'help-page' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $card['button'] ); ?></a>
									</div>
								<?php endforeach; ?>
							</div>
						</section>
					<?php endforeach; ?>

				</div>

			</div>

			<?php

        }

    }
    
}