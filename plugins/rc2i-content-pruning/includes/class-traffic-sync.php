<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Traffic Sync Class
 *
 * Gère la synchronisation des données de trafic depuis Google Search Console
 *
 * @package    Outbound_Links_Manager
 * @subpackage Outbound_Links_Manager/includes
 */

class Outbound_Links_Manager_Traffic_Sync {

	/**
	 * Synchroniser les données de trafic
	 *
	 * @return array Résultat de la synchronisation
	 */
	public function sync_traffic_data( $days = 28 ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'contpr_page_traffic';

		// Charger la classe Google API
		require_once plugin_dir_path( __FILE__ ) . 'class-google-api.php';
		$google_api = new Outbound_Links_Manager_Google_API();

		// Vérifier si l'API Google est configurée et authentifiée
		if ( $google_api->is_configured() ) {
			if ( ! $google_api->is_authenticated() ) {
				$google_api->refresh_access_token();
			}
			if ( $google_api->is_authenticated() ) {
				return $this->sync_from_google_api_direct( $google_api, $days );
			}
		}

		// Sinon, vérifier si Google Site Kit est installé et actif
		if ( $this->is_site_kit_active() ) {
			return $this->sync_from_site_kit( $days );
		}

		// Aucune source de données configurée
		return array(
			'success' => false,
			'synced_count' => 0,
			'message' => __( 'No data source available. Please configure Google API credentials in the Settings tab, or install Google Site Kit plugin.', 'rc2i-content-pruning' )
		);
	}

	/**
	 * Vérifier si Google Site Kit est installé et actif
	 *
	 * @return bool
	 */
	private function is_site_kit_active() {
		return class_exists( 'Google\Site_Kit\Context' );
	}

	/**
	 * Synchroniser depuis Google Site Kit
	 *
	 * @return array
	 */
	private function sync_from_site_kit( $days = 28 ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'contpr_page_traffic';

		$synced_count = 0;
		$error_message = '';

		try {
			// Récupérer les données depuis Site Kit via les transients/options
			// Site Kit stocke les données dans des transients et options WordPress

			// Récupérer toutes les pages/posts publiés
			$args = array(
				'post_type' => array( 'post', 'page' ),
				'post_status' => 'publish',
				'posts_per_page' => 100,
				'orderby' => 'date',
				'order' => 'DESC'
			);

			$posts = get_posts( $args );

			// Tentative de récupération des données via l'API REST de Site Kit
			// Site Kit expose des endpoints REST internes que nous pouvons essayer d'utiliser

			foreach ( $posts as $post ) {
				$url = wp_parse_url( get_permalink( $post->ID ), PHP_URL_PATH );

				// Initialiser les valeurs par défaut
				$impressions = 0;
				$clicks = 0;
				$users = 0;
				$sessions = 0;

				// Essayer de récupérer les données Search Console
				// Site Kit stocke parfois les données dans des transients
				$search_console_data = $this->get_site_kit_search_console_data( $url, $days );
				if ( $search_console_data ) {
					$impressions = isset( $search_console_data['impressions'] ) ? intval( $search_console_data['impressions'] ) : 0;
					$clicks = isset( $search_console_data['clicks'] ) ? intval( $search_console_data['clicks'] ) : 0;
				}

				// Si aucune donnée réelle n'a été récupérée, ignorer ce post
				if ( $impressions == 0 && $clicks == 0 ) {
					continue;
				}

				// Insérer ou mettre à jour
				$existing = $wpdb->get_row( $wpdb->prepare(
					"SELECT id FROM $table_name WHERE url = %s",
					$url
				) );

				if ( $existing ) {
					$wpdb->update(
						$table_name,
						array(
							'impressions' => $impressions,
							'clicks' => $clicks,
							'users' => 0,
							'sessions' => 0,
							'post_id' => $post->ID,
							'last_updated' => current_time( 'mysql' )
						),
						array( 'id' => $existing->id ),
						array( '%d', '%d', '%d', '%d', '%d', '%s' ),
						array( '%d' )
					);
				} else {
					$wpdb->insert(
						$table_name,
						array(
							'url' => $url,
							'post_id' => $post->ID,
							'impressions' => $impressions,
							'clicks' => $clicks,
							'users' => 0,
							'sessions' => 0,
							'last_updated' => current_time( 'mysql' ),
							'created_at' => current_time( 'mysql' )
						),
						array( '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s' )
					);
				}

				$synced_count++;
			}

			/* translators: %d: number of synced pages */
			$message = sprintf( __( 'Sync successful with Google Site Kit: %d pages updated with real data.', 'rc2i-content-pruning' ), $synced_count );

		} catch ( Exception $e ) {
			$error_message = __( 'Error syncing from Site Kit: ', 'rc2i-content-pruning' ) . $e->getMessage();
		}

		return array(
			'success' => $synced_count > 0,
			'synced_count' => $synced_count,
			'message' => $error_message ? $error_message : $message
		);
	}

