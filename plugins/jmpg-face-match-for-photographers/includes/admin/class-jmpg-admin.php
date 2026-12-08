<?php
/**
 * Ficheiro: class-jmpg-admin.php
 * Gestão da Área de Administração (Fotógrafo): CPT Galeria, Metaboxes, Scripts e Endpoints AJAX.
 *
 * @package FaceMatchForPhotographers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe responsável pela administração do plugin.
 */
class JMPG_Admin {

	/**
	 * Nome/ID do plugin.
	 *
	 * @var string
	 */
	private $plugin_name;

	/**
	 * Versão atual do plugin.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Nome da opção que guarda o ID da página de visualização da galeria.
	 *
	 * @var string
	 */
	private $view_page_id_option = 'jmpg_gallery_view_page_id';

	/**
	 * Construtor da classe.
	 *
	 * @param string $plugin_name Nome do plugin.
	 * @param string $version     Versão do plugin.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;

		// Registar CPT no hook 'init'
		add_action( 'init', array( $this, 'register_gallery_cpt' ) );

		// Menu do painel de administração
		add_action( 'admin_menu', array( $this, 'add_plugin_menu' ) );

		// Metaboxes
		add_action( 'add_meta_boxes', array( $this, 'add_gallery_meta_boxes' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_expiration_meta_box' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_ai_processing_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_gallery_metadata' ) );

		// Scripts e Estilos
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );

		// Colunas Personalizadas na Listagem de Galerias
		add_filter( 'manage_jmpg_gallery_posts_columns', array( $this, 'add_gallery_columns' ) );
		add_action( 'manage_jmpg_gallery_posts_custom_column', array( $this, 'render_gallery_columns' ), 10, 2 );

		// Endpoints AJAX
		add_action( 'wp_ajax_jmpg_save_face_descriptor', array( $this, 'ajax_save_face_descriptor' ) );
		add_action( 'wp_ajax_jmpg_get_image_url', array( $this, 'ajax_get_image_url' ) );
		add_action( 'wp_ajax_jmpg_set_image_parent', array( $this, 'ajax_set_image_parent' ) );
		add_action( 'wp_ajax_jmpg_remove_image', array( $this, 'ajax_remove_image' ) );
		add_action( 'wp_ajax_jmpg_get_unprocessed_image', array( $this, 'ajax_get_unprocessed_image' ) );
		add_action( 'wp_ajax_jmpg_set_processing_status', array( $this, 'ajax_set_processing_status' ) );

		// Ajustes de Upload e Limpeza
		add_action( 'admin_init', array( $this, 'add_plupload_filter' ) );
		add_action( 'jmpg_cleanup_expired_galleries', array( $this, 'cleanup_expired_galleries' ) );
		add_action( 'wp_trash_post', array( $this, 'delete_gallery_attachments' ) );
		add_action( 'before_delete_post', array( $this, 'delete_gallery_attachments' ) );

		// Carregar extensões Premium se ativas
		if ( function_exists( 'jmpg_fs' ) && jmpg_fs()->can_use_premium_code() ) {
			if ( class_exists( 'JMPG_Admin_Premium_Only' ) ) {
				new JMPG_Admin_Premium_Only( $this );
			}
		}
	}

	/**
	 * Regista o CPT de Galeria na ativação do plugin.
	 */
	public static function register_cpt_on_activation() {
		if ( post_type_exists( 'jmpg_gallery' ) ) {
			return;
		}

		register_post_type(
			'jmpg_gallery',
			array(
				'labels'            => array(
					'name'          => __( 'Galerias', 'jmpg-face-match-for-photographers' ),
					'singular_name' => __( 'Galeria de Fotos', 'jmpg-face-match-for-photographers' ),
					'add_new_item'  => __( 'Adicionar Nova Galeria', 'jmpg-face-match-for-photographers' ),
				),
				'public'            => true,
				'show_ui'           => true,
				'show_in_menu'      => true,
				'show_in_admin_bar' => true,
				'show_in_nav_menus' => true,
				'supports'          => array( 'title', 'editor', 'thumbnail', 'revisions' ),
				'has_archive'       => false,
				'rewrite'           => array( 'slug' => 'jmpg-gallery' ),
				'menu_icon'         => 'dashicons-format-gallery',
				'capability_type'   => 'post',
			)
		);

		add_action(
			'admin_head',
			function() {
				add_theme_support( 'post-thumbnails', array( 'jmpg_gallery' ) );
				remove_meta_box( 'postimagediv', 'jmpg_gallery', 'side' );
				add_meta_box( 'postimagediv', __( 'Imagem de Capa da Galeria', 'jmpg-face-match-for-photographers' ), 'post_thumbnail_meta_box', 'jmpg_gallery', 'side', 'low' );
			}
		);
	}

	/**
	 * Regista o Custom Post Type para as Galerias.
	 */
	public function register_gallery_cpt() {
		if ( post_type_exists( 'jmpg_gallery' ) ) {
			return;
		}

		register_post_type(
			'jmpg_gallery',
			array(
				'labels'            => array(
					'name'          => __( 'Galerias', 'jmpg-face-match-for-photographers' ),
					'singular_name' => __( 'Galeria de Fotos', 'jmpg-face-match-for-photographers' ),
					'add_new_item'  => __( 'Adicionar Nova Galeria', 'jmpg-face-match-for-photographers' ),
				),
				'public'            => true,
				'show_ui'           => true,
				'show_in_menu'      => 'jmpg-face-match-for-photographers',
				'show_in_admin_bar' => true,
				'show_in_nav_menus' => true,
				'supports'          => array( 'title', 'editor', 'thumbnail', 'revisions' ),
				'has_archive'       => false,
				'rewrite'           => array( 'slug' => 'jmpg-gallery' ),
				'menu_icon'         => 'dashicons-format-gallery',
				'capability_type'   => 'post',
			)
		);

		add_theme_support( 'post-thumbnails', array( 'jmpg_gallery' ) );
	}

