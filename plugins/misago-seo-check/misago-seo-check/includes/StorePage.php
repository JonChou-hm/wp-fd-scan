<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 1.0.2：「Google マップ」→「お店への来店対策」タブ。
 *
 * 上から順に：①お客さまとどこで会うか ②登録の手引き（1から10まで）③お店の情報 ④アクセスのページ・つなぐ ⑤週1回の点検。
 * 押すたびに保存して、画面を読み直す（どこまで済んだかが、いつも画面と同じになるように）。
 */
final class StorePage {

	/** 今の状態から、手引きの何段目を開くか。 */
	public static function current_step( $state ) {
		$m = array(
			'unknown'         => 2,
			'found_unclaimed' => 3,
			'found_other'     => 3,
			'not_found'       => 3,
			'pending'         => 8,
			'verified'        => 9,
		);
		return $m[ $state ] ?? 1;
	}

	public static function page() {
		$s     = Store::admin_state();
		$shape = $s['shape'];
		$url   = admin_url( 'admin.php?page=aiag&tab=store' );
		echo '<div class="aiag-store">';
		// 0.9.37：AI のアプリの中のブラウザの案内は、どの画面にも出る上の案内（admin-ui.js）に1つにまとめた

		// ① お店の形
		echo '<div class="aiag-box st-box" id="shape"><h2>① お客さまとは、どこで会いますか？</h2>';
		echo '<p class="description">いちばん近いものを1つ選んでください。あとで、ここから変えられます。<br>考える順：①お客さまが来られる場所（お店・事務所・教室）はありますか？ ②こちらからお客さまの所へ伺ったり、届けたりしますか？ ①だけなら「お店に来てもらう」、②だけなら「伺う」、両方なら「両方」、どちらもなければ下の2つから選びます。</p>';
		echo '<div class="st-shapes">';
		foreach ( $s['shapes'] as $i => $sh ) {
			if ( 3 === $i ) {
				echo '<p class="st-sep">お客さまと会わずに、ネットだけで済む商売</p>';
			}
			echo '<label class="st-shape' . ( $shape === $sh['key'] ? ' on' : '' ) . '"><input type="radio" name="st-shape" value="' . esc_attr( $sh['key'] ) . '"' . checked( $shape, $sh['key'], false ) . '> <strong>' . esc_html( $sh['label'] ) . '</strong><span class="description">' . esc_html( $sh['desc'] ) . '</span></label>';
		}
		echo '</div>';
		echo '<p class="description">迷ったら：お客さまと会って仕事をするなら、上の3つのどれか。会わずにネットだけで済むなら、下の2つのどれか。</p>';
		echo '<p><button type="button" class="button button-primary" id="st-shape-save">この形で保存</button> <span class="st-msg" id="st-shape-msg"></span></p>';
		if ( '' !== $shape && ! $s['eligible'] ) {
			echo '<div class="notice notice-info inline"><p><strong>Google マップの登録は、対象外です。</strong>Google マップは、お客さまと会う場所（お店に来てもらう・こちらから伺う）がある商売のためのものです。ネットだけの商売は登録できないので、検索の対策（記事と改善）だけで進めます。お店に来てもらうことや、伺うことがあれば、上で選び直してください。</p></div>';
		}
		echo '</div>';

		if ( ! $s['eligible'] ) {
			echo '</div>';
			self::script( $s );
			return;
		}

		// ② 登録の手引き
		$cur   = self::current_step( $s['state'] );
		$steps = StoreGuide::steps( $shape );
		echo '<div class="aiag-box st-box" id="guide"><h2>② Google マップへの登録の手引き（1から10まで）</h2>';
		echo '<p>今の状態：<strong class="st-state">' . esc_html( $s['states'][ $s['state'] ] ) . '</strong></p>';
		echo '<p class="description">Google マップへの登録は無料です。上から1つずつ進めます。済んだら、段の中のボタンで記録します。Google の画面がこの説明と違うときは、下の［AI に手伝ってもらう文をコピー］を押して AI のチャットに貼ると、AI が今の画面を一緒に見て案内します（ログイン・パスワード・確認コードは、ご自身で入れます）。</p>';
		echo '<p><button type="button" class="button" id="st-ask">AI に手伝ってもらう文をコピー</button> <span class="description">（この手引きは ' . esc_html( wp_date( 'Y年n月j日', strtotime( StoreGuide::CHECKED . ' 12:00:00' ) ) ) . ' に Google の画面とヘルプで確かめました）</span></p>';
		foreach ( $steps as $st ) {
			$done = $st['no'] < $cur;
			echo '<details class="st-step' . ( $done ? ' done' : '' ) . '"' . ( $st['no'] === $cur ? ' open' : '' ) . '><summary>' . ( $done ? '✓ ' : ( $st['no'] === $cur ? '▶ ' : '' ) ) . esc_html( $st['no'] . '. ' . $st['title'] ) . '</summary>';
			echo '<dl>';
			foreach ( array( 'do' => 'すること', 'click' => 'ここを押す → 次はここ', 'prepare' => '用意するもの', 'trap' => 'つまずきやすい所', 'fail' => 'うまくいかないとき' ) as $k => $lab ) {
				if ( '' !== (string) $st[ $k ] ) {
					echo '<dt>' . esc_html( $lab ) . '</dt><dd>' . esc_html( $st[ $k ] ) . '</dd>';
				}
			}
			echo '</dl>';
			if ( $st['record'] ) {
				echo '<p class="st-rec">結果を記録する：';
				foreach ( $st['record'] as $r ) {
					echo ' <button type="button" class="button' . ( $s['state'] === $r[0] ? ' button-primary' : '' ) . '" data-st-state="' . esc_attr( $r[0] ) . '">' . esc_html( $r[1] ) . '</button>';
				}
				echo '</p>';
			}
			echo '</details>';
		}
		echo '<p class="description st-fix">記録をまちがえたとき：<select id="st-state-pick">';
		foreach ( $s['states'] as $k => $lab ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $s['state'], $k, false ) . '>' . esc_html( $lab ) . '</option>';
		}
		echo '</select> <button type="button" class="button" id="st-state-set">この状態にする</button> <span class="st-msg" id="st-state-msg"></span></p>';
		if ( ! $s['pro'] ) {
			echo '<p class="description st-pro">MISAGO Pro では、AI がホームページを読んでお店の情報の案を作り、Google に貼る説明文・最新情報の投稿文・クチコミの返事の案も書きます。AI が書くブログの記事の最後に、地図とお店への案内も出せます。</p>';
		}
		echo '</div>';

