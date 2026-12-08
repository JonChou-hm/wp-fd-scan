<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 「はじめに」：AIエージェントを持っていない人を、つながるところまで案内する。
 *
 * - ボタンで答える質問（使っているAI・パソコン・料金プラン）から、その人に合う道を出す。
 * - 道ごとに、アプリを入れる → WordPress にログイン → 依頼文を貼る → つながったか確かめる。
 * - つながったかは、AIからの最初の呼び出し（エージェント用API・ブラウザ方式）を記録して確かめる。
 * - サイトの情報は、つながった後にAIがサイトを読んで入れる（人が先に入れなくてよい）。
 * - 各段階の動画・画像は aiag_onboarding_media で差し込める（キー => URL）。
 */
final class Onboarding {

	const OPTION = 'aiag_onboarding';
	const SEEN   = 'aiag_ai_seen';

	/** ブラウザ方式からの呼び出しのときに BrowserController が 'browser' にする。 */
	public static $via = 'api';

	/** AIからの呼び出しを記録する（10秒に1回まで書く）。 */
	public static function seen() {
		$now  = time();
		$cur  = get_option( self::SEEN, array() );
		$cur  = is_array( $cur ) ? $cur : array();
		$last = (int) ( $cur['last'] ?? 0 );
		if ( $now - $last < 10 && ( $cur['via'] ?? '' ) === self::$via ) {
			return;
		}
		$cur['last'] = $now;
		$cur['via']  = self::$via;
		if ( empty( $cur['first'] ) ) {
			$cur['first'] = $now;
		}
		update_option( self::SEEN, $cur, false );
	}

	public static function state() {
		$st = get_option( self::OPTION, array() );
		$st = is_array( $st ) ? $st : array();
		$st += array(
			'answers' => array(),
			'done'    => false,
			'skipped' => false,
		);
		$seen = get_option( self::SEEN, array() );
		$st['seen'] = is_array( $seen ) && ! empty( $seen['last'] ) ? array(
			'first' => (int) $seen['first'],
			'last'  => (int) $seen['last'],
			'via'   => (string) ( $seen['via'] ?? '' ),
		) : null;
		$st['now'] = time();
		return $st;
	}

	/** 最初に「はじめに」を開くか（まだAIとつながっていない・終わっていない・あとにしていない）。 */
	public static function show_first() {
		$st = self::state();
		return ! $st['done'] && ! $st['skipped'] && ! $st['seen'];
	}

	const ANSWER_KEYS = array(
		'chat'  => array( 'chatgpt', 'claude', 'gemini', 'copilot', 'other', 'none' ),
		'start' => array( 'have', 'new', 'manual' ),
		'ai'   => array( 'claude', 'chatgpt', 'other', 'none' ),
		'pc'   => array( 'win', 'mac', 'mac_intel', 'linux', 'locked', 'phone' ),
		'plan' => array( 'free', 'paid', 'company', 'unknown' ),
		'app'  => array( 'yes', 'no' ), // 0.9.14
	);

	/** 管理画面から：答え・終わった・あとにする を保存する。 */
	public static function save( array $in ) {
		$st = get_option( self::OPTION, array() );
		$st = is_array( $st ) ? $st : array();
		if ( isset( $in['answers'] ) && is_array( $in['answers'] ) ) {
			$a = array();
			foreach ( self::ANSWER_KEYS as $k => $ok ) {
				$v = (string) ( $in['answers'][ $k ] ?? '' );
				if ( in_array( $v, $ok, true ) ) {
					$a[ $k ] = $v;
				}
			}
			$st['answers'] = $a;
		}
		foreach ( array( 'done', 'skipped' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$st[ $k ] = (bool) $in[ $k ];
			}
		}
		if ( ! empty( $in['reset'] ) ) {
			$st = array();
		}
		update_option( self::OPTION, $st, false );
		return self::state();
	}

	/** 外のページへのリンク（CIH の案内ページに差し替えられる）。 */
	public static function links() {
		return (array) apply_filters(
			'aiag_onboarding_links',
			array(
				'claude_download' => 'https://claude.ai/download',
				'claude_chrome'   => 'https://claude.ai/chrome',
				'claude_pricing'  => 'https://claude.com/pricing',
				'codex_app'       => 'https://developers.openai.com/codex/app',
				'codex_chrome'    => 'https://developers.openai.com/codex/app/chrome-extension',
				'chatgpt_pricing' => 'https://chatgpt.com/pricing',
				'chrome'          => 'https://www.google.com/chrome/',
				'cih_setup'       => 'https://cih-web.com/',
				'agent_page'      => 'https://cih-web.com/misago-seo/', // MISAGO Pro の案内・お試しの申し込み・ダウンロード（CIHWEB）
			)
		);
	}

	/** 段階ごとの動画・画像（キー => URL）。YouTube のURLは埋め込み、画像はそのまま出す。 */
	public static function media() {
		return array_map( 'esc_url_raw', (array) apply_filters( 'aiag_onboarding_media', array() ) );
	}