	/**
	 * Adiciona o menu principal de administração no WordPress.
	 */
	public function add_plugin_menu() {
		add_menu_page(
			esc_html__( 'Face Match Fotos', 'jmpg-face-match-for-photographers' ),
			esc_html__( 'Face Match', 'jmpg-face-match-for-photographers' ),
			'manage_options',
			'jmpg-face-match-for-photographers',
			'__return_empty_string',
			'dashicons-camera-alt'
		);
	}

	/**
	 * Regista a Metabox principal de gestão da galeria e a de produtos WooCommerce.
	 */
	public function add_gallery_meta_boxes() {
		add_meta_box(
			'jmpg_gallery_meta_box',
			__( 'Gestão da Galeria e Imagens', 'jmpg-face-match-for-photographers' ),
			array( $this, 'render_gallery_meta_box' ),
			'jmpg_gallery',
			'normal',
			'high'
		);

		add_meta_box(
			'jmpg_woocommerce_products_meta_box',
			__( 'Produtos WooCommerce Associados', 'jmpg-face-match-for-photographers' ),
			array( $this, 'render_woocommerce_products_meta_box' ),
			'jmpg_gallery',
			'side',
			'default'
		);
	}

	/**
	 * Regista a Metabox para definição da data de expiração da galeria.
	 */
	public function add_expiration_meta_box() {
		add_meta_box(
			'jmpg_expiration_box',
			__( 'Data de Expiração da Galeria', 'jmpg-face-match-for-photographers' ),
			array( $this, 'render_expiration_meta_box' ),
			'jmpg_gallery',
			'side',
			'default'
		);
	}

	/**
	 * Regista a Metabox de Controlo do Processamento de Inteligência Artificial.
	 */
	public function add_ai_processing_meta_box() {
		$post_id = get_the_ID();
		if ( $post_id && get_post_meta( $post_id, '_jmpg_uses_rekognition', true ) === '1' ) {
			return;
		}

		add_meta_box(
			'jmpg_ai_processing_box',
			__( 'Controlo e Status do Processamento FaceAPI', 'jmpg-face-match-for-photographers' ),
			array( $this, 'render_ai_processing_meta_box' ),
			'jmpg_gallery',
			'side',
			'high'
		);
	}

	/**
	 * Renderiza a Metabox Principal de Gestão de Fotos e Links de Partilha.
	 *
	 * @param WP_Post $post Objeto do Post atual.
	 */
	public function render_gallery_meta_box( $post ) {
		wp_nonce_field( 'jmpg_gallery_nonce', 'jmpg_gallery_nonce_field' );
		$is_jmpgpromaxplus_gallery = get_post_meta( $post->ID, '_jmpg_uses_rekognition', true ) === '1';

		$gallery_id   = esc_attr( $post->ID );
		$view_page_id = get_option( $this->view_page_id_option, 0 );
		$gallery_url  = '';

		if ( 'auto-draft' !== $post->post_status ) {
			if ( ! empty( $view_page_id ) && 'publish' === get_post_status( $view_page_id ) ) {
				$base_permalink = get_permalink( $view_page_id );
				if ( $base_permalink ) {
					if ( get_option( 'permalink_structure' ) ) {
						$gallery_url = rtrim( $base_permalink, '/' ) . '/galeria/' . $gallery_id;
					} else {
						$gallery_url = add_query_arg( 'galeria', $gallery_id, $base_permalink );
					}
				}
			}
		}

		$gallery_url = esc_url( $gallery_url );

		$images = get_posts( array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_parent'    => $post->ID,
			'post_mime_type' => 'image',
			'orderby'        => 'menu_order ID',
			'order'          => 'ASC',
			'posts_per_page' => -1,
		) );
		?>
		<div id="jmpg-gallery-manager">
			<input type="hidden" id="jmpg_current_gallery_id" value="<?php echo esc_attr( $gallery_id ); ?>" />
			<div class="share-box">
				<h3><?php esc_html_e( '1. Link de Partilha e Shortcode', 'jmpg-face-match-for-photographers' ); ?></h3> 
				<p><strong><?php esc_html_e( 'Shortcode para a Galeria:', 'jmpg-face-match-for-photographers' ); ?></strong> 
				   <input type="text" value='[face_match_gallery id="<?php echo esc_attr( $gallery_id ); ?>"]' readonly class="large-text code" onclick="this.select();" /></p>
				<p><strong><?php esc_html_e( 'URL Dedicado (Partilha Rápida):', 'jmpg-face-match-for-photographers' ); ?></strong> 
				   <input type="text" value="<?php echo esc_url( $gallery_url ); ?>" readonly class="large-text code" onclick="this.select();" /><br/>
				   <small><?php esc_html_e( 'Nota: O link acima é o URL público. Crie uma página com o shortcode e promova este link.', 'jmpg-face-match-for-photographers' ); ?></small></p>
				<p><strong><?php esc_html_e( 'Código QR:', 'jmpg-face-match-for-photographers' ); ?></strong> 
				   <div id="jmpg-qr-code-placeholder" style="width:150px; height:150px; border:1px solid #ddd; background:#f9f9f9; text-align:center; display:block;"><?php esc_html_e( 'Clique em "Gerar" para visualizar.', 'jmpg-face-match-for-photographers' ); ?></div><br>
				   <button type="button" id="jmpg-generate-qr-button" class="button button-secondary button-small"><?php esc_html_e( 'Gerar / Mostrar QR Code', 'jmpg-face-match-for-photographers' ); ?></button></p>
			</div><hr/> 

