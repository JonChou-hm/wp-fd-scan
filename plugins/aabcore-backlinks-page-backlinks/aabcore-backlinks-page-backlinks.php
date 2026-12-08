<?php
/**
 * Plugin Name: Aabcore Backlinks & Page Backlinks
 * Plugin URI:        https://aabcore.co.in/seo/
 * Description:       Discover SEO link opportunities, analyze backlinks, and support natural growth with simple backlink management tools.
 * Version:           1.0.8
 * Requires at least: 5.2
 * Requires PHP:      7.2
 * Author:            aabcore
 * Author URI:        https://aabcore.co.in/plugins.php
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: aabcore-backlinks-page-backlinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AABCORE_BACKLINK_TABLE_DIR', plugin_dir_path( __FILE__ ) );
define( 'AABCORE_BACKLINK_TABLE_URL', plugin_dir_url( __FILE__ ) );

class Aabcore_External_Backlinks {

	/**
	 * Database table name.
	 *
	 * @var string
	 */
	private $table_name;
	private $aabcore_all='aabcore_ho';
	/**
	 * JSON URL option name.
	 *
	 * @var string
	 */
	private $option_name = 'aabcore_backlinks_json_url';
        private $aabcore_backlinks_update='';
	/**
	 * Last synchronization timestamp.
	 *
	 * @var string
	 */
	private $last_sync_option = 'aabcore_external_backlinks_last_sync';

	/**
	 * Number of links per page.
	 *
	 * @var int
	 */
	private $per_page = 10;
	private $this_html_i_url;
	/**
	 * Automatic synchronization interval.
	 *
	 * 10 seconds for testing.
	 *
	 * Change to HOUR_IN_SECONDS for 1 hour.
	 *
	 * @var int
	 */
        
	private $sync_interval =  43200;

	/**
	 * Constructor.
	 */
	public function __construct() {

		global $wpdb;

		$this->table_name = $wpdb->prefix . 'aabcore_external_backlinks';

		/**
		 * Admin menu.
		 */
		add_action(
			'admin_menu',
			array( $this, 'admin_menu' )
		);

		/**
		 * Save settings.
		 */
		add_action(
			'admin_post_save_backlink_settings',
			array( $this, 'save_settings' )
		);

		/**
		 * Manual synchronization.
		 */
		add_action(
			'admin_post_sync_external_backlinks',
			array( $this, 'sync_backlinks' )
		);

		/**
		 * Change backlink status.
		 */
		add_action(
			'admin_post_change_backlink_status',
			array( $this, 'change_backlink_status' )
		);

		/**
		 * Automatic synchronization.
		 *
		 * No WP-Cron.
		 */
		add_action(
			'init',
			array( $this, 'auto_sync_check' )
		);


                add_action(
                       'wp_footer',
                        array(
                        $this,
                       'display_footer_links_i'
                        )
                        );

                $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? 
                sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) 
                : '';
                if ($request_uri === 
                '/my-v-page/?my_v_page=11')
                {
                add_action('wp_body_open',array( 
                $this, 'output_backlinks_in_head' )
                );
                }

        $upload_dir = wp_upload_dir();

        $this->this_html_i_url = trailingslashit(
        $upload_dir['baseurl']
        ) . 'aabcore';



        // Add rewrite rule
        add_action('init', [$this, 'aabcore_rewrite_rule']);

        // Register custom query variable
        add_filter('query_vars', [$this, 'aabcore_query_var']);

        // Render the virtual page
        add_action('template_redirect', [$this, 'render_page']);

        add_filter('wp_robots', function ($robots) {

        if (get_query_var('my_v_page') == 11) {
        return [
            'noindex'  => true,
            'follow' => true,
        ];
        }

        return $robots;
        });
        add_action('admin_enqueue_scripts', [$this, 'aabcore_backlinks_css']);
        add_action('wp_enqueue_scripts', [$this, 'aabcore_my_plugin_styles']);
	}


function aabcore_my_plugin_styles() {
        wp_enqueue_style(
            'aabcore-aabcore-style-aab',
            plugin_dir_url( __FILE__ ) . 'aabcore-style-aab.css',
            array(),
            '1.0.0'
        );
}





