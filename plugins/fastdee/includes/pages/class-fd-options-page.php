<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FD Options Page class.
 *
 * @class    FD_OptionsPage
 * @package  Fastdee/Pages
 * @category Class
 */
class FdOptionsPage extends Fd_Pages {

	const PAGE_NAME = 'fd_opcoes';

	private $arrTabs;

	public function __construct() {
		parent::__construct();
		add_action( 'init', array( $this, 'fd_init_arrTabs' ) );
		add_action( 'admin_menu', array( $this, 'fd_add_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'fd_settings_init' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'fd_add_scripts' ) );
	}

	public function fd_init_arrTabs() {
		$this->arrTabs = array(
			array(
				'slug'        => 'import',
				'name'        => 'Importação',
				'description' => 'Configurações relacionadas a importação de produtos. Na atualização serão consideradas as mesmas configurações.',
				'callback'    => array( $this, 'init_settings_section_import' )
			),
			array(
				'slug'        => 'product_page',
				'name'        => 'Página do Produto (WC)',
				'description' => 'Customizações na página do produto no WooCommerce',
				'callback'    => array( $this, 'init_settings_section_product_page' )
			),
			array(
				'slug'        => 'general',
				'name'        => 'Geral',
				'description' => '',
				'callback'    => array( $this, 'init_settings_section_general' )
			),
			array(
				'slug'        => 'update_page',
				'name'        => 'Atualizar Ofertas',
				'description' => '',
				'callback'    => array( $this, 'init_settings_section_updates' )
			)
		);

		$this->arrTabs = apply_filters( 'fd_options_page_tabs', $this->arrTabs );
	}

	public function fd_add_admin_menu() {
		add_submenu_page( FASTDEE_SLUG, 'Opções', 'Opções', 'manage_options', self::PAGE_NAME, array(
			$this,
			'fd_options_page'
		) );
	}

	public function fd_settings_init() {
		register_setting( self::PAGE_NAME, 'fd_settings' );
		foreach ( $this->arrTabs as $arrTab ) {
			$this->init_settings_section( $arrTab['slug'], null, $arrTab['description'], $arrTab['callback'] );
		}
	}


	public function fd_add_scripts() {
		if ( get_current_screen()->id === 'fastdee_page_fd_opcoes' ) {
			wp_enqueue_style( 'fd-options-page-css', FASTDEE_URL . '/assets/css/options-page.css' );
//			wp_enqueue_script( 'fd-options-page-js', FASTDEE_URL . '/assets/js/options-page.js' );
		}
	}

	private function _tab_active( $a, $b ) {
		if ( $a === $b ) {
			return 'nav-tab-active';
		}

		return '';
	}

	public function fd_options_page() {

		$this->fd_header();
		$tab = sanitize_text_field( $_GET['tab'] );
		if ( ! $tab ) {
			$tab = 'import';
		}

		$a = '';
		foreach ( $this->arrTabs as $arrTab ) {
			$a .= '<a href="' . esc_url( admin_url() ) . '/admin.php?page=fd_opcoes&tab=' . esc_attr( $arrTab['slug'] ) . '" class="nav-tab ' . $this->_tab_active( $arrTab['slug'], $tab ) . '">' . esc_html( $arrTab['name'] ) . '</a>';
		}

		?>
        <input type="hidden" id="fastdee-admin-url" value="<?php echo admin_url(); ?>">
        <nav class="nav-tab-wrapper"><?php echo wp_kses_post( $a ); ?></nav>
        <form action='options.php' method='post'>
			<?php
			settings_fields( 'fd_opcoes' );
			$this->fd_do_settings_sections( 'fd_opcoes' );
			submit_button();

			//print all, else wp overrides fd_settings
			?>
            <input type="hidden" name="fd_settings[fd_usuario_email]" value="<?php echo esc_attr( $this->getOptions( 'fd_usuario_email' ) ) ?>">
            <input type="hidden" name="fd_settings[fd_update_offers_last_updated]" value="<?php echo esc_attr( $this->getOptions( 'fd_update_offers_last_updated' ) ) ?>">
            <input type="hidden" name="fd_settings[fd_update_offers_total_offers_updated]" value="<?php echo esc_attr( $this->getOptions( 'fd_update_offers_total_offers_updated' ) ) ?>">
        </form>
		<?php
	}

	private function fd_do_settings_sections( $page ) {
		global $wp_settings_sections, $wp_settings_fields;
		$tab = sanitize_text_field( $_GET['tab'] );
		if ( ! $tab ) {
			$tab = 'import';
		}

		if ( ! isset( $wp_settings_sections[ $page ] ) ) {
			return;
		}

		foreach ( (array) $wp_settings_sections[ $page ] as $section ) {

			$hide = '';
			if ( 'fd_opcoes_' . $tab !== $section['id'] ) {
				$hide = 'hide';
			}

			echo '<span class="' . $hide . '" id="tab-content-' . esc_attr( $section['id'] ) . '">';
			if ( $section['title'] ) {
				echo "<h2>{$section['title']}</h2>\n";
			}

			if ( $section['callback'] ) {
				call_user_func( $section['callback'], $section );
			}

			$has_content = apply_filters( 'fd_options_page_pre_get_section_content-' . $section['id'], false );
			if ( ! $has_content && isset( $wp_settings_fields ) && isset( $wp_settings_fields[ $page ] ) && isset( $wp_settings_fields[ $page ][ $section['id'] ] ) ) {
				echo '<table class="form-table">';
				do_settings_fields( $page, $section['id'] );
				echo '</table>';
			}
			echo '</span>';
		}
	}

	private function init_settings_section( $section, $name, $description, $callback ) {
		add_settings_section(
			"fd_opcoes_$section",
			__( $name, 'fastdee' ),
			function ( $a ) use ( $description ) {
				echo "<p>$description</p>";
			},
			self::PAGE_NAME
		);

		$class = $callback[0];
		$fn    = $callback[1];
		$class->$fn( 'fd_opcoes_' . $section );
	}

	private function init_settings_section_general( $fd_section ) {
		$texto_sourceId = '* ID Lomadee';

//		if ( $this->temSourceId() ) {
//			$texto_sourceId .= ' (' . $this->getSourceID() . ')';
//		}

		add_settings_field(
			'fd_sourceID',
			__( $texto_sourceId, 'wordpress' ),
			function () {
				?>
                <input type='hidden' id="fd-op-sourceId" name='fd_settings[fd_sourceID]'
                       value='<?php echo esc_attr( $this->getSourceID() ); ?>'>
				<?php
				if ( $this->temSourceId() ):
					?>
                    <button type="button" class="fd-op-mudarSourceID button" id="fd-op-btnMudarId" style="margin-right: 43px;">
                        Mudar meu ID
                    </button>
					<?php
				else:
					?>
                    <button type="button" class="fd-op-buscarSourceID button button-primary fd-btn-red" id="fd-op-btnBuscarId"
                            style="margin-right: 43px;">
                        Buscar meu ID
                    </button>
					<?php
				endif;
				?>
                <span>(Através do seu ID você é identificado e a Lomadee gera suas comissões)</span>
				<?php
			},
			self::PAGE_NAME,
			$fd_section
		);


	}

	private function init_settings_section_updates( $fd_section ) {
		add_settings_field(
			'fd_update_remover_produto_inexistente',
			__( 'Remover produtos inexistentes', 'wordpress' ),
			function () {
				?>
                <input
                        type="hidden"
                        name='fd_settings[fd_update_remover_produto_inexistente]'
                        value="<?php echo esc_attr( $this->getOptions( 'fd_update_remover_produto_inexistente' ) ); ?>"
                >
                <input
                        type='checkbox'
                        id="fd_update_remover_produto_inexistente"
                        style="margin-right: 186px;"
					<?php echo esc_attr( checked( $this->getOptions( 'fd_update_remover_produto_inexistente' ), 'true' ) ) ?>
                >
                <span>(Durante a atualização os produtos inexistentes na Lomadee serão removidos)</span>
				<?php
			},
			self::PAGE_NAME,
			$fd_section
		);

	}

	private function init_settings_section_import( $fd_section ) {
		add_settings_field(
			'fd_n_offers_page',
			__( 'Número de ofertas exibidas por página (Importação)', 'wordpress' ),
			function () {
				?>
                <input type='number' min="10" max="100" name='fd_settings[fd_n_offers_page]' placeholder="min 10 - máx 100"
                       value='<?php echo esc_attr( $this->getOptions( 'fd_n_offers_page' ) ); ?>' style="width: 200px;">
                <span>(Padrão: 10 ofertas por página)</span>
				<?php
			},
			self::PAGE_NAME,
			$fd_section
		);

		add_settings_field(
			'fd_show_store_on_pname',
			__( 'Adicionar nome da loja nas ofertas', 'wordpress' ),
			function () {
				?>
                <input
                        type="hidden"
                        name='fd_settings[fd_show_store_on_pname]'
                        value="<?php echo esc_attr( $this->getOptions( 'fd_show_store_on_pname' ) ); ?>"
                >
                <input
                        type='checkbox'
                        id="fd_show_store_on_pname"
                        style="margin-right: 186px;"
					<?php echo esc_attr( checked( $this->getOptions( 'fd_show_store_on_pname' ), 'true' ) ) ?>
                >
                <span>(No final do nome da oferta será adicionado <em>"(Entregue por nome-da-loja)"</em>)</span>
				<?php
			},
			self::PAGE_NAME,
			$fd_section
		);

		//BF_2018
		add_settings_field(
			'fd_show_black_friday_pname',
			__( 'Adicionar "Black Friday 2018" nas ofertas', 'wordpress' ),
			function () {
				?>
                <input type="hidden" name='fd_settings[fd_show_black_friday_pname]'
                       value="<?php echo esc_attr( $this->getOptions( 'fd_show_black_friday_pname' ) ); ?>">
                <input type='checkbox' id="fd_show_black_friday_pname"
					<?php echo esc_attr( checked( $this->getOptions( 'fd_show_black_friday_pname' ), 'true' ) ) ?>
                       style="margin-right: 186px;">
                <span>(No final do nome da oferta será adicionado <em>"Black Friday 2018"</em>)</span>
				<?php

			},
			self::PAGE_NAME,
			$fd_section
		);
	}

	private function init_settings_section_product_page( $fd_section ) {
		add_settings_field(
			'fd_btn_woocomerce_text',
			__( 'Texto do Botão Comprar', 'wordpress' ),
			function () {
				?>
                <input type='text' name='fd_settings[fd_btn_woocomerce_text]' placeholder="(Padrão)"
                       value='<?php echo esc_attr( $this->getOptions( 'fd_btn_woocomerce_text' ) ); ?>'
                       style="width: 200px;"
                >
                <span>(Use esse campo para alterar o texto do botão Comprar do seu Woocomerce)</span>
				<?php
			},
			self::PAGE_NAME,
			$fd_section
		);

		add_settings_field(
			'fd_btn_woocomerce_new_tab',
			__( 'Botão Comprar: Abrir nova aba', 'wordpress' ),
			function () {
				?>
                <input type="hidden" name='fd_settings[fd_btn_woocomerce_new_tab]'
                       value="<?php echo esc_attr( $this->getOptions( 'fd_btn_woocomerce_new_tab' ) ); ?>">
                <input type='checkbox' id="fd_btn_woocomerce_new_tab"
					<?php echo esc_attr( checked( $this->getOptions( 'fd_btn_woocomerce_new_tab' ), 'true' ) ) ?>
                       style="margin-right: 186px;">
                <span>(Ao clicar no botão será aberta outra aba)</span>
				<?php
			},
			self::PAGE_NAME,
			$fd_section
		);

		add_settings_field(
			'fd_show_store_logo',
			__( 'Exibir logo da loja na página do produto', 'wordpress' ),
			function () {
				?>
                <input type="hidden" name='fd_settings[fd_show_store_logo]'
                       value="<?php echo esc_attr( $this->getOptions( 'fd_show_store_logo' ) ); ?>">
                <input type='checkbox' id="fd_show_store_logo"
					<?php echo esc_attr( checked( $this->getOptions( 'fd_show_store_logo' ), 'true' ) ) ?>
                       style="margin-right: 186px;">
                <span>(Abaixo do preço da oferta será exibido o logo da loja)</span>
				<?php

			},
			self::PAGE_NAME,
			$fd_section
		);

		add_settings_field(
			'fd_show_store_logo_text',
			__( 'Texto informativo com o logo', 'wordpress' ),
			function () {
				?>
                <input type='text' id="fd_show_store_logo_text" name='fd_settings[fd_show_store_logo_text]'
                       value="<?php echo esc_attr( $this->getOptions( 'fd_show_store_logo_text' ) ) ?>"
                       placeholder="Ex: Você está comprando de: "
                       style="width: 200px;">
                <span>(Se desejar, adicione o texto para exibir junto com o logo da loja)</span>
				<?php
			},
			self::PAGE_NAME,
			$fd_section,
			array( 'class' => 'fd-hide fd-show-store-logo-text' )
		);
	}
}