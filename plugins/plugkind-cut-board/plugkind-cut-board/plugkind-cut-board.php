<?php
/**
 * Plugin Name:       Plugkind Cut Board – Production Cut List for WooCommerce
 * Description:       Turns WooCommerce orders into a ready cut list for makers: enter part sizes once, orders arrive, the board totals the pieces to cut. One click marks a cut done.
 * Version:           1.1.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Plugkind
 * Author URI:        https://plugkind.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       plugkind-cut-board
 */
if ( ! defined( 'ABSPATH' ) ) exit;
define( 'PKCUT_VERSION', '1.1.2' );
define( 'PKCUT_PLUGIN_FILE', __FILE__ );
require_once __DIR__ . '/includes/directory.php';


/* Panodaki HTML parçaları için güvenli çıktı: formlar, tablolar ve SVG korunur, betik ve olay öznitelikleri süzülür. */
function pkcut_ui_allowed_html() {
	static $allowed = null;
	if ( null === $allowed ) {
		$common = array( 'class' => true, 'id' => true, 'style' => true, 'title' => true, 'role' => true, 'hidden' => true, 'tabindex' => true, 'lang' => true, 'dir' => true );
		$tags = array( 'a', 'abbr', 'b', 'br', 'button', 'code', 'datalist', 'details', 'div', 'em', 'fieldset', 'form', 'h1', 'h2', 'h3', 'h4', 'hr', 'i', 'img', 'input', 'label', 'legend', 'li', 'nav', 'ol', 'optgroup', 'option', 'p', 'section', 'select', 'small', 'span', 'strong', 'summary', 'table', 'tbody', 'td', 'textarea', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul', 'output', 'progress', 'meter', 'svg', 'g', 'path', 'rect', 'circle', 'line', 'polyline', 'polygon', 'text', 'tspan', 'title', 'defs', 'use' );
		$attrs = array( 'href', 'target', 'rel', 'src', 'srcset', 'sizes', 'alt', 'width', 'height', 'loading', 'decoding', 'action', 'method', 'enctype', 'name', 'value', 'type', 'checked', 'selected', 'disabled', 'readonly', 'required', 'multiple', 'placeholder', 'autocomplete', 'min', 'max', 'step', 'pattern', 'maxlength', 'minlength', 'size', 'rows', 'cols', 'for', 'form', 'list', 'open', 'colspan', 'rowspan', 'scope', 'label', 'inputmode', 'accept', 'novalidate', 'download', 'aria-label', 'aria-hidden', 'aria-current', 'aria-expanded', 'aria-controls', 'aria-describedby', 'viewbox', 'xmlns', 'fill', 'stroke', 'stroke-width', 'stroke-dasharray', 'stroke-linecap', 'stroke-linejoin', 'opacity', 'd', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'points', 'transform', 'font-size', 'font-family', 'font-weight', 'text-anchor', 'preserveaspectratio', 'data-*' );
		$allowed = array();
		foreach ( $tags as $t ) {
			$allowed[ $t ] = $common;
			foreach ( $attrs as $a ) $allowed[ $t ][ $a ] = true;
		}
	}
	return $allowed;
}

/* Site adı ve alan adı (marka yerine) */
if ( ! function_exists( 'pkcut_site_adi' ) ) {
	function pkcut_site_adi() { $n = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ); return $n !== '' ? $n : pkcut_site_host(); }
	function pkcut_site_host() { $h = (string) wp_parse_url( home_url(), PHP_URL_HOST ); return preg_replace( '/^www\./', '', $h ); }
}
require_once __DIR__ . '/includes/yardim.php';
require_once __DIR__ . '/includes/dil.php';
require_once __DIR__ . '/includes/akis.php';
require_once __DIR__ . '/includes/bildirim.php';
register_deactivation_hook( __FILE__, function () { foreach ( array( 'pkcut_notify_tick', 'pkcut_notify_soon', 'pkcut_flow_tick' ) as $h ) wp_clear_scheduled_hook( $h ); } );
if ( ! function_exists( 'pkcut_google_cfg' ) ) {
	/* Google ile giriş: Ayarlar'da istemci kimliği/sırrı girilirse açılır. */
	function pkcut_google_cfg() { $o = (array) get_option( 'pkcut_google_credentials', array() ); return array( 'client_id' => trim( (string) ( $o['client_id'] ?? '' ) ), 'client_secret' => trim( (string) ( $o['client_secret'] ?? '' ) ) ); }
	function pkcut_google_redirect() { return add_query_arg( 'pkcut_google_callback', '1', home_url( '/' ) ); }
}
if ( ! function_exists( 'pkcut_kesim_yetkili' ) ) {

function pkcut_kesim_yetkili() {
	if ( ! is_user_logged_in() ) return false;
	$u = wp_get_current_user();
	return (bool) array_intersect( array( 'administrator', 'editor' ), (array) $u->roles );
}
function pkcut_kesim_arsiv( $key, $done ) { return !empty($done[$key]['t']) && $done[$key]['t'] <= time()-10*DAY_IN_SECONDS; }
add_filter('authenticate',function($u){if($u instanceof WP_User && in_array('gdk_kesim_operator',(array)$u->roles,true)){ $a=(array)get_user_meta($u->ID,'_gdk_kesim_erisim',true);if(empty($a['aktif']))return new WP_Error('pkcut_pasif','Kesim panosu erişiminiz kapalı.'); }return $u;},100);
function pkcut_board_row_keys() {
 $keys=array();$pids=array();$groups=array();
 foreach(pkcut_kesim_satirlar() as $r){
  $keys[$r['key']]=true;
  if($r['pid']){$pids[(int)$r['pid']]=true;$pids[pkcut_kesim_hedef($r['pid'])]=true;}
  $g=pkcut_kesim_grup($r);
  if($g!=='site'&&($r['tip']??'')!=='manuel'){$bk=$g.'|'.($r['pid']?'p'.$r['pid']:'s'.strtolower((string)($r['sku']??$r['key']))).'|'.md5((string)$r['ozellik']).'|'.md5(pkcut_kesim_kaynak_adi($r));$groups[$bk][]=$r['key'];}
  if(!$r['pid'])$keys['m'.substr(md5(strtolower(($r['sku']??'').'|'.($r['bk']??'').'|'.($r['ad']??''))),0,12)]=true;
 }
 foreach($groups as $bk=>$kk){if(count($kk)>1){sort($kk);$pid=explode('|',$bk)[1];$keys['b'.(substr($pid,0,1)==='p'?substr($pid,1):'0').'-'.substr(md5(implode(',',$kk)),0,10)]=true;}}
 foreach((array)get_option('pkcut_kesim_ozel',array()) as $id=>$e)$keys['z'.$id]=true;
 return array($keys,$pids);
}
/* Kalıcı üretim stoğu: kesim setleri ve üretilmiş ürünler ayrı, siparişlere bir kez ayrılır. */
function pkcut_ready_store(){ $a=(array)get_option('pkcut_kesim_hazir',array());return array_merge(array('lots'=>array(),'alloc'=>array(),'cancel'=>array(),'recipes'=>array()),$a); }
function pkcut_ready_norm($s){return mb_strtolower(preg_replace('/\s+/u',' ',trim((string)$s)));}
function pkcut_ready_dims($s){$s=str_replace(array('×','*',','),array('x','x','.'),pkcut_ready_norm($s));$xs=preg_split('/[\r\n\/;]+/u',$s);$xs=array_map(function($x){return preg_replace('/\s+/u','',trim($x));},$xs);$xs=array_values(array_filter($xs));sort($xs,SORT_STRING);return implode('/', $xs);}
function pkcut_ready_signature($pid,$o,$m){return hash('sha256',(int)$pid.'|'.pkcut_ready_dims($o).'|'.pkcut_ready_norm($m));}
function pkcut_ready_recipe($pid,$key=''){
 $o=$key?pkcut_kesim_kayit_olcu($key,'olcu',pkcut_kesim_hedef($pid)):pkcut_kesim_meta($pid,'olcu');
 $m=$key?pkcut_kesim_kayit_olcu($key,'malzeme',pkcut_kesim_hedef($pid)):pkcut_kesim_meta($pid,'malzeme');
 return array('olcu'=>$o,'malzeme'=>$m,'sig'=>pkcut_ready_signature($pid,$o,$m));
}
function pkcut_ready_left($a,$lot){$n=(int)($a['lots'][$lot]['qty']??0);foreach($a['alloc'] as $xs)foreach($xs as $x)if($x['lot']===$lot)$n-=(int)$x['qty'];return max(0,$n);}
function pkcut_ready_target_ty($s){return 'ty:'.($s['ref']??'').'|'.($s['bk']??'').'|'.($s['sku']??'');}
function pkcut_ready_demands(){
 $out=array();$done=(array)get_option('pkcut_kesim_kesildi',array());$made=(array)get_option('pkcut_kesim_uretim',array());
 $display=pkcut_kesim_satirlar();$itemKeys=array();
 $statusKeys=array();$groupKeys=array();
 foreach($display as $r){$g=pkcut_kesim_grup($r);if($g==='site'||($r['tip']??'')==='manuel')continue;$group=$g.'|'.($r['pid']?'p'.$r['pid']:'s'.strtolower((string)($r['sku']??$r['key']))).'|'.md5((string)$r['ozellik']).'|'.md5(pkcut_kesim_kaynak_adi($r));$groupKeys[$group][]=$r['key'];}
 foreach($groupKeys as $group=>$keys){if(count($keys)<2)continue;sort($keys);$pid=explode('|',$group)[1];$status='b'.(substr($pid,0,1)==='p'?substr($pid,1):'0').'-'.substr(md5(implode(',',$keys)),0,10);foreach($keys as $key)$statusKeys[$key]=$status;}
 foreach($display as $r)foreach((array)($r['ids']??array()) as $iid)$itemKeys[$iid]=$r['key'];
 if(function_exists('wc_get_orders'))foreach(wc_get_orders(array('status'=>array('processing','on-hold'),'limit'=>-1,'orderby'=>'date','order'=>'ASC')) as $o)if($o->get_meta('_gdoo_pending')!=='yes')foreach($o->get_items() as $iid=>$item){
  $pid=$item->get_variation_id()?:$item->get_product_id();$key=$itemKeys[$iid]??'';if(!$pid||!$key)continue;
  $out['w:'.$iid]=array('pid'=>$pid,'qty'=>(int)$item->get_quantity(),'key'=>$key,'cut'=>!empty($done[$key]),'made'=>!empty($made[$key]),'channel'=>'site','t'=>$o->get_date_created()?$o->get_date_created()->getTimestamp():time(),'ref'=>'Site #'.$o->get_order_number());
 }
 $ty=(array)get_option('pkcut_kesim_ty',array());
 foreach((array)($ty['satir']??array()) as $key=>$r){$target=pkcut_ready_target_ty($r);if(pkcut_cut_delivery_finished($target)||empty($r['pid']))continue;$q=(int)$r['adet'];if(isset($out[$target])){$out[$target]['qty']+=$q;continue;}$out[$target]=array('pid'=>(int)$r['pid'],'qty'=>$q,'key'=>$key,'cut'=>!empty($done[$key]),'made'=>!empty($made[$key]),'channel'=>'ty','t'=>(int)$r['t'],'ref'=>'Trendyol #'.$r['ref']);}
 // Diğer kaynaklar ve onaylanmış özel siparişler aynı stoktan yararlanabilir.
 foreach($display as $r){if(in_array($r['tip']??'',array('siparis','teklif','trendyol'),true)||empty($r['pid']))continue;$key=$r['key'];$out['r:'.$key]=array('pid'=>(int)$r['pid'],'qty'=>(int)$r['adet'],'key'=>$key,'cut'=>!empty($done[$key]),'made'=>!empty($made[$key]),'channel'=>pkcut_kesim_grup($r),'t'=>(int)$r['tarih'],'ref'=>$r['kaynak'][0][0]??'');}
 foreach((array)get_option('pkcut_kesim_ozel',array()) as $id=>$r){if(($r['asama']??'siparis')==='teklif'||pkcut_cut_delivery_finished('r:z'.$id))continue;$key='z'.$id;$out['r:'.$key]=array('pid'=>(int)$r['pid'],'qty'=>(int)$r['adet'],'key'=>$key,'cut'=>!empty($done[$key]),'made'=>!empty($made[$key]),'channel'=>'ozel','t'=>(int)$r['t'],'ref'=>$r['kod']??'Özel sipariş','shop'=>$r['kaynak']??'Özel üretim','ad'=>$r['is']??'Özel üretim');}
 foreach($out as &$d){$status=$statusKeys[$d['key']]??$d['key'];$d['cut']=$d['cut']||!empty($done[$status]);$d['made']=$d['made']||!empty($made[$status]);$d['card_key']=$status;$d['recipe']=pkcut_ready_recipe($d['pid'],$status);}unset($d);
 uasort($out,function($a,$b){return $a['t']<=>$b['t'];});return $out;
}

function pkcut_ready_lot_workflow($a,$lot){
 if(isset($lot['workflow'])&&is_array($lot['workflow']))$entry=$lot['workflow'];else{$cancel=$a['cancel'][$lot['origin']??'']??array();$all=(array)get_option('pkcut_cut_workflow',array());$entry=$cancel['workflow']??(!empty($cancel['recipe']['workflow'])?$cancel['recipe']['workflow']:($all[$cancel['target']??'']??array()));}
 if(!$entry)return array();$done=pkcut_cut_workflow_done($entry,pkcut_cut_steps());$entry['done']=$done;$entry['qty']=(int)($lot['qty']??0);return $entry;
}
function pkcut_ready_lot_can_match($a,$lot,$d){
 $w=pkcut_ready_lot_workflow($a,$lot);$done=pkcut_cut_workflow_done($w,pkcut_cut_steps());$finished=isset($done['paint'])||isset($done['pack'])||!empty($w['produced'])||!empty($w['packed']);if($finished&&(int)$lot['pid']!==(int)$d['pid'])return false;return pkcut_cut_matches($lot['pid'],$lot['recipe'],$d['pid'],$d['recipe']);
}
function pkcut_ready_workflow_stock_summary($w){$done=pkcut_cut_workflow_done($w,pkcut_cut_steps());$labels=array();foreach(pkcut_cut_steps() as $s=>$label)if(isset($done[$s]))$labels[]=$label;if(!empty($w['produced']))$labels[]='Üretim tamamlandı';if(!empty($w['packed']))$labels[]='Paketlendi';return $labels?implode(' · ',array_unique($labels)):'Aşama kaydı yok';}
function pkcut_ready_lot_workflow_html($a,$id,$lot){
 if(!current_user_can('manage_options'))return '';$w=pkcut_ready_lot_workflow($a,$lot);$done=pkcut_cut_workflow_done($w,pkcut_cut_steps());$left=pkcut_ready_left($a,$id);$can=$left>0&&$left===(int)$lot['qty'];$status=pkcut_ready_workflow_stock_summary($w);if($status==='Aşama kaydı yok')$status=($lot['type']==='made'?'Üretilmiş hazır ürün':'Kesim tamamlandı').' · Diğer aşamalar için kayıt yok';$h='<section class="gdk-stock-workflow"><h4>Üretim aşamaları</h4><p>'.esc_html($status).'</p><div class="gdk-stock-workflow-boxes"><span class="button gdk-workflow-checked gdk-stock-cut" role="checkbox" aria-checked="true" aria-disabled="true">✓ Kesim</span>';foreach(pkcut_cut_steps() as $s=>$label){$on=isset($done[$s]);$h.='<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">'.wp_nonce_field('pkcut_ready_workflow','_wpnonce',true,false).'<input type="hidden" name="action" value="pkcut_ready_workflow"><input type="hidden" name="lot" value="'.esc_attr($id).'"><input type="hidden" name="step" value="'.esc_attr($s).'"><input type="hidden" name="done" value="'.($on?'0':'1').'"><button type="submit" class="button gdk-workflow-toggle'.($on?' gdk-workflow-checked':'').'" aria-pressed="'.($on?'true':'false').'"'.(!$can?' disabled':'').'>'.($on?'✓ ':'□ ').esc_html($label).'</button></form>';}$h.='</div><small>'.($can?'Kutular bilgi amaçlıdır; stok adedini değiştirmez.':'Siparişe ayrılan stoğun aşamalarını ilgili sipariş kartından güncelleyin.').'</small></section>';return $h;
}
add_action('admin_post_pkcut_ready_workflow',function(){
 if(!current_user_can('manage_options'))wp_die(esc_html__( 'Administrator permission required.', 'plugkind-cut-board' ));check_admin_referer('pkcut_ready_workflow');$id=sanitize_key($_POST['lot']??'');$step=sanitize_key($_POST['step']??'');$on=!empty($_POST['done']);if(!isset(pkcut_cut_steps()[$step]))wp_die('Geçerli aşama seçin.');$r=pkcut_ready_mutate(function($a)use($id,$step,$on){$lot=$a['lots'][$id]??null;if(!$lot||pkcut_ready_left($a,$id)<1||pkcut_ready_left($a,$id)!==(int)$lot['qty'])return new WP_Error('ayrilmis','Siparişe ayrılan stoğu ilgili sipariş kartından güncelleyin.');$w=pkcut_ready_lot_workflow($a,$lot);$w=pkcut_cut_workflow_reduce($w,pkcut_cut_steps(),(int)$lot['qty'],'set',$step,$on,false);if(is_wp_error($w))return $w;$w['u']=get_current_user_id();$w['t']=time();$a['lots'][$id]['workflow']=$w;return $a;});if(is_wp_error($r))wp_die(esc_html($r->get_error_message()));wp_safe_redirect(admin_url('admin.php?page=pkcut-kesim-panosu&tab=stok&gdkmsg=asamaok#GDK-READY'));exit;
});
function pkcut_cut_workflow_with_stock($entry,$target,$d,$a){
 $qty=(int)$d['qty'];$records=array();$counts=array_fill_keys(array_keys(pkcut_cut_steps()),0);$produced=0;$packed=0;$notes=array();foreach($a['alloc'][$target]??array() as $x){$lot=$a['lots'][$x['lot']]??null;if(!$lot)continue;$same=(int)$lot['pid']===(int)$d['pid'];$w=pkcut_ready_lot_workflow($a,$lot);if(!$same){$w['done']=array_intersect_key(pkcut_cut_workflow_done($w,pkcut_cut_steps()),array('collect'=>true,'grind'=>true));$w['produced']=false;$w['packed']=false;}$n=(int)$x['qty'];$flags=pkcut_cut_workflow_flags($w,pkcut_cut_steps());foreach(pkcut_cut_workflow_done($w,pkcut_cut_steps()) as $s=>$on)$counts[$s]+=$n;if($flags['produced']||$lot['type']==='made')$produced+=$n;if($flags['packed'])$packed+=$n;$records[]=array($x['lot'],$n,$w);$notes[]=$n.' adet hazır stok: '.pkcut_ready_workflow_stock_summary($w);}
 if(!$records)return $entry;$sig=md5(wp_json_encode(array($qty,$records)));if(($entry['stock_signature']??'')===$sig&&(int)($entry['qty']??0)===$qty)return $entry;if(isset($entry['qty'])&&(int)$entry['qty']!==$qty)$entry=array();$done=pkcut_cut_workflow_done($entry,pkcut_cut_steps(),$qty);foreach($counts as $s=>$n)if($qty>0&&$n>=$qty)$done[$s]=true;$entry['done']=$done;if($qty>0&&$produced>=$qty)$entry['produced']=true;if($qty>0&&$packed>=$qty)$entry['packed']=true;$entry['qty']=$qty;$entry['stock_signature']=$sig;$entry['stock_notes']=$notes;return $entry;
}

function pkcut_ready_allocate($a,$demands){
 foreach($demands as $target=>$d){
  $existing=$a['alloc'][$target]??array();$have=array('cut'=>0,'made'=>0);
  foreach($existing as $x)$have[$x['type']]+=(int)$x['qty'];
  // Önce hazır ürün, sonra kesim. Ayrılmış kesim varken aynı miktara hazır ürün ayırma.
  foreach(array('made','cut') as $type){
   $need=max(0,$d['qty']-$have['made']-$have['cut']);
   if(!$need||($type==='made'&&!empty($d['made']))||($type==='cut'&&(!empty($d['cut'])||!empty($d['made']))))continue;
   if($type==='cut'&&(trim($d['recipe']['olcu'])===''||trim($d['recipe']['malzeme'])===''))continue;
   foreach($a['lots'] as $id=>$lot){
    if(!$need)break;if($lot['type']!==$type)continue;
    if($type==='made'&&(int)$lot['pid']!==(int)$d['pid'])continue;
    if($type==='cut'&&!pkcut_ready_lot_can_match($a,$lot,$d))continue;
    $q=min($need,pkcut_ready_left($a,$id));if(!$q)continue;
    $a['alloc'][$target][]=array('lot'=>$id,'qty'=>$q,'type'=>$type,'key'=>$d['key'],'ref'=>$d['ref'],'t'=>time());$have[$type]+=$q;$need-=$q;
   }
  }
 }
 return $a;
}
function pkcut_ready_return_cancel($a,$c,$q,$demands){
 $target=$c['target'];$xs=$a['alloc'][$target]??array();$allocated=array_sum(array_column($xs,'qty'));
 $keep=max((int)($demands[$target]['qty']??0),(int)($c['live']??0));$return=min($q,max(0,$allocated-$keep));$new=array();
 foreach(array_reverse($xs) as $x){$n=min($return,(int)$x['qty']);$return-=$n;if($n){$a['lots'][$x['lot']]['qty']-=$n;$a['moves'][]=array('lot'=>$x['lot'],'qty'=>$n,'mode'=>'cancel-return','ref'=>$c['ref'],'t'=>time());}$x['qty']-=$n;if($x['qty']>0)$new[]=$x;}
 if($xs)$a['alloc'][$target]=array_reverse($new);return $a;
}
function pkcut_ready_lot_change($a,$id,$q,$mode,$request,$note){
 if(isset($a['move_requests'][$request]))return $a;$lot=$a['lots'][$id]??null;if($mode==='out_all'){$q=pkcut_ready_left($a,$id);$mode='out';}
 if(!$lot||$q<1||$q>pkcut_ready_left($a,$id)||!in_array($mode,array('out','convert'),true)||($mode==='convert'&&$lot['type']!=='cut'))return new WP_Error('stock','Yalnızca siparişe ayrılmamış hazır stok kullanılabilir.');
 $a['lots'][$id]['qty']-=$q;$a['move_requests'][$request]=true;$a['moves'][]=array('lot'=>$id,'qty'=>$q,'mode'=>$mode,'note'=>$note,'u'=>get_current_user_id(),'t'=>time());
 if($mode==='convert')$a['lots']['converted-'.$request]=array_merge($lot,array('type'=>'made','qty'=>$q,'note'=>'Kesimden üretildi · '.$note,'origin'=>$id,'u'=>get_current_user_id(),'t'=>time()));return $a;
}
function pkcut_ready_move_form($id,$lot,$left){
 if(!$left)return '';
 return '<details class="gdk-ready-adjust"><summary>Stoktan eksilt / kaldır</summary><form class="gdk-ready-form gdk-stock-decrease" method="post" action="'.esc_url(admin_url('admin-post.php')).'">'.wp_nonce_field('pkcut_ready','_wpnonce',true,false).'<input type="hidden" name="action" value="pkcut_ready_move"><input type="hidden" name="lot" value="'.esc_attr($id).'"><input type="hidden" name="request" value="'.esc_attr(wp_generate_uuid4()).'"><label>İşlem<select name="mode"><option value="out">Adet girerek stoktan eksilt</option><option value="out_all">Kalan stoğun tamamını kaldır ('.$left.' adet)</option>'.($lot['type']==='cut'?'<option value="convert">Üretildi — hazır ürüne aktar</option>':'').'</select></label><label class="gdk-stock-decrease-qty">Eksiltilecek adet<input name="qty" type="number" min="1" max="'.(int)$left.'" value="1" required></label><label>Açıklama<input name="note" placeholder="Ör. kullanıldı / stok düzeltmesi"></label><label class="gdk-ready-confirm"><input type="checkbox" name="physical" value="1" required>Stoktan eksiltmeyi doğruluyorum.</label><button class="button button-primary">Stoktan eksilt</button><small>Kullanılabilir: '.$left.' adet. Siparişe ayrılmış stok korunur; işlem stok hareket geçmişine kaydedilir.</small></form></details>';
}
function pkcut_ready_mutate($fn){
 global $wpdb;$lock='pkcut_kesim_hazir_lock';$token=wp_generate_uuid4();$value=time().'|'.$token;
 $old=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$lock));
 if($old&&(int)explode('|',$old)[0]<time()-30){$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s",$lock,$old));wp_cache_delete($lock,'options');}
 if(!add_option($lock,$value,'',false))return new WP_Error('busy','Stok başka bir işlemde güncelleniyor. Tekrar deneyin.');
 try{$a=pkcut_ready_store();$result=$fn($a);if(is_wp_error($result))return $result;if($result!==$a)update_option('pkcut_kesim_hazir',$result,false);return $result;}
 finally{$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s",$lock,$value));wp_cache_delete($lock,'options');}
}
function pkcut_ready_reconcile(){
 
 $d=pkcut_ready_demands();return pkcut_ready_mutate(function($a)use($d){
  foreach($d as $target=>$r){$workflows=(array)get_option('pkcut_cut_workflow',array());$snapshot=array('pid'=>$r['pid'],'qty'=>$r['qty'],'recipe'=>$r['recipe'],'cut'=>$r['cut'],'made'=>$r['made'],'target'=>$target,'ref'=>$r['ref'],'workflow'=>pkcut_cut_workflow_with_stock($workflows[$target]??array(),$target,$r,$a));if(($a['recipes'][$r['key']]??null)!==$snapshot)$a['recipes'][$r['key']]=$snapshot;}
  // İptal olsa da kullanılabilir fiziksel stok kullanıcı onayı olmadan artırılmaz.
  return pkcut_ready_allocate($a,$d);
 });
}
function pkcut_ready_row_targets($r){
 if(empty($r['ids'])&&strpos($r['key'],'o')===0)foreach(pkcut_kesim_satirlar() as $candidate)if($candidate['key']===$r['key']){$r=$candidate;break;}
 if(!empty($r['ids']))return array_map(function($x){return 'w:'.$x;},$r['ids']);
 if(($r['tip']??'')==='trendyol'){$ty=(array)get_option('pkcut_kesim_ty',array());$keys=$r['uyeler']??array($r['key']);$out=array();foreach($keys as $k)if(isset($ty['satir'][$k]))$out[]=pkcut_ready_target_ty($ty['satir'][$k]);return array_unique($out);}
 if(!empty($r['uyeler']))return array_map(function($k){return 'r:'.$k;},$r['uyeler']);
 return array('r:'.$r['key']);
}
function pkcut_ready_row_info($r){
 $a=pkcut_ready_store();$n=array('cut'=>0,'made'=>0);foreach(pkcut_ready_row_targets($r) as $target)foreach((array)($a['alloc'][$target]??array()) as $x)$n[$x['type']]+=(int)$x['qty'];return $n;
}
function pkcut_ready_row_attrs($r){$n=pkcut_ready_row_info($r);$made=(array)get_option('pkcut_kesim_uretim',array());return ' data-ready-cut="'.$n['cut'].'" data-ready-made="'.$n['made'].'" data-produced="'.(!empty($made[$r['key']])?'1':'0').'"';}
function pkcut_ready_cancel_parse($packages){
 $groups=array();$seen=array();
 foreach($packages as $pk){$ps=$pk['status']??($pk['shipmentPackageStatus']??'');$pkg=(string)($pk['shipmentPackageId']??($pk['id']??''));if(!$pkg||isset($seen[$pkg]))continue;$seen[$pkg]=true;
  if(in_array($ps,array('Awaiting','Verified','UnPacked'),true))continue;
  foreach((array)($pk['lines']??array()) as $ln){$sku=(string)($ln['merchantSku']??($ln['stockCode']??''));$bk=(string)($ln['barcode']??'');$ref=(string)($pk['orderNumber']??'');if(!$ref||(!$sku&&!$bk))continue;
   $lid=(string)($ln['id']??($ln['lineId']??''));$target='ty:'.$ref.'|'.$bk.'|'.$sku;$st=$ln['orderLineItemStatusName']??$ps;$cancel=in_array($ps,array('Cancelled','UnSupplied'),true)||in_array($st,array('Cancelled','UnSupplied'),true);$q=max(0,(int)($ln['quantity']??0));
   $key='t'.preg_replace('/[^0-9]/','',$pkg).'-'.substr(md5($bk.'|'.$sku.'|'.$lid),0,8);
   $g=&$groups[$target];if(!$g)$g=array('max_cancel'=>0,'live'=>0,'keys'=>array(),'sku'=>$sku,'bk'=>$bk,'ref'=>$ref,'ad'=>sanitize_text_field($ln['productName']??''),'target'=>$target,'reason'=>sanitize_text_field($ln['cancelReason']??''),'t'=>(int)(($pk['lastModifiedDate']??($pk['orderDate']??time()*1000))/1000));
   if($cancel){$g['packages'][$pkg]=($g['packages'][$pkg]??0)+$q;$g['max_cancel']=max($g['max_cancel'],$g['packages'][$pkg]);$g['keys'][]=$key;}else $g['live']+=$q;unset($g);
  }
 }
 $out=array();foreach($groups as $target=>$g){if(!$g['max_cancel'])continue;$q=max(0,$g['max_cancel']-$g['live']);$g['partial_review']=$g['live']>0;$g['qty']=$q;$g['pid']=pkcut_ty_urun_bul($g['sku'],$g['bk']);$id='tyc-'.substr(hash('sha256',$target),0,20);$out[$id]=$g;}return $out;
}
function pkcut_ready_form($pid=0,$cancel='',$recipe=array(),$max=0){
 if(!pkcut_kesim_yetkili())return '';
 $p=$pid?wc_get_product($pid):null;$olcu=$recipe['olcu']??($pid?pkcut_kesim_meta($pid,'olcu'):'');$mat=$recipe['malzeme']??($pid?pkcut_kesim_meta($pid,'malzeme'):'');
 $h='<form method="post" class="gdk-ready-form" action="'.esc_url(admin_url('admin-post.php')).'">'.wp_nonce_field('pkcut_ready','_wpnonce',true,false).'<input type="hidden" name="action" value="pkcut_ready"><input type="hidden" name="mode" value="add"><input type="hidden" name="request" value="'.esc_attr(wp_generate_uuid4()).'"><input type="hidden" name="pid" value="'.(int)$pid.'"><input type="hidden" name="cancel" value="'.esc_attr($cancel).'">';
 if(!$pid)$h.='<label>Ürün kodu / ürün<input name="product" list="gdk-ready-products" placeholder="Ürünü seçin" required autocomplete="off"></label>';
 $h.='<label>Stok türü<select name="type"><option value="cut">Kesimi hazır — 1 ürünlük tam parça seti</option><option value="made">Üretilmiş hazır ürün</option></select></label><label>Adet<input name="qty" type="number" min="1"'.($max?' max="'.(int)$max.'"':'').' value="1" required></label><label>Kesim ölçüleri<input name="olcu" value="'.esc_attr($olcu).'" placeholder="Ör. 25x20 = 2 / 35x30 = 1"></label><label>Malzeme<input name="malzeme" value="'.esc_attr($mat).'" placeholder="Kesimin malzemesi"></label><label>Not / raf konumu<input name="note" placeholder="Ör. iptal kesimi, A rafı"></label>';
 if($cancel)$h.='<label class="gdk-ready-confirm"><input type="checkbox" name="physical" value="1" required>Kesim / ürün kullanılmadı, elde hazır.</label>';
 return $h.'<button class="button button-primary">'.($cancel?'İptalden kalan stoğu kaydet':'Fazla kesim / hazır ürün ekle').'</button><small>Kesim stoğu ürün başına tam parça seti olarak tutulur. Üretilmiş ürün ayrı sayılır.</small></form>';
}
function pkcut_ready_product_option($p){
 $id=$p->get_id();$target=pkcut_kesim_hedef($id);
 return '<option data-olcu="'.esc_attr(pkcut_kesim_meta($target,'olcu')).'" data-malzeme="'.esc_attr(pkcut_kesim_meta($target,'malzeme')).'" value="'.esc_attr(($p->get_sku()?$p->get_sku().' — ':'').wp_strip_all_tags($p->get_name()).' ['.$id.']').'"></option>';
}
function pkcut_ready_quick_entry(){
 if(!current_user_can('manage_options'))return '';
 $options='';foreach(get_posts(array('post_type'=>array('product','product_variation'),'post_status'=>array('publish','draft','pending','private'),'numberposts'=>-1,'fields'=>'ids','orderby'=>'title','order'=>'ASC')) as $id){$p=wc_get_product($id);if(!$p||$p->is_type('variable'))continue;$options.=pkcut_ready_product_option($p);}
 return '<details class="gdk-extra-stock gdk-np" id="gdk-extra-stock"><summary>+ Ek stok kesim</summary><p>Siparişten bağımsız fazla kesim veya üretilmiş hazır ürün kaydedin.</p>'.pkcut_ready_form().'<datalist id="gdk-ready-products">'.$options.'</datalist></details>';
}
function pkcut_ready_order_entry($pid){
 if(!$pid||!pkcut_kesim_yetkili())return '';
 $a=pkcut_ready_store();$n=0;foreach($a['lots'] as $id=>$lot)if((int)$lot['pid']===(int)$pid&&$lot['type']==='cut')$n+=pkcut_ready_left($a,$id);
 $form=str_replace('<option value="made">Üretilmiş hazır ürün</option>','',pkcut_ready_form($pid));$form=str_replace('Fazla kesim / hazır ürün ekle','Fazla kesimleri stoğa ekle',$form);
 return '<section class="gdk-order-stock gdk-np"><a class="gdk-order-stock-count" href="'.esc_url(admin_url('admin.php?page=pkcut-kesim-panosu&tab=stok')).'">Fazla kesim stoğu: <b>'.$n.'</b> ürünlük set</a><details><summary>+ Ek stok kesim</summary><p>Bu ürün için fazladan kesilen tam parça setlerini stoğa kaydedin.</p>'.$form.'</details></section>';
}
function pkcut_ready_pid_summary($pid){$a=pkcut_ready_store();$n=array('cut'=>0,'made'=>0);$cancel=0;$pids=array((int)$pid);$p=wc_get_product($pid);if($p&&$p->is_type('variable'))$pids=array_merge($pids,$p->get_children());foreach($a['lots'] as $id=>$l)if(in_array((int)$l['pid'],$pids,true))$n[$l['type']]+=pkcut_ready_left($a,$id);foreach($a['cancel'] as $c)if(in_array((int)$c['pid'],$pids,true))$cancel++;return '<a class="gdk-ready-reminder" href="'.esc_url(admin_url('admin.php?page=pkcut-kesim-panosu&tab=stok#GDK-READY')).'">Hazır kesim: <b>'.$n['cut'].'</b> · Üretilmiş ürün: <b>'.$n['made'].'</b>'.($cancel?' · İptal kaydı: '.$cancel:'').'</a>';}
function pkcut_cut_stock_available(){ $a=pkcut_ready_store();$n=0;foreach($a['lots'] as $id=>$lot)if(($lot['type']??'')==='cut'&&(int)($lot['qty']??0)>0&&isset($a['cancel'][$lot['origin']??'']))$n+=pkcut_ready_left($a,$id);return $n; }
function pkcut_ready_stock_card_html($a,$id,$lot){
 $left=pkcut_ready_left($a,$id);if($left<1)return '';$p=wc_get_product($lot['pid']);$sku=$p?$p->get_sku():'';$name=$p?wp_strip_all_tags($p->get_name()):'Ürün #'.(int)$lot['pid'];$image=$p?$p->get_image_id():0;if(!$image&&$p&&$p->get_parent_id()){$parent=wc_get_product($p->get_parent_id());if($parent)$image=$parent->get_image_id();}$src=$image?wp_get_attachment_image_url($image,'thumbnail'):wc_placeholder_img_src('thumbnail');$w=pkcut_ready_lot_workflow($a,$lot);$done=pkcut_cut_workflow_done($w,pkcut_cut_steps());$flags=pkcut_cut_workflow_flags($w,pkcut_cut_steps());$status=$flags['packed']?'Paketlendi':(isset($done['paint'])?'Boyandı':(($lot['type']==='made'||$flags['produced'])?'Üretim tamamlandı':'Kesim tamamlandı'));$cancel=$a['cancel'][$lot['origin']??'']??array();$made=$lot['type']==='made';$h='<div class="gdk-production-card gdk-stock-product-card" id="gdk-stock-'.esc_attr($id).'"><details class="gdk-oz-urun"><summary><img class="gdk-card-thumb" src="'.esc_url($src).'" alt="'.esc_attr($name).'" width="48" height="48" loading="lazy" decoding="async"><span><b>'.esc_html($sku?:'Ürün #'.(int)$lot['pid']).'</b><small>'.esc_html($name).'</small></span><span class="gdk-oz-sayi">'.$left.' adet<small>'.esc_html($status).'</small></span></summary><div class="gdk-oz-detay"><div class="gdk-ready-order"><b>Kullanılabilir: '.$left.($made?' hazır ürün':' ürünlük kesim seti').'</b><small>Stoğa kaydedilen: '.(int)$lot['qty'].' adet</small></div>';
 if($cancel)$h.='<p class="gdk-cut-source-note">İptalden kalan stok · '.esc_html(($cancel['channel']??'Trendyol').' #'.($cancel['ref']??'')).'</p>';$parts=json_decode(pkcut_cut_parts($lot['recipe']['olcu']??''),true);if($parts){$h.='<table><thead><tr><th>Parça ölçüsü</th><th>Parça × set</th><th>Adet</th></tr></thead><tbody>';foreach($parts as $measure=>$count){$n=(float)$count;$digits=floor($n)===$n?0:2;$total=$n*$left;$h.='<tr><td><span class="gdk-pc gdk-oz-pc gdk-pc-ok">✓ '.esc_html($measure).'</span></td><td>'.esc_html(number_format_i18n($n,$digits)).' × '.$left.'</td><td><b>'.esc_html(number_format_i18n($total,floor($total)===$total?0:2)).'</b></td></tr>';}$h.='</tbody></table>';}else $h.='<p class="gdk-uyari">Kesim ölçüsü kaydı yok.</p>';$h.='<div class="gdk-cut-material-card"><small>Malzeme</small><b>'.esc_html($lot['recipe']['malzeme']??'Malzeme belirtilmedi').'</b></div>';foreach($a['alloc'] as $xs)foreach($xs as $x)if($x['lot']===$id&&(int)$x['qty']>0)$h.='<p class="gdk-cut-source-note">Siparişe ayrıldı: '.esc_html($x['ref']).' · '.(int)$x['qty'].' set</p>';$note=(string)($lot['note']??'');if($cancel){$prefix=($cancel['channel']??'Trendyol').' iptali #'.($cancel['ref']??'').' · ';if(strpos($note,$prefix)===0)$note=trim(substr($note,strlen($prefix)));}if(trim($note)!=='')$h.='<p class="gdk-cut-source-note">'.esc_html($note).'</p>';return $h.'</div></details>'.pkcut_ready_move_form($id,$lot,$left).pkcut_ready_lot_workflow_html($a,$id,$lot).'</div>';
}
function pkcut_ready_finished_stock_panel(){if(!current_user_can('manage_options'))return;$a=pkcut_ready_store();$lots=array_filter($a['lots'],function($l,$id)use($a){return ($l['type']??'')==='made'&&(int)($l['qty']??0)>0&&isset($a['cancel'][$l['origin']??''])&&pkcut_ready_left($a,$id)>0;},ARRAY_FILTER_USE_BOTH);if(!$lots)return;echo '<section class="gdk-ready-panel gdk-np"><h2>İptalden kalan hazır ürünler</h2><div class="gdk-stock-card-grid">';foreach($lots as $id=>$lot)echo wp_kses( pkcut_ready_stock_card_html($a,$id,$lot), pkcut_ui_allowed_html() );echo '</div></section>';}
function pkcut_ready_panel($cancel_only=true){
 $a=pkcut_ready_store();$lots=array_filter($a['lots'],function($l,$id)use($a,$cancel_only){$cancel=isset($a['cancel'][$l['origin']??'']);return ($l['type']??'')==='cut'&&(int)($l['qty']??0)>0&&($cancel_only?$cancel:!$cancel)&&pkcut_ready_left($a,$id)>0;},ARRAY_FILTER_USE_BOTH);if(!$cancel_only&&!$lots)return;$total=0;foreach($lots as $id=>$l)$total+=pkcut_ready_left($a,$id);
 echo '<section class="gdk-ready-panel gdk-np" id="'.($cancel_only?'GDK-READY':'GDK-READY-OTHER').'"><h2>'.($cancel_only?'İptalden kalan kesim stoğu':'Diğer tamamlanmış kesim stokları').' <small>Kullanılabilir: '.wp_kses( $total, pkcut_ui_allowed_html() ).' ürünlük set</small></h2>';
 if(!$lots)echo '<p>İptalden kalan kesim stoğu yok.</p>';
 echo '<div class="gdk-stock-card-grid">';foreach(array_reverse($lots,true) as $id=>$l)echo wp_kses( pkcut_ready_stock_card_html($a,$id,$l), pkcut_ui_allowed_html() );echo '</div>';
 if(current_user_can('manage_options'))echo '<p><a class="button" href="'.esc_url(admin_url('admin.php?page=pkcut-kesim-panosu&tab=eslesme')).'">Kesim stoğu eşleşmeleri</a> <a href="'.esc_url(admin_url('admin.php?page=pkcut-kesim-panosu&tab=ekayarlar#GDK-CANCEL-CUT')).'">Kesimi tamamlanmış iptalden stok ekle</a></p>';
 echo '</section>';if($cancel_only){pkcut_ready_panel(false);pkcut_ready_finished_stock_panel();}
}
add_action('admin_post_pkcut_ready',function(){
 if(!pkcut_kesim_yetkili())wp_die('Stok düzenleme yetkiniz yok.');check_admin_referer('pkcut_ready');
 $pid=absint($_POST['pid']??0);if(!$pid&&preg_match('/\[(\d+)\]$/',sanitize_text_field(wp_unslash($_POST['product']??'')),$m))$pid=(int)$m[1];$p=wc_get_product($pid);if(!$p||$p->is_type('variable'))wp_die('Ürünü ve gerekiyorsa rengini / varyasyonunu seçin.');
 $type=sanitize_key( wp_unslash( $_POST['type'] ?? '' ) ) ==='made'?'made':'cut';$q=absint($_POST['qty']??0);if(!$q||$q>10000)wp_die('Geçerli stok adedi girin.');
 $recipe=array('olcu'=>sanitize_text_field(wp_unslash($_POST['olcu']??'')),'malzeme'=>sanitize_text_field(wp_unslash($_POST['malzeme']??'')));if(!$recipe['olcu'])$recipe['olcu']=pkcut_kesim_meta(pkcut_kesim_hedef($pid),'olcu');if(!$recipe['malzeme'])$recipe['malzeme']=pkcut_kesim_meta(pkcut_kesim_hedef($pid),'malzeme');
 if($type==='cut'&&(!$recipe['olcu']||!$recipe['malzeme']))wp_die('Kesim stoğu için parça ölçüleri ve malzeme gerekli.');$recipe['sig']=pkcut_ready_signature($pid,$recipe['olcu'],$recipe['malzeme']);
 $cancel=sanitize_key($_POST['cancel']??'');$request=sanitize_key($_POST['request']??'');if(!$request)wp_die('Formu yenileyip tekrar deneyin.');$note=sanitize_text_field(wp_unslash($_POST['note']??''));
 $demands=pkcut_ready_demands();$physical=!empty($_POST['physical']);
 $result=pkcut_ready_mutate(function($a)use($pid,$type,$q,$recipe,$cancel,$request,$note,$demands,$physical){
  $id='manual-'.$request;if(isset($a['lots'][$id]))return $a;
  if($cancel){$c=$a['cancel'][$cancel]??null;if(!$c||!$c['pid']||(int)$c['pid']!==$pid||$q>max(0,$c['qty']-(int)$c['handled'])||!$physical)return new WP_Error('cancel','İptal ürünü, adedi ve elde hazır onayı gerekli.');$a=pkcut_ready_return_cancel($a,$c,$q,$demands);$a['cancel'][$cancel]['handled']=(int)$c['handled']+$q;}
  $a['lots'][$id]=array('pid'=>$pid,'type'=>$type,'qty'=>$q,'recipe'=>$recipe,'note'=>$cancel?($a['cancel'][$cancel]['channel']??'Trendyol').' iptali #'.$a['cancel'][$cancel]['ref'].' · '.$note:$note,'origin'=>$cancel,'u'=>get_current_user_id(),'t'=>time());if($cancel)$a['lots'][$id]['workflow']=pkcut_ready_lot_workflow($a,$a['lots'][$id]);return $a;
 });if(is_wp_error($result))wp_die(esc_html($result->get_error_message()));pkcut_ready_reconcile();wp_safe_redirect(admin_url('admin.php?page=pkcut-kesim-panosu&tab=stok&gdkmsg=hazirok#GDK-READY'));exit;
});
add_action('admin_post_pkcut_ready_move',function(){
 if(!pkcut_kesim_yetkili())wp_die('Stok düzenleme yetkiniz yok.');check_admin_referer('pkcut_ready');
 $id=sanitize_key($_POST['lot']??'');$q=absint($_POST['qty']??0);$mode=sanitize_key($_POST['mode']??'');$request=sanitize_key($_POST['request']??'');$note=sanitize_text_field(wp_unslash($_POST['note']??''));if(!$request||empty($_POST['physical']))wp_die('Stoktan eksiltme onayı gerekli.');if(!$note)$note=$mode==='out_all'?'Kalan stok tamamen kaldırıldı':($mode==='convert'?'Hazır ürüne aktarıldı':'Stoktan eksiltildi');
 $result=pkcut_ready_mutate(function($a)use($id,$q,$mode,$request,$note){return pkcut_ready_lot_change($a,$id,$q,$mode,$request,$note);});if(is_wp_error($result))wp_die(esc_html($result->get_error_message()));pkcut_ready_reconcile();wp_safe_redirect(admin_url('admin.php?page=pkcut-kesim-panosu&tab=stok&gdkmsg=stokazaldi#GDK-READY'));exit;
});
add_action('wp_ajax_pkcut_kesim_uretim',function(){
 check_ajax_referer('pkcut_kesim','n');if(!current_user_can('manage_options'))wp_send_json_error('yetki',403);$key=sanitize_key($_POST['key']??'');list($keys,$pids)=pkcut_board_row_keys();if(!isset($keys[$key]))wp_send_json_error('gecersiz',403);
 $a=(array)get_option('pkcut_kesim_uretim',array());if(!empty($_POST['on']))$a[$key]=array('u'=>wp_get_current_user()->display_name,'t'=>time());else unset($a[$key]);update_option('pkcut_kesim_uretim',$a,false);wp_send_json_success();
});

/* Üye daveti mevcut Google girişini kullanır; giriş yöntemi pano yetkisi vermez. */
function pkcut_kesim_account_url(){return function_exists('wc_get_page_permalink')?wc_get_page_permalink('myaccount'):home_url('/my-account/');}
function pkcut_kesim_account_menu($items){
 unset($items['pkcut-kesim-panosu']);if(!pkcut_kesim_yetkili())return $items;$out=array();
 foreach($items as $key=>$label){$out[$key]=$label;if($key==='dashboard')$out['pkcut-kesim-panosu']='Kesim panosu';}
 if(!isset($out['pkcut-kesim-panosu']))$out=array('pkcut-kesim-panosu'=>'Kesim panosu')+$out;return $out;
}
add_filter('woocommerce_account_menu_items','pkcut_kesim_account_menu',100);
add_filter('woocommerce_get_endpoint_url',function($url,$endpoint,$value,$permalink){return $endpoint==='pkcut-kesim-panosu'&&pkcut_kesim_yetkili()?admin_url('admin.php?page=pkcut-kesim-panosu'):$url;},100,4);
function pkcut_kesim_oauth_cookie($name,$value){if(!headers_sent())setcookie($name,$value,array('expires'=>$value?time()+10*MINUTE_IN_SECONDS:time()-HOUR_IN_SECONDS,'path'=>'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax'));}
function pkcut_kesim_b64($v){return preg_match('/^[A-Za-z0-9_-]+$/D',$v)?base64_decode(strtr($v,'-_','+/').str_repeat('=',(4-strlen($v)%4)%4),true):false;}
function pkcut_kesim_der($tag,$bytes){$n=strlen($bytes);if($n<128)$len=chr($n);else{$raw='';for($i=$n;$i;$i>>=8)$raw=chr($i&255).$raw;$len=chr(128+strlen($raw)).$raw;}return chr($tag).$len.$bytes;}
function pkcut_kesim_google_claims($token,$client,$nonce){
 $parts=explode('.',$token);if(count($parts)!==3||strlen($token)>20000||!function_exists('openssl_verify'))return new WP_Error('token','Google kimliği doğrulanamadı.');
 $h=json_decode(pkcut_kesim_b64($parts[0]),true);$p=json_decode(pkcut_kesim_b64($parts[1]),true);$sig=pkcut_kesim_b64($parts[2]);if(!is_array($h)||!is_array($p)||!$sig||($h['alg']??'')!=='RS256'||empty($h['kid']))return new WP_Error('token','Google kimliği doğrulanamadı.');
 $jwks=get_transient('pkcut_kesim_google_public_keys');$key=null;
 for($attempt=0;$attempt<2;$attempt++){
  if(!is_array($jwks)||$attempt){$r=wp_remote_get('https://www.googleapis.com/oauth2/v3/certs',array('timeout'=>15));if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)return new WP_Error('keys','Google doğrulama servisine ulaşılamadı.');$jwks=json_decode(wp_remote_retrieve_body($r),true);if(!is_array($jwks)||empty($jwks['keys']))return new WP_Error('keys','Google doğrulama anahtarları geçersiz.');set_transient('pkcut_kesim_google_public_keys',$jwks,HOUR_IN_SECONDS);}
  foreach($jwks['keys'] as $k)if(($k['kid']??'')===$h['kid']&&($k['kty']??'')==='RSA'){$key=$k;break;}if($key)break;
 }
 if(!$key)return new WP_Error('keys','Google doğrulama anahtarı bulunamadı.');$n=pkcut_kesim_b64($key['n']??'');$e=pkcut_kesim_b64($key['e']??'');if(!$n||!$e)return new WP_Error('keys','Google doğrulama anahtarı geçersiz.');
 if(ord($n[0])&128)$n="\0".$n;if(ord($e[0])&128)$e="\0".$e;
 $rsa=pkcut_kesim_der(48,pkcut_kesim_der(2,$n).pkcut_kesim_der(2,$e));$spki=pkcut_kesim_der(48,hex2bin('300d06092a864886f70d0101010500').pkcut_kesim_der(3,"\0".$rsa));$pem="-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki),64,"\n")."-----END PUBLIC KEY-----\n";
 if(openssl_verify($parts[0].'.'.$parts[1],$sig,$pem,OPENSSL_ALGO_SHA256)!==1)return new WP_Error('signature','Google kimlik imzası geçersiz.');
 if(!in_array($p['iss']??'',array('https://accounts.google.com','accounts.google.com'),true)||($p['aud']??'')!==$client||(!empty($p['azp'])&&$p['azp']!==$client)||(int)($p['exp']??0)<time()-30||(int)($p['iat']??0)>time()+30||!is_string($p['nonce']??null)||!hash_equals($nonce,$p['nonce'])||empty($p['sub'])||!is_email($p['email']??'')||filter_var($p['email_verified']??false,FILTER_VALIDATE_BOOLEAN)!==true)return new WP_Error('claims','Google kimlik bilgileri doğrulanamadı.');return $p;
}
function pkcut_google_subject( $user_id ) {
 return get_user_meta( $user_id, '_pkcut_google_sub', true ) ?: get_user_meta( $user_id, '_gdk_google_sub', true );
}
function pkcut_kesim_google_allowed($u){if(in_array('gdk_kesim_operator',(array)$u->roles,true)){$a=(array)get_user_meta($u->ID,'_gdk_kesim_erisim',true);if(empty($a['aktif'])||empty($a['kanallar']))return false;}return true;}
function pkcut_kesim_google_signin($u,$sub){
 if(!pkcut_kesim_google_allowed($u))wp_die('Kesim panosu erişiminiz kapalı.');$linked=(string)pkcut_google_subject( $u->ID );if($linked&&$linked!==$sub)wp_die('Bu üyelik farklı bir Google hesabına bağlı.');
 update_user_meta($u->ID,'_pkcut_google_sub',$sub);wp_set_current_user($u->ID);wp_set_auth_cookie($u->ID,false);wp_safe_redirect(pkcut_kesim_account_url());exit;
}
/* Mevcut Google ayarlarını korur; OAuth state/nonce, imza ve kalıcı sub doğrulanır. */
add_action('init',function(){
 if ( ! get_option( 'pkcut_google_optin', false ) ) return;
 if(isset($_GET['pkcut_google_finish'])){
  $key=sanitize_text_field(wp_unslash($_GET['pkcut_google_finish']));$browser=sanitize_text_field(wp_unslash($_COOKIE['pkcut_google_finish']??''));$pending=get_transient('pkcut_kesim_google_finish_'.hash('sha256',$key));
  if(!$key||!$browser||!hash_equals($key,$browser)||!is_array($pending))wp_die('Giriş doğrulama bağlantısı geçersiz veya süresi dolmuş. Google girişini başlattığınız tarayıcıda tekrar deneyin.');
  delete_transient('pkcut_kesim_google_finish_'.hash('sha256',$key));pkcut_kesim_oauth_cookie('pkcut_google_finish','');$u=get_userdata($pending['uid']);if(!$u||strcasecmp($u->user_email,$pending['email'])!==0)wp_die('Üyelik eşleşmesi doğrulanamadı.');pkcut_kesim_google_signin($u,$pending['sub']);
 }
 if(!isset($_GET['pkcut_google_start'])&&!isset($_GET['pkcut_google_callback']))return;
 $cfg=pkcut_google_cfg();if(empty($cfg['client_id'])||empty($cfg['client_secret']))wp_die('Google giriş ayarları tamamlanmamış.');
 if(isset($_GET['pkcut_google_start'])){
  $state=wp_generate_password(64,false,false);$nonce=wp_generate_password(64,false,false);set_transient('pkcut_kesim_google_state_'.hash('sha256',$state),array('nonce'=>$nonce),10*MINUTE_IN_SECONDS);pkcut_kesim_oauth_cookie('pkcut_google_state',$state);
  $url=add_query_arg(array('client_id'=>$cfg['client_id'],'redirect_uri'=>pkcut_google_redirect(),'response_type'=>'code','scope'=>'openid email profile','state'=>$state,'nonce'=>$nonce,'prompt'=>'select_account'),'https://accounts.google.com/o/oauth2/v2/auth');add_filter( 'allowed_redirect_hosts', static function ( $hosts ) { $hosts[] = 'accounts.google.com'; return $hosts; } );
  wp_safe_redirect( $url ); exit;
 }
 $state=sanitize_text_field(wp_unslash($_GET['state']??''));$code=sanitize_text_field(wp_unslash($_GET['code']??''));$browser=sanitize_text_field(wp_unslash($_COOKIE['pkcut_google_state']??''));$pending=get_transient('pkcut_kesim_google_state_'.hash('sha256',$state));
 if(!$state||!$browser||!hash_equals($state,$browser)||!is_array($pending)||!$code)wp_die('Google giriş isteği doğrulanamadı. Girişi aynı tarayıcıda yeniden başlatın.');delete_transient('pkcut_kesim_google_state_'.hash('sha256',$state));pkcut_kesim_oauth_cookie('pkcut_google_state','');
 $r=wp_remote_post('https://oauth2.googleapis.com/token',array('timeout'=>15,'body'=>array('code'=>$code,'client_id'=>$cfg['client_id'],'client_secret'=>$cfg['client_secret'],'redirect_uri'=>pkcut_google_redirect(),'grant_type'=>'authorization_code')));
 if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)wp_die('Google oturumu doğrulanamadı. Yeniden deneyin.');$tokens=json_decode(wp_remote_retrieve_body($r),true);$claims=pkcut_kesim_google_claims($tokens['id_token']??'',$cfg['client_id'],$pending['nonce']);if(is_wp_error($claims))wp_die(esc_html($claims->get_error_message()));
 $sub=(string)$claims['sub'];$email=$claims['email'];$matches=get_users(array('meta_query'=>array('relation'=>'OR',array('key'=>'_pkcut_google_sub','value'=>$sub),array('key'=>'_gdk_google_sub','value'=>$sub)),'number'=>2));if(count($matches)>1)wp_die('Google hesabı eşleşmesini yönetici kontrol etmeli.');if($matches)pkcut_kesim_google_signin($matches[0],$sub);
 $u=get_user_by('email',$email);$authoritative=substr(strtolower($email),-10)==='@gmail.com'||!empty($claims['hd']);
 if($u){
  if(pkcut_google_subject( $u->ID ))wp_die('Bu üyelik farklı bir Google hesabına bağlı.');if(!pkcut_kesim_google_allowed($u))wp_die('Kesim panosu erişiminiz kapalı.');
  if(array_intersect(array('administrator','editor'),(array)$u->roles)&&get_current_user_id()!==$u->ID)wp_die('Bu yönetici hesabını Google ile bağlamak için önce mevcut şifrenizle giriş yapın.');
  if(!$authoritative&&get_current_user_id()!==$u->ID){$key=wp_generate_password(64,false,false);set_transient('pkcut_kesim_google_finish_'.hash('sha256',$key),array('uid'=>$u->ID,'sub'=>$sub,'email'=>$u->user_email),10*MINUTE_IN_SECONDS);pkcut_kesim_oauth_cookie('pkcut_google_finish',$key);$link=add_query_arg('pkcut_google_finish',$key,home_url('/'));$ok=wp_mail($u->user_email,pkcut_site_adi().' — Google girişini doğrulayın',pkcut_site_adi()." hesabınıza Google ile giriş bağlamak için aşağıdaki bağlantıyı girişi başlattığınız tarayıcıda açın. Bağlantı 10 dakika geçerlidir. Şifre oluşturmanız gerekmez.\n\n".$link."\n\nBu girişi siz başlatmadıysanız bağlantıyı açmayın.");if(!$ok)wp_die('Giriş doğrulama e-postası gönderilemedi. Normal giriş yöntemini deneyin.');wp_die('Üyeliğinizin e-postasına doğrulama bağlantısı gönderildi. Google girişini başlattığınız tarayıcıda bağlantıyı açın; şifre oluşturmanız gerekmez.','Giriş doğrulama',array('response'=>200));}
  pkcut_kesim_google_signin($u,$sub);
 }
 if ( ! get_option( 'users_can_register' ) && 'yes' !== get_option( 'woocommerce_enable_myaccount_registration' ) ) wp_die( esc_html__( 'Account registration is closed.', 'plugkind-cut-board' ) );
 $base=sanitize_user(strtok($email,'@'),true)?:'googleuye';$login=$base;for($i=1;username_exists($login);$i++)$login=$base.$i;$id=wp_insert_user(array('user_login'=>$login,'user_email'=>$email,'display_name'=>sanitize_text_field($claims['name']??$base),'user_pass'=>wp_generate_password(32,true,true),'role'=>'customer'));if(is_wp_error($id))wp_die('Üyelik oluşturulamadı.');$u=get_userdata($id);update_user_meta($id,'_pkcut_google_sub',$sub);wp_new_user_notification($id,null,'user');pkcut_kesim_google_signin($u,$sub);
},-1);
function pkcut_kesim_giris_cookie($on){if(!headers_sent())setcookie('pkcut_kesim_return',$on?'1':'',array('expires'=>$on?time()+15*MINUTE_IN_SECONDS:time()-HOUR_IN_SECONDS,'path'=>'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax'));}
add_action('template_redirect',function(){
 $entry=!empty($_GET['pkcut_kesim_giris']);$waiting='1' === sanitize_text_field(wp_unslash($_COOKIE['pkcut_kesim_return']??''));if(!$entry&&!$waiting)return;
 nocache_headers();if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
 if(is_user_logged_in()){$allowed=pkcut_kesim_yetkili();pkcut_kesim_giris_cookie(false);if($allowed){wp_safe_redirect(pkcut_kesim_account_url());exit;}}
 elseif($entry)pkcut_kesim_giris_cookie(true);
},0);
add_action('woocommerce_account_dashboard',function(){if(!pkcut_kesim_yetkili())return;echo '<p><a class="button" href="'.esc_url(admin_url('admin.php?page=pkcut-kesim-panosu')).'">Kesim panosunu aç</a></p>';});
add_action('set_logged_in_cookie',function($cookie,$expire,$expiration,$uid,$scheme,$token){if(!$expire)return;$manager=WP_Session_Tokens::get_instance($uid);$session=$manager->get($token);if($session){$session['pkcut_remember']=true;$manager->update($token,$session);}},30,6);
add_action('admin_post_pkcut_kesim_hatirla',function(){
 if(!pkcut_kesim_yetkili())wp_die('Giriş yetkiniz yok.');check_admin_referer('pkcut_kesim_hatirla');$uid=get_current_user_id();$token=wp_get_session_token();$manager=WP_Session_Tokens::get_instance($uid);$session=$manager->get($token);if(!$session)wp_die('Oturum bulunamadı.');$session['expiration']=time()+(int)apply_filters('auth_cookie_expiration',14*DAY_IN_SECONDS,$uid,true);$session['pkcut_remember']=true;$manager->update($token,$session);wp_set_auth_cookie($uid,true,'',$token);wp_safe_redirect(admin_url('admin.php?page=pkcut-kesim-panosu&gdkmsg=hatirla'));exit;
});
add_action('admin_footer',function(){if(!pkcut_kesim_sayfada()||!pkcut_kesim_yetkili())return;$session=WP_Session_Tokens::get_instance(get_current_user_id())->get(wp_get_session_token());echo '<div class="gdk-remember-entry gdk-np" style="margin:14px 0;font-size:12px">';if(!empty($session['pkcut_remember']))echo 'Bu cihazda girişiniz hatırlanıyor. Çıkış yaparsanız veya çerezleri silerseniz yeniden giriş gerekir.';else echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">'.wp_kses( wp_nonce_field('pkcut_kesim_hatirla','_wpnonce',true,false), pkcut_ui_allowed_html() ).'<input type="hidden" name="action" value="pkcut_kesim_hatirla"><button class="button">Bu cihazda girişimi hatırla</button> WordPress’in Beni Hatırla oturumunu kullanır.</form>';echo '</div>';});

function pkcut_kesim_alanlar() {
	return array(
		'olcu'    => array( 'Ölçü', 'ör. 25x20 = 3 / 35x30 = 5  (1 ürün için)' ),
		'malzeme' => array( 'Malzeme', 'ör. 6 mm tel, 1,2 mm sac' ),
		'bilgi'   => array( 'Kesim bilgisi', 'ör. büküm, kaynak, boya notu' ),
	);
}
function pkcut_recipe_field( $product_id, $field ) {
 $key = '_pkcut_kesim_' . $field;
 if ( metadata_exists( 'post', $product_id, $key ) ) return get_post_meta( $product_id, $key, true );
 return get_post_meta( $product_id, '_gdk_kesim_' . $field, true );
}

function pkcut_kesim_meta( $pid, $k ) {
	$v = pkcut_recipe_field( $pid, $k );
	if ( $v === '' || $v === false ) {
		$par = wp_get_post_parent_id( $pid );
		if ( $par ) $v = pkcut_recipe_field( $par, $k );
	}
	return (string) $v;
}
function pkcut_kesim_sayfada() {
	return is_admin() && isset( $_GET['page'] ) && $_GET['page'] === 'pkcut-kesim-panosu';
}

/* Menü, erişim, noindex */
add_action( 'admin_menu', function () {
	if ( ! pkcut_kesim_yetkili() ) return;
	add_menu_page( 'Kesim Panosu', 'Kesim Panosu', 'read', 'pkcut-kesim-panosu', 'pkcut_kesim_sayfa', 'dashicons-hammer', 56 );
} );
add_action( 'admin_init', function () {
	if ( ! pkcut_kesim_sayfada() ) return;
	if ( ! pkcut_kesim_yetkili() ) wp_die( 'Bu sayfaya erişim yetkiniz yok.', 'Kesim Panosu', array( 'response' => 403 ) );
	if ( ! headers_sent() ) header( 'X-Robots-Tag: noindex, nofollow', true );
} );
add_action( 'admin_head', function () {
	if ( pkcut_kesim_sayfada() ) echo '<meta name="robots" content="noindex,nofollow">' . "\n";
} );
/* Kesim listesi satırları: Hazırlanıyor + Beklemede siparişler + elle eklenenler */
function pkcut_kesim_satirlar() {
	$rows = array();
	if ( function_exists( 'wc_get_orders' ) ) {
		$orders = wc_get_orders( array( 'status' => array( 'processing', 'on-hold' ), 'limit' => -1, 'orderby' => 'date', 'order' => 'ASC' ) );
		foreach ( $orders as $o ) { if ( $o->get_meta( '_gdoo_pending' ) === 'yes' ) { continue; }
			$t = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0;
			$tkl = $o->get_meta( '_gdq_offer_id' ) ? 'Toptan teklif #' . $o->get_meta( '_gdq_offer_id' ) : ( $o->get_meta( '_gdi_offer_id' ) ? 'Özel ölçü teklifi #' . $o->get_meta( '_gdi_offer_id' ) : '' );
			foreach ( $o->get_items() as $iid => $item ) {
                if(pkcut_cut_delivery_finished('w:'.$iid))continue;
				$pid = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
				if ( ! $pid ) continue;
				$oz = array();
				foreach ( $item->get_formatted_meta_data( '_', true ) as $m ) {
					$oz[] = trim( wp_strip_all_tags( $m->display_key . ': ' . $m->display_value ) );
				}
				$ozs = implode( ' · ', $oz );
				$k   = 'O' . $o->get_id() . '|' . $pid . '|' . md5( $ozs ); // each order gets its own card
				if ( ! isset( $rows[ $k ] ) ) {
					$rows[ $k ] = array( 'pid' => $pid, 'adet' => 0, 'kaynak' => array(), 'ozellik' => $ozs, 'ids' => array(), 'tip' => ( $tkl ? 'teklif' : 'siparis' ), 'tarih' => $t );
				}
				$rows[ $k ]['tarih'] = max( $rows[ $k ]['tarih'], $t );
				$rows[ $k ]['adet']    += (int) $item->get_quantity();
				$rows[ $k ]['kaynak'][] = array( ( $tkl ? $tkl . ' · Sipariş #' : 'Site #' ) . $o->get_order_number() . ( $o->get_status() === 'on-hold' ? ' (beklemede)' : '' ), $o->get_edit_order_url() );
				$rows[ $k ]['ids'][]    = $iid;
			}
		}
	}
	foreach ( $rows as $k => $r ) {
		$rows[ $k ]['key'] = 'o' . $r['pid'] . '-' . substr( md5( implode( ',', $r['ids'] ) ), 0, 10 );
	}
	$man = get_option( 'pkcut_kesim_manuel', array() );
	foreach ( (array) $man as $id => $m ) {
		$etiket = $m['kaynak'] . ( $m['ref'] !== '' ? ' #' . $m['ref'] : '' );
		$rows[ 'm' . $id ] = array( 'pid' => (int) $m['pid'], 'adet' => (int) $m['adet'], 'kaynak' => array( array( $etiket, '' ) ), 'ozellik' => $m['not'], 'tip' => 'manuel', 'mid' => $id, 'key' => 'm' . $id, 'tarih' => (int) $m['t'], 'ekleyen' => $m['u'] );
	}
	$ty = get_option( 'pkcut_kesim_ty', array() );
	if ( ! empty( $ty['satir'] ) || ! empty( $ty['eslesmeyen'] ) ) {
		foreach ( array_merge( (array) ( $ty['satir'] ?? array() ), (array) ( $ty['eslesmeyen'] ?? array() ) ) as $k => $s ) {
			$rows[ $k ] = array( 'pid' => (int) $s['pid'], 'adet' => (int) $s['adet'], 'kaynak' => array( array( 'Trendyol #' . $s['ref'] . ( $s['st'] === 'Picking' ? ' (toplanıyor)' : '' ), $s['url'] ?? '' ) ), 'ozellik' => $s['oz'], 'tip' => 'trendyol', 'key' => $k, 'tarih' => (int) $s['t'], 'ad' => $s['ad'] ?? '', 'sku' => $s['sku'] ?? '', 'bk' => $s['bk'] ?? '', 'kanal' => 'Trendyol' );
		}
	}
	$rows = apply_filters( 'pkcut_kesim_satirlar', $rows );
	uasort( $rows, function ( $a, $b ) { return $b['tarih'] - $a['tarih']; } );
	return $rows;
}

/* AJAX: ölçü/malzeme/kesim bilgisi kaydet */
add_action( 'wp_ajax_pkcut_kesim_kaydet', function () {
	check_ajax_referer( 'pkcut_kesim', 'n' );
	if ( ! pkcut_kesim_yetkili() ) wp_send_json_error( 'yetki' );
	$raw = sanitize_text_field( wp_unslash( $_POST['pid'] ?? '' ) );
	if ( strpos( $raw, 'k-' ) === 0 ) {
		$key  = preg_replace( '/[^a-z0-9\-]/', '', strtolower( substr( $raw, 2 ) ) );
		$alan = sanitize_key( $_POST['alan'] ?? '' );
		if ( $key === '' || ! isset( pkcut_kesim_alanlar()[ $alan ] ) ) wp_send_json_error( 'gecersiz' );
		$o = get_option( 'pkcut_kesim_kayit_olcu', array() );
		if ( ! is_array( $o ) ) $o = array();
		$o[ $key ][ $alan ] = sanitize_text_field( wp_unslash( $_POST['v'] ?? '' ) );
		update_option( 'pkcut_kesim_kayit_olcu', $o, false );
		wp_send_json_success();
	}
	$pid  = absint( $_POST['pid'] ?? 0 );
	$alan = sanitize_key( $_POST['alan'] ?? '' );
	if ( ! $pid || ! isset( pkcut_kesim_alanlar()[ $alan ] ) || ! in_array( get_post_type( $pid ), array( 'product', 'product_variation' ), true ) ) wp_send_json_error( 'gecersiz' );
	$v = sanitize_text_field( wp_unslash( $_POST['v'] ?? '' ) );
	update_post_meta( $pid, '_pkcut_kesim_' . $alan, $v );
	wp_send_json_success( array( 'v' => $v ) );
} );

/* AJAX: kesildi işareti */
add_action( 'wp_ajax_pkcut_kesim_kesildi', function () {
	check_ajax_referer( 'pkcut_kesim', 'n' );
	if ( ! pkcut_kesim_yetkili() ) wp_send_json_error( 'yetki' );
	$key = preg_replace( '/[^a-z0-9\-]/', '', strtolower( sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) ) ) );
	if ( $key === '' ) wp_send_json_error( 'gecersiz' );
	$d = get_option( 'pkcut_kesim_kesildi', array() );
	if ( ! is_array( $d ) ) $d = array();
	/* Tamamlandı kayıtları saklanır; görünür liste 10 gün sonra arşivler. */
	if ( ! empty( $_POST['on'] ) ) {
		$d[ $key ] = array( 'u' => wp_get_current_user()->display_name, 't' => time() );
		$bilgi = $d[ $key ]['u'] . ' · ' . wp_date( 'd.m.Y H:i', $d[ $key ]['t'] );
	} else {
		unset( $d[ $key ] );
		$bilgi = '';
	}
	update_option( 'pkcut_kesim_kesildi', $d, false );
	wp_send_json_success( array( 'bilgi' => $bilgi ) );
} );

