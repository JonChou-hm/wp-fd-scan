<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 0.9.31「ホーム」：MISAGO SEO を開くと、いつもこの画面。
 *
 * - AI エージェントに頼む文（頼むことを選ぶ＋自由に書く → コピーして貼る）
 * - 前回までの作業メモ（AI が残したもの・管理者のメモ）
 * - 最近の AI の作業（保存した操作の記録）
 */
final class HomePage {

	/**
	 * 頼むことの選び方（キー => [見出し, AI への文]）。直販版が「今週の作業」を足す。
	 */
	public static function requests() {
		$r = array(
			'improve'  => array( '上げたいキーワードの改善案', '上げたいキーワードの改善案を出してください。「AIへの説明」の「改善の進め方」のとおりに、上から順に（［重要］→ 圏外 → 51位以下 → 21〜50位 → 11〜20位 → 4〜10位）、1日3ページまで、H2 を足す案を出してください。公開から28日たっていないページと、守るページ（1〜9位）は直さないでください。直せるページが1つも無いときは、その理由を教えてください。出したら、どのキーワードを・今何位から何位を目指して・どのページに・どんな H2 を足す案か、を一覧で教えてください。' ),
			'continue' => array( '前回の続き', '前回の作業メモ（handoff）の「次にやること」から続けてください。どこから続けるかを、最初に短く教えてください。' ),
			'free'     => array( '下に書いたことだけ', '下の「私からのお願い」に書いたことをしてください。分からないところは、作業の前に聞いてください。' ),
		);
		return (array) apply_filters( 'aiag_home_requests', $r );
	}

	/**
	 * 0.9.34：今日の頼み文（毎朝ホームを開いたら、AI エージェントに貼るだけの文が1つ）。
	 * プラグインが覚えていること（作業メモの最新・今日の1つ・今の状態）から作る。ホームと WordPress のダッシュボードで同じもの。
	 *
	 * @return array{head:string,today:string,tail:string,next:array,text:string}
	 */
	public static function today_prompt() {
		$n     = NextStep::get();
		$a     = $n['next_action'];
		$site  = html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		$work  = admin_url( 'admin.php?page=aiag-work' );
		$head  = '「' . $site . '」の MISAGO SEO の作業をお願いします（' . wp_date( 'n月j日' ) . '）。' . "\n\n";
		$head .= "■ 最初に\n";
		$head .= '1. ブラウザで次の作業画面を開いてください（私は管理者としてログイン済みです）：' . "\n   " . $work . "\n";
		$head .= "2. 画面のいちばん上の「AIへの説明」を最後まで読んでください。\n";
		$head .= "3. 最初に［サイト情報］（GET /context）を読み、作業メモ（handoff）と今の状態（next_action・freshness）を確かめてから始めてください。\n";
		$memo  = null;
		foreach ( Handoff::all( 10 ) as $m ) {
			if ( 'agent' === ( $m['by'] ?? '' ) ) {
				$memo = $m;
				break;
			}
		}
		$admin_notes = array_filter(
			Handoff::all( 5 ),
			static function ( $m ) use ( $memo ) {
				return 'admin' === ( $m['by'] ?? '' ) && ( ! $memo || (string) $m['at'] > (string) $memo['at'] );
			}
		);
		$head .= "\n■ 前回の作業メモ" . ( $memo ? '（' . $memo['at'] . '）' : '' ) . "\n";
		if ( $memo ) {
			$one = static function ( $v ) {
				return mb_substr( preg_replace( '/\s+/u', ' ', (string) $v ), 0, 300 );
			};
			$head .= ( '' !== $memo['done'] ? '- やったこと：' . $one( $memo['done'] ) . "\n" : '' );
			$head .= ( '' !== $memo['decided'] ? '- 決まったこと：' . $one( $memo['decided'] ) . "\n" : '' );
			$head .= ( '' !== $memo['next'] ? '- 次にやること：' . $one( $memo['next'] ) . "\n" : '' );
		} else {
			$head .= "- まだありません（初めての作業です）。\n";
		}
		foreach ( $admin_notes as $m ) {
			$head .= '- 私のメモ（' . $m['at'] . '）：' . mb_substr( preg_replace( '/\s+/u', ' ', (string) $m['decided'] ), 0, 300 ) . "\n";
		}
		$today  = "\n■ 今日やること（1つ）\n" . $a['title'] . "\n";
		$today .= ( '' !== $a['why'] ? 'なぜ：' . $a['why'] . "\n" : '' );
		if ( 'ai' === $a['who'] && '' !== $a['ask'] ) {
			$today .= 'お願い：' . $a['ask'] . "\n";
		} elseif ( '' !== $a['ask'] ) {
			$today .= '（これは私がすることです）' . $a['ask'] . "\n";
		}
		// 今の状態
		$f     = $n['freshness'];
		$state = "\n■ 今の状態\n";
		if ( '' !== $f['label'] ) {
			$state .= '- ' . $f['label'] . ( $f['stale'] && 'never' !== $f['state'] ? '（古いので取り込み直しが要ります）' : '' ) . "\n";
		}
		$rc     = NextStep::review_counts();
		$state .= '- 私の確認待ち：' . ( isset( $rc['drafts'] ) ? '記事' . (int) $rc['drafts'] . '本・' : '' ) . '改善案' . (int) ( $rc['improve'] ?? 0 ) . "件\n";
		$state  = (string) apply_filters( 'aiag_today_state', $state );
		$tail   = $state;
		$tail  .= "\n■ 進め方（いつも同じ）\n";
		$tail  .= "- 下の「私からのお願い」があれば、それを先にしてください。無ければ「今日やること」を進めてください。\n";
		$tail  .= "- 区切りごとに、やったことを短く報告し、次へ進むかを1つだけ質問してください（私が「はい」「あとで」「ちがう」で答えられる形で）。\n";
		$tail  .= "- 私にしてもらうことは、1回に1つだけ。どの画面の・どこの・何というボタンかと、終わったらチャットに何と書くかを書いてください。\n";
		$tail  .= "- 作業の区切りごとに、作業メモ（POST /handoff に done＝やったこと・decided＝決まったこと・next＝次にやること）を残してください。\n";
		$tail  .= "- 終わったら、作業メモを残し、MISAGO SEO のホームを開いて、「次にすること」に出ている1つだけを私に頼んでください（ちがうことを頼まないでください）。\n";
		$tail  .= "- 公開はしないでください。順位の約束（「1位になる」など）は書かないでください。\n";
		return array(
			'head'  => $head,
			'today' => $today,
			'tail'  => $tail,
			'next'  => $a,
			'text'  => $head . $today . $tail . "\n■ 私からのお願い\nとくになし\n",
		);
	}

