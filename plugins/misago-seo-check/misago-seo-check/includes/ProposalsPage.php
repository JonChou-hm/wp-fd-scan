<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 「タイトル案」画面（無料版。0.9.6 で直販版から移した）。
 * AIが出したタイトル案から書く記事を選び、AIが付けた設計表（読む人・答え・見出しと疑問）を見る。
 * 直販版があれば AI が下書きを作る。無料版だけなら、設計表を見て自分で書き、できた記事と結びつける。
 */
final class ProposalsPage {

	/** 直販版（書く機能）が動いているか。 */
	public static function agent_ready() {
		return (bool) did_action( 'aiag_agent_loaded' );
	}

	public static function page() {
		if ( ! current_user_can( 'aiag_manage' ) ) {
			wp_die( esc_html__( '権限がありません。', 'misago-seo-check' ) );
		}
		$nonce = wp_create_nonce( 'wp_rest' );
		$root  = esc_url_raw( rest_url( 'aiag/v1/' ) );
		$agent = self::agent_ready();
		$posts = array();
		foreach ( get_posts( array( 'post_type' => 'post', 'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ), 'numberposts' => 50, 'orderby' => 'ID', 'order' => 'DESC' ) ) as $p ) {
			$posts[] = array( 'id' => (int) $p->ID, 'title' => $p->post_title ? $p->post_title : '（タイトルなし）' );
		}
		?>
		<div class="wrap aiag-wrap" id="aiag-pp">
			<h1>タイトル案</h1>
			<?php if ( $agent ) : ?>
			<p>AIが出したタイトル案から、記事にしたいものを選んでください（一度に<?php echo (int) Proposals::MAX_SELECTED; ?>本まで）。<br>
			［選んだ題名で書いてもらう］を押すと、「作成待ち」に並びます（まだ記事はできていません）。<br>
			そのあと、ホームの［AI エージェントに頼む］で「今週の作業」を選んで［コピー］し、AI のチャットに貼り付けて送ると、AI が1日1本ずつ下書きを作ります。できた記事は「AIでつくる」→「記事」タブで確かめて承認すると、予約公開されます。<br>
			題名を直したいときは、題名の横の［題名を直す］を押してください（まだ書いていない案だけ）。</p>
			<?php else : ?>
			<p>AIが出したタイトル案から、書きたい記事を選んでください。選んだ案には、AIが<strong>記事の設計表</strong>（誰が読むか・何に答えるか・見出しごとの疑問と入れる言葉）を付けます。<br>
			設計表を見ながらご自身で書き、書き終わったら［書いた記事と結びつける］で記事を選んでください。同じテーマの案が二度出なくなります。</p>
			<?php endif; ?>
			<p class="description">AIへの頼み方の例：「MISAGO SEO で、キーワードからタイトル案を10件出して」「選んだタイトル案に設計表を付けて」</p>

			<h2>案（まだ選んでいない）</h2>
			<div class="aiag-box">
				<table class="widefat striped"><thead><tr><th style="width:30px"><input type="checkbox" id="pp-all"></th><th>タイトル</th><th>キーワード</th><th>種類</th><th>AIのメモ</th></tr></thead><tbody id="pp-proposed"></tbody></table>
				<p><button type="button" class="button button-primary" id="pp-select"><?php echo esc_html( $agent ? '選んだ題名で書いてもらう' : '選んだ案を書く記事に決める' ); ?></button> <button type="button" class="button" id="pp-reject">選んだ案を見送る</button> <span id="pp-msg"></span></p>
				<div id="pp-done" class="notice notice-success inline" hidden><p></p></div>
			</div>
			<h2><?php echo esc_html( $agent ? '作成待ち・作成中' : '書く記事（選んだ案）' ); ?></h2>
			<div class="aiag-box"><table class="widefat striped"><thead><tr><th style="width:30px"></th><th>タイトルと設計表</th><th>状態</th><th>選んだ日</th></tr></thead><tbody id="pp-selected"></tbody></table>
			<p><button type="button" class="button" id="pp-back">選んだ案を、まだ選んでいない案に戻す</button></p></div>
			<h2>記事になった案</h2>
			<div class="aiag-box"><table class="widefat striped"><thead><tr><th>タイトル</th><th>記事</th></tr></thead><tbody id="pp-used"></tbody></table></div>
		</div>
		<?php $aiag_js = Admin::capture( function () use ( $agent, $nonce, $posts, $root ) { ?>
		(function(){
			var root=<?php echo wp_json_encode( $root ); ?>, nonce=<?php echo wp_json_encode( $nonce ); ?>, agent=<?php echo $agent ? 'true' : 'false'; ?>, posts=<?php echo wp_json_encode( $posts ); ?>;
			function api(path,method,body){if(root.indexOf('?')>=0)path=path.replace('?','&');return fetch(root+path,{method:method||'GET',credentials:'same-origin',headers:{'X-WP-Nonce':nonce,'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined}).then(function(r){return r.json();});}
			function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML.replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
			var $=function(id){return document.getElementById(id);};
			var stJa={selected:agent?'作成待ち':'書く予定',writing:'作成中'};
			function checked(sel){return Array.prototype.map.call(document.querySelectorAll(sel+' input[type=checkbox]:checked'),function(x){return +x.value;});}
			function design(p,open){
				var d=p.design;
				if(!d||!d.sections) return '<div class="description">設計表はまだありません。AIに「選んだタイトル案に設計表を付けて」と頼んでください。</div>';
				return '<details'+(open?' open':'')+'><summary>記事の設計表</summary>'+'<p>読む人：'+esc(d.reader)+'<br>答え：'+esc(d.answer)+'</p><ol>'+d.sections.map(function(x){return '<li><b>'+esc(x.h2)+'</b> ― '+esc(x.question)+((x.kws&&x.kws.length)?'（入れる言葉：'+x.kws.map(esc).join('、')+'）':'')+'</li>';}).join('')+'</ol></details>';
			}
			function titled(p,bold){
				var t=bold?'<b>'+esc(p.title)+'</b>':esc(p.title);
				return '<span data-tview="'+p.id+'">'+t+' <button type="button" class="button-link" data-tedit="'+p.id+'">題名を直す</button></span>'+
					'<span data-tform="'+p.id+'" hidden><input type="text" class="large-text" data-tinput="'+p.id+'" value="'+esc(p.title)+'"> <button type="button" class="button button-primary button-small" data-tsave="'+p.id+'">保存する</button> <button type="button" class="button button-small" data-tcancel="'+p.id+'">やめる</button> <span class="description" data-tmsg="'+p.id+'"></span></span>';
			}
			function linker(p){
				if(agent||p.status!=='selected') return '';
				return '<div style="margin-top:6px"><select data-link="'+p.id+'"><option value="">書いた記事を選ぶ</option>'+posts.map(function(x){return '<option value="'+x.id+'">'+esc(x.title)+'</option>';}).join('')+'</select> <button type="button" class="button button-small" data-linkbtn="'+p.id+'">書いた記事と結びつける</button></div>';
			}
			function load(){
				api('admin/proposals?status=proposed').then(function(d){
					$('pp-proposed').innerHTML=(d.items||[]).map(function(p){return '<tr><td><input type="checkbox" value="'+p.id+'"></td><td>'+titled(p,false)+(p.design?design(p,false):'')+'</td><td>'+esc(p.keywords.join(' ＋ '))+'</td><td>'+esc(p.kind_label)+'</td><td class="meta">'+esc(p.note)+'</td></tr>';}).join('')||'<tr><td colspan="5">案はありません。AIに「タイトル案を10件出して」と頼んでください。</td></tr>';
					$('pp-msg').textContent=(agent?'作成待ち ':'選んだ案 ')+d.waiting+' / '+d.max+' 本';
				});
				Promise.all([api('admin/proposals?status=selected'),api('admin/proposals?status=writing')]).then(function(r){
					var items=(r[0].items||[]).concat(r[1].items||[]);
					$('pp-selected').innerHTML=items.map(function(p){return '<tr><td>'+(p.status==='selected'?'<input type="checkbox" value="'+p.id+'">':'')+'</td><td>'+(p.status==='selected'?titled(p,true):'<b>'+esc(p.title)+'</b>')+design(p,!agent)+linker(p)+'</td><td>'+esc(stJa[p.status]||p.status)+'</td><td>'+esc((p.selected_at||'').slice(0,10))+'</td></tr>';}).join('')||'<tr><td colspan="4">ありません。</td></tr>';
				});
				api('admin/proposals?status=used').then(function(d){
					$('pp-used').innerHTML=(d.items||[]).map(function(p){return '<tr><td>'+esc(p.title)+'</td><td>'+(p.post_id?'<a href="post.php?post='+p.post_id+'&action=edit">記事 '+p.post_id+'</a>':'')+'</td></tr>';}).join('')||'<tr><td colspan="2">ありません。</td></tr>';
				});
			}
			$('pp-all').addEventListener('change',function(e){document.querySelectorAll('#pp-proposed input[type=checkbox]').forEach(function(x){x.checked=e.target.checked;});});
			$('pp-select').addEventListener('click',function(){var ids=checked('#pp-proposed'); if(!ids.length){alert('案を選んでください。');return;} api('admin/proposals/select','POST',{ids:ids}).then(function(r){ if(r.code){ alert(r.message+'\n'+(r.data&&r.data.hint||'')); } else if(agent){ var d=$('pp-done'); d.querySelector('p').innerHTML='<strong>'+(r.selected||ids.length)+'本を「作成待ち」に入れました（まだ記事はできていません）。</strong><br>次は、<a href="admin.php?page=aiag&tab=home#aiag-home-kind">ホーム</a>の［AI エージェントに頼む］で「今週の作業」を選んで［コピー］し、AI のチャットに貼り付けて送ってください。AI が1日1本ずつ下書きを作ります。'; d.hidden=false; } load(); });});
			$('pp-reject').addEventListener('click',function(){var ids=checked('#pp-proposed'); if(!ids.length) return; api('admin/proposals/status','POST',{ids:ids,to:'rejected'}).then(load);});
			$('pp-back').addEventListener('click',function(){var ids=checked('#pp-selected'); if(!ids.length) return; api('admin/proposals/status','POST',{ids:ids,to:'proposed'}).then(load);});
			$('pp-selected').addEventListener('click',function(e){
				var id=e.target.getAttribute('data-linkbtn'); if(!id) return;
				var sel=document.querySelector('select[data-link="'+id+'"]'); if(!sel||!sel.value){alert('書いた記事を選んでください。');return;}
				api('admin/proposals/'+id+'/link','POST',{post_id:+sel.value}).then(function(r){ if(r.code) alert(r.message); load(); });
			});
			document.addEventListener('click',function(e){
				var t=e.target, id;
				if((id=t.getAttribute('data-tedit'))){ document.querySelector('[data-tview="'+id+'"]').hidden=true; document.querySelector('[data-tform="'+id+'"]').hidden=false; return; }
				if((id=t.getAttribute('data-tcancel'))){ document.querySelector('[data-tview="'+id+'"]').hidden=false; document.querySelector('[data-tform="'+id+'"]').hidden=true; return; }
				if((id=t.getAttribute('data-tsave'))){ var v=document.querySelector('[data-tinput="'+id+'"]').value; t.disabled=true; api('admin/proposals/'+id+'/title','POST',{title:v}).then(function(r){ t.disabled=false; if(r.code){ document.querySelector('[data-tmsg="'+id+'"]').textContent=r.message+(r.data&&r.data.hint?' '+r.data.hint:''); return; } load(); }); }
			});
			load();
		})();
		<?php
		} ); Admin::inline_script( $aiag_js );
	}
}