add_action( 'wp_ajax_pkcut_kesim_adet', function () {
	check_ajax_referer( 'pkcut_kesim', 'n' );
	if ( ! pkcut_kesim_yetkili() ) wp_send_json_error( 'yetki' );
	$key = preg_replace( '/[^a-z0-9\-]/', '', strtolower( sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) ) ) );
	if ( $key === '' ) wp_send_json_error( 'gecersiz' );
	$a = get_option( 'pkcut_kesim_adetler', array() );
	if ( ! is_array( $a ) ) $a = array();
	if ( ! isset( $_POST['v'] ) || $_POST['v'] === '' ) unset( $a[ $key ] ); else $a[ $key ] = absint( $_POST['v'] );
	if ( count( $a ) > 500 ) $a = array_slice( $a, -500, null, true );
	update_option( 'pkcut_kesim_adetler', $a, false );
	wp_send_json_success();
} );

add_action( 'wp_ajax_pkcut_kesim_parca', function () {
	check_ajax_referer( 'pkcut_kesim', 'n' );
	if ( ! pkcut_kesim_yetkili() ) wp_send_json_error( 'yetki' );
	$key = preg_replace( '/[^a-z0-9\-]/', '', strtolower( sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) ) ) );
	$p = substr( sanitize_text_field( wp_unslash( $_POST['p'] ?? '' ) ), 0, 80 );
	if ( $key === '' || $p === '' ) wp_send_json_error( 'gecersiz' );
	$d = get_option( 'pkcut_kesim_parcalar', array() );
	if ( ! is_array( $d ) ) $d = array();
	foreach ( $d as $k => $x ) { if ( empty( $x['t'] ) || $x['t'] < time() - 60 * DAY_IN_SECONDS ) unset( $d[ $k ] ); }
	if ( ! isset( $d[ $key ] ) ) $d[ $key ] = array( 'p' => array(), 't' => time() );
	if ( ! empty( $_POST['on'] ) ) $d[ $key ]['p'][ $p ] = 1; else unset( $d[ $key ]['p'][ $p ] );
	$d[ $key ]['t'] = time();
	update_option( 'pkcut_kesim_parcalar', $d, false );
	wp_send_json_success();
} );