	/** 道（AIとパソコンの組み合わせ）ごとの手順。各手順は [キー, 見出し, 本文HTML]。 */
	private static function routes() {
		$l     = self::links();
		$a     = static function ( $key, $text ) use ( $l ) {
			return '<a href="' . esc_url( $l[ $key ] ?? '#' ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . '</a>';
		};
		return array(
			'claude_app'    => array(
				'title' => 'Claude のアプリで進めます',
				'steps' => array(
					array( 'claude_install', 'Claude のアプリを入れる', '<p>' . $a( 'claude_download', 'Claude のダウンロードページ' ) . 'から、お使いのパソコン用（Windows・Mac）のアプリを入れてください。入れてある方は、次へ進んでください。</p><p>ブラウザやスマホで使っている Claude とは別に、パソコンに入れるアプリが必要です（同じアカウントで使えます）。</p>' ),
					array( 'claude_signin', 'アプリで Claude にログインする', '<p>アプリを開き、いつもの Claude のアカウントでログインします。</p><p>有料プラン（Pro 以上）でないと、AIがブラウザを操作できません。' . $a( 'claude_pricing', 'プランを確かめる' ) . '</p>' ),
				),
			),
			'claude_chrome' => array(
				'title' => 'Chrome の Claude（拡張機能）で進めます',
				'steps' => array(
					array( 'chrome_install', 'Chrome を用意する', '<p>Google Chrome を使います。入っていない場合は ' . $a( 'chrome', 'Chrome のページ' ) . 'から入れてください。会社のパソコンで入れられない場合は、パソコンの管理者に相談してください。</p>' ),
					array( 'claude_chrome_install', 'Claude in Chrome を入れる', '<p>' . $a( 'claude_chrome', 'Claude in Chrome のページ' ) . 'から拡張機能を Chrome に追加し、Claude のアカウントでログインします。有料プラン（Pro 以上）が必要です。</p>' ),
					array( 'chrome_open', 'Chrome で Claude を開く', '<p>Chrome の右上の Claude のボタンを押すと、横に Claude のチャットが開きます。次の文は、そこに貼り付けます。</p>' ),
				),
			),
			'codex_app'     => array(
				'title' => 'ChatGPT の Codex アプリで進めます',
				'steps' => array(
					array( 'codex_install', 'Codex のアプリを入れる', '<p>' . $a( 'codex_app', 'Codex アプリのページ' ) . 'から、お使いのパソコン用のアプリを入れてください（Windows・2020年以降の Mac）。入れてある方は、次へ進んでください。</p><p>ChatGPT のチャットとは別に、パソコンに入れるアプリが必要です。</p>' ),
					array( 'codex_signin', 'ChatGPT のアカウントでログインする', '<p>アプリを開き、いつもの ChatGPT のアカウントでログインします。無料プランでも使えますが、使える回数に上限があります。' . $a( 'chatgpt_pricing', 'プランを確かめる' ) . '</p>' ),
				),
			),
		);
	}

	/** 「はじめに」。 */
	public static function page() {
		$nonce   = wp_create_nonce( 'wp_rest' );
		$root    = esc_url_raw( rest_url( 'aiag/v1/' ) );
		$l       = self::links();
		$media   = self::media();
		$request = Prompts::get( 'browser-setup' );
		$helper  = Prompts::get( 'install-helper' );
		$after   = Prompts::get( 'browser-request' );
		$agent   = Plugin::agent_active();
		$data    = array(
			'state'  => self::state(),
			'routes' => self::routes(),
			'media'  => $media,
		);
		?>
		<div class="wrap" id="aiag-ob">
			<h1>はじめに</h1>
			<p>MISAGO SEO は、AIエージェント（パソコンで動くAI）が、このWordPressの画面を操作して作業します。はじめに、お使いのAIとつなぎます。つないだ後の設定（サイトの情報など）は、AIがサイトを読んで入れます。</p>
			<p class="description"><strong>無料</strong>で使えるのは、アクセス解析・検索順位・改善案です。<strong>有料</strong>（MISAGO Pro のライセンス）で、AIがブログ記事を作り、下書き保存・予約公開までします。</p>
			<div id="aiag-ob-intro"></div>
			<div id="aiag-ob-main" class="aiag-ob-card">読み込み中…</div>
			<div id="aiag-setup" class="aiag-ob-card" style="margin-top:16px"></div>
			<p class="description" id="aiag-ob-foot">
				<a href="#" data-ob="restart">最初からやり直す</a>　｜
				<a href="#" data-ob="skip">あとで（ほかのタブを使う）</a>　｜
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=aiag&tab=settings' ) ); ?>#aiag-api">上級者向け：Claude Code・Codex CLI から接続用パスワードでつなぐ</a>
			</p>
			<template id="aiag-ob-tpl-copy">
				<h3>アプリのAIに、この文を貼り付けて送る</h3>
				<p>下の［コピー］を押して、入れたアプリ（Codex・Claude など）のチャットに貼り付けて送ってください。あとは、AIが1つずつ案内します。サイトの場所は、もう入っています。</p>
				<textarea id="aiag-ob-request" rows="9" class="large-text" readonly><?php echo esc_textarea( $request ); ?></textarea>
				<p><button class="button button-primary" data-ob="copy" data-target="aiag-ob-request">コピー</button> <span class="aiag-ob-copied" hidden>コピーしました</span></p>
				<p class="aiag-ob-warn">AIがWordPressのログイン画面を開いたら、ユーザー名とパスワードはご自身で入れて、AIに「ログインしました」と送ってください。パスワードをAIに教えないでください。</p>
			</template>
			<template id="aiag-ob-tpl-helper">
				<textarea id="aiag-ob-helper" rows="9" class="large-text" readonly><?php echo esc_textarea( $helper ); ?></textarea>
				<p><button class="button button-primary" data-ob="copy" data-target="aiag-ob-helper">コピー</button> <span class="aiag-ob-copied" hidden>コピーしました</span></p>
			</template>
			<template id="aiag-ob-tpl-done">
				<div class="aiag-ob-ok"><strong>AIとつながりました。</strong></div>
				<p>AIは今、サイトのページを読んで、サイトの情報とキーワードの案を入れています。終わると、AIがチャットで、入れた内容を教えてくれます。<a href="<?php echo esc_url( admin_url( 'admin.php?page=aiag&tab=settings' ) ); ?>">「設定」→「設定」タブ</a>と<a href="<?php echo esc_url( admin_url( 'admin.php?page=aiag&tab=keywords' ) ); ?>">「記事の提案」→「キーワード」タブ</a>で確かめて、違うところは直してください（直した項目は、AIが上書きしません。要らないキーワードは外せます）。</p>
				<h3>次にできること</h3>
				<?php if ( $agent ) : ?>
				<p>記事を作ってもらう：次の文をAIに送ってください。記事は下書きで保存されます（「AIでつくる」→「記事」タブで確かめて、承認します）。AIに「タイトル案を10件出して」と頼むと、<a href="<?php echo esc_url( admin_url( 'admin.php?page=aiag&tab=proposals' ) ); ?>">「記事の提案」→「タイトル案」タブ</a>に並び、選んだ案をAIが下書きにします。</p>
				<?php else : ?>
				<p>検索の動きを確かめて、改善案を出してもらう：次の文をAIに送ってください。</p>
				<?php endif; ?>
				<textarea id="aiag-ob-after" rows="6" class="large-text" readonly><?php echo esc_textarea( $after ); ?></textarea>
				<p><button class="button" data-ob="copy" data-target="aiag-ob-after">コピー</button></p>
				<p><button class="button button-primary" data-ob="finish">終わる</button></p>
			</template>
		</div>
		<?php $aiag_js = Admin::capture( function () use ( $data, $l, $nonce, $root ) { ?>
		(function(){
			var root=<?php echo wp_json_encode( $root ); ?>, nonce=<?php echo wp_json_encode( $nonce ); ?>;
			var D=<?php echo wp_json_encode( $data, JSON_UNESCAPED_UNICODE ); ?>;
			var L=<?php echo wp_json_encode( $l, JSON_UNESCAPED_UNICODE ); ?>;
			var st=D.state, A=(st.answers&&!Array.isArray(st.answers))?st.answers:{}, view=null, startedAt=0, poll=null;
			var main=document.getElementById('aiag-ob-main');
			function api(path,method,body){if(root.indexOf('?')>=0)path=path.replace('?','&');return fetch(root+path,{method:method||'GET',headers:{'X-WP-Nonce':nonce,'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined}).then(function(r){return r.json();});}
			function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML.replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
			function save(extra){var b={answers:A};for(var k in (extra||{}))b[k]=extra[k];return api('admin/onboarding','POST',b).then(function(s){if(s&&s.answers)st=s;return s;});}
			function mediaHtml(key){
				var u=D.media[key]; if(!u) return '';
				var y=u.match(/(?:youtu\.be\/|youtube\.com\/(?:watch\?v=|embed\/))([\w-]{6,})/);
				if(y) return '<div class="aiag-ob-media"><iframe src="https://www.youtube-nocookie.com/embed/'+esc(y[1])+'" allowfullscreen loading="lazy" title="説明の動画"></iframe></div>';
				if(/\.(mp4|webm)(\?|$)/i.test(u)) return '<div class="aiag-ob-media"><video src="'+esc(u)+'" controls preload="metadata" style="width:100%"></video></div>';
				return '<div class="aiag-ob-media"><img src="'+esc(u)+'" alt="" loading="lazy"></div>';
			}
			document.getElementById('aiag-ob-intro').innerHTML=mediaHtml('intro');
			function choices(q,items,note){
				return '<p class="aiag-ob-q">'+esc(q)+'</p>'+(note?'<p>'+note+'</p>':'')+'<div class="aiag-ob-choices">'+items.map(function(it){return '<button type="button" data-k="'+esc(it[0])+'" data-v="'+esc(it[1])+'">'+esc(it[2])+(it[3]?'<small>'+esc(it[3])+'</small>':'')+'</button>';}).join('')+'</div>';
			}
			var CHAT={chatgpt:['ChatGPT','https://chatgpt.com/'],claude:['Claude','https://claude.ai/'],gemini:['Gemini','https://gemini.google.com/'],copilot:['Copilot','https://copilot.microsoft.com/'],other:['いつものAI','']};
			var NAMES={chat:{chatgpt:'ChatGPT',claude:'Claude',gemini:'Gemini',copilot:'Copilot',other:'そのほかのAI',none:'使っていない'},start:{have:'アプリが入っている',new:'アプリはまだ',manual:'自分で手順を見る'},app:{yes:'アプリが入っている',no:'アプリはまだ'},ai:{claude:'Claude',chatgpt:'ChatGPT',other:'ほかのAI',none:'まだ使っていない'},pc:{win:'Windows',mac:'Mac',mac_intel:'古いMac（Intel）',linux:'Linux など',locked:'会社のパソコン（アプリを入れられない）',phone:'スマホ・タブレットだけ'},plan:{free:'無料',paid:'有料',company:'会社のアカウント',unknown:'分からない'}};
			function path(){
				var p=[]; ['start','chat','ai','pc','plan','app'].forEach(function(k){ if(A[k]&&NAMES[k]&&NAMES[k][A[k]]) p.push('<a data-back="'+k+'">'+esc(NAMES[k][A[k]])+'</a>'); });
				return p.length?'<p class="aiag-ob-path">あなたの答え：'+p.join(' ／ ')+'（押すと答え直せます）</p>':'';
			}
			function decide(){ // 0.9.14：①お使いのAI → ②有料か無料か → ③パソコンのアプリ、の順に聞く
				if(A.start==='manual'){
					if(!A.ai) return 'q_ai';
					if(!A.pc) return 'q_pc';
					if(A.pc==='phone') return 'need_pc';
					if(A.ai==='none'||A.ai==='other') return 'choose';
					if(!A.plan) return 'q_plan';
					if(A.ai==='claude'){
						if(A.plan==='free'||A.plan==='unknown') return 'claude_plan';
						return (A.pc==='win'||A.pc==='mac'||A.pc==='mac_intel')?'claude_app':'claude_chrome';
					}
					return (A.pc==='win'||A.pc==='mac')?'codex_app':'codex_no';
				}
				if(A.start==='have'&&!A.chat) return 's_have'; // 0.9.13 までの答え
				if(!A.chat) return 'q_chat';
				if(A.chat==='none') return 's_new';
				if(A.chat!=='chatgpt'&&A.chat!=='claude') return 's_install'; // そのほかのAI：使えるかどうかを、そのAIに聞く
				if(!A.plan) return 'q_cplan';
				if(A.chat==='claude'&&(A.plan==='free'||A.plan==='unknown')) return 'c_claude_plan';
				if(!A.app) return 'q_app';
				return A.app==='yes'?'s_have':'s_install';
			}
			var CIH='<p>設定が難しい・時間がないときは、CIH が代わりに設定します（有料）。<a href="'+esc(L.cih_setup)+'" target="_blank" rel="noopener">CIH に設定を頼む</a></p>';
			function checkHtml(){
				return '<li><h3>つながったか確かめる</h3><p>AIが作業画面を開くと、ここが自動で「つながりました」に変わります。</p><p><button class="button" data-ob="check">つながったか確かめる</button> <span id="aiag-ob-wait"></span></p><div id="aiag-ob-help" hidden><p><strong>つながらないとき</strong></p><ul style="list-style:disc;padding-left:2em"><li>AIがログインの画面で止まっていないか、AIのチャットを見てください。止まっていたら、ご自身でログインして「ログインしました」と伝えます。</li><li>AIが「ブラウザを開けない」と言うときは、AIに「ブラウザを使えるようにするには、どうすればいい？」と聞いてください。</li><li>セキュリティのプラグイン（ログインの制限・画像認証など）でAIのブラウザがはじかれることがあります。ログインはご自身でしてください。</li><li>「設定」→「設定」タブの「ブラウザ方式」が「使う」になっているか確かめてください。</li></ul>'+CIH+'</div></li>';
			}
			function startPoll(){
				startedAt=st.now;
				poll=setInterval(function(){check(false);},5000);
				setTimeout(function(){var x=document.getElementById('aiag-ob-help');if(x)x.hidden=false;},180000);
			}
			function copyHtml(){return document.getElementById('aiag-ob-tpl-copy').innerHTML+mediaHtml('copy');}
			var showDone=!!st.seen; // 0.9.11：AIから連絡があれば、この画面を開いていなくても「つながっています」を出す
			function render(){
				if(poll){clearInterval(poll);poll=null;}
				if(showDone){ showDone=false; var sv=st.seen, when=new Date(sv.last*1000).toLocaleString(); main.innerHTML='<div class="aiag-ob-ok"><strong>AIとつながっています。</strong>（AIからの最後の連絡：'+esc(when)+'・'+(sv.via==='browser'?'ブラウザ方式':'接続用パスワード')+'）</div><p>AIを変えるとき・パソコンを変えたときは、下の「最初からやり直す」を押してください。</p>'; return; }
				view=decide(); var h=path();
				var APP={chatgpt:['Codex のアプリ','ChatGPT の会社（OpenAI）の、パソコンに入れるアプリ'],claude:['Claude のアプリ、または Chrome の Claude（拡張機能）','パソコンに入れる Claude のアプリか、Chrome に追加する Claude']};
				if(view==='q_chat') h+=choices('お使いのAIは何ですか？',[['chat','chatgpt','ChatGPT',''],['chat','claude','Claude',''],['chat','other','そのほかのAI','Gemini・Copilot など'],['chat','none','まだ使っていない','これから始める']],'MISAGO SEO は、AIがこのWordPressの画面を操作して作業します。そのためにAIが必要です。ブラウザやスマホで使っているだけで大丈夫です。いつも使っているものを選んでください。')+'<p class="description" style="margin-top:14px"><a href="#" data-k="start" data-v="manual">自分で手順を見ながら進める（上級者向け）</a></p>';
				else if(view==='q_cplan') h+=choices(NAMES.chat[A.chat]+' は、有料のプランですか？',[['plan','paid','有料プラン','月20ドル前後〜（Plus・Pro など）'],['plan','company','会社・チームのプラン',''],['plan','free','無料プラン',''],['plan','unknown','分からない','']],(A.chat==='claude'?'Claude の画面の左下（アカウント名）を押すと、プランの名前が出ます。<br>MISAGO SEO で Claude を使うには、有料のプラン（Pro 以上）が必要です。':'ChatGPT の画面の左下（アカウント名）を押すと、プランの名前が出ます。<br>ChatGPT は無料のプランでも使えます（使える回数に上限があります）。'));
				else if(view==='c_claude_plan') h+='<p class="aiag-ob-q">Claude は有料のプランが必要です</p><p>Claude がWordPressの画面を操作する機能は、有料のプラン（Pro 以上）で使えます。無料のプランのままでは、つなげません。'+(A.plan==='unknown'?'Claude の画面の左下（アカウント名）を押すと、プランの名前が出ます。':'')+'</p>'+
					choices('どうしますか？',[['plan','paid','有料のプランにした（している）','Pro 以上'],['chat','chatgpt','ChatGPT で無料で試す','ChatGPT のアカウントで始められます']],'<a href="'+esc(L.claude_pricing)+'" target="_blank" rel="noopener">Claude の料金のページ</a>　<span class="description">AIの料金は、AIの会社へのお支払いです（MISAGO SEO の料金とは別です）。</span>');
				else if(view==='q_app') h+=choices('パソコンに、'+APP[A.chat][0]+'は入っていますか？',[['app','yes','入っている',APP[A.chat][1]],['app','no','入っていない・分からない','これから入れます。'+NAMES.chat[A.chat]+' が入れ方を1つずつ案内します']],'AIがWordPressの画面を操作するには、パソコンに入れるアプリが必要です。ブラウザやスマホで '+esc(NAMES.chat[A.chat])+' と話しているだけの場合は「入っていない」を選んでください。');
				else if(view==='s_have'){ h+='<p class="aiag-ob-q">アプリのAIに、設定を頼みます</p><p class="description">'+((A.chat==='chatgpt'||A.chat==='claude')?esc(APP[A.chat][0]):'Claude のアプリ・Codex のアプリ・Chrome の Claude のどれか')+'を開いてください。入っていなかったときは '+(A.start==='have'&&!A.chat?'<a href="#" data-ob="restart">最初から答え直す</a>':'<a href="#" data-k="app" data-v="no">入れ方の案内へ</a>')+'。</p><ol class="aiag-ob-steps"><li>'+copyHtml()+'</li>'+checkHtml()+'</ol>'; startPoll(); }
				else if(view==='s_install'){ h+='<p class="aiag-ob-q">'+((A.chat==='chatgpt'||A.chat==='claude')?'いつものAIに、アプリの入れ方を教えてもらいます':'いつものAIに、MISAGO SEO で使えるかを聞きます')+'</p><ol class="aiag-ob-steps">'+
					'<li><h3>'+(A.chat==='other'?'いつものAIを開く':'いつもの '+esc(CHAT[A.chat][0])+' を開く')+'</h3><p>パソコンのブラウザで、'+(CHAT[A.chat][1]?'<a href="'+esc(CHAT[A.chat][1])+'" target="_blank" rel="noopener">'+esc(CHAT[A.chat][0])+'</a>':'いつも使っているAI')+' を開いて、新しいチャットにします。スマホで使っている方も、ここはパソコンで開いてください（アプリをパソコンに入れるため）。</p>'+mediaHtml('helper_open')+'</li>'+
					'<li><h3>この文を貼り付けて送る</h3><p>AIが、あなたのパソコン・プランに合うアプリを選び、入れ方を1つずつ案内します。分からないところは、そのままAIに聞いてください。</p>'+((A.chat==='gemini'||A.chat==='copilot'||A.chat==='other')?'<p class="description">MISAGO SEO は、ChatGPT（Codex）と Claude で動作を確かめています。'+esc(NAMES.chat[A.chat])+' で同じことができるかは、貼った文の中でAIが答えます。できない場合は、ChatGPT（無料で可）か Claude で進める案内が出ます。</p>':'')+''+document.getElementById('aiag-ob-tpl-helper').innerHTML+mediaHtml('helper_paste')+'</li>'+
					'<li><h3>アプリを入れ終わったら</h3><p>AIが「アプリに貼る文」を渡します。それを、入れたアプリのチャットに貼り付けて送ってください。AIがWordPressを開き、設定を始めます。</p><p>文をなくしたときは：<a href="#" data-k="app" data-v="yes">アプリに貼る文をここで出す</a></p></li>'+
					checkHtml()+'</ol>'; startPoll(); }
				else if(view==='s_new') h+='<p class="aiag-ob-q">まず、AIに登録します（無料から始められます）</p>'+
					'<p>パソコンのブラウザで、どちらかに登録してください。メールアドレスか Google のアカウントで登録できます。</p><ul style="list-style:disc;padding-left:2em"><li><a href="https://chatgpt.com/" target="_blank" rel="noopener">ChatGPT</a>：無料のプランのまま、Codex のアプリで MISAGO SEO を使えます（使える回数に上限があります）。</li><li><a href="https://claude.ai/" target="_blank" rel="noopener">Claude</a>：MISAGO SEO で使うには、有料のプラン（Pro 以上）が必要です。</li></ul><p class="description">AIの料金は、AIの会社へのお支払いです（MISAGO SEO の料金とは別です）。</p>'+mediaHtml('signup')+
					choices('登録できたら',[['chat','chatgpt','ChatGPT に登録した','次へ'],['chat','claude','Claude に登録した','次へ']])+CIH;
				else if(view==='q_ai') h+=choices('お使いのAIはどれですか？',[['ai','claude','Claude','Anthropic のAI'],['ai','chatgpt','ChatGPT','OpenAI のAI（Codex を含む）'],['ai','other','ほかのAI','Gemini・Copilot など'],['ai','none','まだ使っていない','これから始める']],'ブラウザやスマホで使っているだけ、という方も、使っているAIを選んでください。');
				else if(view==='q_pc') h+=choices('作業するパソコンはどれですか？',[['pc','win','Windows',''],['pc','mac','Mac','2020年以降の Mac（M1 など）'],['pc','mac_intel','古いMac','Intel の Mac'],['pc','locked','会社のパソコン','自分ではアプリを入れられない'],['pc','linux','Linux など',''],['pc','phone','パソコンは使わない','スマホ・タブレットだけ']]);
				else if(view==='q_plan') h+=choices(NAMES.ai[A.ai]+' の料金プランはどれですか？',[['plan','free','無料プラン',''],['plan','paid','有料プラン','月20ドル前後〜'],['plan','company','会社・チームのプラン',''],['plan','unknown','分からない','']],A.ai==='claude'?'Claude の画面の左下（アカウント名）→「設定」で確かめられます。':'ChatGPT の画面の左下（アカウント名）で確かめられます。');
				else if(view==='need_pc') h+='<p class="aiag-ob-q">パソコンが必要です</p><p>AIがWordPressの画面を操作するには、パソコン（Windows か Mac）で動くAIのアプリが必要です。スマホやタブレットだけでは、今のところ使えません。</p><p>パソコンがある場合は、<a data-back="pc">パソコンを選び直してください</a>。</p>'+CIH;
				else if(view==='choose') h+='<p class="aiag-ob-q">AIを選びましょう</p>'+(A.ai==='other'?'<p>Gemini・Copilot などは、まだ動作を確かめていません。動作を確かめている、次のどちらかをおすすめします。</p>':'')+
					'<table class="widefat striped" style="margin:0 0 14px"><thead><tr><th></th><th>Claude</th><th>ChatGPT（Codex）</th></tr></thead><tbody>'+
					'<tr><th>料金</th><td>有料プラン（Pro・月20ドル前後〜）が必要</td><td>無料から試せる（回数に上限）。有料は月20ドル前後〜</td></tr>'+
					'<tr><th>入れるもの</th><td>Claude のアプリ（Windows・Mac）か、Chrome の拡張機能</td><td>Codex のアプリ（Windows・2020年以降の Mac）</td></tr>'+
					'<tr><th>向いている方</th><td>文章の質を重視する方</td><td>まずお金をかけずに試したい方</td></tr></tbody></table>'+
					'<p class="description">AIの料金は、AIの会社へのお支払いです（MISAGO SEO の料金とは別です）。料金は変わることがあるので、<a href="'+esc(L.claude_pricing)+'" target="_blank" rel="noopener">Claude</a>・<a href="'+esc(L.chatgpt_pricing)+'" target="_blank" rel="noopener">ChatGPT</a> の料金のページで確かめてください。</p>'+
					choices('どちらで始めますか？',[['ai','claude','Claude で始める',''],['ai','chatgpt','ChatGPT（Codex）で始める','']]);
				else if(view==='claude_plan') h+='<p class="aiag-ob-q">Claude の有料プランが必要です</p><p>Claude がブラウザを操作する機能は、有料プラン（Pro 以上）で使えます。無料プランのままでは、つなげません。</p>'+
					choices('どうしますか？',[['plan','paid','有料プランにした（している）','Pro 以上'],['ai','chatgpt','ChatGPT（Codex）で無料で試す','ChatGPT のアカウントで始められます']],'<a href="'+esc(L.claude_pricing)+'" target="_blank" rel="noopener">Claude の料金のページ</a>');
				else if(view==='codex_no') h+='<p class="aiag-ob-q">このパソコンでは、Codex のアプリが使えません</p><p>Codex のアプリは、Windows と 2020年以降の Mac（M1 など）で動きます。'+(A.pc==='locked'?'会社のパソコンでアプリを入れられない場合は、パソコンの管理者に相談してください。':'')+'</p>'+
					choices('どうしますか？',[['ai','claude','Chrome の Claude で進める','Claude の有料プランが必要'],['pc','','パソコンを選び直す','']])+CIH;
				else { // 手順
					var r=D.routes[view];
					h+='<p class="aiag-ob-q">'+esc(r.title)+'</p>';
					if(A.pc==='locked') h+='<p class="aiag-ob-warn">会社のパソコンでは、アプリや拡張機能を入れることが禁止されている場合があります。入れられないときは、パソコンの管理者に相談してください。</p>';
					if(A.ai==='chatgpt'&&A.plan==='free') h+='<p class="description">無料プランは使える回数に上限があります。途中で止まったら、時間をおいてから続けてください。</p>';
					h+='<ol class="aiag-ob-steps">';
					r.steps.forEach(function(s){h+='<li><h3>'+esc(s[1])+'</h3>'+s[2]+mediaHtml(s[0])+'</li>';});
					h+='<li>'+copyHtml()+'</li>';
					h+=checkHtml();
					h+='</ol>';
					startPoll();
				}
				main.innerHTML=h;
			}
			var setupBox=document.getElementById('aiag-setup');
			function setupLoad(){ api('admin/setup').then(setupRender); }
			function setupRender(d){
				if(!d||!d.items){setupBox.innerHTML='';return;}
				var G={free:'無料：つなぐ・Google と Bing の順位を出す・改善案を全部出す',paid:'有料版 MISAGO Pro（最初の3か月は無料）：AIが改善案どおりに直し、記事を書く'};
				function num(x){return x==null?'—':String(x).replace(/\B(?=(\d{3})+(?!\d))/g,',');}
				function stage(){
					var r=d.results, b=d.baseline;
					if(!d.ranked) return '<div class="aiag-box" style="background:#f6f7f7;padding:10px 14px;margin:12px 0">上の設定が終わると、Google と Bing の順位が出ます。順位が出たら、AIが上げたいキーワードの改善案を全部出します（ここまで無料です）。</div>';
					var now='<table class="widefat striped" style="max-width:640px;margin:8px 0"><thead><tr><th>直近28日の Google</th><th>表示回数</th><th>クリック</th><th>平均の順位</th><th>10位以内の言葉</th><th>30位以内の言葉</th></tr></thead><tbody>'+
						(b?'<tr><td>使い始めた時（'+esc(b.date)+'）</td><td>'+num(b.impressions)+'</td><td>'+num(b.clicks)+'</td><td>'+(b.position==null?'—':b.position)+'</td><td>'+num(b.top10)+'</td><td>'+num(b.top30)+'</td></tr>':'')+
						'<tr><td>'+(b?'今':'今（'+esc(r.from)+'〜'+esc(r.to)+'）')+'</td><td>'+num(r.impressions)+'</td><td>'+num(r.clicks)+'</td><td>'+(r.position==null?'—':r.position)+'</td><td>'+num(r.top10)+'</td><td>'+num(r.top30)+'</td></tr></tbody></table>';
					if(!d.paid){ var ir=(d.items||[]).filter(function(r){return r.key==='improve_report';})[0], rdy=!ir||ir.done;
							return '<div class="aiag-box" style="background:#f0f6fc;border-left:4px solid #2271b1;padding:10px 14px;margin:12px 0"><strong>順位が出ました。</strong>'+now+(rdy?'<p><strong>改善案が出ました。</strong>「調べる・なおす」→「改善」タブで、何をすると・どうなるかを確かめてください。</p><p>この改善案どおりに直すことと、上げたいキーワードの記事を書いて下書きに入れることは、<strong>MISAGO Pro</strong> でAIがします。新しいページ・LP・ECショップ・アフィリエイトのページも、頼めば作れます。</p><p><strong>お名前・サイトのURL・メールアドレスだけで、今すぐ始められます。</strong>それ以外の個人情報はいただきません。<br><strong>最初の3か月は無料です。</strong>3か月で順位とアクセスがどう変わったかを、この表で確かめてから、続けるかを決められます。</p><p><a class="button button-primary" href="'+esc(d.try_url)+'" target="_blank" rel="noopener">3か月無料で、改善を始める</a></p>':'<p>次は、上の一覧の「上げたいキーワードを選ぶ」「AIに、改善案を全部出してもらう」です。AIが、何をすると・どうなるかを全部出します（ここまで無料です）。</p>')+'</div>'; }
					return '<div class="aiag-box" style="background:#edfaef;border-left:4px solid #00a32a;padding:10px 14px;margin:12px 0"><strong>有料版（お試し）を使っています。</strong>使い始めた時と今を比べられます。'+now+(d.trial_end?'<p>お試しの期限：<strong>'+esc(d.trial_end)+'</strong>。良い結果が出ていれば、続けてご利用ください。</p>':'')+'</div>';
				}
				var left=d.items.filter(function(r){return !r.done&&!r.optional&&(r.group==='free'||d.paid);}).length;
				var h='<h3 style="margin-top:0">設定の一覧（お客様にやっていただくこと）</h3><p>'+d.done+' / '+d.total+' 項目が済んでいます。'+(left?'<strong>まだの項目：あと'+left+'</strong>（「任意」の項目は数えていません）。':'<strong>必要な設定は、全部済んでいます。</strong>')+'AIが上から順に、1つずつ案内して確かめます。<span class="description">「自動」の項目は、済むと自動で ✓ になります。</span></p>'+(left?'<p><button type="button" class="button button-primary" id="aiag-setup-ask">AIに残りの設定を手伝ってもらう</button> <span class="description">AI に頼む文をコピーします。いつもの AI のチャットに貼ってください。</span></p>':'')+'<div style="background:#dcdcde;border-radius:4px;height:8px;margin:0 0 12px"><div style="background:#00a32a;height:8px;border-radius:4px;width:'+Math.round(d.done*100/Math.max(1,d.total))+'%"></div></div>';
				['free','paid'].forEach(function(g){
					var rows=d.items.filter(function(r){return r.group===g;}); if(!rows.length) return;
					if(g==='paid') h+=stage();
					h+='<h4 style="margin:14px 0 6px">'+esc(G[g]||g)+(g==='paid'&&!d.paid?'（ライセンスを登録すると使えます。最初の3か月は無料）':'')+'</h4><ol style="margin:0;padding-left:0;list-style:none">';
					rows.forEach(function(r){
						// 0.9.34：済んだ項目は「✓ 済み」と理由を出す（チェックの箱だと「やること」に見えるため）。まだの項目だけ、自分で付けられる箱を出す
						var box=r.done?'<span style="display:inline-block;margin-right:6px;color:#00a32a;font-weight:700">✓ 済み</span>':(r.check==='manual'?'<input type="checkbox" data-setup="'+esc(r.key)+'" style="margin:0 6px 0 0" title="済んだら ✓ を付けます">':'<span style="display:inline-block;width:16px;margin-right:6px;color:#a7aaad;font-weight:700">○</span>');
						var why=r.done&&r.reason?' <span class="aiag-setup-why">'+esc(r.reason)+(r.check==='manual'&&r.how!=='auto'?' <a href="#" data-unsetup="'+esc(r.key)+'">まだにする</a>':'')+'</span>':'';
						h+='<li data-key="'+esc(r.key)+'" data-left="'+(!r.done&&!r.optional&&(g==='free'||d.paid)?1:0)+'" style="border-top:1px solid #f0f0f1;padding:6px 0"><label>'+box+'<strong>'+r.no+'. '+esc(r.title)+'</strong></label>'+why+(r.optional?' <span style="font-size:11px;border:1px solid #a7aaad;border-radius:3px;padding:0 4px;color:#50575e">任意</span>':'')+' <span class="description">（'+esc(r.who)+(r.check==='auto'?'・自動':'')+'）</span>'+(r.why?'<div class="description" style="margin-left:22px">'+esc(r.why)+'</div>':'')+(r.steps&&r.steps.length?'<details style="margin-left:22px"'+(!r.done&&r.who==='お客様'?'':'')+'><summary>やり方</summary><ol>'+r.steps.map(function(x){return '<li>'+esc(x)+'</li>';}).join('')+'</ol></details>':'')+'</li>';
					});
					h+='</ol>';
				});
				setupBox.innerHTML=h;
				if(!setupJumped&&/[?&]next=1/.test(location.search)){ // 0.9.28：「あと◯」から来たら、最初のまだの項目へ
					setupJumped=true;
					var el=setupBox.querySelector('li[data-left="1"]');
					if(el){el.style.background='#fcf9e8';el.style.outline='2px solid #dba617';el.scrollIntoView({behavior:'smooth',block:'center'});setTimeout(function(){el.style.outline='';},6000);}
				}
			}
			var setupJumped=false;
			var SETUP_ASK='MISAGO の「設定の一覧」（GET /setup）を読んで、済んでいない項目を上から1つずつ手伝ってください。AI ができる項目（キーワード・参考資料・大事なページ・上げたいページへのリンクなど）は、内容を私に見せて、私が OK と言ってから保存してください。optional（任意）の項目は、するかどうかを先に聞いてください。パスワード・APIキーは聞かないでください（入れるのは私がします）。';
			setupBox.addEventListener('click',function(e){if(e.target.id!=='aiag-setup-ask')return;var b=e.target;window.aiagCopy(SETUP_ASK,true).then(function(ok){if(!ok)return;b.textContent='コピーしました。AI のチャットに貼ってください';setTimeout(function(){b.textContent='AIに残りの設定を手伝ってもらう';},4000);});});
			setupBox.addEventListener('change',function(e){var k=e.target.dataset.setup;if(!k)return;api('admin/setup','POST',{key:k,done:e.target.checked}).then(setupRender);});
			setupBox.addEventListener('click',function(e){var k=e.target.dataset&&e.target.dataset.unsetup;if(!k)return;e.preventDefault();api('admin/setup','POST',{key:k,done:false}).then(setupRender);});
			setupLoad(); setInterval(setupLoad,30000);
			function connected(s){return s&&s.seen&&s.seen.last>=startedAt-60;}
			function check(manual){
				api('admin/onboarding').then(function(s){
					if(connected(s)){ if(poll){clearInterval(poll);poll=null;} main.innerHTML=path()+document.getElementById('aiag-ob-tpl-done').innerHTML; save({done:true}); return; }
					if(manual){var w=document.getElementById('aiag-ob-wait');if(w)w.textContent='まだAIからの連絡はありません（'+new Date().toLocaleTimeString()+'）';var x=document.getElementById('aiag-ob-help');if(x)x.hidden=false;}
				});
			}
			document.getElementById('aiag-ob').addEventListener('click',function(e){
				var t=e.target.closest('button,a'); if(!t) return;
				if(t.dataset.k!==undefined&&t.dataset.v!==undefined){
					e.preventDefault();
					if(t.dataset.v==='') delete A[t.dataset.k]; else A[t.dataset.k]=t.dataset.v;
					if(t.dataset.k==='ai') delete A.plan;
					if(t.dataset.k==='chat'){ delete A.plan; delete A.app; }
					if(t.dataset.k==='start'&&t.dataset.v==='manual'){ delete A.chat; delete A.plan; delete A.app; }
					save(); render(); window.scrollTo(0,0); return;
				}
				if(t.dataset.back){e.preventDefault(); var order=['start','chat','ai','pc','plan','app'], i=order.indexOf(t.dataset.back); order.slice(i).forEach(function(k){delete A[k];}); save(); render(); return;}
				var act=t.dataset.ob; if(!act) return;
				e.preventDefault();
				if(act==='copy'){var g=document.getElementById(t.dataset.target);window.aiagCopy(g.value,true).then(function(ok){var c=t.parentNode.querySelector('.aiag-ob-copied');if(ok&&c)c.hidden=false;});}
				if(act==='check') check(true);
				if(act==='restart'){A={};save({done:false,skipped:false}).then(render);}
				if(act==='skip'){save({skipped:true}).then(function(){location.href=<?php echo wp_json_encode( admin_url( 'admin.php?page=aiag&tab=settings' ) ); ?>;});}
				if(act==='finish'){save({done:true}).then(function(){location.href=<?php echo wp_json_encode( admin_url( 'admin.php?page=aiag&tab=settings' ) ); ?>;});}
			});
			render();
		})();
		<?php } ); Admin::inline_script( $aiag_js ); ?>
		<?php
	}
}
