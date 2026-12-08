<?php
defined( 'ABSPATH' ) || exit;

/**
 * Point d'entrée HTTP du plugin : ?bconnect=<action> sur la home.
 *
 * - callback : retour b.connect — code/state ou error/state.
 *
 * Les messages utilisateur transitent par un code whitelisté en query arg
 * (`bconnect_notice`) : jamais de texte libre venant de l'URL.
 */
class BConnect_Callback {

	const CART_RESTORE_TTL = 5 * MINUTE_IN_SECONDS;

	private static ?BConnect_Callback $instance = null;

	public static function instance(): BConnect_Callback {
		return self::$instance ??= new self();
	}

	public function register_hooks(): void {
		add_action( 'init', array( $this, 'route' ) );
		add_action( 'admin_post_bconnect_start', array( $this, 'handle_start' ) );
		add_action( 'admin_post_nopriv_bconnect_start', array( $this, 'handle_start' ) );

		// Restauration du panier invité (cf. handle_callback) : WC()->cart n'existe pas
		// encore sur le hook 'init' du callback, donc la restauration se fait sur la
		// requête suivante, une fois le panier WooCommerce chargé depuis la session.
		add_action( 'woocommerce_cart_loaded_from_session', array( $this, 'maybe_restore_pending_cart' ) );
	}

	/** Messages utilisateur, indexés par code whitelisté. */
	public static function notice_messages(): array {
		return array(
			'cancelled'      => __( 'Connexion b.connect annulée. Vous pouvez réessayer quand vous le souhaitez.', 'b-connect' ),
			'unavailable'    => __( 'Le service b.connect est temporairement indisponible. Merci de réessayer dans quelques instants.', 'b-connect' ),
			'auth_failed'    => __( 'La connexion via b.connect n\'a pas pu aboutir. Merci de réessayer ou d\'utiliser une connexion classique.', 'b-connect' ),
			'missing_email'  => __( 'Votre compte b.connect n\'a pas transmis d\'adresse email : la création automatique de compte n\'est pas possible. Merci de créer un compte classique puis de lier b.connect depuis votre profil.', 'b-connect' ),
			'privileged_link' => __( 'Ce compte WordPress doit d\'abord être lié à b.connect depuis une session WordPress existante. Connectez-vous avec votre méthode habituelle, puis utilisez « Lier mon compte b.connect ».', 'b-connect' ),
			'sub_conflict'   => __( 'Ce compte b.connect est déjà lié à un autre compte sur ce site. Contactez le support si besoin.', 'b-connect' ),
			'link_session'   => __( 'La liaison b.connect n\'a pas pu être finalisée : la session WordPress ne correspond plus à celle qui a demandé la liaison. Connectez-vous à votre compte puis relancez la liaison depuis votre profil ou votre espace « Mon compte ».', 'b-connect' ),
			'browser_changed' => __( 'Pour votre sécurité, la connexion b.connect doit être terminée dans le navigateur où vous l\'avez démarrée. Veuillez relancer la connexion ci-dessous depuis cet appareil.', 'b-connect' ),
			'browser_changed_link' => __( 'Pour votre sécurité, la liaison b.connect doit être finalisée dans le navigateur où vous l\'avez démarrée. Connectez-vous à votre compte dans ce navigateur, puis relancez la liaison depuis votre profil ou votre espace « Mon compte ».', 'b-connect' ),
			'insecure'       => __( 'La connexion b.connect nécessite une connexion sécurisée (HTTPS). Merci de contacter l\'administrateur du site.', 'b-connect' ),
			'linked'         => __( 'Votre compte b.connect a bien été lié.', 'b-connect' ),
			'unlinked'       => __( 'Votre compte b.connect a été dissocié. Si vous n\'avez jamais défini de mot de passe, utilisez « Mot de passe oublié » pour créer un accès classique.', 'b-connect' ),
		);
	}

