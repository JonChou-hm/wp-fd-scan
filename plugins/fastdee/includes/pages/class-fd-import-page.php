<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class FdImportPage extends Fd_Pages {

	public function __construct() {
		parent::__construct();

		if ( class_exists( 'WooCommerce' ) && $this->getSourceID() ) {
			add_action( 'admin_menu', array( $this, 'fd_add_admin_submenu_import_page' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'fd_add_import_page_scripts' ) );
		}
	}

	public function fd_add_admin_submenu_import_page() {
		add_submenu_page( FASTDEE_SLUG, 'Importar Ofertas', 'Importar Ofertas', 'manage_options', 'importar', array( //TODO add fd_
			$this,
			'fd_import_submenu_page_callback'
		) );
	}

	public function fd_add_import_page_scripts() {
		if ( get_current_screen()->id === 'fastdee_page_importar' ) {
			wp_enqueue_script( 'pt-select2-js', '///cdnjs.cloudflare.com/ajax/libs/select2/4.0.0/js/i18n/pt-BR.js', array( 'jquery' ) );
//			wp_enqueue_script( 'fd-import-script', FASTDEE_URL . '/assets/js/import-page.js', 'jquery' );
			wp_enqueue_style( 'fd-import-styles', FASTDEE_URL . '/assets/css/import-page.css' );

			$arrListDeParaCats = (string) $this->getOptions( 'fd_cats_de_para' );
			$objListDeParaCats = (array) json_decode( $arrListDeParaCats );

			//todo add um filtro
			wp_localize_script( 'fd-import-js', 'fdImportJsObjectData', array( 'objListDeParaCats' => $objListDeParaCats ) );
		}
	}

	public function fd_import_submenu_page_callback() {
		$nonce = wp_create_nonce( '_nonce_fd_import_offers_ldk184' );
		$this->fd_header();
		?>

        <input type="hidden" id="fd_import_nonce" value="<?php echo esc_attr( $nonce ) ?>">
        <input type="hidden" id="fd_total_per_page" value="<?php echo esc_html( $this->get_pagination_offers_number() ); ?>">
        <input type="hidden" id="fd-last-page" value="1">

        <h2>Importação de Ofertas da Lomadee</h2>

        <div class="fd-tipo-busca fd-pull-left">
            <div class="fd-opc-subtitulo">Buscar por:</div>
            <div class="fd-opc-busca"><label for="fd_ckb_tb_1"><input type="radio" class='fd-ckb-tipo-busca' name="fd_ckb_tipo_busca" id="fd_ckb_tb_1" value="1" checked>Mais vendidos</label></div>
            <div class="fd-opc-busca"><label for="fd_ckb_tb_2"><input type="radio" class='fd-ckb-tipo-busca' name="fd_ckb_tipo_busca" id="fd_ckb_tb_2" value="2">Palavra-chave</label></div>
            <div class="fd-opc-busca"><label for="fd_ckb_tb_3"><input type="radio" class='fd-ckb-tipo-busca' name="fd_ckb_tipo_busca" id="fd_ckb_tb_3" value="3">Categoria</label></div>
            <div class="fd-opc-busca"><label for="fd_ckb_tb_4"><input type="radio" class='fd-ckb-tipo-busca' name="fd_ckb_tipo_busca" id="fd_ckb_tb_4" value="4">Loja</label></div>
        </div>

        <div class="fd-sort-opt-box fd-pull-left">
            <div class="fd-opc-subtitulo">Ordenar por:</div>
            <div class="fd-opt-div"><input type="radio" class="fd-sort-opt" name="fd-sort-opt" id="fd-sort-opt-avaliacao" value="1" checked="checked"><label for="fd-sort-opt-avaliacao"> Melhor avaliação (Padrão)</label></div>
            <div class="fd-opt-div"><input type="radio" class="fd-sort-opt" name="fd-sort-opt" id="fd-sort-opt-preco" value="2"><label for="fd-sort-opt-preco"> Preço</label></div>
        </div>

        <!-- Form URL Parametros -->
        <table class="form-table">
            <tbody>
            <tr>
                <th scope="row">Categorias</th>
                <td>
                    <select id="fd_categoria" class="fd-filtros fd_ckb_tb_2_filtro fd_ckb_tb_3_filtro fd_ckb_tb_4_filtro">
                        <option value="">Selecione a categoria</option>
						<?php
						foreach ( $this->fd_getCategorias() as $categoria ):
							// TODO ver Cats Qtd
							?>
                            <option value="<?php echo esc_attr( $categoria->id ); ?>"><?php echo esc_html( $categoria->name ); ?></option>
							<?php
						endforeach;
						?>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row">Lojas/Anunciantes</th>
                <td>
                    <select id="fd_loja" class="fd-filtros fd_ckb_tb_1_filtro fd_ckb_tb_2_filtro fd_ckb_tb_3_filtro fd_ckb_tb_4_filtro">
                        <option value="">Selecione a loja</option>
						<?php foreach ( $this->fd_getLojas() as $loja ): ?>
                            <option
                                    value="<?php echo esc_attr( $loja->id ); ?>"><?php echo esc_html( $loja->name ); ?></option>
						<?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row">Palavra-chave</th>
                <td>
                    <input id="fd_palavra-chave" class="fd-filtros fd_ckb_tb_2_filtro" placeholder="Insira a palavra-chave">
                </td>
            </tr>
            </tbody>
        </table>
        <!-- .end -->

        <div class="" style="text-align: right;padding-right: 374px;">
            <input type="button" id="fd_btnLimparFiltros" class="button button-primary fd-btn-red" value="Limpar Filtros">
        </div>

        <p class="submit">
            <input type="button" id="fd_btnGetOffers" class="button button-primary fd-btn-red" value="Buscar Ofertas">
        </p>

        <hr class="fd-hr">

        <div class="fd_offers_preview">
            <!-- Ofertas -->
            <h1>Ofertas<span class="fd-exclamation"></span></h1>

            <!-- Btn Importar -->
            <div class="submit">
                <input type="button" class="button button-primary fd-btn-red fd-btn-importar fd_import" value="Importar para os Produtos (WooCommerce)">
            </div>

            <!-- Consulta Preview -->
            <div class="tablenav top preview_container">

                <div class="alignleft actions bulkactions">

                    <div class="tablenav-pages">
						<span class="displaying-num">Exibindo <?php echo esc_html( $this->get_pagination_offers_number() ); ?>
                            itens</span>
                        <span class="pagination-links">
                            <button class="first-page btns-left btns-pagination" disabled="disabled"><span aria-hidden="true">«</span></button>
                            <button class="previous-page btns-left btns-pagination" disabled="disabled"><span aria-hidden="true">‹</span></button>
                            <span class="paging-input">
                                <span class="tablenav-paging-text"><span class="atual-page"><input class="fd-atual-page-input"></span></span>
                                <span class="tablenav-paging-text"> de <span class="total-pages">3 </span></span>
                            </span>
                            <button class="next-page btns-right btns-pagination"><span aria-hidden="true">›</span></button>
                            <button class="last-page btns-right btns-pagination"><span aria-hidden="true">»</span></button>
                        </span>
                    </div>
                    <br class="clear">
                </div>
                <table class="fd-table wp-list-table widefat fixed striped offer-list">
                    <thead>
                    <tr>
                        <th class="nro"></th>
                        <th id="cb" class="manage-column column-cb check-column fd-check-all" title="Selecionar todos">
                            <label class="screen-reader-text" for="fd-cb-select-all-offers">Select All</label>
                            <input id="fd-cb-select-all-offers" type="checkbox" class="checkbox">
                        </th>
                        <th scope="col" id="fd_import_offers_imagem" class="manage-column column-title column-primary">
                            <span>Imagem</span>
                        </th>
                        <th scope="col" id="fd_import_offers_nome" class="manage-column column-title column-primary">
                            <span>Nome</span>
                        </th>
                        <th scope="col" id="fd_import_offers_valor" class="manage-column column-title column-primary">
                            <span>Valor</span>
                        </th>
                        <th scope="col" id="fd_import_offers_link" class="manage-column column-title column-primary">
                            <span>Link</span>
                        </th>
                        <th scope="col" id="fd_import_offers_loja" class="manage-column column-title column-primary">
                            <span>Categoria</span>
                        </th>
                        <th scope="col" id="fd_import_offers_loja" class="manage-column column-title column-primary">
                            <span>Loja</span>
                        </th>
                    </tr>
                    </thead>

                    <tbody id="fd_offers_list"></tbody>
                </table>
                <div class="alignleft actions bulkactions">

                    <div class="tablenav-pages">
						<span class="displaying-num">Exibindo <?php echo esc_html( $this->get_pagination_offers_number() ); ?>
                            itens</span>
                        <span class="pagination-links">
                            <button class="first-page btns-left btns-pagination" disabled="disabled"><span aria-hidden="true">«</span></button>
                            <button class="previous-page btns-left btns-pagination" disabled="disabled"><span aria-hidden="true">‹</span></button>
                            <span class="paging-input">
                                <span class="tablenav-paging-text"><span class="atual-page"><input class="fd-atual-page-input"></span></span>
                                <span class="tablenav-paging-text"> de <span class="total-pages">3 </span></span>
                            </span>
                            <button class="next-page btns-right btns-pagination"><span aria-hidden="true">›</span></button>
                            <button class="last-page btns-right btns-pagination"><span aria-hidden="true">»</span></button>
                        </span>
                    </div>
                    <br class="clear">
                </div>
                <!-- .end -->
            </div>

            <!-- Btn Importar -->
            <div class="submit">
                <input type="button" class="button button-primary fd-btn-red fd-btn-importar fd_import" value="Importar para os Produtos (WooCommerce)">
            </div>

            <!-- Mustache tpl-->
            <script id="fd_mustache_offers_list" type="x-tmpl-mustache">
             <tr>
                <td>{{counter}}</td>
                <td scope="row" class="check-column">
                <input type="checkbox" name="offersSelected[]" value="{{id}}_{{store.id}}">
                </td>
                <td class="column-primary"><img src="{{thumbnail}}"/></td>
                <td class="title column-primary"><strong>{{name}}</strong></td>
                <td class="column-primary">R$ {{price}}</td>
                <td class="column-primary"><a href="{{link}}" target="_blank">Ver produto</a></td>
                <td class="column-primary fd-import-cats">
                {{#categoryOverride}}
                <div class="fd-cursor-help" title="Essa categoria será substituída">
                    <div><del>{{categoryOverride.lomadeeCat}}</del></div>
                    <div class="fd-arrow"><div class="fd-arrowtail"></div><div class="fd-arrowhead"></div></div>
                    <div><ins>{{categoryOverride.wcCat}}</ins></div>
                </div>
                {{/categoryOverride}}
                {{^categoryOverride}}
                    <div>{{category.name}}</div>
                {{/categoryOverride}}
                </td>
                <td class="column-primary">{{store.name}}</td>
            </tr>
            </script>
            <!-- .end mustache -->
        </div>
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
        </div>
        <!-- .end loading -->
		<?php
	}
}