/* Elle ekle / kaldır (Trendyol, Amazon, mağaza vb.) */
add_action( 'admin_post_pkcut_kesim_manuel', function () {
	if ( ! pkcut_kesim_yetkili() ) wp_die( esc_html__( 'You do not have permission.', 'plugkind-cut-board' ) );
	check_admin_referer( 'pkcut_kesim_manuel' );
	$man = get_option( 'pkcut_kesim_manuel', array() );
	if ( ! is_array( $man ) ) $man = array();
	$msg = 'eklendi';
	if ( ! empty( $_POST['sil'] ) ) {
		unset( $man[ sanitize_key( wp_unslash( $_POST['sil'] ) ) ] );
		$msg = 'kaldirildi';
	} else {
		$pid  = absint( $_POST['pid'] ?? 0 );
		$adet = max( 1, absint( $_POST['adet'] ?? 1 ) );
		if ( $pid && in_array( get_post_type( $pid ), array( 'product', 'product_variation' ), true ) ) {
			$man[ uniqid() ] = array(
				'pid'    => $pid,
				'adet'   => $adet,
				'kaynak' => sanitize_text_field( wp_unslash( $_POST['kaynak'] ?? 'Diğer' ) ),
				'ref'    => sanitize_text_field( wp_unslash( $_POST['ref'] ?? '' ) ),
				'not'    => sanitize_text_field( wp_unslash( $_POST['not'] ?? '' ) ),
				't'      => time(),
				'u'      => wp_get_current_user()->display_name,
			);
		} else {
			$msg = 'urunyok';
		}
	}
	update_option( 'pkcut_kesim_manuel', $man, false );
	wp_safe_redirect( admin_url( 'admin.php?page=pkcut-kesim-panosu' . ( ( isset( $_POST['geri'] ) && $_POST['geri'] === 'urunler' ) ? '&tab=urunler' : '' ) . '&gdkmsg=' . $msg ) );
	exit;
} );

