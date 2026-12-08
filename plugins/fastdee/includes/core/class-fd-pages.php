<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Fd_Pages extends Fd_Base {

	public function __construct() {
		parent::__construct();

		 add_action('in_admin_footer', array($this, 'add_btn_doar'));
	}

	public function add_btn_doar(){
	    global $fd_doe_footer_printed,$hook_suffix;

	    if (!$fd_doe_footer_printed&&in_array( $hook_suffix, array(
                'toplevel_page_fastdee',
                'fastdee_page_fd_atualizar',
                'fastdee_page_fd_opcoes',
                'fastdee_page_fd_aprenda',
                'fastdee_page_importar',
//                'fastdee_page_fastdee_cupons'
            )  ) ) {
            $fd_doe_footer_printed=true;
            //TODO arrumar estilo
            ?>
            <!-- INICIO FORMULARIO BOTAO PAGSEGURO -->
            <div class="btn-doar-container">
                <a target="_blank" href="https://pag.ae/blzSJlw"><p>O Fastdee! é gratuito. Seja também um <strong>doador</strong> para que ele continue existindo e
                        pague-me um café :D</p></a>
                <!--            <form action="https://pagseguro.uol.com.br/checkout/v2/donation.html" method="post">-->
                <!-- NÃO EDITE OS COMANDOS DAS LINHAS ABAIXO -->
                <!--                <input type="hidden" name="currency" value="BRL"/>-->
                <!--                <input type="hidden" name="receiverEmail" value="lucas.lmmf@gmail.com"/>-->
                <!--                <input type="hidden" name="iot" value="button"/>-->
                <a target="_blank" href="https://pag.ae/blzSJlw">
                    <input type="image"
                           src="https://stc.pagseguro.uol.com.br/public/img/botoes/doacoes/209x48-doar-laranja-assina.gif"
                           name="submit" alt="Pague com PagSeguro - é rápido, grátis e seguro!"/>
                </a>
                <!--            </form>-->

            </div>
            <!-- FINAL FORMULARIO BOTAO PAGSEGURO -->
            <?php
        }
    }

	public function fd_getCategorias() {
		//'hasProduct' => true

		$strRetorno = $this->getLomadeAccess()->findCategories( alv2::_ALL, array( 'size' => 1000, ) );
		$arrRetorno = json_decode( $strRetorno );
		if ( ! $arrRetorno ) {
			$arrRetorno = json_decode( utf8_decode( $strRetorno ) );
		}

		if ( ! $arrRetorno || ! property_exists( $arrRetorno, 'requestInfo' ) || $arrRetorno->requestInfo->message !== 'SUCCESS' || ! property_exists( $arrRetorno, 'categories' ) ) {
			$strRetorno = $this->getLomadeAccess()->findCategories( alv2::_BESTSELLERS, array( 'size' => 1000, ) );
			$arrRetorno = json_decode( $strRetorno );
			if ( ! $arrRetorno ) {
				$arrRetorno = json_decode( utf8_decode( $strRetorno ) );
			}
		}

		if ( $arrRetorno && property_exists( $arrRetorno, 'requestInfo' ) && $arrRetorno->requestInfo->message === 'SUCCESS' && property_exists( $arrRetorno, 'categories' ) ) {

			$arrCategories = $arrRetorno->categories;

			if ( is_array( $arrCategories ) ) {

				function _fd_compair_cat( $a, $b ) {
					return strcmp( $a->name, $b->name );
				}

				usort( $arrCategories, '_fd_compair_cat' );

				return $arrCategories;
			}
		}

		return array( (object) array( 'id' => '0', 'name' => 'Erro ao buscar categorias. Sistema Lomadee indisponível. Tente novamente em alguns minutos.' ) );
	}

	public function fd_getLojas() {
		$strRetorno = $this->getLomadeAccess()->findLojas( alv2::_ALL, array(
			'hasOffer' => 0
		) );
		$arrRetorno = json_decode( $strRetorno );

		if ( ! $arrRetorno ) {
			$arrRetorno = json_decode( utf8_decode( $strRetorno ) );
		}

		if ( $arrRetorno && property_exists( $arrRetorno, 'requestInfo' ) && $arrRetorno->requestInfo->message === 'SUCCESS' && property_exists( $arrRetorno, 'stores' ) ) {

			$arrStores = $arrRetorno->stores;

			if ( is_array( $arrStores ) ) {

				function _fd_compair_store( $a, $b ) {
					return strcmp( $a->name, $b->name );
				}

				usort( $arrStores, '_fd_compair_store' );

				return $arrStores;
			}
		}

		return array( (object) array( 'id' => '0', 'name' => 'Erro ao buscar lojas. Sistema Lomadee indisponível. Tente novamente em alguns minutos.' ) );
	}

	public function fd_echoLoading( $html = '' ) {
		?>
        <!-- Loading -->
        <div class="fd-loading">
            <div class='uil-default-css' style='transform:scale(0.77);'>
                <div style='top:80px;left:93px;width:14px;height:40px;background:#00b2ff;-webkit-transform:rotate(0deg) translate(0,-60px);transform:rotate(0deg) translate(0,-60px);border-radius:10px;position:absolute;'></div>
                <div style='top:80px;left:93px;width:14px;height:40px;background:#00b2ff;-webkit-transform:rotate(30deg) translate(0,-60px);transform:rotate(30deg) translate(0,-60px);border-radius:10px;position:absolute;'></div>
                <div style='top:80px;left:93px;width:14px;height:40px;background:#00b2ff;-webkit-transform:rotate(60deg) translate(0,-60px);transform:rotate(60deg) translate(0,-60px);border-radius:10px;position:absolute;'></div>
                <div style='top:80px;left:93px;width:14px;height:40px;background:#00b2ff;-webkit-transform:rotate(90deg) translate(0,-60px);transform:rotate(90deg) translate(0,-60px);border-radius:10px;position:absolute;'></div>
                <div style='top:80px;left:93px;width:14px;height:40px;background:#00b2ff;-webkit-transform:rotate(120deg) translate(0,-60px);transform:rotate(120deg) translate(0,-60px);border-radius:10px;position:absolute;'></div>
                <div style='top:80px;left:93px;width:14px;height:40px;background:#00b2ff;-webkit-transform:rotate(150deg) translate(0,-60px);transform:rotate(150deg) translate(0,-60px);border-radius:10px;position:absolute;'></div>
                <div style='top:80px;left:93px;width:14px;height:40px;background:#00b2ff;-webkit-transform:rotate(180deg) translate(0,-60px);transform:rotate(180deg) translate(0,-60px);border-radius:10px;position:absolute;'></div>
                <div style='top:80px;left:93px;width:14px;height:40px;background:#00b2ff;-webkit-transform:rotate(210deg) translate(0,-60px);transform:rotate(210deg) translate(0,-60px);border-radius:10px;position:absolute;'></div>
                <div style='top:80px;left:93px;width:14px;height:40px;background:#00b2ff;-webkit-transform:rotate(240deg) translate(0,-60px);transform:rotate(240deg) translate(0,-60px);border-radius:10px;position:absolute;'></div>
                <div style='top:80px;left:93px;width:14px;height:40px;background:#00b2ff;-webkit-transform:rotate(270deg) translate(0,-60px);transform:rotate(270deg) translate(0,-60px);border-radius:10px;position:absolute;'></div>
                <div style='top:80px;left:93px;width:14px;height:40px;background:#00b2ff;-webkit-transform:rotate(300deg) translate(0,-60px);transform:rotate(300deg) translate(0,-60px);border-radius:10px;position:absolute;'></div>
                <div style='top:80px;left:93px;width:14px;height:40px;background:#00b2ff;-webkit-transform:rotate(330deg) translate(0,-60px);transform:rotate(330deg) translate(0,-60px);border-radius:10px;position:absolute;'></div>
            </div>
			<?php echo $html; ?>
        </div>
        <!-- .end loading -->
		<?php
	}

	public function fd_header() {
		?>

        <div>
            <input type="hidden" id="fastdee-admin-url" value="<?php echo esc_url( admin_url() ); ?>">
            <a href="http://bit.ly/fastdee" target="_blank">
                <img src="<?php echo esc_url( content_url( '/' ) . 'plugins/fastdee/assets/img/logo-preto.png' ); ?>" alt="Fastdee!" class="fd-logo">
            </a>
            <p class="fd-versao">Versão <?php echo esc_html( FASTDEE_VERSION ); ?></p>
			<?php if ( ! class_exists( 'Fastdee_Premium' ) ): ?>
                <a class="fd-versao" href="http://bit.ly/fastdee-premium" target="_blank">Conheça o Fastdee! Premium</a>
			<?php endif; ?>
        </div>
<!--	Todo fTEMP	--><?php
//		if ( ! FdOptions::bool_has_email() ):
//			$text = 'Insira aqui seu email para aproveitar todos os recursos que o Fastdee tem a te oferecer!';
//			$this->fd_fdk_form( $text, 'Enviar' );
//		endif;
//		$nonce = wp_create_nonce( '_nonce_fd_get_email_ldk154' );
//		?>
<!--        <input type="hidden" id="fd_get_email_nonce" value="--><?php //echo esc_attr( $nonce ) ?><!--">-->
<!--		--><?php
	}

	public function fd_fdk_form( $text, $btn_text ) {
		?>
        <div class="fd-container-get-email">
            <div class="fd-get-email-box">
                <div><span class="fd-close">&times</span></div>
                <div class="fdp-row"><p class="fd-texto"><?php echo esc_html( $text ) ?></p></div>
                <div class="fdp-row">
                    <input type="email" id="fd-generate-email-email" class="fd-email" placeholder="email" value="<?php echo esc_attr( FdOptions::get_usuario_email() ) ?>">
                </div>
                <div class="fdp-row">
                    <button id="fd-generate-email-submit" class="button button-primary fd-btn-red"><?php echo esc_html( $btn_text ) ?></button>
                </div>
            </div>
        </div>
		<?php
	}
}