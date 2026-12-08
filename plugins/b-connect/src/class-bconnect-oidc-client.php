<?php
defined( 'ABSPATH' ) || exit;

/**
 * Client OIDC Authorization Code (sans PKCE — exigence b.connect en contexte web,
 * le PKCE casse le parcours mobile cross-navigateur).
 *
 * state et nonce sont générés à chaque départ et stockés en transient 10 min,
 * avec le contexte de redirection post-login (scénario 19).
 */
class BConnect_OIDC_Client {

	const STATE_TTL = 10 * MINUTE_IN_SECONDS;

	/**
	 * Base du nom de cookie liant le `state` OIDC au navigateur initiateur (M1).
	 * Un cookie distinct par `state` (nom = base + valeur du state) : la
	 * suppression d'un cookie n'invalide jamais un autre flux en cours. Sur un
	 * site https, le préfixe `__Host-` est ajouté (impose Secure, Path=/, pas de
	 * Domain) pour bloquer l'injection de cookie depuis un sous-domaine voisin.
	 */
	const BINDING_COOKIE_BASE = 'bconnect_bind_';

	/**
	 * Le site est-il servi en https ? On se base sur le schéma de home_url(),
	 * JAMAIS sur is_ssl() : derrière un reverse proxy / CDN (TLS terminé en
	 * amont), is_ssl() peut être faux alors que le navigateur voit bien du https.
	 */
	public static function binding_is_https(): bool {
		return 'https' === strtolower( (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) );
	}

	/**
	 * Le contexte permet-il de poser un cookie de liaison sûr ?
	 * - https : toujours (cookie Secure + préfixe __Host-).
	 * - http  : uniquement en développement local explicitement identifié
	 *           (wp_get_environment_type() = local|development). En production
	 *           sur http, on échoue proprement plutôt que de poser un cookie
	 *           non sécurisé (le flux ne démarre pas).
	 */
	public static function binding_secure_context(): bool {
		if ( self::binding_is_https() ) {
			return true;
		}
		return in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
	}

	/** Nom complet du cookie de liaison pour un state donné. */
	public static function binding_cookie_name( string $state ): string {
		$prefix = self::binding_is_https() ? '__Host-' : '';
		return $prefix . self::BINDING_COOKIE_BASE . $state;
	}

	/**
	 * Construit l'URL d'autorisation et persiste state/nonce/contexte, et pose
	 * le cookie de liaison au navigateur initiateur (empreinte SHA-256 stockée
	 * avec le state ; cf. verify_binding() au retour).
	 *
	 * @param string $context       login|register|checkout|link.
	 * @param string $return_url    URL de retour post-login (validée au retour).
	 * @param int    $link_user     ID utilisateur courant pour un flow d'appairage profil.
	 * @param array  $cart_snapshot Panier invité au départ (contexte checkout uniquement),
	 *                              pour restauration si le retour b.connect atterrit dans
	 *                              un navigateur différent (bascule app bancaire mobile).
	 */
	public function build_authorize_url( string $context, string $return_url, int $link_user = 0, array $cart_snapshot = array() ): string {
		$state   = wp_generate_password( 32, false );
		$nonce   = wp_generate_password( 32, false );
		$binding = wp_generate_password( 64, false );

		set_transient(
			'bconnect_state_' . $state,
			array(
				'nonce'         => $nonce,
				'context'       => $context,
				'return_url'    => $return_url,
				'link_user'     => $link_user,
				'cart_snapshot' => $cart_snapshot,
				// Empreinte du secret posé en cookie : le secret lui-même n'est
				// jamais stocké côté serveur ; comparaison par hash_equals au retour.
				'bind'          => hash( 'sha256', $binding ),
			),
			self::STATE_TTL
		);

		$this->set_binding_cookie( $state, $binding );

		return add_query_arg(
			array(
				'response_type' => 'code',
				'client_id'     => rawurlencode( (string) BConnect_Settings::get( 'client_id' ) ),
				'redirect_uri'  => rawurlencode( BConnect_Settings::redirect_uri() ),
				'scope'         => rawurlencode( BConnect_Settings::scope_string() ),
				'state'         => $state,
				'nonce'         => $nonce,
			),
			(string) BConnect_Settings::get( 'authorize_endpoint' )
		);
	}

	/**
	 * Lit (SANS supprimer) les données associées à un state.
	 *
	 * La suppression est volontairement dissociée de la lecture : un callback
	 * refusé parce que le cookie de liaison est absent ou différent ne doit PAS
	 * consommer le state (M1 / C-1). Le state n'est supprimé qu'à la première
	 * utilisation valide (même navigateur), via forget_state().
	 *
	 * @return array|null
	 */
	public function read_state( string $state ): ?array {
		if ( '' === $state || strlen( $state ) > 64 ) {
			return null;
		}
		$data = get_transient( 'bconnect_state_' . $state );
		return is_array( $data ) ? $data : null;
	}