/* Ürün düzenleme ekranında kutu: yeni ürün eklerken kesim bilgisi de girilsin */
add_action( 'add_meta_boxes_product', function () {
	if ( pkcut_kesim_yetkili() ) add_meta_box( 'pkcut_kesim_mb', 'Kesim bilgileri (Kesim Panosu)', 'pkcut_kesim_mb', 'product', 'side' );
} );
function pkcut_kesim_mb( $post ) {
	wp_nonce_field( 'pkcut_kesim_mb', 'pkcut_kesim_mb_n' );
	foreach ( pkcut_kesim_alanlar() as $k => $a ) {
		printf( '<p><label><strong>%s</strong><br><input type="text" style="width:100%%" name="pkcut_kesim[%s]" value="%s" placeholder="%s"></label></p>', esc_html( $a[0] ), esc_attr( $k ), esc_attr( pkcut_recipe_field( $post->ID, $k ) ), esc_attr( $a[1] ) );
	}
	echo '<p class="description">Varyasyonlar bu bilgiyi miras alır; farklıysa Kesim Panosu → Ürün kartları\'ndan varyasyona ayrı girilebilir. <a href="' . esc_url( admin_url( 'admin.php?page=pkcut-kesim-panosu&tab=urunler' ) ) . '">Panoyu aç</a></p>';
}
add_action( 'save_post_product', function ( $id ) {
	if ( ! isset( $_POST['pkcut_kesim_mb_n'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pkcut_kesim_mb_n'] ) ), 'pkcut_kesim_mb' ) ) return;
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) ) return;
	if ( ! pkcut_kesim_yetkili() ) return;
	$in = isset( $_POST['pkcut_kesim'] ) && is_array( $_POST['pkcut_kesim'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['pkcut_kesim'] ) ) : array();
	foreach ( array_keys( pkcut_kesim_alanlar() ) as $k ) {
		$v = sanitize_text_field( $in[ $k ] ?? '' );
		update_post_meta( $id, '_pkcut_kesim_' . $k, $v );
	}
} );

/* Yardımcılar */
function pkcut_kesim_gorsel( $p ) {
	$img = $p->get_image_id();
	$url = $img ? wp_get_attachment_image_url( $img, 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );
	$link = $p->get_permalink();
	return '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener" title="Ürün sayfasını aç"><img src="' . esc_url( $url ) . '" alt="" loading="lazy" class="gdk-img"></a>';
}
function pkcut_kesim_stok( $p ) {
	$link = '<a class="gdk-link gdk-np" href="' . esc_url( $p->get_permalink() ) . '" target="_blank" rel="noopener">Ürünü sitede aç &#x2197;</a>';
	if ( $p->managing_stock() ) {
		$q = (int) $p->get_stock_quantity();
		return '<span class="gdk-stok' . ( $q <= 0 ? ' gdk-stok-yok' : '' ) . '">Stok: <b>' . $q . '</b></span>' . $link;
	}
	$st = $p->get_stock_status();
	$tx = array( 'instock' => 'Stokta', 'outofstock' => 'Stok yok', 'onbackorder' => 'Ön sipariş' );
	return '<span class="gdk-stok' . ( $st === 'outofstock' ? ' gdk-stok-yok' : '' ) . '">Stok: <b>' . esc_html( $tx[ $st ] ?? $st ) . '</b></span>' . $link;
}
function pkcut_kesim_inputlar( $pid ) {
	$pid = pkcut_kesim_hedef( $pid );
	$h = '';
	foreach ( pkcut_kesim_alanlar() as $k => $a ) {
		$v  = pkcut_kesim_meta( $pid, $k );
		$h .= '<label class="gdk-lbl gdk-lbl-' . esc_attr( $k ) . '"><span>' . esc_html( $a[0] ) . '</span><input type="text" class="gdk-f' . ( $v === '' && $k === 'olcu' ? ' gdk-bos' : '' ) . '" data-pid="' . (int) $pid . '" data-alan="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '" placeholder="' . esc_attr( $a[1] ) . '"><b class="gdk-pr">' . esc_html( $v ) . '</b></label>';
	}
	return $h . '<div class="gdk-kaydet-k"><button type="button" class="button button-primary gdk-kaydet">Kaydet</button><span class="gdk-durum"></span></div>';
}
function pkcut_kesim_barkod( $sku ) {
	return '';
}

/* Renk varyasyonları ana üründen ölçü alır; kayıt ana ürüne yapılır */
function pkcut_kesim_hedef( $pid ) {
	$p = wc_get_product( $pid );
	if ( $p && $p->is_type( 'variation' ) ) {
		$at = $p->get_variation_attributes();
		if ( ! $at ) return (int) $pid;
		foreach ( array_keys( $at ) as $k ) {
			if ( ! preg_match( '/renk|color|colour/i', $k ) ) return (int) $pid;
		}
		return (int) $p->get_parent_id();
	}
	return (int) $pid;
}

/* Trendyol entegrasyonu */
function pkcut_ty_urun_bul( $sku, $barkod ) {
	$esm = get_option( 'pkcut_kesim_eslesme', array() );
	if ( is_array( $esm ) && $esm ) {
		$sk = strtolower( trim( (string) $sku ) ); $bk = trim( (string) $barkod );
		if ( $sk !== '' && isset( $esm[ 'sku:' . $sk ] ) ) return (int) $esm[ 'sku:' . $sk ];
		if ( $bk !== '' && isset( $esm[ 'bk:' . $bk ] ) ) return (int) $esm[ 'bk:' . $bk ];
	}
	foreach ( array( $sku, $barkod ) as $s ) {
		if ( $s === '' || $s === null ) continue;
		$id = wc_get_product_id_by_sku( $s );
		if ( $id ) return (int) $id;
	}
	if ( $barkod !== '' ) {
		global $wpdb;
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type IN ('product','product_variation') WHERE pm.meta_key IN ('_global_unique_id','_ean','_gtin','_wpm_gtin_code','hwp_product_gtin','hwp_var_gtin','_alg_ean','gtin','ean') AND pm.meta_value = %s LIMIT 1", $barkod ) );
		if ( $id ) return (int) $id;
	}
	return 0;
}
function pkcut_ty_hata_yaz( $r ) {
	if ( is_wp_error( $r ) ) update_option( 'pkcut_kesim_ty_hata', $r->get_error_message() . ' (' . wp_date( 'd.m.Y H:i' ) . ')', false );
	else delete_option( 'pkcut_kesim_ty_hata' );
}

/* Özel siparişler (telefon, WhatsApp, mağaza) ve teklif siparişleri */
function pkcut_kesim_kayit_olcu( $key, $alan, $pid = 0 ) {
	$o = get_option( 'pkcut_kesim_kayit_olcu', array() );
	if ( is_array( $o ) && isset( $o[ $key ][ $alan ] ) && $o[ $key ][ $alan ] !== '' ) return (string) $o[ $key ][ $alan ];
	return $pid ? pkcut_kesim_meta( $pid, $alan ) : '';
}
function pkcut_kesim_key_inputlar( $key, $pid = 0 ) {
	$h = '';
	foreach ( pkcut_kesim_alanlar() as $k => $a ) {
		$v  = pkcut_kesim_kayit_olcu( $key, $k, $pid );
		$h .= '<label class="gdk-lbl gdk-lbl-' . esc_attr( $k ) . '"><span>' . esc_html( $a[0] ) . '</span><input type="text" class="gdk-f' . ( $v === '' && $k === 'olcu' ? ' gdk-bos' : '' ) . '" data-pid="k-' . esc_attr( $key ) . '" data-alan="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '" placeholder="' . esc_attr( $a[1] ) . '"><b class="gdk-pr">' . esc_html( $v ) . '</b></label>';
	}
	return $h . '<div class="gdk-kaydet-k"><button type="button" class="button button-primary gdk-kaydet">Kaydet</button><span class="gdk-durum"></span></div>';
}
function pkcut_kesim_musteri_kayit() {
 check_admin_referer( 'pkcut_kesim_ozel' );
 $c = array();
 foreach ( array( 'musteri', 'telefon', 'firma', 'vergi_dairesi', 'vergi_no', 'il', 'ilce' ) as $f ) $c[$f] = sanitize_text_field( wp_unslash( $_POST[$f] ?? '' ) );
 $c['email'] = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
 $c['adres'] = sanitize_textarea_field( wp_unslash( $_POST['adres'] ?? '' ) );
 $c['musteri_tipi'] = sanitize_key( wp_unslash( $_POST['musteri_tipi'] ?? '' ) ) === 'kurumsal' ? 'kurumsal' : 'bireysel';
 return $c;
}
function pkcut_kesim_musteri_inputlar( $e = array(), $required = false ) {
 $v = function( $f ) use ( $e ) { return esc_attr( $e[$f] ?? '' ); };
 echo '<fieldset><legend>Müşteri ve teslimat bilgileri</legend><label>Müşteri türü<select name="musteri_tipi" class="gdk-client-type"><option value="bireysel"' . selected( $e['musteri_tipi'] ?? 'bireysel', 'bireysel', false ) . '>Bireysel</option><option value="kurumsal"' . selected( $e['musteri_tipi'] ?? '', 'kurumsal', false ) . '>Kurumsal</option></select></label>';
 echo '<label>Ad soyad / yetkili kişi<input name="musteri" value="' . wp_kses( $v('musteri'), pkcut_ui_allowed_html() ) . '"' . ( $required ? ' required' : '' ) . ' autocomplete="off"></label><label>Telefon<input type="tel" name="telefon" value="' . wp_kses( $v('telefon'), pkcut_ui_allowed_html() ) . '" autocomplete="off"></label><label>E-posta<input type="email" name="email" value="' . wp_kses( $v('email'), pkcut_ui_allowed_html() ) . '" autocomplete="off"></label>';
 echo '<label class="gdk-client-corp">Firma / kurum unvanı<input name="firma" value="' . wp_kses( $v('firma'), pkcut_ui_allowed_html() ) . '"></label><label class="gdk-client-corp">Vergi dairesi<input name="vergi_dairesi" value="' . wp_kses( $v('vergi_dairesi'), pkcut_ui_allowed_html() ) . '"></label><label class="gdk-client-corp">Vergi numarası<input name="vergi_no" value="' . wp_kses( $v('vergi_no'), pkcut_ui_allowed_html() ) . '"></label>';
 echo '<label>İl<input name="il" value="' . wp_kses( $v('il'), pkcut_ui_allowed_html() ) . '"></label><label>İlçe<input name="ilce" value="' . wp_kses( $v('ilce'), pkcut_ui_allowed_html() ) . '"></label><label class="gdk-client-wide">Teslimat adresi<textarea name="adres" rows="2">' . esc_textarea( $e['adres'] ?? '' ) . '</textarea></label></fieldset>';
}
function pkcut_kesim_musteri_detay( $id, $e ) {
 if(!pkcut_kesim_yetkili())return '';
 ob_start();
 echo '<details class="gdk-customer gdk-np"><summary>İş / müşteri bilgileri</summary><form method="post" class="gdk-client-form" action="' . esc_url( admin_url('admin-post.php') ) . '">' . wp_kses( wp_nonce_field( 'pkcut_kesim_ozel', '_wpnonce', true, false ), pkcut_ui_allowed_html() ) . '<input type="hidden" name="action" value="pkcut_kesim_ozel"><input type="hidden" name="mod" value="musteri"><input type="hidden" name="id" value="' . esc_attr($id) . '">';
 if(pkcut_kesim_yetkili()) {
  echo '<fieldset><legend>İş bilgileri</legend><label>Kanal<select name="kaynak">';
  foreach(pkcut_kesim_ozel_kaynaklar() as $kaynak)echo '<option value="'.esc_attr($kaynak).'"'.selected($e['kaynak']??'Diğer',$kaynak,false).'>'.esc_html($kaynak).'</option>';
  echo '</select></label><label class="gdk-client-wide">Yapılacak iş / ürün açıklaması<input name="is" value="'.esc_attr($e['is']??'').'" required></label><label class="gdk-client-wide">İş notu<textarea name="not">'.esc_textarea($e['not']??'').'</textarea></label></fieldset>';
 }
 if(current_user_can('manage_options'))echo '<fieldset><legend>Ödeme — yönetici onayı</legend><label>Ödeme yöntemi<select name="odeme_yontemi"><option value="">Belirtilmedi</option><option value="pos"'.selected($e['odeme_yontemi']??'','pos',false).'>POS</option></select></label><label><input type="checkbox" name="odeme_onay" value="1"'.checked(!empty($e['odeme_onay']),true,false).'> POS ödemesi alındı — onaylıyorum</label><p>Ödeme alınmadan işaretlemeyin. Bu alan yalnızca yönetici tarafından kaydedilebilir.</p></fieldset>';
 pkcut_kesim_musteri_inputlar( $e );
 echo '<div class="gdk-client-actions"><button class="button button-primary">İş / müşteri bilgilerini kaydet</button></div></form></details>';
 echo wp_kses( pkcut_kesim_wc_aktar_form($id,$e), pkcut_ui_allowed_html() );
 return ob_get_clean();
}

function pkcut_kesim_wc_aktar_form($id,$e) {
 if(!current_user_can('manage_options')||!empty($e['wc_order_id'])||($e['asama']??'siparis')!=='siparis')return '';
 return '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="gdk-client-form">'.wp_nonce_field('pkcut_kesim_wc_aktar','_wpnonce',true,false).'<input type="hidden" name="action" value="pkcut_kesim_wc_aktar"><input type="hidden" name="id" value="'.esc_attr($id).'"><label>%10 KDV dahil birim fiyat (TL)<input name="birim" type="number" min="0.01" step="0.01" required></label><button class="button button-primary">Site siparişine dönüştür</button><p>Ürün taslak kalır. Sipariş ödeme bekler; fatura ve POS tahsilatını yönetici yapar.</p></form>';
}
add_action('admin_post_pkcut_kesim_wc_aktar',function(){
 if(!current_user_can('manage_options')||!current_user_can('manage_woocommerce'))wp_die(esc_html__( 'You do not have permission.', 'plugkind-cut-board' ));
 check_admin_referer('pkcut_kesim_wc_aktar');
 $id=sanitize_key(wp_unslash($_POST['id']??''));$oz=(array)get_option('pkcut_kesim_ozel',array());
 if(empty($oz[$id])||($oz[$id]['asama']??'siparis')!=='siparis')wp_die('Onaylı kayıt bulunamadı.');
 $e=$oz[$id];$gross=(float)wc_format_decimal(sanitize_text_field(wp_unslash($_POST['birim']??'')));
 if($gross<=0)wp_die('Birim fiyat gerekli.');
 $order=!empty($e['wc_order_id'])?wc_get_order($e['wc_order_id']):false;
 if ( ! $order ) {
  foreach ( array( '_pkcut_ozel_source_id', '_gdk_ozel_source_id' ) as $source_key ) {
   $found = wc_get_orders( array( 'limit' => 1, 'meta_key' => $source_key, 'meta_value' => $id ) );
   if ( $found ) { $order = $found[0]; break; }
  }
 }
 if(!$order){
  $lock='pkcut_wc_aktar_lock_'.$id;if(!add_option($lock,time(),'','no'))wp_die('Bu kayıt için aktarım devam ediyor.');
  try {
   $rate_id=0;$class='';
   foreach(array_merge(array(''),WC_Tax::get_tax_class_slugs()) as $slug){foreach(WC_Tax::get_rates_for_tax_class($slug) as $rate){if(abs((float)$rate->tax_rate-10)<0.0001&&in_array($rate->tax_rate_country,array('','TR'),true)&&in_array($rate->tax_rate_state,array('','34','TR34'),true)&&!(int)$rate->tax_rate_compound){$rate_id=(int)$rate->tax_rate_id;$class=$slug;break 2;}}}
   if(!$rate_id)throw new Exception('Uygun Türkiye %10 KDV oranı bulunamadı.');
   $pid=wc_get_product_id_by_sku($e['kod']);$product=$pid?wc_get_product($pid):false;
   if($product&&( $product->get_meta('_pkcut_ozel_source_id') ?: $product->get_meta('_gdk_ozel_source_id') )!==$id)throw new Exception('Ürün kodu başka üründe kullanılıyor.');
   if(!$product){$product=new WC_Product_Simple();$product->set_name($e['is']);$product->set_sku($e['kod']);$product->update_meta_data('_pkcut_ozel_source_id',$id);}
   $product->set_status('draft');$product->set_tax_status('taxable');$product->set_tax_class($class);$product->set_regular_price(wc_prices_include_tax()?$gross:round($gross/1.1,6));$product->set_manage_stock(false);$product->update_meta_data('_pkcut_reference_pending','yes');$product->save();
   $order=wc_create_order(array('created_via'=>'pkcut_kesim','status'=>'pending'));if(is_wp_error($order))throw new Exception($order->get_error_message());
   $order->update_meta_data('_pkcut_ozel_source_id',$id);$order->save();
   $order->set_address(array('first_name'=>$e['musteri'],'last_name'=>'','company'=>$e['firma']?:$e['musteri'],'address_1'=>$e['adres'],'address_2'=>'','city'=>$e['ilce'],'state'=>'TR34','postcode'=>'','country'=>'TR','email'=>$e['email']??'','phone'=>$e['telefon']??''),'billing');
   $order->update_meta_data('_billing_hez_invoice_type','company');$order->update_meta_data('_billing_hez_tax_number',$e['vergi_no']);$order->update_meta_data('_billing_hez_tax_office',$e['vergi_dairesi']);
   $order->set_payment_method('pkcut_pos');$order->set_payment_method_title('POS — fatura sonrası tahsilat');
   $qty=max(1,(int)$e['adet']);$total=round($gross*$qty,2);$net=round($total/1.1,2);$tax=round($total-$net,2);
   $item=new WC_Order_Item_Product();$item->set_product($product);$item->set_quantity($qty);$item->set_subtotal($net);$item->set_total($net);$item->set_taxes(array('total'=>array($rate_id=>$tax),'subtotal'=>array($rate_id=>$tax)));$item->add_meta_data('_pkcut_ozel_source_id',$id);$order->add_item($item);
   $order->update_taxes();$order->calculate_totals(false);$order->save();
   $order->add_order_note('Kesim panosundan aktarıldı: '.$e['kod'].'. Birim fiyat %10 KDV dahil '.wc_format_decimal($gross,2).' TL. Fatura ve POS tahsilatı yönetici tarafından yapılacak. Referans ürünü iş bitiminde fotoğraflarla yayınlanacak.');
   $order->update_status('on-hold','Kesim / imalat için onaylı özel sipariş; ödeme henüz alınmadı.');
  }catch(Throwable $error){delete_option($lock);wp_die(esc_html($error->getMessage()));}
  delete_option($lock);
 }
 if(!$order->get_item_count())wp_die('Eksik aktarım bulundu. Sipariş yönetici tarafından incelenmeli.');
 $oz[$id]['wc_order_id']=$order->get_id();$items=$order->get_items();$first=reset($items);$oz[$id]['pid']=$first?$first->get_product_id():0;$oz[$id]['birim_kdv_dahil']=$gross;update_option('pkcut_kesim_ozel',$oz,false);
 wp_safe_redirect(admin_url('admin.php?page=pkcut-kesim-panosu&tab=ozel&gdkmsg=ozguncellendi'));exit;
});

function pkcut_kesim_ozel_form( $ops ) {
 if(!pkcut_kesim_yetkili())return '';
 echo '<details class="gdk-ekle gdk-np" id="gdk-ozel-ekle"><summary>+ Özel iletişim / Mağaza — teklif veya sipariş ekle</summary><form method="post" action="' . esc_url( admin_url('admin-post.php') ) . '" id="gdk-ozel-form" class="gdk-client-form">' . wp_kses( wp_nonce_field( 'pkcut_kesim_ozel', '_wpnonce', true, false ), pkcut_ui_allowed_html() ) . '<input type="hidden" name="action" value="pkcut_kesim_ozel"><input type="hidden" name="pid" id="gdk-oz-pid">';
 echo '<fieldset><legend>İş bilgileri</legend><label>Kayıt türü<select name="asama"><option value="siparis">Onaylı sipariş — kesime ekle</option><option value="teklif">Teklif — onay bekliyor</option></select></label><label>Kanal<select name="kaynak">' . wp_kses( $ops, pkcut_ui_allowed_html() ) . '</select></label><label>Ürün adedi<input type="number" name="adet" min="1" value="1" required></label><label class="gdk-client-wide">Ürün seç (isteğe bağlı)<input type="text" list="gdk-urun-list" id="gdk-oz-urun" autocomplete="off" placeholder="Ürün kodu veya adıyla seçin"></label><label class="gdk-client-wide">Yapılacak iş / ürün açıklaması<input name="is" required placeholder="ör. 120x40 cm 3 katlı tel raf, siyah"></label><label>İş / ürün kodu<input name="kod" placeholder="Boş bırakılırsa OZ kodu verilir"></label><label>Termin tarihi<input type="date" name="termin"></label><label>İş notu<input name="not" placeholder="ör. kapora alındı"></label></fieldset>';
 pkcut_kesim_musteri_inputlar( array(), true );
 echo '<fieldset><legend>Kesim bilgileri (isteğe bağlı)</legend><label class="gdk-client-wide">Parçalar — 1 ürün için<input name="olcu" placeholder="ör. 25x20 = 3 / 35x30 = 2"></label><label>Malzeme<input name="malzeme" placeholder="ör. 6 mm tel"></label><label>Kesim notu<input name="bilgi" placeholder="ör. büküm, kaynak, boya"></label></fieldset><div class="gdk-client-actions"><button class="button button-primary">Kaydet</button><p>Onaylı sipariş kesilecekler listesine eklenir. Teklif, onaylanana kadar aşağıda bekler.</p></div></form></details>';
}

function pkcut_kesim_ozel_kaynaklar() {
	return array( 'Telefon', 'WhatsApp', 'Mağaza', 'Teklif', 'E-posta', 'Instagram', 'Diğer' );
}
add_action( 'admin_post_pkcut_kesim_ozel', function () {
	if ( ! pkcut_kesim_yetkili() ) wp_die( esc_html__( 'You do not have permission.', 'plugkind-cut-board' ) );
	check_admin_referer( 'pkcut_kesim_ozel' );
	$oz = get_option( 'pkcut_kesim_ozel', array() );
	if ( ! is_array( $oz ) ) $oz = array();
	$msg = 'ozeklendi';
	if ( ! empty( $_POST['sil'] ) ) {
		$id = sanitize_key( wp_unslash( $_POST['sil'] ) );
		unset( $oz[ $id ] );
		$ko = get_option( 'pkcut_kesim_kayit_olcu', array() );
		if ( is_array( $ko ) ) { unset( $ko[ 'z' . $id ] ); update_option( 'pkcut_kesim_kayit_olcu', $ko, false ); }
		$msg = 'kaldirildi';
	} elseif ( in_array( $_POST['mod'] ?? '', array( 'musteri', 'onayla' ), true ) ) {
        $id = sanitize_key( wp_unslash( $_POST['id'] ?? '' ) );
        if ( ! isset( $oz[$id] ) ) wp_die( 'Kayıt bulunamadı.' );
        if ( $_POST['mod'] === 'musteri' ) { $oz[$id] = array_merge( $oz[$id], pkcut_kesim_musteri_kayit() );if(pkcut_kesim_yetkili()&&isset($_POST['is'])){$is=sanitize_text_field(wp_unslash($_POST['is']));if($is==='')wp_die('İş açıklaması boş bırakılamaz.');$oz[$id]['is']=$is;if(isset($_POST['not']))$oz[$id]['not']=sanitize_text_field(wp_unslash($_POST['not']));if(isset($_POST['kaynak'])){$kay=sanitize_text_field(wp_unslash($_POST['kaynak']));if(in_array($kay,pkcut_kesim_ozel_kaynaklar(),true))$oz[$id]['kaynak']=$kay;}}if(current_user_can('manage_options')&&isset($_POST['odeme_yontemi'])){$method=($_POST['odeme_yontemi']==='pos')?'pos':'';$approved=($method==='pos'&&!empty($_POST['odeme_onay']));if($approved!==!empty($oz[$id]['odeme_onay'])){$oz[$id]['odeme_onay_u']=get_current_user_id();$oz[$id]['odeme_onay_t']=time();}$oz[$id]['odeme_yontemi']=$method;$oz[$id]['odeme_onay']=$approved;}}
        else $oz[$id]['asama'] = 'siparis';
        $msg = 'ozguncellendi';
    } else {
        $is = sanitize_text_field( wp_unslash( $_POST['is'] ?? '' ) );
		if ( $is === '' || sanitize_text_field( wp_unslash( $_POST['musteri'] ?? '' ) ) === '' ) {
			$msg = 'ozbos';
		} else {
			$pid = absint( $_POST['pid'] ?? 0 );
			if ( $pid && ! in_array( get_post_type( $pid ), array( 'product', 'product_variation' ), true ) ) $pid = 0;
			$kay = sanitize_text_field( wp_unslash( $_POST['kaynak'] ?? 'Telefon' ) );
			$id = uniqid();
			$oz[$id] = array_merge( pkcut_kesim_musteri_kayit(), array(
				'is'      => $is,
                'kod' => sanitize_text_field( wp_unslash( $_POST['kod'] ?? '' ) ) ?: 'OZ-' . strtoupper( substr( $id, -8 ) ),
                'asama' => sanitize_key( wp_unslash( $_POST['asama'] ?? '' ) ) === 'teklif' ? 'teklif' : 'siparis',
				'musteri' => sanitize_text_field( wp_unslash( $_POST['musteri'] ?? '' ) ),
				'pid'     => $pid,
				'adet'    => max( 1, absint( $_POST['adet'] ?? 1 ) ),
				'kaynak'  => in_array( $kay, pkcut_kesim_ozel_kaynaklar(), true ) ? $kay : 'Diğer',
				'termin'  => pkcut_date( sanitize_text_field( wp_unslash( $_POST['termin'] ?? '' ) ) ),
				'not'     => sanitize_text_field( wp_unslash( $_POST['not'] ?? '' ) ),
				't'       => time(),
				'u'       => wp_get_current_user()->display_name,
            ) );
            $ko = (array) get_option( 'pkcut_kesim_kayit_olcu', array() );
            foreach ( array( 'olcu', 'malzeme', 'bilgi' ) as $f ) {
                $v = sanitize_text_field( wp_unslash( $_POST[$f] ?? '' ) );
                if ( $v !== '' ) $ko['z'.$id][$f] = $v;
            }
            update_option( 'pkcut_kesim_kayit_olcu', $ko, false );
		}
	}
	update_option( 'pkcut_kesim_ozel', $oz, false );
	wp_safe_redirect( admin_url( 'admin.php?page=pkcut-kesim-panosu&tab=ozel&gdkmsg=' . $msg . '#gdk-ozel' ) );
	exit;
} );
function pkcut_kesim_ozel_satir( $key, $adet, $orj, $done, $adetler, $pdone, $img, $baslik, $alt, $kod, $kaynak, $inputs, $tarih = 0, $kanal = 'ozel', $market = 'Özel iletişim / Mağaza', $ready_pid = 0 ) {
	$d   = ! empty( $done[ $key ] ) ? $done[ $key ] : null;
	if(pkcut_kesim_arsiv($key,$done))return;
	$cur = isset( $adetler[ $key ] ) ? (int) $adetler[ $key ] : (int) $adet;
	$pd  = isset( $pdone[ $key ]['p'] ) ? $pdone[ $key ]['p'] : array();
	echo '<tbody class="gdk-item gdk-ozel-item' . ( $d ? ' gdk-done' : '' ) . '" data-adet="' . wp_kses( $cur, pkcut_ui_allowed_html() ) . '"' . wp_kses( pkcut_ready_row_attrs(array('key'=>$key,'pid'=>$ready_pid,'tip'=>'ozel')), pkcut_ui_allowed_html() ) . ' data-channel="' . esc_attr($kanal) . '" data-market="' . esc_attr($market) . '" data-created="' . (int)$tarih . '" data-orj="' . (int) $orj . '" data-key="' . esc_attr( $key ) . '" data-pd="' . esc_attr( wp_json_encode( (object) $pd ) ) . '">';
	echo '<tr class="gdk-r1"><td class="gdk-c-k" rowspan="2"><input type="checkbox" class="gdk-kesildi" data-key="' . esc_attr( $key ) . '"' . checked( (bool) $d, true, false ) . '><small class="gdk-kim">' . ( $d ? esc_html( $d['u'] . ' · ' . wp_date( 'd.m.Y H:i', $d['t'] ) ) : '' ) . '</small></td>';
	echo '<td class="gdk-c-g" rowspan="2">' . wp_kses( $img, pkcut_ui_allowed_html() ) . '</td><td>' . wp_kses( $baslik, pkcut_ui_allowed_html() ) . ( $alt !== '' ? '<div class="gdk-renk">' . wp_kses( $alt, pkcut_ui_allowed_html() ) . '</div>' : '' ) . '</td><td>' . wp_kses( $kod, pkcut_ui_allowed_html() ) . wp_kses( pkcut_ready_order_entry($ready_pid), pkcut_ui_allowed_html() ) . '</td><td class="gdk-c-a"><span class="gdk-adet">' . (int) $orj . '</span></td><td class="gdk-kay">' . wp_kses( $kaynak, pkcut_ui_allowed_html() ) . '</td></tr>';
	echo '<tr class="gdk-r2"><td colspan="4"><div class="gdk-alan">' . wp_kses( $inputs, pkcut_ui_allowed_html() ) . '</div><div class="gdk-parca"></div></td></tr></tbody>';
}
function pkcut_kesim_ozel_sayfa(){
 if(!pkcut_kesim_yetkili())wp_die(esc_html__( 'Custom order permission required.', 'plugkind-cut-board' ));$rows=pkcut_kesim_satirlar();$done=(array)get_option('pkcut_kesim_kesildi',array());$adetler=(array)get_option('pkcut_kesim_adetler',array());$pdone=(array)get_option('pkcut_kesim_parcalar',array());echo '<p>Teklifleri ve nadir kullanılan özel sipariş kayıtlarını buradan yönetebilirsiniz. Onaylı siparişler kesim listesine de gelir.</p><datalist id="gdk-urun-list">';foreach(get_posts(array('post_type'=>array('product','product_variation'),'post_status'=>array('publish','draft','pending','private'),'numberposts'=>-1,'fields'=>'ids')) as $id){$p=wc_get_product($id);if(!$p||$p->is_type('variable'))continue;echo '<option data-id="'.(int)$id.'" value="'.esc_attr(($p->get_sku()!==''?$p->get_sku().' — ':'').wp_strip_all_tags($p->get_name()).' ['.$id.']').'"></option>';}echo '</datalist>';pkcut_kesim_ozel_bolum($rows,$done,$adetler,$pdone,true);
}
function pkcut_kesim_ozel_bolum( &$rows, $done, $adetler, $pdone, $manage=false ) {
	$tk = array();
	foreach ( $rows as $k => $r ) {
		if ( isset( $r['tip'] ) && $r['tip'] === 'teklif' ) { $tk[ $k ] = $r; unset( $rows[ $k ] ); }
	}
	$oz = get_option( 'pkcut_kesim_ozel', array() );
	if ( ! is_array( $oz ) ) $oz = array();
    foreach($oz as $id=>$e){if(!empty($e['wc_order_id'])){if($manage){$order=wc_get_order($e['wc_order_id']);if($order)echo '<p class="notice notice-success"><b>'.esc_html($e['kod']).'</b> · '.esc_html($e['is']).' · '.(int)$e['adet'].' adet · <a href="'.esc_url($order->get_edit_order_url()).'">Site siparişi #'.esc_html($order->get_order_number()).'</a> · <a href="'.esc_url(get_edit_post_link($e['pid'])).'">Taslak referans ürünü</a> · Ödeme bekliyor</p>'; }unset($oz[$id]);}}
    foreach($oz as $id=>$e){if(pkcut_kesim_arsiv('z'.$id,$done)||(!$manage&&(pkcut_cut_delivery_finished('r:z'.$id)||($e['asama']??'siparis')==='teklif')))unset($oz[$id]);}
    if(!$manage&&!$tk&&!$oz)return;
	uasort( $oz, function ( $a, $b ) {
		$ta = $a['termin'] !== '' ? strtotime( $a['termin'] ) : PHP_INT_MAX;
		$tb = $b['termin'] !== '' ? strtotime( $b['termin'] ) : PHP_INT_MAX;
		return $b['t'] - $a['t'];
	} );
	$ops = '';
	foreach ( pkcut_kesim_ozel_kaynaklar() as $k ) $ops .= '<option>' . esc_html( $k ) . '</option>';
	echo '<div id="gdk-ozel" class="gdk-ozel-bolum"><h2 class="gdk-bolum-baslik">'.($manage?'Özel siparişler ve teklifler':'Özel siparişler — kesim').' <small>(' . ( count( $tk ) + count( $oz ) ) . ')</small></h2>';
	if($manage)pkcut_kesim_ozel_form( $ops );
	if ( ! $tk && ! $oz ) {
		echo '<p class="gdk-bosliste gdk-np">Açık özel sipariş veya teklif siparişi yok.</p></div>';
		return;
	}
    foreach ( $oz as $id => $e ) {
        if ( ( $e['asama'] ?? 'siparis' ) !== 'teklif' ) continue;
        echo '<div class="gdk-quote gdk-np"><b>' . esc_html( $e['kod'] ?? ('OZ-' . strtoupper(substr($id,-8))) ) . ' · ' . esc_html($e['is']) . '</b><p>Teklif — müşteri onayı bekliyor · ' . (int)$e['adet'] . ' ürün · ' . (pkcut_kesim_yetkili()?esc_html($e['musteri']):'') . ' · ' . esc_html($e['kaynak']) . '</p>' . wp_kses( pkcut_kesim_musteri_detay($id,$e), pkcut_ui_allowed_html() );
        if(pkcut_kesim_yetkili())echo '<form method="post" class="gdk-quote-actions" action="' . esc_url(admin_url('admin-post.php')) . '">' . wp_kses( wp_nonce_field('pkcut_kesim_ozel','_wpnonce',true,false), pkcut_ui_allowed_html() ) . '<input type="hidden" name="action" value="pkcut_kesim_ozel"><input type="hidden" name="mod" value="onayla"><input type="hidden" name="id" value="' . esc_attr($id) . '"><button class="button button-primary">Sipariş onaylandı — kesime ekle</button></form></div>';
    }
	echo '<table class="widefat gdk-tbl gdk-ozel-tbl"><thead><tr><th class="gdk-c-k">Tamamlandı</th><th class="gdk-c-g">Resim</th><th>İş / müşteri</th><th>Ürün kodu / stok</th><th class="gdk-c-a">Adet</th><th>Kaynak</th></tr></thead>';
	foreach ( $tk as $r ) {
		$p = wc_get_product( $r['pid'] );
		if ( ! $p ) continue;
		$kay = array();
		foreach ( $r['kaynak'] as $k ) $kay[] = $k[1] ? '<a href="' . esc_url( $k[1] ) . '">' . esc_html( $k[0] ) . '</a>' : esc_html( $k[0] );
		pkcut_kesim_ozel_satir( $r['key'], $r['adet'], $r['adet'], $done, $adetler, $pdone, pkcut_kesim_gorsel( $p ), '<span class="gdk-etiket gdk-et-teklif">TEKLİF</span> <a class="gdk-ad" href="' . esc_url( get_edit_post_link( $p->get_parent_id() ? $p->get_parent_id() : $p->get_id() ) ) . '">' . esc_html( wp_strip_all_tags( $p->get_name() ) ) . '</a>', esc_html( $r['ozellik'] ), '<code class="gdk-sku">' . esc_html( $p->get_sku() !== '' ? $p->get_sku() : '—' ) . '</code>' . pkcut_kesim_stok( $p ), implode( '<br>', $kay ), pkcut_kesim_key_inputlar( $r['key'], pkcut_kesim_hedef( $r['pid'] ) ), $r['tarih'], 'ozel', 'Özel teklif', (int)$r['pid'] );
	}
	foreach ( $oz as $id => $e ) {
        if ( ( $e['asama'] ?? 'siparis' ) === 'teklif' ) continue;
		$key = 'z' . $id;
		$p   = ! empty( $e['pid'] ) ? wc_get_product( $e['pid'] ) : null;
		$img = $p ? pkcut_kesim_gorsel( $p ) : '<span class="gdk-img gdk-img-yok dashicons dashicons-phone"></span>';
		$alt = array();
		if ( pkcut_kesim_yetkili() && $e['musteri'] !== '' ) $alt[] = 'Müşteri: ' . $e['musteri'];
		if ( $e['termin'] !== '' ) {
			$gun = (int) floor( ( strtotime( $e['termin'] ) - strtotime( wp_date( 'Y-m-d' ) ) ) / DAY_IN_SECONDS );
			$alt[] = 'Termin: ' . wp_date( 'd.m.Y', strtotime( $e['termin'] . ' 12:00' ) ) . ( $gun < 0 ? ' (GEÇTİ)' : ( $gun === 0 ? ' (BUGÜN)' : ' (' . $gun . ' gün)' ) );
		}
		if ( $e['not'] !== '' ) $alt[] = $e['not'];
        if(($e['odeme_yontemi']??'')==='pos')$alt[] = !empty($e['odeme_onay']) ? 'POS ödemesi — yönetici onayladı' : 'POS ödemesi — yönetici onayı bekliyor';
		$acil = $e['termin'] !== '' && strtotime( $e['termin'] ) <= strtotime( wp_date( 'Y-m-d' ) ) + DAY_IN_SECONDS;
		$kod  = '<code class="gdk-sku">' . esc_html( $e['kod'] ?? ('OZ-' . strtoupper(substr($id,-8))) ) . '</code>' . ( $p ? '<small>' . esc_html( $p->get_sku() !== '' ? $p->get_sku() : '—' ) . ' · Benzer: ' . esc_html( wp_strip_all_tags( $p->get_name() ) ) . '</small>' : '<small>Katalog dışı / özel ölçü</small>' );
		$kay  = pkcut_kesim_musteri_detay( $id, $e ) . esc_html( $e['kaynak'] ) . '<br><small>Ekleyen: ' . esc_html( $e['u'] ) . ' · ' . esc_html( wp_date( 'd.m H:i', $e['t'] ) ) . '</small><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="gdk-np" data-pkcut-confirm="Bu özel sipariş listeden kaldırılsın mı? (teslim edildiyse)">' . wp_nonce_field( 'pkcut_kesim_ozel', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="pkcut_kesim_ozel"><input type="hidden" name="sil" value="' . esc_attr( $id ) . '"><button class="button-link gdk-sil">Teslim edildi — listeden kaldır</button></form>';
		pkcut_kesim_ozel_satir( $key, $e['adet'], $e['adet'], $done, $adetler, $pdone, $img, '<span class="gdk-etiket' . ( $acil ? ' gdk-et-acil' : '' ) . '">' . esc_html( mb_strtoupper( $e['kaynak'] ) ) . '</span> <b class="gdk-ad">' . esc_html( $e['is'] ) . '</b>', esc_html( implode( ' · ', $alt ) ), $kod, $kay, pkcut_kesim_key_inputlar( $key, ! empty( $e['pid'] ) ? pkcut_kesim_hedef( $e['pid'] ) : 0 ), $e['t'], ($e['kaynak']==='Mağaza'?'site':'ozel'), $e['kaynak'], (int)($e['pid']??0) );
	}
	echo '</table></div>';
}

/* Pazaryeri ürünlerini site ürünleriyle eşleştirme (isim + ölçü + renk benzerliği, bir kez onay) */
function pkcut_kesim_norm( $s ) {
	$s = mb_strtolower( wp_strip_all_tags( (string) $s ), 'UTF-8' );
	$s = strtr( $s, array( 'ı' => 'i', 'ğ' => 'g', 'ü' => 'u', 'ş' => 's', 'ö' => 'o', 'ç' => 'c', 'i̇' => 'i', '×' => 'x' ) );
	$s = preg_replace( '/(\d)\s*x\s*(?=\d)/', '$1x', $s );
	$s = preg_replace( '/[^a-z0-9x ]+/', ' ', $s );
	return trim( preg_replace( '/\s+/', ' ', $s ) );
}
function pkcut_kesim_oneriler( $ad, $n = 3 ) {
	static $urunler = null;
	if ( $urunler === null ) {
		$urunler = array();
		$ids = get_posts( array( 'post_type' => array( 'product', 'product_variation' ), 'post_status' => array( 'publish', 'private', 'draft' ), 'numberposts' => -1, 'fields' => 'ids' ) );
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p || $p->is_type( 'variable' ) ) continue;
			$urunler[ $id ] = pkcut_kesim_norm( $p->get_name() . ' ' . $p->get_sku() );
		}
	}
	$renkler = array( 'siyah', 'beyaz', 'gri', 'antrasit', 'gold', 'altin', 'bakir', 'krem', 'kahverengi', 'yesil', 'mavi', 'kirmizi', 'pembe', 'bronz', 'gumus', 'rustik' );
	$q   = pkcut_kesim_norm( $ad );
	$qw  = array_unique( array_filter( explode( ' ', $q ), function ( $w ) { return strlen( $w ) > 1; } ) );
	preg_match_all( '/\d+(?:x\d+)*/', $q, $qn );
	$qn  = array_unique( $qn[0] );
	$qr  = array_intersect( $qw, $renkler );
	$sk  = array();
	foreach ( $urunler as $id => $u ) {
		$uw = array_unique( array_filter( explode( ' ', $u ), function ( $w ) { return strlen( $w ) > 1; } ) );
		$bir = count( array_intersect( $qw, $uw ) );
		$bil = count( array_unique( array_merge( $qw, $uw ) ) );
		$puan = $bil ? 60 * $bir / $bil : 0;
		preg_match_all( '/\d+(?:x\d+)*/', $u, $un );
		$un = array_unique( $un[0] );
		if ( $qn ) $puan += 30 * count( array_intersect( $qn, $un ) ) / max( count( $qn ), 1 );
		if ( $qr ) $puan += 10 * count( array_intersect( $qr, $uw ) ) / count( $qr );
		$sk[ $id ] = min( 100, $puan * 1.25 );
	}
	arsort( $sk );
	return array_slice( $sk, 0, $n, true );
}
function pkcut_kesim_eslestir_html( $s, $kanal ) {
	$h  = '<li class="gdk-esl"><div class="gdk-esl-bas"><b>' . esc_html( $kanal . ' #' . $s['ref'] ) . '</b> — ' . esc_html( $s['ad'] ) . ( ! empty( $s['oz'] ) ? ' <span class="gdk-renk">' . esc_html( $s['oz'] ) . '</span>' : '' ) . ' — <b>' . (int) $s['adet'] . ' adet</b> <small>(pazaryeri stok kodu: ' . esc_html( $s['sku'] !== '' ? $s['sku'] : '—' ) . ( $s['bk'] !== '' ? ' · barkod: ' . esc_html( $s['bk'] ) : '' ) . ')</small></div>';

	$h .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="gdk-esl-form">' . wp_nonce_field( 'pkcut_kesim_eslestir', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="pkcut_kesim_eslestir"><input type="hidden" name="sku" value="' . esc_attr( $s['sku'] ) . '"><input type="hidden" name="bk" value="' . esc_attr( $s['bk'] ) . '">';
	$ilk = true;
	foreach ( pkcut_kesim_oneriler( $s['ad'] . ' ' . ( $s['oz'] ?? '' ) ) as $pid => $puan ) {
		$p = wc_get_product( $pid );
		if ( ! $p ) continue;
		$img = $p->get_image_id() ? wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );
		$h  .= '<label class="gdk-oneri"><input type="radio" name="pid" value="' . (int) $pid . '"' . '><img src="' . esc_url( $img ) . '" alt="" loading="lazy"><span>' . esc_html( wp_strip_all_tags( $p->get_name() ) ) . '<small>' . esc_html( $p->get_sku() !== '' ? $p->get_sku() : '—' ) . ' · isim/ölçü benzerliği %' . (int) round( $puan ) . '</small></span></label>';
		$ilk = false;
	}
	$h .= '<label class="gdk-oneri gdk-oneri-ara"><input type="radio" name="pid" value="ara"><span>Başka ürün seç:<input type="text" list="gdk-urun-list" class="gdk-esl-ara" placeholder="ad veya stok kodu yazın"><input type="hidden" name="pid2" class="gdk-esl-pid"></span></label>';
	$h .= '<button class="button button-primary">Eşleştir</button></form></li>';
	return $h;
}
add_action( 'admin_post_pkcut_kesim_eslestir', function () {
	if ( ! pkcut_kesim_yetkili() ) wp_die( esc_html__( 'You do not have permission.', 'plugkind-cut-board' ) );
	check_admin_referer( 'pkcut_kesim_eslestir' );
	$pid = ( isset( $_POST['pid'] ) && $_POST['pid'] === 'ara' ) ? absint( $_POST['pid2'] ?? 0 ) : absint( $_POST['pid'] ?? 0 );
	if ( ! $pid || ! in_array( get_post_type( $pid ), array( 'product', 'product_variation' ), true ) ) {
		wp_safe_redirect( admin_url( 'admin.php?page=pkcut-kesim-panosu&gdkmsg=eslyok' ) );
		exit;
	}
	$m = get_option( 'pkcut_kesim_eslesme', array() );
	if ( ! is_array( $m ) ) $m = array();
	$sku = strtolower( trim( sanitize_text_field( wp_unslash( $_POST['sku'] ?? '' ) ) ) );
	$bk  = trim( sanitize_text_field( wp_unslash( $_POST['bk'] ?? '' ) ) );
	if ( $sku !== '' ) $m[ 'sku:' . $sku ] = $pid;
	if ( $bk !== '' ) $m[ 'bk:' . $bk ] = $pid;
	update_option( 'pkcut_kesim_eslesme', $m, false );
	if ( function_exists( 'pkcut_pz_hepsini_cek' ) ) pkcut_pz_hepsini_cek( false );
	wp_safe_redirect( admin_url( 'admin.php?page=pkcut-kesim-panosu&gdkmsg=eslesti' ) );
	exit;
} );

