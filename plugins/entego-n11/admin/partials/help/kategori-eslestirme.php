<?php
//Bu dosya doğrudan çağrılırsa iptal edin.
if ( ! defined( 'WPINC' ) ) {
	die;
}
/**
 * Kategori Eşleştirme Sekmesi
 *
 * @package    entego-n11
 * @subpackage entego-n11\admin\partials/help
 */
?>
<h3><?php esc_html_e( 'Kategori Eşleştirme', 'entego-n11' ); ?></h3>
<p>
	<?php esc_html_e( 'WooCommerce üzerindeki ürünlerinizin N11\'deki karşılığını seçmeslisinizki ürünleriniz bu eşleştirmlere göre gönderilir.', 'entego-n11' ); ?>
</p>
<p>
	<?php printf(
		__( 'N11 Kategori Eşletirme sayfasından toplu olarak belli kategori içersindeki ürünlere eşletirmlerinizi yapabilirsiniz. <a href="%1$s" target="_blank">N11 Kategoriler Sayfası</a>', 'entego-n11' ),
		get_admin_url().'admin.php?page=entego_n11_kategoriler'
	); 
	?>
</p>
<p>
	<?php esc_html_e( 'Ürünlerinize ve kategorilerinize özel n11 kategori önerme sistemi sayesinde ürünlerinize uygun olan kategorileri seçmelisiniz.', 'entego-n11' ); ?>
</p>
<p>
	<?php esc_html_e( 'Ayrıca her ürünün sayfasından da bu eşleştirmeyi yapabilirsiniz.', 'entego-n11' ); ?>
</p>
