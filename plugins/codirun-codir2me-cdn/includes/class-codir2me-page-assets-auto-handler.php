<?php
/**
 * Classe responsável pelo auto-upload de assets quando páginas são atualizadas
 *
 * @package Codirun_R2_Media_Static_CDN
 * @subpackage Auto_Upload
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe CODIR2ME_Page_Assets_Auto_Handler
 *
 * Gerencia o upload automático de assets estáticos quando páginas
 * são salvas ou atualizadas por page builders como Elementor.
 *
 * @since 1.0.0
 */
class CODIR2ME_Page_Assets_Auto_Handler {

	/**
	 * Instância única (Singleton)
	 *
	 * @since 1.0.0
	 * @var CODIR2ME_Page_Assets_Auto_Handler|null
	 */
	private static $instance = null;

	/**
	 * Se o auto-upload está ativo
	 *
	 * @since 1.0.0
	 * @var bool
	 */
	private $auto_upload_enabled = false;

	/**
	 * Lista de arquivos já enviados
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private $uploaded_files = array();

	/**
	 * Flag para evitar hooks duplicados
	 *
	 * @since 1.0.0
	 * @var bool
	 */
	private $hooks_initialized = false;

	/**
	 * Propriedade para armazenar arquivos enviados na sessão atual
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private $last_uploaded_files = array();

	/**
	 * Construtor privado (Singleton)
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		$this->codir2me_load_settings();
		$this->codir2me_init_hooks();
	}

	/**
	 * Obtém instância única
	 *
	 * @since 1.0.0
	 * @return CODIR2ME_Page_Assets_Auto_Handler Instância única da classe.
	 */
	public static function codir2me_get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Carrega configurações
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function codir2me_load_settings() {
		$this->auto_upload_enabled = get_option( 'codir2me_auto_upload_page_assets', false );

		// Só ativar se CDN de estáticos também estiver ativo.
		if ( ! get_option( 'codir2me_is_cdn_active', false ) ) {
			$this->auto_upload_enabled = false;
		}

		$this->uploaded_files = get_option( 'codir2me_uploaded_files', array() );
	}

	/**
	 * Inicializa hooks do WordPress (apenas uma vez)
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function codir2me_init_hooks() {
		if ( $this->hooks_initialized || ! $this->auto_upload_enabled ) {
			return;
		}

		// Hook principal - após salvar post/página.
		add_action( 'save_post', array( $this, 'codir2me_handle_page_save' ), 20, 2 );

		// Hook para Elementor.
		add_action( 'elementor/editor/after_save', array( $this, 'codir2me_handle_elementor_save' ), 10, 2 );

		// Hook para customizer.
		add_action( 'customize_save_after', array( $this, 'codir2me_handle_customizer_save' ) );

		$this->hooks_initialized = true;
	}

	/**
	 * Handler para save_post
	 *
	 * @since 1.0.0
	 * @param int     $post_id ID do post que foi salvo.
	 * @param WP_Post $post    Objeto do post que foi salvo.
	 * @return void
	 */
	public function codir2me_handle_page_save( $post_id, $post ) {
		// Verificar se não é uma revisão ou auto-save.
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		// Verificar permissões.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Só processar posts/páginas publicados.
		if ( ! in_array( $post->post_status, array( 'publish', 'private' ), true ) ) {
			return;
		}

		// Evitar processamento em AJAX/admin desnecessário.
		if ( wp_doing_ajax() && ! $this->codir2me_is_relevant_ajax() ) {
			return;
		}

		// Agendar para 5 segundos depois.
		wp_schedule_single_event( time() + 5, 'codir2me_process_page_assets', array( $post_id ) );
	}

	/**
	 * Verifica se é uma requisição AJAX relevante
	 *
	 * @since 1.0.0
	 * @return bool True se for uma requisição AJAX relevante, false caso contrário.
	 */
	private function codir2me_is_relevant_ajax() {
		// Verificar nonce quando processando dados POST.
		if ( ! isset( $_POST['action'] ) ) {
			return false;
		}

		// Verificar nonce dependendo da ação AJAX.
		$action = sanitize_text_field( wp_unslash( $_POST['action'] ) );

		if ( 'elementor_ajax' === $action || 'elementor_save_builder' === $action ) {
			// Para ações do Elementor, verificar nonce específico.
			if ( isset( $_POST['_nonce'] ) ) {
				$nonce = sanitize_text_field( wp_unslash( $_POST['_nonce'] ) );
				return wp_verify_nonce( $nonce, 'elementor_ajax' );
			}
		}

		$relevant_actions = array(
			'elementor_ajax',
			'elementor_save_builder',
		);

		return in_array( $action, $relevant_actions, true );
	}

