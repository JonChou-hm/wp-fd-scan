<?php
/**
 * Sidrena source file.
 *
 * @package Sidrena
 * @author brendigo
 * @link https://brendigo.com/sidrene-cijene/
 * @see https://brendigo.com/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Sidrena_Admin {
	private static $instance;
	private $main_assets_enqueued = false;
	private $editor_assets_enqueued = false;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function hooks() {
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		// Defensive second chance: some admin routers/plugins alter the hook suffix.
		// admin_print_styles runs before WordPress prints the style queue, so the
		// Sidrena runtime CSS can still be enqueued without inline CSS.
		add_action( 'admin_print_styles', array( $this, 'ensure_assets' ), 1 );
		add_filter( 'admin_body_class', array( $this, 'admin_body_class' ) );
		add_action( 'admin_post_sidrena_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_sidrena_save_locations', array( $this, 'save_locations' ) );
		add_action( 'admin_post_sidrena_generate', array( $this, 'generate' ) );
		add_action( 'admin_post_sidrena_export_archive_index', array( $this, 'export_archive_index' ) );
		add_action( 'admin_post_sidrena_export_price_history', array( $this, 'export_price_history' ) );
		add_action( 'admin_post_sidrena_create_public_page', array( $this, 'create_public_page' ) );
		add_action( 'admin_post_sidrena_check_public_access', array( $this, 'check_public_access' ) );

		if ( Sidrena_Utils::is_woocommerce_active() ) {
			add_action( 'admin_post_sidrena_import_anchor', array( $this, 'import_anchor' ) );
			add_action( 'admin_post_sidrena_import_location_data', array( $this, 'import_location_data' ) );
			add_action( 'admin_post_sidrena_export_missing', array( $this, 'export_missing' ) );
			add_action( 'admin_post_sidrena_export_location_template', array( $this, 'export_location_template' ) );
		}

		add_filter( 'plugin_action_links_' . plugin_basename( SIDRENA_FILE ), array( $this, 'action_links' ) );
	}

	public function assets( $hook = '' ) {
		$screen         = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_plugin_page = $this->is_sidrena_admin_screen( $hook, $screen );
		$is_service     = $screen && 'sidrena_service' === $screen->post_type;
		$is_product     = Sidrena_Utils::is_woocommerce_edition() && $screen && 'product' === $screen->post_type;

		if ( ! $is_plugin_page && ! $is_service && ! $is_product ) {
			return;
		}

		if ( $is_plugin_page ) {
			if ( $this->main_assets_enqueued ) {
				return;
			}
			$this->main_assets_enqueued = true;

			$brand_file = SIDRENA_DIR . 'admin/css/brand.css';
			$admin_file = SIDRENA_DIR . 'admin/js/admin.js';
			$brand_ver  = is_file( $brand_file ) ? SIDRENA_VERSION . '-' . filemtime( $brand_file ) : SIDRENA_VERSION;
			$admin_ver  = is_file( $admin_file ) ? SIDRENA_VERSION . '-' . filemtime( $admin_file ) : SIDRENA_VERSION;

			wp_enqueue_style( 'dashicons' );
			wp_enqueue_style( 'sidrena-brand', plugins_url( 'admin/css/brand.css', SIDRENA_FILE ), array(), $brand_ver );
			wp_enqueue_script( 'sidrena-admin', plugins_url( 'admin/js/admin.js', SIDRENA_FILE ), array(), $admin_ver, array( 'in_footer' => true, 'strategy' => 'defer' ) );
			wp_localize_script(
				'sidrena-admin',
				'SidrenaAdmin',
				array(
					'removeLocation'       => __( 'Ukloniti ovu lokaciju iz konfiguracije?', 'brendigo-sidrena-cijena' ),
					'keepOneLocation'      => __( 'Mora ostati barem jedna lokacija. Možete je isključiti ako je trenutačno ne želite objavljivati.', 'brendigo-sidrena-cijena' ),
					'removeUnsavedProduct' => __( 'Ukloniti ovaj nespremljeni proizvod?', 'brendigo-sidrena-cijena' ),
					'deleteProduct'        => __( 'Označiti ovaj proizvod za brisanje nakon spremanja?', 'brendigo-sidrena-cijena' ),
					'savingForm'           => __( 'Spremanje…', 'brendigo-sidrena-cijena' ),
					'invalidField'          => __( 'Provjerite označeno polje i pokušajte ponovno.', 'brendigo-sidrena-cijena' ),
					'fileTooLarge'          => __( 'Datoteka je prevelika. Najveća dopuštena veličina je 5 MB.', 'brendigo-sidrena-cijena' ),
					'invalidFileType'       => __( 'Odaberite podržanu CSV ili XML datoteku.', 'brendigo-sidrena-cijena' ),
					'newLocation'           => __( 'Nova lokacija', 'brendigo-sidrena-cijena' ),
					'emptyLocationAddress'  => __( 'Adresa nije upisana', 'brendigo-sidrena-cijena' ),
					'locationAdded'         => __( 'Nova lokacija je dodana. Unesite podatke i spremite promjene.', 'brendigo-sidrena-cijena' ),
					'locationRemoved'       => __( 'Lokacija je uklonjena iz obrasca. Spremite promjene za potvrdu.', 'brendigo-sidrena-cijena' ),
					'wooLocationFilled'     => __( 'Adresa web trgovine unesena je u praznu webshop lokaciju. Pregledajte podatak i spremite lokacije.', 'brendigo-sidrena-cijena' ),
					'wooLocationNoTarget'   => __( 'Nema prazne webshop adrese za popunjavanje. Postojeći podaci nisu promijenjeni.', 'brendigo-sidrena-cijena' ),
					'safeFillChanged'       =>
						/* translators: %s: number of empty catalog fields populated from trusted WooCommerce data. */
						__( 'Popunjeno je %s praznih polja iz pouzdanih izvora trgovine. Pregledajte podatke i spremite promjene.', 'brendigo-sidrena-cijena' ),
					'safeFillEmpty'         => __( 'Nema praznih polja s pouzdanim izvorom trgovine. Ostala polja ostaju nepromijenjena.', 'brendigo-sidrena-cijena' ),
					'removeLocationLabel'   =>
						/* translators: %s: location code or fallback title. */
						__( 'Ukloni lokaciju %s', 'brendigo-sidrena-cijena' ),
				)
			);
			return;
		}

		if ( $this->editor_assets_enqueued ) {
			return;
		}
		$this->editor_assets_enqueued = true;

		$editor_file = SIDRENA_DIR . 'admin/css/admin.css';
		$editor_ver  = is_file( $editor_file ) ? SIDRENA_VERSION . '-' . filemtime( $editor_file ) : SIDRENA_VERSION;
		wp_enqueue_style( 'sidrena-admin-editor', plugins_url( 'admin/css/admin.css', SIDRENA_FILE ), array(), $editor_ver );
	}

	public function ensure_assets() {
		$this->assets( '' );
	}

	private function is_sidrena_admin_screen( $hook = '', $screen = null ) {
		// Post editors use the compact editor stylesheet, not the full SIDRENA app shell.
		// In particular, the sidrena_service screen id itself contains "sidrena" and
		// must not be mistaken for a top-level SIDRENA application page.
		$post_type = is_object( $screen ) && isset( $screen->post_type ) ? (string) $screen->post_type : '';
		if ( 'sidrena_service' === $post_type || ( Sidrena_Utils::is_woocommerce_edition() && 'product' === $post_type ) ) {
			return false;
		}

		$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( sanitize_text_field( wp_unslash( (string) $_GET['page'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'sidrena' === $page || 0 === strpos( $page, 'sidrena-' ) ) {
			return true;
		}

		$hook = (string) $hook;
		if ( '' !== $hook && false !== strpos( $hook, 'brendigo-sidrena-cijena' ) ) {
			return true;
		}

		$screen_id = is_object( $screen ) && isset( $screen->id ) ? (string) $screen->id : '';
		return '' !== $screen_id && false !== strpos( $screen_id, 'brendigo-sidrena-cijena' );
	}

	public function admin_body_class( $classes ) {
		$screen     = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_service = $screen && 'sidrena_service' === $screen->post_type;
		$is_product = Sidrena_Utils::is_woocommerce_edition() && $screen && 'product' === $screen->post_type;

		if ( ! $this->is_sidrena_admin_screen( '', $screen ) && ! $is_service && ! $is_product ) {
			return $classes;
		}

		$edition = Sidrena_Utils::is_woocommerce_edition() ? 'woocommerce' : 'wordpress';
		return trim( $classes . ' sidrena-admin-screen sidrena-edition-body-' . $edition );
	}

	
	public function action_links( $links ) {
		if ( ! Sidrena_Utils::current_user_can_manage() ) {
			return $links;
		}

		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=sidrena' ) ) . '">' . esc_html__( 'Otvori Sidrenu', 'brendigo-sidrena-cijena' ) . '</a>'
		);
		return $links;
	}

	public function page() {
		if ( ! Sidrena_Utils::current_user_can_manage() ) {
			return;
		}

		$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( sanitize_text_field( wp_unslash( (string) $_GET['page'] ) ) ) : 'sidrena'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page_map = array(
			'sidrena'           => 'dashboard',
			'sidrena-catalog'   => 'catalog',
			'sidrena-files'     => 'files',
			'sidrena-locations' => 'locations',
			'sidrena-settings'  => 'settings',
			'sidrena-support'   => 'support',
		);
		$tab = isset( $page_map[ $page ] ) ? $page_map[ $page ] : 'dashboard';

		$section_map = array(
			'sidrena'         => array( 'dashboard', 'compliance' ),
			'sidrena-files'   => array( 'files', 'archive' ),
			'sidrena-support' => array( 'support', 'help', 'rules', 'tools', 'log', 'about' ),
		);
		if ( isset( $_GET['sidrena_section'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$section = is_scalar( $_GET['sidrena_section'] ) ? sanitize_key( sanitize_text_field( wp_unslash( (string) $_GET['sidrena_section'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $section_map[ $page ] ) && in_array( $section, $section_map[ $page ], true ) ) {
				$tab = $section;
			}
		}

		$is_woo       = Sidrena_Utils::is_woocommerce_edition();
		$edition_slug = $is_woo ? 'woocommerce' : 'wordpress';
		$edition_name = $is_woo ? __( 'Web trgovina', 'brendigo-sidrena-cijena' ) : __( 'Samostalni katalog', 'brendigo-sidrena-cijena' );
		$brand_logo   = SIDRENA_URL . 'assets/images/logo-horizontal-light.svg';
		$official_url = 'https://brendigo.com/sidrene-cijene/';
		?>
		<div class="wrap sidrena-app sidrena-edition-<?php echo esc_attr( $edition_slug ); ?>">
			<header class="sidrena-brandbar">
				<div class="sidrena-brandbar__identity">
					<img class="sidrena-brandbar__logo" src="<?php echo esc_url( $brand_logo ); ?>" width="620" height="120" loading="eager" decoding="async" alt="<?php esc_attr_e( 'SIDRENA — sidrene cijene i digitalni cjenici', 'brendigo-sidrena-cijena' ); ?>">
					<span class="sidrena-brandbar__edition"><span class="dashicons <?php echo esc_attr( $is_woo ? 'dashicons-cart' : 'dashicons-wordpress' ); ?>"></span><?php echo esc_html( $edition_name ); ?></span>
				</div>
				<div class="sidrena-brandbar__copy">
					<strong><?php esc_html_e( 'Vaš pouzdan signal u svijetu propisa o cijenama.', 'brendigo-sidrena-cijena' ); ?></strong>
					<span><?php esc_html_e( 'Upravljajte stvarnim cijenama, javnim cjenicima, lokacijama i arhivom iz jednog preglednog sučelja.', 'brendigo-sidrena-cijena' ); ?></span>
				</div>
				<div class="sidrena-brandbar__actions">
					<a href="<?php echo esc_url( $official_url ); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-external"></span><?php esc_html_e( 'Web stranica', 'brendigo-sidrena-cijena' ); ?></a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-support' ) ); ?>"><span class="dashicons dashicons-editor-help"></span><?php esc_html_e( 'Pomoć', 'brendigo-sidrena-cijena' ); ?></a>
				</div>
			</header>

			<div class="sidrena-contextbar">
				<div class="sidrena-contextbar__left">
					<span class="sid-context-chip"><?php esc_html_e( 'Produkcijsko okruženje', 'brendigo-sidrena-cijena' ); ?></span>
					<?php /* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */ ?>
					<span class="sid-context-chip sid-context-chip--edition"><?php echo esc_html( sprintf( __( 'SIDRENA · %s', 'brendigo-sidrena-cijena' ), $edition_name ) ); ?></span>
					<span class="sid-badge">v<?php echo esc_html( SIDRENA_VERSION ); ?></span>
				</div>
				<div class="sidrena-contextbar__right">
					<span class="sid-toolbar__rule"><?php echo esc_html( SIDRENA_RULESET ); ?></span>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-support&sidrena_section=help' ) ); ?>"><?php esc_html_e( 'Dokumentacija', 'brendigo-sidrena-cijena' ); ?></a>
				</div>
			</div>

			<?php $this->render_notice(); ?>

			<main class="sid-content">
				<?php
				switch ( $tab ) {
					case 'compliance':
						$this->compliance_tab();
						break;
					case 'catalog':
						if ( Sidrena_Utils::is_wordpress_edition() ) {
							Sidrena_Standalone::instance()->render();
						} else {
							Sidrena_Bulk::instance()->render();
						}
						break;
					case 'files':
						$this->files_tab();
						break;
					case 'archive':
						$this->archive_tab();
						break;
					case 'locations':
						$this->locations_tab();
						break;
					case 'settings':
						$this->settings_tab();
						break;
					case 'tools':
						$this->tools_tab();
						break;
					case 'log':
						$this->log_tab();
						break;
					case 'rules':
						$this->rules_tab();
						break;
					case 'support':
						$this->support_tab();
						break;
					case 'about':
						$this->about_tab();
						break;
					case 'help':
						$this->help_tab();
						break;
					default:
						$this->dashboard_tab();
				}
				?>
			</main>

			<footer class="sidrena-footer">
				<span><?php echo esc_html( Sidrena_Utils::developer_label() ); ?> · SIDRENA <?php echo esc_html( SIDRENA_VERSION ); ?></span>
				<span><a href="mailto:<?php echo esc_attr( Sidrena_Utils::support_email() ); ?>"><?php echo esc_html( Sidrena_Utils::support_email() ); ?></a> · <a href="<?php echo esc_url( $official_url ); ?>" target="_blank" rel="noopener noreferrer">brendigo.com/sidrene-cijene</a></span>
			</footer>
		</div>
		<?php
	}

	
	private function render_notice() {
		if ( ! isset( $_GET['sid_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$notice = is_scalar( $_GET['sid_notice'] ) ? sanitize_key( sanitize_text_field( wp_unslash( (string) $_GET['sid_notice'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$messages = array(
			'saved'                    => array( 'success', __( 'Promjene su spremljene.', 'brendigo-sidrena-cijena' ) ),
			'generated'                => array( 'success', __( 'Novi cjenici su generirani i dodani u javnu arhivu.', 'brendigo-sidrena-cijena' ) ),
			'generated_with_errors'    => array( 'warning', __( 'Generiranje je završeno s upozorenjima. Posljednje ispravne datoteke zadržane su kao aktualne tamo gdje nova datoteka nije mogla nastati.', 'brendigo-sidrena-cijena' ) ),
			'imported'                 => array( 'success', __( 'Uvoz sidrenih cijena je dovršen.', 'brendigo-sidrena-cijena' ) ),
			'location_imported'        => array( 'success', __( 'Podaci po lokacijama su uvezeni. Cjenici će koristiti unesenu raspoloživost i, gdje postoji, cijenu po lokaciji.', 'brendigo-sidrena-cijena' ) ),
			'import_failed'            => array( 'error', __( 'CSV nije moguće uvesti. Provjerite format, veličinu, zaglavlja i podatke.', 'brendigo-sidrena-cijena' ) ),
			'location_import_failed'   => array( 'error', __( 'CSV lokacija nije moguće uvesti. Provjerite location_id, product_id/SKU i stupac availability.', 'brendigo-sidrena-cijena' ) ),
			'public_page_created'      => array( 'success', __( 'Javna stranica Objava cjenika je izrađena i objavljena.', 'brendigo-sidrena-cijena' ) ),
			'public_page_exists'       => array( 'success', __( 'Javna stranica Objava cjenika već postoji.', 'brendigo-sidrena-cijena' ) ),
			'public_page_failed'       => array( 'error', __( 'Javnu stranicu nije bilo moguće izraditi. Provjerite ovlasti i WordPress zapisnik.', 'brendigo-sidrena-cijena' ) ),
			'bulk_saved'                  => array( 'success', __( 'Katalog je spremljen, a ponovno generiranje cjenika stavljeno je u red.', 'brendigo-sidrena-cijena' ) ),
			'locations_required'           => array( 'error', __( 'Mora postojati barem jedna lokacija. Ako je trenutačno ne želite objavljivati, ostavite je spremljenu i isključite opciju Aktivna.', 'brendigo-sidrena-cijena' ) ),
			'locations_invalid'            => array( 'error', __( 'Lokacije nisu spremljene. Aktivna lokacija mora imati jedinstveni ID, vrstu objekta, oznaku i adresu.', 'brendigo-sidrena-cijena' ) ),
			'settings_saved_cron_warning'  => array( 'warning', __( 'Postavke su spremljene, ali WordPress nije uspio ponovno zakazati dnevno generiranje. Provjerite WP-Cron ili konfigurirajte server cron.', 'brendigo-sidrena-cijena' ) ),
			'settings_invalid_email'        => array( 'error', __( 'Postavke nisu spremljene. Provjerite e-mail adresu za upozorenja.', 'brendigo-sidrena-cijena' ) ),
			'standalone_imported'          => array( 'success', __( 'Uvoz WordPress kataloga je dovršen.', 'brendigo-sidrena-cijena' ) ),
			'standalone_import_failed'     => array( 'error', __( 'WordPress katalog nije moguće uvesti. Provjerite CSV/XML format, veličinu, zaglavlja i obvezne podatke.', 'brendigo-sidrena-cijena' ) ),
			'standalone_saved_with_errors' => array( 'warning', __( 'Katalog je djelomično spremljen. Neke stavke nije bilo moguće zapisati; provjerite Dnevnik i pokušajte ponovno.', 'brendigo-sidrena-cijena' ) ),
			'standalone_sync_started'     => array( 'success', __( 'Sinkronizacija postojećeg WordPress sadržaja je pokrenuta u pozadini. Status i rezultat prikazuju se u Katalogu.', 'brendigo-sidrena-cijena' ) ),
			'standalone_sync_failed'      => array( 'error', __( 'Sinkronizaciju nije bilo moguće pokrenuti. Provjerite odabrani tip sadržaja i WordPress cron.', 'brendigo-sidrena-cijena' ) ),
			'public_access_ok'              => array( 'success', __( 'Provjera javne dostupnosti je uspješna. Aktualne javne datoteke odgovorile su valjanim HTTP odgovorom.', 'brendigo-sidrena-cijena' ) ),
			'public_access_failed'          => array( 'error', __( 'Jedna ili više javnih datoteka imaju potvrđen problem s dostupnošću ili integritetom. Otvorite Dnevnik za točan URL, HTTP status i razlog.', 'brendigo-sidrena-cijena' ) ),
			'public_access_unverified'      => array( 'warning', __( 'Lokalne javne datoteke su valjane, ali ovaj poslužitelj nije mogao pouzdano potvrditi HTTP pristup samome sebi. Otvorite javne URL-ove iz preglednika i provjerite Dnevnik za detalje o loopbacku, DNS-u, CDN-u ili firewallu.', 'brendigo-sidrena-cijena' ) ),
			'public_access_empty'           => array( 'warning', __( 'Nema aktualnih javnih datoteka za provjeru. Najprije uspješno objavite cjenik.', 'brendigo-sidrena-cijena' ) ),
		);
		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}
		$type = $messages[ $notice ][0];
		$text = $messages[ $notice ][1];
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}


	private function support_tab() {
		$docs_url        = Sidrena_Utils::support_docs_url();
		$email_url       = Sidrena_Utils::support_email_url();
		$whatsapp_url    = Sidrena_Utils::whatsapp_url();
		$install_url     = Sidrena_Utils::installation_service_url();
		?>
		<div class="sid-page-head">
			<div>
				<span class="sid-kicker"><?php echo esc_html( Sidrena_Utils::developer_label() ); ?></span>
				<h2><?php esc_html_e( 'Pomoć', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php esc_html_e( 'Upute, propisi, dijagnostika i tehnička podrška nalaze se na jednom mjestu.', 'brendigo-sidrena-cijena' ); ?></p>
			</div>
			<div class="sid-head-inline-actions">
				<a class="button sid-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-support&sidrena_section=help' ) ); ?>"><?php esc_html_e( 'Upute', 'brendigo-sidrena-cijena' ); ?></a>
				<a class="button sid-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-support&sidrena_section=rules' ) ); ?>"><?php esc_html_e( 'Propisi', 'brendigo-sidrena-cijena' ); ?></a>
				<a class="button sid-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-support&sidrena_section=tools' ) ); ?>"><?php esc_html_e( 'Dijagnostika', 'brendigo-sidrena-cijena' ); ?></a>
				<a class="button sid-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-support&sidrena_section=log' ) ); ?>"><?php esc_html_e( 'Dnevnik', 'brendigo-sidrena-cijena' ); ?></a>
			</div>
		</div>

		<div class="sid-grid sid-grid-2">
			<section class="sid-card sid-tool-card">
				<div class="sid-tool-icon"><span class="dashicons dashicons-media-document"></span></div>
				<h2><?php esc_html_e( 'Upute', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php esc_html_e( 'Detaljne upute dostupne su izravno u WordPress administraciji i ne zahtijevaju vanjski dokument.', 'brendigo-sidrena-cijena' ); ?></p>
				<a class="button button-primary sid-primary" href="<?php echo esc_url( $docs_url ); ?>"><?php esc_html_e( 'Otvori upute', 'brendigo-sidrena-cijena' ); ?></a>
			</section>

			<section class="sid-card sid-tool-card">
				<div class="sid-tool-icon"><span class="dashicons dashicons-email-alt"></span></div>
				<h2><?php esc_html_e( 'E-mail podrška', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><strong><?php echo esc_html( Sidrena_Utils::support_email() ); ?></strong></p>
				<a class="button sid-secondary" href="<?php echo esc_url( $email_url ); ?>"><?php esc_html_e( 'Pošalji e-mail', 'brendigo-sidrena-cijena' ); ?></a>
			</section>

			<section class="sid-card sid-tool-card">
				<div class="sid-tool-icon"><span class="dashicons dashicons-format-chat"></span></div>
				<h2><?php esc_html_e( 'WhatsApp podrška', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php echo esc_html( Sidrena_Utils::whatsapp_number() ); ?></p>
				<p class="description"><?php esc_html_e( 'WhatsApp se ne kontaktira u pozadini. Klikom na gumb napuštate WordPress administraciju i otvarate vanjsku WhatsApp uslugu.', 'brendigo-sidrena-cijena' ); ?></p>
				<a class="button sid-secondary" href="<?php echo esc_url( $whatsapp_url ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr__( 'Otvori WhatsApp podršku u novoj kartici', 'brendigo-sidrena-cijena' ); ?>"><?php esc_html_e( 'Otvori WhatsApp', 'brendigo-sidrena-cijena' ); ?></a>
			</section>

			<section class="sid-card sid-tool-card">
				<div class="sid-tool-icon"><span class="dashicons dashicons-admin-tools"></span></div>
				<h2><?php esc_html_e( 'Jednokratno početno postavljanje', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php esc_html_e( 'Opcionalna usluga početnog postavljanja dostupna je na zahtjev. Nije potrebna za pristup bilo kojoj funkciji plugina.', 'brendigo-sidrena-cijena' ); ?></p>
				<a class="button button-primary sid-primary" href="<?php echo esc_url( $install_url ); ?>"><?php esc_html_e( 'Zatraži postavljanje', 'brendigo-sidrena-cijena' ); ?></a>
			</section>


		</div>


		<?php
	}
	private function about_tab() {
		?>
		<div class="sid-page-head">
			<div>
				<span class="sid-kicker"><?php esc_html_e( 'O nama', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php echo esc_html( Sidrena_Utils::developer_label() ); ?></h2>
				<p><?php esc_html_e( 'Razvoj, održavanje i podrška za oba SIDRENA izdanja.', 'brendigo-sidrena-cijena' ); ?></p>
			</div>
			<a class="button sid-secondary" href="https://brendigo.com/" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-external"></span>brendigo.com</a>
		</div>
		<div class="sid-grid sid-grid-2">
			<section class="sid-card sid-contact-card">
				<span class="sid-kicker"><?php esc_html_e( 'Autor', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php echo esc_html( Sidrena_Utils::developer_label() ); ?></h2>
				<p><?php esc_html_e( 'Sidrena je razvijena kao WordPress rješenje za upravljanje sidrenim/referentnim cijenama, javnim cjenicima i arhivom objava.', 'brendigo-sidrena-cijena' ); ?></p>
			</section>
			<section class="sid-card sid-contact-card">
				<span class="sid-kicker"><?php esc_html_e( 'Kontakt', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php echo esc_html( Sidrena_Utils::support_email() ); ?></h2>
				<p><?php echo esc_html( Sidrena_Utils::whatsapp_number() ); ?></p>
				<a class="button sid-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-support' ) ); ?>"><?php esc_html_e( 'Otvori Podršku', 'brendigo-sidrena-cijena' ); ?></a>
			</section>
		</div>
		<section class="sid-card sid-note">
			<div class="sid-note-icon"><span class="dashicons dashicons-info-outline"></span></div>
			<div><h2><?php esc_html_e( 'Dva odvojena izdanja', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Samostalno izdanje koristi vlastiti katalog, a izdanje za web trgovinu koristi postojeći katalog trgovine. Istodobno može biti aktivno samo jedno izdanje.', 'brendigo-sidrena-cijena' ); ?></p></div>
		</section>
		<?php
	}


	private function help_tab() {
		$woo = Sidrena_Utils::is_woocommerce_edition();
		?>
		<div class="sid-page-head">
			<div>
				<span class="sid-kicker"><?php esc_html_e( 'Dokumentacija', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php esc_html_e( 'Upute za korištenje Sidrene', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php esc_html_e( 'Praktičan redoslijed od instalacije do provjere javnih cjenika za aktivno Sidrena izdanje.', 'brendigo-sidrena-cijena' ); ?></p>
			</div>
			<div class="sid-head-inline-actions"><a class="button sid-secondary" href="<?php echo esc_url( Sidrena_Utils::support_docs_url() ); ?>"><span class="dashicons dashicons-media-document"></span><?php esc_html_e( 'Upute', 'brendigo-sidrena-cijena' ); ?></a><a class="button sid-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-support' ) ); ?>"><?php esc_html_e( 'Podrška', 'brendigo-sidrena-cijena' ); ?></a></div>
		</div>

		<div class="sid-grid sid-grid-2">
			<section class="sid-card">
				<span class="sid-kicker"><?php esc_html_e( '1. Početno postavljanje', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php esc_html_e( 'Odaberite način rada i lokacije', 'brendigo-sidrena-cijena' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'U Postavkama odaberite proizvode, usluge ili mješoviti način rada.', 'brendigo-sidrena-cijena' ); ?></li>
					<li><?php esc_html_e( 'U Lokacijama unesite svaki prodajni/uslužni objekt i zaseban webshop ako ga koristite.', 'brendigo-sidrena-cijena' ); ?></li>
					<li><?php esc_html_e( 'Provjerite referentne datume, format CSV-a, arhivu i vrijeme automatskog generiranja.', 'brendigo-sidrena-cijena' ); ?></li>
				</ol>
				<a class="sid-inline-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-settings' ) ); ?>"><?php esc_html_e( 'Otvori Postavke', 'brendigo-sidrena-cijena' ); ?></a>
			</section>

			<section class="sid-card">
				<span class="sid-kicker"><?php esc_html_e( '2. Katalog', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php echo $woo ? esc_html__( 'Katalog web trgovine', 'brendigo-sidrena-cijena' ) : esc_html__( 'Samostalni katalog', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php echo $woo ? esc_html__( 'SIDRENA koristi postojeće proizvode i varijacije web trgovine kao izvor podataka.', 'brendigo-sidrena-cijena' ) : esc_html__( 'Samostalno SIDRENA izdanje koristi vlastiti katalog proizvoda koji možete unositi ručno ili uvesti CSV/XML datotekom.', 'brendigo-sidrena-cijena' ); ?></p>
				<p><?php esc_html_e( 'Za jediničnu cijenu prvo označite primjenjivost. Kada je obvezna, količina pakiranja i jedinica mogu poslužiti za automatski izračun ako iznos nije ručno unesen.', 'brendigo-sidrena-cijena' ); ?></p>
				<a class="sid-inline-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-catalog' ) ); ?>"><?php esc_html_e( 'Otvori Katalog', 'brendigo-sidrena-cijena' ); ?></a>
			</section>

			<section class="sid-card">
				<span class="sid-kicker"><?php esc_html_e( '3. Usluge', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php esc_html_e( 'Cijena, vrsta, opseg i troškovi', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php esc_html_e( 'Kod usluga unesite aktualnu i sidrenu cijenu te, gdje je relevantno, vrstu i opseg usluge, pripadajuće troškove i ugradbenu ili zamjensku robu.', 'brendigo-sidrena-cijena' ); ?></p>
				<p><?php esc_html_e( 'Ne koristite tekst poput “po dogovoru” kao zamjenu za numeričku maloprodajnu cijenu bez prethodne provjere primjenjivih pravila za konkretan slučaj.', 'brendigo-sidrena-cijena' ); ?></p>
			</section>

			<section class="sid-card">
				<span class="sid-kicker"><?php esc_html_e( '4. Uvoz i lokacije', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php esc_html_e( 'Masovne izmjene bez ručnog otvaranja svake stavke', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php esc_html_e( 'Alati prihvaćaju UTF-8 te pokušavaju normalizirati Windows-1250 i ISO-8859-2. Hrvatska zaglavlja, decimalni zarez i tipični zapisi količine podržani su u uvozu.', 'brendigo-sidrena-cijena' ); ?></p>
				<a class="sid-inline-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-support&sidrena_section=tools' ) ); ?>"><?php esc_html_e( 'Otvori Alate', 'brendigo-sidrena-cijena' ); ?></a>
			</section>

			<section class="sid-card">
				<span class="sid-kicker"><?php esc_html_e( '5. Objavljivanje', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php esc_html_e( 'Generirajte i provjerite cjenike', 'brendigo-sidrena-cijena' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'Otvorite Tehničku provjeru i riješite tehnička upozorenja.', 'brendigo-sidrena-cijena' ); ?></li>
					<li><?php esc_html_e( 'U Cjenicima kliknite Generiraj sada.', 'brendigo-sidrena-cijena' ); ?></li>
					<li><?php esc_html_e( 'Kliknite Provjeri javnu dostupnost i zatim otvorite svaku aktualnu datoteku.', 'brendigo-sidrena-cijena' ); ?></li>
					<li><?php esc_html_e( 'Provjerite Arhivu 30+ dana i Dnevnik.', 'brendigo-sidrena-cijena' ); ?></li>
				</ol>
				<a class="sid-inline-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-files' ) ); ?>"><?php esc_html_e( 'Otvori Cjenike', 'brendigo-sidrena-cijena' ); ?></a>
			</section>

			<section class="sid-card">
				<span class="sid-kicker"><?php esc_html_e( '6. Automatizacija', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php esc_html_e( 'Cron, WP-CLI i dijagnostika', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php esc_html_e( 'Za poslovno kritične rokove oslonite se na pouzdani server cron koji pokreće WordPress cron ili na WP-CLI automatizaciju. Site Health prikazuje Sidrena raspored i stanje arhive.', 'brendigo-sidrena-cijena' ); ?></p>
				<code>wp sidrena generate</code><br><code>wp sidrena status</code><br><code>wp sidrena audit</code>
			</section>
		</div>

		<section class="sid-card sid-note">
			<div class="sid-note-icon"><span class="dashicons dashicons-book-alt"></span></div>
			<div>
				<h2><?php esc_html_e( 'Važno prije produkcije', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php esc_html_e( 'Sidrena je tehnički alat. Povijesne i referentne cijene moraju dolaziti iz stvarne poslovne evidencije. Nakon svake veće promjene kataloga provjerite javne CSV/XML datoteke, HTML prikaz, arhivu i dnevnik.', 'brendigo-sidrena-cijena' ); ?></p>
			</div>
		</section>
		<?php
	}

	private function dashboard_tab() {
		$stats            = $this->audit_stats();
		$last             = get_option( 'sidrena_last_run', array() );
		$settings         = Sidrena_Utils::settings();
		$archive_stats    = Sidrena_Utils::archive_stats();
		$integrity        = Sidrena_Utils::archive_integrity();
		$retention        = Sidrena_Utils::archive_retention_status();
		$next_run         = wp_next_scheduled( 'sidrena_daily_generation' );
		$product_history  = class_exists( 'Sidrena_History' ) ? Sidrena_History::count_rows() : 0;
		$service_history  = Sidrena_Service_History::count_rows();
		$location_history = class_exists( 'Sidrena_Location_History' ) ? Sidrena_Location_History::count_rows() : 0;
		$history_total    = $product_history + $service_history + $location_history;
		$total_items      = max( 0, absint( $stats['products'] ) + absint( $stats['services'] ) );
		$anchor_ready     = max( 0, $total_items - absint( $stats['missing_total'] ) );
		$health_checks    = $this->health_checks( $stats, $last, $settings );
		$health_issues    = count( array_filter( $health_checks, static function ( $check ) { return empty( $check[0] ); } ) );
		$health_total     = max( 1, count( $health_checks ) );
		$health_score     = max( 0, min( 100, (int) round( ( ( $health_total - $health_issues ) / $health_total ) * 100 ) ) );
		$is_ready         = 0 === $health_issues;

		$product_changes = class_exists( 'Sidrena_History' ) ? Sidrena_History::recent_changes( 5 ) : array();
		$changes         = array_merge( $product_changes, Sidrena_Service_History::recent_changes( 5 ) );
		usort(
			$changes,
			static function ( $a, $b ) {
				return strcmp( (string) $b['recorded_at'], (string) $a['recorded_at'] );
			}
		);
		$changes = array_slice( $changes, 0, 5 );

		$dashboard = array(
			'stats'           => $stats,
			'last'            => $last,
			'settings'        => $settings,
			'archive_stats'   => $archive_stats,
			'integrity'       => $integrity,
			'retention'       => $retention,
			'next_run'        => $next_run,
			'history_total'   => $history_total,
			'total_items'     => $total_items,
			'anchor_ready'    => $anchor_ready,
			'health_checks'   => $health_checks,
			'health_issues'   => $health_issues,
			'health_score'    => $health_score,
			'is_ready'        => $is_ready,
			'changes'         => $changes,
			'locations'       => Sidrena_Utils::locations(),
		);

		if ( Sidrena_Utils::is_woocommerce_edition() ) {
			$this->woocommerce_dashboard( $dashboard );
			return;
		}

		$this->wordpress_dashboard( $dashboard );
	}

	private function wordpress_dashboard( $data ) {
		$last_ts       = ! empty( $data['last']['generated_at'] ) ? strtotime( (string) $data['last']['generated_at'] ) : 0;
		$published_pct = $data['total_items'] > 0 ? (int) round( ( $data['anchor_ready'] / $data['total_items'] ) * 100 ) : 0;
		$anchor_caption = sprintf(
			/* translators: %d: number of catalog items with an anchor price. */
			__( '%d sa sidrenom cijenom', 'brendigo-sidrena-cijena' ),
			$data['anchor_ready']
		);
		$published_caption = sprintf(
			/* translators: 1: number of ready catalog items, 2: total number of catalog items. */
			__( '%1$d / %2$d stavki', 'brendigo-sidrena-cijena' ),
			$data['anchor_ready'],
			$data['total_items']
		);
		?>
		<div class="sid-reference-dashboard sid-reference-dashboard--wordpress">
			<div class="sid-page-head sid-reference-page-head">
				<div>
					<span class="sid-kicker"><?php esc_html_e( 'Nadzorna ploča', 'brendigo-sidrena-cijena' ); ?></span>
					<h2><?php esc_html_e( 'Nadzorna ploča', 'brendigo-sidrena-cijena' ); ?></h2>
					<p><?php esc_html_e( 'Pregled kataloga, objave cjenika, arhive i tehničke spremnosti.', 'brendigo-sidrena-cijena' ); ?></p>
				</div>
				<div class="sid-head-inline-actions">
					<a class="button sid-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-catalog' ) ); ?>"><span class="dashicons dashicons-list-view"></span><?php esc_html_e( 'Upravljaj katalogom', 'brendigo-sidrena-cijena' ); ?></a>
					<a class="button button-primary sid-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidrena_generate' ), 'sidrena_generate' ) ); ?>"><span class="dashicons dashicons-controls-play"></span><?php esc_html_e( 'Objavi cjenik', 'brendigo-sidrena-cijena' ); ?></a>
				</div>
			</div>

			<div class="sid-reference-metrics">
				<?php $this->dashboard_metric( __( 'Ukupno stavki', 'brendigo-sidrena-cijena' ), $data['total_items'], 'dashicons-media-document', $anchor_caption, 'blue' ); ?>
				<?php $this->dashboard_metric( __( 'Objavljeno s cijenama', 'brendigo-sidrena-cijena' ), $published_pct . '%', 'dashicons-money-alt', $published_caption, 'ok' ); ?>
				<?php $this->dashboard_metric( __( 'Posljednja objava', 'brendigo-sidrena-cijena' ), $last_ts ? wp_date( 'd.m.Y.', $last_ts ) : '—', 'dashicons-calendar-alt', $last_ts ? wp_date( 'H:i', $last_ts ) : __( 'još nema objave', 'brendigo-sidrena-cijena' ), 'purple' ); ?>
				<?php $this->dashboard_metric( __( 'Cijene ažurirane', 'brendigo-sidrena-cijena' ), $data['history_total'], 'dashicons-chart-line', __( 'zapisa u povijesti', 'brendigo-sidrena-cijena' ), 'teal' ); ?>
			</div>

			<div class="sid-reference-grid sid-reference-grid--wp-main">
				<section class="sid-card sid-reference-panel sid-reference-quick">
					<div class="sid-section-head"><div><h2><span class="dashicons dashicons-rocket"></span><?php esc_html_e( 'Brze akcije', 'brendigo-sidrena-cijena' ); ?></h2></div></div>
					<div class="sid-reference-action-grid">
						<a class="sid-reference-action sid-reference-action--primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidrena_generate' ), 'sidrena_generate' ) ); ?>"><span class="dashicons dashicons-upload"></span><strong><?php esc_html_e( 'Objavi cjenik', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Ažuriraj javne datoteke', 'brendigo-sidrena-cijena' ); ?></small></a>
						<a class="sid-reference-action" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-support&sidrena_section=tools' ) ); ?>"><span class="dashicons dashicons-migrate"></span><strong><?php esc_html_e( 'Uvoz CSV / XML', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Uvezi podatke u katalog', 'brendigo-sidrena-cijena' ); ?></small></a>
						<a class="sid-reference-action" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-settings' ) ); ?>"><span class="dashicons dashicons-admin-generic"></span><strong><?php esc_html_e( 'Postavke', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Lokacije, prikaz i pravila', 'brendigo-sidrena-cijena' ); ?></small></a>
						<a class="sid-reference-action" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-catalog' ) ); ?>"><span class="dashicons dashicons-database"></span><strong><?php esc_html_e( 'Upravljaj proizvodima', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Katalog proizvoda i usluga', 'brendigo-sidrena-cijena' ); ?></small></a>
					</div>
				</section>

				<section class="sid-card sid-reference-panel sid-reference-readiness">
					<div class="sid-section-head"><div><h2><span class="dashicons dashicons-shield-alt"></span><?php esc_html_e( 'Tehnička spremnost', 'brendigo-sidrena-cijena' ); ?></h2></div><span class="sid-status-pill <?php echo esc_attr( $data['is_ready'] ? 'is-ok' : 'is-warn' ); ?>"><?php echo $data['is_ready'] ? esc_html__( 'Sve u redu', 'brendigo-sidrena-cijena' ) : esc_html__( 'Provjeriti', 'brendigo-sidrena-cijena' ); ?></span></div>
					<div class="sid-reference-readiness-score"><strong><?php echo esc_html( $data['health_score'] . '%' ); ?></strong><span><?php esc_html_e( 'uspješnih provjera', 'brendigo-sidrena-cijena' ); ?></span></div>
					<?php $this->health_list( $data['stats'], $data['last'], $data['settings'] ); ?>
				</section>
			</div>

			<div class="sid-reference-grid sid-reference-grid--wp-secondary">
				<section class="sid-card sid-reference-panel">
					<div class="sid-section-head"><div><h2><span class="dashicons dashicons-database"></span><?php esc_html_e( 'Zdravlje arhive', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Povijest cijena i javnih objava.', 'brendigo-sidrena-cijena' ); ?></p></div><span class="sid-status-pill <?php echo esc_attr( $data['integrity']['ok'] ? 'is-ok' : 'is-warn' ); ?>"><?php echo $data['integrity']['ok'] ? esc_html__( 'Uredno', 'brendigo-sidrena-cijena' ) : esc_html__( 'Provjera', 'brendigo-sidrena-cijena' ); ?></span></div>
					<div class="sid-reference-mini-metrics"><div><strong><?php echo esc_html( number_format_i18n( $data['history_total'] ) ); ?></strong><span><?php esc_html_e( 'zapisa cijena', 'brendigo-sidrena-cijena' ); ?></span></div><div><strong><?php echo esc_html( number_format_i18n( $data['archive_stats']['files'] ) ); ?></strong><span><?php esc_html_e( 'objava u arhivi', 'brendigo-sidrena-cijena' ); ?></span></div><div><strong><?php echo esc_html( absint( $data['settings']['retention_days'] ) ); ?></strong><span><?php esc_html_e( 'dana čuvanja', 'brendigo-sidrena-cijena' ); ?></span></div></div>
				</section>

				<section class="sid-card sid-reference-panel">
					<div class="sid-section-head"><div><h2><span class="dashicons dashicons-location"></span><?php esc_html_e( 'Lokacije / Poslovnice', 'brendigo-sidrena-cijena' ); ?></h2></div><a class="sid-inline-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-locations' ) ); ?>"><?php esc_html_e( 'Uredi lokacije', 'brendigo-sidrena-cijena' ); ?></a></div>
					<?php $this->dashboard_locations( $data['locations'] ); ?>
				</section>

				<?php
				$current_price_ok = 0 === absint( $data['stats']['missing_current_total'] ?? 0 );
				$lowest_price_ok  = 0 === ( absint( $data['stats']['sale_incomplete'] ?? 0 ) + absint( $data['stats']['service_sale_incomplete'] ?? 0 ) );
				$dated_price_ok   = 0 === absint( $data['stats']['missing_total'] ?? 0 );
				$price_labels_ok  = $data['total_items'] > 0 && $current_price_ok && $lowest_price_ok && $dated_price_ok;
				?>
				<section class="sid-card sid-reference-panel">
					<div class="sid-section-head"><div><h2><span class="dashicons dashicons-tag"></span><?php esc_html_e( 'Status oznake cijene', 'brendigo-sidrena-cijena' ); ?></h2></div><span class="sid-status-pill <?php echo esc_attr( $price_labels_ok ? 'is-ok' : 'is-warn' ); ?>"><?php echo $price_labels_ok ? esc_html__( 'Ispravno', 'brendigo-sidrena-cijena' ) : esc_html__( 'Provjeriti', 'brendigo-sidrena-cijena' ); ?></span></div>
					<ul class="sid-reference-checks">
						<li class="<?php echo esc_attr( $current_price_ok ? 'is-ok' : 'is-warn' ); ?>"><span class="dashicons <?php echo esc_attr( $current_price_ok ? 'dashicons-yes-alt' : 'dashicons-warning' ); ?>"></span><strong><?php esc_html_e( 'Trenutna cijena', 'brendigo-sidrena-cijena' ); ?></strong><small><?php echo $current_price_ok ? esc_html__( 'Evidentirana', 'brendigo-sidrena-cijena' ) : esc_html__( 'Nedostaje na jednoj ili više stavki', 'brendigo-sidrena-cijena' ); ?></small></li>
						<li class="<?php echo esc_attr( $lowest_price_ok ? 'is-ok' : 'is-warn' ); ?>"><span class="dashicons <?php echo esc_attr( $lowest_price_ok ? 'dashicons-yes-alt' : 'dashicons-warning' ); ?>"></span><strong><?php esc_html_e( 'Najniža cijena u 30 dana', 'brendigo-sidrena-cijena' ); ?></strong><small><?php echo $lowest_price_ok ? esc_html__( 'Nema nepotpunih aktivnih referenci', 'brendigo-sidrena-cijena' ) : esc_html__( 'Aktivno sniženje traži provjeru', 'brendigo-sidrena-cijena' ); ?></small></li>
						<li class="<?php echo esc_attr( $dated_price_ok ? 'is-ok' : 'is-warn' ); ?>"><span class="dashicons <?php echo esc_attr( $dated_price_ok ? 'dashicons-yes-alt' : 'dashicons-warning' ); ?>"></span><strong><?php esc_html_e( 'Cijena na datum', 'brendigo-sidrena-cijena' ); ?></strong><small><?php echo $dated_price_ok ? esc_html__( 'Sidrena cijena evidentirana', 'brendigo-sidrena-cijena' ) : esc_html__( 'Nedostaje na jednoj ili više stavki', 'brendigo-sidrena-cijena' ); ?></small></li>
					</ul>
				</section>
			</div>

			<section class="sid-card sid-reference-panel sid-reference-price-explainer">
				<div class="sid-section-head"><div><h2><span class="dashicons dashicons-cart"></span><?php esc_html_e( 'Kako se prikazuju cijene na Vašoj stranici?', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'SIDRENA odvaja trenutnu cijenu, najnižu cijenu u prethodnih 30 dana i referentnu cijenu na datum.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
				<?php $this->dashboard_price_education( $data['settings'] ); ?>
			</section>
		</div>
		<?php
	}

	private function woocommerce_dashboard( $data ) {
		$last_ts = ! empty( $data['last']['generated_at'] ) ? strtotime( (string) $data['last']['generated_at'] ) : 0;
		if ( $data['is_ready'] ) {
			$health_caption = __( 'sve provjere uredne', 'brendigo-sidrena-cijena' );
		} else {
			$health_caption = sprintf(
				/* translators: %d: number of technical checks that require attention. */
				_n( '%d stavka za provjeru', '%d stavki za provjeru', $data['health_issues'], 'brendigo-sidrena-cijena' ),
				$data['health_issues']
			);
		}
		$health_aria_label = sprintf(
			/* translators: %d: technical readiness percentage. */
			__( 'Tehnička spremnost: %d posto', 'brendigo-sidrena-cijena' ),
			$data['health_score']
		);
		$published_files_caption = sprintf(
			/* translators: %d: number of currently published public files. */
			_n( '%d aktualna datoteka', '%d aktualnih datoteka', absint( $data['integrity']['current_entries'] ), 'brendigo-sidrena-cijena' ),
			absint( $data['integrity']['current_entries'] )
		);
		?>
		<div class="sid-reference-dashboard sid-reference-dashboard--woocommerce">
			<div class="sid-page-head sid-reference-page-head">
				<div>
					<span class="sid-kicker"><?php esc_html_e( 'Web trgovina', 'brendigo-sidrena-cijena' ); ?></span>
					<h2><?php esc_html_e( 'Nadzorna ploča', 'brendigo-sidrena-cijena' ); ?></h2>
					<p><?php esc_html_e( 'Pregled postojećih proizvoda trgovine, cijena, povijesti i objavljenih cjenika.', 'brendigo-sidrena-cijena' ); ?></p>
				</div>
				<div class="sid-head-inline-actions">
					<a class="button sid-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-catalog' ) ); ?>"><span class="dashicons dashicons-cart"></span><?php esc_html_e( 'Proizvodi', 'brendigo-sidrena-cijena' ); ?></a>
					<a class="button button-primary sid-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidrena_generate' ), 'sidrena_generate' ) ); ?>"><span class="dashicons dashicons-update"></span><?php esc_html_e( 'Sinkroniziraj cjenike', 'brendigo-sidrena-cijena' ); ?></a>
				</div>
			</div>

			<div class="sid-reference-metrics">
				<?php $this->dashboard_metric( __( 'Ukupno proizvoda', 'brendigo-sidrena-cijena' ), absint( $data['stats']['products'] ), 'dashicons-products', __( 'postojeći katalog trgovine', 'brendigo-sidrena-cijena' ), 'blue' ); ?>
				<?php $this->dashboard_metric( __( 'Zapisa povijesti', 'brendigo-sidrena-cijena' ), $data['history_total'], 'dashicons-chart-line', __( 'promjene cijena i lokacija', 'brendigo-sidrena-cijena' ), 'teal' ); ?>
				<?php $this->dashboard_metric( __( 'Aktualni cjenici', 'brendigo-sidrena-cijena' ), $data['integrity']['current_entries'], 'dashicons-media-spreadsheet', __( 'javno dostupne datoteke', 'brendigo-sidrena-cijena' ), 'purple' ); ?>
				<?php $this->dashboard_metric( __( 'Spremnost provjera', 'brendigo-sidrena-cijena' ), $data['health_score'] . '%', 'dashicons-shield-alt', $health_caption, $data['is_ready'] ? 'ok' : 'warn' ); ?>
			</div>

			<div class="sid-reference-grid sid-reference-grid--woo-main">
				<section class="sid-card sid-reference-panel sid-changes-card">
					<div class="sid-section-head"><div><h2><?php esc_html_e( 'Nedavne promjene cijena', 'brendigo-sidrena-cijena' ); ?></h2></div><a class="sid-inline-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-support&sidrena_section=log' ) ); ?>"><?php esc_html_e( 'Pogledaj sve', 'brendigo-sidrena-cijena' ); ?></a></div>
					<?php $this->recent_changes_table( $data['changes'] ); ?>
				</section>

				<section class="sid-card sid-reference-panel sid-reference-education">
					<div class="sid-section-head"><div><span class="sid-kicker"><?php esc_html_e( 'Vodič za podatke', 'brendigo-sidrena-cijena' ); ?></span><h2><?php esc_html_e( 'Razumijevanje cijena u Sidreni', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Jasno razlikujte trenutnu cijenu, najnižu cijenu u 30 dana i referentnu cijenu na datum.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
					<?php $this->dashboard_price_education( $data['settings'] ); ?>
				</section>

				<section class="sid-card sid-reference-panel sid-reference-compliance">
					<div class="sid-section-head"><div><h2><?php esc_html_e( 'Status tehničke provjere', 'brendigo-sidrena-cijena' ); ?></h2></div><a class="sid-inline-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena&sidrena_section=compliance' ) ); ?>"><?php esc_html_e( 'Detalji', 'brendigo-sidrena-cijena' ); ?></a></div>
					<div class="sid-reference-ring" role="img" aria-label="<?php echo esc_attr( $health_aria_label ); ?>">
						<svg viewBox="0 0 42 42" aria-hidden="true" focusable="false">
							<circle class="sid-reference-ring__track" cx="21" cy="21" r="15.9155"></circle>
							<circle class="sid-reference-ring__value" cx="21" cy="21" r="15.9155" pathLength="100" stroke-dasharray="<?php echo esc_attr( $data['health_score'] . ' 100' ); ?>"></circle>
						</svg>
						<div><strong><?php echo esc_html( $data['health_score'] . '%' ); ?></strong><span><?php esc_html_e( 'tehničkih provjera', 'brendigo-sidrena-cijena' ); ?></span></div>
					</div>
					<div class="sid-reference-compliance-summary"><span class="is-ok"><?php echo esc_html( (int) ( count( $data['health_checks'] ) - $data['health_issues'] ) ); ?> <?php esc_html_e( 'uredno', 'brendigo-sidrena-cijena' ); ?></span><span class="<?php echo esc_attr( $data['health_issues'] ? 'is-warn' : 'is-ok' ); ?>"><?php echo esc_html( $data['health_issues'] ); ?> <?php esc_html_e( 'za provjeru', 'brendigo-sidrena-cijena' ); ?></span></div>
				</section>
			</div>

			<div class="sid-reference-grid sid-reference-grid--woo-bottom">
				<section class="sid-card sid-reference-panel">
					<div class="sid-section-head"><div><h2><?php esc_html_e( 'Brze radnje', 'brendigo-sidrena-cijena' ); ?></h2></div></div>
					<div class="sid-reference-action-grid sid-reference-action-grid--compact">
						<a class="sid-reference-action" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-files' ) ); ?>"><span class="dashicons dashicons-tag"></span><strong><?php esc_html_e( 'Pregledaj cjenik', 'brendigo-sidrena-cijena' ); ?></strong></a>
						<a class="sid-reference-action" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-catalog' ) ); ?>"><span class="dashicons dashicons-update"></span><strong><?php esc_html_e( 'Sinkroniziraj proizvode', 'brendigo-sidrena-cijena' ); ?></strong></a>
						<a class="sid-reference-action" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-support&sidrena_section=log' ) ); ?>"><span class="dashicons dashicons-chart-bar"></span><strong><?php esc_html_e( 'Povijest cijena', 'brendigo-sidrena-cijena' ); ?></strong></a>
						<a class="sid-reference-action" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena&sidrena_section=compliance' ) ); ?>"><span class="dashicons dashicons-shield"></span><strong><?php esc_html_e( 'Pokreni tehničku provjeru', 'brendigo-sidrena-cijena' ); ?></strong></a>
						<a class="sid-reference-action" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-files' ) ); ?>"><span class="dashicons dashicons-download"></span><strong><?php esc_html_e( 'Izvezi CSV/XML', 'brendigo-sidrena-cijena' ); ?></strong></a>
						<a class="sid-reference-action" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-settings' ) ); ?>"><span class="dashicons dashicons-admin-generic"></span><strong><?php esc_html_e( 'Postavke cijena', 'brendigo-sidrena-cijena' ); ?></strong></a>
					</div>
				</section>

				<section class="sid-card sid-reference-panel">
					<div class="sid-section-head"><div><h2><?php esc_html_e( 'Lokacije', 'brendigo-sidrena-cijena' ); ?></h2></div><a class="sid-inline-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-locations' ) ); ?>"><?php esc_html_e( 'Upravljanje lokacijama', 'brendigo-sidrena-cijena' ); ?></a></div>
					<?php $this->dashboard_locations( $data['locations'] ); ?>
				</section>

				<section class="sid-card sid-reference-panel">
					<div class="sid-section-head"><div><h2><?php esc_html_e( 'Zadnje objavljeno', 'brendigo-sidrena-cijena' ); ?></h2></div><a class="sid-inline-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-files' ) ); ?>"><?php esc_html_e( 'Pogledaj sve', 'brendigo-sidrena-cijena' ); ?></a></div>
					<div class="sid-reference-published"><span class="dashicons dashicons-media-spreadsheet"></span><div><strong><?php echo $last_ts ? esc_html( wp_date( 'd.m.Y. H:i', $last_ts ) ) : esc_html__( 'Još nema objave', 'brendigo-sidrena-cijena' ); ?></strong><small><?php echo esc_html( $published_files_caption ); ?></small></div></div>
				</section>
			</div>
		</div>
		<?php
	}

	private function dashboard_locations( $locations ) {
		$visible = array_values(
			array_filter(
				(array) $locations,
				static function ( $location ) {
					return 'yes' === ( $location['enabled'] ?? 'yes' );
				}
			)
		);
		if ( empty( $visible ) ) {
			echo '<div class="sid-table-empty">' . esc_html__( 'Nema aktivnih lokacija. Dodajte lokaciju prije objave cjenika.', 'brendigo-sidrena-cijena' ) . '</div>';
			return;
		}
		?>
		<ul class="sid-reference-location-list">
			<?php foreach ( array_slice( $visible, 0, 4 ) as $location ) : ?>
				<li><span class="dashicons dashicons-location"></span><div><strong><?php echo esc_html( $location['code'] ?? $location['id'] ?? __( 'Lokacija', 'brendigo-sidrena-cijena' ) ); ?></strong><small><?php echo esc_html( $location['address'] ?? '' ); ?></small></div><span class="sid-status-dot"></span></li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	private function dashboard_price_education( $settings ) {
		$dated_price_caption = sprintf(
			/* translators: %s: configured reference date. */
			__( 'Referentna cijena uz datum, zadano %s.', 'brendigo-sidrena-cijena' ),
			wp_date( 'd.m.Y.', strtotime( $settings['default_ref_date'] ) )
		);
		?>
		<div class="sid-price-guide sid-price-guide--reference">
			<div class="sid-price-guide__item"><span class="sid-price-guide__icon dashicons dashicons-cart"></span><h3><?php esc_html_e( 'Trenutna cijena', 'brendigo-sidrena-cijena' ); ?></h3><p><?php esc_html_e( 'Cijena koja se trenutno prikazuje kupcu i koristi za prodaju.', 'brendigo-sidrena-cijena' ); ?></p></div>
			<div class="sid-price-guide__item"><span class="sid-price-guide__icon dashicons dashicons-clock"></span><h3><?php esc_html_e( 'Najniža cijena u prethodnih 30 dana', 'brendigo-sidrena-cijena' ); ?></h3><p><?php esc_html_e( 'Najniža provjerljiva cijena u prethodnom razdoblju kada je primjenjivo.', 'brendigo-sidrena-cijena' ); ?></p></div>
			<div class="sid-price-guide__item"><span class="sid-price-guide__icon dashicons dashicons-calendar-alt"></span><h3><?php esc_html_e( 'Cijena na datum', 'brendigo-sidrena-cijena' ); ?></h3><p><?php echo esc_html( $dated_price_caption ); ?></p></div>
		</div>
		<?php
	}


	private function dashboard_metric( $label, $value, $icon, $caption, $tone = 'blue' ) {
		?>
		<section class="sid-dashboard-metric sid-dashboard-metric--<?php echo esc_attr( $tone ); ?>">
			<span class="sid-dashboard-metric__icon dashicons <?php echo esc_attr( $icon ); ?>"></span>
			<div><span><?php echo esc_html( $label ); ?></span><strong><?php echo esc_html( is_numeric( $value ) ? number_format_i18n( $value ) : $value ); ?></strong><small><?php echo esc_html( $caption ); ?></small></div>
		</section>
		<?php
	}

	private function render_price_chart( $series ) {
		if ( empty( $series['points'] ) ) {
			?>
			<div class="sid-chart-empty">
				<span class="dashicons dashicons-chart-line"></span>
				<strong><?php esc_html_e( 'Povijest cijena još nema dovoljno podataka za graf.', 'brendigo-sidrena-cijena' ); ?></strong>
				<p><?php esc_html_e( 'Sidrena će ovdje prikazati stvarno kretanje cijene nakon što zabilježi promjene ili dnevne snapshotove.', 'brendigo-sidrena-cijena' ); ?></p>
			</div>
			<?php
			return;
		}

		$points = $series['points'];
		$prices = wp_list_pluck( $points, 'price' );
		$min    = (float) min( $prices );
		$max    = (float) max( $prices );
		if ( abs( $max - $min ) < 0.000001 ) {
			$max += 1;
			$min = max( 0, $min - 1 );
		}
		$count  = count( $points );
		$coords = array();
		foreach ( $points as $index => $point ) {
			$x        = 24 + ( ( $count > 1 ? $index / ( $count - 1 ) : 0.5 ) * 672 );
			$y        = 148 - ( ( ( (float) $point['price'] - $min ) / ( $max - $min ) ) * 112 );
			$coords[] = round( $x, 1 ) . ',' . round( $y, 1 );
		}
		$line_points = implode( ' ', $coords );
		$area_points = '24,160 ' . $line_points . ' 696,160';
		$change       = (float) $series['change_pct'];
		?>
		<div class="sid-price-summary">
			<div><span><?php esc_html_e( 'Trenutna cijena', 'brendigo-sidrena-cijena' ); ?></span><strong><?php echo esc_html( Sidrena_Utils::money( $series['current'] ) . ' €' ); ?></strong></div>
			<div><span><?php esc_html_e( 'Najviša cijena', 'brendigo-sidrena-cijena' ); ?></span><strong><?php echo esc_html( Sidrena_Utils::money( $series['maximum'] ) . ' €' ); ?></strong></div>
			<div><span><?php esc_html_e( 'Najniža cijena', 'brendigo-sidrena-cijena' ); ?></span><strong><?php echo esc_html( Sidrena_Utils::money( $series['minimum'] ) . ' €' ); ?></strong></div>
			<div class="<?php echo esc_attr( $change <= 0 ? 'is-good' : 'is-neutral' ); ?>"><span><?php esc_html_e( 'Promjena', 'brendigo-sidrena-cijena' ); ?></span><strong><?php echo esc_html( ( $change > 0 ? '+' : '' ) . number_format_i18n( $change, 1 ) . '%' ); ?></strong></div>
		</div>
		<div class="sid-chart-title"><?php echo esc_html( $series['name'] ); ?></div>
		<svg class="sid-price-chart" viewBox="0 0 720 176" role="img" aria-label="<?php esc_attr_e( 'Graf kretanja cijene u posljednjih 30 dana', 'brendigo-sidrena-cijena' ); ?>" preserveAspectRatio="none">
			<line class="sid-chart-grid" x1="24" y1="36" x2="696" y2="36"></line>
			<line class="sid-chart-grid" x1="24" y1="92" x2="696" y2="92"></line>
			<line class="sid-chart-grid" x1="24" y1="148" x2="696" y2="148"></line>
			<polygon class="sid-chart-area" points="<?php echo esc_attr( $area_points ); ?>"></polygon>
			<polyline class="sid-chart-line" points="<?php echo esc_attr( $line_points ); ?>"></polyline>
			<?php foreach ( $coords as $coord ) : $xy = explode( ',', $coord ); ?>
				<circle class="sid-chart-point" cx="<?php echo esc_attr( $xy[0] ); ?>" cy="<?php echo esc_attr( $xy[1] ); ?>" r="3.5"></circle>
			<?php endforeach; ?>
		</svg>
		<?php $last_point = end( $points ); ?>
		<div class="sid-chart-axis"><span><?php echo esc_html( wp_date( 'd.m.', strtotime( $points[0]['recorded_at'] ) ) ); ?></span><span><?php esc_html_e( '30 dana', 'brendigo-sidrena-cijena' ); ?></span><span><?php echo esc_html( wp_date( 'd.m.', strtotime( $last_point['recorded_at'] ) ) ); ?></span></div>
		<?php
	}

	private function recent_changes_table( $changes ) {
		if ( empty( $changes ) ) {
			echo '<div class="sid-table-empty">' . esc_html__( 'Nema zabilježenih promjena cijena. Prikazat će se nakon prve stvarne promjene.', 'brendigo-sidrena-cijena' ) . '</div>';
			return;
		}
		?>
		<div class="sid-table-scroll">
			<table class="sid-modern-table">
				<caption class="screen-reader-text"><?php esc_html_e( 'Nedavne promjene cijena proizvoda', 'brendigo-sidrena-cijena' ); ?></caption>
				<thead><tr><th scope="col"><?php esc_html_e( 'Proizvod', 'brendigo-sidrena-cijena' ); ?></th><th scope="col"><?php esc_html_e( 'Stara cijena', 'brendigo-sidrena-cijena' ); ?></th><th scope="col"><?php esc_html_e( 'Nova cijena', 'brendigo-sidrena-cijena' ); ?></th><th scope="col"><?php esc_html_e( 'Promjena', 'brendigo-sidrena-cijena' ); ?></th><th scope="col"><?php esc_html_e( 'Datum', 'brendigo-sidrena-cijena' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $changes as $change ) : $pct = (float) $change['change_pct']; ?>
					<tr>
						<td><strong><?php echo esc_html( $change['name'] ); ?></strong></td>
						<td><?php echo esc_html( Sidrena_Utils::money( $change['old_price'] ) . ' €' ); ?></td>
						<td><strong><?php echo esc_html( Sidrena_Utils::money( $change['new_price'] ) . ' €' ); ?></strong></td>
						<td><span class="sid-change-pill <?php echo esc_attr( $pct <= 0 ? 'is-down' : 'is-up' ); ?>"><?php echo esc_html( ( $pct > 0 ? '+' : '' ) . number_format_i18n( $pct, 1 ) . '%' ); ?></span></td>
						<td><?php echo esc_html( Sidrena_Utils::format_mysql_datetime( $change['recorded_at'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private function support_card() {
		?>
		<section class="sid-card sid-support-card">
			<div class="sid-support-card__icon"><span class="dashicons dashicons-editor-help"></span></div>
			<div>
				<span class="sid-kicker"><?php esc_html_e( 'Pomoć i dokumentacija', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php esc_html_e( 'Trebate pomoć oko objave ili arhive?', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php esc_html_e( 'Otvorite SIDRENA Podršku za upute, dijagnostiku, kontakt i opcionalne usluge. Ovaj ekran ostaje fokusiran na arhivu i tehničku spremnost.', 'brendigo-sidrena-cijena' ); ?></p>
				<div class="sid-card-actions">
					<a class="button sid-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-support' ) ); ?>"><?php esc_html_e( 'Otvori podršku', 'brendigo-sidrena-cijena' ); ?></a>
					<a class="button sid-secondary" href="<?php echo esc_url( Sidrena_Utils::support_docs_url() ); ?>"><?php esc_html_e( 'Upute', 'brendigo-sidrena-cijena' ); ?></a>
				</div>
			</div>
		</section>
		<?php
	}

	private function metric_card( $label, $value, $icon, $caption, $state = '' ) {
		?>
		<section class="sid-card sid-metric <?php echo esc_attr( $state ? 'is-' . $state : '' ); ?>">
			<div class="sid-metric-top"><span><?php echo esc_html( $label ); ?></span><i class="dashicons <?php echo esc_attr( $icon ); ?>"></i></div>
			<strong><?php echo esc_html( $value ); ?></strong>
			<small><?php echo esc_html( $caption ); ?></small>
		</section>
		<?php
	}

	private function compliance_tab() {
		$stats          = $this->audit_stats();
		$settings       = Sidrena_Utils::settings();
		$last           = get_option( 'sidrena_last_run', array() );
		$file_coverage  = $this->public_file_coverage();
		$archive_stats  = Sidrena_Utils::archive_stats();
		$integrity      = Sidrena_Utils::archive_integrity();
		$product_hist   = class_exists( 'Sidrena_History' ) ? Sidrena_History::count_rows() : 0;
		$service_hist   = Sidrena_Service_History::count_rows();
		$location_hist  = class_exists( 'Sidrena_Location_History' ) ? Sidrena_Location_History::count_rows() : 0;
		$total_items    = $stats['products'] + $stats['services'];
		$anchor_ready   = max( 0, $total_items - $stats['missing_total'] );
		$sales_total    = $stats['active_sales'] + $this->active_service_sales();
		$sales_pending  = $stats['sale_incomplete'] + $stats['service_sale_incomplete'];
		$sales_ready    = max( 0, $sales_total - $sales_pending );
		$health_checks  = $this->health_checks( $stats, $last, $settings );
		$health_issues  = count( array_filter( $health_checks, static function ( $check ) { return empty( $check[0] ); } ) );
		?>
		<div class="sid-page-head">
			<div>
				<span class="sid-kicker"><?php esc_html_e( 'Tehnička kontrola podataka', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php esc_html_e( 'Centar tehničkih provjera', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php esc_html_e( 'Pregledava podatke i tehničke preduvjete koje Sidrena može provjeriti. Ovo nije pravna ocjena poslovanja niti zamjena za stručnu provjeru primjenjivih obveza.', 'brendigo-sidrena-cijena' ); ?></p>
			</div>
			<a class="button button-primary sid-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidrena_generate' ), 'sidrena_generate' ) ); ?>"><span class="dashicons dashicons-update"></span><?php esc_html_e( 'Osvježi cjenike', 'brendigo-sidrena-cijena' ); ?></a>
		</div>

		<div class="sid-grid sid-grid-4">
			<?php /* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */ ?>
			<?php $this->metric_card( __( 'Sidrene cijene', 'brendigo-sidrena-cijena' ), $anchor_ready . '/' . $total_items, 'dashicons-tag', $stats['missing_total'] ? sprintf( __( '%d stavki traži provjeru', 'brendigo-sidrena-cijena' ), $stats['missing_total'] ) : __( 'sve evidentirane', 'brendigo-sidrena-cijena' ), $stats['missing_total'] ? 'warn' : 'ok' ); ?>
			<?php /* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */ ?>
			<?php $this->metric_card( __( 'Aktivna sniženja', 'brendigo-sidrena-cijena' ), $sales_ready . '/' . $sales_total, 'dashicons-chart-line', $sales_pending ? sprintf( __( '%d bez pune reference', 'brendigo-sidrena-cijena' ), $sales_pending ) : __( 'bez otvorenih upozorenja', 'brendigo-sidrena-cijena' ), $sales_pending ? 'warn' : 'ok' ); ?>
			<?php /* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */ ?>
			<?php $this->metric_card( __( 'Aktualni cjenici', 'brendigo-sidrena-cijena' ), $file_coverage['ready'] . '/' . $file_coverage['expected'], 'dashicons-media-spreadsheet', $file_coverage['missing'] ? sprintf( __( '%d kombinacija nedostaje', 'brendigo-sidrena-cijena' ), $file_coverage['missing'] ) : __( 'očekivane datoteke postoje', 'brendigo-sidrena-cijena' ), $file_coverage['missing'] ? 'warn' : 'ok' ); ?>
			<?php /* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */ ?>
			<?php $this->metric_card( __( 'Javna arhiva', 'brendigo-sidrena-cijena' ), $archive_stats['distinct_days'] . ' d', 'dashicons-backup', sprintf( __( '%d indeksiranih datoteka', 'brendigo-sidrena-cijena' ), $archive_stats['files'] ), $integrity['ok'] ? 'ok' : 'warn' ); ?>
		</div>

		<div class="sid-grid sid-grid-2 sid-grid-main">
			<section class="sid-card">
				<div class="sid-section-head">
					<div><span class="sid-kicker"><?php esc_html_e( 'Automatske provjere', 'brendigo-sidrena-cijena' ); ?></span><h2><?php esc_html_e( 'Kontrolna lista spremnosti', 'brendigo-sidrena-cijena' ); ?></h2></div>
					<?php /* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */ ?>
					<span class="sid-status-pill <?php echo esc_attr( 0 === $health_issues ? 'is-ok' : 'is-warn' ); ?>"><?php echo 0 === $health_issues ? esc_html__( 'Nema tehničkih upozorenja', 'brendigo-sidrena-cijena' ) : esc_html( sprintf( _n( '%d stavka za provjeru', '%d stavki za provjeru', $health_issues, 'brendigo-sidrena-cijena' ), $health_issues ) ); ?></span>
				</div>
				<?php $this->health_list( $stats, $last, $settings ); ?>
			</section>

			<section class="sid-card sid-compliance-history">
				<span class="sid-kicker"><?php esc_html_e( 'Evidencija promjena', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php esc_html_e( 'Povijest se gradi kontinuirano', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php echo Sidrena_Utils::is_woocommerce_edition() ? esc_html__( 'Ovo izdanje vodi povijest WooCommerce cijena, cijena usluga i podataka po lokacijama. Javne CSV/XML objave čuvaju se prema postavljenoj politici arhive.', 'brendigo-sidrena-cijena' ) : esc_html__( 'Ovo izdanje koristi vlastiti Sidrena katalog proizvoda i usluga bez WooCommercea. Javne CSV/XML objave čuvaju se prema postavljenoj politici arhive.', 'brendigo-sidrena-cijena' ); ?></p>
				<div class="sid-history-stack">
					<div><span class="dashicons dashicons-products"></span><span><?php echo Sidrena_Utils::is_woocommerce_edition() ? esc_html__( 'Povijest cijena trgovine', 'brendigo-sidrena-cijena' ) : esc_html__( 'WordPress proizvodi', 'brendigo-sidrena-cijena' ); ?></span><strong><?php echo esc_html( Sidrena_Utils::is_woocommerce_edition() ? $product_hist : ( class_exists( 'Sidrena_Standalone' ) ? Sidrena_Standalone::count() : 0 ) ); ?></strong></div>
					<div><span class="dashicons dashicons-clipboard"></span><span><?php esc_html_e( 'Povijest usluga', 'brendigo-sidrena-cijena' ); ?></span><strong><?php echo esc_html( $service_hist ); ?></strong></div>
					<div><span class="dashicons dashicons-location-alt"></span><span><?php esc_html_e( 'Lokacijska povijest', 'brendigo-sidrena-cijena' ); ?></span><strong><?php echo esc_html( $location_hist ); ?></strong></div>
					<div><span class="dashicons dashicons-backup"></span><span><?php esc_html_e( 'Čuvanje javne arhive', 'brendigo-sidrena-cijena' ); ?></span><strong><?php echo esc_html( max( 30, absint( $settings['retention_days'] ) ) ); ?> d</strong></div>
				</div>
				<a class="button sid-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidrena_export_price_history' ), 'sidrena_export_price_history' ) ); ?>"><?php esc_html_e( 'Izvezi evidenciju promjena', 'brendigo-sidrena-cijena' ); ?></a>
			</section>
		</div>

		<div class="sid-grid sid-grid-3">
			<section class="sid-card sid-check-card <?php echo esc_attr( 0 === $stats['missing_brand'] ? 'is-ok' : 'is-warn' ); ?>">
				<span class="dashicons dashicons-awards"></span>
				<?php /* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */ ?>
				<div><h3><?php esc_html_e( 'Marka proizvoda', 'brendigo-sidrena-cijena' ); ?></h3><p><?php echo 0 === $stats['missing_brand'] ? esc_html__( 'Sve stavke proizvoda imaju prepoznatu marku.', 'brendigo-sidrena-cijena' ) : esc_html( sprintf( __( '%d stavki nema prepoznatu marku. Dopunite podatak u Sidrena katalogu ili WooCommerce proizvodu kada je integracija aktivna.', 'brendigo-sidrena-cijena' ), $stats['missing_brand'] ) ); ?></p></div>
			</section>
			<section class="sid-card sid-check-card <?php echo esc_attr( $integrity['ok'] ? 'is-ok' : 'is-warn' ); ?>">
				<span class="dashicons dashicons-shield-alt"></span>
				<div><h3><?php esc_html_e( 'Integritet arhive', 'brendigo-sidrena-cijena' ); ?></h3><p><?php echo $integrity['ok'] ? esc_html__( 'Datoteke postoje i pohranjeni SHA-256 zapisi odgovaraju.', 'brendigo-sidrena-cijena' ) : esc_html__( 'Nedostaje datoteka ili se SHA-256 ne podudara. Provjerite karticu Arhiva.', 'brendigo-sidrena-cijena' ); ?></p></div>
			</section>
			<section class="sid-card sid-check-card <?php echo esc_attr( 0 === $file_coverage['missing'] ? 'is-ok' : 'is-warn' ); ?>">
				<span class="dashicons dashicons-admin-site-alt3"></span>
				<?php /* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */ ?>
				<div><h3><?php esc_html_e( 'Lokacije × katalog × format', 'brendigo-sidrena-cijena' ); ?></h3><p><?php echo esc_html( sprintf( __( 'Očekivano %1$d, aktualno %2$d. Svaka aktivna lokacija i webshop vode se kao zaseban izlaz.', 'brendigo-sidrena-cijena' ), $file_coverage['expected'], $file_coverage['ready'] ) ); ?></p></div>
			</section>
		</div>

		<section class="sid-card sid-note">
			<div class="sid-note-icon"><span class="dashicons dashicons-info-outline"></span></div>
			<div><h2><?php esc_html_e( '30 dana arhive nije isto što i 30-dnevna najniža cijena', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Javna arhiva čuva prethodno objavljene CSV/XML cjenike. Interna povijest cijena zasebno služi za provjeru najniže cijene prije sniženja. Sidrena namjerno ne rekonstruira niti izmišlja povijest koja nije zabilježena ili uvezena iz vjerodostojne evidencije.', 'brendigo-sidrena-cijena' ); ?></p></div>
		</section>
		<?php
	}

	private function public_file_coverage() {
		$settings  = Sidrena_Utils::settings();
		$locations = array();
		foreach ( Sidrena_Utils::locations() as $location ) {
			if ( 'yes' === ( $location['enabled'] ?? '' ) ) {
				$locations[] = $location;
			}
		}

		$catalogs = array();
		if ( in_array( $settings['business_mode'], array( 'products', 'mixed' ), true ) ) {
			$catalogs[] = 'products';
		}
		if ( in_array( $settings['business_mode'], array( 'services', 'mixed' ), true ) ) {
			$catalogs[] = 'services';
		}

		$formats = array();
		if ( 'yes' === $settings['generate_csv'] ) {
			$formats[] = 'csv';
		}
		if ( 'yes' === $settings['generate_xml'] ) {
			$formats[] = 'xml';
		}

		$expected_keys = array();
		foreach ( $locations as $location ) {
			foreach ( $catalogs as $catalog ) {
				foreach ( $formats as $format ) {
					$key = implode( '|', array( Sidrena_Utils::sanitize_location_id( $location['id'] ?? '' ), $catalog, $format ) );
					$expected_keys[ $key ] = true;
				}
			}
		}

		$ready = 0;
		foreach ( Sidrena_Utils::public_index() as $entry ) {
			$key = implode( '|', array( Sidrena_Utils::sanitize_location_id( $entry['location_id'] ?? '' ), sanitize_key( $entry['catalog'] ?? '' ), sanitize_key( $entry['format'] ?? '' ) ) );
			if ( isset( $expected_keys[ $key ] ) ) {
				++$ready;
				unset( $expected_keys[ $key ] );
			}
		}

		$expected = count( $locations ) * count( $catalogs ) * count( $formats );
		return array(
			'expected' => $expected,
			'ready'    => min( $expected, $ready ),
			'missing'  => max( 0, $expected - $ready ),
		);
	}

	private function active_service_sales() {
		$query = new WP_Query(
			array(
				'post_type'      => 'sidrena_service',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => false,
				'meta_key'       => '_sidrena_service_sale', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Bounded existence/count query for one Sidrena boolean meta key.
				'meta_value'     => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Exact boolean value paired with the Sidrena meta key.
			)
		);
		return absint( $query->found_posts );
	}

	private function health_checks( $stats, $last, $settings ) {
		$locations       = Sidrena_Utils::locations();
		$missing_address = 0;
		$coverage_issue  = false;
		foreach ( $locations as $location ) {
			if ( 'yes' !== ( $location['enabled'] ?? '' ) ) {
				continue;
			}
			if ( empty( $location['address'] ) ) {
				++$missing_address;
			}
			if ( Sidrena_Utils::is_woocommerce_active() && 'webshop' !== sanitize_key( $location['kind'] ?? '' ) && $stats['products'] > 0 ) {
				if ( Sidrena_Location_Data::coverage( $location['id'] ?? '' ) < $stats['products'] ) {
					$coverage_issue = true;
				}
			}
		}

		$needs_products = in_array( $settings['business_mode'], array( 'products', 'mixed' ), true );
		$output_enabled = 'yes' === $settings['generate_csv'] || 'yes' === $settings['generate_xml'];
		$integrity      = Sidrena_Utils::archive_integrity();
		$before_eight   = isset( $settings['generation_time'] ) && strcmp( (string) $settings['generation_time'], '08:00' ) < 0;
		$cron_scheduled = (bool) wp_next_scheduled( 'sidrena_daily_generation' );
		$product_catalog_ready = Sidrena_Utils::is_wordpress_edition()
			? class_exists( 'Sidrena_Standalone' )
			: ( Sidrena_Utils::is_woocommerce_active() && class_exists( 'Sidrena_Products' ) );
		$checks = array(
			array( 0 === ( $stats['missing_current_total'] ?? 0 ), __( 'Sve objavljive stavke imaju aktualnu maloprodajnu cijenu', 'brendigo-sidrena-cijena' ), __( 'Dopunite aktualnu cijenu proizvoda ili usluge prije objave cjenika.', 'brendigo-sidrena-cijena' ) ),
			array( ! $needs_products || $product_catalog_ready, __( 'Katalog proizvoda je dostupan', 'brendigo-sidrena-cijena' ), __( 'Provjerite instalaciju odgovarajućeg Sidrena izdanja i izvora proizvoda.', 'brendigo-sidrena-cijena' ) ),
			array( ! $missing_address, __( 'Sve aktivne lokacije imaju adresu za naziv datoteke', 'brendigo-sidrena-cijena' ), __( 'Dopunite adresu u kartici Lokacije.', 'brendigo-sidrena-cijena' ) ),
			array( ! $needs_products || 0 === $stats['missing_anchor'], __( 'Proizvodi imaju sidrenu cijenu', 'brendigo-sidrena-cijena' ), __( 'Dopunite nedostajuće vrijednosti u Sidrena katalogu ili u WooCommerce proizvodima kada je integracija aktivna.', 'brendigo-sidrena-cijena' ) ),
			array( ! $needs_products || 0 === $stats['missing_brand'], __( 'Proizvodi imaju podatak o marki za digitalni cjenik', 'brendigo-sidrena-cijena' ), __( 'Dopunite marku u Sidrena katalogu; uz WooCommerce možete koristiti i Brands/pa_brand.', 'brendigo-sidrena-cijena' ) ),
			array( ! $needs_products || 0 === $stats['missing_barcode'], __( 'Proizvodi imaju barkod za digitalni cjenik', 'brendigo-sidrena-cijena' ), __( 'Dopunite Barkod iz vjerodostojne poslovne evidencije u aktivnom katalogu.', 'brendigo-sidrena-cijena' ) ),
			array( ! $needs_products || 0 === $stats['unit_price_review'], __( 'Primjenjivost cijene za jedinicu mjere pregledana je za proizvode', 'brendigo-sidrena-cijena' ), __( 'U Katalogu označite je li jedinična cijena obvezna, nije primjenjiva ili postoji propisana iznimka prema NN 105/2026.', 'brendigo-sidrena-cijena' ) ),
			array( ! $needs_products || 0 === $stats['unit_price_missing'], __( 'Stavke za koje je jedinična cijena obvezna imaju jedinicu i iznos', 'brendigo-sidrena-cijena' ), __( 'Dopunite jedinicu mjere i cijenu za jedinicu mjere za označene proizvode/varijacije.', 'brendigo-sidrena-cijena' ) ),
			array( 0 === $stats['missing_service_anchor'], __( 'Objavljene usluge imaju sidrenu cijenu', 'brendigo-sidrena-cijena' ), __( 'Dopunite usluge kojima nedostaje referentna cijena.', 'brendigo-sidrena-cijena' ) ),
			array( 0 === $stats['service_details_missing'], __( 'Objavljene usluge imaju vrstu i opseg za javni cjenik', 'brendigo-sidrena-cijena' ), __( 'Dopunite vrstu i opseg usluge kako bi javni cjenik sadržavao podatke iz NN 105/2026.', 'brendigo-sidrena-cijena' ) ),
			array( 0 === $stats['sale_incomplete'], __( 'Aktivna sniženja proizvoda imaju provjerljivu 30-dnevnu referencu ili evidentirano izuzeće', 'brendigo-sidrena-cijena' ), __( 'Za nepotpunu povijest proizvoda unesite provjerenu ručnu vrijednost.', 'brendigo-sidrena-cijena' ) ),
			array( 0 === $stats['perishable_expiry_missing'], __( 'Lako pokvarljiva roba i roba kojoj brzo istječe rok ima evidentiran krajnji rok uporabe', 'brendigo-sidrena-cijena' ), __( 'Dopunite krajnji rok uporabe na aktivnim sniženjima označenim tim izuzećem.', 'brendigo-sidrena-cijena' ) ),
			array( 0 === $stats['service_sale_incomplete'], __( 'Aktivna sniženja usluga imaju provjerljivu 30-dnevnu referencu ili evidentiranu primjenjivu iznimku', 'brendigo-sidrena-cijena' ), __( 'Za nepotpunu povijest usluge unesite provjerenu ručnu vrijednost ili, ako je stvarno primjenjivo, označite iznimku.', 'brendigo-sidrena-cijena' ) ),
			array( ! $coverage_issue, __( 'Fizičke lokacije imaju podatke o raspoloživosti po stavci', 'brendigo-sidrena-cijena' ), __( 'Uvezite lokacijsku raspoloživost; globalno Woo stanje možda nije dovoljno za fizičku poslovnicu.', 'brendigo-sidrena-cijena' ) ),
			array( $output_enabled, __( 'Automatska objava CSV/XML formata je aktivna', 'brendigo-sidrena-cijena' ), __( 'Sidrena treba automatski održavati strojno čitljive formate.', 'brendigo-sidrena-cijena' ) ),
			array( $before_eight, __( 'Automatsko dnevno generiranje postavljeno je prije 08:00', 'brendigo-sidrena-cijena' ), __( 'Postavite vrijeme prije 08:00; preporuka Sidrene je 06:30 radi operativne rezerve.', 'brendigo-sidrena-cijena' ) ),
			array( $cron_scheduled, __( 'Dnevni WP-Cron događaj za generiranje cjenika je zakazan', 'brendigo-sidrena-cijena' ), __( 'Ponovno spremite postavke ili reaktivirajte dodatak. Za strogo vrijeme izvršenja koristite pravi poslužiteljski cron koji pokreće WP-Cron.', 'brendigo-sidrena-cijena' ) ),
			array( max( 30, absint( $settings['retention_days'] ) ) >= 30, __( 'Arhiva je postavljena na najmanje 30 dana', 'brendigo-sidrena-cijena' ), __( 'Povećajte razdoblje čuvanja.', 'brendigo-sidrena-cijena' ) ),
			array( ! empty( Sidrena_Utils::public_index() ), __( 'Postoji barem jedan aktualni javni cjenik', 'brendigo-sidrena-cijena' ), __( 'Generirajte prvi cjenik.', 'brendigo-sidrena-cijena' ) ),
			array( $integrity['ok'], __( 'Indeksirane arhivske datoteke postoje i provjereni SHA-256 zapisi se podudaraju', 'brendigo-sidrena-cijena' ), __( 'Otvorite Arhiva 30+ dana i provjerite nedostajuće ili promijenjene datoteke.', 'brendigo-sidrena-cijena' ) ),
			array( empty( $last['errors'] ), __( 'Zadnje generiranje je završilo bez grešaka', 'brendigo-sidrena-cijena' ), __( 'Pregledajte upozorenja zadnjeg generiranja.', 'brendigo-sidrena-cijena' ) ),
		);
		return $checks;
	}

	private function health_list( $stats, $last, $settings ) {
		$checks = $this->health_checks( $stats, $last, $settings );

		echo '<div class="sid-health">';
		foreach ( $checks as $check ) {
			echo '<div class="sid-health-row ' . esc_attr( $check[0] ? 'is-ok' : 'is-warn' ) . '"><span class="sid-health-icon dashicons ' . esc_attr( $check[0] ? 'dashicons-yes-alt' : 'dashicons-warning' ) . '"></span><div><strong>' . esc_html( $check[1] ) . '</strong>';
			if ( ! $check[0] ) {
				echo '<small>' . esc_html( $check[2] ) . '</small>';
			}
			echo '</div></div>';
		}
		echo '</div>';

		if ( ! empty( $last['errors'] ) && is_array( $last['errors'] ) ) {
			echo '<div class="sid-errors"><strong>' . esc_html__( 'Zadnja upozorenja', 'brendigo-sidrena-cijena' ) . '</strong><ul>';
			foreach ( $last['errors'] as $error ) {
				echo '<li>' . esc_html( $error ) . '</li>';
			}
			echo '</ul></div>';
		}
	}

	private function files_tab() {
		$current          = Sidrena_Utils::public_index();
		$paths            = Sidrena_Utils::upload_paths();
		$last             = get_option( 'sidrena_last_run', array() );
		$settings         = Sidrena_Utils::settings();
		$public_page_id   = absint( get_option( 'sidrena_public_page_id', 0 ) );
		$public_page      = $public_page_id ? get_post( $public_page_id ) : null;
		$public_html_url  = Sidrena_Public::route_url( 'cjenik' );
		$archive_html_url = Sidrena_Public::route_url( 'arhiva' );

		if ( ! $public_page || 'trash' === $public_page->post_status ) {
			$public_page_id = 0;
			$public_page    = null;
		}

		$last_ts          = ! empty( $last['generated_at'] ) ? strtotime( (string) $last['generated_at'] ) : 0;
		$last_success     = $last_ts && empty( $last['errors'] ) && absint( $last['files'] ?? 0 ) > 0;
		$is_stale         = $last_ts && ( time() - $last_ts ) > ( 26 * HOUR_IN_SECONDS );
		$wp_cron_disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$next_cron        = wp_next_scheduled( 'sidrena_daily_generation' );
		$rest_enabled     = 'yes' === $settings['enable_rest_index'];
		$html_enabled     = 'yes' === $settings['enable_public_html'];
		$current_files_caption = sprintf(
			/* translators: %d: number of currently published public files. */
			_n( '%d aktualna datoteka', '%d aktualnih datoteka', count( $current ), 'brendigo-sidrena-cijena' ),
			count( $current )
		);
		$next_cron_caption = '';
		if ( $next_cron ) {
			$next_cron_caption = sprintf(
				/* translators: %s: date and time of the next scheduled WordPress cron run. */
				__( 'Sljedeći WordPress cron događaj: %s.', 'brendigo-sidrena-cijena' ),
				wp_date( 'd.m.Y. H:i', $next_cron )
			);
		}
		$formats          = array();
		if ( 'yes' === $settings['generate_csv'] ) {
			$formats[] = 'CSV';
		}
		if ( 'yes' === $settings['generate_xml'] ) {
			$formats[] = 'XML';
		}
		if ( 'yes' === $settings['publish_manifest'] ) {
			$formats[] = 'JSON';
		}
		?>
		<div class="sid-reference-files">
			<div class="sid-page-head sid-reference-page-head">
				<div>
					<span class="sid-kicker"><?php esc_html_e( 'Digitalni cjenici', 'brendigo-sidrena-cijena' ); ?></span>
					<h2><?php esc_html_e( 'Digitalni cjenici', 'brendigo-sidrena-cijena' ); ?></h2>
					<p><?php esc_html_e( 'Upravljajte objavom, automatskim generiranjem, distribucijom i arhivom stvarnih cjenika.', 'brendigo-sidrena-cijena' ); ?></p>
				</div>
				<div class="sid-head-inline-actions">
					<a class="button button-primary sid-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidrena_generate' ), 'sidrena_generate' ) ); ?>"><span class="dashicons dashicons-controls-play"></span><?php esc_html_e( 'Generiraj cjenik odmah', 'brendigo-sidrena-cijena' ); ?></a>
					<a class="button sid-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidrena_check_public_access' ), 'sidrena_check_public_access' ) ); ?>"><span class="dashicons dashicons-shield-alt"></span><?php esc_html_e( 'Provjeri javnu dostupnost', 'brendigo-sidrena-cijena' ); ?></a>
					<a class="button sid-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-settings' ) ); ?>"><span class="dashicons dashicons-admin-generic"></span><?php esc_html_e( 'Postavke objave', 'brendigo-sidrena-cijena' ); ?></a>
				</div>
			</div>

			<div class="sid-reference-metrics sid-reference-files-metrics">
				<?php $this->dashboard_metric( __( 'Zadnja publikacija', 'brendigo-sidrena-cijena' ), $last_ts ? wp_date( 'd.m.Y. H:i', $last_ts ) : '—', $last_success ? 'dashicons-yes-alt' : 'dashicons-warning', $last_success ? __( 'zadnja uspješna objava', 'brendigo-sidrena-cijena' ) : ( $last_ts ? __( 'zadnji pokušaj s upozorenjima', 'brendigo-sidrena-cijena' ) : __( 'još nema objave', 'brendigo-sidrena-cijena' ) ), $last_success && ! $is_stale ? 'ok' : 'warn' ); ?>
				<?php $this->dashboard_metric( __( 'Sljedeća publikacija', 'brendigo-sidrena-cijena' ), $next_cron ? wp_date( 'd.m.Y. H:i', $next_cron ) : '—', 'dashicons-clock', $next_cron ? __( 'automatski raspored', 'brendigo-sidrena-cijena' ) : __( 'raspored nije aktivan', 'brendigo-sidrena-cijena' ), $next_cron ? 'blue' : 'warn' ); ?>
				<?php $this->dashboard_metric( __( 'Aktivne datoteke', 'brendigo-sidrena-cijena' ), count( $current ), 'dashicons-database', $formats ? implode( ' / ', $formats ) : __( 'nema uključenog formata', 'brendigo-sidrena-cijena' ), 'purple' ); ?>
				<?php $this->dashboard_metric( __( 'Javni cjenik', 'brendigo-sidrena-cijena' ), $html_enabled ? __( 'Dostupan', 'brendigo-sidrena-cijena' ) : __( 'Isključen', 'brendigo-sidrena-cijena' ), 'dashicons-admin-site-alt3', $html_enabled ? __( 'HTML prikaz je uključen', 'brendigo-sidrena-cijena' ) : __( 'uključite ga u Postavkama', 'brendigo-sidrena-cijena' ), $html_enabled ? 'ok' : 'warn' ); ?>
			</div>

			<div class="sid-reference-grid sid-reference-files-grid">
				<section class="sid-card sid-reference-panel sid-reference-publication">
					<div class="sid-section-head"><div><h2><span class="dashicons dashicons-admin-generic"></span><?php esc_html_e( 'Postavke publikacije', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Sažetak aktivnog rasporeda i načina objave.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
					<div class="sid-reference-setting-list">
						<div><span><?php esc_html_e( 'Automatsko generiranje', 'brendigo-sidrena-cijena' ); ?></span><strong><?php echo $next_cron ? esc_html__( 'Aktivno', 'brendigo-sidrena-cijena' ) : esc_html__( 'Nije zakazano', 'brendigo-sidrena-cijena' ); ?></strong></div>
						<div><span><?php esc_html_e( 'Vrijeme generiranja', 'brendigo-sidrena-cijena' ); ?></span><strong><?php echo esc_html( $settings['generation_time'] ); ?></strong></div>
						<div><span><?php esc_html_e( 'Formati', 'brendigo-sidrena-cijena' ); ?></span><strong><?php echo esc_html( $formats ? implode( ' / ', $formats ) : '—' ); ?></strong></div>
						<div><span><?php esc_html_e( 'Čuvanje arhive', 'brendigo-sidrena-cijena' ); ?></span><strong><?php echo esc_html( absint( $settings['retention_days'] ) . ' d' ); ?></strong></div>
					</div>
					<a class="button sid-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-settings' ) ); ?>"><?php esc_html_e( 'Uredi postavke publikacije', 'brendigo-sidrena-cijena' ); ?></a>
				</section>

				<section class="sid-card sid-reference-panel sid-reference-distribution">
					<div class="sid-section-head"><div><h2><span class="dashicons dashicons-admin-links"></span><?php esc_html_e( 'Distribucija i integracije', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Javni HTML, datoteke, shortcode i programski pristup.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
					<div class="sid-reference-endpoints">
						<div class="<?php echo esc_attr( $html_enabled ? '' : 'is-disabled' ); ?>"><span><?php esc_html_e( 'Javni HTML cjenik', 'brendigo-sidrena-cijena' ); ?></span><code><?php echo esc_html( $public_html_url ); ?></code></div>
						<div class="<?php echo esc_attr( $rest_enabled ? '' : 'is-disabled' ); ?>"><span><?php esc_html_e( 'REST API', 'brendigo-sidrena-cijena' ); ?></span><code><?php echo esc_html( rest_url( 'sidrena/v1/cjenici' ) ); ?></code></div>
						<div><span><?php esc_html_e( 'Shortcode', 'brendigo-sidrena-cijena' ); ?></span><code>[sidrena_cjenik]</code></div>
						<?php if ( 'yes' === $settings['publish_manifest'] ) : ?><div><span><?php esc_html_e( 'JSON manifest', 'brendigo-sidrena-cijena' ); ?></span><code><?php echo esc_html( $paths['manifest_url'] ); ?></code></div><?php endif; ?>
					</div>
				</section>

				<section class="sid-card sid-reference-panel sid-reference-public-preview">
					<div class="sid-section-head"><div><h2><span class="dashicons dashicons-visibility"></span><?php esc_html_e( 'Javni prikaz', 'brendigo-sidrena-cijena' ); ?></h2></div><?php if ( $html_enabled ) : ?><a class="sid-inline-link" href="<?php echo esc_url( $public_html_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Otvori', 'brendigo-sidrena-cijena' ); ?><span class="dashicons dashicons-external"></span></a><?php endif; ?></div>
					<div class="sid-reference-public-preview__screen">
						<div class="sid-reference-public-preview__brand"><img src="<?php echo esc_url( SIDRENA_URL . 'assets/images/logo-horizontal-light.svg' ); ?>" alt="" width="180" height="35"></div>
						<div class="sid-reference-public-preview__body">
							<strong><?php esc_html_e( 'Cjenik proizvoda i usluga', 'brendigo-sidrena-cijena' ); ?></strong>
							<span><?php echo esc_html( $current_files_caption ); ?></span>
							<div class="sid-reference-preview-list">
								<?php if ( empty( $current ) ) : ?><span><?php esc_html_e( 'Cjenik još nije generiran.', 'brendigo-sidrena-cijena' ); ?></span><?php else : ?>
									<?php foreach ( array_slice( $current, 0, 4 ) as $file ) : ?><span><b><?php echo esc_html( strtoupper( $file['format'] ?? '' ) ); ?></b><?php echo esc_html( $file['filename'] ?? '' ); ?></span><?php endforeach; ?>
								<?php endif; ?>
							</div>
						</div>
					</div>
				</section>
			</div>

			<section class="sid-card sid-note <?php echo esc_attr( $is_stale || $wp_cron_disabled || ! $next_cron ? 'sid-note-warning' : '' ); ?>">
				<div class="sid-note-icon"><span class="dashicons <?php echo esc_attr( $is_stale || $wp_cron_disabled || ! $next_cron ? 'dashicons-warning' : 'dashicons-clock' ); ?>"></span></div>
				<div>
					<?php if ( $is_stale ) : ?>
						<h2><?php esc_html_e( 'Zadnji uspješni cjenik stariji je od 26 sati', 'brendigo-sidrena-cijena' ); ?></h2>
						<p><?php esc_html_e( 'Provjerite WP-Cron, server cron i Dnevnik. Zadnja valjana datoteka ostaje javno dostupna dok nova objava ne prođe provjeru.', 'brendigo-sidrena-cijena' ); ?></p>
					<?php elseif ( $wp_cron_disabled ) : ?>
						<h2><?php esc_html_e( 'WordPress WP-Cron je isključen', 'brendigo-sidrena-cijena' ); ?></h2>
						<p><?php esc_html_e( 'Automatsko dnevno generiranje tada ovisi o vašem server cron zadatku ili WP-CLI automatizaciji.', 'brendigo-sidrena-cijena' ); ?></p>
					<?php elseif ( ! $next_cron ) : ?>
						<h2><?php esc_html_e( 'Dnevno generiranje nije zakazano', 'brendigo-sidrena-cijena' ); ?></h2>
						<p><?php esc_html_e( 'Ponovno spremite Postavke ili provjerite cron konfiguraciju poslužitelja.', 'brendigo-sidrena-cijena' ); ?></p>
					<?php else : ?>
						<h2><?php esc_html_e( 'Automatsko generiranje je zakazano', 'brendigo-sidrena-cijena' ); ?></h2>
						<p><?php echo esc_html( $next_cron_caption ); ?></p>
					<?php endif; ?>
				</div>
			</section>

			<section class="sid-card sid-reference-panel">
				<div class="sid-section-head"><div><h2><?php esc_html_e( 'Aktualne javne datoteke', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'SHA-256 omogućuje naknadnu provjeru integriteta objavljene datoteke.', 'brendigo-sidrena-cijena' ); ?></p></div><a class="sid-inline-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-files&sidrena_section=archive' ) ); ?>"><?php esc_html_e( 'Otvori arhivu', 'brendigo-sidrena-cijena' ); ?></a></div>
				<?php $this->files_table( $current, false ); ?>
			</section>

			<section class="sid-card sid-public-page-card sid-reference-panel">
				<div class="sid-section-head">
					<div><h2><?php esc_html_e( 'WordPress stranica za javnu objavu', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Stranica “Objava cjenika” može prikazivati aktualne datoteke i javnu arhivu.', 'brendigo-sidrena-cijena' ); ?></p></div>
					<?php if ( $public_page_id && $html_enabled ) : ?><span class="sid-status-pill is-ok"><?php esc_html_e( 'Objavljeno', 'brendigo-sidrena-cijena' ); ?></span><?php elseif ( $public_page_id ) : ?><span class="sid-status-pill is-warn"><?php esc_html_e( 'HTML prikaz je isključen', 'brendigo-sidrena-cijena' ); ?></span><?php else : ?><span class="sid-status-pill is-warn"><?php esc_html_e( 'Stranica nije izrađena', 'brendigo-sidrena-cijena' ); ?></span><?php endif; ?>
				</div>
				<?php if ( $public_page_id ) : ?>
					<div class="sid-code-row"><span><?php esc_html_e( 'Javni URL', 'brendigo-sidrena-cijena' ); ?></span><code><?php echo esc_html( get_permalink( $public_page_id ) ); ?></code></div>
					<a class="button sid-secondary" href="<?php echo esc_url( get_permalink( $public_page_id ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Otvori javnu stranicu', 'brendigo-sidrena-cijena' ); ?></a>
				<?php else : ?>
					<a class="button button-primary sid-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidrena_create_public_page' ), 'sidrena_create_public_page' ) ); ?>"><?php esc_html_e( 'Izradi i objavi stranicu', 'brendigo-sidrena-cijena' ); ?></a>
				<?php endif; ?>
			</section>

			<section class="sid-card sid-code-card sid-reference-panel">
				<div class="sid-section-head"><div><h2><?php esc_html_e( 'Napredni pristup', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Dodatni endpointi i shortcodeovi za integraciju.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
				<div class="sid-code-row <?php echo esc_attr( $rest_enabled ? '' : 'is-disabled' ); ?>"><span><?php esc_html_e( 'REST indeks cjenika', 'brendigo-sidrena-cijena' ); ?></span><code><?php echo esc_html( rest_url( 'sidrena/v1/cjenici' ) ); ?></code></div>
				<div class="sid-code-row <?php echo esc_attr( $rest_enabled ? '' : 'is-disabled' ); ?>"><span><?php esc_html_e( 'Cijene u realnom vremenu', 'brendigo-sidrena-cijena' ); ?></span><code><?php echo esc_html( rest_url( 'sidrena/v1/cijene' ) ); ?></code></div>
				<div class="sid-code-row <?php echo esc_attr( $html_enabled ? '' : 'is-disabled' ); ?>"><span><?php esc_html_e( 'Javna HTML arhiva', 'brendigo-sidrena-cijena' ); ?></span><code><?php echo esc_html( $archive_html_url ); ?></code></div>
				<div class="sid-code-row"><span><?php esc_html_e( 'Kompletna Objava cjenika', 'brendigo-sidrena-cijena' ); ?></span><code>[sidrena_objava_cjenika]</code></div>
				<div class="sid-code-row"><span><?php esc_html_e( 'Arhiva', 'brendigo-sidrena-cijena' ); ?></span><code>[sidrena_arhiva]</code></div>
				<div class="sid-code-row"><span><?php esc_html_e( 'Cjenik usluga', 'brendigo-sidrena-cijena' ); ?></span><code>[sidrena_usluge]</code></div>
			</section>
		</div>
		<?php
	}


	private function archive_tab() {
		$archive   = Sidrena_Utils::archive_index();
		$stats     = Sidrena_Utils::archive_stats();
		$settings  = Sidrena_Utils::settings();
		$integrity = Sidrena_Utils::archive_integrity();
		$retention = Sidrena_Utils::archive_retention_status();
		?>
		<div class="sid-page-head"><div><span class="sid-kicker"><?php esc_html_e( 'Javna povijest', 'brendigo-sidrena-cijena' ); ?></span><h2><?php esc_html_e( 'Arhiva i tehnička spremnost', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Svaka uspješna CSV/XML objava čuva se kao zasebna javna datoteka. Minimalno razdoblje čuvanja je 30 dana, a zadana Sidrena postavka je 45 dana.', 'brendigo-sidrena-cijena' ); ?></p></div><a class="button sid-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidrena_export_archive_index' ), 'sidrena_export_archive_index' ) ); ?>"><span class="dashicons dashicons-download"></span><?php esc_html_e( 'Izvezi evidenciju arhive', 'brendigo-sidrena-cijena' ); ?></a></div>

		<div class="sid-archive-top">
			<section class="sid-card sid-archive-settings-card">
				<div class="sid-section-head"><div><span class="sid-kicker"><?php esc_html_e( 'Postavke arhive', 'brendigo-sidrena-cijena' ); ?></span><h2><?php esc_html_e( 'Čuvanje prethodnih cjenika', 'brendigo-sidrena-cijena' ); ?></h2></div><span class="sid-status-pill is-ok"><?php esc_html_e( 'Arhiva je aktivna', 'brendigo-sidrena-cijena' ); ?></span></div>
				<p><?php esc_html_e( 'Postavljeno razdoblje čuvanja ne može biti kraće od 30 dana. Aktualna datoteka dodatno se ne uklanja samo zato što je starija od arhivskog prozora.', 'brendigo-sidrena-cijena' ); ?></p>
				<div class="sid-retention-box">
					<?php /* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */ ?>
					<div><span><?php esc_html_e( 'Trajanje arhive', 'brendigo-sidrena-cijena' ); ?></span><strong><?php echo esc_html( sprintf( __( '%d dana', 'brendigo-sidrena-cijena' ), $settings['retention_days'] ) ); ?></strong></div>
					<?php /* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */ ?>
					<div><span class="dashicons dashicons-info-outline"></span><p><?php echo esc_html( sprintf( __( 'Minimum je 30 dana. Trenutačna rezerva iznad minimuma iznosi +%d dana.', 'brendigo-sidrena-cijena' ), $retention['buffer_days'] ) ); ?></p></div>
				</div>
				<a class="button sid-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-settings' ) ); ?>"><?php esc_html_e( 'Uredi postavke arhive', 'brendigo-sidrena-cijena' ); ?></a>
			</section>
			<?php $this->support_card(); ?>
		</div>

		<div class="sid-dashboard-metrics sid-dashboard-metrics--archive">
			<?php $this->dashboard_metric( __( 'Datoteke u arhivi', 'brendigo-sidrena-cijena' ), $stats['files'], 'dashicons-database', __( 'CSV/XML objave', 'brendigo-sidrena-cijena' ), 'blue' ); ?>
			<?php $this->dashboard_metric( __( 'Dani s objavama', 'brendigo-sidrena-cijena' ), $stats['distinct_days'], 'dashicons-calendar-alt', __( 'evidentirani dani', 'brendigo-sidrena-cijena' ), 'teal' ); ?>
			<?php /* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */ ?>
			<?php $this->dashboard_metric( __( 'Politika čuvanja', 'brendigo-sidrena-cijena' ), $settings['retention_days'] . ' d', 'dashicons-lock', sprintf( __( '+%d dana rezerve', 'brendigo-sidrena-cijena' ), $retention['buffer_days'] ), 'ok' ); ?>
			<?php $this->dashboard_metric( __( 'Integritet', 'brendigo-sidrena-cijena' ), $integrity['ok'] ? __( 'U redu', 'brendigo-sidrena-cijena' ) : __( 'Provjera', 'brendigo-sidrena-cijena' ), $integrity['ok'] ? 'dashicons-yes-alt' : 'dashicons-warning', $integrity['ok'] ? __( 'datoteke i SHA-256', 'brendigo-sidrena-cijena' ) : __( 'potrebna tehnička provjera', 'brendigo-sidrena-cijena' ), $integrity['ok'] ? 'ok' : 'warn' ); ?>
		</div>
		<?php $this->archive_timeline( $archive ); ?>
		<section class="sid-card">
			<div class="sid-section-head"><div><h2><?php esc_html_e( 'Arhivirane objave', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Najnovije su prikazane prve. Datoteka se razmatra za uklanjanje tek nakon isteka vlastitog roka čuvanja, uz zaštitu trenutačno važeće objave.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
			<?php $this->files_table( $archive, true ); ?>
		</section>
		<?php
	}

	private function archive_timeline( $archive ) {
		$days = array();
		foreach ( $archive as $entry ) {
			$ts = absint( $entry['generated_ts'] ?? 0 );
			if ( ! $ts ) {
				continue;
			}
			$key = wp_date( 'Y-m-d', $ts );
			if ( ! isset( $days[ $key ] ) ) {
				$days[ $key ] = 0;
			}
			++$days[ $key ];
		}

		$today = new DateTimeImmutable( 'today', wp_timezone() );
		?>
		<section class="sid-card sid-archive-coverage">
			<div class="sid-section-head">
				<div>
					<span class="sid-kicker"><?php esc_html_e( 'Pregled zadnjih 35 dana', 'brendigo-sidrena-cijena' ); ?></span>
					<h2><?php esc_html_e( 'Kalendar generiranih objava', 'brendigo-sidrena-cijena' ); ?></h2>
					<p><?php esc_html_e( 'Svaki označeni dan znači da je najmanje jedan CSV/XML cjenik spremljen u arhivu. Ovo nije pravni “score”: uslužni cjenik se prema odluci mora obnoviti pri promjeni cijene, dok trgovac cjenik proizvoda ažurira radnim danom.', 'brendigo-sidrena-cijena' ); ?></p>
				</div>
			</div>
			<div class="sid-day-strip" role="list" aria-label="<?php esc_attr_e( 'Kalendar arhive', 'brendigo-sidrena-cijena' ); ?>">
				<?php for ( $offset = 34; $offset >= 0; --$offset ) : ?>
					<?php $date = $today->modify( '-' . $offset . ' days' ); $key = $date->format( 'Y-m-d' ); $count = $days[ $key ] ?? 0; ?>
					<?php /* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */ ?>
					<div class="sid-day <?php echo esc_attr( $count ? 'has-files' : '' ); ?>" role="listitem" title="<?php echo esc_attr( $date->format( 'd.m.Y.' ) . ' · ' . sprintf( _n( '%d datoteka', '%d datoteka', $count, 'brendigo-sidrena-cijena' ), $count ) ); ?>">
						<span><?php echo esc_html( $date->format( 'd' ) ); ?></span>
						<i></i>
					</div>
				<?php endfor; ?>
			</div>
			<div class="sid-legend"><span><i class="is-filled"></i><?php esc_html_e( 'objava postoji', 'brendigo-sidrena-cijena' ); ?></span><span><i></i><?php esc_html_e( 'nema generirane objave', 'brendigo-sidrena-cijena' ); ?></span></div>
		</section>
		<?php
	}

	private function files_table( $files, $show_location = true ) {
		?>
		<div class="sid-table-wrap">
			<table class="widefat striped sid-table">
				<caption class="screen-reader-text"><?php esc_html_e( 'Generirane datoteke javnog cjenika', 'brendigo-sidrena-cijena' ); ?></caption>
				<thead><tr><?php if ( $show_location ) : ?><th scope="col"><?php esc_html_e( 'Lokacija', 'brendigo-sidrena-cijena' ); ?></th><?php endif; ?><th scope="col"><?php esc_html_e( 'Vrsta', 'brendigo-sidrena-cijena' ); ?></th><th scope="col"><?php esc_html_e( 'Format', 'brendigo-sidrena-cijena' ); ?></th><th scope="col"><?php esc_html_e( 'Redaka', 'brendigo-sidrena-cijena' ); ?></th><th scope="col"><?php esc_html_e( 'Objavljeno', 'brendigo-sidrena-cijena' ); ?></th><th scope="col"><?php esc_html_e( 'Čuvati do', 'brendigo-sidrena-cijena' ); ?></th><th scope="col">SHA-256</th><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Radnje', 'brendigo-sidrena-cijena' ); ?></span></th></tr></thead>
				<tbody>
				<?php if ( empty( $files ) ) : ?><tr><td colspan="<?php echo esc_attr( $show_location ? 8 : 7 ); ?>"><?php esc_html_e( 'Još nema generiranih datoteka.', 'brendigo-sidrena-cijena' ); ?></td></tr><?php else : ?>
					<?php foreach ( $files as $file ) : ?>
						<tr>
							<?php if ( $show_location ) : ?><td><strong><?php echo esc_html( $file['location_code'] ?? '' ); ?></strong><small class="sid-cell-sub"><?php echo esc_html( $file['kind'] ?? '' ); ?></small></td><?php endif; ?>
							<td><?php echo 'products' === ( $file['catalog'] ?? '' ) ? esc_html__( 'Proizvodi', 'brendigo-sidrena-cijena' ) : esc_html__( 'Usluge', 'brendigo-sidrena-cijena' ); ?></td>
							<td><span class="sid-file-pill"><?php echo esc_html( strtoupper( $file['format'] ?? '' ) ); ?></span></td>
							<td><?php echo esc_html( $file['rows'] ?? 0 ); ?></td>
							<td><?php echo esc_html( $file['generated_at'] ?? '' ); ?><small class="sid-cell-sub"><?php echo esc_html( $file['filename'] ?? '' ); ?></small></td>
							<td><?php echo ! empty( $file['retain_until_ts'] ) ? esc_html( wp_date( 'd.m.Y. H:i', absint( $file['retain_until_ts'] ) ) ) : '—'; ?></td>
							<td><code class="sid-hash" title="<?php echo esc_attr( $file['sha256'] ?? '' ); ?>"><?php echo esc_html( ! empty( $file['sha256'] ) ? substr( $file['sha256'], 0, 12 ) . '…' : '—' ); ?></code></td>
							<td><?php if ( ! empty( $file['url'] ) ) : ?><?php
								$file_name = (string) ( $file['filename'] ?? '' );
								$open_label = $file_name
									? sprintf(
										/* translators: %s: generated public price-list filename. */
										__( 'Otvori datoteku %s', 'brendigo-sidrena-cijena' ),
										$file_name
									)
									: __( 'Otvori datoteku cjenika', 'brendigo-sidrena-cijena' );
								?><a class="button button-small" href="<?php echo esc_url( $file['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $open_label ); ?>"><?php esc_html_e( 'Otvori', 'brendigo-sidrena-cijena' ); ?></a><?php else : ?><span class="sid-status-pill is-warn"><?php esc_html_e( 'URL nedostaje', 'brendigo-sidrena-cijena' ); ?></span><?php endif; ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private function locations_tab() {
		$locations   = Sidrena_Utils::locations();
		$stats       = $this->audit_stats();
		$woo_address = Sidrena_Utils::is_woocommerce_edition() ? Sidrena_Utils::woocommerce_store_address() : '';
		?>
		<div class="sid-page-head"><div><span class="sid-kicker"><?php esc_html_e( 'Poslovnice i webshop', 'brendigo-sidrena-cijena' ); ?></span><h2><?php esc_html_e( 'Lokacije cjenika', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Za svaku fizičku lokaciju generira se zasebna datoteka. Webshop se također vodi kao zaseban objekt. Kod fizičkih lokacija raspoloživost mora odgovarati stvarnom stanju upravo te poslovnice.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
		<form class="sid-card sid-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="sidrena_save_locations">
			<?php wp_nonce_field( 'sidrena_save_locations' ); ?>
			<div id="sid-locations" class="sid-locations" data-sidrena-woo-address="<?php echo esc_attr( $woo_address ); ?>">
				<?php foreach ( $locations as $index => $location ) : ?><?php $this->location_card( $index, $location, $stats['products'] ); ?><?php endforeach; ?>
			</div>
			<div class="sid-form-actions"><div class="sid-form-actions__group"><button type="button" class="button sid-secondary" id="sid-add-location"><span class="dashicons dashicons-plus-alt2"></span><?php esc_html_e( 'Dodaj lokaciju', 'brendigo-sidrena-cijena' ); ?></button><?php if ( $woo_address ) : ?><button type="button" class="button sid-secondary" id="sid-fill-woo-location"><span class="dashicons dashicons-store"></span><?php esc_html_e( 'Popuni adresu web trgovine', 'brendigo-sidrena-cijena' ); ?></button><?php endif; ?></div><button class="button button-primary sid-primary" type="submit"><?php esc_html_e( 'Spremi lokacije', 'brendigo-sidrena-cijena' ); ?></button></div>
		</form>
		<template id="sid-location-template"><?php $this->location_card( '__INDEX__', array( 'id' => '', 'enabled' => 'yes', 'kind' => 'prodavaonica', 'address' => '', 'code' => '', 'sequence' => 1 ), $stats['products'], true ); ?></template>
		<?php
	}

	private function location_card( $index, $location, $product_count, $template = false ) {
		$location_id = $template ? '' : ( $location['id'] ?? '' );
		$coverage    = Sidrena_Utils::is_woocommerce_edition() && class_exists( 'Sidrena_Location_Data' ) && $location_id ? Sidrena_Location_Data::coverage( $location_id ) : 0;
		$kind        = $location['kind'] ?? 'objekt';
		?>
		<div class="sid-location">
			<div class="sid-location-head">
				<?php
				$location_title = $location['code'] ?: __( 'Nova lokacija', 'brendigo-sidrena-cijena' );
				$location_address = $location['address'] ?: __( 'Adresa nije upisana', 'brendigo-sidrena-cijena' );
				$remove_label = sprintf(
					/* translators: %s: location code or fallback title. */
					__( 'Ukloni lokaciju %s', 'brendigo-sidrena-cijena' ),
					$location_title
				);
				?>
				<div><span class="sid-location-icon dashicons <?php echo esc_attr( 'webshop' === sanitize_key( $kind ) ? 'dashicons-store' : 'dashicons-location' ); ?>"></span><strong class="sid-location-title"><?php echo esc_html( $location_title ); ?></strong><small class="sid-location-address"><?php echo esc_html( $location_address ); ?></small></div>
				<div class="sid-location-actions"><label class="sid-switch"><input class="sid-location-enabled" type="checkbox" name="locations[<?php echo esc_attr( $index ); ?>][enabled]" value="yes" <?php checked( $location['enabled'] ?? '', 'yes' ); ?>><span><?php esc_html_e( 'Aktivna', 'brendigo-sidrena-cijena' ); ?></span></label><button type="button" class="button-link-delete sid-remove-location" aria-label="<?php echo esc_attr( $remove_label ); ?>"><?php esc_html_e( 'Ukloni', 'brendigo-sidrena-cijena' ); ?></button></div>
			</div>
			<div class="sid-fields sid-fields-location">
				<label><span><?php esc_html_e( 'ID lokacije', 'brendigo-sidrena-cijena' ); ?></span><input type="text" name="locations[<?php echo esc_attr( $index ); ?>][id]" value="<?php echo esc_attr( $location['id'] ?? '' ); ?>" placeholder="zagreb-centar" data-required-when-active <?php if ( 'yes' === ( $location['enabled'] ?? '' ) ) : ?>required aria-required="true"<?php else : ?>aria-required="false"<?php endif; ?>></label>
				<label><span><?php esc_html_e( 'Oblik / vrsta objekta', 'brendigo-sidrena-cijena' ); ?></span><input class="sid-location-kind" type="text" name="locations[<?php echo esc_attr( $index ); ?>][kind]" value="<?php echo esc_attr( $kind ); ?>" placeholder="prodavaonica / servis / webshop" data-required-when-active <?php if ( 'yes' === ( $location['enabled'] ?? '' ) ) : ?>required aria-required="true"<?php else : ?>aria-required="false"<?php endif; ?>></label>
				<label><span><?php esc_html_e( 'Oznaka objekta', 'brendigo-sidrena-cijena' ); ?></span><input type="text" name="locations[<?php echo esc_attr( $index ); ?>][code]" value="<?php echo esc_attr( $location['code'] ?? '' ); ?>" placeholder="P-01" data-required-when-active <?php if ( 'yes' === ( $location['enabled'] ?? '' ) ) : ?>required aria-required="true"<?php else : ?>aria-required="false"<?php endif; ?>></label>
				<label class="sid-wide"><span><?php esc_html_e( 'Adresa objekta', 'brendigo-sidrena-cijena' ); ?></span><input class="sid-location-address-input" type="text" name="locations[<?php echo esc_attr( $index ); ?>][address]" value="<?php echo esc_attr( $location['address'] ?? '' ); ?>" placeholder="Ilica 150, Zagreb" data-required-when-active <?php if ( 'yes' === ( $location['enabled'] ?? '' ) ) : ?>required aria-required="true"<?php else : ?>aria-required="false"<?php endif; ?>></label>
				<label><span><?php esc_html_e( 'Sljedeći broj pohrane', 'brendigo-sidrena-cijena' ); ?></span><input type="number" min="1" name="locations[<?php echo esc_attr( $index ); ?>][sequence]" value="<?php echo esc_attr( max( 1, absint( $location['sequence'] ?? 1 ) ) ); ?>"></label>
			</div>
			<?php if ( ! $template && 'webshop' !== sanitize_key( $kind ) && $product_count > 0 ) : ?>
				<div class="sid-coverage"><span><?php esc_html_e( 'Lokacijska raspoloživost', 'brendigo-sidrena-cijena' ); ?></span><progress class="sid-progress" max="<?php echo esc_attr( max( 1, $product_count ) ); ?>" value="<?php echo esc_attr( min( $coverage, $product_count ) ); ?>"><span><?php echo esc_html( $coverage . '/' . $product_count ); ?></span></progress><strong><?php echo esc_html( $coverage . '/' . $product_count ); ?></strong></div>
			<?php endif; ?>
		</div>
		<?php
	}

	private function settings_tab() {
		$settings = Sidrena_Utils::settings();
		?>
		<div class="sid-page-head"><div><span class="sid-kicker"><?php esc_html_e( 'Jednostavno postavljanje', 'brendigo-sidrena-cijena' ); ?></span><h2><?php esc_html_e( 'Postavke', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Odaberite koje tehničke funkcije želite koristiti. Zadane vrijednosti služe kao početna konfiguracija; Sidrena ne donosi pravni zaključak umjesto administratora i ne uključuje isključene javne funkcije bez vašeg spremanja postavki.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
		<form class="sid-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="sidrena_save_settings">
			<?php wp_nonce_field( 'sidrena_save_settings' ); ?>

			<section class="sid-card sid-settings-section">
				<div class="sid-settings-title"><span class="dashicons dashicons-admin-home"></span><div><h2><?php esc_html_e( '1. Vrsta sadržaja', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Odaberite koristi li instalacija katalog proizvoda, usluga ili oboje.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
				<div class="sid-fields"><label><span><?php esc_html_e( 'Način rada', 'brendigo-sidrena-cijena' ); ?></span><select name="business_mode"><option value="products" <?php selected( $settings['business_mode'], 'products' ); ?>><?php esc_html_e( 'Proizvodi / trgovina', 'brendigo-sidrena-cijena' ); ?></option><option value="services" <?php selected( $settings['business_mode'], 'services' ); ?>><?php esc_html_e( 'Usluge', 'brendigo-sidrena-cijena' ); ?></option><option value="mixed" <?php selected( $settings['business_mode'], 'mixed' ); ?>><?php esc_html_e( 'Proizvodi i usluge', 'brendigo-sidrena-cijena' ); ?></option></select></label></div>
			</section>

			<section class="sid-card sid-settings-section">
				<div class="sid-settings-title"><span class="dashicons dashicons-admin-settings"></span><div><h2><?php esc_html_e( '2. Objave i podaci', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Uključite samo površine i formate koje želite koristiti. Tehnička provjera može upozoriti na nedostajuću konfiguraciju, ali je neće samostalno promijeniti.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
				<div class="sid-grid sid-grid-2">
					<label class="sid-switch"><input type="checkbox" name="generate_csv" value="1" <?php checked( $settings['generate_csv'], 'yes' ); ?>><span><strong><?php esc_html_e( 'Generiraj CSV', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Izradi strojno čitljiv CSV cjenik.', 'brendigo-sidrena-cijena' ); ?></small></span></label>
					<label class="sid-switch"><input type="checkbox" name="generate_xml" value="1" <?php checked( $settings['generate_xml'], 'yes' ); ?>><span><strong><?php esc_html_e( 'Generiraj XML', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Izradi strojno čitljiv XML cjenik.', 'brendigo-sidrena-cijena' ); ?></small></span></label>
					<label class="sid-switch"><input type="checkbox" name="enable_public_html" value="1" <?php checked( $settings['enable_public_html'], 'yes' ); ?>><span><strong><?php esc_html_e( 'Javni HTML cjenik', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Omogući javni pregled aktualnih cjenika u pregledniku.', 'brendigo-sidrena-cijena' ); ?></small></span></label>
					<label class="sid-switch"><input type="checkbox" name="enable_rest_index" value="1" <?php checked( $settings['enable_rest_index'], 'yes' ); ?>><span><strong><?php esc_html_e( 'REST indeks', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Omogući javni REST pristup objavljenim podacima i aktualnim cijenama za automatizirani dohvat.', 'brendigo-sidrena-cijena' ); ?></small></span></label>
					<label class="sid-switch"><input type="checkbox" name="publish_manifest" value="1" <?php checked( $settings['publish_manifest'], 'yes' ); ?>><span><strong><?php esc_html_e( 'JSON manifest', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Objavi indeks generiranih datoteka i njihovih kontrolnih podataka.', 'brendigo-sidrena-cijena' ); ?></small></span></label>
					<label class="sid-switch"><input type="checkbox" name="strict_publication" value="1" <?php checked( $settings['strict_publication'], 'yes' ); ?>><span><strong><?php esc_html_e( 'Zaštita zadnje valjane objave', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Ne zamjenjuj zadnju valjanu objavu novom datotekom koja ne prođe internu tehničku provjeru.', 'brendigo-sidrena-cijena' ); ?></small></span></label>
					<label class="sid-switch"><input type="checkbox" name="track_price_history" value="1" <?php checked( $settings['track_price_history'], 'yes' ); ?>><span><strong><?php esc_html_e( 'Povijest cijena', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Vodi internu povijest promjena cijena za funkcije koje je koriste.', 'brendigo-sidrena-cijena' ); ?></small></span></label>
					<label class="sid-switch"><input type="checkbox" name="display_anchor" value="1" <?php checked( $settings['display_anchor'], 'yes' ); ?>><span><strong><?php esc_html_e( 'Prikaz sidrene cijene', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Prikaži spremljenu sidrenu cijenu gdje je podržan javni prikaz.', 'brendigo-sidrena-cijena' ); ?></small></span></label>
					<label class="sid-switch"><input type="checkbox" name="display_lowest_30" value="1" <?php checked( $settings['display_lowest_30'], 'yes' ); ?>><span><strong><?php esc_html_e( 'Prikaz 30-dnevne reference', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Prikaži dostupnu 30-dnevnu referencu gdje je primjenjivo i konfigurirano.', 'brendigo-sidrena-cijena' ); ?></small></span></label>
				</div>
				<div class="sid-fields">
					<label><span><?php esc_html_e( 'Opći referentni datum', 'brendigo-sidrena-cijena' ); ?></span><input type="date" name="default_ref_date" value="<?php echo esc_attr( $settings['default_ref_date'] ); ?>"><small><?php esc_html_e( 'Početna vrijednost dolazi iz dokumentiranog profila plugina. Provjerite primjenjivost na svoje poslovanje.', 'brendigo-sidrena-cijena' ); ?></small></label>
					<label><span><?php esc_html_e( 'Referentni datum za ranije obuhvaćene kategorije', 'brendigo-sidrena-cijena' ); ?></span><input type="date" name="fmcg_ref_date" value="<?php echo esc_attr( $settings['fmcg_ref_date'] ); ?>"><small><?php esc_html_e( 'Datum možete prilagoditi stvarnoj kategoriji i izvoru koji se na vas primjenjuje.', 'brendigo-sidrena-cijena' ); ?></small></label>
					<label><span><?php esc_html_e( 'CSV razdjelnik', 'brendigo-sidrena-cijena' ); ?></span><select name="csv_delimiter"><option value=";" <?php selected( $settings['csv_delimiter'], ';' ); ?>><?php esc_html_e( 'Točka-zarez (;)', 'brendigo-sidrena-cijena' ); ?></option><option value="," <?php selected( $settings['csv_delimiter'], ',' ); ?>><?php esc_html_e( 'Zarez (,)', 'brendigo-sidrena-cijena' ); ?></option><option value="tab" <?php selected( $settings['csv_delimiter'], "\t" ); ?>><?php esc_html_e( 'Tabulator', 'brendigo-sidrena-cijena' ); ?></option></select></label>
				</div>
			</section>

			<section class="sid-card sid-settings-section">
				<div class="sid-settings-title"><span class="dashicons dashicons-clock"></span><div><h2><?php esc_html_e( '3. Raspored, arhiva i upozorenja', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Odaberite vrijeme generiranja i razdoblje čuvanja koje odgovara vašoj konfiguraciji. Sidrena provjerava format vrijednosti, ali ne mijenja valjano uneseno vrijeme na temelju pravnog zaključka.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
				<div class="sid-fields">
					<label><span><?php esc_html_e( 'Vrijeme dnevnog generiranja', 'brendigo-sidrena-cijena' ); ?></span><input type="time" name="generation_time" value="<?php echo esc_attr( $settings['generation_time'] ); ?>"><small><?php esc_html_e( 'Zadano 06:30. Provjerite raspored objave koji se primjenjuje na vaše poslovanje.', 'brendigo-sidrena-cijena' ); ?></small></label>
					<label><span><?php esc_html_e( 'Čuvanje arhive (dana)', 'brendigo-sidrena-cijena' ); ?></span><input type="number" min="30" max="3650" name="retention_days" value="<?php echo esc_attr( $settings['retention_days'] ); ?>"><small><?php esc_html_e( 'Plugin tehnički koristi najmanje 30 dana, a zadana vrijednost je 45 dana.', 'brendigo-sidrena-cijena' ); ?></small></label>
					<label class="sid-switch sid-wide"><input type="checkbox" name="failure_notifications" value="1" <?php checked( $settings['failure_notifications'], 'yes' ); ?>><span><strong><?php esc_html_e( 'E-mail upozorenja', 'brendigo-sidrena-cijena' ); ?></strong><small><?php esc_html_e( 'Pošalji administratorsko upozorenje kada interno generiranje ili provjera objave prijavi problem.', 'brendigo-sidrena-cijena' ); ?></small></span></label>
					<label class="sid-wide"><span><?php esc_html_e( 'E-mail za upozorenja', 'brendigo-sidrena-cijena' ); ?></span><input type="email" maxlength="190" name="failure_email" value="<?php echo esc_attr( $settings['failure_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email', '' ) ); ?>"><small><?php esc_html_e( 'Ako je polje prazno, koristi se WordPress administratorski e-mail. Adresa se koristi samo kada su e-mail upozorenja uključena.', 'brendigo-sidrena-cijena' ); ?></small></label>
				</div>
			</section>

			<div class="sid-form-actions sid-sticky-actions"><button class="button button-primary sid-primary" type="submit"><?php esc_html_e( 'Spremi postavke', 'brendigo-sidrena-cijena' ); ?></button></div>
		</form>
		<?php
	}

	private function tools_tab() {
		$woo = Sidrena_Utils::is_woocommerce_active();
		?>
		<div class="sid-page-head">
			<div>
				<span class="sid-kicker"><?php esc_html_e( 'Uvoz i provjera', 'brendigo-sidrena-cijena' ); ?></span>
				<h2><?php esc_html_e( 'Alati', 'brendigo-sidrena-cijena' ); ?></h2>
				<p><?php echo $woo ? esc_html__( 'WooCommerce integracija je aktivna. Dostupni su Woo uvozi, lokacijski predlošci i zajednički Sidrena alati.', 'brendigo-sidrena-cijena' ) : esc_html__( 'Sidrena WordPress koristi vlastiti katalog proizvoda i alate namijenjene WordPress izdanju.', 'brendigo-sidrena-cijena' ); ?></p>
			</div>
			<span class="sid-status-pill is-ok"><?php echo esc_html( Sidrena_Utils::runtime_mode_label() ); ?></span>
		</div>

		<?php if ( $woo ) : ?>
			<div class="sid-grid sid-grid-2">
				<form class="sid-card sid-tool-card sid-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="sidrena_import_anchor"><?php wp_nonce_field( 'sidrena_import_anchor' ); ?>
					<div class="sid-tool-icon"><span class="dashicons dashicons-tag"></span></div><h2><?php esc_html_e( 'Uvoz sidrenih cijena', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'CSV stupci: sku, anchor_price, anchor_date, reference_group. Prihvaća ; , ili TAB.', 'brendigo-sidrena-cijena' ); ?></p><label class="sid-file-control"><span><?php esc_html_e( 'CSV datoteka', 'brendigo-sidrena-cijena' ); ?></span><input class="sid-file-input" type="file" name="anchor_csv" accept=".csv,text/csv,text/plain" aria-describedby="sid-anchor-csv-help" required><small id="sid-anchor-csv-help"><?php esc_html_e( 'Najviše 5 MB. Odaberite stvarnu CSV datoteku s podacima za uvoz.', 'brendigo-sidrena-cijena' ); ?></small></label><button class="button button-primary sid-primary" type="submit"><?php esc_html_e( 'Uvezi sidrene cijene', 'brendigo-sidrena-cijena' ); ?></button>
				</form>
				<form class="sid-card sid-tool-card sid-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="sidrena_import_location_data"><?php wp_nonce_field( 'sidrena_import_location_data' ); ?>
					<div class="sid-tool-icon"><span class="dashicons dashicons-location-alt"></span></div><h2><?php esc_html_e( 'Raspoloživost i cijena po lokaciji', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'CSV stupci: location_id, product_id ili sku, price, anchor_price, availability. Prazna cijena za lokaciju koristi osnovnu WooCommerce vrijednost.', 'brendigo-sidrena-cijena' ); ?></p><label class="sid-file-control"><span><?php esc_html_e( 'CSV datoteka', 'brendigo-sidrena-cijena' ); ?></span><input class="sid-file-input" type="file" name="location_csv" accept=".csv,text/csv,text/plain" aria-describedby="sid-location-csv-help" required><small id="sid-location-csv-help"><?php esc_html_e( 'Najviše 5 MB. Datoteka mora sadržavati lokaciju i identifikator proizvoda ili SKU.', 'brendigo-sidrena-cijena' ); ?></small></label><button class="button button-primary sid-primary" type="submit"><?php esc_html_e( 'Uvezi lokacijske podatke', 'brendigo-sidrena-cijena' ); ?></button>
				</form>
			</div>
			<div class="sid-grid sid-grid-2">
				<section class="sid-card sid-tool-card"><div class="sid-tool-icon"><span class="dashicons dashicons-warning"></span></div><h2><?php esc_html_e( 'Nedostajuće sidrene cijene', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Izvezite WooCommerce stavke bez sidrene cijene, dopunite ih iz vjerodostojne evidencije i vratite CSV u uvoz.', 'brendigo-sidrena-cijena' ); ?></p><a class="button sid-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidrena_export_missing' ), 'sidrena_export_missing' ) ); ?>"><?php esc_html_e( 'Preuzmi CSV za dopunu', 'brendigo-sidrena-cijena' ); ?></a></section>
				<section class="sid-card sid-tool-card"><div class="sid-tool-icon"><span class="dashicons dashicons-download"></span></div><h2><?php esc_html_e( 'Predložak lokacija', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Preuzmite aktivne lokacije i WooCommerce stavke, dopunite raspoloživost/cijene i vratite CSV u uvoz.', 'brendigo-sidrena-cijena' ); ?></p><a class="button sid-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidrena_export_location_template' ), 'sidrena_export_location_template' ) ); ?>"><?php esc_html_e( 'Preuzmi predložak', 'brendigo-sidrena-cijena' ); ?></a></section>
			</div>
		<?php else : ?>
			<div class="sid-grid sid-grid-2">
				<section class="sid-card sid-tool-card">
					<div class="sid-tool-icon"><span class="dashicons dashicons-products"></span></div>
					<h2><?php esc_html_e( 'WordPress katalog proizvoda', 'brendigo-sidrena-cijena' ); ?></h2>
					<p><?php esc_html_e( 'Dodajte proizvode ručno ili uvezite CSV/XML izravno u Sidrena katalog. WooCommerce nije potreban.', 'brendigo-sidrena-cijena' ); ?></p>
					<a class="button button-primary sid-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=sidrena-catalog' ) ); ?>"><?php esc_html_e( 'Otvori katalog i uvoz', 'brendigo-sidrena-cijena' ); ?></a>
				</section>
				<section class="sid-card sid-tool-card">
					<div class="sid-tool-icon"><span class="dashicons dashicons-clipboard"></span></div>
					<h2><?php esc_html_e( 'Katalog usluga', 'brendigo-sidrena-cijena' ); ?></h2>
					<p><?php esc_html_e( 'Usluge se mogu koristiti uz proizvode ili kao zaseban cjenik usluga.', 'brendigo-sidrena-cijena' ); ?></p>
					<a class="button sid-secondary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=sidrena_service' ) ); ?>"><?php esc_html_e( 'Otvori usluge', 'brendigo-sidrena-cijena' ); ?></a>
				</section>
			</div>
		<?php endif; ?>

		<div class="sid-grid sid-grid-2">
			<section class="sid-card sid-tool-card"><div class="sid-tool-icon"><span class="dashicons dashicons-chart-area"></span></div><h2><?php esc_html_e( 'Izvoz evidencije cijena', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Izvezite dostupnu internu evidenciju WooCommerce promjena kada je integracija aktivna, usluga i lokacijskih podataka.', 'brendigo-sidrena-cijena' ); ?></p><a class="button sid-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidrena_export_price_history' ), 'sidrena_export_price_history' ) ); ?>"><?php esc_html_e( 'Preuzmi povijest CSV', 'brendigo-sidrena-cijena' ); ?></a></section>
			<section class="sid-card sid-tool-card"><div class="sid-tool-icon"><span class="dashicons dashicons-media-spreadsheet"></span></div><h2><?php esc_html_e( 'Evidencija javne arhive', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Izvezite indeks svih objavljenih cjenika s datumom, rokom čuvanja, brojem redaka, veličinom, SHA-256 zapisom i URL-om.', 'brendigo-sidrena-cijena' ); ?></p><a class="button sid-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidrena_export_archive_index' ), 'sidrena_export_archive_index' ) ); ?>"><?php esc_html_e( 'Preuzmi indeks arhive', 'brendigo-sidrena-cijena' ); ?></a></section>
		</div>

		<section class="sid-card sid-note"><div class="sid-note-icon"><span class="dashicons dashicons-shield"></span></div><div><h2><?php echo Sidrena_Utils::is_woocommerce_edition() ? esc_html__( 'WooCommerce izdanje', 'brendigo-sidrena-cijena' ) : esc_html__( 'WordPress izdanje', 'brendigo-sidrena-cijena' ); ?></h2><p><?php echo Sidrena_Utils::is_woocommerce_edition() ? esc_html__( 'Ovaj plugin radi isključivo s WooCommerce katalogom. Za web bez WooCommercea instalirajte zasebni Sidrena WordPress paket.', 'brendigo-sidrena-cijena' ) : esc_html__( 'Ovaj plugin koristi vlastiti WordPress katalog i ne integrira WooCommerce proizvode. Za WooCommerce trgovinu instalirajte zasebni Sidrena WooCommerce paket.', 'brendigo-sidrena-cijena' ); ?></p></div></section>
		<?php
	}
	private function log_tab() {
		$rows = Sidrena_Audit::recent( 150 );
		?>
		<div class="sid-page-head"><div><span class="sid-kicker"><?php esc_html_e( 'Sljedivost', 'brendigo-sidrena-cijena' ); ?></span><h2><?php esc_html_e( 'Dnevnik važnih događaja', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Generiranje cjenika i administrativne promjene bilježe se u Dnevniku radi provjere rada i lakšeg otklanjanja pogrešaka.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
		<section class="sid-card">
			<div class="sid-table-wrap"><table class="widefat striped sid-log-table"><caption class="screen-reader-text"><?php esc_html_e( 'Dnevnik važnih SIDRENA događaja', 'brendigo-sidrena-cijena' ); ?></caption><thead><tr><th scope="col"><?php esc_html_e( 'Vrijeme', 'brendigo-sidrena-cijena' ); ?></th><th scope="col"><?php esc_html_e( 'Događaj', 'brendigo-sidrena-cijena' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'brendigo-sidrena-cijena' ); ?></th><th scope="col"><?php esc_html_e( 'Opis', 'brendigo-sidrena-cijena' ); ?></th></tr></thead><tbody>
			<?php if ( empty( $rows ) ) : ?><tr><td colspan="4"><?php esc_html_e( 'Dnevnik je zasad prazan.', 'brendigo-sidrena-cijena' ); ?></td></tr><?php endif; ?>
			<?php foreach ( $rows as $row ) : ?>
			<?php $status_labels = array( 'success' => __( 'Uspješno', 'brendigo-sidrena-cijena' ), 'warning' => __( 'Upozorenje', 'brendigo-sidrena-cijena' ), 'error' => __( 'Greška', 'brendigo-sidrena-cijena' ) ); $status = sanitize_key( $row['status'] ?? '' ); ?>
			<tr><td><?php echo esc_html( Sidrena_Utils::format_mysql_datetime( $row['created_at'] ) ); ?></td><td><code><?php echo esc_html( $row['event_type'] ); ?></code></td><td><span class="sid-status sid-status-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $status_labels[ $status ] ?? ucfirst( $status ) ); ?></span></td><td><?php echo esc_html( $row['message'] ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table></div>
		</section>
		<?php
	}

	private function rules_tab() {
		?>
		<div class="sid-page-head"><div><span class="sid-kicker"><?php esc_html_e( 'Službeni izvori', 'brendigo-sidrena-cijena' ); ?></span><h2><?php esc_html_e( 'Pravila koja Sidrena tehnički podržava', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Sažetak je informativan. Za konačnu primjenu uvijek provjerite službeni tekst propisa i pojašnjenja nadležnih tijela.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
		<div class="sid-grid sid-grid-2">
			<?php $this->rule_card( '01', __( 'Dodatna / sidrena cijena', 'brendigo-sidrena-cijena' ), __( 'Za novobuhvaćene proizvode i usluge referentna je redovna cijena na 10.09.2026.; ranije obuhvaćeni FMCG zadržava 02.05.2025. Ako je stavka na referentni dan bila na akciji, uzima se prethodna redovna cijena. Novouvedena stavka nakon referentnog dana koristi cijenu prvog uvrštenja i taj datum.', 'brendigo-sidrena-cijena' ), 'https://narodne-novine.nn.hr/clanci/sluzbeni/2026_09_101_1212.html', 'NN 101/2026, 1212' ); ?>
			<?php $this->rule_card( '02', __( 'XML ili CSV cjenik i 30-dnevna arhiva', 'brendigo-sidrena-cijena' ), __( 'Trgovci koji imaju mrežnu stranicu ažuriraju cjenik proizvoda jednom dnevno, najkasnije do 08:00 za tekući radni dan; pružatelji usluga ažuriraju cjenik usluga uslijed svake promjene, najkasnije do 08:00 dana kada objavljuju izmjenu cjenika usluga. Odluka dopušta XML ili CSV, a SIDRENA radi interoperabilnosti generira oba formata. Prethodne objave moraju ostati javno dostupne najmanje 30 dana, a tehničko rješenje mora omogućiti automatizirani dohvat aktualnih cijena u realnom vremenu.', 'brendigo-sidrena-cijena' ), 'https://narodne-novine.nn.hr/clanci/sluzbeni/2026_09_101_1213.html', 'NN 101/2026, 1213' ); ?>
			<?php $this->rule_card( '03', __( 'Detaljna pojašnjenja Ministarstva', 'brendigo-sidrena-cijena' ), __( 'Pojašnjenja pokrivaju webshopove i informativne web-stranice, zasebne podatke po poslovnici, stvarnu raspoloživost po lokaciji, novouvedene proizvode i usluge, promjene šifre/naziva, akcije, usluge bez unaprijed fiksne cijene te strukturu digitalnih cjenika. Profil na društvenoj mreži sam po sebi ne smatra se mrežnom stranicom.', 'brendigo-sidrena-cijena' ), 'https://mingo.gov.hr/print.aspx?id=10440&url=print', __( 'Ministarstvo gospodarstva · 22.09.2026.', 'brendigo-sidrena-cijena' ) ); ?>
			<?php $this->rule_card( '04', __( 'Najniža cijena u prethodnih 30 dana', 'brendigo-sidrena-cijena' ), __( 'Kod posebnih oblika prodaje robe referentna je najniža cijena primjenjivana za isti proizvod tijekom 30 dana prije početka sniženja. Za lako pokvarljivu robu i robu kojoj brzo istječe rok vrijede posebna pravila; pri takvom sniženju mora biti istaknut i krajnji rok uporabe.', 'brendigo-sidrena-cijena' ), 'https://narodne-novine.nn.hr/clanci/sluzbeni/2026_06_59_728.html', 'NN 59/2026, 728' ); ?>
			<?php $this->rule_card( '05', __( 'Maloprodajna, jedinična i cijena usluge', 'brendigo-sidrena-cijena' ), __( 'NN 105/2026 objavljen je 18.09.2026. i stupa na snagu osmoga dana od objave. Uređuje jasan prikaz maloprodajne i jedinične cijene te iznimke. Za usluge traži lako dostupan cjenik, naziv, vrstu i opseg usluge te uključivanje pripadajućih troškova u cijenu; cijena ugradbene ili zamjenske robe prikazuje se uz pripadajuću uslugu.', 'brendigo-sidrena-cijena' ), 'https://narodne-novine.nn.hr/clanci/sluzbeni/2026_09_105_1270.html', 'NN 105/2026, 1270' ); ?>
			<section class="sid-card sid-rule-card sid-rule-future"><div class="sid-rule-number">06</div><div><span class="sid-rule-tag"><?php esc_html_e( 'Praćenje promjena', 'brendigo-sidrena-cijena' ); ?></span><h3><?php esc_html_e( 'Bazna cijena u Zakonu od 17.11.2026.', 'brendigo-sidrena-cijena' ); ?></h3><p><?php esc_html_e( 'Članak 7. stavci 1. do 9. izmijenjenog Zakona počinju se primjenjivati 17.11.2026. i uvode obvezu isticanja bazne cijene te objave važećih cjenika proizvoda na mrežnim stranicama. Bazna cijena nije isto što i dodatna/sidrena cijena iz NN 101/2026. Konkretan referentni dan, proizvodi i način isticanja bazne cijene uređuju se provedbenim pravilnikom, pa Sidrena ne pretpostavlja vrijednosti koje još nisu propisane.', 'brendigo-sidrena-cijena' ); ?></p><a href="https://narodne-novine.nn.hr/clanci/sluzbeni/2026_06_59_728.html" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Otvori službeni izvor', 'brendigo-sidrena-cijena' ); ?><span class="dashicons dashicons-external"></span></a></div></section>
		</div>
		<div class="sid-page-head sid-page-head--compact"><div><span class="sid-kicker"><?php esc_html_e( 'NN 105/2026 · primjena od 26.09.2026.', 'brendigo-sidrena-cijena' ); ?></span><h2><?php esc_html_e( 'Brza provjera cijene za jedinicu mjere', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Sidrena ne zaključuje automatski pravnu kategoriju proizvoda samo iz naziva ili WooCommerce kategorije. Administrator označava primjenjivost prema stvarnom proizvodu i službenom Pravilniku.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
		<div class="sid-grid sid-grid-2">
			<section class="sid-card sid-rule-guide"><div class="sid-rule-guide__head"><span class="sid-rule-guide__icon dashicons dashicons-yes-alt"></span><div><h3><?php esc_html_e( 'Kategorije za koje se ističe jedinična cijena', 'brendigo-sidrena-cijena' ); ?></h3><p><?php esc_html_e( 'Članak 8. stavak 1. NN 105/2026.', 'brendigo-sidrena-cijena' ); ?></p></div></div><ul class="sid-rule-list"><li><?php esc_html_e( 'Hrana i hrana za životinje, osim kada je drukčije propisano.', 'brendigo-sidrena-cijena' ); ?></li><li><?php esc_html_e( 'Deterdženti, dječje pelene, boje i lakovi osim slikarskih boja.', 'brendigo-sidrena-cijena' ); ?></li><li><?php esc_html_e( 'Ulja i tekućine za motore i motorna vozila te destilirana voda.', 'brendigo-sidrena-cijena' ); ?></li><li><?php esc_html_e( 'Proizvodi za njegu, pranje i čišćenje lica i tijela, njegu kose te oralnu higijenu.', 'brendigo-sidrena-cijena' ); ?></li></ul></section>
			<section class="sid-card sid-rule-guide"><div class="sid-rule-guide__head"><span class="sid-rule-guide__icon dashicons dashicons-info-outline"></span><div><h3><?php esc_html_e( 'Propisane iznimke', 'brendigo-sidrena-cijena' ); ?></h3><p><?php esc_html_e( 'Članak 8. stavak 2. NN 105/2026.', 'brendigo-sidrena-cijena' ); ?></p></div></div><ul class="sid-rule-list"><li><?php esc_html_e( 'Pakiranja ispod 50 g ili 50 ml, poklon-paketi i kompleti te roba u posebnom obliku prodaje.', 'brendigo-sidrena-cijena' ); ?></li><li><?php esc_html_e( 'Poslastice za kućne ljubimce, kolači i alkoholna pića u pakiranjima do 100 ml.', 'brendigo-sidrena-cijena' ); ?></li><li><?php esc_html_e( 'Smrznuti deserti do 500 ml te voće i povrće koje se prodaje komadno ili u svežnju.', 'brendigo-sidrena-cijena' ); ?></li><li><?php esc_html_e( 'Za tekući medij mjerodavna je ocijeđena masa; za glaziranu hranu neto masa bez glazure.', 'brendigo-sidrena-cijena' ); ?></li></ul></section>
		</div>
		<section class="sid-card sid-note"><div class="sid-note-icon"><span class="dashicons dashicons-shield"></span></div><div><h2><?php esc_html_e( 'Tehnička provjera, ne automatska pravna odluka', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Status “obvezna”, “nije primjenjiva” ili “iznimka” služi kao evidencija odluke administratora. Sidrena provjerava jesu li potrebni podaci uneseni, ali ne klasificira proizvod umjesto odgovorne osobe.', 'brendigo-sidrena-cijena' ); ?></p></div></section>
		<div class="sid-page-head sid-page-head--compact"><div><span class="sid-kicker"><?php esc_html_e( 'Praktična pojašnjenja', 'brendigo-sidrena-cijena' ); ?></span><h2><?php esc_html_e( 'HOK — praktično pojašnjenje', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Ovi izvori pomažu u primjeni i transparentnosti, ali ne zamjenjuju primarni tekst propisa u Narodnim novinama.', 'brendigo-sidrena-cijena' ); ?></p></div></div>
		<div class="sid-grid sid-grid-2">
			<?php $this->rule_card( 'A', __( 'HOK — informacije za obrtnike', 'brendigo-sidrena-cijena' ), __( 'HOK sažima obvezu isticanja dodatne/sidrene cijene od 1.10.2026., uključujući isticanje na mrežnim stranicama i referentne datume za novobuhvaćene te ranije obuhvaćene kategorije.', 'brendigo-sidrena-cijena' ), 'https://www.hok.hr/novosti-iz-hok/dodatna-cijena-i-objava-cjenika-od-1-listopada-2026-najvaznije-informacije', 'Hrvatska obrtnička komora · 18.09.2026.' ); ?>
		</div>
		<section class="sid-card sid-note"><div class="sid-note-icon"><span class="dashicons dashicons-info-outline"></span></div><div><h2><?php esc_html_e( 'Dvije različite “30 dana” obveze', 'brendigo-sidrena-cijena' ); ?></h2><p><?php esc_html_e( 'Arhiva cjenika i najniža cijena prije sniženja nisu ista stvar. Sidrena vodi oboje odvojeno: javne CSV/XML objave čuva najmanje 30 dana, a internu povijest proizvoda i usluga koristi kao tehničku podlogu za 30-dnevnu referencu prije sniženja.', 'brendigo-sidrena-cijena' ); ?></p></div></section>
		<?php
	}

	private function rule_card( $number, $title, $text, $url, $source ) {
		?><section class="sid-card sid-rule-card"><div class="sid-rule-number"><?php echo esc_html( $number ); ?></div><div><span class="sid-rule-tag"><?php echo esc_html( $source ); ?></span><h3><?php echo esc_html( $title ); ?></h3><p><?php echo esc_html( $text ); ?></p><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Otvori službeni izvor', 'brendigo-sidrena-cijena' ); ?><span class="dashicons dashicons-external"></span></a></div></section><?php
	}

	public function save_settings() {
		$this->guard_post( 'sidrena_save_settings' );
		$current = Sidrena_Utils::settings();

		$business_mode = sanitize_key( $this->post_value( 'business_mode', $current['business_mode'] ) );
		if ( ! in_array( $business_mode, array( 'products', 'services', 'mixed' ), true ) ) {
			$business_mode = 'mixed';
		}

		$generation_time = Sidrena_Price_Rules::normalize_generation_time( $this->post_value( 'generation_time', $current['generation_time'] ) );
		$retention_days  = max( 30, min( 3650, absint( $this->post_value( 'retention_days', $current['retention_days'] ) ) ) );
		$default_ref_date = Sidrena_Utils::sanitize_date( $this->post_value( 'default_ref_date', $current['default_ref_date'] ), $current['default_ref_date'] );
		$fmcg_ref_date    = Sidrena_Utils::sanitize_date( $this->post_value( 'fmcg_ref_date', $current['fmcg_ref_date'] ), $current['fmcg_ref_date'] );

		$delimiter_input = $this->post_value( 'csv_delimiter', $current['csv_delimiter'] );
		$delimiter_input = is_scalar( $delimiter_input ) ? (string) $delimiter_input : ';';
		$csv_delimiter   = 'tab' === $delimiter_input ? "\t" : $delimiter_input;
		if ( ! in_array( $csv_delimiter, array( ';', ',', "\t" ), true ) ) {
			$csv_delimiter = ';';
		}

		$failure_raw   = trim( sanitize_text_field( $this->post_value( 'failure_email', '' ) ) );
		$failure_email = sanitize_email( $failure_raw );
		if ( '' !== $failure_raw && ( '' === $failure_email || ! is_email( $failure_email ) ) ) {
			$this->redirect( 'settings', 'settings_invalid_email' );
		}

		$new = array(
			'business_mode'         => $business_mode,
			'display_anchor'        => $this->post_checkbox( 'display_anchor' ) ? 'yes' : 'no',
			'display_lowest_30'     => $this->post_checkbox( 'display_lowest_30' ) ? 'yes' : 'no',
			'default_ref_date'      => $default_ref_date,
			'fmcg_ref_date'         => $fmcg_ref_date,
			'generate_csv'          => $this->post_checkbox( 'generate_csv' ) ? 'yes' : 'no',
			'generate_xml'          => $this->post_checkbox( 'generate_xml' ) ? 'yes' : 'no',
			'csv_delimiter'         => $csv_delimiter,
			'generation_time'       => $generation_time,
			'retention_days'        => $retention_days,
			'enable_rest_index'     => $this->post_checkbox( 'enable_rest_index' ) ? 'yes' : 'no',
			'publish_manifest'      => $this->post_checkbox( 'publish_manifest' ) ? 'yes' : 'no',
			'enable_public_html'    => $this->post_checkbox( 'enable_public_html' ) ? 'yes' : 'no',
			'strict_publication'    => $this->post_checkbox( 'strict_publication' ) ? 'yes' : 'no',
			'track_price_history'   => $this->post_checkbox( 'track_price_history' ) ? 'yes' : 'no',
			'failure_notifications' => $this->post_checkbox( 'failure_notifications' ) ? 'yes' : 'no',
			'failure_email'         => $failure_email,
		);

		update_option( 'sidrena_settings', $new, false );
		$saved = Sidrena_Utils::settings();

		wp_clear_scheduled_hook( 'sidrena_daily_generation' );
		$scheduled = wp_schedule_event( Sidrena_Utils::schedule_timestamp( $saved['generation_time'] ), 'daily', 'sidrena_daily_generation' );
		if ( ! wp_next_scheduled( 'sidrena_publication_watch' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'sidrena_publication_watch' );
		}

		Sidrena_Pricelist::queue_regeneration();
		Sidrena_Audit::log(
			'settings_save',
			false === $scheduled || is_wp_error( $scheduled ) ? 'warning' : 'success',
			false === $scheduled || is_wp_error( $scheduled ) ? __( 'Sidrena postavke su spremljene, ali dnevno generiranje nije ponovno zakazano.', 'brendigo-sidrena-cijena' ) : __( 'Sidrena postavke su spremljene i dnevni raspored je ponovno postavljen.', 'brendigo-sidrena-cijena' ),
			array( 'generation_time' => $saved['generation_time'], 'retention_days' => $saved['retention_days'] )
		);
		$this->redirect( 'settings', false === $scheduled || is_wp_error( $scheduled ) ? 'settings_saved_cron_warning' : 'saved' );
	}

	public function save_locations() {
		$this->guard_post( 'sidrena_save_locations' );
		$input = $this->post_array( 'locations' );
		if ( empty( $input ) ) {
			$this->redirect( 'locations', 'locations_required' );
		}

		$out     = array();
		$used    = array();
		$old_ids = array();
		foreach ( Sidrena_Utils::locations() as $old_location ) {
			if ( ! empty( $old_location['id'] ) ) {
				$old_ids[] = Sidrena_Utils::sanitize_location_id( $old_location['id'] );
			}
		}

		foreach ( $input as $location ) {
			if ( ! is_array( $location ) ) {
				continue;
		}

			$enabled = isset( $location['enabled'] ) ? 'yes' : 'no';
			$raw_id  = trim( sanitize_text_field( $location['id'] ?? '' ) );
			$kind    = trim( sanitize_text_field( $location['kind'] ?? '' ) );
			$address = trim( sanitize_text_field( $location['address'] ?? '' ) );
			$code    = trim( sanitize_text_field( $location['code'] ?? '' ) );

			if ( 'yes' === $enabled && ( '' === $raw_id || '' === $kind || '' === $address || '' === $code ) ) {
				$this->redirect( 'locations', 'locations_invalid' );
			}

			$id = $raw_id ? Sidrena_Utils::sanitize_location_id( $raw_id ) : 'lokacija-' . ( count( $out ) + 1 );
			if ( isset( $used[ $id ] ) ) {
				$this->redirect( 'locations', 'locations_invalid' );
			}
			$used[ $id ] = true;

			$out[] = array(
				'id'       => $id,
				'enabled'  => $enabled,
				'kind'     => $kind ?: 'objekt',
				'address'  => $address,
				'code'     => $code ?: '01',
				'sequence' => max( 1, absint( $location['sequence'] ?? 1 ) ),
			);
		}

		if ( empty( $out ) ) {
			$this->redirect( 'locations', 'locations_required' );
		}

		$new_ids = wp_list_pluck( $out, 'id' );
		if ( Sidrena_Utils::is_woocommerce_edition() && class_exists( 'Sidrena_Location_Data' ) ) {
			foreach ( array_diff( $old_ids, $new_ids ) as $deleted_id ) {
				Sidrena_Location_Data::delete_location( $deleted_id );
			}
		}
		update_option( 'sidrena_locations', $out, false );
		Sidrena_Pricelist::queue_regeneration();
		/* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */
		Sidrena_Audit::log( 'locations_save', 'success', sprintf( __( 'Spremljeno lokacija: %d.', 'brendigo-sidrena-cijena' ), count( $out ) ), array( 'count' => count( $out ) ) );
		$this->redirect( 'locations', 'saved' );
	}
	public function generate() {
		if ( ! Sidrena_Utils::current_user_can_manage() || ! check_admin_referer( 'sidrena_generate' ) ) {
			wp_die( esc_html__( 'Nedopušten zahtjev.', 'brendigo-sidrena-cijena' ) );
		}
		$success = Sidrena_Pricelist::instance()->generate_all();
		$this->redirect( 'files', $success ? 'generated' : 'generated_with_errors' );
	}

	public function create_public_page() {
		if ( ! Sidrena_Utils::current_user_can_manage() || ! check_admin_referer( 'sidrena_create_public_page' ) ) {
			wp_die( esc_html__( 'Nedopušten zahtjev.', 'brendigo-sidrena-cijena' ) );
		}

		$existing_id = absint( get_option( 'sidrena_public_page_id', 0 ) );
		if ( $existing_id ) {
			$existing = get_post( $existing_id );
			if ( $existing && 'trash' !== $existing->post_status ) {
				$this->redirect( 'files', 'public_page_exists' );
			}
		}

		$page_id = Sidrena_Public::ensure_public_page();
		if ( is_wp_error( $page_id ) || ! $page_id ) {
			$this->redirect( 'files', 'public_page_failed' );
		}
		$this->redirect( 'files', 'public_page_created' );
	}

	public function import_anchor() {
		$this->guard_post( 'sidrena_import_anchor' );
		if ( ! Sidrena_Utils::is_woocommerce_active() ) {
			$this->redirect( 'tools', 'import_failed' );
		}
		$handle = $this->open_uploaded_csv( 'anchor_csv' );
		if ( is_wp_error( $handle ) ) {
			$this->redirect( 'tools', 'import_failed' );
		}
		list( $resource, $delimiter, $map ) = $handle;
		$aliases = array(
			'sku'             => array( 'sku', 'sifra', 'šifra', 'sifra_proizvoda', 'šifra proizvoda', 'sifra_artikla' ),
			'anchor_price'    => array( 'anchor_price', 'sidrena_cijena', 'sidrena cijena', 'dodatna_cijena', 'dodatna cijena', 'sidrena_price' ),
			'anchor_date'     => array( 'anchor_date', 'datum_sidrene_cijene', 'referentni_datum' ),
			'reference_group' => array( 'reference_group', 'referentna_skupina', 'skupina' ),
		);
		$map = $this->resolve_aliases( $map, $aliases );
		if ( ! isset( $map['sku'], $map['anchor_price'] ) ) {
			fclose( $resource ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$this->redirect( 'tools', 'import_failed' );
		}

		$processed = 0;
		$updated   = 0;
		$skipped   = 0;
		while ( ( $row = fgetcsv( $resource, 0, $delimiter ) ) !== false ) {
			++$processed;
			$sku = isset( $row[ $map['sku'] ] ) ? sanitize_text_field( $row[ $map['sku'] ] ) : '';
			if ( ! $sku ) {
				++$skipped;
				continue;
			}
			$product_id = Sidrena_Utils::find_product_id_by_code( $sku );
			if ( ! $product_id || ! current_user_can( 'edit_post', $product_id ) ) {
				++$skipped;
				continue;
			}
			$price_raw = isset( $row[ $map['anchor_price'] ] ) ? sanitize_text_field( (string) $row[ $map['anchor_price'] ] ) : '';
			$price     = $this->validated_import_price( $price_raw );
			if ( null === $price ) {
				++$skipped;
				continue;
			}

			$has_anchor_date = isset( $map['anchor_date'] ) && array_key_exists( $map['anchor_date'], $row );
			$date_raw        = $has_anchor_date ? sanitize_text_field( (string) $row[ $map['anchor_date'] ] ) : '';
			$valid_date      = '' !== trim( $date_raw ) ? Sidrena_Utils::sanitize_date( $date_raw ) : '';
			if ( $has_anchor_date && '' !== trim( $date_raw ) && '' === $valid_date ) {
				++$skipped;
				continue;
			}

			$has_group = isset( $map['reference_group'] ) && array_key_exists( $map['reference_group'], $row );
			$group_raw = $has_group ? sanitize_text_field( (string) $row[ $map['reference_group'] ] ) : '';
			$group     = '' !== trim( $group_raw ) ? sanitize_key( $group_raw ) : '';
			if ( $has_group && '' !== trim( $group_raw ) && ! in_array( $group, array( 'standard', 'fmcg', 'custom' ), true ) ) {
				++$skipped;
				continue;
			}

			++$updated;
			if ( '' === $price ) {
				delete_post_meta( $product_id, '_sidrena_anchor_price' );
			} else {
				update_post_meta( $product_id, '_sidrena_anchor_price', $price );
			}
			if ( $has_anchor_date ) {
				if ( '' === $valid_date ) {
					delete_post_meta( $product_id, '_sidrena_anchor_date' );
				} else {
					update_post_meta( $product_id, '_sidrena_anchor_date', $valid_date );
				}
			}
			if ( $has_group && '' !== $group ) {
				update_post_meta( $product_id, '_sidrena_reference_group', $group );
			}
		}
		fclose( $resource ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		Sidrena_Pricelist::queue_regeneration();
		Sidrena_Audit::log(
			'anchor_import',
			'success',
			/* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */
			sprintf( __( 'Uvoz sidrenih cijena: %1$d obrađeno, %2$d ažurirano, %3$d preskočeno.', 'brendigo-sidrena-cijena' ), $processed, $updated, $skipped ),
			array( 'processed' => $processed, 'updated' => $updated, 'skipped' => $skipped )
		);
		$this->redirect( 'tools', 'imported' );
	}

	public function import_location_data() {
		$this->guard_post( 'sidrena_import_location_data' );
		if ( ! Sidrena_Utils::is_woocommerce_active() ) {
			$this->redirect( 'tools', 'location_import_failed' );
		}
		$handle = $this->open_uploaded_csv( 'location_csv' );
		if ( is_wp_error( $handle ) ) {
			$this->redirect( 'tools', 'location_import_failed' );
		}
		list( $resource, $delimiter, $map ) = $handle;
		$aliases = array(
			'location_id'  => array( 'location_id', 'lokacija', 'id_lokacije', 'id lokacije', 'oznaka_lokacije' ),
			'product_id'   => array( 'product_id', 'id_proizvoda' ),
			'sku'          => array( 'sku', 'sifra', 'šifra', 'sifra_proizvoda', 'šifra proizvoda', 'sifra_artikla' ),
			'price'        => array( 'price', 'cijena', 'maloprodajna_cijena' ),
			'anchor_price' => array( 'anchor_price', 'sidrena_cijena', 'dodatna_cijena' ),
			'availability' => array( 'availability', 'dostupnost', 'raspolozivost', 'raspoloživost' ),
		);
		$map = $this->resolve_aliases( $map, $aliases );
		if ( ! isset( $map['location_id'], $map['availability'] ) || ( ! isset( $map['sku'] ) && ! isset( $map['product_id'] ) ) ) {
			fclose( $resource ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$this->redirect( 'tools', 'location_import_failed' );
		}
		$valid_locations = array();
		foreach ( Sidrena_Utils::locations() as $location ) {
			$valid_locations[ Sidrena_Utils::sanitize_location_id( $location['id'] ?? '' ) ] = true;
		}
		$processed = 0;
		$updated   = 0;
		$skipped   = 0;
		while ( ( $row = fgetcsv( $resource, 0, $delimiter ) ) !== false ) {
			++$processed;
			$location_id = Sidrena_Utils::sanitize_location_id( $row[ $map['location_id'] ] ?? '' );
			if ( ! isset( $valid_locations[ $location_id ] ) ) {
				++$skipped;
				continue;
			}
			$product_id = 0;
			if ( isset( $map['sku'] ) ) {
				$sku = sanitize_text_field( $row[ $map['sku'] ] ?? '' );
				if ( $sku ) {
					$product_id = Sidrena_Utils::find_product_id_by_code( $sku );
				}
			}
			if ( ! $product_id && isset( $map['product_id'] ) ) {
				$product_id = absint( $row[ $map['product_id'] ] ?? 0 );
			}
			$product = $product_id ? wc_get_product( $product_id ) : false;
			if ( ! $product || ! current_user_can( 'edit_post', $product_id ) ) {
				++$skipped;
				continue;
			}
			$availability = sanitize_key( remove_accents( (string) ( $row[ $map['availability'] ] ?? '' ) ) );
			$availability = 'dostupno' === $availability ? 'dostupno' : ( 'nedostupno' === $availability ? 'nedostupno' : '' );
			if ( '' === $availability ) {
				++$skipped;
				continue;
			}
			$price        = isset( $map['price'] ) ? $this->validated_import_price( $row[ $map['price'] ] ?? '' ) : '';
			$anchor_price = isset( $map['anchor_price'] ) ? $this->validated_import_price( $row[ $map['anchor_price'] ] ?? '' ) : '';
			if ( null === $price || null === $anchor_price ) {
				++$skipped;
				continue;
			}
			$parent_id    = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
			$variation_id = $product->is_type( 'variation' ) ? $product->get_id() : 0;
			Sidrena_Location_Data::upsert( $location_id, $parent_id, $variation_id, $price, $availability, $anchor_price );
			++$updated;
		}
		fclose( $resource ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		Sidrena_Pricelist::queue_regeneration();
		Sidrena_Audit::log(
			'location_import',
			'success',
			/* translators: printf placeholders are replaced with runtime values shown to the administrator or visitor. */
			sprintf( __( 'Uvoz lokacijskih podataka: %1$d obrađeno, %2$d ažurirano, %3$d preskočeno.', 'brendigo-sidrena-cijena' ), $processed, $updated, $skipped ),
			array( 'processed' => $processed, 'updated' => $updated, 'skipped' => $skipped )
		);
		$this->redirect( 'tools', 'location_imported' );
	}

	private function open_uploaded_csv( $field ) {
		// Every caller verifies its action nonce before entering this upload helper.
		// Sanitize the uploaded-file metadata recursively before validating it.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the caller.
		$file = isset( $_FILES[ $field ] ) ? map_deep( wp_unslash( $_FILES[ $field ] ), 'sanitize_text_field' ) : array();
		if ( ! is_array( $file ) || empty( $file ) ) {
			return new WP_Error( 'upload_missing' );
		}

		$error    = isset( $file['error'] ) ? absint( $file['error'] ) : UPLOAD_ERR_NO_FILE;
		$size     = isset( $file['size'] ) ? absint( $file['size'] ) : 0;
		$tmp_name = isset( $file['tmp_name'] ) ? sanitize_text_field( (string) $file['tmp_name'] ) : '';
		$filename = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';

		if ( UPLOAD_ERR_OK !== $error || '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			return new WP_Error( 'upload_error' );
		}
		if ( $size > 5 * MB_IN_BYTES ) {
			return new WP_Error( 'upload_too_large' );
		}
		if ( 'csv' !== strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
			return new WP_Error( 'upload_extension' );
		}
		if ( ! Sidrena_Utils::uploaded_text_type_allowed( $tmp_name, $filename, array( 'csv' ) ) ) {
			return new WP_Error( 'upload_mime' );
		}
		$contents = file_get_contents( $tmp_name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $contents || '' === $contents || false !== strpos( $contents, "\0" ) ) {
			return new WP_Error( 'upload_empty' );
		}
		$contents = Sidrena_Utils::normalize_text_encoding( $contents );
		if ( '' === $contents ) {
			return new WP_Error( 'upload_encoding' );
		}
		$resource = fopen( 'php://temp/maxmemory:1048576', 'w+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $resource ) {
			return new WP_Error( 'upload_open' );
		}
		if ( ! $this->write_stream_all( $resource, $contents ) ) {
			fclose( $resource ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new WP_Error( 'upload_write' );
		}
		rewind( $resource );
		$first_line = fgets( $resource );
		if ( false === $first_line ) {
			fclose( $resource ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new WP_Error( 'upload_empty' );
		}
		$delimiter = $this->detect_delimiter( $first_line );
		rewind( $resource );
		$head = fgetcsv( $resource, 0, $delimiter );
		if ( ! $head ) {
			fclose( $resource ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new WP_Error( 'upload_header' );
		}
		$head[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $head[0] );
		$head    = array_map( array( 'Sidrena_Utils', 'import_header_key' ), $head );
		$nonempty = array_values( array_filter( $head ) );
		if ( count( $nonempty ) !== count( array_unique( $nonempty ) ) ) {
			fclose( $resource ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new WP_Error( 'upload_duplicate_headers' );
		}
		$row_count = $this->enforce_csv_row_limit( $resource, $delimiter, 50000 );
		if ( is_wp_error( $row_count ) ) {
			fclose( $resource ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return $row_count;
		}
		return array( $resource, $delimiter, array_flip( $head ) );
	}

	private function write_stream_all( $resource, $contents ) {
		$contents = (string) $contents;
		$length   = strlen( $contents );
		$offset   = 0;
		while ( $offset < $length ) {
			$written = fwrite( $resource, substr( $contents, $offset ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			if ( false === $written || 0 === $written ) {
				return false;
			}
			$offset += $written;
		}
		return true;
	}

	private function enforce_csv_row_limit( $resource, $delimiter, $row_limit = 50000 ) {
		$row_limit = min( 50000, max( 1, absint( $row_limit ) ) );
		$count     = 0;
		while ( is_resource( $resource ) && false !== ( $row = fgetcsv( $resource, 0, $delimiter ) ) ) {
			unset( $row );
			++$count;
			if ( $count > $row_limit ) {
				return new WP_Error( 'upload_row_limit', __( 'CSV ima više od dopuštenih 50.000 redaka.', 'brendigo-sidrena-cijena' ) );
			}
		}

		if ( ! is_resource( $resource ) ) {
			return new WP_Error( 'upload_open' );
		}
		rewind( $resource );
		if ( false === fgetcsv( $resource, 0, $delimiter ) ) {
			return new WP_Error( 'upload_header' );
		}
		return $count;
	}


	private function resolve_aliases( $map, $aliases ) {
		foreach ( $aliases as $canonical => $names ) {
			if ( isset( $map[ $canonical ] ) ) {
				continue;
			}
			foreach ( $names as $name ) {
				$key = Sidrena_Utils::import_header_key( $name );
				if ( isset( $map[ $key ] ) ) {
					$map[ $canonical ] = $map[ $key ];
					break;
				}
			}
			if ( 'anchor_price' === $canonical && ! isset( $map[ $canonical ] ) ) {
				foreach ( $map as $header => $index ) {
					if ( 0 === strpos( (string) $header, 'sidrena_cijena_na_' ) ) {
						$map[ $canonical ] = $index;
						break;
					}
				}
			}
		}
		return $map;
	}

	public function export_missing() {
		if ( ! Sidrena_Utils::current_user_can_manage() || ! check_admin_referer( 'sidrena_export_missing' ) ) {
			wp_die( esc_html__( 'Nedopušten zahtjev.', 'brendigo-sidrena-cijena' ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="sidrena-nedostajuce-sidrene-cijene.csv"' );
		$out = fopen( 'php://output', 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$this->safe_fputcsv( $out, array( 'sku', 'naziv', 'anchor_price', 'anchor_date', 'reference_group' ), ';' );
		foreach ( $this->catalog_items() as $item ) {
			if ( '' !== get_post_meta( $item->get_id(), '_sidrena_anchor_price', true ) ) {
				continue;
			}
			$this->safe_fputcsv( $out, array( Sidrena_Utils::get_product_code( $item ), $item->get_name(), '', '', get_post_meta( $item->get_id(), '_sidrena_reference_group', true ) ?: 'standard' ), ';' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	public function export_price_history() {
		if ( ! Sidrena_Utils::current_user_can_manage() || ! check_admin_referer( 'sidrena_export_price_history' ) ) {
			wp_die( esc_html__( 'Nedopušten zahtjev.', 'brendigo-sidrena-cijena' ) );
		}

		global $wpdb;
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="sidrena-povijest-cijena-' . esc_attr( wp_date( 'Y-m-d' ) ) . '.csv"' );
		$out = fopen( 'php://output', 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $out ) {
			wp_die( esc_html__( 'Nije moguće otvoriti izlaznu datoteku.', 'brendigo-sidrena-cijena' ) );
		}
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$this->safe_fputcsv(
			$out,
			array( 'vrsta_zapisa', 'zabiljezeno', 'lokacija', 'product_id', 'variation_id', 'service_id', 'sifra', 'naziv', 'cijena', 'redovna_cijena', 'akcijska_cijena', 'sidrena_cijena', 'dostupnost', 'izvor' ),
			';'
		);

		if ( Sidrena_Utils::is_woocommerce_edition() ) {
			$product_table = $wpdb->prefix . 'sidrena_price_history';
			$offset        = 0;
			do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Sidrena uses bounded queries against its own plugin tables.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT product_id, variation_id, price, regular_price, sale_price, recorded_at, source FROM %i ORDER BY id ASC LIMIT %d OFFSET %d",
					$product_table,
					1000,
					$offset
				),
				ARRAY_A
			);
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$item_id = absint( $row['variation_id'] ) ?: absint( $row['product_id'] );
				$product = Sidrena_Utils::is_woocommerce_active() ? wc_get_product( $item_id ) : false;
				$this->safe_fputcsv(
					$out,
					array(
						'woocommerce',
						$row['recorded_at'],
						'',
						absint( $row['product_id'] ),
						absint( $row['variation_id'] ),
						'',
						$product ? Sidrena_Utils::get_product_code( $product ) : '',
						$product ? $product->get_name() : '',
						$row['price'],
						$row['regular_price'],
						$row['sale_price'],
						'',
						'',
						$row['source'],
					),
					';'
				);
			}
				$count   = is_array( $rows ) ? count( $rows ) : 0;
				$offset += 1000;
			} while ( 1000 === $count );
		}

		$service_table = $wpdb->prefix . 'sidrena_service_price_history';
		$offset        = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Sidrena uses bounded queries against its own plugin tables.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT service_id, price, recorded_at, source FROM %i ORDER BY id ASC LIMIT %d OFFSET %d",
					$service_table,
					1000,
					$offset
				),
				ARRAY_A
			);
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$this->safe_fputcsv(
					$out,
					array(
						'usluga',
						$row['recorded_at'],
						'',
						'',
						'',
						absint( $row['service_id'] ),
						'',
						get_the_title( absint( $row['service_id'] ) ),
						$row['price'],
						'',
						'',
						get_post_meta( absint( $row['service_id'] ), '_sidrena_service_anchor_price', true ),
						'',
						$row['source'],
					),
					';'
				);
			}
			$count   = is_array( $rows ) ? count( $rows ) : 0;
			$offset += 1000;
		} while ( 1000 === $count );

		if ( class_exists( 'Sidrena_Location_History' ) ) {
			$location_table = Sidrena_Location_History::table_name();
			$offset         = 0;
			do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Sidrena uses bounded queries against its own plugin tables.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT location_id, product_id, variation_id, price, anchor_price, availability, recorded_at, source FROM %i ORDER BY id ASC LIMIT %d OFFSET %d",
					$location_table,
					1000,
					$offset
				),
				ARRAY_A
			);
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$item_id = absint( $row['variation_id'] ) ?: absint( $row['product_id'] );
				$product = Sidrena_Utils::is_woocommerce_active() ? wc_get_product( $item_id ) : false;
				$this->safe_fputcsv(
					$out,
					array(
						'lokacija',
						$row['recorded_at'],
						$row['location_id'],
						absint( $row['product_id'] ),
						absint( $row['variation_id'] ),
						'',
						$product ? Sidrena_Utils::get_product_code( $product ) : '',
						$product ? $product->get_name() : '',
						$row['price'],
						'',
						'',
						$row['anchor_price'],
						$row['availability'],
						$row['source'],
					),
					';'
				);
			}
			$count   = is_array( $rows ) ? count( $rows ) : 0;
				$offset += 1000;
			} while ( 1000 === $count );
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	private function safe_fputcsv( $handle, $fields, $delimiter = ',' ) {
		$safe = array();
		foreach ( (array) $fields as $field ) {
			$safe[] = Sidrena_Utils::csv_safe_cell( $field );
		}
		return false !== fputcsv( $handle, $safe, $delimiter );
	}

	public function export_archive_index() {
		if ( ! Sidrena_Utils::current_user_can_manage() || ! check_admin_referer( 'sidrena_export_archive_index' ) ) {
			wp_die( esc_html__( 'Nedopušten zahtjev.', 'brendigo-sidrena-cijena' ) );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="sidrena-evidencija-arhive-' . esc_attr( wp_date( 'Y-m-d' ) ) . '.csv"' );
		$out = fopen( 'php://output', 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $out ) {
			wp_die( esc_html__( 'Nije moguće otvoriti izlaznu datoteku.', 'brendigo-sidrena-cijena' ) );
		}
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$this->safe_fputcsv( $out, array( 'lokacija', 'vrsta_objekta', 'katalog', 'format', 'naziv_datoteke', 'objavljeno', 'cuvati_do', 'redaka', 'velicina_bajta', 'sha256', 'javni_url' ), ';' );

		foreach ( Sidrena_Utils::archive_index() as $entry ) {
			$this->safe_fputcsv(
				$out,
				array(
					$entry['location_code'] ?? '',
					$entry['kind'] ?? '',
					$entry['catalog'] ?? '',
					$entry['format'] ?? '',
					$entry['filename'] ?? '',
					$entry['generated_at'] ?? '',
					$entry['retain_until'] ?? '',
					(int) ( $entry['rows'] ?? 0 ),
					(int) ( $entry['bytes'] ?? 0 ),
					$entry['sha256'] ?? '',
					$entry['url'] ?? '',
				),
				';'
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	public function export_location_template() {
		if ( ! Sidrena_Utils::current_user_can_manage() || ! check_admin_referer( 'sidrena_export_location_template' ) ) {
			wp_die( esc_html__( 'Nedopušten zahtjev.', 'brendigo-sidrena-cijena' ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="sidrena-lokacije-predlozak.csv"' );
		$out = fopen( 'php://output', 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$this->safe_fputcsv( $out, array( 'location_id', 'location_code', 'product_id', 'sku', 'naziv', 'price', 'anchor_price', 'availability' ), ';' );
		foreach ( Sidrena_Utils::locations() as $location ) {
			if ( 'yes' !== ( $location['enabled'] ?? '' ) ) {
				continue;
			}
			foreach ( $this->catalog_items() as $item ) {
				$data = Sidrena_Location_Data::get_for_product( $location['id'] ?? '', $item );
				$this->safe_fputcsv( $out, array( $location['id'] ?? '', $location['code'] ?? '', $item->get_id(), Sidrena_Utils::get_product_code( $item ), $item->get_name(), $data['price'] ?? '', $data['anchor_price'] ?? '', $data['availability'] ?? '' ), ';' );
			}
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	private function service_audit_stats() {
		$stats = array(
			'services'        => 0,
			'missing_current' => 0,
			'missing_anchor'  => 0,
			'details_missing' => 0,
			'sale_incomplete' => 0,
		);
		$page       = 1;
		$batch_size = 250;

		do {
			$query = new WP_Query(
				array(
					'post_type'      => 'sidrena_service',
					'post_status'    => 'publish',
					'posts_per_page' => $batch_size,
					'paged'          => $page,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);
			$ids = is_array( $query->posts ) ? $query->posts : array();
			foreach ( $ids as $service_id ) {
				$service_id = absint( $service_id );
				if ( ! $service_id ) {
					continue;
				}
				++$stats['services'];
				if ( '' === Sidrena_Utils::decimal( get_post_meta( $service_id, '_sidrena_service_price', true ) ) ) {
					++$stats['missing_current'];
				}
				if ( '' === get_post_meta( $service_id, '_sidrena_service_anchor_price', true ) ) {
					++$stats['missing_anchor'];
				}
				if ( '' === trim( (string) get_post_meta( $service_id, '_sidrena_service_type', true ) ) || '' === trim( (string) get_post_meta( $service_id, '_sidrena_service_scope', true ) ) ) {
					++$stats['details_missing'];
				}
				if ( 'yes' === get_post_meta( $service_id, '_sidrena_service_sale', true ) ) {
					$reference = Sidrena_Service_History::sale_reference( $service_id );
					if ( 'incomplete' === $reference['status'] ) {
						++$stats['sale_incomplete'];
					}
				}
			}
			$count = count( $ids );
			++$page;
		} while ( $count === $batch_size );

		wp_reset_postdata();
		return $stats;
	}


	private function audit_stats() {
		$products        = 0;
		$missing_current = 0;
		$missing         = 0;
		$sale_incomplete           = 0;
		$active_sales              = 0;
		$perishable_expiry_missing = 0;
		$missing_brand             = 0;
		$missing_barcode           = 0;
		$unit_price_review         = 0;
		$unit_price_missing        = 0;
		foreach ( $this->catalog_items() as $item ) {
			++$products;
			if ( '' === Sidrena_Utils::decimal( $item->get_price() ) ) {
				++$missing_current;
			}
			if ( '' === get_post_meta( $item->get_id(), '_sidrena_anchor_price', true ) ) {
				++$missing;
			}
			$brand_product = $item->is_type( 'variation' ) ? wc_get_product( $item->get_parent_id() ) : $item;
			if ( ! trim( (string) Sidrena_Utils::get_brand( $brand_product ) ) ) {
				++$missing_brand;
			}
			if ( ! trim( (string) Sidrena_Utils::get_barcode( $item ) ) ) {
				++$missing_barcode;
			}
			$unit_status = sanitize_key( (string) Sidrena_Utils::product_meta_with_parent( $item, '_sidrena_unit_price_status', 'review' ) );
			if ( ! $unit_status || 'review' === $unit_status ) {
				++$unit_price_review;
			} elseif ( 'required' === $unit_status ) {
				$unit       = trim( (string) Sidrena_Utils::product_meta_with_parent( $item, '_sidrena_unit' ) );
				$unit_price = Sidrena_Utils::decimal( Sidrena_Utils::product_meta_with_parent( $item, '_sidrena_unit_price' ) );
				if ( '' === $unit || '' === $unit_price ) {
					++$unit_price_missing;
				}
			}
			if ( $item->is_on_sale() ) {
				++$active_sales;
				$reference = Sidrena_History::sale_reference( $item );
				if ( 'incomplete' === $reference['status'] ) {
					++$sale_incomplete;
				}
				$exemption = sanitize_key( (string) Sidrena_Utils::product_meta_with_parent( $item, '_sidrena_sale_reference_exemption' ) );
				if ( in_array( $exemption, array( 'perishable', 'fast_expiry' ), true ) && ! Sidrena_Utils::sanitize_date( Sidrena_Utils::product_meta_with_parent( $item, '_sidrena_expiry_date' ) ) ) {
					++$perishable_expiry_missing;
				}
			}
		}


		if ( Sidrena_Utils::is_wordpress_edition() ) {
			$standalone                = Sidrena_Standalone::audit_stats();
			$products                  = $standalone['products'];
			$missing_current           = $standalone['missing_current'];
			$missing                   = $standalone['missing_anchor'];
			$missing_brand             = $standalone['missing_brand'];
			$missing_barcode           = $standalone['missing_barcode'];
			$unit_price_review         = $standalone['unit_price_review'];
			$unit_price_missing        = $standalone['unit_price_missing'];
			$active_sales              = $standalone['active_sales'];
			$sale_incomplete           = $standalone['sale_incomplete'];
			$perishable_expiry_missing = 0;
		}

		$service_stats            = $this->service_audit_stats();
		$services                 = $service_stats['services'];
		$missing_service_current = $service_stats['missing_current'];
		$missing_service_anchor  = $service_stats['missing_anchor'];
		$service_details_missing = $service_stats['details_missing'];
		$service_sale_incomplete = $service_stats['sale_incomplete'];
		$settings = Sidrena_Utils::settings();
		$issues   = $missing_current + $missing_service_current + $missing + $missing_brand + $missing_barcode + $unit_price_review + $unit_price_missing + $missing_service_anchor + $service_details_missing + $sale_incomplete + $service_sale_incomplete + $perishable_expiry_missing;
		if ( 'no' === $settings['generate_csv'] && 'no' === $settings['generate_xml'] ) {
			++$issues;
		}
		if ( 'yes' !== $settings['enable_rest_index'] ) {
			++$issues;
		}
		if ( ! wp_next_scheduled( 'sidrena_daily_generation' ) || ! isset( $settings['generation_time'] ) || strcmp( (string) $settings['generation_time'], '08:00' ) >= 0 ) {
			++$issues;
		}
		return array(
			'products'               => $products,
			'missing_current'        => $missing_current,
			'missing_anchor'         => $missing,
			'missing_brand'          => $missing_brand,
			'missing_barcode'        => $missing_barcode,
			'unit_price_review'      => $unit_price_review,
			'unit_price_missing'     => $unit_price_missing,
			'services'               => $services,
			'missing_service_current' => $missing_service_current,
			'missing_service_anchor' => $missing_service_anchor,
			'service_details_missing' => $service_details_missing,
			'missing_current_total'  => $missing_current + $missing_service_current,
			'missing_total'          => $missing + $missing_service_anchor,
			'active_sales'           => $active_sales,
			'sale_incomplete'         => $sale_incomplete,
			'perishable_expiry_missing' => $perishable_expiry_missing,
			'service_sale_incomplete' => $service_sale_incomplete,
			'issues'                  => $issues,
		);
	}

	private function catalog_items() {
		if ( ! Sidrena_Utils::is_woocommerce_active() ) {
			return;
		}
		$page = 1;
		do {
			$query = new WC_Product_Query( array( 'limit' => 100, 'page' => $page, 'status' => array( 'publish' ), 'return' => 'objects', 'orderby' => 'ID', 'order' => 'ASC' ) );
			$products = $query->get_products();
			foreach ( $products as $product ) {
				if ( $product->is_type( 'variable' ) ) {
					foreach ( $product->get_children() as $variation_id ) {
						$variation = wc_get_product( $variation_id );
						if ( $variation ) {
							yield $variation;
						}
					}
					continue;
				}
				yield $product;
			}
			++$page;
		} while ( count( $products ) === 100 );
	}

	private function validated_import_price( $value ) {
		return Sidrena_Utils::validated_nonnegative_decimal( $value );
	}

	private function detect_delimiter( $line ) {
		$candidates = array( ';', ',', "\t" );
		$best       = ';';
		$best_count = -1;
		foreach ( $candidates as $candidate ) {
			$count = substr_count( (string) $line, $candidate );
			if ( $count > $best_count ) {
				$best       = $candidate;
				$best_count = $count;
			}
		}
		return $best;
	}

	private function post_value( $key, $default = '' ) {
		// Nonce verification is performed by the action-specific guard before this helper is used.
		// Sanitize before validating the scalar shape so malformed array input cannot leak into field handlers.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by guard_post() in every caller.
		$value = isset( $_POST[ $key ] ) ? map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_text_field' ) : $default;
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $default;
	}

	private function post_checkbox( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the action-specific guard before this helper is used.
		return isset( $_POST[ $key ] );
	}

	private function post_array( $key ) {
		// Nonce verification is performed by the action-specific guard before this helper is used.
		// Sanitize recursively first, then validate the resulting shape.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by guard_post() in every caller.
		$value = isset( $_POST[ $key ] ) ? map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_text_field' ) : array();
		return is_array( $value ) ? $value : array();
	}


	public function check_public_access() {
		$this->guard_post( 'sidrena_check_public_access' );
		$entries = Sidrena_Utils::public_index();
		$paths   = Sidrena_Utils::upload_paths();
		$checked = 0;
		$passed  = 0;
		$failed  = array();
		$unknown = array();

		if ( empty( $entries ) ) {
			Sidrena_Audit::log( 'public_access_check', 'warning', __( 'Nema aktualnih javnih datoteka za HTTP provjeru.', 'brendigo-sidrena-cijena' ) );
			$this->redirect( 'files', 'public_access_empty' );
		}

		foreach ( $entries as $entry ) {
			$filename = basename( (string) ( $entry['filename'] ?? '' ) );
			$url      = isset( $entry['url'] ) ? esc_url_raw( (string) $entry['url'] ) : '';
			$local    = $filename ? trailingslashit( (string) $paths['archive_dir'] ) . $filename : '';
			++$checked;

			if ( ! $filename || ! $url || ! $this->is_generated_public_url( $url, (string) $paths['archive_url'] ) ) {
				$failed[] = array(
					'file'   => $filename ? $filename : '(bez naziva)',
					'url'    => $url,
					'reason' => 'invalid_generated_url',
				);
				continue;
			}

			if ( ! $local || ! is_file( $local ) || ! is_readable( $local ) ) {
				$failed[] = array( 'file' => $filename, 'url' => $url, 'reason' => 'local_file_missing_or_unreadable' );
				continue;
			}

			$local_size = filesize( $local );
			if ( false === $local_size || $local_size < 1 ) {
				$failed[] = array( 'file' => $filename, 'url' => $url, 'reason' => 'local_file_empty' );
				continue;
			}

			$expected_size = absint( $entry['bytes'] ?? 0 );
			if ( $expected_size && $expected_size !== (int) $local_size ) {
				$failed[] = array(
					'file'          => $filename,
					'url'           => $url,
					'reason'        => 'local_size_mismatch',
					'expected_size' => $expected_size,
					'actual_size'   => (int) $local_size,
				);
				continue;
			}

			$expected_hash = strtolower( trim( (string) ( $entry['sha256'] ?? '' ) ) );
			if ( $expected_hash && 1 === preg_match( '/^[a-f0-9]{64}$/', $expected_hash ) && function_exists( 'hash_file' ) ) {
				$actual_hash = strtolower( (string) hash_file( 'sha256', $local ) );
				if ( ! $actual_hash || ! hash_equals( $expected_hash, $actual_hash ) ) {
					$failed[] = array( 'file' => $filename, 'url' => $url, 'reason' => 'local_sha256_mismatch' );
					continue;
				}
			}

			$check_url = add_query_arg( 'sidrena_verify', (string) time(), $url );
			$args      = array(
				'timeout'             => 12,
				'redirection'         => 3,
				'limit_response_size' => 16384,
				'headers'             => array(
					'Accept'        => 'text/csv, application/xml, text/xml, application/octet-stream, */*;q=0.1',
					'Cache-Control' => 'no-cache, no-store, max-age=0',
					'Pragma'        => 'no-cache',
					'Range'         => 'bytes=0-16383',
				),
			);

			$transport       = 'safe';
			$allow_same_host = null;

			/*
			 * Some hosts resolve their own public hostname to a private/loopback
			 * address. WordPress safe HTTP validation rejects that by default even
			 * when the same URL is public to visitors. The URL has already passed
			 * the strict generated-archive origin/path check above, so when the core
			 * validator rejects only that same-site URL we temporarily allow exactly
			 * its host through the external-host filter for this one safe request.
			 */
			if ( ! wp_http_validate_url( $check_url ) ) {
				$expected_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
				if ( $expected_host ) {
					$allow_same_host = static function ( $external, $host ) use ( $expected_host ) {
						return strtolower( (string) $host ) === $expected_host ? true : $external;
					};
					add_filter( 'http_request_host_is_external', $allow_same_host, 10, 2 );
					$transport = 'safe_same_origin';
				}
			}

			$response = wp_safe_remote_get( $check_url, $args );
			if ( $allow_same_host ) {
				remove_filter( 'http_request_host_is_external', $allow_same_host, 10 );
			}

			if ( is_wp_error( $response ) ) {
				$unknown[] = array(
					'file'      => $filename,
					'url'       => $url,
					'reason'    => 'loopback_transport_error',
					'transport' => $transport,
					'error'     => sanitize_text_field( $response->get_error_message() ),
				);
				continue;
			}

			$code         = absint( wp_remote_retrieve_response_code( $response ) );
			$content_type = sanitize_text_field( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
			$body         = (string) wp_remote_retrieve_body( $response );
			$sample       = ltrim( $body, "\xEF\xBB\xBF \t\n\r\0\x0B" );

			if ( $code < 200 || $code >= 300 ) {
				$failed[] = array(
					'file'         => $filename,
					'url'          => $url,
					'reason'       => 'http_status',
					'http_status'  => $code,
					'content_type' => $content_type,
					'transport'    => $transport,
				);
				continue;
			}

			if ( '' === trim( $body ) ) {
				$failed[] = array( 'file' => $filename, 'url' => $url, 'reason' => 'empty_http_body', 'http_status' => $code, 'transport' => $transport );
				continue;
			}

			if ( 0 === stripos( $sample, '<!doctype html' ) || 0 === stripos( $sample, '<html' ) ) {
				$failed[] = array(
					'file'         => $filename,
					'url'          => $url,
					'reason'       => 'html_instead_of_file',
					'http_status'  => $code,
					'content_type' => $content_type,
					'transport'    => $transport,
				);
				continue;
			}

			++$passed;
		}

		if ( $failed ) {
			Sidrena_Audit::log(
				'public_access_check',
				'error',
				/* translators: 1: checked files, 2: confirmed failures, 3: transport-only unknown results. */
				sprintf( __( 'Provjera javnih cjenika: %1$d provjereno, %2$d potvrđenih problema, %3$d transportno neodređeno.', 'brendigo-sidrena-cijena' ), $checked, count( $failed ), count( $unknown ) ),
				array( 'checked' => $checked, 'passed' => $passed, 'failed' => array_slice( $failed, 0, 20 ), 'unknown' => array_slice( $unknown, 0, 20 ) )
			);
			$this->redirect( 'files', 'public_access_failed' );
		}

		if ( $unknown ) {
			Sidrena_Audit::log(
				'public_access_check',
				'warning',
				/* translators: 1: locally valid files, 2: URLs the server could not confirm over HTTP. */
				sprintf( __( 'Lokalni integritet je valjan za %1$d datoteka, ali %2$d URL-ova nije moguće potvrditi server-side HTTP zahtjevom.', 'brendigo-sidrena-cijena' ), $checked, count( $unknown ) ),
				array( 'checked' => $checked, 'passed' => $passed, 'unknown' => array_slice( $unknown, 0, 20 ) )
			);
			$this->redirect( 'files', 'public_access_unverified' );
		}

		Sidrena_Audit::log(
			'public_access_check',
			'success',
			/* translators: %d is the number of public files checked successfully. */
			sprintf( __( 'HTTP provjera javnih cjenika uspješna: %d datoteka.', 'brendigo-sidrena-cijena' ), $passed ),
			array( 'checked' => $checked, 'passed' => $passed )
		);
		$this->redirect( 'files', 'public_access_ok' );
	}

	private function is_generated_public_url( $url, $archive_base ) {
		$url          = esc_url_raw( (string) $url );
		$archive_base = esc_url_raw( trailingslashit( (string) $archive_base ) );
		if ( ! $url || ! $archive_base ) {
			return false;
		}

		$target = wp_parse_url( $url );
		$base   = wp_parse_url( $archive_base );
		if ( ! is_array( $target ) || ! is_array( $base ) ) {
			return false;
		}

		$target_scheme = strtolower( (string) ( $target['scheme'] ?? '' ) );
		$base_scheme   = strtolower( (string) ( $base['scheme'] ?? '' ) );
		$target_host   = strtolower( (string) ( $target['host'] ?? '' ) );
		$base_host     = strtolower( (string) ( $base['host'] ?? '' ) );
		if ( ! in_array( $target_scheme, array( 'http', 'https' ), true ) || $target_scheme !== $base_scheme || ! $target_host || $target_host !== $base_host ) {
			return false;
		}

		$default_port = 'https' === $base_scheme ? 443 : 80;
		$target_port  = isset( $target['port'] ) ? absint( $target['port'] ) : $default_port;
		$base_port    = isset( $base['port'] ) ? absint( $base['port'] ) : $default_port;
		if ( $target_port !== $base_port || isset( $target['user'] ) || isset( $target['pass'] ) ) {
			return false;
		}

		$target_path = rawurldecode( (string) ( $target['path'] ?? '' ) );
		$base_path   = trailingslashit( rawurldecode( (string) ( $base['path'] ?? '/' ) ) );
		if ( '' === $target_path || 0 !== strpos( $target_path, $base_path ) || false !== strpos( $target_path, '../' ) || false !== strpos( $target_path, '..\\' ) ) {
			return false;
		}

		return true;
	}

	private function guard_post( $action ) {
		if ( ! Sidrena_Utils::current_user_can_manage() || ! check_admin_referer( $action ) ) {
			wp_die( esc_html__( 'Nedopušten zahtjev.', 'brendigo-sidrena-cijena' ) );
		}
	}

	private function date( $value, $fallback ) {
		return Sidrena_Utils::sanitize_date( $value, $fallback );
	}

	private function redirect( $tab, $notice ) {
		$pages = array(
			'dashboard'  => array( 'sidrena', '' ),
			'compliance' => array( 'sidrena', 'compliance' ),
			'catalog'    => array( 'sidrena-catalog', '' ),
			'files'      => array( 'sidrena-files', '' ),
			'archive'    => array( 'sidrena-files', 'archive' ),
			'locations'  => array( 'sidrena-locations', '' ),
			'settings'   => array( 'sidrena-settings', '' ),
			'tools'      => array( 'sidrena-support', 'tools' ),
			'log'        => array( 'sidrena-support', 'log' ),
			'rules'      => array( 'sidrena-support', 'rules' ),
		);
		$tab    = sanitize_key( $tab );
		$target = isset( $pages[ $tab ] ) ? $pages[ $tab ] : $pages['dashboard'];
		$args   = array(
			'page'       => $target[0],
			'sid_notice' => sanitize_key( $notice ),
		);
		if ( $target[1] ) {
			$args['sidrena_section'] = $target[1];
		}
		$url = add_query_arg( $args, admin_url( 'admin.php' ) );
		wp_safe_redirect( $url );
		exit;
	}
}
