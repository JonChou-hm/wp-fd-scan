<?php
/**
 * Shared illustrated-guide helpers. Copied into each plugin with a unique prefix
 * (pkcut_ui_yardim_ is replaced at build time) so two Eklentim plugins never clash.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'pkcut_ui_yardim_tr' ) ) {
	function pkcut_ui_yardim_tr() {
		$l = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
		$d = (string) apply_filters( 'pkcut_ui_yardim_dil', '' );
		if ( 'tr' === $d ) return true;
		if ( 'en' === $d ) return false;
		return strpos( (string) $l, 'tr' ) === 0;
	}
	function pkcut_ui_yardim_t( $en, $tr ) { return pkcut_ui_yardim_tr() ? $tr : $en; }

	/* Mini screen mockups: one per step type. Pure SVG, theme-neutral. */
	function pkcut_ui_yardim_svg( $kind ) {
		$a = '#2271b1'; $g = '#dcdcde'; $d = '#50575e'; $ok = '#00a32a';
		$frame = '<rect x="1" y="1" width="238" height="138" rx="10" fill="#fff" stroke="' . $g . '" stroke-width="2"/>'
			. '<rect x="1" y="1" width="238" height="20" rx="10" fill="#f0f0f1"/><circle cx="14" cy="11" r="3" fill="#d63638"/><circle cx="24" cy="11" r="3" fill="#dba617"/><circle cx="34" cy="11" r="3" fill="' . $ok . '"/>';
		$side = '<rect x="1" y="21" width="52" height="118" fill="#1d2327"/>';
		$b = '';
		switch ( $kind ) {
			case 'menu':
				$b = $side;
				for ( $i = 0; $i < 6; $i++ ) $b .= '<rect x="9" y="' . ( 32 + $i * 16 ) . '" width="36" height="6" rx="3" fill="' . ( $i === 3 ? $a : '#50575e' ) . '"/>';
				$b .= '<path d="M58 83 l14 -6 v12 z" fill="' . $a . '"/><rect x="78" y="40" width="140" height="10" rx="4" fill="' . $g . '"/><rect x="78" y="60" width="100" height="8" rx="4" fill="' . $g . '"/>';
				break;
			case 'form':
				$b = $side;
				for ( $i = 0; $i < 3; $i++ ) { $y = 36 + $i * 30; $b .= '<rect x="66" y="' . $y . '" width="50" height="7" rx="3" fill="' . $d . '"/><rect x="124" y="' . ( $y - 5 ) . '" width="100" height="18" rx="4" fill="#fff" stroke="' . ( $i === 1 ? $a : $g ) . '" stroke-width="2"/>'; }
				$b .= '<rect x="124" y="120" width="56" height="14" rx="4" fill="' . $a . '"/>';
				break;
			case 'plug':
				$b = '<rect x="20" y="50" width="70" height="50" rx="8" fill="#f6f7f7" stroke="' . $g . '" stroke-width="2"/><text x="55" y="80" font-size="11" text-anchor="middle" fill="' . $d . '" font-family="sans-serif">API</text>'
					. '<rect x="150" y="50" width="70" height="50" rx="8" fill="#f0f6fc" stroke="' . $a . '" stroke-width="2"/><text x="185" y="80" font-size="11" text-anchor="middle" fill="' . $a . '" font-family="sans-serif">WP</text>'
					. '<path d="M92 75 H148" stroke="' . $ok . '" stroke-width="3" stroke-dasharray="6 4"/><circle cx="120" cy="75" r="9" fill="' . $ok . '"/><path d="M116 75 l3 3 l5 -6" stroke="#fff" stroke-width="2" fill="none"/>';
				break;
			case 'list':
				for ( $i = 0; $i < 5; $i++ ) { $y = 32 + $i * 21; $done = $i < 2;
					$b .= '<rect x="14" y="' . $y . '" width="212" height="16" rx="4" fill="' . ( $done ? '#edfaef' : '#f6f7f7' ) . '"/><rect x="20" y="' . ( $y + 3 ) . '" width="10" height="10" rx="2" fill="' . ( $done ? $ok : '#fff' ) . '" stroke="' . ( $done ? $ok : $g ) . '"/>'
						. '<rect x="38" y="' . ( $y + 5 ) . '" width="' . ( 90 + ( $i * 17 ) % 50 ) . '" height="6" rx="3" fill="' . $d . '" opacity=".6"/><rect x="190" y="' . ( $y + 4 ) . '" width="28" height="8" rx="3" fill="' . $a . '" opacity=".8"/>'; }
				break;
			case 'stock':
				$h = array( 50, 80, 35, 95, 65 );
				foreach ( $h as $i => $v ) $b .= '<rect x="' . ( 30 + $i * 38 ) . '" y="' . ( 128 - $v ) . '" width="24" height="' . $v . '" rx="3" fill="' . ( $i === 3 ? $a : '#c3c4c7' ) . '"/>';
				$b .= '<path d="M20 128 H224" stroke="' . $g . '" stroke-width="2"/>';
				break;
			case 'users':
				for ( $i = 0; $i < 3; $i++ ) { $x = 40 + $i * 70; $b .= '<circle cx="' . $x . '" cy="60" r="16" fill="' . ( $i === 0 ? $a : '#c3c4c7' ) . '"/><rect x="' . ( $x - 24 ) . '" y="82" width="48" height="24" rx="12" fill="' . ( $i === 0 ? $a : '#c3c4c7' ) . '" opacity=".7"/><rect x="' . ( $x - 20 ) . '" y="114" width="40" height="10" rx="5" fill="' . ( $i === 0 ? $ok : $g ) . '"/>'; }
				break;
			case 'widget':
				$b = '<rect x="14" y="30" width="150" height="10" rx="4" fill="' . $g . '"/><rect x="14" y="48" width="120" height="8" rx="4" fill="' . $g . '"/><rect x="14" y="64" width="135" height="8" rx="4" fill="' . $g . '"/>'
					. '<circle cx="214" cy="92" r="13" fill="' . $a . '"/><path d="M208 92 a6 6 0 1 0 6 -6" stroke="#fff" stroke-width="2" fill="none"/><path d="M214 84 v3" stroke="#fff" stroke-width="2"/>'
					. '<circle cx="214" cy="122" r="10" fill="#1d2327"/><path d="M216 116 a7 7 0 1 0 4 10 a5 5 0 0 1 -4 -10z" fill="#f0c33c"/>'
					. '<path d="M194 92 v30" stroke="' . $ok . '" stroke-width="2" stroke-dasharray="3 3"/><text x="186" y="110" font-size="12" fill="' . $ok . '" text-anchor="end" font-family="sans-serif">↕</text>';
				break;
			case 'dark':
				$b = '<rect x="10" y="28" width="105" height="104" rx="6" fill="#fff" stroke="' . $g . '"/><rect x="125" y="28" width="105" height="104" rx="6" fill="#1d2327"/>';
				for ( $i = 0; $i < 4; $i++ ) { $b .= '<rect x="20" y="' . ( 42 + $i * 18 ) . '" width="' . ( 80 - $i * 10 ) . '" height="7" rx="3" fill="#c3c4c7"/><rect x="135" y="' . ( 42 + $i * 18 ) . '" width="' . ( 80 - $i * 10 ) . '" height="7" rx="3" fill="#50575e"/>'; }
				$b .= '<path d="M112 80 h16 m-5 -5 l5 5 l-5 5" stroke="' . $a . '" stroke-width="2" fill="none"/>';
				break;
			case 'request':
				$b = '<rect x="30" y="34" width="180" height="78" rx="10" fill="#f0f6fc" stroke="' . $a . '" stroke-width="2"/><path d="M60 112 l-6 16 l20 -16" fill="#f0f6fc" stroke="' . $a . '" stroke-width="2"/>'
					. '<rect x="48" y="50" width="120" height="8" rx="4" fill="' . $a . '" opacity=".7"/><rect x="48" y="66" width="144" height="7" rx="3" fill="' . $d . '" opacity=".5"/><rect x="48" y="80" width="100" height="7" rx="3" fill="' . $d . '" opacity=".5"/><text x="196" y="102" font-size="20" fill="' . $a . '" text-anchor="end" font-family="sans-serif">+</text>';
				break;
		}
		return '<svg viewBox="0 0 240 140" width="240" height="140" role="img" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">' . $frame . $b . '</svg>';
	}

	/* Renders a step-by-step illustrated guide. $steps = [ [kind, title, text], ... ] */
	function pkcut_ui_yardim_guide( $title, $intro, $steps, $actions = array() ) {
		echo '<div class="kup-guide">';
		echo '<h2>' . esc_html( $title ) . '</h2><p class="g-intro">' . esc_html( $intro ) . '</p><ol>';
		foreach ( $steps as $i => $s ) {
			echo '<li>' . wp_kses( pkcut_ui_yardim_svg( $s[0] ), pkcut_ui_allowed_html() ) . '<h3><span class="g-n">' . absint( $i + 1 ) . '</span>' . esc_html( $s[1] ) . '</h3><p>' . esc_html( $s[2] ) . '</p></li>';
		}
		echo '</ol>';
		if ( $actions ) {
			echo '<div class="g-act"><p><b>' . esc_html( $actions['title'] ) . '</b><br>' . esc_html( $actions['text'] ) . '</p>';
			foreach ( $actions['buttons'] as $btn ) echo '<a class="button' . ( ! empty( $btn[2] ) ? ' button-primary' : '' ) . '" href="' . esc_url( $btn[1] ) . '">' . esc_html( $btn[0] ) . '</a>';
			echo '</div>';
		}
		echo '</div>';
	}
}