		// ③ お店の情報
		$l = $s['live'];
		echo '<div class="aiag-box st-box" id="info"><h2>③ お店の情報</h2>';
		echo '<p class="description">ここに入れた情報が、アクセスのページ・地図・ボタン・構造化データに出ます。Google マップに入れる内容とそろえると、探す人が迷いません。［お店の情報を保存］を押すまで、どこにも出ません。' . ( $s['address_allowed'] ? '' : '<strong>「伺う」形なので、住所はホームページのどこにも出しません。</strong>' ) . '</p>';
		if ( 'service_area' === $shape ) {
			echo '<div class="notice notice-info inline"><p><strong>「伺う」形では、ホームページに出すのは、店名と、下の④で選んだ「伺う地域・電話・問い合わせ」だけです。</strong>住所・地図・営業時間・ご案内の文・写真・予約・Google マップへのリンクは出しません（ここに入れる欄もありません）。</p></div>';
		}
		if ( $s['moved'] ) {
			echo '<div class="notice notice-warning inline"><p><strong>お店の形を「伺う」に変えました。</strong>前に入れた住所・行き方・写真などは、ホームページのどこにも出していません（消してはいないので、来てもらう形に戻すと、また出ます）。内容を確かめて、伺う形で一度［お店の情報を保存］を押してください。出すもの（伺う地域・電話・問い合わせ）は、④で選びます。</p>';
			echo '<p>あわせて確かめてください：①前に作ったアクセスのページや、ほかのページの本文に住所が書かれていないか ②SEO プラグイン（Rank Math など）のお店の設定に住所が入っていないか ③キャッシュのプラグインを使っていれば、キャッシュを消す。</p></div>';
		}
		if ( $s['proposed'] ) {
			$p = $s['proposed'];
			echo '<div class="st-prop"><p><strong>AI の案があります</strong>（' . esc_html( (string) $p['at'] ) . '）。今の内容と比べて、よければ［案を入力欄に入れる］を押し、確かめてから［お店の情報を保存］を押してください。</p><table class="widefat striped"><thead><tr><th>項目</th><th>今の内容</th><th>AI の案</th><th>どこに書いてあったか</th></tr></thead><tbody>';
			foreach ( (array) $p['given'] as $k ) {
				if ( ! isset( Store::FIELDS[ $k ] ) || 'map_src' === $k || ! in_array( $k, $s['sa_fields'], true ) ) {
					continue;
				}
				$a = is_array( $l[ $k ] ) ? wp_json_encode( $l[ $k ], JSON_UNESCAPED_UNICODE ) : (string) $l[ $k ];
				$b = is_array( $p['info'][ $k ] ) ? self::hours_text( $p['info'][ $k ] ) : (string) $p['info'][ $k ];
				if ( 'hours' === $k ) {
					$a = self::hours_text( (array) $l['hours'] );
				}
				echo '<tr><th>' . esc_html( Store::FIELDS[ $k ][0] ) . '</th><td>' . nl2br( esc_html( $a ) ) . '</td><td>' . nl2br( esc_html( $b ) ) . '</td><td class="description">' . esc_html( (string) ( $p['sources'][ $k ] ?? '' ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
			foreach ( (array) ( $p['warnings'] ?? array() ) as $w ) {
				echo '<p class="description">⚠ ' . esc_html( $w ) . '</p>';
			}
			echo '<p><button type="button" class="button" id="st-prop-use">案を入力欄に入れる</button> <button type="button" class="button-link" id="st-prop-clear">案を消す</button></p></div>';
		}
		self::$only = $s['sa_fields'];
		echo '<table class="form-table st-form">';
		self::row( 'name', '店名（看板の名前）', '<input class="regular-text" data-f="name" value="' . esc_attr( $l['name'] ) . '"><p class="description">看板で使っている本当の名前。地名や業種を足さないでください。</p>' );
		self::row( 'category', '業種', '<input class="regular-text" data-f="category" value="' . esc_attr( $l['category'] ) . '" placeholder="例：美容室・水道工事・税理士事務所">' );
		self::row( 'status', '営業の状態', '<select data-f="status"><option value="open"' . selected( $l['status'], 'open', false ) . '>営業中</option><option value="temp_closed"' . selected( $l['status'], 'temp_closed', false ) . '>臨時休業中</option><option value="closed"' . selected( $l['status'], 'closed', false ) . '>閉店</option></select>' );
		if ( $s['address_allowed'] ) {
			self::row( 'postal', '郵便番号', '<input data-f="postal" value="' . esc_attr( $l['postal'] ) . '" placeholder="例：040-0000" size="12">' );
			self::row( 'address', '住所', '<input class="large-text" data-f="address" value="' . esc_attr( $l['address'] ) . '" placeholder="例：○○県○○市○○町1-2-3 ○○ビル2階">' );
		}
		if ( $s['areas_allowed'] ) {
			self::row( 'areas', '伺う地域', '<textarea class="large-text" rows="3" data-f="areas" placeholder="1行に1つ。例：○○市&#10;○○町">' . esc_textarea( $l['areas'] ) . '</textarea><p class="description">本当に伺える市町村だけ（20まで）。</p>' );
		}
		self::row( 'phone', '電話番号', '<input data-f="phone" value="' . esc_attr( $l['phone'] ) . '" placeholder="例：0000-00-0000">' );
		$hrs = '';
		foreach ( Store::DAYS as $d => $lab ) {
			$hrs .= '<label class="st-day"><span>' . esc_html( $lab ) . '</span><input data-h="' . esc_attr( $d ) . '" value="' . esc_attr( str_replace( ',', '、', (string) $l['hours'][ $d ] ) ) . '" placeholder="例：9:00-18:00（休みは空）"></label>';
		}
		self::row( 'hours', '営業時間', $hrs . '<p class="description">昼休みがあるときは「9:00-12:00、13:00-18:00」。休みの曜日は空のまま。</p>' );
		self::row( 'special', '特別な営業時間', '<textarea class="large-text" rows="3" data-f="special" placeholder="1行に1日。例：2026-12-31 休み&#10;2026-12-30 10:00-15:00 年末">' . esc_textarea( $l['special'] ) . '</textarea><p class="description">祝日・年末年始・臨時休業。Google マップの「特別営業時間」にも同じものを入れます。</p>' );
		self::row( 'access', $s['address_allowed'] ? '行き方' : 'ご案内', '<textarea class="large-text" rows="3" data-f="access" placeholder="' . esc_attr( $s['address_allowed'] ? '例：○○駅から歩いて5分。駐車場3台（お店の前）。' : '例：お見積もりは無料です。○○市内は出張料がかかりません。' ) . '">' . esc_textarea( $l['access'] ) . '</textarea>' );
		self::row( 'photo_ids', '写真', '<input type="hidden" data-f="photo_ids" value="' . esc_attr( $l['photo_ids'] ) . '"><span id="st-photos" class="st-photos"></span> <button type="button" class="button" id="st-photo-pick">写真を選ぶ</button><p class="description">' . esc_html( $s['address_allowed'] ? '外観・入口・店内など（6枚まで）。' : '仕事のようす・道具・車など（6枚まで）。' ) . '</p>' );
		$pc = (string) $s['profile_contact'];
		self::row( 'contact_url', '問い合わせのページ', '<input class="large-text" data-f="contact_url" value="' . esc_attr( $l['contact_url'] ) . '" placeholder="例：https://example.com/contact/">' . ( '' !== $pc && $pc !== $l['contact_url'] ? ' <button type="button" class="button" id="st-contact-fill" data-url="' . esc_attr( $pc ) . '">サイトの情報の問い合わせページを入れる</button><span class="description">（' . esc_html( $pc ) . '）</span>' : '' ) . '<p class="description">［問い合わせ］のボタンの行き先です。ここで確かめて保存した URL だけを使います（サイトの情報の URL が変わっても、ここは変わりません）。地図の URL は入れられません。</p>' );
		self::row( 'reserve_url', '予約のページ', '<input class="large-text" data-f="reserve_url" value="' . esc_attr( $l['reserve_url'] ) . '" placeholder="あれば。https://…">' );
		self::row( 'gbp_url', 'Google マップのお店のページ', '<input class="large-text" data-f="gbp_url" value="' . esc_attr( $l['gbp_url'] ) . '" placeholder="Google マップでお店を開き、［共有］→［リンクをコピー］で出る URL"><p class="description">［Google マップで見る］のボタンに使います。空なら店名' . ( $s['address_allowed'] ? 'と住所' : '' ) . 'で探す形になります。</p>' );
		self::row( 'review_url', 'クチコミを書いてもらう URL', '<input class="large-text" data-f="review_url" value="' . esc_attr( $l['review_url'] ) . '" placeholder="Google ビジネスプロフィールの［クチコミをリクエスト］で出る URL">' );
		if ( $s['address_allowed'] ) {
			self::row( 'map_src', '地図', '<textarea class="large-text code" rows="2" data-f="map_src" placeholder="Google マップでお店を開き、［共有］→［地図を埋め込む］→［HTML をコピー］で出たコードを貼る">' . esc_textarea( $l['map_src'] ) . '</textarea> <button type="button" class="button" id="st-map-check">地図を確かめる</button><div id="st-map-preview" class="st-map"></div><p class="description">Google マップの地図だけが入ります（ほかのコードは入りません）。正しいお店か、地図で確かめてから保存してください。地図を出したページを人が見ると、その人のブラウザが Google の地図を読み込みます（Google のプライバシーポリシーが当てはまります）。</p>' );
		}
		self::row( 'place_id', 'Place ID（分かれば）', '<input class="regular-text code" data-f="place_id" value="' . esc_attr( $l['place_id'] ) . '"><p class="description">分からなければ空のままで大丈夫です。</p>' );
		echo '</table>';
		self::$only = null;
		echo '<p><button type="button" class="button button-primary" id="st-info-save">お店の情報を保存</button> <span class="st-msg" id="st-info-msg"></span></p>';
		if ( ! empty( $s['live_meta']['at'] ) ) {
			echo '<p class="description">最後に保存：' . esc_html( (string) $s['live_meta']['at'] ) . '（UTC）</p>';
		}
		echo '</div>';

		// ④ アクセスのページ・つなぐ
		echo '<div class="aiag-box st-box" id="page"><h2>④ アクセスのページ・ホームページとつなぐ</h2>';
		if ( $s['page'] ) {
			$pg = $s['page'];
			echo '<p>アクセスのページ：<strong>' . esc_html( $pg['title'] ) . '</strong>（' . esc_html( 'publish' === $pg['status'] ? '公開中' : '下書き・まだ公開していません' ) . '） <a class="button" href="' . esc_url( (string) $pg['edit'] ) . '">編集の画面で開く</a>' . ( 'publish' === $pg['status'] ? ' <a href="' . esc_url( (string) $pg['view'] ) . '" target="_blank" rel="noopener">ページを見る</a>' : '' ) . '</p>';
			if ( 'publish' !== $pg['status'] ) {
				echo '<p class="description">編集の画面で中身を確かめて、［公開］を押してください（MISAGO は勝手に公開しません）。</p>';
			}
		} else {
			echo '<p>店名・営業時間・地図・ボタン・行き方をまとめた固定ページの<strong>下書き</strong>を作ります（公開は、確かめてからご自身でします）。</p>';
			echo '<p><button type="button" class="button button-primary" id="st-page-create">アクセスのページの下書きを作る</button> <span class="st-msg" id="st-page-msg"></span></p>';
			$pages = get_pages( array( 'post_status' => array( 'publish', 'draft' ), 'number' => 200 ) );
			if ( $pages ) {
				echo '<p class="description">もう「アクセス」のページがあるときは、そのページを選べます（中身は変えません。下の部品のショートコードを、好きな所に貼ってください）：<select id="st-page-pick"><option value="">選ぶ</option>';
				foreach ( $pages as $pp ) {
					echo '<option value="' . esc_attr( (string) $pp->ID ) . '">' . esc_html( get_the_title( $pp ) ) . '</option>';
				}
				echo '</select> <button type="button" class="button" id="st-page-use">このページを使う</button></p>';
			}
		}
		if ( ! $s['address_allowed'] ) {
			$sh = $s['sa_show'];
			if ( ! $s['sa_set'] ) {
				echo '<div class="notice notice-warning inline" id="st-sa-first"><p><strong>伺う形で、ホームページに出すものを、まだ選んでいません。</strong>選ぶまでは店名だけを出します。出したいものに ✓ を付けて［保存］を押してください。</p></div>';
			}
			echo '<h3>ホームページに出すもの（伺う形）</h3><p class="description">伺う形のお店は、店名と、ここで選んだものだけを出します（住所・地図・ルート案内・営業時間・写真・予約・Google マップのお店のページへのリンクは出しません）。</p><p><label><input type="checkbox" data-sa="areas"' . checked( $sh['areas'], true, false ) . '> 伺う地域</label>　<label><input type="checkbox" data-sa="phone"' . checked( $sh['phone'], true, false ) . '> 電話番号と［電話する］</label>　<label><input type="checkbox" data-sa="contact"' . checked( $sh['contact'], true, false ) . '> ［問い合わせ］（③の「問い合わせのページ」）</label> <button type="button" class="button" id="st-sa-save">保存</button> <span class="st-msg" id="st-sa-msg"></span></p>';
		}
		echo '<h3>部品（どのページにも置けます）</h3><p class="description">ショートコード <code>[misago_store]</code>（全部）、<code>[misago_store part="map"]</code>（地図）、<code>[misago_store part="buttons"]</code>（ボタン）、<code>[misago_store part="hours"]</code>（営業時間）。ブロックの編集画面では「お店の情報（MISAGO）」のブロックでも置けます。</p>';
		$m = $s['menu'];
		echo '<h3>メニューに「アクセス」を足す</h3>';
		if ( 'block' === $m['kind'] ) {
			echo '<p class="description">このテーマのメニューは、サイトエディターで足します。<a href="' . esc_url( $m['editor'] ) . '">サイトエディターの「ナビゲーション」を開く</a> → ［＋］→ アクセスのページを選びます。</p>';
		} elseif ( empty( $m['menus'] ) ) {
			echo '<p class="description">メニューがまだありません。「外観」→「メニュー」で作ってから、ここで足せます。</p>';
		} else {
			echo '<p><select id="st-menu-pick">';
			foreach ( $m['menus'] as $mm ) {
				echo '<option value="' . esc_attr( (string) $mm['id'] ) . '"' . selected( $m['primary'], $mm['id'], false ) . '>' . esc_html( $mm['name'] . ( $mm['has'] ? '（もう入っています）' : '' ) ) . '</option>';
			}
			echo '</select> <button type="button" class="button" id="st-menu-add">選んだメニューの最後に足す</button> <span class="st-msg" id="st-menu-msg"></span></p><p class="description">アクセスのページを公開してから押せます。同じものが入っていれば、足しません。</p>';
		}
		echo '<h3>Google マップの「ウェブサイト」欄に入れる URL</h3><p><input class="large-text code" readonly value="' . esc_attr( $s['utm_url'] ) . '" id="st-utm"> <button type="button" class="button" id="st-utm-copy">コピー</button></p><p class="description">地図から来た人を、アクセス解析で分けて数えられます。</p>';
		$owner = array(
			'rank_math'    => 'Rank Math（ローカル SEO）',
			'yoast_local'  => 'Yoast Local SEO',
			'aioseo_local' => 'All in One SEO（ローカル SEO）',
			'misago'       => 'MISAGO',
		);
		echo '<h3>構造化データ（検索エンジンにお店の情報を伝える）</h3><p class="description">今は <strong>' . esc_html( $owner[ $s['schema_by'] ] ) . '</strong> が出す設定です。' . ( 'misago' !== $s['schema_by'] ? 'お店の情報が二重に出ないよう、ふつうはそちらに任せます。' : 'MISAGO が、公開中のアクセスのページにだけ1件出します（クチコミの星は出しません）。' ) . '</p>';
		echo '<p><select id="st-schema"><option value="auto"' . selected( $s['schema'], 'auto', false ) . '>おまかせ（ほかの SEO プラグインが出していれば任せる）</option><option value="on"' . selected( $s['schema'], 'on', false ) . '>MISAGO が出す</option><option value="off"' . selected( $s['schema'], 'off', false ) . '>出さない</option></select> <button type="button" class="button" id="st-schema-save">保存</button> <span class="st-msg" id="st-schema-msg"></span></p>';
		echo '<h3>ボタンが押された数を数える</h3><p><label><input type="checkbox" id="st-track"' . checked( $s['track'], 'on', false ) . '> ［電話する］［ルート案内］などが押された数を、アクセス解析（GA4）に送る</label> <button type="button" class="button" id="st-track-save">保存</button> <span class="st-msg" id="st-track-msg"></span></p><p class="description">Site Kit でアナリティクスがつながっているときだけ送ります。送るのはボタンの種類だけです（電話番号や URL は送りません）。</p>';
		do_action( 'aiag_store_page_connect', $s );
		echo '</div>';

		// ⑤ 週1回の点検
		echo '<div class="aiag-box st-box" id="check"><h2>⑤ 週1回の点検</h2>';
		if ( 'verified' !== $s['state'] ) {
			echo '<p class="description">オーナー確認が済むと、ここで週1回の点検をします。</p>';
		} else {
			$last = (int) ( $s['check']['last_at'] ?? 0 );
			echo '<p class="description">' . esc_html( $last ? '前回の点検：' . wp_date( 'n月j日', $last ) . ( $s['check']['due'] ? '（7日たちました）' : '' ) : 'まだ点検していません。' ) . ' Google ビジネスプロフィールの画面を開いて、できたものに ✓ を付けて保存します。</p><ul class="st-check">';
			foreach ( $s['check_items'] as $k => $lab ) {
				echo '<li><label><input type="checkbox" data-ck="' . esc_attr( $k ) . '"> ' . esc_html( $lab ) . '</label></li>';
			}
			echo '</ul><p><button type="button" class="button button-primary" id="st-check-save">点検を保存</button> <span class="st-msg" id="st-check-msg"></span></p>';
			echo '<p class="description">クチコミは、特典と引き換えに頼んだり、星の数を指定したりしないでください。「よろしければ、ご利用の感想をお聞かせください」くらいの頼み方にします。</p>';
		}
		echo '</div>';

		do_action( 'aiag_store_page_after', $s );
		// 0.9.36：試したあとのやり直し用（2回押したときだけ消す。ブラウザの小窓は使わない）
		echo '<div class="aiag-box st-box" id="reset"><h2>お店の情報を、すべて消す</h2><p class="description">試しに入れた情報を消して、やり直すときに使います。消すもの：③のお店の情報・②の登録の記録・⑤の点検・ホームページに出すものの選択・AI の案' . ( apply_filters( 'aiag_store_pro', false ) ? '・AI が作った文' : '' ) . '。残すもの：①のお店の形（選び直せます）・作ったアクセスのページ（要らなければ「固定ページ」でゴミ箱へ）。</p>';
		echo '<p><button type="button" class="button" id="st-reset">お店の情報をすべて消す</button> <span id="st-reset-ask" hidden><strong>本当に消しますか？元には戻せません。</strong> <button type="button" class="button button-primary" id="st-reset-yes">本当に消す</button> <button type="button" class="button" id="st-reset-no">やめる</button></span> <span class="st-msg" id="st-reset-msg"></span></p></div>';
		echo '</div>';
		self::script( $s );
	}

	private static $only = null;

	private static function row( $key, $label, $html ) {
		if ( null !== self::$only && ! in_array( $key, self::$only, true ) ) {
			return; // 伺う形では出さない項目（欄も出さない）
		}
		echo '<tr><th>' . esc_html( $label ) . '</th><td>' . $html . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- 中身は呼ぶ側でエスケープ済み
	}

	public static function hours_text( array $h ) {
		$lines = array();
		foreach ( Store::DAYS as $d => $lab ) {
			$lines[] = mb_substr( $lab, 0, 1 ) . '：' . ( '' !== (string) ( $h[ $d ] ?? '' ) ? str_replace( ',', '、', (string) $h[ $d ] ) : '休み' );
		}
		return implode( "\n", $lines );
	}


	private static function script( array $s ) {
		wp_enqueue_media();
		$data = array(
			'root'  => esc_url_raw( rest_url( 'aiag/v1/' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'prop'  => $s['proposed'] ? $s['proposed']['info'] : null,
			'ver'   => $s['ver'],
			'shape' => $s['shape'],
			'given' => $s['proposed'] ? $s['proposed']['given'] : array(),
			'ask'   => 'MISAGO SEO の「Google マップ」で、Google マップへの登録を手伝ってください。最初に GET /store を読み、guide（登録の手引き）と state（今の状態）を見て、今の段から1回に1つだけ案内してください。Google の画面を一緒に見るときは、内蔵ブラウザで開いてください。ログイン・パスワード・確認コード・本人確認の書類は私が入れます（聞かないでください）。MISAGO の「Google マップ」タブの欄（お店の形・お店の情報など）は、あなたが内蔵ブラウザで入れたり選んだりしてかまいません。保存・記録のボタンは、私が確かめてから押します。店名に地名や業種を足す案は出さないでください。',
		);
		$aiag_js = Admin::capture( function () use ( $data ) {
		?>
		(function(){
			var D=<?php echo wp_json_encode( $data ); ?>;
			function $(id){return document.getElementById(id);}
			function api(path,body){var r=D.root+path;return fetch(r,{method:body?'POST':'GET',credentials:'same-origin',headers:{'X-WP-Nonce':D.nonce,'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined}).then(function(x){return x.json();});}
			function msg(id,t,ok){var m=$(id);if(m){m.textContent=t;m.className='st-msg '+(ok?'ok':'err');}}
			function err(r){return r&&r.message?r.message+(r.data&&r.data.hint?' '+r.data.hint:''):'保存できませんでした。';}
			function done(id,anchor){return function(r){if(r&&r.code){if(!$(id)){window.aiagShowText?window.aiagShowText(err(r),'保存できませんでした'):alert(err(r));return;}msg(id,err(r),false);return;}var w=(r&&r.warnings)||[];if(w.length){msg(id,'保存しました。'+w.join(' '),true);setTimeout(function(){go(anchor);},2500);}else{go(anchor);}};}
			function go(anchor){location.hash=anchor;location.reload();}
			function on(id,f){var e=$(id);if(e)e.addEventListener('click',f);}
			document.querySelectorAll('input[name="st-shape"]').forEach(function(r){r.addEventListener('change',function(){document.querySelectorAll('.st-shape').forEach(function(l){l.classList.toggle('on',l.contains(r)&&r.checked);});});});
			on('st-shape-save',function(){var r=document.querySelector('input[name="st-shape"]:checked');if(!r){msg('st-shape-msg','1つ選んでください。',false);return;}api('admin/store/shape',{shape:r.value}).then(done('st-shape-msg','shape'));});
			document.querySelectorAll('[data-st-state]').forEach(function(b){b.addEventListener('click',function(){api('admin/store/state',{state:b.getAttribute('data-st-state')}).then(done('st-state-msg','guide'));});});
			on('st-state-set',function(){api('admin/store/state',{state:$('st-state-pick').value,note:'手で直した'}).then(done('st-state-msg','guide'));});
			on('st-ask',function(){window.aiagCopy(D.ask);});
			function collect(){var o={hours:{}};document.querySelectorAll('[data-f]').forEach(function(e){o[e.getAttribute('data-f')]=e.value;});document.querySelectorAll('[data-h]').forEach(function(e){o.hours[e.getAttribute('data-h')]=e.value;});return o;}
			on('st-contact-fill',function(){var e=document.querySelector('[data-f="contact_url"]');if(e)e.value=this.getAttribute('data-url');msg('st-info-msg','入れました。確かめてから［お店の情報を保存］を押してください。',true);});
			on('st-info-save',function(){msg('st-info-msg','保存しています…',true);api('admin/store/info',{info:collect(),ver:D.ver,shape:D.shape}).then(function(r){if(r&&r.code){msg('st-info-msg',err(r),false);return;}go('info');});});
			on('st-sa-save',function(){var v={};document.querySelectorAll('[data-sa]').forEach(function(c){v[c.getAttribute('data-sa')]=c.checked?1:0;});api('admin/store/option',{key:'sa_show',value:v}).then(done('st-sa-msg','page'));});
			on('st-track-save',function(){api('admin/store/option',{key:'track',value:$('st-track').checked?'on':'off'}).then(done('st-track-msg','page'));});
			on('st-prop-use',function(){if(!D.prop)return;(D.given||[]).forEach(function(k){if(k==='hours'){Object.keys(D.prop.hours||{}).forEach(function(d){var e=document.querySelector('[data-h="'+d+'"]');if(e)e.value=String(D.prop.hours[d]||'').replace(/,/g,'、');});return;}var e=document.querySelector('[data-f="'+k+'"]');if(e&&D.prop[k]!==undefined)e.value=D.prop[k];});msg('st-info-msg','案を入れました。確かめてから［お店の情報を保存］を押してください。',true);showPhotos();$('info').scrollIntoView();});
			on('st-prop-clear',function(){api('admin/store/proposal/clear',{}).then(done('st-info-msg','info'));});
			on('st-map-check',function(){var c=document.querySelector('[data-f="map_src"]').value;api('admin/store/map-check',{code:c}).then(function(r){var p=$('st-map-preview');p.innerHTML='';if(r&&r.src){var f=document.createElement('iframe');f.src=r.src;f.loading='lazy';f.referrerPolicy='no-referrer-when-downgrade';p.appendChild(f);var t=document.createElement('p');t.className='description';t.textContent='この地図で正しいお店か確かめてから、［お店の情報を保存］を押してください。';p.appendChild(t);}else{var t2=document.createElement('p');t2.className='st-msg err';t2.textContent=err(r);p.appendChild(t2);}});});
			function showPhotos(){var box=$('st-photos');var h=document.querySelector('[data-f="photo_ids"]');if(!box||!h)return;box.innerHTML='';var ids=h.value.split(',').filter(Boolean);if(!ids.length){box.textContent='（まだありません）';return;}if(!window.wp||!wp.media||!wp.media.attachment){box.textContent=ids.length+'枚';return;}ids.forEach(function(id){var a=wp.media.attachment(id);a.fetch().then(function(){var u=(a.get('sizes')&&a.get('sizes').thumbnail)?a.get('sizes').thumbnail.url:a.get('url');var i=document.createElement('img');i.src=u;i.alt='';box.appendChild(i);});});}
			on('st-photo-pick',function(){if(!window.wp||!wp.media)return;var fr=wp.media({title:'写真を選ぶ（6枚まで）',library:{type:'image'},multiple:true,button:{text:'この写真を使う'}});fr.on('select',function(){var ids=fr.state().get('selection').map(function(a){return a.id;}).slice(0,6);document.querySelector('[data-f="photo_ids"]').value=ids.join(',');showPhotos();});fr.open();});
			showPhotos();
			on('st-page-create',function(){this.disabled=true;api('admin/store/page',{}).then(done('st-page-msg','page'));});
			on('st-page-use',function(){var v=$('st-page-pick').value;if(!v)return;api('admin/store/page',{page_id:parseInt(v,10)}).then(done('st-page-msg','page'));});
			on('st-menu-add',function(){api('admin/store/menu',{menu_id:parseInt($('st-menu-pick').value,10)}).then(done('st-menu-msg','page'));});
			on('st-reset',function(){$('st-reset-ask').hidden=false;});
			on('st-reset-no',function(){$('st-reset-ask').hidden=true;});
			on('st-reset-yes',function(){this.disabled=true;msg('st-reset-msg','消しています…',true);api('admin/store/reset',{confirm:'消す'}).then(done('st-reset-msg','shape'));});
			on('st-utm-copy',function(){window.aiagCopy($('st-utm').value);});
			on('st-schema-save',function(){api('admin/store/option',{key:'schema',value:$('st-schema').value}).then(done('st-schema-msg','page'));});
			on('st-check-save',function(){var it=[];document.querySelectorAll('[data-ck]').forEach(function(c){if(c.checked)it.push(c.getAttribute('data-ck'));});if(!it.length){msg('st-check-msg','できたものに ✓ を付けてください。',false);return;}api('admin/store/check',{items:it}).then(done('st-check-msg','check'));});
		})();
		<?php
		} ); Admin::inline_script( $aiag_js );
	}
}
