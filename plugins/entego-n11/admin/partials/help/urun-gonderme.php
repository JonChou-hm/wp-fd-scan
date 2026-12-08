<?php
//Bu dosya doğrudan çağrılırsa iptal edin.
if ( ! defined( 'WPINC' ) ) {
	die;
}
/**
 * Ürün Gönderme Sekmesi
 *
 * @package    entego-n11
 * @subpackage entego-n11\admin\patials/help
 */
?>
<h3><?php esc_html_e( 'Ürün Gönderme', 'entego-n11' ); ?></h3>
<p>
	<?php esc_html_e( 'Varsayılan Şablonuzu işaretleyip, Kargo teslimat sürenizi belirtip, Kategori Eşleştirmesini yaptıysanız ve Ürün Özelliklerini  tamamladıysanız artık geriye sadece ürününüzü n11\'e göndermek kalmıştır.', 'entego-n11' ); ?>
</p>
<p>
	<img src="<?php echo ENTN11()->plugin_url() . '/admin/img/tarifler/urun-gonderme-btn.jpg'; ?>" alt="<?php esc_attr_e( 'N11 Ürün Nitelikleri Metabox', 'entego-n11' ); ?>" width="300px" class="aligncenter size-full wp-image-327302" />
</p>
<p>
	<?php esc_html_e( 'Entego Ürün Nitelikleri Menüsünde bulunan yukarıda gördüğünüz buton ilede yapabilirsiniz. Ayrıca aşşağıda göstermiş olduğumuz kısayol ilede yapabilirsiniz.', 'entego-n11' ); ?>
</p>
<p>
	<img src="<?php echo ENTN11()->plugin_url() . '/admin/img/tarifler/urun-gonderme-kisayol.jpg'; ?>" alt="<?php esc_attr_e( 'N11 Ürün Nitelikleri Metabox', 'entego-n11' ); ?>" width="100%" class="aligncenter size-full wp-image-327302" />
</p>