	/**
	 * Handler para Elementor
	 *
	 * @since 1.0.0
	 * @param int   $post_id     ID do post que foi salvo no Elementor.
	 * @param array $editor_data Dados do editor (não utilizado na implementação atual).
	 * @return void
	 */
	public function codir2me_handle_elementor_save( $post_id, $editor_data ) {
		// Suprimir warning sobre parâmetro não utilizado.
		unset( $editor_data );

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		codir2me_cdn_log(
			sprintf( 'Elementor salvou página %d - verificação de assets agendada', $post_id ),
			'info'
		);

		// Elementor demora mais para gerar CSS.
		wp_schedule_single_event( time() + 15, 'codir2me_process_page_assets', array( $post_id ) );
	}

	/**
	 * Handler para Customizer
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function codir2me_handle_customizer_save() {
		if ( ! current_user_can( 'customize' ) ) {
			return;
		}

		codir2me_cdn_log( 'Customizer salvou - verificação de assets agendada', 'info' );
		wp_schedule_single_event( time() + 10, 'codir2me_process_general_assets' );
	}

	/**
	 * Processa assets de uma página específica
	 *
	 * @since 1.0.0
	 * @param int $post_id ID do post.
	 * @return void
	 */
	public function codir2me_process_page_assets( $post_id ) {
		codir2me_cdn_log( sprintf( 'Processando assets da página %d', $post_id ), 'info' );

		$assets = $this->codir2me_find_page_assets( $post_id );

		if ( empty( $assets ) ) {
			codir2me_cdn_log( sprintf( 'Nenhum asset novo encontrado para página %d', $post_id ), 'info' );
			return;
		}

		// Passar o post_id para limpeza específica.
		$this->codir2me_process_assets_list( $assets, $post_id );
	}

	/**
	 * Processa assets gerais
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function codir2me_process_general_assets() {
		codir2me_cdn_log( 'Processando assets gerais', 'info' );

		$assets = $this->codir2me_find_general_assets();

		if ( empty( $assets ) ) {
			codir2me_cdn_log( 'Nenhum asset novo encontrado na verificação geral', 'info' );
			return;
		}

		// Não passar post_id para assets gerais.
		$this->codir2me_process_assets_list( $assets );
	}

	/**
	 * Encontra assets de uma página
	 *
	 * @since 1.0.0
	 * @param int $post_id ID do post para buscar assets.
	 * @return array Lista de assets encontrados.
	 */
	private function codir2me_find_page_assets( $post_id ) {
		$assets      = array();
		$upload_dir  = wp_get_upload_dir();
		$upload_path = $upload_dir['basedir'];

		// Diretórios de page builders.
		$search_dirs = array(
			$upload_path . '/elementor/css',
			$upload_path . '/et-cache',
			$upload_path . '/oxygen/css',
		);

		foreach ( $search_dirs as $dir ) {
			if ( is_dir( $dir ) ) {
				$assets = array_merge( $assets, $this->codir2me_scan_directory( $dir ) );
			}
		}

		// Arquivos específicos do post.
		$post_assets = $this->codir2me_find_post_specific_assets( $post_id );
		$assets      = array_merge( $assets, $post_assets );

		return array_unique( $assets );
	}

	/**
	 * Encontra assets específicos de um post
	 *
	 * @since 1.0.0
	 * @param int $post_id ID do post para buscar assets específicos.
	 * @return array Lista de assets específicos do post.
	 */
	private function codir2me_find_post_specific_assets( $post_id ) {
		$assets      = array();
		$upload_dir  = wp_get_upload_dir();
		$upload_path = $upload_dir['basedir'];

		if ( ! is_dir( $upload_path ) ) {
			return $assets;
		}

		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $upload_path, RecursiveDirectoryIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::LEAVES_ONLY
			);

