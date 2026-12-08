<?php
/**
 * Dotes Support: subaba "Suporte Pro" padronizada da aba Suporte dos plugins Dotes.
 *
 * Vai dentro de cada plugin grátis (vendor/dotes-support). Vários plugins podem trazer cópias
 * diferentes: só a versão mais nova é carregada. Sem o Pro, mostra o que o suporte Pro oferece
 * (não envia nada para fora). Com o Pro ativo, o SDK de licença troca a vitrine pelo formulário
 * de verdade pelo filtro dotes_support_pro_panel.
 *
 * O componente não traduz nada sozinho: o hospedeiro passa o próprio text domain e as strings já
 * traduzidas nele (fonte em inglês; chaves em Dotes_Support::default_strings()).
 *
 * Uso:
 *   // admin_enqueue_scripts da página do plugin (CSS e JS entram inline nesses handles):
 *   dotes_support_enqueue( 'meu-plugin-admin', 'meu-plugin-admin' );
 *
 *   // Template da aba Suporte ("Suporte Pro" é a última subaba):
 *   <div id="subtab-suporte-pro" class="subtab-content">
 *     <?php dotes_support_pro_panel( array( 'slug' => 'dotes-faq-generator', 'pro_slug' => 'dotes-faq-generator-pro', 'pro_name' => 'FAQ Generator Pro', 'text_domain' => 'dotes-faq-generator', 'strings' => array( 'badge' => __( 'Pro only', 'dotes-faq-generator' ) ) ) ); ?>
 *   </div>
 *
 * @package Dotes_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! isset( $GLOBALS['dotes_support_versions'] ) || ! is_array( $GLOBALS['dotes_support_versions'] ) ) {
	$GLOBALS['dotes_support_versions'] = array();
}
$GLOBALS['dotes_support_versions']['1.1.0'] = __DIR__ . '/class-dotes-support.php';

if ( ! function_exists( 'dotes_support_bootstrap' ) ) {
	/**
	 * Carrega a cópia mais nova entre as registradas pelos plugins.
	 *
	 * @return void
	 */
	function dotes_support_bootstrap() {
		if ( class_exists( 'Dotes_Support' ) ) {
			return;
		}
		$versions = $GLOBALS['dotes_support_versions'];
		uksort( $versions, 'version_compare' );
		$newest = array_key_last( $versions );
		if ( null !== $newest && is_readable( $versions[ $newest ] ) ) {
			require_once $versions[ $newest ];
		}
	}
	add_action( 'plugins_loaded', 'dotes_support_bootstrap', 2 );
}

if ( ! function_exists( 'dotes_support_pro_panel' ) ) {
	/**
	 * Imprime a subaba "Suporte Pro".
	 *
	 * @param array $args slug, pro_slug, pro_name, pro_url (opcional), forum_url (opcional),
	 *                    text_domain (opcional, padrão = slug), strings (traduzidas pelo hospedeiro).
	 * @return void
	 */
	function dotes_support_pro_panel( array $args ) {
		dotes_support_bootstrap();
		if ( class_exists( 'Dotes_Support' ) ) {
			Dotes_Support::render( $args );
		}
	}
}

if ( ! function_exists( 'dotes_support_enqueue' ) ) {
	/**
	 * Anexa o CSS/JS da subaba aos handles do plugin hospedeiro.
	 *
	 * @param string $style_handle  Handle de CSS do hospedeiro.
	 * @param string $script_handle Handle de JS do hospedeiro.
	 * @return void
	 */
	function dotes_support_enqueue( $style_handle, $script_handle ) {
		dotes_support_bootstrap();
		if ( class_exists( 'Dotes_Support' ) && method_exists( 'Dotes_Support', 'enqueue' ) ) {
			Dotes_Support::enqueue( $style_handle, $script_handle );
		}
	}
}