/* Kesim Panosu: illustrated guide + support / integration request */
function pkcut_ui_rehber_sayfa() {
	$t = 'pkcut_ui_yardim_t';
	$base    = admin_url( 'admin.php?page=pkcut-kesim-panosu' );
	$steps = array(
		array( 'menu', $t( 'Open the board', 'Panoyu açın' ), $t( 'With WooCommerce active, a "Kesim Panosu" item appears in the admin menu. Everything is managed from its tabs.', 'WooCommerce etkinken yönetim menüsünde "Kesim Panosu" görünür. Her şey bu sayfanın sekmelerinden yönetilir.' ) ),
		array( 'form', $t( 'Fill the product cards', 'Ürün kartlarını doldurun' ), $t( 'In "Product cards", enter each product\'s cut parts, sizes and material once. The board uses this recipe for every order.', '"Ürün kartları" sekmesinde her ürünün kesim parçalarını, ölçülerini ve malzemesini bir kez girin. Pano her siparişte bu tarifi kullanır.' ) ),
		array( 'list', $t( 'Cut from one list', 'Tek listeden kesin' ), $t( 'The cut list merges all channels and totals pieces by product and size. Tick lines as they are cut, follow production stages and print the sheet for the workshop.', 'Kesim listesi tüm kanalları birleştirir, parçaları ürün ve ölçüye göre toplar. Kesileni işaretleyin, üretim aşamalarını izleyin, atölye için yazdırın.' ) ),
		array( 'stock', $t( 'Reuse ready stock', 'Hazır stoğu kullanın' ), $t( 'Pieces left from cancelled orders and ready stock are counted automatically, so the list only asks you to cut what is really missing.', 'İptalden kalan parçalar ve hazır stok otomatik sayılır; liste yalnızca gerçekten eksik olanı kesmenizi ister.' ) ),
	);
	$buttons = array();
	$buttons[] = array( $t( 'Email support@plugkind.com', 'E-posta: support@plugkind.com' ), 'mailto:support@plugkind.com' );
	$buttons[] = array( $t( 'Go to settings', 'Ayarlara git' ), $base . '&tab=ekayarlar' );
	$buttons[] = array( $t( 'Explore Pro features', 'Pro özelliklerini incele' ), 'https://plugkind.com/#plugins:~:text=Production%20cut%20list%20for%20WooCommerce%20makers' );
	pkcut_ui_yardim_guide(
		$t( 'How the Production & Cut Board works', 'Kesim ve Üretim Panosu nasıl çalışır' ),
		$t( 'Four steps from first install to a printed cut sheet. Most shops are ready in 15 minutes.', 'Kurulumdan yazdırılmış kesim listesine dört adım. Çoğu mağaza 15 dakikada hazır olur.' ),
		$steps,
		array(
			'title'   => $t( 'Need another marketplace or platform?', 'Başka bir pazaryeri veya platform mu lazım?' ),
			'text'    => $t( 'Tell us which store, marketplace or e-commerce platform you sell on. Requests decide which integration we build next.', 'Hangi mağaza, pazaryeri veya e-ticaret platformunda sattığınızı yazın. Sıradaki entegrasyonu gelen istekler belirler.' ),
			'buttons' => $buttons,
		)
	);
	pkcut_ui_rehber_detay();
	pkcut_ui_birlikte();
}