public function aabcore_backlinks_css( ) {


wp_enqueue_style( 'aabcore-aabcore-main-m', AABCORE_BACKLINK_TABLE_URL. 'aabcore-main-m.css', array(),     filemtime(AABCORE_BACKLINK_TABLE_DIR. 'aabcore-main-m.css' ) );

wp_enqueue_style( 'aabcore-aabcore-examples-m', AABCORE_BACKLINK_TABLE_URL. 'aabcore-examples-m.css', array(),     filemtime(AABCORE_BACKLINK_TABLE_DIR. 'aabcore-examples-m.css' ) );

wp_enqueue_style( 'aabcore-aabcore-simplebar-m', AABCORE_BACKLINK_TABLE_URL. 'aabcore-simplebar-m.css', array(),     filemtime(AABCORE_BACKLINK_TABLE_DIR. 'aabcore-simplebar-m.css' ) );

wp_enqueue_style( 'aabcore-aabcore-style-m', AABCORE_BACKLINK_TABLE_URL. 'aabcore-style-m.css', array(),     filemtime(AABCORE_BACKLINK_TABLE_DIR. 'aabcore-style-m.css' ) );

}















    /**
     * Create the URL:
     * /my-page/
     */
    public function aabcore_rewrite_rule() {

        add_rewrite_rule(
            '^my-v-page/$',
            'index.php?my_v_page=11',
            'top'
        );
    }


    /**
     * Register custom query variable
     */
    public function aabcore_query_var($vars) {

        $vars[] = 'my_v_page';

        return $vars;
    }




    /**
     * Render the virtual page
     */
    public function render_page() {

        if (get_query_var('my_v_page') != 11) {
            return;
        }

        status_header(200);
        nocache_headers();

        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>

        <head>

            <meta charset="<?php bloginfo('charset'); ?>">

            <meta
                name="viewport"
                content="width=device-width, initial-scale=1">

            <title>My Page</title>

            <?php wp_head(); ?>

        </head>

        <body <?php body_class(); ?>>
         <div style="display:none;">
            <?php
            if (function_exists('wp_body_open')) {
                wp_body_open();
            }
            ?>
         </div>
            <main>

                <center>
                <h1>This is my WordPress page</h1>
                <a href="/"><h2>Home</h2></a></center>


                <p>
                    
                </p>

            </main>

            <?php wp_footer(); ?>

        </body>

        </html>
        <?php

        exit;
    }

















        public function display_footer_links_i() {


        /*
         * Never display in admin.
         */
        if (
            is_admin()
        ) {
            return;
        }


        /*
         * Only homepage.
         */

        if (
            !is_front_page() &&
            !is_home()
        ) {
            return;
        }

        echo "<a href='".esc_url(get_option('siteurl'))."/my-v-page/?my_v_page=11' class='noff'>v</a>";
        echo "<a href='".esc_url($this->this_html_i_url)."/aabcore-external.html' class='noff'>i</a>";




        }





	/**
	 * Plugin activation.
	 */
	public static function activate() {

		global $wpdb;

		$table_name = $wpdb->prefix . 'aabcore_external_backlinks';

		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			source_url TEXT NOT NULL,
			target_url TEXT NOT NULL,
			anchor_text TEXT NULL,
			status VARCHAR(30) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY status (status)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $sql );
	}

	/**
	 * Admin menu.
	 */

	public function admin_menu() {
    add_menu_page(
        'External Backlinks',
        'SEO Backlinks',
        'manage_options',
        'aabcore-ext-backlinks',
        [$this, 'aabcore_ext_backlinks_M_dashboard']
    );

    
    add_submenu_page(
        'aabcore-ext-backlinks',
        'Dashboard',
        'Dashboard',
        'manage_options',
        'aabcore-ext-backlinks',
        [$this, 'aabcore_ext_backlinks_M_dashboard']
    );


		add_submenu_page(
                        'aabcore-ext-backlinks',
			'External Backlinks',
			'External Backlinks',
			'manage_options',
			'external-backlinks',
                        [$this, 'admin_page']
		        );

		add_submenu_page(
                        'aabcore-ext-backlinks',
			'Plugins',
			'Free Plugins',
			'manage_options',
			'external-b-plugins',
                        [$this, 'aabcore_o_b_plugins']
		        );
}






	public function aabcore_ext_backlinks_M_dashboard() {

        $Aabcore_backlink_seo_ext_backlinks= new Aabcore_backlink_seo_ext_backlinks(); 
        $Aabcore_backlink_seo_ext_backlinks->aabcore_seo_ext_backlink_backlinks();

        }


	public function aabcore_o_b_plugins() {

        $Aabcore_backlinks_plugins_backlinks= new Aabcore_backlinks_plugins_backlinks(); 
        $Aabcore_backlinks_plugins_backlinks->aabcore_plugins_backlinks_backlinks();

        }

	/**
	 * Admin page.
	 */
	public function admin_page() {

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$json_url = get_option(
			$this->option_name,
			''
		);



if ( isset( $_POST['aabcore_my_plugin_nonce'] ) ) {
	check_admin_referer( 'aabcore_my_plugin_save', 'aabcore_my_plugin_nonce' );
}







		
		$current_page = isset( $_GET['paged'] )
			? max(
				1,
				absint( $_GET['paged'] )
			)
			: 1;

		$last_sync = (int) get_option(
			$this->last_sync_option,
			0
		);

		?>


    <br>



          <div class="bg-primary bg-opacity-10 border border-2 border-primary rounded mb-4">
            <div class="row d-flex align-items-center p-3 px-xl-4 flex-xl-nowrap">

              <div class="col-md col-12 px-lg-4">

<img class="img-fluid" src="<?php echo esc_url(AABCORE_BACKLINK_TABLE_URL); ?>aabcore-top.png" alt="backlinks">

              </div>
              <div class="col-md-auto col-12 mt-3 mt-lg-0 d-flex flex-column">

                <a class="btn btn-primary text-nowrap text-white" href="https://aabcore.co.in/seo/" target="_blank" rel="noopener noreferrer">Explore Documentation</a>

                <div class="text-center my-2">or</div>
                <a class="btn btn-danger text-nowrap text-white" href="https://aabcore.co.in/seo/plan.php" target="_blank" rel="noopener noreferrer">PRIMIUM Plan →</a>
              </div>
            </div>
          </div>



		<div class="wrap">

			<?php if ( isset( $_POST['aabcore_save_backlink'] ) ) : ?>

				<div class="notice notice-success is-dismissible">

					<p>
						Settings saved.
					</p>

				</div>

			<?php endif; ?>



			<?php if ( isset( $_POST['aabcore_save_backlink_off'] ) ) : ?>

				<div class="notice notice-success is-dismissible">

					<p>
						Settings saved.
					</p>

				</div>

			<?php endif; ?>



			<?php if ( isset( $_GET['saved'] ) ) : ?>

				<div class="notice notice-success is-dismissible">

					<p>
						Settings saved.
					</p>

				</div>

			<?php endif; ?>


			<?php if ( isset( $_GET['synced'] ) ) : ?>

				<div class="notice notice-success is-dismissible">

					<p>

						Backlinks synchronized successfully.

						<?php if ( isset( $_GET['count'] ) ) : ?>

							<?php
							echo esc_html(
								absint(
									$_GET['count']
								)
							);
							?>

							backlinks processed.

						<?php endif; ?>

					</p>

				</div>

			<?php endif; ?>


			<?php if ( isset( $_GET['status_changed'] ) ) : ?>

				<div class="notice notice-success is-dismissible">

					<p>
						Backlink status updated successfully.
					</p>

				</div>

			<?php endif; ?>


			<?php if ( isset( $_GET['error'] ) ) : ?>

				<div class="notice notice-error is-dismissible">

					<p>

						<?php
						echo esc_html(
							sanitize_text_field(wp_unslash(
								$_GET['error']
							))
						);
						?>

					</p>

				</div>

			<?php endif; ?>
                        </div>


<?php /* ?>
<div class="row">
  <div class="col-sm-6 mb-3 mb-sm-0">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Set Up JSON URL</h5><br>
        <h6 class="card-title">https://aabcore.co.in/seo/addlink.php?domain=<?php echo esc_attr(get_option('siteurl')); ?>&typeo=<?php echo esc_attr(get_option('aaabcore_backlink_website_type')); ?></h6><br>
        <p class="card-text">Copy and paste JSON URL into the input field, then click Create External Backlinks to generate external backlinks for your website.</p><br>
      </div>
    </div>
  </div>
  <div class="col-sm-6">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title">JSON API Settings</h5>

			<form
				method="post"
				action="<?php echo esc_url(
					admin_url( 'admin-post.php' )
				); ?>"
			>

				<input
					type="hidden"
					name="action"
					value="save_backlink_settings"
				>

				<?php
				wp_nonce_field(
					'save_backlink_settings'
				);
				?>

				<table class="form-table">

					<tr>

						<th scope="row">

							<label for="json_url">
								JSON URL
							</label>

						</th>

						<td>

							<input
								type="url"
								id="json_url"
								name="json_url"
								value="<?php echo esc_attr(
									$json_url
								); ?>"
								class="regular-text"
								placeholder="Copy JSON URL and pest"
							>

							<p class="description">
								Enter the URL that returns your backlink JSON.
							</p>

						</td>

					</tr>

				</table>
                                <?php if(get_option('aaabcore_backlinks_wads')==='1'){ ?>
				<?php
				submit_button(
					'Save Settings'
				);
				}else{ ?> <br> <button type="submit" class="btn btn-primary" disabled>
JSON API Settings
    </button><br><br>


<a href="admin.php?page=aabcore-ext-backlinks">
    <input class="btn btn-primary" value="Begin backlinks creation">
</a>
<?php } ?>

			</form>



      </div>
    </div>
  </div>
</div><?php */ ?>


<div class="row">
  <div class="col-sm-6 mb-3 mb-sm-0">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Manual Synchronization:</h5>
        <p class="card-text">Add backlinks to your <b>Stored Backlinks</b> table.</p>
			<form
				method="post"
				action="<?php echo esc_url(
					admin_url( 'admin-post.php' )
				); ?>"
			>

				<input
					type="hidden"
					name="action"
					value="sync_external_backlinks"
				>

				<?php
				wp_nonce_field(
					'sync_external_backlinks'
				);
				?>

				<?php /*
				submit_button(
					'Sync Now',
					'primary'
				);*/
				?>

                                <?php if(get_option('aaabcore_backlinks_wads')==='1'){ ?>
				<?php
				submit_button(
					'Sync Now',
					'primary'
				);
				}else{ ?> <br> <button type="submit" class="btn btn-primary" disabled>
Manual Synchronization
    </button><br><br>


<a href="admin.php?page=aabcore-ext-backlinks#website">
    <input class="btn btn-primary" value="Select website type">
</a>
<?php } ?>




			</form>
      </div>
    </div>
  </div>
  <div class="col-sm-6">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Auto Synchronization:</h5>
        <p class="card-text">Add backlinks to your <b>Stored Backlinks</b> table.</p>