	/** Consomme (supprime) un state après une utilisation valide. */
	public function forget_state( string $state ): void {
		if ( '' === $state || strlen( $state ) > 64 ) {
			return;
		}
		delete_transient( 'bconnect_state_' . $state );
	}

	/**
	 * Vérifie que le navigateur qui revient est bien celui qui a initié le flux :
	 * le cookie de liaison doit être présent et son empreinte SHA-256 doit
	 * correspondre à celle stockée avec le state (comparaison constante).
	 */
	public function verify_binding( array $flow, string $state ): bool {
		$expected = isset( $flow['bind'] ) ? (string) $flow['bind'] : '';
		if ( '' === $expected ) {
			return false;
		}
		$name = self::binding_cookie_name( $state );
		if ( ! isset( $_COOKIE[ $name ] ) || ! is_string( $_COOKIE[ $name ] ) ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Valeur strictement validée ci-dessous par preg_match (64 car. alphanumériques) ; jamais affichée ni stockée, uniquement hachée et comparée en temps constant. Une fonction de sanitisation altérerait la valeur et fausserait la comparaison hash_equals.
		$provided = wp_unslash( $_COOKIE[ $name ] );
		// Validation stricte du format exact généré par build_authorize_url()
		// (wp_generate_password( 64, false ) = 64 caractères alphanumériques) :
		// toute autre valeur (trop courte/longue, caractères spéciaux, tableau)
		// est rejetée AVANT le hachage. La valeur n'est jamais affichée ni stockée,
		// uniquement comparée en temps constant.
		if ( ! is_string( $provided ) || ! preg_match( '/^[A-Za-z0-9]{64}\z/', $provided ) ) {
			return false;
		}
		return hash_equals( $expected, hash( 'sha256', $provided ) );
	}

	/** Pose le cookie de liaison (durée alignée sur STATE_TTL). */
	private function set_binding_cookie( string $state, string $binding ): void {
		$this->send_binding_cookie( self::binding_cookie_name( $state ), $binding, time() + self::STATE_TTL );
	}

	/** Efface le cookie de liaison d'un state (après utilisation valide). */
	public function clear_binding_cookie( string $state ): void {
		$this->send_binding_cookie( self::binding_cookie_name( $state ), '', time() - YEAR_IN_SECONDS );
	}

	/**
	 * Émet l'en-tête Set-Cookie : HttpOnly, SameSite=Lax (le retour OIDC est une
	 * navigation top-level GET cross-site — Strict casserait le cas légitime,
	 * None n'apporte rien), Path=/ (départ sous /wp-admin/, retour sur la home),
	 * pas de Domain (cookie host-only, requis par __Host-). Secure dérivé du
	 * schéma de home_url() (cf. binding_is_https()).
	 */
	private function send_binding_cookie( string $name, string $value, int $expires ): void {
		if ( headers_sent() ) {
			// R-1 : sans cet en-tête, aucun cookie n'est posé/effacé et toutes les
			// connexions échoueraient en « navigateur différent » sans indice. On
			// journalise l'anomalie — jamais la valeur du cookie ni son empreinte.
			BConnect_Logger::error( 'cookie_headers_sent', 'En-têtes HTTP déjà envoyés : le cookie de liaison b.connect n\'a pu être ni posé ni effacé. Vérifier qu\'aucune sortie n\'est émise avant le flux (espaces, BOM, autre extension).' );
			return;
		}
		setcookie(
			$name,
			$value,
			array(
				'expires'  => $expires,
				'path'     => '/',
				'secure'   => self::binding_is_https(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Échange le code d'autorisation contre les tokens (serveur → serveur,
	 * client_secret jamais exposé côté navigateur).
	 *
	 * @return array|WP_Error ['access_token','id_token',...]
	 */
	public function exchange_code( string $code ) {
		$endpoint = (string) BConnect_Settings::get( 'token_endpoint' );
		if ( '' === $endpoint ) {
			return new WP_Error( 'token_not_configured', 'token endpoint non configuré' );
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode(
						BConnect_Settings::get( 'client_id' ) . ':' . BConnect_Settings::get( 'client_secret' )
					),
					'Content-Type'  => 'application/x-www-form-urlencoded',
				),
				'body'    => array(
					'grant_type'   => 'authorization_code',
					'code'         => $code,
					'redirect_uri' => BConnect_Settings::redirect_uri(),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'token_unreachable', 'échange de code impossible : ' . $response->get_error_message() );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status || ! is_array( $body ) || empty( $body['id_token'] ) ) {
			$error = is_array( $body ) && isset( $body['error'] ) ? sanitize_text_field( $body['error'] ) : 'reponse_invalide';
			return new WP_Error( 'token_exchange_failed', 'échange de code refusé (HTTP ' . (int) $status . ', ' . $error . ')' );
		}

		return $body;
	}
}