/* Siparişleri kanala göre ayır: site / Trendyol / diğer pazaryerleri */
function pkcut_kesim_ty_url( $ln ) {
	$id = '';
	foreach ( array( 'contentId', 'productContentId', 'productCode' ) as $f ) {
		if ( ! empty( $ln[ $f ] ) ) { $id = preg_replace( '/\D/', '', (string) $ln[ $f ] ); break; }
	}
	if ( $id !== '' ) return 'https://www.trendyol.com/magaza/urun-p-' . $id;
	return ! empty( $ln['productName'] ) ? 'https://www.trendyol.com/sr?q=' . rawurlencode( $ln['productName'] ) : '';
}
function pkcut_kesim_kaynak_adi($r) {
 $tip=$r['tip']??'';
 $adlar=array('siparis'=>pkcut_site_host(),'teklif'=>'Özel teklif','trendyol'=>'Trendyol','ty2'=>'Trendyol 2','hb'=>'Hepsiburada','pzr'=>'Pazarama','cs'=>'Çiçeksepeti','amz'=>'Amazon','amzeu'=>'Amazon Avrupa','amzna'=>'Amazon Amerika','amzjp'=>'Amazon Japonya','idefix'=>'İdefix','koctas'=>'Koçtaş','etsy'=>'Etsy');
 if(isset($adlar[$tip]))return $adlar[$tip];
 if($tip==='manuel'){$l=$r['kaynak'][0][0]??'';return trim(explode(' #',$l)[0])?:'Mağaza';}
 return $r['kanal']??'Diğer pazaryeri';
}
function pkcut_kesim_grup( $r ) {
	$tip = isset( $r['tip'] ) ? $r['tip'] : '';
	if ( in_array( $tip, array( 'trendyol', 'ty2' ), true ) ) return 'ty';
	if ( in_array( $tip, array( 'hb', 'pzr', 'cs', 'amz', 'amzeu', 'amzna', 'amzjp', 'idefix', 'koctas', 'etsy' ), true ) ) return 'pz';
	if ( $tip === 'manuel' ) {
		$l = isset( $r['kaynak'][0][0] ) ? $r['kaynak'][0][0] : '';
		if ( stripos( $l, 'Trendyol' ) === 0 ) return 'ty';
		foreach ( array( 'Hepsiburada', 'Pazarama', 'Çiçeksepeti', 'Amazon', 'İdefix', 'Koçtaş', 'Etsy' ) as $k ) if ( strpos( $l, $k ) === 0 ) return 'pz';
	}
	return 'site';
}
function pkcut_kesim_pz_satir( $r, $done, $adetler, $pdone ) {
	$ad   = isset( $r['ad'] ) && $r['ad'] !== '' ? $r['ad'] : 'Pazaryeri ürünü';
	$url  = isset( $r['kaynak'][0][1] ) ? $r['kaynak'][0][1] : '';
	$kan  = isset( $r['kanal'] ) ? $r['kanal'] : 'Pazaryeri';
	$sku  = isset( $r['sku'] ) ? (string) $r['sku'] : '';
	$bk   = isset( $r['bk'] ) ? (string) $r['bk'] : '';
	$okey = 'm' . substr( md5( strtolower( $sku . '|' . $bk . '|' . $ad ) ), 0, 12 );
	$img  = '<span class="gdk-img gdk-img-yok dashicons dashicons-store"></span>';
	$bas  = '<span class="gdk-etiket gdk-et-pz">' . esc_html( mb_strtoupper( $kan, 'UTF-8' ) ) . '</span> ' . ( $url ? '<a class="gdk-ad" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $ad ) . ' &#x2197;</a>' : '<b class="gdk-ad">' . esc_html( $ad ) . '</b>' );
	$kod  = '<code class="gdk-sku">' . esc_html( $sku !== '' ? $sku : '—' ) . '</code>' . ( $bk !== '' && $bk !== $sku ? '<small>Barkod: ' . esc_html( $bk ) . '</small>' : '' ) . ( $url ? '<a class="gdk-link gdk-np" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $kan ) . '\'da aç &#x2197;</a>' : '' );
	$kay  = array();
	foreach ( $r['kaynak'] as $k ) $kay[] = esc_html( $k[0] );
	pkcut_kesim_ozel_satir( $r['key'], $r['adet'], $r['adet'], $done, $adetler, $pdone, $img, $bas, esc_html( (string) $r['ozellik'] ), $kod, implode( '<br>', $kay ), pkcut_kesim_key_inputlar( $okey ), $r['tarih'], pkcut_kesim_grup($r), pkcut_kesim_kaynak_adi($r), (int)$r['pid'] );
}

/* Sayfa */
function pkcut_kesim_sayfa() {
	if ( ! pkcut_kesim_yetkili() ) wp_die( esc_html__( 'You do not have permission.', 'plugkind-cut-board' ) );
	$requested_tab = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) );
	$tab = ( in_array( $requested_tab, array( 'urunler', 'eslesme', 'ekayarlar', 'ozel', 'stok', 'rehber' ), true ) ) ? $requested_tab : 'liste';
	if(in_array($tab,array('eslesme','ekayarlar','stok'),true)&&!current_user_can('manage_options'))wp_die(esc_html__( 'Administrator permission required.', 'plugkind-cut-board' ));
	
	$isSettings=$tab === 'ekayarlar';
	$base = admin_url( 'admin.php?page=pkcut-kesim-panosu' );
	echo '<div class="wrap gdk-wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Cut Board', 'plugkind-cut-board' ) . '</h1>';
    echo '<nav class="nav-tab-wrapper gdk-nav"><a class="nav-tab' . ($tab==='liste'?' nav-tab-active':'') . '" href="'.esc_url($base).'">' . esc_html__( 'Cut list', 'plugkind-cut-board' ) . '</a>';
    if(current_user_can('manage_options'))echo '<a class="nav-tab'.($tab==='stok'?' nav-tab-active':'').'" href="'.esc_url($base.'&tab=stok').'">' . esc_html__( 'Stock · Cancelled cuts: ', 'plugkind-cut-board' ).wp_kses( pkcut_cut_stock_available(), pkcut_ui_allowed_html() ).'</a>';
    echo '<a class="nav-tab'.($tab==='ozel'?' nav-tab-active':'').'" href="'.esc_url($base.'&tab=ozel').'">' . esc_html__( 'Custom order / quote', 'plugkind-cut-board' ) . '</a>';
    echo '<a class="nav-tab'.($tab==='urunler'?' nav-tab-active':'').'" href="'.esc_url($base.'&tab=urunler').'">' . esc_html__( 'Product cards (sizes / material)', 'plugkind-cut-board' ) . '</a>';

    if(current_user_can('manage_options'))echo '<a class="nav-tab'.($tab==='eslesme'?' nav-tab-active':'').'" href="'.esc_url($base.'&tab=eslesme').'">' . esc_html__( 'Cut stock matches', 'plugkind-cut-board' ) . '</a><a class="nav-tab'.($isSettings?' nav-tab-active':'').'" href="'.esc_url($base.'&tab=ekayarlar').'">' . esc_html__( 'Settings', 'plugkind-cut-board' ) . '</a>';
    echo '<a class="nav-tab'.($tab==='rehber'?' nav-tab-active':'').'" href="'.esc_url($base.'&tab=rehber').'">'.esc_html(pkcut_ui_yardim_t('Guide & support','Kılavuz ve destek')).'</a>';
    if(current_user_can('manage_options'))echo '<a class="nav-tab" href="'.esc_url(admin_url('admin.php?page=pkcut-akis')).'">⚙️ Üretim Akışı</a><a class="nav-tab" href="'.esc_url(admin_url('admin.php?page=pkcut-bildirim')).'">🔔 Bildirimler</a>';
    if(!current_user_can('manage_options'))echo '<a class="nav-tab" href="'.esc_url(pkcut_kesim_account_url()).'">' . esc_html__( '← My account', 'plugkind-cut-board' ) . '</a>';
    echo '</nav>';
	$msgs = array( 'renkok'=>__( 'Colour match saved; only matching finished cut stock is used.', 'plugkind-cut-board' ), 'asamaok'=>__( 'Production stages saved.', 'plugkind-cut-board' ), 'eklendi' => __( 'Added to the cut list.', 'plugkind-cut-board' ), 'kaldirildi' => __( 'Row removed from the list.', 'plugkind-cut-board' ), 'urunyok' => __( 'Product not found — pick it from the list.', 'plugkind-cut-board' ), 'tyok' => __( 'Trendyol connected, orders fetched.', 'plugkind-cut-board' ), 'tyhata' => __( 'Trendyol connection error — details below.', 'plugkind-cut-board' ), 'tysil' => __( 'Trendyol API details deleted.', 'plugkind-cut-board' ), 'pzok' => __( 'Marketplace orders fetched.', 'plugkind-cut-board' ), 'pzhata' => __( 'Marketplace connection error — see the related section.', 'plugkind-cut-board' ), 'pzsil' => __( 'Marketplace API details deleted.', 'plugkind-cut-board' ), 'ozeklendi' => __( 'Customer and job details saved.', 'plugkind-cut-board' ), 'ozguncellendi' => __( 'Custom job updated.', 'plugkind-cut-board' ), 'hatirla'=>__( 'You will stay signed in on this device.', 'plugkind-cut-board' ), 'uyepostahata'=>__( 'Permissions saved, but the e-mail could not be sent. Check your SMTP settings and notify again.', 'plugkind-cut-board' ), 'uyekayit' => __( 'Cut board member and permissions saved.', 'plugkind-cut-board' ), 'ozbos' => __( 'Enter the job and the customer name.', 'plugkind-cut-board' ), 'stokazaldi'=>__( 'Stock updated; remaining quantity recalculated.', 'plugkind-cut-board' ), 'hazirok'=>__( 'Ready cut / production stock saved.', 'plugkind-cut-board' ), 'eslesti' => __( 'Matched — the order now shows in the cut list with its image.', 'plugkind-cut-board' ), 'eslyok' => __( 'Choose a product to match.', 'plugkind-cut-board' ) );
	$notice_key = sanitize_key( wp_unslash( $_GET['gdkmsg'] ?? '' ) );
	if ( isset( $msgs[ $notice_key ] ) ) {
		echo '<div class="notice notice-' . ( in_array( $notice_key, array( 'urunyok', 'tyhata', 'pzhata', 'ozbos', 'eslyok', 'uyepostahata' ), true ) ? 'error' : 'success' ) . ' is-dismissible gdk-np"><p>' . esc_html( $msgs[ $notice_key ] ) . '</p></div>';
	}
	if ( $tab === 'liste' ) pkcut_kesim_liste();
    elseif ( $tab === 'eslesme' ) pkcut_cut_matching_page();
    elseif ( $tab === 'ekayarlar' ) pkcut_cut_extra_page();
    elseif ( $tab === 'stok' ) {echo wp_kses( pkcut_ready_quick_entry(), pkcut_ui_allowed_html() );pkcut_ready_panel();}
    elseif ( $tab === 'ozel' ) pkcut_kesim_ozel_sayfa();
    elseif ( $tab === 'rehber' ) pkcut_ui_rehber_sayfa();
	else pkcut_kesim_urunler();
	echo '</div>';
}