/* Works well together: other Plugkind plugins for wider jobs (each one also works on its own). */
function pkcut_ui_birlikte() {
	$t = 'pkcut_ui_yardim_t';
	$items = array(
		array( $t( 'Quote pages (individual & wholesale)', 'Teklif sayfaları (bireysel ve toplu)' ), $t( 'Custom-size and wholesale quote requests; an accepted quote becomes a WooCommerce order and lands on this board automatically.', 'Özel ölçü ve toplu teklif talepleri; kabul edilen teklif WooCommerce siparişi olur ve bu panoya kendiliğinden düşer.' ) ),
		array( $t( 'Recently Viewed & Dark Mode', 'Son Bakılanlar ve Karanlık Mod' ), $t( 'Brings visitors back to the products they looked at.', 'Ziyaretçiyi baktığı ürünlere geri getirir.' ) ),
		array( $t( 'Campaigns & Coupons', 'Kampanya ve Kupon' ), $t( 'Cart discounts, gift products, bundles and a coupon wallet.', 'Sepette indirim, hediye ürün, birlikte al ve kupon cüzdanı.' ) ),
	);
	$h = '<div class="kup-birlikte" style="margin-top:22px;padding:16px 18px;background:#fff;border:1px solid #dcdcde;border-radius:10px"><h2 style="margin-top:0">' . esc_html( $t( 'Works well together', 'Birlikte iyi çalışır' ) ) . '</h2><p>' . esc_html( $t( 'For extra features and wider jobs you can also add these. Each one works on its own; together they connect through WooCommerce orders.', 'Ek özellik ve kapsamlı işler için şunları da ekleyebilirsiniz. Her biri tek başına çalışır; birlikte kurulunca WooCommerce siparişleri üzerinden bağlanır.' ) ) . '</p><ul style="list-style:disc;margin-left:20px">';
	foreach ( $items as $i ) $h .= '<li><b>' . esc_html( $i[0] ) . '</b> — ' . esc_html( $i[1] ) . '</li>';
	$h .= '</ul><p><a class="button" href="https://plugkind.com/" target="_blank" rel="noopener">' . esc_html( $t( 'See all at plugkind.com ↗', 'Hepsi plugkind.com’da ↗' ) ) . '</a></p></div>';
	echo wp_kses( $h, pkcut_ui_allowed_html() );
}

