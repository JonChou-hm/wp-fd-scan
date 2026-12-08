<?php
//Bu dosya doğrudan çağrılırsa iptal edin.
if ( ! defined( 'WPINC' ) ) {
	die;
}
/**
 * Şablon Seçimi ve Kargo Teslimat Süresi Seçimi Sekmesi
 *
 * @package    entego-n11
 * @subpackage entego-n11\admin\partials/help
 */

?>
<h3><?php esc_html_e( 'Şablon Seçimi ve Kargo Teslimat Süresi', 'entego-n11' ); ?></h3>
<p>
	<?php
	printf(
		__( 'Şablonlar nedir ne için kullanılır daha detaylı bilgi alabilmeniz için tıklayınız. <a href="%1$s" target="_blank">Şablon Nedir ?</a>', 'entego-n11' ),
		'https://www.n11.com/genel/satici-yardim-ek-hizmetler-116068509/'
	);
	?>
</p>
<p>
	<?php printf(
		__( 'API Anahtarınızı ve API Şifrenizi kayıt edip onayladıkdan sonra <a href="%1$s" target="_blank">Ayarlar sayfasında</a> şablonlarınız listelenicektir. Listeden isteğinize göre bir şablon seçerek devam edebilirsiniz.', 'entego-n11' ),
		get_admin_url().'admin.php?page=entego_n11_ayarlar'
	); 
	?>
</p>
<p>
	<?php esc_html_e( 'Ürünleriniz N11\'e gönderilirken sizin belirlediğiniz kargo teslimat süresi ile gönderilir. Bu süreyi istediğiniz her zaman değiştirebilirsiniz. Kargo teslimat süresini Entego Ayarlar sayfasından kayıt etmeniz gerekmektedir.', 'entego-n11' ); ?>
</p>
<p>
	<?php esc_html_e( 'Dikkat etmeniz gereken önemli olan husus şudur ki bu süre yeni kullanıcılar için en az 2 gün olarak belirlenmiştir.', 'entego-n11' ); ?>
</p>
<p>
	<?php esc_html_e( 'Diğer bilgiler için diğer sekmeleride ziyaret edebilirsiniz.', 'entego-n11' ); ?>
</p>