function pkcut_kesim_liste() {
	do_action( 'pkcut_kesim_liste_once' );
	pkcut_ready_reconcile();
	$rows  = pkcut_kesim_satirlar();
	$done  = get_option( 'pkcut_kesim_kesildi', array() );
	$adetler = (array) get_option( 'pkcut_kesim_adetler', array() );
	$pdone = (array) get_option( 'pkcut_kesim_parcalar', array() );
	$top   = 0; $kalan = 0; $eksik = 0;
	foreach ( $rows as $r ) {
		$top += $r['adet'];
		if ( empty( $done[ $r['key'] ] ) ) $kalan += $r['adet'];
		if ( pkcut_kesim_meta( $r['pid'], 'olcu' ) === '' ) $eksik++;
	}

	pkcut_cut_shipping_panel();
	echo wp_kses( pkcut_ready_quick_entry(), pkcut_ui_allowed_html() );
	/* Elle ekleme formu */
	$secenek = '';
	$ids = get_posts( array( 'post_type' => array( 'product', 'product_variation' ), 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'title', 'order' => 'ASC' ) );
	foreach ( $ids as $id ) {
		$p = wc_get_product( $id );
		if ( ! $p || $p->is_type( 'variable' ) ) continue;
		$sku = $p->get_sku();
		$secenek .= '<option data-id="' . (int) $id . '" value="' . esc_attr( ( $sku !== '' ? $sku . ' — ' : '' ) . wp_strip_all_tags( $p->get_name() ) . ' [' . $id . ']' ) . '"></option>';
	}
	echo '<details class="gdk-ekle gdk-np"><summary>+ Diğer kanaldan ürün ekle (Trendyol, Amazon, mağaza, özel üretim)</summary>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="gdk-ekle-form">';
	wp_nonce_field( 'pkcut_kesim_manuel' );
	echo '<input type="hidden" name="action" value="pkcut_kesim_manuel"><input type="hidden" name="pid" id="gdk-pid">';
	echo '<label class="gdk-ara">Ürün (ad veya stok kodu yazın)<input type="text" list="gdk-urun-list" id="gdk-urun" autocomplete="off" required placeholder="ör. GD-123 veya tel sepet"></label><datalist id="gdk-urun-list">' . wp_kses( $secenek, pkcut_ui_allowed_html() ) . '</datalist>';
	echo '<label>Adet<input type="number" name="adet" min="1" value="1" style="width:80px"></label>';
	echo '<label>Kanal<select name="kaynak"><option>Trendyol</option><option>Trendyol 2</option><option>Hepsiburada</option><option>Pazarama</option><option>Çiçeksepeti</option><option>Amazon</option><option>Mağaza</option><option>Stok için</option><option>Toptan / teklif</option><option>Özel üretim</option><option>Diğer</option></select></label>';
	echo '<label>Sipariş no<input type="text" name="ref" style="width:150px"></label>';
	echo '<label>Not / renk<input type="text" name="not" style="width:180px" placeholder="ör. Renk: Siyah"></label>';
	echo '<button class="button button-primary">Panoya ekle</button></form></details>';

	echo '<div class="gdk-bar gdk-np"><span class="gdk-ozet"><b>' . count( $rows ) . '</b> satır · toplam <b>' . (int) $top . '</b> adet · kesilecek <b>' . (int) $kalan . '</b> adet' . ( $eksik ? ' · <span class="gdk-uyari">' . (int) $eksik . ' satırda ölçü eksik</span>' : '' ) . '</span>';
	echo '<button type="button" class="button pkcut-print">Yazdır (A4)</button></div>';
	if ( function_exists( 'pkcut_ty_durum' ) || has_action( 'pkcut_kesim_durum' ) ) {
	 echo '<details class="gdk-sync gdk-np" id="gdk-guncelle"><summary>Siparişleri güncelle / bağlantı durumu</summary>';if(function_exists('pkcut_ty_durum'))pkcut_ty_durum();do_action( 'pkcut_kesim_durum' );echo '</details>';
	}
	echo '<div class="gdk-printhead">' . esc_html( pkcut_site_adi() ) . ' — Kesim Listesi · ' . esc_html( wp_date( 'd.m.Y H:i' ) ) . ' · Kesilecek: ' . (int) $kalan . ' adet</div>';

	echo '<details class="gdk-filter-details gdk-np" id="gdk-arama-detay"><summary>Ürün ara / filtrele</summary><div class="gdk-kesim-arac gdk-np"><label>Ürün ara <input type="search" id="gdk-kesim-ara" placeholder="Ürün kodu, adı veya sipariş no"></label><label>Durum <select id="gdk-kesim-durum"><option value="all">Tümü</option><option value="waiting">Bekleyen</option><option value="partial">Kısmen kesilen</option><option value="done">Tamamlanan</option></select></label><label>Kaynak <select id="gdk-kesim-kanal"><option value="all">Tüm kaynaklar</option><option value="site">Site / Mağaza</option><option value="ty">Trendyol</option><option value="pz">Diğer pazaryerleri</option><option value="ozel">Özel iletişim / Mağaza</option></select></label><a class="button" href="'.esc_url(admin_url('admin.php?page=pkcut-kesim-panosu&tab=ozel')).'">Özel sipariş / teklif</a></div></details><div class="gdk-ozet-parca"></div>';
	pkcut_kesim_ozel_bolum( $rows, $done, $adetler, $pdone );
	if ( ! $rows ) {
		echo '<p class="gdk-bosliste">Şu an Hazırlanıyor / Beklemede durumunda sipariş ve elle eklenmiş ürün yok.</p>';
		return;
	}

	$gruplar = array( 'site' => array( '&#x1f310; Site siparişleri (' . esc_html( pkcut_site_host() ) . ')', array() ), 'ty' => array( '&#x1f7e0; Trendyol siparişleri', array() ), 'pz' => array( '&#x1f6cd;&#xfe0f; Diğer pazaryerleri (Hepsiburada, Pazarama, Çiçeksepeti, Amazon)', array() ) );
	foreach ( $rows as $kk => $rr ) {
		$g = pkcut_kesim_grup( $rr );
		if ( $g !== 'site' && ( $rr['tip'] ?? '' ) !== 'manuel' ) {
			$bk = $g . '|' . ( $rr['pid'] ? 'p' . $rr['pid'] : 's' . strtolower( (string) ( $rr['sku'] ?? $kk ) ) ) . '|' . md5( (string) $rr['ozellik'] ) . '|' . md5(pkcut_kesim_kaynak_adi($rr));
			if ( isset( $gruplar[ $g ][1][ $bk ] ) ) {
				$gruplar[ $g ][1][ $bk ]['tarih'] = max( $gruplar[ $g ][1][ $bk ]['tarih'], $rr['tarih'] );
				$gruplar[ $g ][1][ $bk ]['adet'] += (int) $rr['adet'];
				$gruplar[ $g ][1][ $bk ]['kaynak'] = array_merge( $gruplar[ $g ][1][ $bk ]['kaynak'], $rr['kaynak'] );
				$gruplar[ $g ][1][ $bk ]['uyeler'][] = $kk;
			} else {
				$rr['uyeler'] = array( $kk );
				$gruplar[ $g ][1][ $bk ] = $rr;
			}
		} else {
			$gruplar[ $g ][1][ $kk ] = $rr;
		}
	}
	foreach ( $gruplar as $gk => $gv ) {
		foreach ( $gv[1] as $bk => $rr ) {
			if ( ! empty( $rr['uyeler'] ) && count( $rr['uyeler'] ) > 1 ) {
				sort( $rr['uyeler'] );
				$gruplar[ $gk ][1][ $bk ]['key'] = 'b' . ( $rr['pid'] ? $rr['pid'] : '0' ) . '-' . substr( md5( implode( ',', $rr['uyeler'] ) ), 0, 10 );
			}
		}
	}
	$birlesik=array();foreach($gruplar as $g=>$gg)foreach($gg[1] as $rr){$rr['pkcut_kanal']=$g;$birlesik[$rr['key']]=$rr;}
    $gruplar=array('all'=>array('Ürün / sipariş ayrıntıları — en yeni üstte',$birlesik));
	uasort( $gruplar, function($a,$b){ $ta=$a[1]?max(array_column($a[1],'tarih')):0; $tb=$b[1]?max(array_column($b[1],'tarih')):0; return $tb-$ta; } );
	foreach ( $gruplar as $gk => $gr ) {
    foreach($gr[1] as $bk=>$rr){if(pkcut_kesim_arsiv($rr['key'],$done))unset($gr[1][$bk]);}
    uasort( $gr[1], function($a,$b){ return $b['tarih']-$a['tarih']; } );
	if ( ! $gr[1] ) continue;
	echo '<details class="gdk-liste-details" id="gdk-siparis-detaylari"><summary>Ürün / sipariş ayrıntıları (' . count($gr[1]) . ')</summary><div>';
	echo '<h2 class="gdk-bolum-baslik gdk-grup-' . esc_attr( $gk ) . '">' . esc_html( $gr[0] ) . ' <small>(' . count( $gr[1] ) . ')</small></h2>';
	echo '<table class="widefat gdk-tbl"><thead><tr><th class="gdk-c-k">Tamamlandı</th><th class="gdk-c-g">Ürün resmi</th><th>Ürün / renk</th><th>Ürün kodu / stok</th><th class="gdk-c-a">Adet</th><th>Kaynak</th></tr></thead>';
	foreach ( $gr[1] as $r ) {
		$p = $r['pid'] ? wc_get_product( $r['pid'] ) : null;
		if ( ! $p ) { pkcut_kesim_pz_satir( $r, $done, $adetler, $pdone ); continue; }
		$d   = ! empty( $done[ $r['key'] ] ) ? $done[ $r['key'] ] : null;
		$sku = (string) $p->get_sku();
		if ( $r['ozellik'] === '' && $p->is_type( 'variation' ) ) $r['ozellik'] = wp_strip_all_tags( wc_get_formatted_variation( $p, true, true, false ) );
		$kay = array();
		foreach ( $r['kaynak'] as $k ) $kay[] = $k[1] ? '<a href="' . esc_url( $k[1] ) . '">' . esc_html( $k[0] ) . '</a>' : esc_html( $k[0] );
		$yeni = ( time() - strtotime( get_post_field( 'post_date_gmt', $p->get_parent_id() ? $p->get_parent_id() : $p->get_id() ) . ' UTC' ) ) < 14 * DAY_IN_SECONDS;
		echo '<tbody class="gdk-item' . ( $d ? ' gdk-done' : '' ) . '" data-adet="' . (int) ( isset( $adetler[ $r['key'] ] ) ? $adetler[ $r['key'] ] : $r['adet'] ) . '"' . wp_kses( pkcut_ready_row_attrs($r), pkcut_ui_allowed_html() ) . ' data-channel="' . esc_attr($r['pkcut_kanal']??pkcut_kesim_grup($r)) . '" data-market="' . esc_attr(pkcut_kesim_kaynak_adi($r)) . '" data-created="' . (int)$r['tarih'] . '" data-orj="' . (int) $r['adet'] . '" data-key="' . esc_attr( $r['key'] ) . '" data-pd="' . esc_attr( wp_json_encode( (object) ( isset( $pdone[ $r['key'] ]['p'] ) ? $pdone[ $r['key'] ]['p'] : array() ) ) ) . '">';
		echo '<tr class="gdk-r1">';
		echo '<td class="gdk-c-k" rowspan="2"><input type="checkbox" class="gdk-kesildi" data-key="' . esc_attr( $r['key'] ) . '"' . checked( (bool) $d, true, false ) . '><small class="gdk-kim">' . ( $d ? esc_html( $d['u'] . ' · ' . wp_date( 'd.m.Y H:i', $d['t'] ) ) : '' ) . '</small></td>';
		echo '<td class="gdk-c-g" rowspan="2">' . wp_kses( pkcut_kesim_gorsel( $p ), pkcut_ui_allowed_html() ) . '</td>';
		echo '<td><a class="gdk-ad" href="' . esc_url( get_edit_post_link( $p->get_parent_id() ? $p->get_parent_id() : $p->get_id() ) ) . '">' . esc_html( wp_strip_all_tags( $p->get_name() ) ) . '</a>' . ( $yeni ? ' <span class="gdk-yeni">YENİ</span>' : '' ) . ( $r['ozellik'] !== '' ? '<div class="gdk-renk">' . esc_html( $r['ozellik'] ) . '</div>' : '' ) . '</td>';
		echo '<td><code class="gdk-sku">' . esc_html( $sku !== '' ? $sku : '— stok kodu yok' ) . '</code>' . wp_kses( pkcut_kesim_barkod( $sku ), pkcut_ui_allowed_html() ) . wp_kses( pkcut_kesim_stok( $p ), pkcut_ui_allowed_html() ) . wp_kses( pkcut_ready_pid_summary($p->get_id()), pkcut_ui_allowed_html() ) . wp_kses( pkcut_ready_order_entry($p->get_id()), pkcut_ui_allowed_html() ) . '</td>';
		echo '<td class="gdk-c-a"><span class="gdk-adet">' . (int) $r['adet'] . '</span></td>';
		echo '<td class="gdk-kay">' . wp_kses( implode( '<br>', $kay ), pkcut_ui_allowed_html() );
		if ( $r['tip'] === 'manuel' ) {
			echo '<br><small>Ekleyen: ' . esc_html( $r['ekleyen'] ) . '</small><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="gdk-np" data-pkcut-confirm="Bu satır listeden kaldırılsın mı?">' . wp_kses( wp_nonce_field( 'pkcut_kesim_manuel', '_wpnonce', true, false ), pkcut_ui_allowed_html() ) . '<input type="hidden" name="action" value="pkcut_kesim_manuel"><input type="hidden" name="sil" value="' . esc_attr( $r['mid'] ) . '"><button class="button-link gdk-sil">Listeden kaldır</button></form>';
		}
		echo '</td></tr>';
		echo '<tr class="gdk-r2"><td colspan="4"><div class="gdk-alan">' . wp_kses( pkcut_kesim_inputlar( $r['pid'] ), pkcut_ui_allowed_html() ) . '</div><div class="gdk-parca"></div></td></tr>';
		echo '</tbody>';
	}
	echo '</table></div></details>';
	}
	echo '<p class="description gdk-np">Site siparişleri "Hazırlanıyor" veya "Beklemede" durumundayken burada görünür; sipariş kargolanınca/tamamlanınca listeden kendiliğinden düşer. Elle eklenenler "Listeden kaldır" ile silinir. Ölçü, malzeme ve kesim bilgisi ürüne kaydedilir, aynı ürün tekrar gelince dolu gelir.</p>';
}

function pkcut_kesim_urunler() {
 if(!pkcut_kesim_yetkili())wp_die(esc_html__( 'You do not have permission.', 'plugkind-cut-board' ));
	$ids = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC' ) );
	echo '<div class="gdk-bar"><input type="search" id="gdk-filtre" placeholder="Ürün adı veya stok kodu ara…" style="min-width:280px"> <label><input type="checkbox" id="gdk-eksik"> Sadece ölçüsü eksik olanlar</label> <span class="gdk-ozet">' . count( $ids ) . ' ürün · yeni eklenen ürünler otomatik olarak en üstte görünür</span></div>';
	echo '<table class="widefat gdk-tbl gdk-urun-tbl"><thead><tr><th class="gdk-c-g">Ürün resmi</th><th>Ürün</th><th>Ürün kodu / stok</th></tr></thead>';
	foreach ( $ids as $id ) {
		$p = wc_get_product( $id );
		if ( ! $p ) continue;
		$liste = array( $p );
		if ( $p->is_type( 'variable' ) ) foreach ( $p->get_children() as $cid ) { $c = wc_get_product( $cid ); if ( $c && pkcut_kesim_hedef( $cid ) === (int) $cid ) $liste[] = $c; }
		foreach ( $liste as $i => $x ) {
			$sku  = (string) $x->get_sku();
			$ad   = wp_strip_all_tags( $x->get_name() );
			$var  = $i > 0;
			$eks  = pkcut_kesim_meta( $x->get_id(), 'olcu' ) === '' ? '1' : '0';
			$yeni = ! $var && ( time() - strtotime( get_post_field( 'post_date_gmt', $id ) . ' UTC' ) ) < 14 * DAY_IN_SECONDS;
			echo '<tbody class="gdk-item' . ( $var ? ' gdk-var' : '' ) . '" data-ara="' . esc_attr( mb_strtolower( $ad . ' ' . $sku . ' ' . $p->get_sku() ) ) . '" data-eksik="' . wp_kses( $eks, pkcut_ui_allowed_html() ) . '" data-grup="' . (int) $id . '">';
			echo '<tr class="gdk-r1"><td class="gdk-c-g" rowspan="2">' . wp_kses( pkcut_kesim_gorsel( $x ), pkcut_ui_allowed_html() ) . '</td><td>' . ( $var ? '↳ ' : '' ) . '<a class="gdk-ad" href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( $ad ) . '</a>' . ( $yeni ? ' <span class="gdk-yeni">YENİ</span>' : '' ) . ( get_post_status( $id ) !== 'publish' ? ' <em>(' . esc_html( get_post_status( $id ) ) . ')</em>' : '' ) . ( ! $var && $p->is_type( 'variable' ) ? '<div class="gdk-renk">Ana ürün — varyasyonlar boş bıraktığı alanı buradan alır</div>' : '' ) . '</td><td><code class="gdk-sku">' . esc_html( $sku !== '' ? $sku : '—' ) . '</code>' . wp_kses( pkcut_kesim_barkod( $sku ), pkcut_ui_allowed_html() ) . wp_kses( pkcut_kesim_stok( $x ), pkcut_ui_allowed_html() ) . wp_kses( pkcut_ready_pid_summary($x->get_id()), pkcut_ui_allowed_html() ) . '<details class="gdk-ready-add-product gdk-np"><summary>+ Fazla kesim / üretilmiş stok ekle</summary>' . wp_kses( pkcut_ready_form($x->get_id()), pkcut_ui_allowed_html() ) . '</details><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="gdk-hizli gdk-np">' . wp_kses( wp_nonce_field( 'pkcut_kesim_manuel', '_wpnonce', true, false ), pkcut_ui_allowed_html() ) . '<input type="hidden" name="action" value="pkcut_kesim_manuel"><input type="hidden" name="pid" value="' . (int) $x->get_id() . '"><input type="hidden" name="geri" value="urunler"><input type="number" name="adet" min="1" value="1" title="Adet"><select name="kaynak"><option>Mağaza</option><option>Amazon</option><option>Çiçeksepeti</option><option>Pazarama</option><option>Hepsiburada</option><option>Trendyol</option><option>Trendyol 2</option><option>Toptan / teklif</option><option>Özel üretim</option><option>Stok için</option><option>Diğer</option></select><input type="text" name="ref" placeholder="Sipariş no"><input type="text" name="not" placeholder="Renk / not"><button class="button button-small button-primary">+ Kesime ekle</button></form></td></tr>';
			echo '<tr class="gdk-r2"><td colspan="2"><div class="gdk-alan">' . wp_kses( pkcut_kesim_inputlar( $x->get_id() ), pkcut_ui_allowed_html() ) . '</div></td></tr></tbody>';
		}
	}
	echo '</table>';
}