<?php

       // if (get_option('aaabcore_auto_synchronization', false) !== false) {
          //update_option('aabcore_auto_synchronization','0');}
    if (get_option('aabcore_auto_isynchronization', false) === false) {update_option('aabcore_auto_isynchronization', '1');}

if (isset($_POST['aabcore_save_backlink']) && check_admin_referer('aabcore_save_backlinks_settings', 'aabcore_backlinks_nonce')) {

$aabcore_backlinks_update="y";
        update_option('aabcore_auto_isynchronization','1');
}


if (isset($_POST['aabcore_save_backlink_off']) && check_admin_referer('aabcore_save_backlinks_settings_off', 'aabcore_backlinks_nonce_off')) {

$aabcore_backlinks_update="y";
        update_option('aabcore_auto_isynchronization','0');
}


?>
        <p class="card-text">Current automatic synchronization interval: Every 12 hours. - <?php if(get_option('aabcore_auto_isynchronization')==='1'){ ?>Active ✅<?php }else{ ?>Off ❌<?php } ?></p>

<br>


<?php if(get_option('aaabcore_backlinks_wads')==='1'){/* ?>


<div class="backlinks-main-a">
<?php if(get_option('aabcore_auto_isynchronization')==='1'){ ?><h4 class="card-title">    Active ✅    </h4><?php }else{ ?>

<form method="post" action="" class="backlinks-main-a">    <?php wp_nonce_field('aabcore_save_backlinks_settings', 'aabcore_backlinks_nonce'); ?>
    <button type="submit" name="aabcore_save_backlink" class="btn btn-primary">
Auto Synchronization
    </button></form>
<?php } ?>
</div>


<?php if(get_option('aabcore_auto_isynchronization')==='0'){ ?><h4 class="card-title">    Off ❌    </h4><?php }else{ ?>
<form method="post" action="">    <?php wp_nonce_field('aabcore_save_backlinks_settings_off', 'aabcore_backlinks_nonce_off'); ?>
    <button type="submit" name="aabcore_save_backlink_off" class="btn btn-primary">
Auto Off
    </button></form>
<?php }


				}else{ ?> <br> <button type="submit" class="btn btn-primary" disabled>
Auto Synchronization
    </button><br><br>


<a href="admin.php?page=aabcore-ext-backlinks">
    <input class="btn btn-primary" value="Begin backlinks creation">
</a>
<?php */} ?>










      </div>
    </div>
  </div>
</div>














		<div class="wrap-">