	/** 0.9.34：WordPress のダッシュボードに、ホームと同じ「次にすること」と［今日の頼み文をコピー］。 */
	public static function dashboard_setup() {
		if ( current_user_can( 'aiag_manage' ) ) {
			wp_add_dashboard_widget( 'aiag_today', 'MISAGO SEO：今日の作業', array( __CLASS__, 'dashboard' ) );
			// いちばん上に出す（管理者が並べ替えたときは、その並びが優先される）
			global $wp_meta_boxes;
			$core = $wp_meta_boxes['dashboard']['normal']['core'] ?? null;
			if ( is_array( $core ) && isset( $core['aiag_today'] ) ) {
				$wp_meta_boxes['dashboard']['normal']['core'] = array( 'aiag_today' => $core['aiag_today'] ) + $core; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		}
	}

	public static function dashboard() {
		$tp = self::today_prompt();
		$a  = $tp['next'];
		NextStep::freshness_bar();
		echo '<p style="font-size:14px"><strong>次にすること：</strong>' . esc_html( $a['title'] ) . '</p>';
		if ( '' !== $a['why'] ) {
			echo '<p class="description">なぜ：' . esc_html( $a['why'] ) . '</p>';
		}
		echo '<textarea id="aiag-dash-today" readonly hidden>' . esc_textarea( $tp['text'] ) . '</textarea>';
		echo '<p><button type="button" class="button button-primary" id="aiag-dash-copy">今日の頼み文をコピー</button> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=aiag&tab=home' ) ) . '">MISAGO SEO のホーム</a></p>';
		echo '<p class="description" id="aiag-dash-msg">コピーして、AI エージェントのチャットに貼り付けて送ってください。</p>';
		Admin::inline_script( "(function(){var b=document.getElementById('aiag-dash-copy');if(!b)return;b.addEventListener('click',function(){var t=document.getElementById('aiag-dash-today').value;(window.aiagCopy?window.aiagCopy(t):navigator.clipboard.writeText(t).then(function(){return true;})).then(function(ok){if(ok)document.getElementById('aiag-dash-msg').textContent='コピーしました。AI のチャットに貼り付けて送ってください。';});});})();" );
	}

	/** 「次にすること」の箱（やること・なぜ・その場で押せるボタン・終わったら次に出ること）。 */
	public static function next_card( array $a, $copy_target = 'aiag-home-copy' ) {
		echo '<div id="aiag-next" class="aiag-next">';
		echo '<p class="aiag-next-lbl">次にすること</p>';
		echo '<p class="aiag-next-title">' . esc_html( $a['title'] ) . '</p>';
		if ( '' !== $a['why'] ) {
			echo '<p class="aiag-next-why"><strong>なぜ：</strong>' . esc_html( $a['why'] ) . '</p>';
		}
		if ( '' !== $a['button'] ) {
			if ( 'copy' === $a['url'] ) {
				echo '<p><button type="button" class="button button-primary button-large" data-aiag-copy="' . esc_attr( $copy_target ) . '">' . esc_html( $a['button'] ) . '</button> <span class="description">（下の「今日の頼み文」をコピーして、AI のチャットに貼ります）</span></p>';
			} else {
				echo '<p><a class="button button-primary button-large" href="' . esc_url( $a['url'] ) . '">' . esc_html( $a['button'] ) . '</a></p>';
			}
		}
		if ( '' !== $a['after'] ) {
			echo '<p class="aiag-next-after">終わったら：' . esc_html( $a['after'] ) . '</p>';
		}
		// 1.0.2：Google マップの段は、今できないときに［あとで］（7日出さない）
		if ( 0 === strpos( (string) $a['code'], 'store_' ) ) {
			echo '<p><button type="button" class="button-link" id="aiag-next-snooze" data-code="' . esc_attr( $a['code'] ) . '">あとで（7日は出さない）</button></p>';
			Admin::inline_script( '(function(){var b=document.getElementById("aiag-next-snooze");if(!b)return;b.addEventListener("click",function(){b.disabled=true;fetch(' . wp_json_encode( esc_url_raw( rest_url( 'aiag/v1/admin/store/snooze' ) ) ) . ',{method:"POST",credentials:"same-origin",headers:{"X-WP-Nonce":' . wp_json_encode( wp_create_nonce( 'wp_rest' ) ) . ',"Content-Type":"application/json"},body:JSON.stringify({code:b.getAttribute("data-code")})}).then(function(){location.reload();});});})();' );
		}
		echo '</div>';
	}

	public static function page() {
		if ( ! current_user_can( 'aiag_manage' ) ) {
			wp_die( esc_html__( '権限がありません。', 'misago-seo-check' ) );
		}
		$reqs  = self::requests();
		$tp    = self::today_prompt();
		$data  = array(
			'site'     => html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
			'requests' => $reqs,
			'today'    => $tp,
			'root'     => esc_url_raw( rest_url( 'aiag/v1/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'tz'       => (int) wp_timezone()->getOffset( new \DateTime( 'now', new \DateTimeZone( 'UTC' ) ) ), // 0.9.32：記録の時刻（UTC）をサイトの時刻で出す
		);
		?>
		<div class="wrap aiag-home">
			<h1>ホーム</h1>
			<?php NextStep::freshness_bar(); ?>
			<?php self::next_card( $tp['next'] ); ?>

			<div class="aiag-today" id="aiag-today">
				<h2>今日の頼み文</h2>
				<p>AI エージェント（Claude・Codex など）のチャットに貼るだけの文です。前回の作業メモ・今日やること・今の状態が入っています。［コピー］を押して、AI のチャットに貼り付けて送ってください。</p>
				<textarea id="aiag-home-out" class="large-text code" rows="10" readonly></textarea>
				<p><button type="button" class="button button-primary button-hero" id="aiag-home-copy">コピー</button> <span id="aiag-home-copied" class="description" hidden>コピーしました。AI のチャットに貼り付けて送ってください。</span></p>
				<details id="aiag-home-more">
					<summary>AI に伝えたいことがある・ほかのことを頼みたいとき</summary>
					<p><label for="aiag-home-free"><strong>私からのお願い</strong>（この言葉を上げたい・この記事を直したい など。書くと、AI はこれを先にします）</label></p>
					<textarea id="aiag-home-free" class="large-text" rows="3" placeholder="例：今週は相続の記事を多めに。「相続 費用」のキーワードを先に直してほしい。"></textarea>
					<p style="margin-top:10px"><strong>今日やることを選び直す</strong>（ふだんは選ばなくてかまいません）</p>
					<fieldset id="aiag-home-kind" style="margin:4px 0 8px">
						<label style="display:block;margin:0 0 4px"><input type="radio" name="aiag-home-kind" value="" checked> おまかせ（上の「次にすること」）</label>
						<?php foreach ( $reqs as $k => $r ) : ?>
							<label style="display:block;margin:0 0 4px"><input type="radio" name="aiag-home-kind" value="<?php echo esc_attr( $k ); ?>"> <?php echo esc_html( $r[0] ); ?></label>
						<?php endforeach; ?>
					</fieldset>
				</details>
				<p class="description">AI がブラウザで作業画面を開くので、先に AI のアプリの内蔵ブラウザ（または Chrome）で、この WordPress にログインしておいてください。パスワードは AI に教えないでください。</p>
			</div>

			<?php
			/** 0.9.32：直販版が「はじめの方向性」「守るページ」を出す場所。 */
			do_action( 'aiag_home_top' );
			?>

			<h2 style="margin-top:28px">前回までの作業（作業メモ）</h2>
			<p class="description">AI は、作業の区切りごとに「やったこと・決まったこと・次にやること」をここに残します。次に頼むときは、その続きから始めます。</p>
			<div id="aiag-home-memo"><p class="description">読み込んでいます…</p></div>
			<p style="margin-top:10px"><label for="aiag-home-note">AI に次回伝えたいこと（メモに足せます）</label></p>
			<textarea id="aiag-home-note" class="large-text" rows="2"></textarea>
			<p><button type="button" class="button" id="aiag-home-note-add">メモに足す</button></p>

			<details style="margin-top:28px"><summary><strong>最近の AI の作業</strong>（AI がこのサイトに保存した操作の記録・新しい順に20件）</summary>
			<table class="widefat striped" style="margin-top:8px"><thead><tr><th>日時（サイトの時刻）</th><th>したこと</th><th>結果</th></tr></thead><tbody id="aiag-home-log"><tr><td colspan="3" class="description">読み込んでいます…</td></tr></tbody></table>
			</details>
		</div>
		<?php
		$aiag_js = Admin::capture( function () use ( $data ) {
		?>
		(function(){
			var D=<?php echo wp_json_encode( $data ); ?>, memos=[];
			function $(id){return document.getElementById(id);}
			function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML.replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
			function api(path,method,body){if(D.root.indexOf('?')>=0)path=path.replace('?','&');var u=D.root+path;return fetch(u,{method:method||'GET',credentials:'same-origin',headers:{'X-WP-Nonce':D.nonce,'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined}).then(function(r){return r.json();});}
			var KEY='aiag_home_free';
			var DAY=new Date().toDateString();
			try{var sv=JSON.parse(localStorage.getItem(KEY)||'null');if(sv&&sv.d===DAY&&sv.v){$('aiag-home-free').value=sv.v;$('aiag-home-more').open=true;}}catch(e){}
			function kind(){var c=document.querySelector('input[name="aiag-home-kind"]:checked');return c?c.value:'';}
			function build(){
				var k=kind(), free=$('aiag-home-free').value.trim(), T=D.today, today=T.today;
				if(k&&D.requests[k]){today='\n■ 今日やること（1つ・私が選びました）\n'+D.requests[k][0]+'\nお願い：'+D.requests[k][1]+'\n';}
				$('aiag-home-out').value=T.head+today+T.tail+'\n■ 私からのお願い\n'+(free?free:'とくになし')+'\n';
			}
			window.aiagHomeBuild=build;
			function memoHtml(m){
				var who=m.by==='admin'?'あなたのメモ':'AI';
				var row=function(l,v){return v?'<p style="margin:4px 0"><strong>'+l+'</strong>：'+esc(v).replace(/\n/g,'<br>')+'</p>':'';};
				return '<div class="aiag-box" style="border:1px solid #dcdcde;background:#fff;padding:10px 14px;margin:0 0 10px"><p style="margin:0 0 4px" class="description">'+esc(m.at)+'・'+who+' <a href="#" data-del="'+esc(m.id)+'" style="float:right">消す</a></p>'+row('やったこと',m.done)+row(m.by==='admin'?'メモ':'決まったこと',m.decided)+row('次にやること',m.next)+'</div>';
			}
			function loadMemo(){
				api('admin/handoff').then(function(r){
					memos=(r&&r.items)||[];
					if(!memos.length){$('aiag-home-memo').innerHTML='<p class="description">まだありません。AI に頼むと、作業の区切りごとにここに残ります。</p>';}
					else{var h=memos.slice(0,3).map(memoHtml).join('');if(memos.length>3)h+='<details><summary>前のメモ（'+(memos.length-3)+'件）</summary>'+memos.slice(3).map(memoHtml).join('')+'</details>';$('aiag-home-memo').innerHTML=h;}
				});
			}
			var LB={'POST /aiag/v1/direction/diagnosis':'サイトの診断を保存','POST /aiag/v1/direction/plan':'方向性の案を保存','POST /aiag/v1/improve':'改善案を保存','POST /aiag/v1/handoff':'作業メモを保存','POST /aiag/v1/keywords':'キーワードを登録','POST /aiag/v1/keywords/research':'キーワードを調べて保存','POST /aiag/v1/rankings/import':'順位を保存','POST /aiag/v1/site-profile':'サイトの情報を保存','POST /aiag/v1/setup':'設定の一覧を更新','POST /aiag/v1/logs':'記録を保存','POST /aiag/v1/proposals':'タイトル案を保存','POST /aiag/v1/proposals/select':'タイトル案を選ぶ','POST /aiag/v1/posts/draft':'記事の下書きを保存','POST /aiag/v1/recipes':'記事の書き方を受け取る','POST /aiag/v1/prompt-additions':'プロンプト追加の案を保存'};
			var ST={done:'済み',failed:'失敗',processing:'処理中',needs_review:'要確認'};
			function label(e){if(LB[e])return LB[e];if(/\/improve\/\d+\/fix$/.test(e))return '頼まれた直しをした';if(/\/proposals\/\d+\/design$/.test(e))return '記事の設計表を保存';if(/\/posts\/\d+/.test(e))return '記事を直した';return e.replace('/aiag/v1','');}
			function siteTime(u){var m=String(u||'').match(/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/);if(!m)return u||'';var d=new Date(Date.UTC(+m[1],+m[2]-1,+m[3],+m[4],+m[5])+D.tz*1000);var p=function(n){return (n<10?'0':'')+n;};return d.getUTCFullYear()+'-'+p(d.getUTCMonth()+1)+'-'+p(d.getUTCDate())+' '+p(d.getUTCHours())+':'+p(d.getUTCMinutes());}
			function loadLog(){
				Promise.all(['done','failed','needs_review'].map(function(s){return api('admin/requests?status='+s).catch(function(){return [];});})).then(function(a){
					var all=[].concat(a[0]||[],a[1]||[],a[2]||[]).filter(function(x){return x&&x.endpoint;});
					all.sort(function(x,y){return String(y.updated_at).localeCompare(String(x.updated_at));});
					all=all.slice(0,20);
					$('aiag-home-log').innerHTML=all.length?all.map(function(x){return '<tr><td>'+esc(siteTime(x.updated_at))+'</td><td>'+esc(label(x.endpoint))+(x.post_id&&+x.post_id?' <span class="description">（記事 '+esc(x.post_id)+'）</span>':'')+'</td><td>'+esc(ST[x.status]||x.status)+'</td></tr>';}).join(''):'<tr><td colspan="3" class="description">まだありません。</td></tr>';
				});
			}
			function copyNow(){window.aiagCopy($('aiag-home-out').value).then(function(ok){if(!ok)return;$('aiag-home-copied').hidden=false;setTimeout(function(){$('aiag-home-copied').hidden=true;},6000);});}
			document.querySelector('.aiag-home').addEventListener('click',function(e){
				var t=e.target;
				if(t.dataset&&t.dataset.del){e.preventDefault();aiagConfirm('このメモを消しますか？','消す').then(function(ok){if(ok)api('admin/handoff/delete','POST',{id:t.dataset.del}).then(loadMemo);});}
				if(t.dataset&&t.dataset.aiagCopy){e.preventDefault();build();copyNow();}
			});
			$('aiag-home-kind').addEventListener('change',build);
			$('aiag-home-free').addEventListener('input',function(){try{localStorage.setItem(KEY,JSON.stringify({d:DAY,v:this.value}));}catch(e){}build();});
			$('aiag-home-copy').addEventListener('click',copyNow);
			$('aiag-home-note-add').addEventListener('click',function(){var v=$('aiag-home-note').value.trim();if(!v)return;api('admin/handoff','POST',{note:v}).then(function(r){if(r&&r.code){aiagAlert(r.message);return;}$('aiag-home-note').value='';loadMemo();});});
			build(); loadMemo(); loadLog();
		})();
		<?php
		} ); Admin::inline_script( $aiag_js );
	}
}