	/**
	 * Récupérer les données Search Console pour une URL
	 *
	 * @param string $url L'URL de la page
	 * @param int    $days Nombre de jours
	 * @return array|false Les données ou false
	 */
	private function get_site_kit_search_console_data( $url, $days = 28 ) {
		// Essayer d'utiliser l'API REST de Site Kit
		if ( ! class_exists( 'Google\Site_Kit\Core\Authentication\Authentication' ) ) {
			return false;
		}

		try {
			// Préparer la requête pour Search Console
			// Site Kit expose des endpoints REST pour récupérer les données

			// Créer une requête REST interne
			$request = new WP_REST_Request( 'POST', '/google-site-kit/v1/modules/search-console/data/searchanalytics' );

			// Paramètres pour Search Console
			$end_date = gmdate( 'Y-m-d' );
			$start_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );

			$request->set_param( 'startDate', $start_date );
			$request->set_param( 'endDate', $end_date );
			$request->set_param( 'dimensions', array( 'page' ) );
			$request->set_param( 'url', home_url( $url ) );

			// Exécuter la requête
			$response = rest_do_request( $request );

			if ( $response->is_error() ) {
				return false;
			}

			$data = $response->get_data();

			// Extraire les données
			if ( isset( $data['rows'] ) && is_array( $data['rows'] ) ) {
				$total_impressions = 0;
				$total_clicks = 0;

				foreach ( $data['rows'] as $row ) {
					if ( isset( $row['keys'][0] ) && strpos( $row['keys'][0], $url ) !== false ) {
						$total_impressions += isset( $row['impressions'] ) ? intval( $row['impressions'] ) : 0;
						$total_clicks += isset( $row['clicks'] ) ? intval( $row['clicks'] ) : 0;
					}
				}

				if ( $total_impressions > 0 || $total_clicks > 0 ) {
					return array(
						'impressions' => $total_impressions,
						'clicks' => $total_clicks
					);
				}
			}

		} catch ( Exception $e ) {
			// En cas d'erreur, retourner false
			return false;
		}