	/** Démarrage du flow (clic bouton) : construit l'URL authorize et redirige. */
	public function handle_start(): void {
		// Jamais de mise en cache du démarrage : il pose le cookie de liaison (M1).
		$this->send_no_cache_headers();

		if ( ! BConnect_Settings::is_ready() ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}

		// Sans contexte sécurisé (http hors développement local), impossible de
		// poser un cookie de liaison fiable : on échoue proprement plutôt que de
		// démarrer un flux vulnérable au login CSRF (M1).
		if ( ! BConnect_OIDC_Client::binding_secure_context() ) {
			BConnect_Logger::error( 'insecure_context', 'Flux b.connect refusé : contexte non sécurisé (HTTP hors développement local), cookie de liaison impossible.' );
			$this->redirect_with_notice( wp_login_url(), 'insecure' );
		}

		$context = isset( $_GET['context'] ) ? sanitize_key( wp_unslash( $_GET['context'] ) ) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $context, array( 'login', 'register', 'checkout', 'link' ), true ) ) {
			$context = 'login';
		}

		$return_url = isset( $_GET['return'] ) ? esc_url_raw( wp_unslash( $_GET['return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$return_url = $this->validate_return_url( $return_url, $context );

		$link_user = 0;
		if ( 'link' === $context ) {
			// Appairage profil : action self-service sensible. Contrôles séparés.
			// 1) Session active : l'autorisation ici n'est pas une capability mais le
			// fait d'être connecté (on lie SON propre compte).
			if ( ! is_user_logged_in() ) {
				wp_die( esc_html__( 'Action non autorisée.', 'b-connect' ), '', 403 );
			}
			// 2) Nonce présent et valide, vérifié seul (jamais mélangé à d'autres contrôles).
			$link_nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';
			if ( ! wp_verify_nonce( $link_nonce, 'bconnect_link' ) ) {
				wp_die( esc_html__( 'Action non autorisée.', 'b-connect' ), '', 403 );
			}
			$link_user = get_current_user_id();
		}

		$client = new BConnect_OIDC_Client();
		// L'URL authorize pointe vers l'endpoint b.connect externe configuré : pas de wp_safe_redirect ici.
		wp_redirect( $client->build_authorize_url( $context, $return_url, $link_user, $this->snapshot_guest_cart( $context ) ) ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit;
	}

	/**
	 * Panier invité au départ du flow (contexte checkout uniquement) : le retour
	 * b.connect peut atterrir dans un navigateur différent (bascule vers l'app
	 * bancaire mobile), qui n'a pas la session WooCommerce d'origine. On ne
	 * capture volontairement que product_id/variation_id/variation/quantity —
	 * jamais l'objet WC_Product (non sérialisable proprement en transient).
	 */
	private function snapshot_guest_cart( string $context ): array {
		if ( 'checkout' !== $context || is_user_logged_in() || ! function_exists( 'WC' ) ) {
			return array();
		}
		// admin-post.php s'exécute dans un contexte is_admin() : WooCommerce n'y charge
		// pas WC()->cart automatiquement (réservé au frontend/ajax) — chargement forcé.
		if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		if ( ! WC()->cart ) {
			return array();
		}
		$snapshot = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$snapshot[] = array(
				'product_id'   => (int) $item['product_id'],
				'variation_id' => (int) $item['variation_id'],
				'variation'    => (array) $item['variation'],
				'quantity'     => (int) $item['quantity'],
			);
		}
		return $snapshot;
	}

	/**
	 * Restaure, au sein de la session WooCommerce courante, le panier snapshoté
	 * avant le départ vers b.connect — appelé une fois par utilisateur connecté
	 * porteur d'un panier en attente (transient posé dans handle_callback()).
	 * Best effort : un produit devenu indisponible entre-temps est simplement
	 * ignoré par WC_Cart::add_to_cart() (retour false), sans bloquer le reste.
	 */
	public function maybe_restore_pending_cart(): void {
		if ( ! is_user_logged_in() || ! WC()->cart ) {
			return;
		}
		$key      = 'bconnect_pending_cart_' . get_current_user_id();
		$snapshot = get_transient( $key );
		if ( empty( $snapshot ) || ! is_array( $snapshot ) ) {
			return;
		}
		delete_transient( $key );

		// Réconciliation idempotente : WooCommerce conserve déjà le panier dans le
		// cas même-navigateur. On ne réinjecte donc que la quantité réellement
		// manquante par produit/variation, jamais la totalité du snapshot (sinon la
		// quantité déjà présente est doublée). Les lignes du snapshot portant le même
		// product_id/variation_id sont d'abord regroupées en une quantité cible.
		$targets = array();
		foreach ( $snapshot as $line ) {
			$product_id   = (int) ( $line['product_id'] ?? 0 );
			$variation_id = (int) ( $line['variation_id'] ?? 0 );
			if ( $product_id <= 0 ) {
				continue;
			}
			$group_key = $product_id . ':' . $variation_id;
			if ( ! isset( $targets[ $group_key ] ) ) {
				$targets[ $group_key ] = array(
					'product_id'   => $product_id,
					'variation_id' => $variation_id,
					'variation'    => (array) ( $line['variation'] ?? array() ),
					'quantity'     => 0,
				);
			}
			$targets[ $group_key ]['quantity'] += max( 0, (int) ( $line['quantity'] ?? 0 ) );
		}

		$restored = 0;
		foreach ( $targets as $target ) {
			// Quantité déjà présente pour ce produit/variation, toutes lignes de
			// panier confondues (ce que WooCommerce a déjà conservé).
			$existing_qty = 0;
			foreach ( WC()->cart->get_cart() as $item ) {
				if ( (int) $item['product_id'] === $target['product_id']
					&& (int) $item['variation_id'] === $target['variation_id'] ) {
					$existing_qty += (int) $item['quantity'];
				}
			}

			$missing = $target['quantity'] - $existing_qty;
			if ( $missing <= 0 ) {
				continue;
			}

			$added = WC()->cart->add_to_cart(
				$target['product_id'],
				$missing,
				$target['variation_id'],
				$target['variation']
			);
			if ( $added ) {
				++$restored;
			}
		}
		if ( $restored > 0 ) {
			BConnect_Logger::info( 'cart_restored', 'Panier invité complété après retour b.connect (' . $restored . '/' . count( $targets ) . ' produit(s))' );
		}
	}

	public function route(): void {
		if ( ! isset( $_GET['bconnect'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$action = sanitize_key( wp_unslash( $_GET['bconnect'] ) ); // phpcs:ignore WordPress.Security.NonceVerification

		if ( 'callback' === $action ) {
			$this->handle_callback();
		}
	}

	private function handle_callback(): void {
		// Jamais de mise en cache du callback : la décision dépend du cookie de liaison (M1).
		$this->send_no_cache_headers();

		// phpcs:disable WordPress.Security.NonceVerification -- callback OIDC : la protection CSRF est le paramètre state lié au navigateur (cookie) + le nonce OIDC.
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:enable

		$client = new BConnect_OIDC_Client();
		// Lecture SANS suppression : un callback refusé (cookie absent/différent)
		// ne doit pas consommer le state (M1 / C-1). Consommation = forget_state()
		// après la première utilisation valide (même navigateur).
		$flow = $client->read_state( $state );

		if ( null === $flow ) {
			BConnect_Logger::warning( 'state_invalid', 'Callback avec state inconnu ou expiré' );
			$this->redirect_with_notice( home_url( '/' ), 'auth_failed' );
		}

		$return_url = $this->validate_return_url( (string) $flow['return_url'], (string) $flow['context'] );

		// Scénario 14 : annulation volontaire — message neutre, retour à l'origine.
		// Traité avant le contrôle du cookie (aucune session ouverte) pour conserver
		// le message « annulé ». Ne consomme pas le state (pas d'utilisation valide).
		if ( 'access_denied' === $error ) {
			BConnect_Logger::info( 'user_cancelled', 'Annulation volontaire du parcours b.connect' );
			$this->redirect_with_notice( $return_url, 'cancelled' );
		}

		// Scénario 15 : erreur technique côté b.connect.
		if ( '' !== $error || '' === $code ) {
			BConnect_Logger::error( 'provider_error', 'Callback en erreur (' . ( $error ?: 'code absent' ) . ')' );
			$this->redirect_with_notice( $return_url, 'unavailable' );
		}

		// M1 : liaison du state au navigateur initiateur. Le cookie de liaison posé
		// au départ doit être présent et correspondre (hash_equals). Un lien
		// code+state ouvert dans un autre navigateur (login CSRF) arrive sans ce
		// cookie -> refus AVANT tout échange de code, sans consommer le state
		// (le navigateur légitime, qui a le cookie, pourra encore aboutir).
		if ( ! $client->verify_binding( $flow, $state ) ) {
			BConnect_Logger::warning( 'state_browser_mismatch', 'Callback refusé : cookie de liaison absent ou différent (navigateur distinct de l\'initiateur), state conservé.' );
			$this->redirect_browser_changed( $return_url, (string) $flow['context'] );
		}

		// Première utilisation valide (bon navigateur) : on consomme le state et on
		// efface le cookie de liaison. Les éventuels échecs en aval (C2, token,
		// id_token) ne rouvrent pas le flux — l'utilisateur relance proprement.
		$client->forget_state( $state );
		$client->clear_binding_cookie( $state );

		// Liaison volontaire : finalisée uniquement pour l'utilisateur qui l'a initiée,
		// dans sa session WordPress d'origine (protection contre la liaison forcée). Contrôle
		// placé avant l'échange du code : en cas de refus, aucun appel au token endpoint
		// ni traitement de claims. Un retour dans un autre navigateur ou après expiration
		// de session est refusé : l'utilisateur se reconnecte et relance la liaison.
		if ( 'link' === $flow['context'] ) {
			$link_user = (int) $flow['link_user'];
			if ( $link_user <= 0 || ! is_user_logged_in() || get_current_user_id() !== $link_user ) {
				BConnect_Logger::warning( 'link_session_mismatch', 'Liaison refusée : session absente ou différente de l\'initiateur (user #' . $link_user . ' vs #' . get_current_user_id() . ')' );
				$this->redirect_with_notice( $return_url, 'link_session' );
			}
		}

		$claims = $this->obtain_claims( $code, (string) $flow['nonce'] );

		if ( is_wp_error( $claims ) ) {
			// Scénario 16 : tokens reçus mais invalides — rejet silencieux,
			// log précis, message générique.
			BConnect_Logger::error( $claims->get_error_code(), 'Validation échouée : ' . $claims->get_error_message() );
			$notice = in_array( $claims->get_error_code(), array( 'token_unreachable', 'token_exchange_failed' ), true ) ? 'unavailable' : 'auth_failed';
			$this->redirect_with_notice( $return_url, $notice );
		}

		$resolver = new BConnect_User_Resolver();

		// Flow d'appairage depuis un profil connecté (scénarios 10/17).
		if ( 'link' === $flow['context'] && (int) $flow['link_user'] > 0 ) {
			$result = $resolver->link_to_user( (int) $flow['link_user'], $claims );
			$notice = is_wp_error( $result ) ? ( 'sub_conflict' === $result->get_error_code() ? 'sub_conflict' : 'auth_failed' ) : 'linked';
			$this->redirect_with_notice( $return_url, $notice );
		}

		// Flow de connexion standard (scénarios 6/7/8).
		$user = $resolver->resolve( $claims );
		if ( is_wp_error( $user ) ) {
			$notice_map = array(
				'missing_email'            => 'missing_email',
				'privileged_link_required' => 'privileged_link',
			);
			$notice = $notice_map[ $user->get_error_code() ] ?? 'auth_failed';
			$this->redirect_with_notice( $return_url, $notice );
		}

		$resolver->login( $user );

		// Panier invité à restaurer (cf. snapshot_guest_cart) : posé en transient
		// user-scopé, consommé par maybe_restore_pending_cart() sur la requête
		// suivante (WC()->cart n'est pas encore chargé ici, hook 'init').
		if ( ! empty( $flow['cart_snapshot'] ) ) {
			set_transient( 'bconnect_pending_cart_' . $user->ID, $flow['cart_snapshot'], self::CART_RESTORE_TTL );
		}

		// Succès depuis /wp-login.php : éviter de renvoyer un utilisateur
		// désormais connecté sur le formulaire de connexion.
		if ( 'login' === $flow['context'] && $this->is_login_page_url( $return_url ) ) {
			$return_url = home_url( '/' );
		}

		wp_safe_redirect( $return_url );
		exit;
	}

	/** Détecte si l'URL de retour pointe vers la page de login WordPress elle-même. */
	private function is_login_page_url( string $url ): bool {
		return wp_parse_url( $url, PHP_URL_PATH ) === wp_parse_url( wp_login_url(), PHP_URL_PATH );
	}

	/** @return array|WP_Error Claims validés. */
	private function obtain_claims( string $code, string $nonce ) {
		if ( ! BConnect_Settings::is_configured() ) {
			return new WP_Error( 'not_configured', 'configuration OIDC incomplète, aucun appel externe effectué' );
		}

		$tokens = ( new BConnect_OIDC_Client() )->exchange_code( $code );
		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}

		return ( new BConnect_JWT_Validator() )->validate( (string) $tokens['id_token'], $nonce );
	}

	/**
	 * Valide l'URL de retour côté serveur (anti open redirect, scénario 19) :
	 * uniquement des URLs internes au site, sinon fallback selon contexte.
	 */
	private function validate_return_url( string $url, string $context ): string {
		$fallbacks = array(
			'checkout' => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/' ),
			'link'     => function_exists( 'wc_get_page_permalink' ) && wc_get_page_permalink( 'myaccount' ) ? wc_get_page_permalink( 'myaccount' ) : admin_url( 'profile.php' ),
			'login'    => home_url( '/' ),
			'register' => home_url( '/' ),
		);
		$fallback = $fallbacks[ $context ] ?? home_url( '/' );

		if ( '' === $url ) {
			return $fallback;
		}

		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$url_host  = wp_parse_url( $url, PHP_URL_HOST );
		if ( $url_host && strtolower( $url_host ) !== strtolower( (string) $site_host ) ) {
			return $fallback;
		}
		return $url;
	}

	private function redirect_with_notice( string $url, string $notice_code ): void {
		wp_safe_redirect( add_query_arg( 'bconnect_notice', $notice_code, $url ) );
		exit;
	}

	/**
	 * En-têtes anti-cache pour start et callback (le cookie de liaison en dépend, M1).
	 * On COMPLÈTE l'en-tête Cache-Control de WordPress via le filtre nocache_headers
	 * (ajout de no-store, absent de nocache_headers() avant WP 6.8) au lieu de le
	 * remplacer, afin de préserver private/no-cache/etc. sur toutes les versions.
	 */
	private function send_no_cache_headers(): void {
		add_filter( 'nocache_headers', array( $this, 'filter_add_no_store' ) );
		nocache_headers();
		remove_filter( 'nocache_headers', array( $this, 'filter_add_no_store' ) );
	}

	/**
	 * Ajoute no-store à l'en-tête Cache-Control sans écraser les directives existantes.
	 *
	 * @param array $headers En-têtes calculés par wp_get_nocache_headers().
	 * @return array
	 */
	public function filter_add_no_store( $headers ) {
		$headers = is_array( $headers ) ? $headers : array();
		$cc      = isset( $headers['Cache-Control'] ) ? (string) $headers['Cache-Control'] : '';
		if ( false === strpos( $cc, 'no-store' ) ) {
			$headers['Cache-Control'] = '' === $cc ? 'no-store' : $cc . ', no-store';
		}
		return $headers;
	}

	/**
	 * Refus pour navigateur différent (M1 / C-5) : retour sur l'écran de connexion
	 * WordPress, qui garantit le message ET un bouton de relance (forcé même si
	 * l'affichage automatique est désactivé, cf. BConnect_Button::login_notice()).
	 * L'intention initiale est conservée : `redirect_to` = URL de retour validée
	 * (retour au checkout notamment) et le contexte d'origine est transmis pour
	 * que le bouton de relance reparte sur le bon parcours.
	 */
	private function redirect_browser_changed( string $return_url, string $context ): void {
		// Contexte "link" (B-1) : une liaison ne doit JAMAIS être relancée par une
		// connexion b.connect (risque de compte en doublon, ou message privileged_link
		// hors sujet). On affiche un message dédié, sans bouton b.connect : l'utilisateur
		// se connecte dans ce navigateur puis relance la liaison depuis son profil.
		if ( 'link' === $context ) {
			wp_safe_redirect( add_query_arg( 'bconnect_notice', 'browser_changed_link', wp_login_url() ) );
			exit;
		}
		$context = in_array( $context, array( 'login', 'register', 'checkout' ), true ) ? $context : 'login';
		$target  = add_query_arg(
			array(
				'bconnect_notice'   => 'browser_changed',
				'bconnect_relaunch' => $context,
			),
			wp_login_url( $return_url )
		);
		wp_safe_redirect( $target );
		exit;
	}

	/** Code de notice whitelisté présent dans l'URL courante, ou chaîne vide. */
	public static function current_notice_code(): string {
		if ( ! isset( $_GET['bconnect_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return '';
		}
		$code = sanitize_key( wp_unslash( $_GET['bconnect_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		return isset( self::notice_messages()[ $code ] ) ? $code : '';
	}

	/** Message correspondant au code présent dans l'URL courante, ou chaîne vide. */
	public static function current_notice(): string {
		$code = self::current_notice_code();
		return '' === $code ? '' : ( self::notice_messages()[ $code ] ?? '' );
	}
}