/* Renkten bağımsız ham kesim; bitmiş üründe ürün/rengi değiştirmez. */
function pkcut_cut_identity($pid){
 $p=wc_get_product($pid);if(!$p)return '';
 if(!$p->is_type('variation'))return 'p:'.(int)$pid;
 $attrs=$p->get_variation_attributes();foreach(array_keys($attrs) as $k)if(preg_match('/renk|color|colour/i',$k))unset($attrs[$k]);ksort($attrs);
 return 'v:'.$p->get_parent_id().':'.hash('sha256',wp_json_encode($attrs));
}
function pkcut_cut_model($pid){
 $start=pkcut_cut_identity($pid);if($start==='')return '';$seen=array($start=>true);$queue=array($start);$edges=array();
 foreach((array)get_option('pkcut_cut_color_pairs',array()) as $pair){$x=pkcut_cut_identity((int)($pair['a']??0));$y=pkcut_cut_identity((int)($pair['b']??0));if(!$x||!$y)continue;$edges[$x][]=$y;$edges[$y][]=$x;}
 while($queue){$x=array_shift($queue);foreach($edges[$x]??array() as $y)if(!isset($seen[$y])){$seen[$y]=true;$queue[]=$y;}}
 $ids=array_keys($seen);sort($ids);return $ids[0];
}
function pkcut_cut_parts($text){
 $s=str_replace(array('×','*',','),array('x','x','.'),pkcut_ready_norm($text));$parts=array();
 foreach(preg_split('/[\r\n\/;]+/u',$s) as $seg){$seg=trim($seg);if($seg==='')continue;$bits=explode('=',$seg);if(count($bits)>2)return '';
  $name=preg_replace('/\s+/u','',$bits[0]);$name=preg_replace_callback('/\d+(?:\.\d+)?/',function($m){return rtrim(rtrim(number_format((float)$m[0],6,'.',''),'0'),'.');},$name);
  $q=isset($bits[1])?trim($bits[1]):'1';if(!$name||!is_numeric($q)||(float)$q<=0)return ''; $parts[$name]=($parts[$name]??0)+(float)$q;
 }
 if(!$parts)return '';ksort($parts);return wp_json_encode($parts);
}
function pkcut_cut_recipe_equal($a,$b){
 $pa=pkcut_cut_parts($a['olcu']??'');$pb=pkcut_cut_parts($b['olcu']??'');$ma=pkcut_ready_norm($a['malzeme']??'');$mb=pkcut_ready_norm($b['malzeme']??'');
 return $pa!==''&&$ma!==''&&$pa===$pb&&$ma===$mb;
}
function pkcut_cut_matches($pid1,$r1,$pid2,$r2){
 if(!pkcut_cut_recipe_equal($r1,$r2))return false;
 if((int)$pid1===(int)$pid2)return true;$a=pkcut_cut_model($pid1);return $a!==''&&$a===pkcut_cut_model($pid2);
}
function pkcut_cut_product_label($pid){$p=wc_get_product($pid);return $p?trim($p->get_sku().' · '.wp_strip_all_tags($p->get_name())):'Ürün #'.(int)$pid;}
function pkcut_cut_cancel_recipe($c){$r=$c['recipe']['recipe']??array();return !empty($r['olcu'])&&!empty($r['malzeme'])?$r:pkcut_ready_recipe((int)$c['pid']);}
function pkcut_cut_pair_form($a,$b){
 if(!current_user_can('manage_options')||(int)$a===(int)$b)return '';
 return '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="gdk-color-approve">'.wp_nonce_field('pkcut_cut_pair','_wpnonce',true,false).'<input type="hidden" name="action" value="pkcut_cut_pair"><input type="hidden" name="a" value="'.(int)$a.'"><input type="hidden" name="b" value="'.(int)$b.'"><label><input type="checkbox" name="color_only" value="1" required>Model ve ölçü aynı; yalnızca renk farklı.</label> <button class="button">Renk eşleşmesini onayla</button></form>';
}
add_action('admin_post_pkcut_cut_pair',function(){
 if(!current_user_can('manage_options'))wp_die(esc_html__( 'Administrator permission required.', 'plugkind-cut-board' ));check_admin_referer('pkcut_cut_pair');$a=absint($_POST['a']??0);$b=absint($_POST['b']??0);
 if(!$a||!$b||$a===$b||!wc_get_product($a)||!wc_get_product($b)||empty($_POST['color_only']))wp_die('İki ürünü ve yalnızca renk farkı onayını kontrol edin.');
 $ra=pkcut_ready_recipe($a);$rb=pkcut_ready_recipe($b);if(!pkcut_cut_recipe_equal($ra,$rb))wp_die('Ürün kartlarındaki tam parça ölçüleri, adetleri ve malzeme aynı olmalı. Önce ürün kartlarını kontrol edin.');
 $p=(array)get_option('pkcut_cut_color_pairs',array());$key=min($a,$b).':'.max($a,$b);$p[$key]=array('a'=>$a,'b'=>$b,'u'=>get_current_user_id(),'t'=>time());update_option('pkcut_cut_color_pairs',$p,false);
 pkcut_ready_reconcile();wp_safe_redirect(admin_url('admin.php?page=pkcut-kesim-panosu&tab=eslesme&gdkmsg=renkok'));exit;
});
function pkcut_cut_matching_page(){
 if(!current_user_can('manage_options'))wp_die(esc_html__( 'Administrator permission required.', 'plugkind-cut-board' ));pkcut_ready_reconcile();$a=pkcut_ready_store();$demands=pkcut_ready_demands();
 echo '<div class="gdk-admin-card"><h2>Tamamlanmış kesim stoğu ile sipariş eşleşmeleri</h2><p>Yalnızca fiziksel kesimi stoğa kaydedilmiş ürünler gösterilir. Model, tam parça ölçüleri, parça adetleri ve malzeme aynıysa renk farkı ham kesime engel olmaz.</p><table class="widefat striped"><thead><tr><th>Tamamlanmış kesim stoğu</th><th>Siparişteki ürün / renk</th><th>Durum</th></tr></thead><tbody>';$n=0;
 foreach($a['lots'] as $id=>$lot){if(($lot['type']??'')!=='cut'||(int)($lot['qty']??0)<1)continue;$left=pkcut_ready_left($a,$id);
  foreach($demands as $target=>$d){$assigned=0;$have=0;foreach($a['alloc'][$target]??array() as $x){$have+=(int)$x['qty'];if($x['lot']===$id)$assigned+=(int)$x['qty'];}
   if(!$assigned&&(!$left||!empty($d['cut'])||!empty($d['made'])||$have>=$d['qty']))continue;if(!pkcut_ready_lot_can_match($a,$lot,$d))continue;$n++;
   $origin=$lot['origin']??'';$cancel=$a['cancel'][$origin]??null;echo '<tr><td><b>'.esc_html(pkcut_cut_product_label($lot['pid'])).'</b><br>'.($cancel?'İptalden kesim stoğuna eklendi · '.esc_html(($cancel['channel']??'Trendyol').' #'.$cancel['ref']):'Tamamlanmış kesim stoğu').' · '.(int)$lot['qty'].' ürünlük set<br><small>'.esc_html($lot['recipe']['olcu'].' · '.$lot['recipe']['malzeme']).'</small></td><td><b>'.esc_html(pkcut_cut_product_label($d['pid'])).'</b><br>'.esc_html($d['ref']).' · '.(int)$d['qty'].' adet<br>'.((int)$d['pid']!==(int)$lot['pid']?'Renk / ürün kartı farklı; kesim ortak.':'Aynı ürün / renk.').'</td><td>'.($assigned?'<b>Siparişe ayrıldı: '.wp_kses( $assigned, pkcut_ui_allowed_html() ).' set</b>':'<b>Eşleşir: '.wp_kses( min($left,max(0,$d['qty']-$have)), pkcut_ui_allowed_html() ).' set</b>').'</td></tr>';
  }
 }
 if(!$n)echo '<tr><td colspan="3">Şu anda tamamlanmış kesim stoğuyla eşleşen açık sipariş yok.</td></tr>';echo '</tbody></table><p><a class="button" href="'.esc_url(admin_url('admin.php?page=pkcut-kesim-panosu&tab=stok#GDK-READY')).'">Tamamlanmış kesim stoğunu gör</a></p></div>';pkcut_cut_manual_match();
}
/* Site iptalleri de fiziksel stok onayı bekleyen kayıtlara girer. */
function pkcut_cut_capture_site_cancel($oid){
 $o=wc_get_order($oid);if(!$o||!$o->has_status('cancelled')||$o->get_meta('_gdk_merged_into'))return;
 return pkcut_ready_mutate(function($a)use($o){foreach($o->get_items() as $iid=>$item){$pid=$item->get_variation_id()?:$item->get_product_id();if(!$pid)continue;$id='wc-'.$iid;$old=$a['cancel'][$id]??array();$recipe=array();foreach($a['recipes'] as $r)if(($r['target']??'')==='w:'.$iid){$recipe=$r;break;}if(!$recipe)$recipe=array('pid'=>$pid,'recipe'=>pkcut_ready_recipe($pid));$p=wc_get_product($pid);
  $a['cancel'][$id]=array('pid'=>$pid,'qty'=>(int)$item->get_quantity(),'handled'=>(int)($old['handled']??0),'recipe'=>$old['recipe']??$recipe,'target'=>'w:'.$iid,'live'=>0,'ref'=>$o->get_order_number(),'channel'=>'Site','sku'=>$p?$p->get_sku():'','ad'=>$item->get_name(),'reason'=>'Site siparişi iptal edildi. Fiziksel kesimi kontrol edin.','t'=>$o->get_date_modified()?$o->get_date_modified()->getTimestamp():time());
 }return $a;});
}
add_action('woocommerce_order_status_cancelled','pkcut_cut_capture_site_cancel');
function pkcut_cut_workflow_done($entry,$enabled,$qty=0){
 if($qty>0&&isset($entry['qty'])&&(int)$entry['qty']!==$qty)return array();if(isset($entry['done'])&&is_array($entry['done']))return array_intersect_key(array_filter($entry['done']),$enabled);$keys=array_keys(pkcut_cut_steps());$index=array_search($entry['step']??'',$keys,true);return $index===false?array():array_intersect_key(array_fill_keys(array_slice($keys,0,$index+1),true),$enabled);
}
function pkcut_cut_workflow_flags($entry,$enabled,$qty=0){
 if($qty>0&&isset($entry['qty'])&&(int)$entry['qty']!==$qty)$entry=array();$done=pkcut_cut_workflow_done($entry,$enabled,$qty);$production=array_diff_key($enabled,array('pack'=>true));$produced=!empty($entry['produced'])||($production&&!array_diff_key($production,$done));$packed=!empty($entry['packed'])||isset($done['pack']);return array('produced'=>(bool)$produced,'packed'=>(bool)$packed,'ready'=>$produced&&$packed);
}
function pkcut_cut_workflow_reduce($entry,$enabled,$qty,$mode,$step,$desired,$required=false){
 if(!in_array($mode,array('set','all','reset','legacy','produced'),true)||($mode==='set'&&!isset($enabled[$step]))||($mode==='legacy'&&$step!==''&&!isset($enabled[$step])))return new WP_Error('asama','Geçerli aşama seçin.');if(isset($entry['qty'])&&(int)$entry['qty']!==$qty)$entry=array();$done=pkcut_cut_workflow_done($entry,pkcut_cut_steps(),$qty);
 if($mode==='all'){if($required&&array_diff_key($enabled,$done))return new WP_Error('zorunlu','Zorunlu aşamaları önce işaretleyin.');$entry['produced']=true;$entry['packed']=true;}elseif($mode==='produced'){$entry['produced']=$desired;if(!$desired)$done=array_intersect_key($done,array('pack'=>true));}elseif($mode==='set'){if($desired){$miss=pkcut_cut_missing_needs($step,$done,$enabled);if($miss&&!current_user_can('manage_options'))return new WP_Error('sira','Önce bitmesi gereken aşama: '.implode(', ',$miss));$done[$step]=true;}else unset($done[$step]);}elseif($mode==='reset'){$done=array();$entry['produced']=false;$entry['packed']=false;}else{$done=array_diff_key($done,$enabled);$keys=array_keys($enabled);$index=array_search($step,$keys,true);if($index!==false)foreach(array_slice($keys,0,$index+1) as $s)$done[$s]=true;$entry['produced']=false;$entry['packed']=false;}
 $last='';foreach(array_keys($enabled) as $s){if(!isset($done[$s]))break;$last=$s;}$entry['done']=$done;$entry['step']=$last;$entry['qty']=$qty;return $entry;
}
function pkcut_cut_workflow_status($entry,$enabled,$cut=true,$qty=0){
 if(!$cut)return 'Kesim bekliyor';$flags=pkcut_cut_workflow_flags($entry,$enabled,$qty);if($flags['ready'])return 'Üretim tamamlandı · Paketlendi · Kargoya hazır';if($flags['produced'])return 'Üretim tamamlandı · Paketleme bekliyor';if($flags['packed'])return 'Paketlendi · Üretim devam ediyor';return 'Kesim tamamlandı · Üretim devam ediyor';
}
function pkcut_cut_workflow_order_html($target,$d,$entry,$enabled,$cut=true,$return='cards'){
 $qty=(int)$d['qty'];$done=pkcut_cut_workflow_done($entry,$enabled,$qty);$flags=pkcut_cut_workflow_flags($entry,$enabled,$qty);$required=(bool)get_option('pkcut_cut_workflow_required',false);$h='<div class="gdk-card-workflow-order" data-workflow-target="'.esc_attr($target).'"><b>'.esc_html($d['ref']).' · '.$qty.' adet</b><p class="gdk-workflow-status'.($flags['ready']?' gdk-workflow-done':'').'">'.esc_html(pkcut_cut_workflow_status($entry,$enabled,$cut,$qty)).'</p>';if(isset($entry['qty'])&&(int)$entry['qty']!==$qty)$h.='<p class="gdk-workflow-note">Sipariş adedi değişti; üretim durumunu yeniden onaylayın.</p>';foreach($entry['stock_notes']??array() as $note)$h.='<p class="gdk-workflow-note">'.esc_html($note).'</p>';$hidden=wp_nonce_field('pkcut_cut_workflow','_wpnonce',true,false).'<input type="hidden" name="action" value="pkcut_cut_workflow"><input type="hidden" name="target" value="'.esc_attr($target).'"><input type="hidden" name="return_to" value="'.esc_attr($return).'">';if($enabled)$h.='<p class="gdk-workflow-note">'.($required?'Aşama işaretleri zorunlu.':'Aşama işaretleri isteğe bağlı, bilgi amaçlıdır.').'</p><div class="gdk-card-workflow-steps">';foreach($enabled as $s=>$label){$complete=isset($done[$s]);$pkcut_flow_lock=!$complete&&pkcut_cut_missing_needs($s,$done,$enabled);$pkcut_flow_due=$cut&&!$complete&&!$pkcut_flow_lock&&pkcut_cut_step_required($s);$h.='<form class="gdk-workflow-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">'.$hidden.'<input type="hidden" name="mode" value="set"><input type="hidden" name="step" value="'.esc_attr($s).'"><input type="hidden" name="done" value="'.($complete?'0':'1').'"><button type="submit" class="button gdk-workflow-toggle'.($complete?' gdk-workflow-checked':'').($pkcut_flow_due?' gdk-workflow-due':'').($pkcut_flow_lock?' gdk-workflow-locked':'').'" aria-pressed="'.($complete?'true':'false').'"'.((!$cut||($pkcut_flow_lock&&!current_user_can('manage_options')))?' disabled':'').' title="'.esc_attr($pkcut_flow_lock?(current_user_can('manage_options')?'Yönetici: sırayı atlayabilirsiniz · ':'').'Önce bitmeli: '.implode(', ',pkcut_cut_missing_needs($s,$done,$enabled)):($complete?$label.' işaretini geri al':$label.' tamamlandı olarak işaretle')).'">'.($complete?'✓ ':'○ ').esc_html($label).'</button></form>'; }if($enabled)$h.='</div>';$h.='<form class="gdk-workflow-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">'.$hidden.'<input type="hidden" name="mode" value="produced"><input type="hidden" name="done" value="'.($flags['produced']?'0':'1').'"><button type="submit" class="button gdk-workflow-toggle'.($flags['produced']?' gdk-workflow-checked':'').'" role="checkbox" aria-checked="'.($flags['produced']?'true':'false').'"'.(!$cut?' disabled':'').'>'.($flags['produced']?'✓ ':'□ ').'Üretim tamamlandı</button></form>';$h.='<form class="gdk-workflow-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">'.$hidden.'<input type="hidden" name="mode" value="'.($flags['ready']?'reset':'all').'"><button type="submit" class="button'.($flags['ready']?'':' button-primary').'"'.(!$cut?' disabled':'').'>'.($flags['ready']?'Tamamlandı işaretini geri al':'Üretim ve paketleme tamamlandı').'</button></form>'.pkcut_cut_delivery_html($target,$flags['produced'],$d).'<span class="gdk-workflow-feedback" role="status" aria-live="polite"></span></div>';return $h;
}
function pkcut_cut_workflow_card_data(){
 if(!current_user_can('manage_options'))return array('cards'=>array(),'orders'=>array(),'complete'=>array(),'ready'=>array());$enabled=pkcut_cut_enabled_steps();$workflow=(array)get_option('pkcut_cut_workflow',array());$out=array('cards'=>array(),'orders'=>array(),'complete'=>array());foreach(pkcut_ready_demands() as $target=>$d){$key=$d['card_key']??$d['key'];$entry=pkcut_cut_workflow_with_stock($workflow[$target]??array(),$target,$d,pkcut_ready_store());$html=pkcut_cut_workflow_order_html($target,$d,$entry,$enabled,true);$out['orders'][$target]=$html;$out['cards'][$key]=($out['cards'][$key]??'').$html;$flags=pkcut_cut_workflow_flags($entry,$enabled,(int)$d['qty']);$out['complete'][$key]=($out['complete'][$key]??true)&&$flags['produced'];$out['ready'][$key]=($out['ready'][$key]??true)&&$flags['ready'];}return $out;
}
function pkcut_cut_card_workflows(){return pkcut_cut_workflow_card_data()['cards'];}
function pkcut_biten_gun(){return max(1,min(365,(int)get_option('pkcut_biten_gun',7)));}
function pkcut_cut_flow(){$f=get_option('pkcut_cut_flow',null);if(is_array($f)&&$f)return $f;$on=(array)get_option('pkcut_cut_workflow_steps',array());$o=array();foreach(array('collect'=>'Toplama','grind'=>'Taşlama','paint'=>'Boya','pack'=>'Paket') as $k=>$l)$o[]=array('key'=>$k,'label'=>$l,'on'=>in_array($k,$on,true),'needs'=>array());return $o;}
function pkcut_cut_steps(){$o=array();foreach(pkcut_cut_flow() as $x)if(!empty($x['key']))$o[$x['key']]=(string)$x['label'];return $o;}
function pkcut_cut_enabled_steps(){$f=get_option('pkcut_cut_flow',null);if(is_array($f)&&$f){$o=array();foreach($f as $x)if(!empty($x['on'])&&!empty($x['key']))$o[$x['key']]=(string)$x['label'];return $o;}return array_intersect_key(pkcut_cut_steps(),array_flip((array)get_option('pkcut_cut_workflow_steps',array())));}
function pkcut_cut_missing_needs($step,$done,$enabled){$miss=array();foreach(pkcut_cut_flow() as $x)if(($x['key']??'')===$step)foreach((array)($x['needs']??array()) as $n)if(isset($enabled[$n])&&empty($done[$n]))$miss[]=$enabled[$n];return $miss;}
function pkcut_cut_step_required($step){foreach(pkcut_cut_flow() as $x)if(($x['key']??'')===$step&&!empty($x['req']))return true;return (bool)get_option('pkcut_cut_workflow_required',false);}
add_action('admin_post_pkcut_cut_steps',function(){if(!current_user_can('manage_options'))wp_die(esc_html__( 'Administrator permission required.', 'plugkind-cut-board' ));check_admin_referer('pkcut_cut_steps');$keys=array_keys(pkcut_cut_steps());$selected=array_values(array_intersect($keys,array_map('sanitize_key',(array)wp_unslash($_POST['steps']??array()))));update_option('pkcut_cut_workflow_steps',$selected,false);$gdkf=get_option('pkcut_cut_flow',null);if(is_array($gdkf)&&$gdkf){foreach($gdkf as $gi=>$gx)$gdkf[$gi]['on']=in_array($gx['key'],$selected,true);update_option('pkcut_cut_flow',$gdkf,false);}update_option('pkcut_cut_workflow_required',!empty($_POST['require_steps']),false);if(isset($_POST['biten_gun']))update_option('pkcut_biten_gun',max(1,min(365,absint($_POST['biten_gun']))),false);wp_safe_redirect(admin_url('admin.php?page=pkcut-kesim-panosu&tab=ekayarlar&gdkmsg=asamaok'));exit;});
function pkcut_cut_workflow_apply($target,$mode,$step,$desired){
 $demands=pkcut_ready_demands();$d=$demands[$target]??null;if(!$d)return new WP_Error('siparis','Bu sipariş artık açık üretim listesinde değil.');$stock=pkcut_ready_store();$ready=0;foreach($stock['alloc'][$target]??array() as $x)$ready+=(int)$x['qty'];if(empty($d['cut'])&&empty($d['made'])&&$ready<$d['qty'])return new WP_Error('kesim','Önce kesimi tamamlayın.');$enabled=pkcut_cut_enabled_steps();$lock='pkcut_cut_workflow_lock';$locked=add_option($lock,time(),'','no');if(!$locked&&(int)get_option($lock)>0&&(int)get_option($lock)<time()-30){delete_option($lock);$locked=add_option($lock,time(),'','no');}if(!$locked)return new WP_Error('mesgul','Başka bir aşama kaydediliyor. Tekrar deneyin.');
 try{$a=(array)get_option('pkcut_cut_workflow',array());$entry=pkcut_cut_workflow_reduce(pkcut_cut_workflow_with_stock($a[$target]??array(),$target,$d,$stock),$enabled,(int)$d['qty'],$mode,$step,$desired,(bool)get_option('pkcut_cut_workflow_required',false));if(is_wp_error($entry))return $entry;$entry['u']=get_current_user_id();$entry['t']=time();$entry['pid']=$d['pid'];$entry['ref']=$d['ref'];$a[$target]=$entry;$saved=update_option('pkcut_cut_workflow',$a,false);if(!$saved&&get_option('pkcut_cut_workflow')!==$a)return new WP_Error('kayit','Aşamalar kaydedilemedi. Tekrar deneyin.');}finally{delete_option($lock);}return true;
}
add_action('wp_ajax_pkcut_cut_workflow',function(){if(!current_user_can('manage_options'))wp_send_json_error(array('message'=>esc_html__( 'Administrator permission required.', 'plugkind-cut-board' )),403);check_ajax_referer('pkcut_cut_workflow','_wpnonce');$r=pkcut_cut_workflow_apply(sanitize_text_field(wp_unslash($_POST['target']??'')),sanitize_key($_POST['mode']??'legacy'),sanitize_key($_POST['step']??''),!empty($_POST['done']));if(is_wp_error($r))wp_send_json_error(array('message'=>$r->get_error_message()),400);wp_send_json_success(pkcut_cut_workflow_card_data());});
add_action('admin_post_pkcut_cut_workflow',function(){if(!current_user_can('manage_options'))wp_die(esc_html__( 'Administrator permission required.', 'plugkind-cut-board' ));check_admin_referer('pkcut_cut_workflow');$r=pkcut_cut_workflow_apply(sanitize_text_field(wp_unslash($_POST['target']??'')),sanitize_key($_POST['mode']??'legacy'),sanitize_key($_POST['step']??''),!empty($_POST['done']));if(is_wp_error($r))wp_die(esc_html($r->get_error_message()));$return=sanitize_key( wp_unslash( $_POST['return_to'] ?? '' ) ) ==='cards'?'admin.php?page=pkcut-kesim-panosu&gdkmsg=asamaok':'admin.php?page=pkcut-kesim-panosu&tab=ekayarlar&gdkmsg=asamaok#GDK-WORKFLOW';wp_safe_redirect(admin_url($return));exit;});

function pkcut_cut_workflow_shipped_entry($entry,$ship){
 $qty=(int)($ship['qty']??0);if($qty<1||(int)($entry['qty']??0)>$qty||(int)($ship['total_qty']??0)>$qty)return $entry;
 $entry['done']=array_fill_keys(array_keys(pkcut_cut_steps()),true);$entry['step']='pack';$entry['produced']=true;$entry['packed']=true;$entry['qty']=$qty;$entry['pid']=(int)($ship['pid']??0);$entry['ref']=$ship['ref']??'';$entry['auto_shipping']=true;$entry['shipping_state']=$ship['state']??'Kargoda';$entry['t']=(int)($ship['t']??time());return $entry;
}
function pkcut_cut_workflow_sync_shipping($ships){
 $groups=array();foreach($ships as $id=>$s){$target=$s['target']??(strpos((string)$id,'w:')===0?$id:'');if(!$target||empty($s['qty']))continue;if(!isset($groups[$target])){$groups[$target]=$s;$groups[$target]['qty']=0;}$groups[$target]['qty']+=(int)$s['qty'];}
 if(!$groups)return;$lock='pkcut_cut_workflow_lock';if(!add_option($lock,time(),'','no'))return;try{$a=(array)get_option('pkcut_cut_workflow',array());$before=$a;foreach($groups as $target=>$s)$a[$target]=pkcut_cut_workflow_shipped_entry($a[$target]??array(),$s);if($a!==$before)update_option('pkcut_cut_workflow',$a,false);}finally{delete_option($lock);}
}
add_action('update_option_pkcut_cut_shipments',function($old,$new){pkcut_cut_workflow_sync_shipping((array)$new);},10,2);
add_action('woocommerce_order_status_changed',function($id,$old,$new,$order){if(!in_array($new,array('hezarfen-shipped','shipped','completed'),true))return;if(!$order)$order=wc_get_order($id);if(!$order)return;$ships=array();foreach($order->get_items() as $iid=>$item)$ships['w:'.$iid]=array('target'=>'w:'.$iid,'pid'=>$item->get_variation_id()?:$item->get_product_id(),'qty'=>$item->get_quantity(),'ref'=>'Site #'.$order->get_order_number(),'state'=>$new==='completed'?'Sipariş tamamlandı':'Kargoda','t'=>time());pkcut_cut_workflow_sync_shipping($ships);},20,4);
function pkcut_cut_shipping_workflow_html($s){if(!empty($s['manual_delivery'])){return '<span class="gdk-shipping-workflow">'.(!empty(pkcut_cut_workflow_flags($s['workflow']??array(),pkcut_cut_steps(),(int)($s['qty']??0))['produced'])?'<b>✓ Üretim tamamlandı</b>':'').'<small>'.esc_html(($s['state']??'')==='Elden verildi'?'✓ Elden teslim edildi':'✓ Kargoya verildi — manuel onay').'</small><small>'.esc_html(($s['u']??'').' · '.wp_date('d.m.Y H:i',(int)$s['t'])).'</small></span>';}if((int)($s['total_qty']??0)>(int)($s['qty']??0))return '<small>Gönderilen adet tamamlandı; kalan ürünler üretimde.</small>';$h='<span class="gdk-shipping-workflow"><b>✓ Üretim ve paketleme tamamlandı</b><small>';foreach(pkcut_cut_steps() as $label)$h.='✓ '.esc_html($label).' · ';return $h.'</small><small>Kargo bilgisiyle otomatik tamamlandı.</small></span>';}


