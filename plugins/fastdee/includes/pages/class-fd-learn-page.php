<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class FdLearnPage extends Fd_Pages {

	public function __construct() {
		parent::__construct();

		//learn page
		add_action( 'admin_menu', array( $this, 'fd_add_admin_submenu' ) );

		//Scripts
		add_action( 'admin_enqueue_scripts', array( $this, 'fd_add_scripts' ) );
	}

	public function fd_add_scripts() {
		//Page css
		if ( get_current_screen()->id === 'fastdee_page_fd_aprenda' ) {
			wp_enqueue_style( 'fd-learn-page-css', FASTDEE_URL . '/assets/css/learn-page.css' );
		}
	}

	public function fd_add_admin_submenu() {
		add_submenu_page( FASTDEE_SLUG, 'Aprenda', 'Aprenda', 'manage_options', 'fd_aprenda', array( $this, 'fd_aprenda_page' ) );
	}

	public function fd_aprenda_page() {
		$this->fd_header();
		?>
        <div class="fd-row">
        <p class="fd-p1">Novidades, dicas e informações do plugin <em>Fastdee!</em></p>
        <div class="">
            <p>Acompanhe nossas redes sociais para aprender a vender mais, melhorar seu SEO, saber novidades do Fastdee! e da Lomadee.</p>
            <p class="margin-bottom-60">E se tiver qualquer dúvida ou sugestão fale com a gente em nossa <a href="http://bit.ly/aprenda-link-facebook" target="_blank">página do
                    Facebook</a></p>

            <div>
                <div class="grupo-rede-social">
                    <img class="logo-redes-sociais" src="<?php echo content_url( '/' ) . 'plugins/fastdee/assets/img/social/facebook.png'; ?>">
                    <div class="fd-description">
                        <div class="text">Curta nossa página e fique por dentro: <a href="http://bit.ly/aprenda-link-facebook" target="_blank">Fastdee</a></div>
                        <div id="fb-root"></div>
                        <script>(function (d, s, id) {
                                var js, fjs = d.getElementsByTagName(s)[0];
                                if (d.getElementById(id)) return;
                                js = d.createElement(s);
                                js.id = id;
                                js.src = "//connect.facebook.net/pt_BR/sdk.js#xfbml=1&version=v2.10&appId=1610463975856651";
                                fjs.parentNode.insertBefore(js, fjs);
                            }(document, 'script', 'facebook-jssdk'));</script>
                        <div class="fb-like" data-href="https://www.facebook.com/fastdeewp/" data-layout="standard" data-action="like" data-size="small" data-show-faces="true"
                             data-share="true"></div>
                    </div>
                </div>
                <div class="grupo-rede-social">
                    <img class="logo-redes-sociais" src="<?php echo content_url( '/' ) . 'plugins/fastdee/assets/img/social/comunity.png'; ?>">
                    <div><p>Faça parte da comunidade Fastdee! no Facebook, entre no grupo<br>
                            e fique por dentro do que falam os outros afiliados.</p>
                    </div>
                    <div><a href="http://bit.ly/grupo-fastdee-facebook" target="_blank">Saiba mais</a></div>
                </div>
                <div class="grupo-rede-social">
                    <img class="logo-redes-sociais" src="<?php echo content_url( '/' ) . 'plugins/fastdee/assets/img/social/whatsapp.png'; ?>">
                    <div>No nosso grupo do Whats App divulgamos todas as notícias e novidades.</div>
                    <div><a href="http://bit.ly/aprenda-link-whatsapp" target="_blank">Entrar pelo link</a></div>
                </div>
                <div class="grupo-rede-social">
                    <img class="logo-redes-sociais" src="<?php echo content_url( '/' ) . 'plugins/fastdee/assets/img/social/youtube.png'; ?>">
                    <div>
                        <p>Em nosso canal do Youtube você poderá assistir a videoaulas e aprender melhor
                            <br>como rankear seus produtos e melhorar seu <b>SEO</b> para vender mais.</br></p>
                        <p>Também postamos um vídeo a cada nova versão explicando o que tem de novo.<br>
                            <a href="http://bit.ly/aprenda-link-youtube" target="_blank">Confira as nossas videoaulas</a></p>
                    </div>
                </div>
                <div class="grupo-rede-social">
                    <img class="logo-redes-sociais" src="<?php echo content_url( '/' ) . 'plugins/fastdee/assets/img/social/wordpress.png'; ?>">
                    <div><a href="http://bit.ly/aprenda-link-wordpress" target="_blank"><br><br>Página oficial do <i>Fastdee!</i> no Wordpress</a></div>
                </div>
            </div>
        </div>

		<?php
	}
}