			<?php if ( ! $is_jmpgpromaxplus_gallery ) : ?>
			<div class="upload-box">
				<h3><?php esc_html_e( '2. Adicionar Imagens (Alojamento Local)', 'jmpg-face-match-for-photographers' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Use o gestor de multimédia do WordPress para carregar novas imagens ou selecionar existentes para esta galeria.', 'jmpg-face-match-for-photographers' ); ?></p>
				<button type="button" id="jmpg-image-upload-button" class="button button-secondary"><?php esc_html_e( 'Adicionar / Vincular Imagens', 'jmpg-face-match-for-photographers' ); ?></button>
				<div id="jmpg-admin-message" style="margin-top: 10px; font-weight: bold;"></div>
			</div><hr/>
			<?php endif; ?>

			<div id="jmpg-uploaded-images-container">
				<h3>
					<?php esc_html_e( '3. Imagens da Galeria e Status IA', 'jmpg-face-match-for-photographers' ); ?>
					(<?php printf(
						/* translators: %d: Total number of gallery images. */
						esc_html__( 'Total: %d', 'jmpg-face-match-for-photographers' ),
						count( $images )
					); ?>)
				</h3>
				<ul style="display:flex; flex-wrap:wrap; list-style:none; padding:10px; margin:0; max-height: 600px; overflow-y: auto; border: 1px solid #ddd; background: #f9f9f9;">
					<?php if ( empty( $images ) ) : ?>
						<p><?php esc_html_e( 'Ainda não foram carregadas imagens para esta galeria.', 'jmpg-face-match-for-photographers' ); ?></p>
					<?php else : ?>
						<?php
						foreach ( $images as $image ) :
							$status_text = '';
							$status_bg   = '';
							if ( ! $is_jmpgpromaxplus_gallery ) {
								if ( get_post_meta( $image->ID, '_jmpg_face_descriptor', true ) ) {
									$status_text = 'IA PRONTA';
									$status_bg   = '#28a745';
								} elseif ( get_post_meta( $image->ID, '_jmpg_no_face_detected', true ) ) {
									$status_text = 'SEM ROSTO';
									$status_bg   = '#ffc107';
								} else {
									$status_text = 'PENDENTE';
									$status_bg   = '#ffc107';
								}
							}

							$thumbnail_url = wp_get_attachment_image_url( $image->ID, 'thumbnail' );
							?>
							<li id="jmpg-image-<?php echo esc_attr( $image->ID ); ?>" style="width:100px; height:120px; margin:5px; border:1px solid #ddd; text-align:center; font-size:10px; position:relative; overflow:hidden;">
								<img src="<?php echo esc_url( $thumbnail_url ?: '' ); ?>" style="width:100px; height:100px; object-fit:cover;" alt="<?php esc_attr_e( 'Thumbnail', 'jmpg-face-match-for-photographers' ); ?>">
								<?php if ( ! $is_jmpgpromaxplus_gallery ) : ?>
								<div class="status-box" style="position:absolute; bottom:0; left:0; width:100%; background:<?php echo esc_attr( $status_bg ); ?>; color:white; padding:2px 0;"><?php echo esc_html( $status_text ); ?></div>
								<?php endif; ?>
								<button type="button" class="jmpg-remove-image-btn" data-image-id="<?php echo esc_attr( $image->ID ); ?>" style="position:absolute; top:0; right:0; background:rgba(255,0,0,0.7); color:white; border:none; cursor:pointer;">&times;</button>
							</li>
						<?php endforeach; ?>
					<?php endif; ?>
				</ul>
			</div><hr/>

			<div class="options-box">
				<h3><?php esc_html_e( '5. Opções Adicionais', 'jmpg-face-match-for-photographers' ); ?></h3>
				<p>
					<label><input type="checkbox" name="_jmpg_allow_free_downloads" value="1" <?php checked( get_post_meta( $post->ID, '_jmpg_allow_free_downloads', true ), '1' ); ?> /> <?php esc_html_e( 'Permitir Download Gratuito das fotos encontradas nesta galeria.', 'jmpg-face-match-for-photographers' ); ?></label>
				</p>
			</div>
		</div> 
		<?php
	}

	/**
	 * Renderiza a Metabox de Seleção de Produtos WooCommerce Associados.
	 *
	 * @param WP_Post $post Objeto do Post atual.
	 */
	public function render_woocommerce_products_meta_box( $post ) {
		$associated_product_ids = get_post_meta( $post->ID, '_jmpg_associated_product_ids', true ) ?: array();
		?>
		<div class="products-box">
			<p class="description"><?php esc_html_e( 'Selecione os produtos que os utilizadores podem comprar. Esta lista exibe os 50 produtos mais recentes.', 'jmpg-face-match-for-photographers' ); ?></p>
			<div id="jmpg-product-selector-list">
				<?php
				$products_to_display = get_posts( array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => 50,
					'orderby'        => 'title',
					'order'          => 'ASC',
				) );

