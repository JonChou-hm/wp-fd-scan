<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FdUpdatePage extends Fd_Pages {

	private $fdUpdate = null;

	public function __construct( FdUpdate $fdUpdate ) {
		parent::__construct();

		if ( class_exists( 'WooCommerce' ) && $this->getSourceID() ) {
			$this->fdUpdate = $fdUpdate;
			add_action( 'admin_menu', array( $this, 'fd_add_admin_submenu_page' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'fd_add_page_scripts' ) );
		}
	}

	public function fd_add_admin_submenu_page() {
		add_submenu_page( FASTDEE_SLUG, 'Atualizar Ofertas', 'Atualizar Ofertas', 'manage_options', 'fd_atualizar', array( $this, 'fd_submenu_page_callback' ) );
	}

	public function fd_add_page_scripts() {
		if ( get_current_screen()->id === 'fastdee_page_fd_atualizar' ) {
//			wp_enqueue_script( 'fd-atualizar-script', FASTDEE_URL . '/assets/js/update-page.js', 'jquery' );
			wp_enqueue_style( 'fd-atualizar-styles', FASTDEE_URL . '/assets/css/update-page.css' );
		}
	}

	public function fd_submenu_page_callback() {
		$nonce = wp_create_nonce( '_nonce_fd_update_offers_ldk184' );
		$this->fd_header();
		?>

        <input type="hidden" id="fd_update_offers_nonce" value="<?php echo esc_attr( $nonce ) ?>">

        <h2>Atualização de Ofertas</h2>

        <div class="linha">
            <label>Última atualização:</label> <span><?php echo esc_html( $this->fdUpdate->getLastUpdate() ) ?></span>
        </div>

        <div class="linha">
            <label>Ofertas importadas:</label> <span id="total_offers"><?php echo esc_html( $this->fdUpdate->getTotalOffers() ) ?></span>
        </div>

		<?php if ( $this->fdUpdate->getTotalUpdated() ): ?>
            <div class="linha">
                <label>Ofertas atualizadas:</label> <span><?php echo esc_html( $this->fdUpdate->getTotalUpdated() ) ?></span>
            </div>
		<?php endif; ?>

        <div class="linha">
            <p>* <em>Serão atualizados: o <strong>preço</strong>, o <strong>link</strong> e o <strong>nome</strong> da oferta</em>, qualquer outra informação continuará inalterada.</p>
            <br>
            <div>Para atualizar todas as ofertas clique em <em>"Atualizar Tudo"</em></div>
			<?php if ( $this->fdUpdate->getTotalUpdated() ): ?>
                <div>Para continuar a atualização a partir da última oferta atualizada clique em <em>"Continuar"</em></div>
			<?php endif; ?>

        </div>

		<?php if ( $this->fdUpdate->getTotalOffers() ): ?>
            <div class="submit">
                <input type="button" id="fd_btn_update" class="button button-primary fd-btn-red" value="Atualizar Tudo">
				<?php if ( $this->fdUpdate->getTotalUpdated() ): ?>
                    <input type="button" id="fd_btn_update_continue" class="button button-primary fd-btn-red continuar" value="Continuar Atualização">
				<?php endif; ?>
            </div>
		<?php endif; ?>

		<?php
		$html = '<div class="status"><p><span id="status_ofertas">' . $this->fdUpdate->getTotalUpdated() . '</span> ofertas atualizadas</p><input type="button" class="button button-primary fd-btn-red" id="parar_atualizacao" value="Parar atualização"></div>';
		$this->fd_echoLoading( $html );
	}
}