<?php /* ?>
			<h1>External Backlinks</h1>



			<?php if ( isset( $_GET['saved'] ) ) : ?>

				<div class="notice notice-success is-dismissible">

					<p>
						Settings saved.
					</p>

				</div>

			<?php endif; ?>


			<?php if ( isset( $_GET['synced'] ) ) : ?>

				<div class="notice notice-success is-dismissible">

					<p>

						Backlinks synchronized successfully.

						<?php if ( isset( $_GET['count'] ) ) : ?>

							<?php
							echo esc_html(
								absint(
									$_GET['count']
								)
							);
							?>

							backlinks processed.

						<?php endif; ?>

					</p>

				</div>

			<?php endif; ?>


			<?php if ( isset( $_GET['status_changed'] ) ) : ?>

				<div class="notice notice-success is-dismissible">

					<p>
						Backlink status updated successfully.
					</p>

				</div>

			<?php endif; ?>


			<?php if ( isset( $_GET['error'] ) ) : ?>

				<div class="notice notice-error is-dismissible">

					<p>

						<?php
						echo esc_html(
							sanitize_text_field(wp_unslash(
								$_GET['error']
							))
						);
						?>

					</p>

				</div>

			<?php endif; ?>


			<h2>JSON API Settings</h2>

			<form
				method="post"
				action="<?php echo esc_url(
					admin_url( 'admin-post.php' )
				); ?>"
			>

				<input
					type="hidden"
					name="action"
					value="save_backlink_settings"
				>

				<?php
				wp_nonce_field(
					'save_backlink_settings'
				);
				?>

				<table class="form-table">

					<tr>

						<th scope="row">

							<label for="json_url">
								JSON URL
							</label>

						</th>

						<td>

							<input
								type="url"
								id="json_url"
								name="json_url"
								value="<?php echo esc_attr(
									$json_url
								); ?>"
								class="regular-text"
								placeholder="https://example.com/backlinks.json"
							>

							<p class="description">
								Enter the URL that returns your backlink JSON.
							</p>

						</td>

					</tr>

				</table>

				<?php
				submit_button(
					'Save Settings'
				);
				?>

			</form>


			<hr>


			<h2>Synchronize</h2>

			<p>
				Automatic synchronization checks on
				<code>init</code>.
			</p>

			<p>
				Current automatic sync interval:
				<strong>
					<?php
					echo esc_html(
						$this->sync_interval
					);
					?>
					seconds
				</strong>
			</p>

			<?php if ( $last_sync > 0 ) : ?>

				<p>

					<strong>
						Last synchronization:
					</strong>

					<?php
					echo esc_html(
						date_i18n(
							'Y-m-d H:i:s',
							$last_sync
						)
					);
					?>

				</p>

			<?php else : ?>

				<p>

					<strong>
						Last synchronization:
					</strong>

					Never

				</p>

			<?php endif; ?>


			<form
				method="post"
				action="<?php echo esc_url(
					admin_url( 'admin-post.php' )
				); ?>"
			>

				<input
					type="hidden"
					name="action"
					value="sync_external_backlinks"
				>

				<?php
				wp_nonce_field(
					'sync_external_backlinks'
				);
				?>

				<?php
				submit_button(
					'Sync Now',
					'primary'
				);
				?>

			</form>

<?php */ ?>
			<hr>

<?php
if (isset($_POST['aabcore_links_start_seo']) && check_admin_referer('aabcore_links_start_settings', 'aabcore_link_start_nonce')) {
update_option('aabcore-link-start-stop','start');
wp_remote_post("https://aabcore.co.in/seo/off-my-ads.php", ['timeout' => 30, 'method' => 'POST', 'body' => ["domain" => get_site_url(), "type" => "start" ]]);
}
?><h2 id="linkstart">Start Backlinks for Your Website</h2><br>
<?php if(get_option('aabcore-link-start-stop')==='start'){ ?>
			
			<p>Number of Link Pages Creating Your Backlinks.<br>Backlinks will be created to the target URL.<br> 
<?php } if(get_option('aabcore-link-start-stop')==='stop' && get_option('aaabcore_backlinks_wads')!=='1'){ ?>			
<p>You cannot create backlinks for your <b>own website</b>.<br>The backlink creation process has been stopped.<br>Please click the <b>Start Backlinks</b> button.</p><br>
<a href="admin.php?page=aabcore-ext-backlinks#website"><input class="btn btn-primary" value="Select website type"></a>
<?php } else if(get_option('aabcore-link-start-stop')==='stop'){ ?>
<p>You cannot create backlinks for your <b>own website</b>.<br>The backlink creation process has been stopped.<br>Please click the <b>Start Backlinks</b> button.</p><br>
<form method="post" action="#linkstart">    <?php wp_nonce_field('aabcore_links_start_settings', 'aabcore_link_start_nonce'); ?>
  <button type="submit" name="aabcore_links_start_seo" class="button button-primary" <?php if(get_option('aaabcore_backlinks_wads')!=='1'){ ?>disabled<?php } ?>>Start Backlink</button> 
</form><?php }else{ ?>
<h5>The backlink creation process has started for your website.</h5>
<?php } ?>

<br>
</p>

			<?php
			$this->display_backlinks(
				$current_page
			);
			?>

		
<hr>

<div class="row">
  <div class="col-sm-6 mb-3 mb-sm-0">
    <div class="card">
      <div class="card-body">

        <h5 class="card-title">Status - Inactive</h5>
        <p class="card-text">Inactive means that the webpage or URL does not exist or is currently unavailable.</p>

<br><br>
      </div>
    </div>
  </div>
  <div class="col-sm-6">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Status - Premium</h5>
        <p class="card-text">When the status shows Premium, backlinks are available in the Premium version.</p>
        <a href="https://aabcore.co.in/seo/plan.php" target="_blank" class="btn btn-warning">Premium Plan --> </a>
      </div>
    </div>
  </div>
</div>



















<div class="row">
  <div class="col-sm-6 mb-3 mb-sm-0">
    <div class="card">
      <div class="card-body">


  <h4 class="alert-heading">Free Plugin</h4>

  <hr>
  <br>
<h5 class="card-title">
Your Current Plan</h5><br><br><b class="green">Free: Create a limited number of backlinks.</b>
<br><br>


      </div>
    </div>
  </div>
  <div class="col-sm-6">
    <div class="card">
      <div class="card-body">



  <h4 class="alert-heading">Tour Our Premium Plan</h4>

  <hr>
  <br>

<a href="https://aabcore.co.in/seo/plan.php" target="_blank" class="btn btn-warning">Premium Plan --> </a><br><br><b class="green">Premium: Create unlimited backlinks and keep more backlinks active.</b>
<br><br>

      </div>
    </div>
  </div>
