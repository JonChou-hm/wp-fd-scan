<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FdCouponsPage extends Fd_Pages {

	public function __construct() {
		parent::__construct();

		if ( class_exists( 'WooCommerce' ) && $this->getSourceID() ) {
			add_action( 'admin_menu', array( $this, 'fd_add_admin_submenu_page' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'fd_add_page_scripts' ) );
		}
	}

	public function fd_add_admin_submenu_page() {
		add_submenu_page( FASTDEE_SLUG, 'Consultar Cupons', 'Consultar Cupons', 'manage_options', 'fastdee_cupons', array(
			$this,
			'fd_submenu_page_callback'
		) );
	}

	public function fd_add_page_scripts() {
		if ( get_current_screen()->id === 'fastdee_page_fastdee_cupons' ) {
			wp_enqueue_script( 'pt-select2-js', '///cdnjs.cloudflare.com/ajax/libs/select2/4.0.0/js/i18n/pt-BR.js', array( 'jquery' ) );
//			wp_enqueue_script( 'fd-import-coupons-script', FASTDEE_URL . '/assets/js/coupons-page.js', 'jquery' );
			wp_enqueue_style( 'fd-import-coupons-styles', FASTDEE_URL . '/assets/css/coupons-page.css' );
		}
	}

	private function fd_getCouponsCategorias() {
		$strRetorno = $this->getLomadeAccess()->findCupons( alv2::_COUPON_CATEGORIES );
		$arrRetorno = json_decode( $strRetorno );

		if ( $arrRetorno && property_exists( $arrRetorno, 'requestInfo' ) && $arrRetorno->requestInfo->message === 'SUCCESS' ) {
			$arrCategories = $arrRetorno->categories;

			usort( $arrCategories, function ( $a, $b ) {
				return strcmp( $a->name, $b->name );
			} );

			return $arrCategories;
		}

		return array(
			(object) array(
				'id'   => '0',
				'name' => 'Erro ao buscar categorias. Recarregue a página e tente novamente.'
			)
		);
	}

	private function fd_getCouponLojas() {
		$strRetorno = $this->getLomadeAccess()->findCupons( alv2::_COUPON_STORE );
		$arrRetorno = json_decode( $strRetorno );

		if ( $arrRetorno && property_exists( $arrRetorno, 'requestInfo' ) && $arrRetorno->requestInfo->message === 'SUCCESS' ) {
			$arrCategories = $arrRetorno->stores;

			usort( $arrCategories, function ( $a, $b ) {
				return strcmp( $a->name, $b->name );
			} );

			return $arrCategories;
		}

		return array(
			(object) array(
				'id'   => '0',
				'name' => 'Erro ao buscar lojas. Recarregue a página e tente novamente.'
			)
		);
	}

	public function fd_submenu_page_callback() {
		$nonce = wp_create_nonce( '_nonce_fd_import_coupons_ldk184' );
		$this->fd_header();
		?>

		<input type="hidden" id="fd_import_nonce" value="<?php echo esc_attr( $nonce ) ?>">
		<input type="hidden" id="fd_total_per_page"
		       value="<?php echo esc_html( $this->get_pagination_offers_number() ); ?>">
		<input type="hidden" id="fd-last-page" value="1">

		<h2>Cupons da Lomadee</h2>

		<!-- Form URL Parametros -->
		<table class="form-table">
			<tbody>
			<tr>
				<th scope="row">Categorias</th>
				<td>
					<select id="fd_categoria" class="fd-filtros">
						<option value="">Selecione a categoria</option>
						<?php
						foreach ( $this->fd_getCouponsCategorias() as $categoria ):
							?>
							<option
								value="<?php echo esc_attr( $categoria->id ); ?>"><?php echo esc_html( $categoria->name ); ?></option>
							<?php
						endforeach;
						?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row">Lojas/Anunciantes</th>
				<td>
					<select id="fd_loja" class="fd-filtros">
						<option value="">Selecione a loja</option>
						<?php foreach ( $this->fd_getCouponLojas() as $loja ): ?>
							<option
								value="<?php echo esc_attr( $loja->id ); ?>"><?php echo esc_html( $loja->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row">Palavra-chave</th>
				<td>
					<input id="fd_palavra_chave" class="fd-filtros" placeholder="Insira a palavra-chave">
				</td>
			</tr>
			</tbody>
		</table>
		<!-- .end -->

		<p class="submit">
			<input type="button" id="fd_btnGetCoupons" class="button button-primary fd-btn-red" value="Buscar Cupons">
		</p>

		<hr class="fd-hr">

		<div class="fd_coupons_preview">
			<!-- Ofertas -->
			<h1>Cupons<span class="fd-exclamation"></span></h1>

			<!-- Btn Importar -->
			<!--			<p class="submit">-->
			<!--				<input type="button" id="fd_import" class="button button-primary fd-btn-red fd-btn-importar"-->
			<!--				       value="Importar para os Cupons do Woocomerce">-->
			<!--			</p>-->

			<!-- Consulta Preview -->
			<div class="tablenav top">
				<table class="fd-table wp-list-table widefat fixed striped coupon-list">
					<thead>
					<tr>
						<th class="nro"></th>
						<!--						<th id="cb" class="manage-column column-cb check-column fd-check-all">-->
						<!--							<label class="screen-reader-text" for="fd-cb-select-all-coupons">Select All</label>-->
						<!--							<input id="fd-cb-select-all-coupons" type="checkbox" class="checkbox">-->
						<!--						</th>-->
						<th scope="col" class="manage-column column-title column-primary"><span>Código</span></th>
						<th scope="col" class="manage-column column-title column-primary"><span>Descrição</span></th>
						<th scope="col" class="manage-column column-title column-primary"><span>Desconto</span></th>
						<th scope="col" class="manage-column column-title column-primary"><span>Loja</span></th>
						<th scope="col" class="manage-column column-title column-primary"><span>Categoria</span></th>
						<th scope="col" class="manage-column column-title column-primary"><span>Vigência</span></th>
						<th scope="col" class="manage-column column-title column-primary"><span>Link</span></th>
					</tr>
					</thead>

					<tbody id="fd_coupons_list"></tbody>
				</table>
				<!-- .end -->
			</div>

			<!-- Mustache tpl-->
			<!--			<td scope="row" class="check-column">-->
			<!--				<input type="checkbox" name="couponsSelected[]" value="{{id}}">-->
			<!--				<input type="hidden" name="couponData_{{id}}][counter]" value="{{counter}}">-->
			<!--				<input type="hidden" name="couponData_{{id}}][id]" value="{{id}}">-->
			<!--				<input type="hidden" name="couponData_{{id}}][code]" value="{{code}}">-->
			<!--				<input type="hidden" name="couponData_{{id}}][store]" value="{{store.name}}">-->
			<!--				<input type="hidden" name="couponData_{{id}}][description]" value="{{description}}">-->
			<!--				<input type="hidden" name="couponData_{{id}}][discount]" value="{{discount}}">-->
			<!--				<input type="hidden" name="couponData_{{id}}][vigency]" value="{{vigency}}">-->
			<!--				<input type="hidden" name="couponData_{{id}}][link]" value="{{link}}" class="coupon_link">-->
			<!--			</td>-->
			<script id="fd_mustache_coupons_list" type="x-tmpl-mustache">
             <tr>
                <td class="fd-text-center">{{counter}}</td>
                <td class="title column-title column-primary">{{code}}</td>
                <td class="title column-title column-primary">{{description}}</td>
                <td class="title column-title column-primary">{{discount}}</td>
                <td class="title column-title column-primary">{{store.name}}</td>
                <td class="title column-title column-primary">{{category.name}}</td>
                <td class="title column-title column-primary">{{vigency}}</td>
                <td class="title column-title column-primary fd_coupon_copy_link">
                    <input type="hidden" name="couponData_{{id}}][link]" value="{{link}}" class="coupon_link">
                    Copiar Link<span class="dashicons dashicons-welcome-write-blog"></span>
                </td>
            </tr>


			</script>
			<!-- .end mustache -->
		</div>

		<?php
		$this->fd_echoLoading();
	}
}
