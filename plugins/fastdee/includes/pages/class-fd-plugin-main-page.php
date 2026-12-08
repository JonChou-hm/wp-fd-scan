<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class FdPluginMainPage extends Fd_Pages {

	public function __construct() {
		parent::__construct();

		add_action( 'admin_menu', array( $this, 'fd_add_admin_menu_plugin_home_page' ) );

		add_action( 'admin_enqueue_scripts', array( $this, 'fd_add_scripts' ) );
	}

	public function fd_add_scripts() {
		if ( get_current_screen()->id === 'toplevel_page_fastdee' ) {
			wp_enqueue_style( 'fd-main-page-css', FASTDEE_URL . '/assets/css/main-page.css' );
		}
	}

	public function fd_add_admin_menu_plugin_home_page() {
		add_menu_page( 'Fastdee!', 'Fastdee!', 'manage_options', FASTDEE_SLUG, array(
			$this,
			'fd_plugin_home_page'
		), 'dashicons-warning' );
	}

	public function fd_plugin_home_page() {
		$this->fd_header();
		?>
        <div class="fd-row">
            <p class="fd-p1">Bem Vindo ao Plugin <em>Fastdee!</em></p>
			<?php
			if ( $this->temSourceId() ):
				if ( FdUtil::fd_WooCommerce_exists() ):
					?>
                <p class="fd-texto">Acesse o menu <a href="<?php echo admin_url() . 'admin.php?page=importar' ?>">Importar Ofertas</a> para dar um <em>Fast</em> nas suas vendas!</p>
					<?php
				endif; ?>
                <p class="fd-texto">Esse plugin funciona em conjunto com o WooComerce e todos as ofertas importadas são inseridas nos Produtos (WooComerce).</p>
                <img src="<?php echo content_url( '/' ) . 'plugins/fastdee/assets/img/fastdee-main-descricao.png' ?>" alt="Texto Chamada" class="fd-main-content-img">
				<?php
			else:
				?>
                <div class="fd-ativacao" onclick="fd_confirmacaoRedirectLomadee()">
                    <p>Primeiro você precisa adicionar seu ID de afiliado da Lomadee.</p>
                    <p>Não se preocupe, faremos tudo para você!</p>
                    <a href="#">
                        <p>Apenas clique aqui e siga os passos.</p>
                    </a>
                </div>

				<?php
			endif;
			?>

            <p class="fd-contato">Dúvidas ou sugestões de novas funcionalidades devem ser enviadas para <a href="mailto:contato@fastdee.com">contato@fastdee.com</a> ou através
                de nossa <a href="https://www.facebook.com/fastdeewp/" target="_blank">página no Facebook</a></p>
        </div>

		<?php
	}
}
