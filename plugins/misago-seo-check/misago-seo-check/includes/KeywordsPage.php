<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 「キーワード」画面：メイン → サブ → サブサブ の3段で登録する（14.2）。
 */
final class KeywordsPage {

	public static function page() {
		if ( ! current_user_can( 'aiag_manage' ) ) {
			wp_die( esc_html__( '権限がありません。', 'misago-seo-check' ) );
		}
		$nonce = wp_create_nonce( 'wp_rest' );
		$root  = esc_url_raw( rest_url( 'aiag/v1/' ) );
		?>
		<div class="wrap" id="aiag-kw">
			<h1>キーワード</h1>
			<p>メインキーワードの下にサブ、その下にサブサブを登録します。<strong>下の段には、上の段の言葉を書きません。</strong>検索する言葉は、上からつないだ言葉になります。</p>
			<p class="aiag-kw-example">例：メイン「<b>リフォーム</b>」→ サブ「<b>費用</b>」→ サブサブ「<b>相場</b>」 ＝ 検索する言葉「リフォーム 費用 相場」</p>
			<details class="aiag-box"><summary><strong>キーワードの入れ方（はじめに読んでください）</strong></summary>
				<ol>
					<li><strong>メイン（1〜10個）</strong>：いちばん見つけてほしい、検索される大きな言葉。サービス名・業種・資格・制度の名前など（例：相続、車庫証明、外壁塗装）。サービスごとに1つが目安です。<strong>記事のタイトルには、どれか1つのメインが必ず入ります。</strong></li>
					<li><strong>サブ（メイン1つに5〜15個）</strong>：メインと一緒に検索される言葉だけを書きます。地域・料金・費用・比較・流れ・必要書類・相談先・失敗・初心者向け など（例：メイン「相続」の下に「手続き」「○○市」）。</li>
					<li><strong>サブサブ（サブ1つに数個）</strong>：もっと具体的な疑問・したいことだけを書きます（例：「相続」→「手続き」の下に「期限」。検索する言葉は「相続 手続き 期限」）。</li>
				</ol>
				<p>たくさん入れるほど、AIは重ならないテーマを長く作れ、1本の記事も深く書けます。自分で入れなくても大丈夫です。AIに「サイトを読んで、キーワードをメイン・サブ・サブサブで入れて」と頼むと、AIが入れます。そのあと、<strong>要らないものはここで削除し、今大事なサービスの言葉はAIに「○○のキーワードを増やして」と頼んでください</strong>（AIはキーワードを足せますが、消せません）。</p>
			</details>

			<h2>追加する</h2>
			<table class="form-table">
				<tr><th>どの下に入れるか</th><td><select id="kw-parent"><option value="0">（メインキーワードとして登録）</option></select></td></tr>
				<tr><th>キーワード</th><td><input id="kw-term" class="regular-text" placeholder="例：手続き"> <p class="description" id="kw-preview">上の段の言葉は書きません。</p></td></tr>
				<tr><th>種類</th><td><select id="kw-kind">
					<?php foreach ( Keywords::KIND_LABELS as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
				<tr><th>大切さ</th><td><select id="kw-priority"><option value="">指定しない</option><option value="1">1（いちばん大切）</option><option value="2">2</option><option value="3">3</option></select></td></tr>
			</table>
			<p><button class="button button-primary" id="kw-add">追加</button> <span id="kw-msg"></span></p>

			<h2>登録済み</h2>
			<div id="kw-check" class="aiag-kw-check" hidden></div>
			<p><label><input type="checkbox" id="kw-all"> すべて選ぶ</label> <button type="button" class="button" id="kw-bulk" disabled>選んだキーワードを削除</button> <span id="kw-bulk-msg"></span></p>
			<div id="kw-tree" class="aiag-box">読み込み中…</div>
			<p class="description">削除しても、順位の記録は残ります。同じキーワードをもう一度追加すると元に戻ります。メインやサブを削除すると、その下のキーワードも一緒に削除されます。</p>

			<h2>まとめて取り込む（CSV）</h2>
			<p class="description">1行に「検索語,種類,大切さ,地域,端末,親の検索語」。検索語は、その段の短い言葉でも、上からつないだ言葉でもかまいません（親の検索語は、上からつないだ言葉で書きます）。種類は <?php echo esc_html( implode( '・', array_keys( Keywords::KIND_LABELS ) ) ); ?>。親は、すでに登録済みか、同じCSVの上の行にあるものだけ使えます。<br>例：<code>相続,big,1</code> ／ <code>手続き,sub,,,,相続</code> ／ <code>○○市,local,,,,相続 手続き</code></p>
			<textarea id="kw-csv" rows="6" class="large-text code"></textarea>
			<p><button class="button" id="kw-import">取り込む</button> <span id="kw-csv-msg"></span></p>
		</div>
		<?php $aiag_js = Admin::capture( function () use ( $nonce, $root ) { ?>
		(function(){
			var root='<?php echo esc_js( $root ); ?>', nonce='<?php echo esc_js( $nonce ); ?>';
			var levels=<?php echo wp_json_encode( Keywords::LEVEL_LABELS, JSON_UNESCAPED_UNICODE ); ?>;
			function api(path,method,body){if(root.indexOf('?')>=0)path=path.replace('?','&');return fetch(root+path,{method:method||'GET',credentials:'same-origin',headers:{'X-WP-Nonce':nonce,'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined}).then(function(r){return r.json();});}
			function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML.replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
			function $(id){return document.getElementById(id);}
			var ISS={}, NAMES={};
			function load(){
				Promise.all([api('admin/keywords'),api('admin/keywords/issues')]).then(function(a){
					var d=a[0]; ISS=(a[1]&&a[1].issues)||{};
					var items=d.items||[], by={}, top=[];
					items.forEach(function(k){by[k.id]=k;k.children=[];});
					items.forEach(function(k){ if(k.parent_id&&by[k.parent_id]) by[k.parent_id].children.push(k); else top.push(k); });
					var html='', opts='<option value="0">（メインキーワードとして登録）</option>';
					(function walk(list){ list.forEach(function(k){
						var rank=k.latest_rank&&k.latest_rank.position!=null?(' ・ 順位 '+k.latest_rank.position):'';
						var iss=ISS[k.id]||[], fx=iss.filter(function(x){return x.fix;})[0];
						NAMES[k.id]=k.term;
						html+='<div class="kw-row lv'+k.level+(iss.length?' kw-bad':'')+'"><label><input type="checkbox" class="kw-pick" value="'+k.id+'" data-parent="'+(k.parent_id||0)+'"> <strong>'+esc(k.word||k.term)+'</strong></label>'+(k.level>1?' <span class="kw-full">検索する言葉：'+esc(k.term)+'</span>':'')+'<span class="kw-meta">'+esc(levels[k.level]||'')+' ・ '+esc(k.kind_label)+(k.priority?(' ・ 大切さ'+k.priority):'')+(k.last_used_at?' ・ 使用 '+esc(k.last_used_at.slice(0,10)):'')+rank+'</span> <a href="#" data-archive="'+k.id+'">削除</a>'
							+iss.map(function(x){return '<div class="kw-issue">'+esc(x.message)+'</div>';}).join('')
							+(fx?'<label class="kw-fixlbl"><input type="checkbox" class="kw-fix" value="'+k.id+'" data-label="'+esc(fx.fix_label)+'" checked> 直す：'+esc(fx.fix_label)+'</label>':'')+'</div>';
						if(k.level<3) opts+='<option value="'+k.id+'" data-term="'+esc(k.term)+'">'+(k.level===2?'　└ ':'')+esc(k.word||k.term)+(k.level>1?'（'+esc(k.term)+'）':'')+'</option>';
						walk(k.children);
					}); })(top);
					$('kw-tree').innerHTML=html||'まだ登録がありません。';
					var nb=Object.keys(ISS).length, nf=document.querySelectorAll('#kw-tree .kw-fix').length;
					$('kw-check').hidden=!nb;
					$('kw-check').innerHTML=nb?'<p><strong>⚠ 直したほうがよい行が '+nb+' 行あります。</strong>下の表で、⚠ の行に理由と直し方が出ています。'+(nf?'直せる行には、はじめからチェックが入っています。<br><button type="button" class="button button-primary" id="kw-fix-go">チェックした行を直す</button> <span class="description">押すと、直す前に一覧で確かめられます。押すまで表は変わりません。</span>':'')+'</p>'+(nb>nf?'<p class="description">チェックの無い ⚠ の行は、決まりだけでは直し方を決められない行です。消すか、どこかの下に入れ直してください（AI に「キーワード表の整理の案を出して」と頼むこともできます）。</p>':''):'';
					$('kw-all').checked=false; count();
					var cur=$('kw-parent').value; $('kw-parent').innerHTML=opts; $('kw-parent').value=cur||'0'; preview();
				});
			}
			function preview(){var o=$('kw-parent').selectedOptions[0], p=o&&o.dataset.term||'', w=$('kw-term').value.trim();$('kw-preview').textContent=p?('上の段の言葉（'+p+'）は書きません。検索する言葉：'+(p+' '+(w||'…'))):'メインキーワードは、いちばん大きな言葉を1つだけ書きます。';}
			$('kw-term').addEventListener('input',preview); $('kw-parent').addEventListener('change',preview);
			document.addEventListener('click',function(e){
				if(e.target.id!=='kw-fix-go')return;
				var picks=Array.prototype.filter.call(document.querySelectorAll('#kw-tree .kw-fix'),function(x){return x.checked;});
				if(!picks.length){aiagAlert('直す行にチェックを入れてください。');return;}
				var list=picks.map(function(x){return '・'+(NAMES[x.value]||'')+' → '+x.dataset.label;}).join('\n');
				aiagConfirm('次の '+picks.length+' 行を直します。よろしいですか？\n\n'+list,'直す').then(function(ok){ if(!ok) return;
					e.target.disabled=true;
					api('admin/keywords/fix','POST',{ids:picks.map(function(x){return +x.value;})}).then(function(r){ e.target.disabled=false; if(r.code){aiagAlert(r.message);return;} aiagAlert(r.fixed+' 行を直しました。'+(r.skipped&&r.skipped.length?'（'+r.skipped.length+' 行は、直し方が変わったので、もう一度確かめてください）':'')); load(); });
				});
			});
			$('kw-add').addEventListener('click',function(){
				var body={term:$('kw-term').value,parent_id:+$('kw-parent').value,kind:$('kw-kind').value,priority:$('kw-priority').value};
				api('admin/keywords','POST',body).then(function(r){ $('kw-msg').textContent=r.code?(r.message):((r.term?'「'+r.term+'」を':'')+(r.moved?('もう'+(r.moved_from?('「'+r.moved_from+'」の下に'):'メインに')+'あったので、選んだ所へ移しました（順位の記録はそのままです）'):'追加しました')+(r.issues&&r.issues.length?'。'+r.issues.map(function(x){return x.message;}).join(' '):'')+(r.similar&&r.similar.length?('。⚠ 「'+r.similar.join('」「')+'」と同じ言葉かもしれません（空白のあるなしだけが違います）。どちらで上げるか確かめてください'):'')); if(!r.code){$('kw-term').value='';} load(); });
			});
			$('kw-import').addEventListener('click',function(){
				api('admin/keywords','POST',{csv:$('kw-csv').value}).then(function(r){ $('kw-csv-msg').textContent=r.code?r.message:(r.added+'件を取り込みました'+(r.rejected_lines.length?('（取り込めなかった行：'+r.rejected_lines.join('、')+'）'):'')); load(); });
			});
			function picked(){return Array.prototype.map.call(document.querySelectorAll('#kw-tree .kw-pick:checked'),function(x){return +x.value;});}
			function count(){var n=picked().length; $('kw-bulk').disabled=!n; $('kw-bulk').textContent=n?('選んだ '+n+' 個を削除'):'選んだキーワードを削除';}
			$('kw-tree').addEventListener('click',function(e){
				var id=e.target.dataset.archive; if(!id) return; e.preventDefault();
				aiagConfirm('このキーワード（下のサブも含む）を削除しますか？','削除する').then(function(ok){ if(ok) api('admin/keywords/'+id+'/archive','POST',{}).then(load); });
			});
			$('kw-tree').addEventListener('change',function(e){ if(e.target.classList.contains('kw-pick')) count(); });
			$('kw-all').addEventListener('change',function(e){ document.querySelectorAll('#kw-tree .kw-pick').forEach(function(x){x.checked=e.target.checked;}); count(); });
			$('kw-bulk').addEventListener('click',function(){
				var ids=picked(); if(!ids.length) return;
				aiagConfirm(ids.length+' 個のキーワードを削除しますか？（下のサブも一緒に削除されます）','削除する').then(function(ok){ if(!ok) return;
				$('kw-bulk').disabled=true;
				api('admin/keywords/archive','POST',{ids:ids}).then(function(r){ $('kw-bulk').disabled=false; $('kw-bulk-msg').textContent=r.code?r.message:(r.archived+' 個を削除しました'); load(); });
				});
			});
			load();
		})();
		<?php } ); Admin::inline_script( $aiag_js ); ?>
		<?php
	}
}