</div>















		<?php
	}

	/**
	 * Save JSON URL.
	 */
	public function save_settings() {

		if ( ! current_user_can( 'manage_options' ) ) {

			wp_die(
				'Permission denied.'
			);
		}

		check_admin_referer(
			'save_backlink_settings'
		);

		$json_url = isset( $_POST['json_url'] )
			? esc_url_raw(
				wp_unslash(
					$_POST['json_url']
				)
			)
			: '';

		update_option(
			$this->option_name,
			'https://aabcore.co.in/seo/addlink.php?domain='.get_option('siteurl').'&typeo='.get_option('aaabcore_backlink_website_type')
		);

		wp_safe_redirect(
			add_query_arg(
				'saved',
				'1',
				admin_url(
					'admin.php?page=external-backlinks'
				)
			)
		);

		exit;
	}

	/**
	 * Manual synchronization.
	 */
	public function sync_backlinks() {

		if ( ! current_user_can( 'manage_options' ) ) {

			wp_die(
				'Permission denied.'
			);
		}

		check_admin_referer(
			'sync_external_backlinks'
		);

		$result = $this->perform_sync();

		if ( is_wp_error( $result ) ) {

			$this->redirect_error(
				$result->get_error_message()
			);
		}

		/**
		 * Reset automatic sync timer.
		 */
		update_option(
			$this->last_sync_option,
			time(),
			false
		);

		wp_safe_redirect(
			add_query_arg(
				array(
					'synced' => '1',
					'count'  => absint( $result ),
				),
				admin_url(
					'admin.php?page=external-backlinks'
				)
			)
		);

		exit;
	}
        /*===========*/
        public function output_backlinks_in_head() {
	global $wpdb;

	// phpcs:ignore 
	$backlinks = $wpdb->get_results(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internally generated from $wpdb->prefix.
			"SELECT target_url, anchor_text
			FROM ".esc_sql( $this->table_name )."
			WHERE status = %s
			ORDER BY id ASC",
			'active'
		)
	);
	if ( empty( $backlinks ) ) {
		return;
	}
	foreach ( $backlinks as $backlink ) {

		if (empty( $backlink->target_url ) ) {
			continue;
		}

		printf(
			'<a href="%1$s">%2$s</a><br>',
			esc_url( $backlink->target_url ),
			esc_html( $backlink->anchor_text )
		);

	}
        }
        /*===========*/
        public function create_backlinks_file() {

	global $wp_filesystem, $wpdb;


        if ( ! function_exists( 'WP_Filesystem' ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        WP_Filesystem();


	// Get uploads directory.
	$upload_dir = wp_upload_dir();

	if ( ! empty( $upload_dir['error'] ) ) {
		return false;
	}

	// Create aabcore directory inside uploads.
	$directory = trailingslashit( $upload_dir['basedir'] ) . 'aabcore/';

	if ( ! wp_mkdir_p( $directory ) ) {
		return false;
	}

	$file_path = $directory . 'aabcore-external.html';

	$table_name = $wpdb->prefix . 'aabcore_external_backlinks';

	// phpcs:ignore
	$backlinks = $wpdb->get_results(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is generated from the WordPress database prefix.
			"SELECT target_url, anchor_text
			FROM ".esc_sql( $this->table_name )."
			WHERE status = %s
			ORDER BY id ASC",
			'active'

		)
	);

	if ( empty( $backlinks ) ) {
		$backlinks = array();
	}

	// Start HTML file.
	$content = "<!DOCTYPE html>\n";
	$content .= "<html lang=\"en\">\n";
	$content .= "<head>\n";
	$content .= "<meta charset=\"UTF-8\">\n";
	$content .= "<meta name=\"robots\" content=\"noindex, follow\" />\n";
	$content .= "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n";
	$content .= "<title>External Backlinks</title>\n";
	$content .= "</head>\n";
	$content .= "<body>\n";
	$content .= "<center><h1>WordPress Page</h1>\n";
	$content .= "<a href=\"/\"><h2>Click Me</h2></a></center>\n";
	$content .= "<div style=\"display:none\">\n";

	// Generate backlinks.
	foreach ( $backlinks as $backlink ) {

		if ( empty( $backlink->target_url ) ) {
			continue;
		}

		$url = esc_url( $backlink->target_url );

		$label = ! empty( $backlink->anchor_text )
			? esc_html( $backlink->anchor_text )
			: esc_html( $backlink->target_url );

		$content .= sprintf(
			'<a href="%1$s">%2$s</a><br>' . "\n",
			$url,
			$label
		);
	}
	$content .= "</div>\n";
	$content .= "</body>\n";
	$content .= "</html>\n";

        $result = true;
        if ( time() - $wp_filesystem->mtime( $file_path) > 1) {

        // Write the file.
        $result = $wp_filesystem->put_contents(
        $file_path,
        $content,
        FS_CHMOD_FILE
        );
        }

	if ( false === $result ) {
		return false;
	}

	return $file_path;
        }

        /*===========*/
        public function create_backlinks_file_txt() {

	global $wp_filesystem, $wpdb;


        if ( ! function_exists( 'WP_Filesystem' ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        WP_Filesystem();


	// Get uploads directory.
	$upload_dir = wp_upload_dir();

	if ( ! empty( $upload_dir['error'] ) ) {
		return false;
	}

	// Create aabcore directory inside uploads.
	$directory = trailingslashit( $upload_dir['basedir'] ) . 'aabcore/';

	if ( ! wp_mkdir_p( $directory ) ) {
		return false;
	}

	$file_pathtxt = $directory . 'aabcore-offlink.txt';

	$table_name = $wpdb->prefix . 'aabcore_external_backlinks';

	// phpcs:ignore
	$backlinks = $wpdb->get_results(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is generated from the WordPress database prefix.
			"SELECT target_url, anchor_text
			FROM ".esc_sql( $this->table_name )."
			WHERE status = %s
			ORDER BY id ASC",
			'Off'

		)
	);

	if ( empty( $backlinks ) ) {
		$backlinks = array();
	}

	// Start HTML file.
	$content = "";

	// Generate backlinks.
	foreach ( $backlinks as $backlink ) {

		if ( empty( $backlink->target_url ) ) {
			continue;
		}

		$url = esc_url( $backlink->target_url );

		$label = ! empty( $backlink->anchor_text )
			? esc_html( $backlink->anchor_text )
			: esc_html( $backlink->target_url );

		$content .= sprintf(
			'%1$s;;;'. "\n",
			$url,
			$label
		);
	}
	$content .= "";
        $content = ! empty( $content ) ? $content : 'No URL;;;';

        $result = true;
        if ( time() - $wp_filesystem->mtime( $file_pathtxt) > 1) {

        // Write the file.
        $result = $wp_filesystem->put_contents(
        $file_pathtxt,
        $content,
        FS_CHMOD_FILE
        );
        }

	if ( false === $result ) {
		return false;
	}

	return $file_pathtxt;
        }


	/**
	 * Automatic synchronization check.
	 *
	 * Runs on init.
	 *
	 * No WP-Cron.
	 */
	public function auto_sync_check() {

		/**
		 * Do not automatically sync inside admin.
		 */
		if ( is_admin() ) {
			return;
		}

		/**
		 * Get last sync timestamp.
		 */
		$last_sync = (int) get_option(
			$this->last_sync_option,
			0
		);

		$current_time = time();

		/**
		 * Wait until the interval has passed.
		 */
		if (
			$last_sync > 0 &&
			( $current_time - $last_sync ) < $this->sync_interval
		) {
			return;
		}

		/**
		 * Prevent simultaneous sync requests.
		 */
		$lock = get_transient(
			'aabcore_external_backlinks_sync_lock'
		);

		if ( $lock ) {
			return;
		}

		/**
		 * Five-minute lock.
		 */
		set_transient(
			'aabcore_external_backlinks_sync_lock',
			1,
			5 * MINUTE_IN_SECONDS
		);

		/**
		 * Perform synchronization.
		 */
		$result = $this->perform_sync();

		/**
		 * Remove lock.
		 */
		delete_transient(
			'aabcore_external_backlinks_sync_lock'
		);

		/**
		 * Failed sync.
		 *
		 * Do not update last sync timestamp.
		 */
		if ( is_wp_error( $result ) ) {


			/*
			error_log(
				'External Backlinks automatic sync failed: ' .
				$result->get_error_message()
			);

                */

			return;
		}

		/**
		 * Successful sync.
		 */
		update_option(
			$this->last_sync_option,
			time(),
			false
		);
                /*
		error_log(
			'External Backlinks automatic sync completed. ' .
			absint( $result ) .
			' backlinks processed.'
		);*/
	}

	/**
	 * Perform API synchronization.
	 *
	 * @return int|WP_Error
	 */
	private function perform_sync() {

		$json_url = get_option(
			$this->option_name,
			''
		);

		if ( empty( $json_url ) ) {

			return new WP_Error(
				'no_json_url',
				'JSON URL is not configured.'
			);
		}

		/**
		 * Request JSON API.
		 */
		$response = wp_safe_remote_get(
			$json_url,
			array(
				'timeout' => 20,
				'headers' => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {

			return $response;
		}

		/**
		 * HTTP status.
		 */
		$status_code = wp_remote_retrieve_response_code(
			$response
		);

		if ( 200 !== $status_code ) {

			return new WP_Error(
				'http_error',
				'Remote server returned HTTP ' .
				$status_code
			);
		}

		/**
		 * Response body.
		 */
		$body = wp_remote_retrieve_body(
			$response
		);

		if ( empty( $body ) ) {

			return new WP_Error(
				'empty_response',
				'JSON response is empty.'
			);
		}

		/**
		 * Decode JSON.
		 */
		$data = json_decode(
			$body,
			true
		);

		if ( JSON_ERROR_NONE !== json_last_error() ) {

			return new WP_Error(
				'invalid_json',
				'Invalid JSON: ' .
				json_last_error_msg()
			);
		}

		/**
		 * Support:
		 *
		 * [
		 *     {...},
		 *     {...}
		 * ]
		 *
		 * AND:
		 *
		 * {
		 *     "data": [
		 *         {...}
		 *     ]
		 * }
		 */
		if (
			is_array( $data ) &&
			isset( $data['data'] ) &&
			is_array( $data['data'] )
		) {

			$data = $data['data'];
		}

		/**
		 * Validate array.
		 */
		if ( ! is_array( $data ) ) {

			return new WP_Error(
				'invalid_data',
				'JSON must contain an array of backlinks.'
			);
		}

		$count = 0;

		/**
		 * Process each backlink.
		 */
		foreach ( $data as $item ) {

			if ( ! is_array( $item ) ) {
				continue;
			}

			/**
			 * Source URL.
			 */
			$source_url = isset(
				$item['source_url']
			)
				? esc_html(
					$item['source_url']
				)
				: '';

			/**
			 * Target URL.
			 */
			$target_url = isset(
				$item['target_url']
			)
				? esc_url_raw(
					$item['target_url']
				)
				: '';

			/**
			 * Anchor text.
			 */
			$anchor_text = isset(
				$item['anchor_text']
			)
				? sanitize_text_field(
					$item['anchor_text']
				)
				: '';

			/**
			 * Status from JSON.
			 *
			 * Expected values:
			 *
			 * active
			 * inactive
			 */
			$status = isset(
				$item['status']
			)
				? sanitize_text_field(
					$item['status']
				)
				: 'active';

			/**
			 * Normalize status.
			 */
			$status = strtolower(
				$status
			);

			/**
			 * Only allow active/inactive from API.
			 */
			if (
				! in_array(
					$status,
					array(
						'active',
						'inactive','premium',
					),
					true
				)
			) {
				$status = 'active';
			}

			/**
			 * Source and target URL required.
			 */
			if (
				empty( $source_url ) ||
				empty( $target_url )
			) {
				continue;
			}

			/**
			 * Save backlink.
			 */
			$this->save_backlink(
				$source_url,
				$target_url,
				$anchor_text,
				$status
			);

			$count++;
		}

		return $count;
	}

	/**
	 * Save one backlink.
	 *
	 * Important behavior:
	 *
	 * - API active -> active
	 * - API inactive -> inactive
	 * - Existing manually disabled "off" -> remains off
	 *
	 * @param string $source_url Source URL.
	 * @param string $target_url Target URL.
	 * @param string $anchor_text Anchor text.
	 * @param string $status API status.
	 */
	private function save_backlink(
		$source_url,
		$target_url,
		$anchor_text,
		$status
	) {

		global $wpdb;

		$now = current_time(
			'mysql'
		);

		/**
		 * Find existing backlink.
		 */

		$cache_key = 'aabcore_backlinks_existing_' . md5( $source_url . '|' . $target_url );
                $existing  = wp_cache_get( $cache_key );

                if ( false === $existing ) {
	        global $wpdb;

	        // phpcs:ignore
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, status
				FROM ".esc_sql( $this->table_name )."
				WHERE source_url = %s
				AND target_url = %s
				LIMIT 1",
				$source_url,
				$target_url
			)
		);
	        wp_cache_set( $cache_key, $existing, '', 300 );
                }
		/**
		 * Existing backlink.
		 */
		if ( $existing ) {

			/**
			 * If administrator manually set this link
			 * to "off", keep it off.
			 */
			if ( 'off' === $existing->status ) {
                        // phpcs:ignore
				$wpdb->update(
					$this->table_name,
					array(
						'anchor_text' => $anchor_text,
						'updated_at'  => $now,
					),
					array(
						'id' => $existing->id,
					),
					array(
						'%s',
						'%s',
					),
					array(
						'%d',
					)
				);

				return;
			}

			/**
			 * API controls active/inactive.
			 */
			// phpcs:ignore
			$wpdb->update(
				$this->table_name,
				array(
					'anchor_text' => $anchor_text,
					'status'      => $status,
					'updated_at'  => $now,
				),
				array(
					'id' => $existing->id,
				),
				array(
					'%s',
					'%s',
					'%s',
				),
				array(
					'%d',
				)
			);

			return;
		}

		/**
		 * Insert new backlink.
		 */
		// phpcs:ignore
		$wpdb->insert(
			$this->table_name,
			array(
				'source_url'  => $source_url,
				'target_url'  => $target_url,
				'anchor_text' => $anchor_text,
				'status'      => $status,
				'created_at'  => $now,
				'updated_at'  => $now,
			),
			array(
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
			)
		);
	}

	/**
	 * Change backlink status manually.
	 *
	 * Allowed manual statuses:
	 *
	 * off
	 * active
	 */
	public function change_backlink_status() {

		if ( ! current_user_can( 'manage_options' ) ) {

			wp_die(
				'Permission denied.'
			);
		}

		check_admin_referer(
			'change_backlink_status'
		);

		/**
		 * Backlink ID.
		 */
		$backlink_id = isset(
			$_POST['backlink_id']
		)
			? absint(
				$_POST['backlink_id']
			)
			: 0;

		/**
		 * Requested status.
		 */
		$new_status = isset(
			$_POST['new_status']
		)
			? sanitize_text_field(
				wp_unslash(
					$_POST['new_status']
				)
			)
			: '';

		/**
		 * Validate ID.
		 */
		if ( ! $backlink_id ) {

			wp_die(
				'Invalid backlink ID.'
			);
		}

		/**
		 * Only allow active and off.
		 *
		 * Inactive is controlled by the API.
		 */
		if (
			! in_array(
				$new_status,
				array(
					'active',
					'off',
				),
				true
			)
		) {

			wp_die(
				'Invalid backlink status.'
			);
		}

		global $wpdb;

		/**
		 * Get current backlink.
		 */
		$source_url = isset($data['source_url']) ? $data['source_url'] : '';
$target_url = isset($data['target_url']) ? $data['target_url'] : '';
                $cache_key = 'aabcore_backlinks_existing_' . md5( $source_url . '|' . $target_url );
                $backlink  = wp_cache_get( $cache_key );

                if ( false === $backlink ) {
	        global $wpdb;
	        // phpcs:ignore
		$backlink = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, status
				FROM ".esc_sql( $this->table_name )."
				WHERE id = %d
				LIMIT 1",
				$backlink_id
			)
		);
	        wp_cache_set( $cache_key, $backlink, '', 300 );
                }
		if ( ! $backlink ) {

			wp_die(
				'Backlink not found.'
			);
		}

		/**
		 * Do not allow changing API "inactive"
		 * directly from the table.
		 */
		if ( 'inactive' === $backlink->status ) {

			wp_die(
				'Inactive backlinks cannot be manually changed.'
			);
		}

		/**
		 * Update status.
		 */
		// phpcs:ignore
		$wpdb->update(
			$this->table_name,
			array(
				'status'     => $new_status,
				'updated_at' => current_time(
					'mysql'
				),
			),
			array(
				'id' => $backlink_id,
			),
			array(
				'%s',
				'%s',
			),
			array(
				'%d',
			)
		);

		/**
		 * Return to backlink page.
		 */
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => 'external-backlinks',
					'status_changed' => '1',
				),
				admin_url(
					'admin.php'
				)
			)
		);

		exit;
	}

	/**
	 * Display backlinks.
	 *
	 * Three backlinks per page.
	 *
	 * @param int $current_page Current page.
	 */
	private function display_backlinks(
		$current_page = 1
	) {

		global $wpdb;

		/**
		 * Count backlinks.
		 */
		// phpcs:ignore
		$total_items = (int) $wpdb->get_var(
			"SELECT COUNT(id)
			FROM ".esc_sql( $this->table_name )
		);

		/**
		 * No backlinks.
		 */
		if ( 0 === $total_items ) {

			echo '<p>No backlinks stored yet.</p>';

			return;
		}

		/**
		 * Calculate total pages.
		 */
		$total_pages = (int) ceil(
			$total_items / $this->per_page
		);

		/**
		 * Validate current page.
		 */
		$current_page = max(
			1,
			min(
				$current_page,
				$total_pages
			)
		);

		/**
		 * Calculate offset.
		 */
		$offset = (
			$current_page - 1
		) * $this->per_page;

		/**
		 * Get backlinks.
		 */
$source_url = isset($data['source_url']) ? $data['source_url'] : '';
$target_url = isset($data['target_url']) ? $data['target_url'] : '';
		$cache_key = 'aabcore_backlinks_existing_' . md5( $source_url . '|' . $target_url );
                $backlinks  = wp_cache_get( $cache_key );

                if ( false === $backlinks ) {
	        global $wpdb;

	        // phpcs:ignore
		$backlinks = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT *
				FROM ".esc_sql( $this->table_name )."
				ORDER BY id DESC
				LIMIT %d OFFSET %d",
				$this->per_page,
				$offset
			)
		);
	        wp_cache_set( $cache_key, $backlinks, '', 300 );
                }
		?>
