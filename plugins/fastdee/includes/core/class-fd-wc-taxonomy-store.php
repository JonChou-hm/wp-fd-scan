<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FDWCTaxonomyStore {

	public function __construct() {
		define( 'FD_WC_LOMADEE_STORE_TAXONOMY', 'lojas-externas' );
		add_action( 'init', array( &$this, 'fd_wc_init' ) );
	}

	function fd_wc_init() {
		$labels = array(
			'name'          => 'Lojas',
			'singular_name' => 'Loja',
			'search_items'  => 'Procurar lojas',
			'all_items'     => 'Todas as lojas',
			'edit_item'     => 'Edita loja',
			'update_item'   => 'atualizar loja',
			'add_new_item'  => 'Nova loja',
			'new_item_name' => 'Nome da nova loja',
			'menu_name'     => 'Lojas (Fastdee!)',
		);

		$args = array(
			'hierarchical'      => true,
			'labels'            => $labels,
			'show_ui'           => true,
			'show_admin_column' => true,
			'query_var'         => true,
		);
		register_taxonomy( FD_WC_LOMADEE_STORE_TAXONOMY, array( 'product' ), $args );
	}

}