		return false;
	}

	/**
	 * Synchroniser depuis l'API Google directe
	 *
	 * @param Outbound_Links_Manager_Google_API $google_api Instance de l'API Google
	 * @return array
	 */
	private function sync_from_google_api_direct( $google_api, $days = 28 ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'contpr_page_traffic';

		$synced_count = 0;
		$error_count = 0;
		$error_message = '';

		try {
			// Récupérer TOUTES les URLs depuis Search Console
			$urls_data = $google_api->get_all_urls_from_search_console( $days, 1000 );

			if ( is_wp_error( $urls_data ) ) {
				return array(
					'success' => false,
					'synced_count' => 0,
					'message' => __( 'Error retrieving data from Search Console: ', 'rc2i-content-pruning' ) . $urls_data->get_error_message()
				);
			}

			if ( empty( $urls_data ) ) {
				return array(
					'success' => false,
					'synced_count' => 0,
					'message' => __( 'No data returned by Search Console. Make sure your site has indexed pages with traffic.', 'rc2i-content-pruning' )
				);
			}

			// Remettre à zéro les données de trafic avant la sync
			// pour éviter que les anciennes URLs conservent des données obsolètes
			$wpdb->query( "UPDATE $table_name SET impressions = 0, clicks = 0, users = 0, sessions = 0" );

			// Pour chaque URL retournée par Search Console
			foreach ( $urls_data as $url_data ) {
				$url = $url_data['url'];
				$impressions = $url_data['impressions'];
				$clicks = $url_data['clicks'];

				// Essayer de trouver le post_id WordPress correspondant
				$post_id = url_to_postid( $url_data['full_url'] );
				if ( $post_id == 0 ) {
					$post_id = null; // NULL si aucun post WordPress ne correspond
				}

				// Insérer ou mettre à jour
				$existing = $wpdb->get_row( $wpdb->prepare(
					"SELECT id FROM $table_name WHERE url = %s",
					$url
				) );

				if ( $existing ) {
					$wpdb->update(
						$table_name,
						array(
							'impressions' => $impressions,
							'clicks' => $clicks,
							'users' => 0,
							'sessions' => 0,
							'post_id' => $post_id,
							'last_updated' => current_time( 'mysql' )
						),
						array( 'id' => $existing->id ),
						array( '%d', '%d', '%d', '%d', '%d', '%s' ),
						array( '%d' )
					);
				} else {
					$wpdb->insert(
						$table_name,
						array(
							'url' => $url,
							'post_id' => $post_id,
							'impressions' => $impressions,
							'clicks' => $clicks,
							'users' => 0,
							'sessions' => 0,
							'last_updated' => current_time( 'mysql' ),
							'created_at' => current_time( 'mysql' )
						),
						array( '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s' )
					);
				}

				$synced_count++;
			}

			// Add published WordPress pages/posts that are not yet in the traffic table
			// so they appear in the Content Pruning tab with 0 impressions
			$wp_posts = get_posts( array(
				'post_type'      => array( 'post', 'page' ),
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			) );

			$added_count = 0;
			foreach ( $wp_posts as $wp_post_id ) {
				$permalink = get_permalink( $wp_post_id );
				$path = wp_parse_url( $permalink, PHP_URL_PATH );
				if ( empty( $path ) ) {
					$path = '/';
				}

				$exists = $wpdb->get_var( $wpdb->prepare(
					"SELECT COUNT(*) FROM $table_name WHERE post_id = %d",
					$wp_post_id
				) );

				if ( ! $exists ) {
					$wpdb->insert(
						$table_name,
						array(
							'url'          => $path,
							'post_id'      => $wp_post_id,
							'impressions'  => 0,
							'clicks'       => 0,
							'users'        => 0,
							'sessions'     => 0,
							'last_updated' => current_time( 'mysql' ),
							'created_at'   => current_time( 'mysql' ),
						),
						array( '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s' )
					);
					$added_count++;
				}
			}

			/* translators: %d: number of synced URLs */
			$message = sprintf( __( 'Sync successful with Google API: %d URLs updated with real Search Console data.', 'rc2i-content-pruning' ), $synced_count );

			if ( $added_count > 0 ) {
				/* translators: %d: number of pages added */
				$message .= ' ' . sprintf( __( '%d page(s) without traffic added.', 'rc2i-content-pruning' ), $added_count );
			}

			if ( $error_count > 0 ) {
				/* translators: %d: number of errors */
				$message .= ' ' . sprintf( __( '(%d error(s) encountered)', 'rc2i-content-pruning' ), $error_count );
			}

		} catch ( Exception $e ) {
			$error_message = __( 'Error during sync: ', 'rc2i-content-pruning' ) . $e->getMessage();
		}

		return array(
			'success' => $synced_count > 0,
			'synced_count' => $synced_count,
			'message' => $error_message ? $error_message : $message
		);
	}

	/**
	 * Purger toutes les données de trafic
	 *
	 * @return bool
	 */
	public function purge_traffic_data() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'contpr_page_traffic';

		$result = $wpdb->query( "TRUNCATE TABLE $table_name" );

		return $result !== false;
	}
}