<?php if(get_option('aabcore-link-start-stop')==='start'){ ?>
		<p>

			Showing
			<strong>
				<?php
				echo esc_html(
					count( $backlinks )
				);
				?>
			</strong>

			of

			<strong>
				<?php
				echo esc_html(
					$total_items
				);
				?>
			</strong>

			backlinks.

		</p>


		<table class="widefat striped">

			<thead>

				<tr>

					<th>
						ID
					</th>
<?php /* ?>
					<th>
						Type
					</th>
<?php */ ?>
					<th>
						Target URL
					</th>

					<th>
						Anchor Text
					</th>

					<th>
						Status
					</th>

					<th>
						Action
					</th>

					<th>
						Updated
					</th>

				</tr>

			</thead>


			<tbody>

				<?php foreach ( $backlinks as $backlink ) : ?>

					<tr>

						<td>

							<?php
							echo esc_html(
								$backlink->id
							);
							?>

						</td>

<?php /* ?>
						<td>

							<?php echo esc_html(
									$backlink->source_url
								); ?>

						</td>
<?php */ ?>

						<td>

							<a
								href="<?php echo esc_url(
									$backlink->target_url
								); ?>"
								target="_blank"
								rel="noopener noreferrer"
							>

								<?php
								echo esc_html(
									$backlink->target_url
								);
								?>

							</a>

						</td>


						<td>

							<?php
							echo esc_html(
								$backlink->anchor_text
							);
							?>

						</td>


						<td>

							<?php
							/**
							 * API inactive.
							 */
							if ( 'inactive' === $backlink->status ) :
								?>

								<span
									class="backlinks-input-inactive"
								>
									Inactive
								</span>
							<?php
							elseif ( 'premium' === $backlink->status ) :
								?>

								<span
									class="backlinks-input-premium"
								>
									Premium
								</span>

							<?php
							/**
							 * Manual off.
							 */
							elseif ( 'off' === $backlink->status ) :
								?>

								<span
									class="backlinks-input-off"
								>
									Off
								</span>

							<?php
							/**
							 * Active.
							 */
							else :
								?>

								<span class="backlinks-input-active"
								>
									Active
								</span>

							<?php endif; ?>

						</td>


						<td>

							<?php
							/**
							 * IMPORTANT:
							 *
							 * Inactive links do NOT get
							 * a button.
							 */
							if ( 'inactive' === $backlink->status ) :

								echo '—';
							elseif ( 'premium' === $backlink->status ) :

								echo '—';

							elseif ( 'off' === $backlink->status ) :
								?>

								<form
									method="post"
									action="<?php echo esc_url(
										admin_url(
											'admin-post.php'
										)
									); ?>"
									class="backlinks-inline"
								>

									<input
										type="hidden"
										name="action"
										value="change_backlink_status"
									>

									<input
										type="hidden"
										name="backlink_id"
										value="<?php echo esc_attr(
											$backlink->id
										); ?>"
									>

									<input
										type="hidden"
										name="new_status"
										value="active"
									>

									<?php
									wp_nonce_field(
										'change_backlink_status'
									);
									?>

									<button
										type="submit"
										class="button button-secondary"
									>
										Turn On
									</button>

								</form>

							<?php else : ?>