/* Manuel sevk ve elden teslim onayları: kayıtlar silinmeden arşivlenir. */
function pkcut_cut_delivery_finished($target){$a=(array)get_option('pkcut_cut_manual_delivery',array());return isset($a[$target]);}
add_filter('pkcut_kesim_satirlar',function($rows){
 $a=(array)get_option('pkcut_cut_manual_delivery',array());$keys=array();foreach($a as $target=>$s)if(strpos($target,'w:')!==0&&!empty($s['key']))$keys[$s['key']]=true;
 foreach($rows as $key=>$r)if(isset($keys[$r['key']??$key]))unset($rows[$key]);return $rows;
},998);
function pkcut_cut_delivery_modes($target,$d){
 foreach((array)get_option('pkcut_cut_shipments',array()) as $s){$st=$s['state']??'';if(($s['target']??'')===$target&&in_array($st,array('Kargoda','Teslim edildi','Teslim edildi — tamamlandı','Sipariş tamamlandı'),true))return array();}
 if(strpos($target,'w:')===0){$item=class_exists('WC_Order_Factory')?WC_Order_Factory::get_order_item((int)substr($target,2)):false;$o=$item?wc_get_order($item->get_order_id()):false;if(!$o||!$o->has_status(array('processing','on-hold')))return array();return array('ship'=>'Manuel kargoya verildi','hand'=>'Elden verildi');}
 if(strpos($target,'r:z')===0&&($d['channel']??'')==='ozel')return array('ship'=>'Manuel kargoya verildi','hand'=>'Elden verildi');
 if(strpos($target,'r:m')!==0)return array();$manual=(array)get_option('pkcut_kesim_manuel',array());if(!isset($manual[substr($target,3)]))return array();
 $modes=array('ship'=>'Manuel kargoya verildi');if(($d['channel']??'')==='site')$modes['hand']='Elden verildi';return $modes;
}
function pkcut_cut_delivery_html($target,$produced=false,$d=array()){
 if(!current_user_can('manage_options'))return '';$modes=pkcut_cut_delivery_modes($target,$d);if(!$modes)return '';
 $hidden=wp_nonce_field('pkcut_cut_delivery','_wpnonce',true,false).'<input type="hidden" name="action" value="pkcut_cut_delivery"><input type="hidden" name="target" value="'.esc_attr($target).'">';
 $h='<div class="gdk-manual-delivery" style="margin-top:10px"><b>Teslim / kargo onayı</b><p class="description">Onaylanan iş alttaki Biten işler listesine geçer.</p>';
 foreach($modes as $mode=>$label){
  $h.='<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin:6px 0">'.$hidden.'<input type="hidden" name="mode" value="'.$mode.'">';
  $h.='<button type="submit" class="button gdk-workflow-toggle gdk-manual-delivery-button" role="checkbox" aria-checked="false">□ '.esc_html($label).'</button></form>';
 }
 return $h.'</div>';
}
function pkcut_cut_delivery_restore_html($s){
 if(empty($s['manual_target'])||!current_user_can('manage_options'))return '';
 return '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin-top:6px">'.wp_nonce_field('pkcut_cut_delivery','_wpnonce',true,false).'<input type="hidden" name="action" value="pkcut_cut_delivery"><input type="hidden" name="mode" value="restore"><input type="hidden" name="target" value="'.esc_attr($s['manual_target']).'"><button class="button button-small">Teslim / kargo onayını geri al</button></form>';
}
add_action('admin_post_pkcut_cut_delivery',function(){
 if(!current_user_can('manage_options'))wp_die(esc_html__( 'Administrator permission required.', 'plugkind-cut-board' ));check_admin_referer('pkcut_cut_delivery');
 $target=sanitize_text_field(wp_unslash($_POST['target']??''));$mode=sanitize_key($_POST['mode']??'');
 if(!in_array($mode,array('ship','hand','restore'),true))wp_die('Geçerli teslim durumu seçin.');
 $lock='pkcut_cut_delivery_lock';if(!add_option($lock,time(),'','no')){if((int)get_option($lock)<time()-30){delete_option($lock);if(!add_option($lock,time(),'','no'))wp_die('Başka bir teslim kaydı yapılıyor. Tekrar deneyin.');}else wp_die('Başka bir teslim kaydı yapılıyor. Tekrar deneyin.');}
 try{
  $a=(array)get_option('pkcut_cut_manual_delivery',array());
  if($mode==='restore'){unset($a[$target]);}
  elseif(!isset($a[$target])){
   $demands=pkcut_ready_demands();$d=$demands[$target]??null;if(!$d)wp_die('Bu sipariş açık üretim listesinde bulunamadı.');
   $w=(array)get_option('pkcut_cut_workflow',array());$entry=pkcut_cut_workflow_with_stock($w[$target]??array(),$target,$d,pkcut_ready_store());$flags=pkcut_cut_workflow_flags($entry,pkcut_cut_enabled_steps(),(int)$d['qty']);
   if(!isset(pkcut_cut_delivery_modes($target,$d)[$mode]))wp_die('Bu kaynak için manuel teslim onayı kullanılamaz.');
   $shop=$d['shop']??trim(explode('#',(string)$d['ref'],2)[0]);$ad=$d['ad']??'';
   if(strpos($target,'r:m')===0){$man=(array)get_option('pkcut_kesim_manuel',array());$m=$man[substr($target,3)]??array();$shop=$m['kaynak']??$shop;}
   if($shop==='Site')$shop='Site / Mağaza';
   $a[$target]=array('manual_target'=>$target,'target'=>$target,'key'=>$d['key'],'pid'=>(int)$d['pid'],'ad'=>$ad,'qty'=>(int)$d['qty'],'ref'=>$d['ref'],'store'=>$shop?:'Diğer','state'=>$mode==='hand'?'Elden verildi':'Kargoda','tracking'=>'','t'=>time(),'u'=>wp_get_current_user()->display_name,'manual_delivery'=>true,'workflow'=>$entry);
  }
  if(!update_option('pkcut_cut_manual_delivery',$a,false)&&get_option('pkcut_cut_manual_delivery',array())!==$a)wp_die('Teslim kaydı kaydedilemedi. Tekrar deneyin.');
 }finally{delete_option($lock);}
 wp_safe_redirect(admin_url('admin.php?page=pkcut-kesim-panosu#GDK-SHIPPING'));exit;
});
function pkcut_cut_shipping_rows(){
 $ships=(array)get_option('pkcut_cut_shipments',array());$orders=wc_get_orders(array('status'=>array('hezarfen-shipped','shipped','completed'),'date_modified'=>'>'.(time()-pkcut_biten_gun()*DAY_IN_SECONDS),'limit'=>100,'orderby'=>'date','order'=>'DESC'));foreach($orders as $o){$trk=(string)$o->get_meta('_gd_aras_tracking_no');foreach($o->get_items() as $iid=>$item){$pid=$item->get_variation_id()?:$item->get_product_id();$ships['w:'.$iid]=array('pid'=>$pid,'ad'=>$item->get_name(),'qty'=>$item->get_quantity(),'ref'=>'Site #'.$o->get_order_number(),'state'=>$o->has_status('completed')?'Sipariş tamamlandı':'Kargoda','tracking'=>$trk,'t'=>$o->get_date_modified()?$o->get_date_modified()->getTimestamp():0);}}$automatic=array();foreach($ships as $id=>$s){$target=$s['target']??(strpos((string)$id,'w:')===0?$id:'');if($target)$automatic[$target]=true;}foreach((array)get_option('pkcut_cut_manual_delivery',array()) as $target=>$s)if(!isset($automatic[$target]))$ships['manual:'.$target]=$s;$ships=array_filter($ships,function($s){return (int)($s['t']??0)>=time()-pkcut_biten_gun()*DAY_IN_SECONDS;});uasort($ships,function($x,$y){return ($y['t']??0)<=>($x['t']??0);});return $ships;
}
function pkcut_cut_shipping_panel(){
 if(!current_user_can('manage_options'))return;
 $ships=pkcut_cut_shipping_rows();$stores=array();
 foreach($ships as $x){
  $ref=trim((string)($x['ref']??''));$name=trim((string)($x['store']??explode('#',$ref,2)[0]));
  if($name==='Site')$name='Site / Mağaza';if($name==='')$name='Diğer';
  $state=$x['state']??'Kargoda';$complete=in_array($state,array('Teslim edildi','Teslim edildi — tamamlandı','Sipariş tamamlandı','Elden verildi'),true);
  if($state==='Teslim edildi')$x['state']='Teslim edildi — tamamlandı';
  if(!isset($stores[$name]))$stores[$name]=array('rows'=>array(),'shipping'=>0,'complete'=>0);
  $stores[$name]['rows'][]=$x;$stores[$name][$complete?'complete':'shipping']++;
 }
 uksort($stores,function($a,$b){if($a==='Site / Mağaza')return $b===$a?0:-1;if($b==='Site / Mağaza')return 1;return strnatcasecmp($a,$b);});
 echo '<section class="gdk-admin-card gdk-shipping-panel gdk-np" id="GDK-SHIPPING"><h2>Biten işler</h2><p>Son '.(int)pkcut_biten_gun().' günün işleri mağazalara göre ayrılır. Siparişleri görmek için mağaza kartını açın.</p><div class="gdk-finished-stores" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr));gap:18px;align-items:start">';
 foreach($stores as $name=>$store){
  echo '<details class="gdk-finished-store" style="min-width:0;border:1px solid #dcdcde;border-radius:8px;padding:14px"><summary style="cursor:pointer;font-weight:600;font-size:15px">'.esc_html($name).' · '.count($store['rows']).' ürün satırı<br><small style="font-weight:400">Kargoda: '.(int)$store['shipping'].' · Teslim edildi / tamamlandı: '.(int)$store['complete'].'</small></summary><div class="gdk-shipping-scroll" style="margin-top:12px"><table class="widefat striped"><thead><tr><th>Sipariş / ürün</th><th>Durum</th><th>Adet / takip no</th></tr></thead><tbody>';
  foreach($store['rows'] as $x){
   echo '<tr><td><b>'.esc_html($x['ref']??'').'</b><br>'.esc_html(!empty($x['pid'])?pkcut_cut_product_label($x['pid']):($x['ad']??'')).'</td><td><b>'.esc_html($x['state']??'Kargoda').'</b><br>'.wp_kses( pkcut_cut_shipping_workflow_html($x), pkcut_ui_allowed_html() ).wp_kses( pkcut_cut_delivery_restore_html($x), pkcut_ui_allowed_html() ).'</td><td>'.(int)($x['qty']??0).' adet'.(!empty($x['manual_delivery'])?'':' · '.esc_html(!empty($x['tracking'])?$x['tracking']:(($x['state']??'')==='Elden verildi'?'Elden teslim':'Takip no yok'))).'</td></tr>';
  }
  echo '</tbody></table></div></details>';
 }
 if(!$stores)echo '<p>Son bir haftada biten iş yok.</p>';
 echo '</div><p class="description">Son '.(int)pkcut_biten_gun().' gün · Kargo bilgileri bağlı kanallardan otomatik gelir. Manuel kargo ve elden teslimler kartlardaki düğmelerle onaylanabilir.</p></section>';
}

function pkcut_cut_shipments_from_ty($packages){
 $found=array();foreach($packages as $pk){$st=$pk['status']??($pk['shipmentPackageStatus']??'');if(!in_array($st,array('Shipped','Delivered'),true))continue;$ref=(string)($pk['orderNumber']??'');$pkg=(string)($pk['shipmentPackageId']??($pk['id']??''));if(!$ref||!$pkg)continue;
 foreach((array)($pk['lines']??array()) as $ln){$lineStatus=$ln['orderLineItemStatusName']??$st;if(in_array($lineStatus,array('Cancelled','UnSupplied'),true))continue;$sku=(string)($ln['merchantSku']??($ln['stockCode']??''));$bk=(string)($ln['barcode']??'');$pid=pkcut_ty_urun_bul($sku,$bk);$id='ty:'.$pkg.':'.($ln['id']??md5($bk.'|'.$sku));$found[$id]=array('pid'=>$pid,'ad'=>$ln['productName']??$sku,'qty'=>(int)($ln['quantity']??0),'ref'=>'Trendyol #'.$ref,'target'=>pkcut_ready_target_ty(array('ref'=>$ref,'bk'=>$bk,'sku'=>$sku)),'state'=>$st==='Delivered'?'Teslim edildi':'Kargoda','tracking'=>(string)($pk['cargoTrackingNumber']??''),'t'=>(int)(($pk['lastModifiedDate']??($pk['orderDate']??time()*1000))/1000));}}
 $a=(array)get_option('pkcut_cut_shipments',array());$a=array_merge($a,$found);foreach($a as $id=>$x)if(($x['t']??0)<time()-90*DAY_IN_SECONDS)unset($a[$id]);uasort($a,function($x,$y){return $y['t']<=>$x['t'];});if(count($a)>500)$a=array_slice($a,0,500,true);update_option('pkcut_cut_shipments',$a,false);
}
function pkcut_cut_extra_page(){
 if(!current_user_can('manage_options'))wp_die(esc_html__( 'Administrator permission required.', 'plugkind-cut-board' ));pkcut_google_settings();pkcut_cut_cancel_settings();pkcut_cut_stock_settings();$enabled=pkcut_cut_enabled_steps();$workflow=(array)get_option('pkcut_cut_workflow',array());$stock=pkcut_ready_store();$demands=pkcut_ready_demands();$required=(bool)get_option('pkcut_cut_workflow_required',false);
 echo wp_kses( '<div class="gdk-admin-card"><h2>Üretim aşamaları — yalnızca yönetici</h2><p><a class="button" href="'.esc_url(admin_url('admin.php?page=pkcut-akis')).'">Aşama adları, yeni aşama, sıra ve “önce bitmeli” bağlantıları → Üretim Akışı</a></p><p>Açık aşamalar kesim kartlarında bilgi amaçlı görünür. İsteğe bağlı aşama işaretleri, üretim ve paketleme onayını engellemez.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">'.wp_kses( wp_nonce_field('pkcut_cut_steps','_wpnonce',true,false), pkcut_ui_allowed_html() ).'<input type="hidden" name="action" value="pkcut_cut_steps">', pkcut_ui_allowed_html() );foreach(pkcut_cut_steps() as $key=>$label)echo wp_kses( '<label style="margin-right:18px"><input type="checkbox" name="steps[]" value="'.esc_attr($key).'"'.checked(isset($enabled[$key]),true,false).'> '.esc_html($label).'</label>', pkcut_ui_allowed_html() );echo wp_kses( '<p><label><input type="checkbox" name="require_steps" value="1"'.checked($required,true,false).'> Aşama işaretlerini zorunlu tut</label> <small>Kapalıyken tek düğmeyle üretim ve paketleme tamamlanır.</small></p><p><label>Biten işler listesinde son <input type="number" name="biten_gun" min="1" max="365" value="'.esc_attr(pkcut_biten_gun()).'" style="width:70px"> günün işleri görünsün</label> <small>Kargoya verilen ve teslim edilen işler bu süre boyunca listede kalır.</small></p>'.pkcut_ui_dil_alani().'<button class="button button-primary">Aşama ayarlarını kaydet</button></form></div><div class="gdk-admin-card" id="GDK-WORKFLOW"><h2>Üretim ve paketleme</h2><table class="widefat striped"><thead><tr><th>Sipariş / ürün</th><th>Kesim</th><th>Üretim durumu ve aşamalar</th></tr></thead><tbody>', pkcut_ui_allowed_html() );
 foreach($demands as $target=>$d){$ready=0;foreach($stock['alloc'][$target]??array() as $x)$ready+=(int)$x['qty'];$cut=!empty($d['cut'])||!empty($d['made'])||$ready>=$d['qty'];echo '<tr><td><b>'.esc_html(pkcut_cut_product_label($d['pid'])).'</b><br>'.esc_html($d['ref']).' · '.(int)$d['qty'].' adet</td><td>'.($cut?'Kesim tamamlandı':'Kesim bekliyor').'</td><td>'.wp_kses( pkcut_cut_workflow_order_html($target,$d,pkcut_cut_workflow_with_stock($workflow[$target]??array(),$target,$d,$stock),$enabled,$cut,'settings'), pkcut_ui_allowed_html() ).'</td></tr>';}if(!$demands)echo '<tr><td colspan="3">Açık üretim siparişi yok.</td></tr>';echo '</tbody></table></div>';pkcut_cut_shipping_panel();
}

function pkcut_match_colors($text){
 $text=' '.pkcut_kesim_norm($text).' ';$found=array();foreach(array('siyah'=>array('siyah','black'),'beyaz'=>array('beyaz','white'),'gri'=>array('gri','gray','grey'),'kahverengi'=>array('kahverengi','kahve','brown'),'kirmizi'=>array('kirmizi','red'),'mavi'=>array('mavi','blue'),'yesil'=>array('yesil','green'),'sari'=>array('sari','sarisi','yellow'),'altin'=>array('altin','gold'),'gumus'=>array('gumus','silver'),'bej'=>array('bej','beige'),'pembe'=>array('pembe','pink'),'turuncu'=>array('turuncu','orange')) as $key=>$names)foreach($names as $name)if(preg_match('/(?<![a-z])'.preg_quote($name,'/').'(?![a-z])/',$text)){$found[]=$key;break;}return $found;
}
function pkcut_match_suggestions($ad,$sku,$exclude=0,$limit=5,$respect_color=false){
 $scores=pkcut_kesim_oneriler($ad.' '.$sku,PHP_INT_MAX);$code=preg_replace('/[^a-z0-9]/','',pkcut_kesim_norm($sku));$name=pkcut_kesim_norm($ad);$colors=$respect_color?pkcut_match_colors($ad):array();
 foreach($scores as $id=>&$score){if((int)$id===(int)$exclude){$score=0;continue;}$p=wc_get_product($id);if(!$p){$score=0;continue;}$other=preg_replace('/[^a-z0-9]/','',pkcut_kesim_norm($p->get_sku()));$similar=0;if($code!==''&&$other!=='')similar_text($code,$other,$similar);$score=round(max($score*.7+$similar*.3,$similar>=75?$similar*.9:0,$name!==''&&$name===pkcut_kesim_norm($p->get_name())?100:0));if($colors){$otherColors=pkcut_match_colors($p->get_name().' '.implode(' ',$p->is_type('variation')?$p->get_variation_attributes():array()));if($otherColors&&!array_intersect($colors,$otherColors))$score=round($score*.65);}}unset($score);arsort($scores);
 return array_slice(array_filter($scores,function($v){return $v>=35;}),0,$limit,true);
}
function pkcut_cut_manual_match(){
 $picked=sanitize_text_field(wp_unslash($_GET['match_product']??''));$stock=pkcut_ready_store();$sources=array();foreach($stock['lots'] as $lotId=>$lot){if(($lot['type']??'')!=='cut'||(int)($lot['qty']??0)<1)continue;$left=pkcut_ready_left($stock,$lotId);if($left>0)$sources[(int)$lot['pid']]=($sources[(int)$lot['pid']]??0)+$left;}if($picked===''&&$sources){$first=(int)array_key_first($sources);$p=wc_get_product($first);if($p)$picked=$p->get_sku().' — '.wp_strip_all_tags($p->get_name()).' ['.$first.']';}$pid=0;if(preg_match('/\[(\d+)\]$/',$picked,$m))$pid=(int)$m[1];if(!$pid&&$picked!=='')$pid=(int)wc_get_product_id_by_sku($picked);$source=$pid?wc_get_product($pid):null;
 echo '<div class="gdk-admin-card" id="GDK-SIMILAR"><h2>Benzer ürünler — başlık ve stok kodu</h2>';if($sources){echo '<p>Kesim stoğundaki ürünün benzerleri otomatik gösterilir. Başka stok ürününü seçebilirsiniz:</p><p>';foreach($sources as $id=>$left){$p=wc_get_product($id);if(!$p)continue;$value=$p->get_sku().' — '.wp_strip_all_tags($p->get_name()).' ['.$id.']';echo '<a class="button" style="margin:0 8px 8px 0" href="'.esc_url(add_query_arg(array('page'=>'pkcut-kesim-panosu','tab'=>'eslesme','match_product'=>$value),admin_url('admin.php'))).'#GDK-SIMILAR">'.esc_html($p->get_sku()).' · '.wp_kses( $left, pkcut_ui_allowed_html() ).' kullanılabilir set</a>';}echo '</p>';}echo '<form method="get" action="'.esc_url(admin_url('admin.php')).'" style="margin:16px 0"><input type="hidden" name="page" value="pkcut-kesim-panosu"><input type="hidden" name="tab" value="eslesme"><label>Ürün başlığı / stok kodu <input type="text" name="match_product" list="gdk-match-products" value="'.esc_attr($picked).'" placeholder="Ürünü listeden seçin" style="width:420px;max-width:100%" required></label> <button class="button button-primary">Benzer ürünleri bul</button></form><datalist id="gdk-match-products">';
 foreach(get_posts(array('post_type'=>array('product','product_variation'),'post_status'=>array('publish','private','draft'),'numberposts'=>-1,'fields'=>'ids')) as $id){$p=wc_get_product($id);if(!$p||$p->is_type('variable'))continue;echo '<option value="'.esc_attr($p->get_sku().' — '.wp_strip_all_tags($p->get_name()).' ['.$id.']').'"></option>';}
 echo '</datalist>';
 if($picked!==''&&!$source)echo '<p>Ürünü öneri listesinden seçin.</p>';
 if($source){echo '<h3>'.esc_html(pkcut_cut_product_label($pid)).'</h3><p>Başlık ve stok kodu benzerliğine göre öneriler:</p>';$scores=pkcut_match_suggestions($source->get_name(),$source->get_sku(),$pid,5);$sr=pkcut_ready_recipe($pid);echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px">';
 foreach($scores as $id=>$score){$p=wc_get_product($id);if(!$p)continue;$r=pkcut_ready_recipe($id);$same=pkcut_cut_recipe_equal($sr,$r);$ok=pkcut_cut_matches($pid,$sr,$id,$r);$img=$p->get_image_id()?wp_get_attachment_image_url($p->get_image_id(),'thumbnail'):wc_placeholder_img_src('thumbnail');echo '<div class="gdk-ready-entry" style="display:block"><div style="display:flex;align-items:center;gap:12px"><img src="'.esc_url($img).'" alt="" width="64" height="64" loading="lazy"><span><b>'.esc_html(pkcut_cut_product_label($id)).'</b><br>Başlık / stok kodu benzerliği: %'.wp_kses( $score, pkcut_ui_allowed_html() ).'</span></div><p>'.($same?'Parça ölçüleri, adetleri ve malzeme aynı.':(empty($sr['olcu'])||empty($sr['malzeme'])||empty($r['olcu'])||empty($r['malzeme'])?'Ürün kartında kesim ölçüsü veya malzeme eksik.':'Kesim parça ölçüleri, adetleri veya malzeme farklı.')).'</p><details><summary>Kesim bilgilerini karşılaştır</summary><p><b>'.esc_html($source->get_sku()).':</b> '.esc_html(($sr['olcu']?:'Ölçü girilmemiş').' · '.($sr['malzeme']?:'Malzeme girilmemiş')).'<br><b>'.esc_html($p->get_sku()).':</b> '.esc_html(($r['olcu']?:'Ölçü girilmemiş').' · '.($r['malzeme']?:'Malzeme girilmemiş')).'</p></details><p><a href="'.esc_url(add_query_arg(array('page'=>'pkcut-kesim-panosu','tab'=>'eslesme','shop_q'=>$p->get_sku(),'match_product'=>$p->get_sku().' — '.wp_strip_all_tags($p->get_name()).' ['.$id.']'),admin_url('admin.php'))).'#GDK-SHOP-MATCH">Mağazalardaki eşleşmelerini gör</a></p>'.($ok?'<b>Kesim eşleşmesi zaten tanımlı.</b>':($same?wp_kses( pkcut_cut_pair_form($pid,$id), pkcut_ui_allowed_html() ):'<a href="'.esc_url(admin_url('admin.php?page=pkcut-kesim-panosu&tab=urunler')).'">Ürün kartını kontrol et</a>')).'</div>';}
 echo '</div>';if(!$scores)echo '<p>Benzer başlık / stok kodu olan ürün bulunamadı.</p>';echo '<p><small>Eşleşme onayı stok oluşturmaz; yalnızca gerçekten tamamlanmış kesim stoğu siparişe ayrılır.</small></p>';
 }
 echo '</div>';
}
function pkcut_cut_cancel_settings(){
 $a=pkcut_ready_store();$pending=array_filter($a['cancel'],function($c){return !empty($c['recipe']['cut'])&&(int)($c['qty']??0)>(int)($c['handled']??0);});
 echo '<details class="gdk-admin-card" id="GDK-CANCEL-CUT"><summary><b>Kesimi tamamlanmış iptalden stok ekle ('.count($pending).')</b></summary>';
 if(!$pending)echo '<p>Kesimi tamamlanmış, stoğa eklenmeyi bekleyen iptal yok.</p>';
 foreach($pending as $id=>$c){if(empty($c['pid']))continue;echo '<div class="gdk-ready-entry"><b>'.esc_html(pkcut_cut_product_label($c['pid'])).' · '.esc_html(($c['channel']??'Trendyol').' #'.$c['ref']).'</b>'.wp_kses( pkcut_ready_form($c['pid'],$id,pkcut_cut_cancel_recipe($c),max(0,$c['qty']-(int)$c['handled'])), pkcut_ui_allowed_html() ).'</div>';}
 echo '</details><details class="gdk-admin-card"><summary><b>+ Tamamlanmış kesim / hazır ürün stoğu ekle</b></summary>'.wp_kses( pkcut_ready_form(), pkcut_ui_allowed_html() ).'<datalist id="gdk-ready-products">';foreach(get_posts(array('post_type'=>array('product','product_variation'),'post_status'=>array('publish','private','draft'),'numberposts'=>-1,'fields'=>'ids')) as $id){$p=wc_get_product($id);if(!$p||$p->is_type('variable'))continue;echo wp_kses( pkcut_ready_product_option($p), pkcut_ui_allowed_html() );}echo '</datalist></details>';
 echo '<details class="gdk-admin-card"><summary><b>Onaylı renk eşleşmeleri</b></summary>';$pairs=(array)get_option('pkcut_cut_color_pairs',array());if(!$pairs)echo '<p>Manuel renk eşleşmesi yok. Aynı modelin renk varyasyonları otomatik eşleşir.</p>';foreach($pairs as $pair)echo '<p>'.esc_html(pkcut_cut_product_label($pair['a']).' ile '.pkcut_cut_product_label($pair['b'])).'</p>';echo '<a href="'.esc_url(admin_url('admin.php?page=pkcut-kesim-panosu&tab=eslesme')).'">Ürün eşleşmesi ekle</a></details>';
}


function pkcut_cut_stock_settings(){
 if(!current_user_can('manage_options'))return;$a=pkcut_ready_store();echo '<details class="gdk-admin-card"><summary><b>Stok yönetimi / üretildi olarak aktar</b></summary>';
 $n=0;foreach($a['lots'] as $id=>$l){$left=pkcut_ready_left($a,$id);if(!$left)continue;$n++;echo '<div class="gdk-ready-entry"><b>'.esc_html(pkcut_cut_product_label($l['pid'])).'</b><span>'.($l['type']==='cut'?'Kesimi hazır':'Hazır ürün').' · kullanılabilir '.wp_kses( $left, pkcut_ui_allowed_html() ).' set / adet</span>'.wp_kses( pkcut_ready_move_form($id,$l,$left), pkcut_ui_allowed_html() ).'</div>';}
 if(!$n)echo '<p>Siparişe ayrılmamış hazır stok yok.</p>';
 if(!empty($a['moves'])){echo '<details><summary>Stok hareket geçmişi</summary>';foreach(array_reverse($a['moves']) as $m)echo '<p>'.esc_html(wp_date('d.m.Y H:i',$m['t']).' · '.$m['qty'].' adet · '.($m['mode']==='convert'?'Hazır ürüne aktarıldı':($m['mode']==='cancel-return'?'İptalden geri alındı':'Kullanıldı')).' · '.($m['note']??($m['ref']??''))).'</p>';echo '</details>';}echo '</details>';
}

}


add_action( 'admin_enqueue_scripts', function ( $hook ) {
    if ( 'toplevel_page_pkcut-kesim-panosu' !== $hook || ! pkcut_kesim_yetkili() ) return;
    wp_enqueue_style( 'plugkind-cut-board', plugins_url( 'assets/board.css', __FILE__ ), array(), PKCUT_VERSION );
    wp_enqueue_script( 'plugkind-cut-board', plugins_url( 'assets/board.js', __FILE__ ), array(), PKCUT_VERSION, true );
    $config = array(
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce' => wp_create_nonce( 'pkcut_kesim' ),
        'host' => pkcut_site_host(),
        'siteName' => pkcut_site_adi(),
        'workflows' => pkcut_cut_workflow_card_data(),
        'siteIcon' => (string) get_site_icon_url( 32 ),
        'logoHost' => preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
    );
    wp_add_inline_script( 'plugkind-cut-board', 'window.PlugkindCutBoard = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
} );