				if ( ! empty( $products_to_display ) ) {
					echo '<ul style="max-height:200px; overflow-y:auto; border:1px solid #ddd; padding:10px; background:#f9f9f9; list-style:none; margin:0;">';
					foreach ( $products_to_display as $p_post ) {
						$p_name = function_exists( 'wc_get_product' ) && ( $p_obj = wc_get_product( $p_post->ID ) ) ? $p_obj->get_name() : $p_post->post_title;
						printf(
							'<li><label><input type="checkbox" name="jmpg_associated_product_ids[]" value="%1$d" %2$s /> %3$s <small>(ID: %1$d)</small></label></li>',
							absint( $p_post->ID ),
							checked( in_array( $p_post->ID, $associated_product_ids, true ), true, false ),
							esc_html( $p_name )
						);
					}
					echo '</ul>';
				} else {
					echo '<p>' . esc_html__( 'Não foram encontrados produtos WooCommerce publicados.', 'jmpg-face-match-for-photographers' ) . '</p>';
				}
				?>
			</div>
			<p style="margin-top: 10px;">
				<label>
					<input type="checkbox" name="jmpg_use_global_products" value="1" <?php checked( get_post_meta( $post->ID, '_jmpg_use_global_products', true ), '1' ); ?> /> 
					<?php esc_html_e( 'Usar também os Produtos Globais Predefinidos.', 'jmpg-face-match-for-photographers' ); ?>
				</label>
			</p>
		</div>
		<?php
	}

	/**
	 * Renderiza a Metabox da Data de Expiração da Galeria e Limites do Plano.
	 *
	 * @param WP_Post $post Objeto do Post atual.
	 */
	public function render_expiration_meta_box( $post ) {
		wp_nonce_field( 'jmpg_save_expiration_metadata', 'jmpg_expiration_nonce' );
		$limit         = function_exists( 'jmpg_get_image_limit' ) ? jmpg_get_image_limit() : 100;
		$current_count = $this->get_gallery_image_count( $post->ID );
		$limit_display = ( $limit >= 10000 ) ? __( 'ILIMITADO', 'jmpg-face-match-for-photographers' ) : $limit;
		$color         = ( $limit > 0 && $current_count >= $limit ) ? 'red' : 'green';
		?>
		<h4><?php esc_html_e( 'Controlo de Limite de Imagens', 'jmpg-face-match-for-photographers' ); ?></h4> 
		<p><strong><?php esc_html_e( 'Limite do Plano:', 'jmpg-face-match-for-photographers' ); ?></strong> <span style="font-weight:bold; color:<?php echo esc_attr( $color ); ?>;"><?php echo esc_html( $current_count ) . ' / ' . esc_html( $limit_display ); ?></span></p>
		<?php
		if ( function_exists( 'jmpg_fs' ) && $limit > 0 && $limit < 10000 ) {
			$upgrade_url = jmpg_fs()->get_upgrade_url();
			if ( $current_count >= $limit ) {
				printf(
					'<p style="font-weight:bold; color:red;">%s <a href="%s" target="_blank" style="text-decoration:underline; color:inherit;">%s</a></p>',
					esc_html__( 'Limite Atingido! Não é possível carregar mais imagens.', 'jmpg-face-match-for-photographers' ),
					esc_url( $upgrade_url ),
					esc_html__( 'Faça Upgrade do Plano', 'jmpg-face-match-for-photographers' )
				);
			} else {
				if ( $current_count > $limit * 0.8 ) {
					printf(
						'<p style="font-weight:bold; color:#d47700;">%s <a href="%s" target="_blank" style="text-decoration:underline; color:inherit;">%s</a></p>',
						esc_html__( 'Aviso: Está a atingir o limite de imagens.', 'jmpg-face-match-for-photographers' ),
						esc_url( $upgrade_url ),
						esc_html__( 'Faça Upgrade', 'jmpg-face-match-for-photographers' )
					);
				}
				printf(
					'<p><a href="%s" target="_blank" class="button button-primary button-small">%s</a></p>',
					esc_url( $upgrade_url ),
					esc_html__( 'Fazer Upgrade para Ilimitado', 'jmpg-face-match-for-photographers' )
				);
			}
		}
		?>
		<hr/> 
		<h4><?php esc_html_e( 'Definir Validade da Galeria', 'jmpg-face-match-for-photographers' ); ?></h4> 
		<p><label for="jmpg_expiration_date"><?php esc_html_e( 'Data de Expiração:', 'jmpg-face-match-for-photographers' ); ?></label> 
		   <input type="date" id="jmpg_expiration_date" name="jmpg_expiration_date" value="<?php echo esc_attr( get_post_meta( $post->ID, '_jmpg_expiration_date', true ) ); ?>" style="width:100%;" /></p>
		<p class="description"><?php esc_html_e( 'Se definida, a galeria será marcada como expirada após esta data.', 'jmpg-face-match-for-photographers' ); ?></p>
		<?php
	}

	/**
	 * Renderiza a Metabox de Processamento de Reconhecimento Facial (FaceAPI).
	 *
	 * @param WP_Post $post Objeto do Post atual.
	 */
	public function render_ai_processing_meta_box( $post ) {
		$status = get_post_meta( $post->ID, '_jmpg_processing_status', true ) ?: 'idle';
		?>
		<div id="jmpg-ai-processing-container">
			<h4><?php esc_html_e( 'Controlo de Processamento FaceAPI', 'jmpg-face-match-for-photographers' ); ?></h4>
			<p><strong>Estado:</strong> <span id="jmpg-processing-status-label" style="text-transform:uppercase;"><?php echo esc_html( $status ); ?></span><span id="jmpg-loading-spinner" style="display:none; margin-left:10px;" class="spinner"></span></p>
			<p><strong>Processadas:</strong> <span id="jmpg-processed-count"><?php echo esc_html( $this->get_processed_images_count( $post->ID ) ); ?></span></p>
			<button type="button" id="jmpg-start-ai-processing" class="button button-primary" data-gallery-id="<?php echo esc_attr( $post->ID ); ?>" <?php disabled( $status, 'processing' ); ?>><?php echo esc_html( ( 'processing' === $status ) ? __( 'A Processar...', 'jmpg-face-match-for-photographers' ) : __( 'Iniciar Processamento de Faces', 'jmpg-face-match-for-photographers' ) ); ?></button>
			<hr/>
			<h4><?php esc_html_e( 'Log de Processamento', 'jmpg-face-match-for-photographers' ); ?></h4>
			<div id="jmpg-process-log" style="height:150px; overflow-y:scroll; background:#f9f9f9; border:1px solid #ddd; padding:5px; font-size:11px;"><div><?php esc_html_e( 'A aguardar modelos...', 'jmpg-face-match-for-photographers' ); ?></div></div>
		</div>
		<?php
	}

	/**
	 * Guarda os metadados da galeria quando o post é guardado ou atualizado.
	 *
	 * @param int $post_id ID do post a guardar.
	 */
	public function save_gallery_metadata( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( get_post_type( $post_id ) !== 'jmpg_gallery' ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Gravar Expiração
		if ( isset( $_POST['jmpg_expiration_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['jmpg_expiration_nonce'] ) ), 'jmpg_save_expiration_metadata' ) ) {
			if ( isset( $_POST['jmpg_expiration_date'] ) ) {
				update_post_meta( $post_id, '_jmpg_expiration_date', sanitize_text_field( wp_unslash( $_POST['jmpg_expiration_date'] ) ) );
			}
		}

		// Gravar Opções Principais da Galeria
		if ( isset( $_POST['jmpg_gallery_nonce_field'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['jmpg_gallery_nonce_field'] ) ), 'jmpg_gallery_nonce' ) ) {
			if ( isset( $_POST['jmpg_processing_status'] ) ) {
				update_post_meta( $post_id, '_jmpg_processing_status', sanitize_key( wp_unslash( $_POST['jmpg_processing_status'] ) ) );
			}

			$uses_rekognition = isset( $_POST['_jmpg_uses_rekognition'] ) ? '1' : '0';
			update_post_meta( $post_id, '_jmpg_uses_rekognition', $uses_rekognition );

			$product_ids = isset( $_POST['jmpg_associated_product_ids'] ) && is_array( $_POST['jmpg_associated_product_ids'] )
				? array_map( 'absint', $_POST['jmpg_associated_product_ids'] )
				: array();
			update_post_meta( $post_id, '_jmpg_associated_product_ids', $product_ids );

			$use_global = isset( $_POST['jmpg_use_global_products'] ) ? '1' : '0';
			update_post_meta( $post_id, '_jmpg_use_global_products', $use_global );

			$allow_downloads = isset( $_POST['_jmpg_allow_free_downloads'] ) ? '1' : '0';
			update_post_meta( $post_id, '_jmpg_allow_free_downloads', $allow_downloads );
		}
	}

	/**
	 * Carrega os scripts de administração.
	 *
	 * @param string $hook Nome da página atual no painel.
	 */
	public function enqueue_scripts( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$is_gallery_page = ( 'jmpg_gallery' === $screen->post_type );
		$is_usage_page   = ( 'jmpg-face-match-for-photographers_page_jmpg-usage-and-subscription' === $hook );
		$is_leads_page   = ( 'jmpg-face-match-for-photographers_page_jmpg-leads-history' === $hook );

		if ( ! $is_gallery_page && ! $is_usage_page && ! $is_leads_page ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_script( 'jmpg-qrcode-lib', JMPG_PLUGIN_URL . 'assets/js/qrcode.min.js', array(), '1.0.0', true );
		wp_enqueue_script( 'jmpg-faceapi-js', JMPG_PLUGIN_URL . 'assets/js/faceapi.js', array(), '0.22.2', true );
		$admin_script_path = JMPG_PLUGIN_DIR . 'assets/js/jmpg-admin.js';
		$admin_script_version = file_exists( $admin_script_path ) ? (string) filemtime( $admin_script_path ) : $this->version;
		wp_enqueue_script( $this->plugin_name . '-admin', JMPG_PLUGIN_URL . 'assets/js/jmpg-admin.js', array( 'jquery', 'jmpg-qrcode-lib', 'media-upload', 'thickbox', 'jmpg-faceapi-js' ), $admin_script_version, true );

		global $post;
		$view_page_id = get_option( $this->view_page_id_option, 0 );
		$gallery_url  = '';

		if ( $post && isset( $post->ID ) ) {
			$base_permalink = ( $view_page_id > 0 ) ? get_permalink( $view_page_id ) : false;
			if ( $base_permalink ) {
				$gallery_url = add_query_arg( 'galeria', $post->ID, $base_permalink );
			}
		}

		$ajax_url = is_ssl() ? str_replace( 'http:', 'https:', admin_url( 'admin-ajax.php' ) ) : admin_url( 'admin-ajax.php' );

		wp_localize_script(
			$this->plugin_name . '-admin',
			'jmpg_admin_vars',
			array(
				'ajax_url'        => $ajax_url,
				'nonce'           => wp_create_nonce( 'jmpg_admin_nonce' ),
				'face_api_models' => JMPG_PLUGIN_URL . 'assets/js/models/',
				'gallery_url'     => esc_url( $gallery_url ),
				'license_key'     => ( function_exists( 'jmpg_fs' ) && is_object( jmpg_fs()->_get_license() ) && ! empty( jmpg_fs()->_get_license()->secret_key ) ) ? jmpg_fs()->_get_license()->secret_key : '',
				'ai_model'        => get_option( 'jmpg_ai_detection_model', 'tiny' ),
			)
		);
	}

	/**
	 * Carrega as folhas de estilo de administração.
	 *
	 * @param string $hook Nome da página atual no painel.
	 */
	public function enqueue_styles( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$is_gallery_page = ( 'jmpg_gallery' === $screen->post_type );
		$is_usage_page   = ( 'jmpg-face-match-for-photographers_page_jmpg-usage-and-subscription' === $hook );
		$is_leads_page   = ( 'jmpg-face-match-for-photographers_page_jmpg-leads-history' === $hook );

		if ( ! $is_gallery_page && ! $is_usage_page && ! $is_leads_page ) {
			return;
		}

		wp_enqueue_style( 'thickbox' );
		wp_enqueue_style( $this->plugin_name . '-admin-styles', JMPG_PLUGIN_URL . 'assets/css/jmpg-admin.css', array(), $this->version, 'all' );
	}

	/**
	 * Adiciona o filtro para ajustar parâmetros do Plupload.
	 */
	public function add_plupload_filter() {
		global $post;
		if ( isset( $post->post_type ) && 'jmpg_gallery' === $post->post_type ) {
			add_filter( 'plupload_default_settings', array( $this, 'adjust_plupload_settings' ) );
		}
	}

	/**
	 * Ajusta as configurações do Plupload para permitir ficheiros maiores.
	 *
	 * @param array $settings Definições do Plupload.
	 * @return array Definições modificadas.
	 */
	public function adjust_plupload_settings( $settings ) {
		$settings['chunk_size'] = 0;
		$settings['max_file_size'] = $settings['filters']['max_file_size'] = '1024mb';
		return $settings;
	}

	/**
	 * Adiciona colunas personalizadas na tabela de galerias.
	 *
	 * @param array $columns Colunas existentes.
	 * @return array Colunas modificadas.
	 */
	public function add_gallery_columns( $columns ) {
		return array(
			'cb'               => $columns['cb'],
			'title'            => $columns['title'],
			'jmpg_total_images' => __( 'Processamento (P/T)', 'jmpg-face-match-for-photographers' ),
			'jmpg_expiration'   => __( 'Expiração', 'jmpg-face-match-for-photographers' ),
			'jmpg_shortcode'    => __( 'Shortcode', 'jmpg-face-match-for-photographers' ),
			'date'             => $columns['date'],
		);
	}

	/**
	 * Renderiza o conteúdo das colunas personalizadas.
	 *
	 * @param string $column  Nome da coluna.
	 * @param int    $post_id ID do post da galeria.
	 */
	public function render_gallery_columns( $column, $post_id ) {
		if ( 'jmpg_total_images' === $column ) {
			$processed_count = $this->get_processed_images_count( $post_id );
			$total_count     = $this->get_gallery_image_count( $post_id );
			echo esc_html( "{$processed_count} / {$total_count}" );
		} elseif ( 'jmpg_expiration' === $column ) {
			$date = get_post_meta( $post_id, '_jmpg_expiration_date', true );
			if ( $date ) {
				try {
					$exp_date = new DateTime( $date );
					if ( $exp_date < new DateTime() ) {
						echo '<strong style="color:red;">' . esc_html__( 'EXPIRADA', 'jmpg-face-match-for-photographers' ) . '</strong>';
					} else {
						echo esc_html( date_i18n( get_option( 'date_format' ), $exp_date->getTimestamp() ) );
					}
				} catch ( Exception $e ) {
					echo esc_html__( 'Data Inválida', 'jmpg-face-match-for-photographers' );
				}
			} else {
				echo esc_html__( 'Permanente', 'jmpg-face-match-for-photographers' );
			}
		} elseif ( 'jmpg_shortcode' === $column ) {
			echo '<input type="text" value="[face_match_gallery id=&quot;' . esc_attr( $post_id ) . '&quot;]" readonly class="regular-text code" onclick="this.select();" />';
		}
	}

	/**
	 * Obtém o número total de imagens numa galeria (utiliza transients como cache).
	 *
	 * @param int $gallery_id ID da Galeria.
	 * @return int Contagem de imagens.
	 */
	public function get_gallery_image_count( $gallery_id ) {
		$cache_key = 'jmpg_total_img_count_' . $gallery_id;
		$count     = get_transient( $cache_key );

		if ( false === $count ) {
			$count = count( get_posts( array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_parent'    => $gallery_id,
				'post_mime_type' => 'image',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'cache_results'  => false,
			) ) );
			set_transient( $cache_key, $count, HOUR_IN_SECONDS );
		}
		return (int) $count;
	}

	/**
	 * Obtém o número de imagens com processamento concluído (utiliza transients como cache).
	 *
	 * @param int $gallery_id ID da Galeria.
	 * @return int Número de imagens processadas.
	 */
	public function get_processed_images_count( $gallery_id ) {
		$cache_key = 'jmpg_processed_img_count_' . $gallery_id;
		$count     = get_transient( $cache_key );

		if ( false === $count ) {
			global $wpdb;
			// Cached by the transient above because this count is used repeatedly in admin views.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$count = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID)
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
				 WHERE p.post_type = 'attachment'
				   AND p.post_status = 'inherit'
				   AND p.post_parent = %d
				   AND (pm.meta_key = '_jmpg_face_descriptor' OR pm.meta_key = '_jmpg_no_face_detected')",
				$gallery_id
			) );
			set_transient( $cache_key, $count, HOUR_IN_SECONDS );
		}
		return (int) $count;
	}

	/**
	 * Elimina permanentemente os anexos de imagem quando uma galeria é apagada.
	 *
	 * @param int $post_id ID da galeria eliminada.
	 */
	public function delete_gallery_attachments( $post_id ) {
		if ( get_post_type( $post_id ) !== 'jmpg_gallery' ) {
			return;
		}

		$attachments = get_posts( array(
			'post_type'      => 'attachment',
			'posts_per_page' => -1,
			'post_status'    => 'any',
			'post_parent'    => $post_id,
			'fields'         => 'ids',
		) );

		if ( ! empty( $attachments ) ) {
			foreach ( $attachments as $attachment_id ) {
				wp_delete_attachment( $attachment_id, true );
			}
		}
	}

	/**
	 * Tarefa Agendada (Cron): Remove galerias expiradas de acordo com as configurações ativas.
	 */
	public function cleanup_expired_galleries() {
		if ( get_option( 'jmpg_auto_delete_expired', '0' ) !== '1' ) {
			return;
		}
		$delay = get_option( 'jmpg_auto_delete_delay', '1week' );

		// This bounded cron query checks only published galleries with an expiration date.
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$galleries = get_posts( array(
			'post_type'      => 'jmpg_gallery',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'     => '_jmpg_expiration_date',
					'compare' => 'EXISTS',
				),
			),
		) );

		if ( empty( $galleries ) ) {
			return;
		}

		$now = new DateTime();

		foreach ( $galleries as $gallery ) {
			$date_str = get_post_meta( $gallery->ID, '_jmpg_expiration_date', true );
			if ( empty( $date_str ) ) {
				continue;
			}
			try {
				$exp = new DateTime( $date_str );
				$exp->setTime( 23, 59, 59 );
				if ( '1day' === $delay ) {
					$exp->modify( '+1 day' );
				} elseif ( '1week' === $delay ) {
					$exp->modify( '+1 week' );
				} elseif ( '1month' === $delay ) {
					$exp->modify( '+1 month' );
				} elseif ( '1year' === $delay ) {
					$exp->modify( '+1 year' );
				}

				if ( $exp <= $now ) {
					wp_delete_post( $gallery->ID, true );
				}
			} catch ( Exception $e ) {
				continue;
			}
		}
	}

	/**
	 * AJAX: Obtém o URL completo de uma imagem da biblioteca.
	 */
	public function ajax_get_image_url() {
		if ( ! current_user_can( 'edit_posts' ) || ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'jmpg_admin_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Segurança Inválida.', 'jmpg-face-match-for-photographers' ) ) );
		}

		$img_id = isset( $_POST['image_id'] ) ? absint( $_POST['image_id'] ) : 0;
		if ( ! $img_id ) {
			wp_send_json_error( array( 'message' => __( 'ID em falta.', 'jmpg-face-match-for-photographers' ) ) );
		}

		$image_url = wp_get_attachment_image_url( $img_id, 'full' );

		if ( $image_url ) {
			wp_send_json_success( array( 'url' => esc_url( $image_url ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Imagem não encontrada.', 'jmpg-face-match-for-photographers' ) ) );
		}
	}

	/**
	 * AJAX: Retorna a próxima imagem pendente de processamento na galeria.
	 */
	public function ajax_get_unprocessed_image() {
		if ( ! current_user_can( 'edit_posts' ) || ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'jmpg_admin_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Segurança Inválida.', 'jmpg-face-match-for-photographers' ) ) );
		}
		$g_id = isset( $_POST['gallery_id'] ) ? absint( $_POST['gallery_id'] ) : 0;
		if ( ! $g_id ) {
			wp_send_json_error( array( 'message' => __( 'ID em falta.', 'jmpg-face-match-for-photographers' ) ) );
		}

		global $wpdb;
		// This indexed ID lookup selects one pending attachment for the processing queue.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$unprocessed_id = $wpdb->get_var( $wpdb->prepare(
			"SELECT p.ID
			 FROM {$wpdb->posts} p
			 LEFT JOIN {$wpdb->postmeta} pm1 ON p.ID = pm1.post_id AND pm1.meta_key = '_jmpg_face_descriptor'
			 LEFT JOIN {$wpdb->postmeta} pm2 ON p.ID = pm2.post_id AND pm2.meta_key = '_jmpg_no_face_detected'
			 WHERE p.post_type = 'attachment'
			   AND p.post_status = 'inherit'
			   AND p.post_parent = %d
			   AND pm1.meta_id IS NULL
			   AND pm2.meta_id IS NULL
			 ORDER BY p.ID ASC
			 LIMIT 1",
			$g_id
		) );

		$total     = $this->get_gallery_image_count( $g_id );
		$processed = $this->get_processed_images_count( $g_id );

		if ( empty( $unprocessed_id ) ) {
			wp_send_json_success( array(
				'image_id'     => 0,
				'message'      => __( 'Nenhuma imagem pendente.', 'jmpg-face-match-for-photographers' ),
				'total_images' => $total,
			) );
			return;
		}

		$image_id  = (int) $unprocessed_id;
		$image_url = get_post_meta( $image_id, '_jmpg_s3_original_url', true );

		if ( empty( $image_url ) ) {
			$image_url = wp_get_attachment_image_url( $image_id, 'large' );
		}

		if ( $image_url ) {
			wp_send_json_success( array(
				'image_id'        => $image_id,
				'image_url'       => esc_url( $image_url ),
				'total_images'    => $total,
				'processed_count' => $processed,
			) );
		} else {
			wp_send_json_error( array(
				'message' => sprintf(
					/* translators: %d: ID da imagem */
					__( 'Não foi possível obter o URL da imagem ID %d', 'jmpg-face-match-for-photographers' ),
					$image_id
				),
			) );
		}
	}

	/**
	 * Helper para obter o ID da galeria pai de um determinado anexo.
	 *
	 * @param int $attachment_id ID do anexo.
	 * @return int ID da galeria pai.
	 */
	private function get_gallery_id_from_attachment( $attachment_id ) {
		return (int) get_post_field( 'post_parent', $attachment_id );
	}

	/**
	 * AJAX: Atualiza o estado de processamento da galeria.
	 */
	public function ajax_set_processing_status() {
		if ( ! current_user_can( 'edit_posts' ) || ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'jmpg_admin_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Segurança Inválida.', 'jmpg-face-match-for-photographers' ) ) );
		}
		$g_id   = isset( $_POST['gallery_id'] ) ? absint( $_POST['gallery_id'] ) : 0;
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'idle';
		if ( ! $g_id ) {
			wp_send_json_error( array( 'message' => __( 'ID em falta.', 'jmpg-face-match-for-photographers' ) ) );
		}

		if ( update_post_meta( $g_id, '_jmpg_processing_status', $status ) || get_post_meta( $g_id, '_jmpg_processing_status', true ) === $status ) {
			wp_send_json_success( array(
				'message' => __( 'Status atualizado com sucesso.', 'jmpg-face-match-for-photographers' ),
				'status'  => $status,
			) );
		}
		wp_send_json_error( array( 'message' => __( 'Falha ao atualizar status.', 'jmpg-face-match-for-photographers' ) ) );
	}

	/**
	 * AJAX: Guarda o descritor facial extraído pelo FaceAPI no meta do anexo.
	 */
	public function ajax_save_face_descriptor() {
		if ( ! current_user_can( 'edit_posts' ) || ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'jmpg_admin_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Segurança Inválida.', 'jmpg-face-match-for-photographers' ) ) );
		}

		$img_id = isset( $_POST['image_id'] ) ? absint( $_POST['image_id'] ) : 0;
		if ( ! $img_id ) {
			wp_send_json_error( array( 'message' => __( 'ID em falta.', 'jmpg-face-match-for-photographers' ) ) );
		}

		// FaceAPI descriptors are JSON and must remain intact for json_decode below.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw_desc = isset( $_POST['descriptor'] ) ? wp_unslash( $_POST['descriptor'] ) : '';

		// Caso não existam rostos detetados na imagem
		if ( empty( $raw_desc ) ) {
			update_post_meta( $img_id, '_jmpg_no_face_detected', 'yes' );
			$gallery_id = $this->get_gallery_id_from_attachment( $img_id );

			delete_transient( 'jmpg_processed_img_count_' . $gallery_id );
			$this->check_and_complete_processing( $gallery_id );

			delete_post_meta( $img_id, '_jmpg_face_descriptor' );
			wp_send_json_success( array( 'message' => __( 'Imagem marcada como "sem rosto".', 'jmpg-face-match-for-photographers' ) ) );
		}

		$decoded_desc = json_decode( $raw_desc, true );
		if ( ! is_array( $decoded_desc ) || empty( $decoded_desc ) ) {
			wp_send_json_error( array( 'message' => __( 'Formato de descritor JSON inválido.', 'jmpg-face-match-for-photographers' ) ) );
		}

		// Se for um único vetor de 128 posições, envolve num array
		if ( count( $decoded_desc ) === 128 && is_numeric( $decoded_desc[0] ) ) {
			$decoded_desc = array( $decoded_desc );
		}

		if ( ! isset( $decoded_desc[0] ) || ! is_array( $decoded_desc[0] ) || count( $decoded_desc[0] ) !== 128 ) {
			wp_send_json_error( array( 'message' => __( 'Estrutura de descritor facial inválida.', 'jmpg-face-match-for-photographers' ) ) );
		}

		$sanitized_desc = array_map( function( $descriptor ) {
			return is_array( $descriptor ) ? array_map( 'floatval', $descriptor ) : array();
		}, $decoded_desc );

		$desc = wp_json_encode( $sanitized_desc );

		if ( update_post_meta( $img_id, '_jmpg_face_descriptor', $desc ) || get_post_meta( $img_id, '_jmpg_face_descriptor', true ) === $desc ) {
			delete_post_meta( $img_id, '_jmpg_no_face_detected' );

			$gallery_id = $this->get_gallery_id_from_attachment( $img_id );
			delete_transient( 'jmpg_processed_img_count_' . $gallery_id );
			$this->check_and_complete_processing( $gallery_id );

			wp_send_json_success( array( 'message' => __( 'Descritor salvo.', 'jmpg-face-match-for-photographers' ) ) );
		}
		wp_send_json_error( array( 'message' => __( 'Falha ao salvar descriptor.', 'jmpg-face-match-for-photographers' ) ) );
	}

	/**
	 * Verifica se todas as imagens da galeria foram processadas e atualiza o estado final.
	 *
	 * @param int $gallery_id ID da Galeria.
	 */
	private function check_and_complete_processing( $gallery_id ) {
		if ( $gallery_id <= 0 ) {
			return;
		}

		delete_transient( 'jmpg_total_img_count_' . $gallery_id );
		delete_transient( 'jmpg_processed_img_count_' . $gallery_id );

		$total_count     = $this->get_gallery_image_count( $gallery_id );
		$processed_count = $this->get_processed_images_count( $gallery_id );

		if ( $processed_count >= $total_count ) {
			update_post_meta( $gallery_id, '_jmpg_processing_status', 'completed' );
		}
	}

	/**
	 * AJAX: Associa uma imagem (anexo) a uma galeria especificada.
	 */
	public function ajax_set_image_parent() {
		if ( ! current_user_can( 'edit_posts' ) || ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'jmpg_admin_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Segurança Inválida.', 'jmpg-face-match-for-photographers' ) ) );
		}
		$img_id = isset( $_POST['image_id'] ) ? absint( $_POST['image_id'] ) : 0;
		$g_id   = isset( $_POST['gallery_id'] ) ? absint( $_POST['gallery_id'] ) : 0;

		if ( ! $img_id || ! $g_id ) {
			wp_send_json_error( array( 'message' => __( 'IDs em falta.', 'jmpg-face-match-for-photographers' ) ) );
		}

		delete_transient( 'jmpg_total_img_count_' . $g_id );
		delete_transient( 'jmpg_processed_img_count_' . $g_id );

		$res = wp_update_post( array(
			'ID'          => $img_id,
			'post_parent' => $g_id,
		) );

		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		} else {
			wp_send_json_success( array( 'message' => __( 'Parent definido.', 'jmpg-face-match-for-photographers' ) ) );
		}
	}

	/**
	 * AJAX: Elimina uma imagem da galeria.
	 */
	public function ajax_remove_image() {
		if ( ! current_user_can( 'edit_posts' ) || ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'jmpg_admin_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Segurança Inválida.', 'jmpg-face-match-for-photographers' ) ) );
		}
		$id = isset( $_POST['image_id'] ) ? absint( $_POST['image_id'] ) : 0;
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'ID em falta.', 'jmpg-face-match-for-photographers' ) ) );
		}

		$gallery_id = $this->get_gallery_id_from_attachment( $id );
		delete_transient( 'jmpg_total_img_count_' . $gallery_id );
		delete_transient( 'jmpg_processed_img_count_' . $gallery_id );

		if ( wp_delete_post( $id, true ) ) {
			wp_send_json_success( array( 'message' => __( 'Removida.', 'jmpg-face-match-for-photographers' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Falha ao remover.', 'jmpg-face-match-for-photographers' ) ) );
		}
	}
}