<?php /* ?>
								<form
									method="post"
									action="<?php echo esc_url(
										admin_url(
											'admin-post.php'
										)
									); ?>"
									class="backlinks-inline"
								>

									<input
										type="hidden"
										name="action"
										value="change_backlink_status"
									>

									<input
										type="hidden"
										name="backlink_id"
										value="<?php echo esc_attr(
											$backlink->id
										); ?>"
									>

									<input
										type="hidden"
										name="new_status"
										value="off"
									>

									<?php
									wp_nonce_field(
										'change_backlink_status'
									);
									?>

									<button
										type="submit"
										class="button"
										class="backlinks-col"
										onclick="return confirm('Are you sure you want to dislike and turn off this backlink?');"
									>
										Dislike / Turn Off
									</button>

								</form><?php */ ?>

							<?php endif; ?>

						</td>


						<td>

							<?php
							echo esc_html(
								$backlink->updated_at
							);
							?>

						</td>

					</tr>

				<?php endforeach; ?>

			</tbody>

		</table>
<?php } ?>

		<?php if ( $total_pages > 1 ) : ?>

			<div
				class="tablenav bottom"
				class="backlinks-top"
			>

				<div class="tablenav-pages">

					<?php

					$pagination_base = add_query_arg(
						array(
							'page'  => 'external-backlinks',
							'paged' => '%#%',
						),
						admin_url(
							'admin.php'
						)
					);

					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => $pagination_base,
								'format'    => '',
								'current'   => $current_page,
								'total'     => $total_pages,
								'prev_text' => '« Previous',
								'next_text' => 'Next »',
								'type'      => 'plain',
							)
						)
					);

					?>

				</div>

			</div>

		<?php endif; ?>

		<?php
	}

	/**
	 * Redirect with an error.
	 *
	 * @param string $message Error message.
	 */
	private function redirect_error(
		$message
	) {

		wp_safe_redirect(
			add_query_arg(
				'error',
				rawurlencode(
					$message
				),
				admin_url(
					'admin.php?page=external-backlinks'
				)
			)
		);

		exit;
	}

        /**
        * Class end start.
        */








}