/* Detailed, tab-by-tab usage manual (collapsible). $sections = [ [title, [line, line...]], ... ] */
function pkcut_ui_yardim_detay( $title, $sections ) {
	echo '<div class="kup-detay">';
	echo '<h2>' . esc_html( $title ) . '</h2>';
	echo '<p class="kup-ara"><button type="button" class="button pkcut-toggle-guide">' . esc_html( pkcut_ui_yardim_t( 'Open / close all', 'Tümünü aç / kapat' ) ) . '</button></p>';
	foreach ( $sections as $s ) {
		echo '<details><summary>' . esc_html( $s[0] ) . '</summary><ul>';
		foreach ( $s[1] as $line ) echo '<li>' . wp_kses( $line, array( 'b' => array(), 'code' => array() ) ) . '</li>';
		echo '</ul></details>';
	}
	echo '</div>';
}

function pkcut_ui_rehber_detay() {
	$t = 'pkcut_ui_yardim_t';
	$s = array(
		array( $t( '1. Before you start — requirements', '1. Başlamadan önce — gerekenler' ), array(
			$t( 'WordPress 6.0+, PHP 7.4+ and an active <b>WooCommerce</b>. The board will not open without WooCommerce.', 'WordPress 6.0+, PHP 7.4+ ve etkin <b>WooCommerce</b>. WooCommerce olmadan pano açılmaz.' ),
		) ),
		array( $t( '2. Product cards (sizes / material)', '2. Ürün kartları (ölçü / malzeme)' ), array(
			$t( 'Open the <b>Product cards</b> tab. Every WooCommerce product is listed; use "Search / filter" to find one by name or SKU.', '<b>Ürün kartları</b> sekmesini açın. Tüm WooCommerce ürünleri listelenir; "Ürün ara / filtrele" ile ad veya stok koduyla bulun.' ),
			$t( 'For each product write the <b>cut sizes</b> (each part, its size and how many per unit) and the <b>material</b>.', 'Her ürün için <b>kesim ölçülerini</b> (her parça, ölçüsü ve bir üründe kaç adet olduğu) ve <b>malzemeyi</b> yazın.' ),
			$t( 'Variations (size, colour) can have their own recipe. If a variation is left empty, the parent product\'s recipe is used.', 'Varyasyonların (ölçü, renk) kendi tarifi olabilir. Varyasyon boş bırakılırsa ana ürünün tarifi kullanılır.' ),
			$t( 'You fill a card <b>once</b>. From then on every order of that product, from any channel, is turned into parts automatically.', 'Kartı <b>bir kez</b> doldurursunuz. Sonrasında o ürünün her siparişi, hangi kanaldan gelirse gelsin, otomatik parçalara çevrilir.' ),
			$t( 'A product without a card still appears in the cut list, marked "size or material missing", so nothing is lost.', 'Kartı olmayan ürün yine kesim listesinde görünür, "ölçü veya malzeme eksik" uyarısıyla; hiçbir sipariş kaybolmaz.' ),
		) ),
		array( $t( '5. Cut list — daily work', '5. Kesim listesi — günlük kullanım' ), array(
			$t( 'The first tab merges all channels. Pieces are <b>totalled by product and size</b>, so you cut 40 identical parts at once instead of order by order.', 'İlk sekme tüm kanalları birleştirir. Parçalar <b>ürün ve ölçüye göre toplanır</b>; sipariş sipariş değil, 40 aynı parçayı tek seferde kesersiniz.' ),
			$t( 'Each line shows the channel letter (site, Trendyol, Amazon…), order number and quantity. Open "Product / order details" to see which orders a total comes from.', 'Her satırda kanal harfi (site, Trendyol, Amazon…), sipariş numarası ve adet görünür. Toplamın hangi siparişlerden geldiğini "Ürün / sipariş ayrıntıları"nda görün.' ),
			$t( 'Tick a part or a whole line when it is cut. Progress is saved instantly and staff on other devices see it too.', 'Kesilen parçayı veya satırı işaretleyin. İlerleme anında kaydedilir; başka cihazdaki çalışanlar da görür.' ),
			$t( 'You can change a quantity on the line (e.g. cut 2 spares). Use "+ Extra stock cut" to cut for stock without an order.', 'Satırdaki adedi değiştirebilirsiniz (ör. 2 yedek kesmek). Siparişsiz stok için "+ Ek stok kesim"i kullanın.' ),
			$t( 'Use "+ Add product from another channel" for a phone or shop order that is not in any system yet.', 'Henüz hiçbir sistemde olmayan telefon veya mağaza siparişi için "+ Diğer kanaldan ürün ekle"yi kullanın.' ),
			$t( 'Print with your browser (Ctrl+P / Cmd+P). The page has a clean print layout for the workshop wall.', 'Tarayıcıdan yazdırın (Ctrl+P / Cmd+P). Sayfa atölye panosu için sade bir baskı düzenine geçer.' ),
		) ),
		array( $t( '6. Production stages and packing', '6. Üretim aşamaları ve paketleme' ), array(
			$t( 'In <b>Settings → Extra settings</b> choose your stages (e.g. welding, paint, packing). They appear on each cut card.', '<b>Ayarlar → Ek ayarlar</b>\'da aşamalarınızı seçin (ör. kaynak, boya, paketleme). Her kesim kartında görünürler.' ),
			$t( '"Keep stage marks required" off: one button completes production and packing. On: every stage must be ticked first.', '"Aşama işaretlerini zorunlu tut" kapalıyken tek düğme üretimi ve paketlemeyi tamamlar. Açıkken önce her aşama işaretlenmelidir.' ),
			$t( 'The "Production and packing" list on the same page shows every open order with its cut status, so you know what can be shipped.', 'Aynı sayfadaki "Üretim ve paketleme" listesi açık siparişleri kesim durumuyla gösterir; neyin kargoya hazır olduğunu bilirsiniz.' ),
		) ),
		array( $t( '7. Stock: ready products and cancelled cuts', '7. Stok: hazır ürünler ve iptalden kalan kesimler' ), array(
			$t( 'When an order is cancelled after cutting, its parts go to <b>Stocks</b> instead of being wasted.', 'Kesimden sonra iptal edilen siparişin parçaları boşa gitmez, <b>Stoklar</b>\'a geçer.' ),
			$t( 'Use "+ Add surplus cut / produced stock" for anything you made ahead.', 'Önceden ürettiğiniz her şey için "+ Fazla kesim / üretilmiş stok ekle"yi kullanın.' ),
			$t( 'New orders use stock first; the cut list only asks for what is really missing. The tab title shows how many cancelled cuts are available.', 'Yeni siparişler önce stoğu kullanır; kesim listesi yalnızca gerçekten eksik olanı ister. Sekme başlığında kullanılabilir iptal kesimi sayısı görünür.' ),
			$t( 'Similar products (same parts, size and material) can share stock. Set this in <b>Cut stock matches → Similar products</b>.', 'Aynı parça, ölçü ve malzemedeki benzer ürünler stoğu paylaşabilir. Bunu <b>Kesim stoğu eşleşmeleri → Benzer ürünler</b>\'de ayarlayın.' ),
			$t( 'Every change is kept in "Stock movement history". Use "Reduce / remove from stock" for damaged pieces.', 'Her hareket "Stok hareket geçmişi"nde tutulur. Hasarlı parçalar için "Stoktan eksilt / kaldır"ı kullanın.' ),
		) ),
		array( $t( '8. Custom orders and quotes', '8. Özel sipariş ve teklifler' ), array(
			$t( 'The <b>Custom order / quote</b> tab records made-to-measure jobs, showroom sales and quotes: customer, delivery details and optional cut sizes.', '<b>Özel sipariş / teklif</b> sekmesi ölçüye özel işleri, mağaza satışlarını ve teklifleri kaydeder: müşteri, teslimat bilgisi ve isteğe bağlı kesim ölçüleri.' ),
			$t( 'Once confirmed, the job joins the cut list like any other order. Payment needs administrator approval.', 'Onaylanan iş diğer siparişler gibi kesim listesine girer. Ödeme yönetici onayı ister.' ),
		) ),
		array( $t( '10. Problems and quick fixes', '10. Sorunlar ve hızlı çözümler' ), array(
			$t( '<b>An order is missing:</b> check its status (site: Processing; marketplace: not shipped yet), then press "Update orders".', '<b>Bir sipariş görünmüyor:</b> durumuna bakın (site: İşleniyor; pazaryeri: henüz kargolanmamış), sonra "Siparişleri güncelle"ye basın.' ),
			$t( '<b>"Size or material missing":</b> fill that product\'s card, or match the marketplace listing to the right product.', '<b>"Ölçü veya malzeme eksik":</b> o ürünün kartını doldurun ya da pazaryeri ilanını doğru ürünle eşleştirin.' ),
		) ),
	);
	pkcut_ui_yardim_detay( $t( 'Detailed user manual', 'Ayrıntılı kullanım kılavuzu' ), $s );
}

