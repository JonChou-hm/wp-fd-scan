<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 「AIに頼む」画面（ブラウザ方式の作業画面）。
 *
 * 管理者がログインしたブラウザを、AI（Claudeアプリの内蔵ブラウザ、Claude in Chrome など）が操作する。
 * AIが画面の文字を読めるように、説明と手順はサーバー側で文字として出す。
 * 操作は /aiag/v1/browser/call に送り、サーバーの中でエージェント用APIに渡される。
 */
final class WorkPage {

	public static function page() {
		if ( ! current_user_can( 'aiag_manage' ) ) {
			wp_die( esc_html__( '権限がありません。', 'misago-seo-check' ) );
		}
		$nonce   = wp_create_nonce( 'wp_rest' );
		$url     = esc_url_raw( rest_url( 'aiag/v1/browser/call' ) );
		$enabled = 'on' === Settings::get( 'browser_mode' );
		$killed  = Control::is_killed();
		$prompts = Prompts::for_agent();
		/**
		 * よく使う操作のボタン（[見出し, "メソッド 入口", 送る内容のJSON]）。直販版が記事作りのボタンを足す。
		 */
		$quick = (array) apply_filters(
			'aiag_work_quick_buttons',
			array(
				array( 'サイト情報', 'GET /context', '' ),
				array( 'キーワード', 'GET /keywords', '' ),
				array( '上げたいキーワード', 'GET /improve/targets', '' ),
				array( '改善する記事の候補', 'GET /improve/candidates', '' ),
				array( '改善案の一覧', 'GET /improve', '' ),
				array( '作業メモを残す', 'POST /handoff', '{"done":"","decided":"","next":""}' ),
			)
		);
		?>
		<div class="wrap" id="aiag-work">
			<div class="notice notice-info" style="margin:10px 0 14px;padding:10px 14px;font-size:14px"><p style="font-size:14px;margin:0"><strong>管理者の方へ：</strong>この画面は、AI が作業するための画面です。あなたがここで操作することはありません。AI に頼んだことは、AI のチャットで返事が来ます。<br><a class="button button-primary" style="margin-top:8px" href="<?php echo esc_url( admin_url( 'admin.php?page=aiag&tab=home' ) ); ?>">MISAGO SEO のホームへ戻る</a></p></div>
			<h1>AIに頼む（ブラウザ方式）</h1>
			<?php if ( ! $enabled ) : ?>
				<div class="notice notice-error"><p><strong>ブラウザ方式は使わない設定です。</strong>「MISAGO SEO」→「設定」→「設定」タブで「ブラウザ方式」を使うにしてください。</p></div>
			<?php endif; ?>
			<?php if ( $killed ) : ?>
				<div class="notice notice-error"><p><strong>AIは止められています。</strong>記事の作成・修正はできません。</p></div>
			<?php endif; ?>
			<?php do_action( 'aiag_work_notices' ); ?>
			<p>人が操作する画面ではありません。AIのチャットに「MISAGO SEO」→「ホーム」の文を貼り付けると、AIがこの画面で作業します。<br>
			AIの書き込みを全部止めるときは、画面上部の赤い［AIを止める］を押してください（接続用パスワードの失効では、この画面からの作業は止まりません）。</p>

			<div id="aiag-guide-text" class="aiag-box"><?php echo self::text( Prompts::get( 'browser-guide' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text() escapes all of it with htmlspecialchars (wp_kses_post would turn &amp;#91; back into a bracket). ?></div>

			<h2>操作</h2>
			<div class="aiag-box">
				<p>
					<?php foreach ( $quick as $q ) : ?>
						<button class="button" data-quick="<?php echo esc_attr( (string) $q[1] ); ?>"<?php echo '' !== (string) ( $q[2] ?? '' ) ? " data-body='" . esc_attr( (string) $q[2] ) . "'" : ''; ?>><?php echo esc_html( (string) $q[0] ); ?></button>
					<?php endforeach; ?>
				</p>
				<p>
					<label>メソッド
						<select id="aiag-method"><option>GET</option><option>POST</option><option>PATCH</option></select>
					</label>
					<label>入口 <input id="aiag-path" class="regular-text" placeholder="/context" value="/context"></label>
				</p>
				<p><label for="aiag-body">送る内容（JSON。GETのときは空）</label><br>
				<textarea id="aiag-body" rows="12" class="large-text code" placeholder='{"titles":["…","…"]}'></textarea></p>
				<p class="description" style="font-size:14px">管理者の方へ：ふだんは AI が［送る］を押します。AI に「［送る］を押してください」と頼まれたときだけ、下の青い［送る］を押して、AI のチャットに「送った」と書いてください。</p>
				<p>
					<button class="button button-primary button-hero" id="aiag-send">送る</button>
					<button class="button" id="aiag-newkey">新しい再送キーにする</button>
					<span id="aiag-key-label"></span>
				</p>
			</div>

			<h2>結果</h2>
			<p id="aiag-result-head">（まだ送っていません）</p>
			<pre id="aiag-result" class="aiag-box" style="white-space:pre-wrap;word-break:break-all;max-height:none"></pre>

			<h2>手順</h2>
			<div class="aiag-box">
<?php foreach ( array( 'project' => 'このサイトについて', 'base' => '基本の決まり', 'plan' => '何を書くかを決める手順', 'article' => '記事を作る手順', 'output' => '送るときの決まり', 'build' => 'ページ・LP・ECショップ・アフィリエイトのページを作る手順', 'troubleshoot' => '困ったとき', 'additions' => 'このサイトの追加の指示' ) as $k => $label ) : ?>
					<?php if ( '' === (string) ( $prompts[ $k ] ?? '' ) ) { continue; } ?>
					<h3><?php echo esc_html( $label ); ?></h3>
					<?php echo self::text( $prompts[ $k ] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text() escapes all of it with htmlspecialchars. ?>
				<?php endforeach; ?>
			</div>
		</div>
		<?php $aiag_js = Admin::capture( function () use ( $nonce, $url ) { ?>
		(function(){
			var url='<?php echo esc_js( $url ); ?>', nonce='<?php echo esc_js( $nonce ); ?>';
			var $=function(id){return document.getElementById(id);};
			var store={get:function(k){try{return sessionStorage.getItem(k);}catch(e){return null;}},set:function(k,v){try{sessionStorage.setItem(k,v);}catch(e){}}};
			// 再送キー：操作と内容ごとにキーを覚えておく（直前の1件だけでなく、最近の100件）。
			// 同じ操作・同じ内容なら、間に別の操作をはさんでも同じキーで送り直す（二重にならない）。内容が変われば新しいキー。
			var keys={}; try{keys=JSON.parse(store.get('aiag_keys')||'{}')||{};}catch(e){keys={};}
			var order=[]; try{order=JSON.parse(store.get('aiag_keys_order')||'[]')||[];}catch(e){order=[];}
			var last={sig:'',key:''};
			function rnd(){var a=new Uint8Array(16);crypto.getRandomValues(a);return 'b-'+Array.prototype.map.call(a,function(x){return ('0'+x.toString(16)).slice(-2);}).join('');}
			// 結果が出ていない操作（open）のキーは消さない。100件を超えたら、結果の出た古いものから消す
			var open={}; try{open=JSON.parse(store.get('aiag_keys_open')||'{}')||{};}catch(e){open={};}
			function save(){
				// 結果の出た操作のキーは、新しいものから100件まで残す（結果が出ていない操作のキーは件数に数えず、消さない）
				var finished=order.filter(function(s){return !open[s];});
				var drop=finished.slice(0,Math.max(0,finished.length-100));
				if(drop.length){ order=order.filter(function(s){return drop.indexOf(s)<0;}); drop.forEach(function(s){delete keys[s];}); }
				store.set('aiag_keys',JSON.stringify(keys)); store.set('aiag_keys_order',JSON.stringify(order)); store.set('aiag_keys_open',JSON.stringify(open));
			}
			function setOpen(sig,v){ if(!sig) return; if(v) open[sig]=1; else delete open[sig]; save(); }
			function keyFor(sig,fresh){
				var k=keys[sig];
				if(fresh||!k){ k=rnd(); keys[sig]=k; open[sig]=1; order=order.filter(function(s){return s!==sig;}); order.push(sig); save(); } // 使う前に消されないよう、先に「結果待ち」にする
				last={sig:sig,key:k};
				return k;
			}
			function forget(sig){ if(sig&&keys[sig]){ delete keys[sig]; delete open[sig]; order=order.filter(function(s){return s!==sig;}); save(); } }
			function showKey(){ $('aiag-key-label').textContent=last.key?('再送キー：'+last.key):''; }
			var busy=false;
			function send(method,path,bodyText,freshKey){
				if(busy) return; busy=true;
				var body=null;
				if(bodyText&&bodyText.trim()!==''){
					try{body=JSON.parse(bodyText);}catch(e){busy=false;$('aiag-result-head').textContent='送る内容がJSONとして読めません：'+e.message;$('aiag-result').textContent='';return;}
				}
				var payload={method:method,path:path,body:body};
				var sig=method!=='GET'?method+' '+path+' '+JSON.stringify(body):'';
				// 結果の出ていない操作が500件たまったら、新しい操作は受け付けない（古い未完了のキーを消すと、再送で二重になるため）
				if(sig&&!keys[sig]&&Object.keys(open).length>=500){ busy=false; $('aiag-result-head').textContent='結果が出ていない操作が500件あります。新しい操作は送れません。'; $('aiag-result').textContent='「AIでつくる」→「記事」タブで処理中のものを確かめるか、同じ操作をもう一度送って結果を出してください。ブラウザのタブを閉じて開き直すと、記録が消えて送れるようになります（その場合、同じ操作を送ると二重になることがあります）。'; return; }
				if(sig){ payload.idempotency_key=keyFor(sig,freshKey); setOpen(sig,true); }
				showKey();
				$('aiag-result-head').textContent='送信中… '+method+' '+path;
				$('aiag-result').textContent='';
				fetch(url,{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':nonce,'Content-Type':'application/json'},body:JSON.stringify(payload)})
				.then(function(r){return r.json().then(function(j){return {http:r.status,j:j};});})
				.then(function(x){
					var j=x.j||{};
					if(x.http!==200){ $('aiag-result-head').textContent='送れませんでした（'+x.http+'）：'+(j.message||'')+(j.data&&j.data.hint?(' '+j.data.hint):''); $('aiag-result').textContent=JSON.stringify(j,null,2); return; }
					var ok=j.http_status>=200&&j.http_status<300;
					// 503（混雑・停止）と処理中は、まだ結果が出ていない。それ以外は結果が出た
					var pending=j.http_status===503||(j.data&&(j.data.code==='aiag_request_in_progress'||j.data.code==='aiag_killed'||j.data.code==='aiag_needs_review'));
					if(!pending) setOpen(sig,false);
					$('aiag-result-head').textContent=(ok?'成功':'エラー')+'（'+j.http_status+(j.replayed?'・前回の結果の再表示':'')+'）：'+method+' '+path;
					$('aiag-result').textContent=JSON.stringify(j.data,null,2);
				})
				.catch(function(e){ $('aiag-result-head').textContent='通信が切れました。内容を変えずに、もう一度［送る］を押してください（同じ再送キーで送り直します）。'; })
				.then(function(){busy=false;});
			}
			$('aiag-send').addEventListener('click',function(){ send($('aiag-method').value,$('aiag-path').value.trim(),$('aiag-body').value,false); });
			// 今の入力（操作と内容）に結び付いたキーを捨てる。次の［送る］は新しい操作になる。
			$('aiag-newkey').addEventListener('click',function(){
				var m=$('aiag-method').value, p=$('aiag-path').value.trim(), b=null;
				try{ b=$('aiag-body').value.trim()?JSON.parse($('aiag-body').value):null; }catch(e){}
				forget(m+' '+p+' '+JSON.stringify(b)); last={sig:'',key:''}; showKey();
			});
			document.querySelectorAll('[data-quick]').forEach(function(b){
				b.addEventListener('click',function(){
					var q=b.dataset.quick.split(' '); $('aiag-method').value=q[0]; $('aiag-path').value=q[1]; $('aiag-body').value=b.dataset.body||'';
					send(q[0],q[1],b.dataset.body||'',q[0]!=='GET'); // ボタンの書き込み（レシピ）は押すたびに新しい操作
				});
			});
			showKey();
		})();
		<?php } ); Admin::inline_script( $aiag_js ); ?>
		<?php
	}

	/**
	 * 説明文を、AIが読める文字のまま安全に出す。
	 * 0.9.33：「&#91;」のような書き方も、そのままの文字で見えるようにする（esc_html は元からある &…; を文字に戻してしまうため）。
	 */
	private static function text( $s ) {
		return '<pre class="aiag-text">' . htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true ) . '</pre>';
	}
}