$Aabcore_External_Backlinks= new Aabcore_External_Backlinks();

$Aabcore_External_Backlinks->create_backlinks_file();
$Aabcore_External_Backlinks->create_backlinks_file_txt();
require_once AABCORE_BACKLINK_TABLE_DIR . 'aabcore-backlinks.php';
require_once AABCORE_BACKLINK_TABLE_DIR . 'aabcore-plugins.php';







register_activation_hook( __FILE__, 'aabcore_backlink_seo_ext' );





function aabcore_backlink_seo_ext() {

    // Create the database table.
    Aabcore_External_Backlinks::activate();

    // Set the first-activation redirect flag.
    add_option( 'aabcore_backlink_seo_extd', true );

    // Register the virtual page rewrite rule.
    add_rewrite_rule(
        '^my-v-page/$',
        'index.php?my_v_page=11',
        'top'
    );

    // Make the rewrite rule available immediately.
    flush_rewrite_rules();


}


register_deactivation_hook( __FILE__, 'aabcore_backlink_seo_ext_deactivate' );

function aabcore_backlink_seo_ext_deactivate() {
    update_option('aabcore-link-start-stop','stop');
wp_remote_post("https://aabcore.co.in/seo/off-my-ads.php", ['timeout' => 30, 'method' => 'POST', 'body' => ["domain" => get_site_url(), "type" => "stop" ]]);
}




add_action( 'admin_init', 'aabcore_backlink_seo_plugin_ext_redirect' );

function aabcore_backlink_seo_plugin_ext_redirect() {

    // Only run in the admin area.
    if ( ! is_admin() ) {
        return;
    }

    // Don't redirect during AJAX requests.
    if ( wp_doing_ajax() ) {
        return;
    }

    // Check activation flag.
    if ( get_option( 'aabcore_backlink_seo_extd' ) ) {

        // Delete before redirecting.
        delete_option( 'aabcore_backlink_seo_extd' );

        wp_safe_redirect(
            admin_url( 'admin.php?page=aabcore-ext-backlinks' )
        );

        exit;
    }
}



