			foreach ( $iterator as $file ) {
				if ( ! $file->isFile() ) {
					continue;
				}

				$filename  = $file->getFilename();
				$file_path = wp_normalize_path( $file->getPathname() );

				// Verificar se arquivo contém ID do post.
				if ( strpos( $filename, 'post-' . $post_id . '-' ) !== false ||
					strpos( $filename, 'elementor-' . $post_id . '-' ) !== false ||
					strpos( $filename, '-' . $post_id . '.' ) !== false ) {

					$extension = strtolower( $file->getExtension() );
					if ( in_array( $extension, array( 'css', 'js' ), true ) ) {
						$assets[] = $file_path;
					}
				}
			}
		} catch ( Exception $e ) {
			codir2me_cdn_log(
				sprintf( 'Erro ao procurar assets específicos do post %d: %s', $post_id, $e->getMessage() ),
				'error'
			);
		}

		return $assets;
	}

	/**
	 * Encontra assets gerais
	 *
	 * @since 1.0.0
	 * @return array Lista de assets gerais encontrados.
	 */
	private function codir2me_find_general_assets() {
		$assets      = array();
		$upload_dir  = wp_get_upload_dir();
		$upload_path = $upload_dir['basedir'];

		// Buscar apenas em uploads para evitar sobrecarga.
		if ( is_dir( $upload_path ) ) {
			$specific_dirs = array(
				$upload_path . '/elementor',
				$upload_path . '/et-cache',
				$upload_path . '/oxygen',
				$upload_path . '/cache',
			);

			foreach ( $specific_dirs as $dir ) {
				if ( is_dir( $dir ) ) {
					$assets = array_merge( $assets, $this->codir2me_scan_directory( $dir ) );
				}
			}
		}

		return array_unique( $assets );
	}

	/**
	 * Escaneia diretório por assets novos
	 *
	 * @since 1.0.0
	 * @param string $directory Caminho do diretório para escanear.
	 * @return array Lista de novos assets encontrados.
	 */
	private function codir2me_scan_directory( $directory ) {
		$new_assets = array();
		$extensions = array( 'css', 'js' );

		if ( ! is_dir( $directory ) || ! is_readable( $directory ) ) {
			return $new_assets;
		}

		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $directory, RecursiveDirectoryIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::LEAVES_ONLY
			);

			foreach ( $iterator as $file ) {
				if ( ! $file->isFile() ) {
					continue;
				}

				$extension = strtolower( $file->getExtension() );
				if ( ! in_array( $extension, $extensions, true ) ) {
					continue;
				}

				$file_path = wp_normalize_path( $file->getPathname() );

				if ( $this->codir2me_should_skip_file( $file_path ) ) {
					continue;
				}

				$relative_path = $this->codir2me_get_relative_path( $file_path );
				if ( $relative_path && ! in_array( $relative_path, $this->uploaded_files, true ) ) {
					$new_assets[] = $file_path;
				}
			}
		} catch ( Exception $e ) {
			codir2me_cdn_log(
				sprintf( 'Erro ao escanear diretório %s: %s', $directory, $e->getMessage() ),
				'error'
			);
		}

		return $new_assets;
	}

	/**
	 * Verifica se arquivo deve ser ignorado
	 *
	 * @since 1.0.0
	 * @param string $file_path Caminho do arquivo para verificar.
	 * @return bool True se o arquivo deve ser ignorado, false caso contrário.
	 */
	private function codir2me_should_skip_file( $file_path ) {
		$skip_patterns = array(
			'/node_modules/',
			'/\.min\.',
			'/\.git/',
			'/backup/',
			'/tmp/',
		);

		foreach ( $skip_patterns as $pattern ) {
			if ( strpos( $file_path, $pattern ) !== false ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Obtém caminho relativo
	 *
	 * @since 1.0.0
	 * @param string $file_path Caminho completo do arquivo.
	 * @return string|false Caminho relativo ou false se não conseguir determinar.
	 */
	private function codir2me_get_relative_path( $file_path ) {
		$wp_content_dir = wp_normalize_path( WP_CONTENT_DIR );
		$file_path      = wp_normalize_path( $file_path );

		if ( strpos( $file_path, $wp_content_dir ) === 0 ) {
			return 'wp-content' . substr( $file_path, strlen( $wp_content_dir ) );
		}

		return false;
	}

	/**
	 * Processa lista de assets com cache busting em lote
	 *
	 * @since 1.0.0
	 * @param array $assets  Lista de assets para processar.
	 * @param int   $post_id ID do post (opcional).
	 * @return array Lista de assets processados com sucesso.
	 */
	private function codir2me_process_assets_list( $assets, $post_id = null ) {
		if ( empty( $assets ) ) {
			return array();
		}

		global $codir2me_static_media_cdn;
		if ( ! $codir2me_static_media_cdn ) {
			codir2me_cdn_log( 'Plugin principal não disponível', 'error' );
			return array();
		}

		$uploader = $codir2me_static_media_cdn->codir2me_get_uploader();
		if ( ! $uploader ) {
			codir2me_cdn_log( 'Uploader não disponível', 'error' );
			return array();
		}

		$assets_handler = $codir2me_static_media_cdn->codir2me_get_assets_handler();
		if ( ! $assets_handler ) {
			codir2me_cdn_log( 'Assets handler não disponível', 'error' );
			return array();
		}

		$sent_assets  = array();
		$failed_count = 0;

		// Armazenar arquivos enviados para cache busting em lote.
		$this->last_uploaded_files = array();

		foreach ( $assets as $file_path ) {
			try {
				$relative_path = $this->codir2me_get_relative_path( $file_path );
				if ( ! $relative_path ) {
					continue;
				}

				// Aplicar filtros existentes.
				$should_upload = apply_filters( 'codir2me_should_upload_static_file', true, $file_path, $relative_path );
				if ( ! $should_upload ) {
					continue;
				}

				$processed_path = apply_filters( 'codir2me_pre_upload_static_file', $file_path, $relative_path );

				// Fazer upload.
				$result = $uploader->codir2me_upload_file( $processed_path, $relative_path );

				if ( $result ) {
					// Adicionar à lista de uploaded files.
					$assets_handler->codir2me_add_uploaded_file( $relative_path );

					$this->uploaded_files[]      = $relative_path;
					$this->last_uploaded_files[] = $relative_path;
					$sent_assets[]               = $relative_path;

					do_action( 'codir2me_after_upload_static_file', $relative_path, $file_path, $result );

					codir2me_cdn_log(
						sprintf( 'Asset enviado: %s', basename( $file_path ) ),
						'info'
					);
				} else {
					++$failed_count;
				}
			} catch ( Exception $e ) {
				++$failed_count;
				codir2me_cdn_log(
					sprintf( 'Erro ao enviar asset %s: %s', basename( $file_path ), $e->getMessage() ),
					'error'
				);
			}
		}

		if ( ! empty( $sent_assets ) ) {
			// Atualizar lista geral.
			update_option( 'codir2me_uploaded_files', array_unique( $this->uploaded_files ) );

			// Cache busting em lote - Apenas uma vez.
			if ( method_exists( $assets_handler, 'codir2me_force_cache_busting' ) ) {
				$assets_handler->codir2me_force_cache_busting( $sent_assets );
			}

			// Limpar cache específico.
			$this->codir2me_clear_specific_cache( $post_id );
		}

		codir2me_cdn_log(
			sprintf( 'Upload concluído: %d enviados, %d falharam', count( $sent_assets ), $failed_count ),
			'info'
		);

		do_action( 'codir2me_page_assets_auto_uploaded', count( $sent_assets ), $failed_count, $assets );

		return $sent_assets;
	}

	/**
	 * Limpa cache específico para uma página/post
	 *
	 * @since 1.0.0
	 * @param int $post_id ID do post/página (opcional).
	 * @return void
	 */
	private function codir2me_clear_specific_cache( $post_id = null ) {
		$cleared_caches = array();

		// 1. Cache do WordPress específico.
		if ( function_exists( 'wp_cache_delete' ) ) {
			if ( $post_id ) {
				wp_cache_delete( $post_id, 'posts' );
				wp_cache_delete( $post_id, 'post_meta' );
			}
			// Limpar cache de opções específicas do plugin.
			wp_cache_delete( 'codir2me_uploaded_files', 'options' );
			wp_cache_delete( 'codir2me_file_upload_timestamps', 'options' );
			wp_cache_delete( 'codir2me_assets_version', 'options' );
			$cleared_caches[] = 'WordPress Object Cache (específico)';
		}

		// 2. LiteSpeed Cache específico.
		if ( class_exists( 'LiteSpeed\Purge' ) ) {
			if ( $post_id ) {
				// Limpar cache da página específica.
				\LiteSpeed\Purge::purge_post( $post_id );
				$cleared_caches[] = 'LiteSpeed Cache (post específico)';
			} else {
				// Limpar apenas cache de CSS/JS.
				\LiteSpeed\Purge::purge_cssjs();
				$cleared_caches[] = 'LiteSpeed Cache (CSS/JS)';
			}
		}

		// 3. W3 Total Cache específico.
		if ( function_exists( 'w3tc_pgcache_flush_post' ) && $post_id ) {
			w3tc_pgcache_flush_post( $post_id );
			$cleared_caches[] = 'W3 Total Cache (post específico)';
		} elseif ( function_exists( 'w3tc_flush_minify' ) ) {
			w3tc_flush_minify();
			$cleared_caches[] = 'W3 Total Cache (minify)';
		}

		// 4. WP Rocket específico.
		if ( function_exists( 'rocket_clean_post' ) && $post_id ) {
			rocket_clean_post( $post_id );
			$cleared_caches[] = 'WP Rocket (post específico)';
		} elseif ( function_exists( 'rocket_clean_minify' ) ) {
			rocket_clean_minify();
			$cleared_caches[] = 'WP Rocket (minify)';
		}

		// 5. WP Super Cache específico.
		if ( function_exists( 'wp_cache_post_change' ) && $post_id ) {
			wp_cache_post_change( $post_id );
			$cleared_caches[] = 'WP Super Cache (post específico)';
		}

		// 6. WP Fastest Cache específico.
		if ( class_exists( 'WpFastestCache' ) ) {
			$wp_fastest_cache = new WpFastestCache();
			if ( method_exists( $wp_fastest_cache, 'singleDeleteCache' ) && $post_id ) {
				$wp_fastest_cache->singleDeleteCache( false, $post_id );
				$cleared_caches[] = 'WP Fastest Cache (post específico)';
			}
		}

		// 7. Cache Enabler específico.
		if ( class_exists( 'Cache_Enabler' ) ) {
			if ( method_exists( 'Cache_Enabler', 'clear_page_cache_by_post_id' ) && $post_id ) {
				Cache_Enabler::clear_page_cache_by_post_id( $post_id );
				$cleared_caches[] = 'Cache Enabler (post específico)';
			}
		}

		// 8. Cloudflare - apenas para arquivos estáticos específicos.
		if ( function_exists( 'cloudflare_purge_cache' ) && is_array( $this->last_uploaded_files ) ) {
			foreach ( $this->last_uploaded_files as $file_path ) {
				$cdn_url = rtrim( get_option( 'codir2me_cdn_url', '' ), '/' ) . '/' . $file_path;
				cloudflare_purge_cache( array( $cdn_url ) );
			}
			$cleared_caches[] = 'Cloudflare (arquivos específicos)';
		}

		// 9. Opcache (PHP) - apenas se necessário.
		if ( function_exists( 'opcache_invalidate' ) && $post_id ) {
			$post_file = get_post_meta( $post_id, '_wp_attached_file', true );
			if ( $post_file ) {
				opcache_invalidate( $post_file );
			}
			$cleared_caches[] = 'PHP OpCache (específico)';
		}

		if ( ! empty( $cleared_caches ) ) {
			$post_id_value = $post_id ? $post_id : 0;
			codir2me_cdn_log(
				sprintf(
					'CACHE ESPECÍFICO: Limpo para post %d. Caches: %s',
					$post_id_value,
					implode( ', ', $cleared_caches )
				),
				'info'
			);
		}
	}

	/**
	 * Força verificação de assets
	 *
	 * @since 1.0.0
	 * @return bool True se a verificação foi iniciada, false caso contrário.
	 */
	public function codir2me_force_assets_check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		codir2me_cdn_log( 'Verificação manual de assets iniciada', 'info' );

		$assets = $this->codir2me_find_general_assets();
		$this->codir2me_process_assets_list( $assets );

		return true;
	}

	/**
	 * Ativa/desativa auto-upload
	 *
	 * @since 1.0.0
	 * @param bool $enabled Se o auto-upload deve ser ativado ou desativado.
	 * @return void
	 */
	public function codir2me_set_auto_upload_enabled( $enabled ) {
		$this->auto_upload_enabled = (bool) $enabled;
		update_option( 'codir2me_auto_upload_page_assets', $this->auto_upload_enabled );

		if ( $this->auto_upload_enabled && ! $this->hooks_initialized ) {
			$this->codir2me_init_hooks();
		}
	}
}

// Hooks para processamento agendado.
add_action(
	'codir2me_process_page_assets',
	function ( $post_id ) {
		$handler = CODIR2ME_Page_Assets_Auto_Handler::codir2me_get_instance();
		$handler->codir2me_process_page_assets( $post_id );
	}
);

add_action(
	'codir2me_process_general_assets',
	function () {
		$handler = CODIR2ME_Page_Assets_Auto_Handler::codir2me_get_instance();
		$handler->codir2me_process_general_assets();
	}
);
