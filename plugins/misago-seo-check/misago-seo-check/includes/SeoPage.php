<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 「調べる・なおす」→「検索順位」タブと「調べる・なおす」→「改善」タブ。
 * 順位：取り込まれた順位（Search Console など）をキーワードごとに表示する（1.0）。
 * 改善：順位が悪い・上がらない記事を、AIが書き換える案を作り、管理者が確認して反映する（1.1で作る。今は進め方の表示だけ）。
 */
final class SeoPage {

	/** 直近60日の順位を、キーワードごとにまとめて読む。 */
	private static function rows() {
		global $wpdb;
		$kw    = Db::t( 'keywords' );
		$rh    = Db::t( 'rank_history' );
		$since = gmdate( 'Y-m-d', time() - 60 * DAY_IN_SECONDS );
		$keys  = $wpdb->get_results( $wpdb->prepare( "SELECT id, search_term, level, target_post_id FROM %i WHERE status = 'active' ORDER BY id ASC LIMIT 300", $kw ) );
		$out   = array();
		foreach ( (array) $keys as $k ) {
			$hist = $wpdb->get_results( $wpdb->prepare( "SELECT observed_date, position, source, fetch_status, url FROM %i WHERE keyword_id = %d AND observed_date >= %s ORDER BY observed_date ASC", $rh, $k->id, $since ) );
			$out[] = array( 'k' => $k, 'hist' => (array) $hist );
		}
		return $out;
	}

	/** 小さな推移の線（順位は小さいほど上なので、上下を逆にして描く）。 */
	private static function spark( array $hist ) {
		$pts = array();
		foreach ( $hist as $h ) {
			if ( null !== $h->position ) {
				$pts[] = (float) $h->position;
			}
		}
		if ( count( $pts ) < 2 ) {
			return '';
		}
		$max = max( 10, max( $pts ) );
		$w   = 120;
		$hgt = 28;
		$n   = count( $pts ) - 1;
		$d   = array();
		foreach ( $pts as $i => $p ) {
			$d[] = round( $i * $w / $n, 1 ) . ',' . round( ( $p - 1 ) / max( 1, $max - 1 ) * ( $hgt - 4 ) + 2, 1 );
		}
		return '<svg width="' . $w . '" height="' . $hgt . '" viewBox="0 0 ' . $w . ' ' . $hgt . '" aria-hidden="true"><polyline fill="none" stroke="#2271b1" stroke-width="2" points="' . esc_attr( implode( ' ', $d ) ) . '"/></svg>';
	}

	public static function rankings() {
		if ( ! current_user_can( 'aiag_manage' ) ) {
			wp_die( esc_html__( '権限がありません。', 'misago-seo-check' ) );
		}
		$nonce = wp_create_nonce( 'wp_rest' );
		$root  = esc_url_raw( rest_url( 'aiag/v1/' ) );
		?>
		<div class="wrap" id="aiag-rank">
			<h1>検索順位</h1>
			<?php NextStep::freshness_bar( true ); ?>
			<?php do_action( 'aiag_rankings_top' ); // 1.0.3：直販版が AI 検索のまとめを足す ?>
			<div class="aiag-box">
				<p id="gsc-status">読み込み中…</p>
				<div id="gsc-important"></div>
				<p><button class="button button-primary" id="gsc-import">Search Console から取り込む</button> <span id="gsc-progress"></span></p>
				<p class="description">Site Kit につないだ Search Console の数字を、1日分ずつ取り込みます（初めては過去16か月分）。自動では取り込みません。見たいときに押してください。数字は2〜3日遅れです。</p>
			</div>
			<p>期間：
				<select id="gsc-days"><option value="7">7日</option><option value="28" selected>28日</option><option value="90">90日</option></select>
				表示：<select id="gsc-filter"><option value="all">すべて</option><option value="reg">登録したキーワード</option><option value="found">見つかったキーワード（未登録）</option><option value="target">上げたいキーワード（目標・重要）</option></select>
			</p>
			<div id="gsc-totals" class="aiag-cards"></div>
			<p class="description" id="gsc-known"></p>
			<div id="gsc-chart" class="aiag-box" style="display:none"></div>
			<h2 id="gb-h">Google と Bing の比較</h2>
			<div class="aiag-box" id="gb-box"><p class="description">読み込み中…</p></div>
			<h2>検索された言葉ごと</h2>
			<div class="aiag-box aiag-mark-help"><p><strong>上げたいキーワードを選んでください。</strong>AIは、選んだキーワードを、今の順位（直近7日・28日）から順に上げる改善案を出します。圏外の言葉は、まず50位以内を目指します。</p>
			<p>「上げる」の列で：<span class="mk mk-target">目標</span> 上げたい ／ <span class="mk mk-important">重要</span> いちばん上げたい（先に取りかかります） ／ <span class="mk mk-ignore">不要</span> 関係のない言葉（表とAIから外します）</p></div>
			<details class="aiag-help"><summary>表の見方</summary><ul class="ul-disc">
				<li><b>表示</b>：この言葉で検索した人の画面に、このサイトが出た回数</li>
				<li><b>クリック</b>：そのうち、クリックされた回数</li>
				<li><b>順位</b>：検索結果で何番目に出たか（選んだ期間の平均）</li>
				<li><b>推移</b>：直近3か月の順位の動き（7日ごとの平均。上にあるほど上位）。<b>1週前・2週前・3週前・1か月前・2か月前・3か月前</b>：そのころの7日間の平均順位（1週前＝直近7日の、その前の7日…）。下の▲▼は、今週（直近7日）とくらべて、そこから上がったか下がったか</li>
				<li><b>動き</b>：最近2週間と、その前の4週間をくらべた結果。上昇／下落（3位以上の差）・急落（それまでの一番良い順位より8位以上落ちた）・横ばい・新しく出た・最近出ていない</li>
				<li><b>言葉やページの名前を押すと</b>、順位の推移の大きなグラフ（1か月・3か月・6か月・全期間）と、今・10日前・20日前・1か月前…の順位の表が開きます。次の手もそこに出ます</li>
				<li><b>出ているページ</b>：この言葉で検索結果に出ているページ。2つ以上に分かれていると「ほか N ページ」と出ます</li>
				<li><b>専用ページ</b>：タイトルにこの言葉が入っているページの数（この言葉の「専用ページ」の候補）</li>
				<li><b>判定</b>：専用ページなし＝専用ページがない／複数で競合＝評価が分かれている／専用ページあり＝専用ページがある／検索結果に出ていない＝登録したが数字がない</li>
			</ul></details>
			<div style="overflow-x:auto"><table class="widefat striped aiag-t" id="gsc-table">
				<colgroup><col style="width:12%"><col style="width:9%"><col style="width:4%"><col style="width:5%"><col style="width:5%"><col style="width:9%"><col style="width:5%"><col style="width:5%"><col style="width:5%"><col style="width:5.5%"><col style="width:5.5%"><col style="width:5.5%"><col style="width:6.5%"><col style="width:13%"><col style="width:4%"><col style="width:9.5%"></colgroup>
				<thead><tr><th>キーワード</th><th>上げる</th><th>表示</th><th>クリック</th><th>順位</th><th>推移（3か月）</th><th>1週前</th><th>2週前</th><th>3週前</th><th>1か月前</th><th>2か月前</th><th>3か月前</th><th>動き</th><th>出ているページ</th><th>専用ページ</th><th>判定</th></tr></thead>
				<tbody><tr><td colspan="16">読み込み中…</td></tr></tbody>
			</table></div>
			<details class="aiag-help" id="gsc-ignored-box" hidden><summary>不要にした言葉（<span id="gsc-ignored-n"></span>）</summary><p id="gsc-ignored"></p></details>
			<h2>ページごと</h2>
			<p class="description">どのページが検索結果に出ているか。Google が隠した言葉の分も入っています。</p>
			<div style="overflow-x:auto"><table class="widefat striped aiag-t" id="gsc-pages">
				<colgroup><col style="width:17%"><col style="width:5%"><col style="width:5%"><col style="width:5%"><col style="width:5%"><col style="width:9%"><col style="width:5%"><col style="width:5%"><col style="width:5%"><col style="width:5.5%"><col style="width:5.5%"><col style="width:5.5%"><col style="width:6.5%"><col style="width:16%"></colgroup>
				<thead><tr><th>ページ</th><th>表示</th><th>前の期間</th><th>クリック</th><th>順位</th><th>推移（3か月）</th><th>1週前</th><th>2週前</th><th>3週前</th><th>1か月前</th><th>2か月前</th><th>3か月前</th><th>動き</th><th>分かっている言葉（表示の多い順）</th></tr></thead>
				<tbody><tr><td colspan="14">読み込み中…</td></tr></tbody>
			</table></div>
			<p class="description" id="gsc-note"></p>
			<div id="gsc-modal" hidden><div class="in" role="dialog" aria-modal="true"><button type="button" class="button-link close" aria-label="閉じる">×</button><div id="gsc-detail"></div></div></div>
		</div>
		<?php $aiag_js = Admin::capture( function () use ( $nonce, $root ) { ?>
		(function(){
			var root='<?php echo esc_js( $root ); ?>', nonce='<?php echo esc_js( $nonce ); ?>';
			function api(path,method,body){if(root.indexOf('?')>=0)path=path.replace('?','&');return fetch(root+path,{method:method||'GET',credentials:'same-origin',headers:{'X-WP-Nonce':nonce,'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined}).then(function(r){return r.json();});}
			function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML.replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
			function $(id){return document.getElementById(id);}
			function loadBingCompare(){
				api('admin/bing/compare?limit=300').then(function(d){
					var box=$('gb-box'); if(!box) return;
					var st=d.status||{};
					if(!st.has_key){ box.innerHTML='<p>Bing の数字はまだありません。「設定」→「設定」タブの<a href="?page=aiag&tab=settings#aiag-bing">Bing の検索の数字</a>で APIキーを登録すると、ここに Google と Bing の順位が並びます（任意）。</p>'; return; }
					var p=function(v){return v===null||v===undefined?'<span class="description">—</span>':esc(v)+'位';};
					var lab={bing:'<span class="mv mv-up">Bing が上</span>',google:'<span class="mv mv-down">Google が上</span>',same:'ほぼ同じ',bing_only:'Bing だけ',google_only:'Google だけ',none:'<span class="description">どちらも出ていない</span>'};
					var all=d.rows||[], has=all.filter(function(r){return r.better!=='none';}), none=all.filter(function(r){return r.better==='none';});
					var cnt={both:0,bing_only:0,google_only:0}; has.forEach(function(r){ if(r.better==='bing_only'||r.better==='google_only') cnt[r.better]++; else cnt.both++; });
					var tr=function(r){return '<tr data-k="'+(r.better==='bing_only'||r.better==='google_only'?r.better:'both')+'"><td>'+esc(r.query)+(r.registered?' <span class="description">（登録）</span>':'')+'</td><td>'+p(r.google_position)+'</td><td>'+r.google_impressions+'</td><td>'+p(r.bing_position)+(r.bing_change?(' <span class="'+(r.bing_change>0?'up':'down')+'">'+(r.bing_change>0?'▲':'▼')+Math.abs(r.bing_change)+'</span>'):'')+'</td><td>'+r.bing_impressions+'</td><td>'+(lab[r.better]||'')+'</td></tr>';};
					box.innerHTML='<p class="description">Google は直近28日（Search Console）、Bing は '+esc(st.from)+'〜'+esc(st.to)+'（Bing の数字は1週間ごとに更新。Bing は登録しているサイト '+esc(st.site)+' 全体の言葉です）。順位は小さいほど上です。</p>'+(st.error?'<p style="color:#b32d2e">'+esc(st.error)+'</p>':'')
						+'<p>表示：<select id="gb-f"><option value="all">数字のある言葉（'+has.length+'）</option><option value="both">両方に出ている（'+cnt.both+'）</option><option value="bing_only">Bing だけ（'+cnt.bing_only+'）</option><option value="google_only">Google だけ（'+cnt.google_only+'）</option></select></p>'
						+'<div style="overflow-x:auto;max-height:520px;overflow-y:auto"><table class="widefat striped aiag-t" id="gb-t"><thead><tr><th>言葉</th><th>Google 順位</th><th>Google 表示</th><th>Bing 順位</th><th>Bing 表示</th><th>くらべると</th></tr></thead><tbody>'+(has.map(tr).join('')||'<tr><td colspan="6">まだ数字がありません。</td></tr>')+'</tbody></table></div>'
						+(none.length?'<details class="aiag-help"><summary>登録したけれど、まだどちらにも出ていないキーワード（'+none.length+'）</summary><p>'+none.map(function(r){return esc(r.query);}).join('、')+'</p><p class="description">記事を書いて、検索結果に出るのを待つ言葉です。</p></details>':'');
					var f=$('gb-f'); if(f) f.addEventListener('change',function(){ var v=f.value; document.querySelectorAll('#gb-t tbody tr[data-k]').forEach(function(t){ t.style.display=(v==='all'||t.getAttribute('data-k')===v)?'':'none'; }); });
				});
			}
			loadBingCompare();
			var data=null;
			function important(list){
				var box=$('gsc-important'); if(!box) return; if(!list||!list.length){box.innerHTML='';return;}
				var e=function(x){var d=document.createElement('div');d.textContent=x==null?'':String(x);return d.innerHTML;};
				var weak=list.filter(function(p){return p.impressions<10;});
				box.innerHTML='<details'+(weak.length?' open':'')+'><summary><strong>大事なページは検索に出ていますか？</strong>（直近28日の Google の表示回数）'+(weak.length?' <span style="color:#b32d2e">… '+weak.length+'ページがほとんど出ていません</span>':'')+'</summary><table class="widefat striped" style="margin-top:6px"><thead><tr><th>ページ</th><th>表示回数</th><th>クリック</th><th>平均の順位</th></tr></thead><tbody>'+list.map(function(p){return '<tr><td>'+e(p.label)+'<br><a href="'+e(p.url)+'" target="_blank" rel="noopener">'+e(p.url)+'</a></td><td'+(p.impressions<10?' style="color:#b32d2e;font-weight:600"':'')+'>'+p.impressions+'</td><td>'+p.clicks+'</td><td>'+(p.position==null?'—':p.position)+'</td></tr>';}).join('')+'</tbody></table>'+(weak.length?'<p>表示回数が 0 や少ない大事なページは、Google に「このサイトで大事なページ」と伝わっていません。ブログ記事から、そのページで上げたいキーワードの文でリンクすると、伝わりやすくなります（例：「○○市の相続相談はこちら」→ サービスのページ）。AIに「大事なページへの内部リンクを考えて」と頼んでください。'+(<?php echo Plugin::agent_active() ? 'true' : 'false'; ?>?'記事を作るときに必ず入るようにするには、「設定」の「上げたいページへのリンク」に書きます。':'')+'</p>':'')+'</details>';
			}
			function status(st){
				important(st.important);
				if(!st.available){ $('gsc-status').innerHTML='<strong>Site Kit の Search Console がつながっていません。</strong> Site Kit を入れて、Search Console をつないでください。'; $('gsc-import').disabled=true; return; }
				$('gsc-status').textContent=st.days_done?('取り込み済み：数字のある日 '+(st.days_data!=null?st.days_data:st.days_done)+'日（'+(st.first_day||'')+'〜'+(st.last_day||'')+'）'+(st.partial?'・行数の上限に達した日が'+st.partial+'日あります':'')+'。最後に取り込んだ日時：'+(st.last_import||'')+' ｜ '+(st.to_import_new?('まだ取り込んでいない日：'+st.to_import_new+'日 ｜ '):'')+'最新の'+(st.refresh||10)+'日分は、Google の数字が後から変わるので、押すたびに取り込み直します'):'まだ取り込んでいません。［Search Console から取り込む］を押してください。';
			}
			function fmtChange(c){ if(c===null||c===undefined) return '—'; if(c>0) return '<span class="up">▲ '+c+'</span>'; if(c<0) return '<span class="down">▼ '+Math.abs(c)+'</span>'; return '→'; }
			function card(label,cur,prev,lowerBetter){ var d=(cur===null||prev===null||prev===undefined)?'':(lowerBetter?(prev-cur):(cur-prev)); var cls=d===''||d===0?'':(d>0?'up':'down'); return '<div class="aiag-card">'+esc(label)+'<b>'+(cur===null?'—':esc(cur))+'</b><span class="'+cls+'">'+(d===''?'':(d>0?'▲ ':d<0?'▼ ':'')+(d===0?'前と同じ':Math.abs(Math.round(d*10)/10)))+'</span></div>'; }
			function chart(days){
				var box=$('gsc-chart'); if(!days.length){box.style.display='none';return;} box.style.display='';
				var max=Math.max.apply(null,days.map(function(d){return d.impressions;}).concat([1])), w=100/days.length;
				var bars=days.map(function(d,i){var h=Math.round(100*d.impressions/max), hc=Math.round(100*d.clicks/max); return '<g><title>'+d.d+'　表示 '+d.impressions+'・クリック '+d.clicks+(d.position!==null?'・平均 '+d.position+'位':'')+'</title><rect x="'+(i*w+w*0.1)+'%" y="'+(100-h)+'" width="'+(w*0.8)+'%" height="'+h+'" fill="#72aee6"></rect><rect x="'+(i*w+w*0.1)+'%" y="'+(100-hc)+'" width="'+(w*0.8)+'%" height="'+hc+'" fill="#2271b1"></rect></g>';}).join('');
				box.innerHTML='<strong>日ごとの表示回数</strong> <span class="description">（濃い色はクリック。棒にマウスを乗せると数字が出ます）</span><svg viewBox="0 0 100 100" preserveAspectRatio="none" style="width:100%;height:120px">'+bars.replace(/x="([\d.]+)%"/g,'x="$1"').replace(/width="([\d.]+)%"/g,'width="$1"')+'</svg><span class="description">'+esc(days[0].d)+' 〜 '+esc(days[days.length-1].d)+'（一番高い日：'+max+'回）</span>';
			}
			function pos(v){ return v===null||v===undefined?'<span class="description">—</span>':esc(v)+'位'; }
			function mv(r){ return r.move_label?'<span class="mv mv-'+r.move+'">'+esc(r.move_label)+'</span>':'<span class="description">—</span>'; }
			function spark(vals,move){
				var pts=[]; vals.forEach(function(v,i){ if(v!==null&&v!==undefined) pts.push([i,v]); });
				if(!pts.length) return '<span class="description">—</span>';
				var lo=Math.min.apply(null,pts.map(function(p){return p[1];})), hi=Math.max.apply(null,pts.map(function(p){return p[1];})), rg=(hi-lo)||1, n=vals.length-1||1;
				var col=move==='up'?'#008a20':(move==='down'||move==='drop')?'#d63638':'#2271b1';
				var xy=pts.map(function(p){ return [Math.round(3+p[0]*94/n), Math.round(4+(p[1]-lo)*20/rg)]; });
				var line=xy.length>1?'<polyline fill="none" stroke="'+col+'" stroke-width="1.5" points="'+xy.map(function(a){return a.join(',');}).join(' ')+'"/>':'';
				var dots=xy.map(function(a,k){ return '<circle cx="'+a[0]+'" cy="'+a[1]+'" r="'+(k===xy.length-1?2.6:1.6)+'" fill="'+col+'"/>'; }).join('');
				return '<svg class="spark" viewBox="0 0 100 28" preserveAspectRatio="none"><title>直近13週の順位（7日ごとの平均）：一番良い '+lo+'位・一番悪い '+hi+'位</title>'+line+dots+'</svg>';
			}
			// 詳しいグラフ
			var cur=null;
			function openDetail(kind,hash,row,days){
				cur={kind:kind,hash:hash,row:row}; $('gsc-modal').hidden=false; $('gsc-detail').innerHTML='読み込み中…';
				api('admin/gsc/history?type='+kind+'&key='+hash+'&days='+(days||90)).then(function(h){ if(h.code){ $('gsc-detail').textContent=h.message; return; } drawDetail(h); });
			}
			function drawDetail(h){
				var row=cur.row||{}, n=h.daily.length, idx={};
				h.daily.forEach(function(d,i){ idx[d.d]=i; });
				var vals=h.daily.map(function(d){return d.position;}).concat(h.line.map(function(d){return d.position;})).filter(function(v){return v!==null;});
				var maxP=vals.length?Math.max(10,Math.ceil(Math.max.apply(null,vals)/5)*5):10;
				var L=44,R=790,T=12,B=190, x=function(i){return L+(n>1?i*(R-L)/(n-1):(R-L)/2);}, y=function(v){return T+(v-1)*(B-T)/(maxP-1);};
				var g='';
				var ticks=[1]; var stp=maxP<=10?3:maxP<=30?5:maxP<=60?10:20; for(var t=stp;t<maxP;t+=stp) ticks.push(t); ticks.push(maxP);
				ticks.forEach(function(t){ g+='<line x1="'+L+'" x2="'+R+'" y1="'+y(t)+'" y2="'+y(t)+'" stroke="#e0e0e0"/><text x="'+(L-6)+'" y="'+(y(t)+4)+'" font-size="11" text-anchor="end" fill="#50575e">'+t+'位</text>'; });
				var maxI=Math.max.apply(null,h.daily.map(function(d){return d.impressions;}).concat([1])), bw=Math.max(1,(R-L)/n*0.7);
				h.daily.forEach(function(d,i){ if(d.impressions){ var bh=Math.max(1,Math.round(48*d.impressions/maxI)); g+='<rect x="'+(x(i)-bw/2)+'" y="'+(258-bh)+'" width="'+bw+'" height="'+bh+'" fill="#c5d9ed"><title>'+d.d+'　表示 '+d.impressions+'・クリック '+d.clicks+'</title></rect>'; } });
				g+='<text x="'+L+'" y="206" font-size="11" fill="#50575e">表示回数（日ごと）</text>';
				var seg=[], segs=[]; h.line.forEach(function(d){ if(d.position===null){ if(seg.length) segs.push(seg); seg=[]; } else seg.push(x(idx[d.d])+','+y(d.position)); }); if(seg.length) segs.push(seg);
				segs.forEach(function(sg){ g+=sg.length>1?'<polyline fill="none" stroke="#2271b1" stroke-width="2.2" points="'+sg.join(' ')+'"/>':''; });
				h.daily.forEach(function(d,i){ if(d.position!==null) g+='<circle cx="'+x(i)+'" cy="'+y(d.position)+'" r="'+(n>200?1.8:2.8)+'" fill="#8c8f94"><title>'+d.d+'　'+d.position+'位（表示 '+d.impressions+'）</title></circle>'; });
				h.line.forEach(function(d){ if(d.position!==null) g+='<circle cx="'+x(idx[d.d])+'" cy="'+y(d.position)+'" r="7" fill="transparent"><title>'+d.d+' までの7日間：'+d.position+'位</title></circle>'; });
				for(var k=0;k<5;k++){ var i=Math.round(k*(n-1)/4); g+='<text x="'+x(i)+'" y="274" font-size="11" text-anchor="'+(k===0?'start':k===4?'end':'middle')+'" fill="#50575e">'+h.daily[i].d.slice(5).replace('-','/')+'</text>'; }
				var rng=[[30,'1か月'],[90,'3か月'],[180,'6か月'],[480,'全期間']].map(function(o){ return '<button type="button" class="button'+(o[0]===(+h.range===480?480:h.days)?' on':'')+'" data-days="'+o[0]+'">'+o[1]+'</button>'; }).join('');
				var snap='<table class="widefat" style="margin-top:10px"><thead><tr><th></th>'+h.snapshots.map(function(s){return '<th title="'+esc(s.d)+' までの7日間">'+esc(s.label)+'</th>';}).join('')+'</tr></thead><tbody><tr><th>順位</th>'+h.snapshots.map(function(s){return '<td>'+pos(s.position)+'</td>';}).join('')+'</tr><tr><th>表示（7日間）</th>'+h.snapshots.map(function(s){return '<td>'+s.impressions+'</td>';}).join('')+'</tr></tbody></table>';
				var extra='';
				if(h.kind==='query'){ extra=(row.judge_label?'<p>判定：<span class="pill j-'+row.judge+'">'+esc(row.judge_label)+'</span>　次の手：'+esc(row.next||'')+'</p>':'')+(row.top_page?'<p>出ているページ：<a href="'+esc(row.top_page)+'" target="_blank" rel="noopener">'+esc(row.top_title||row.top_page)+'</a>'+(row.pages>1?'（ほか '+(row.pages-1)+' ページ）':'')+'</p>':'')+(h.google?'<p><a href="'+esc(h.google)+'" target="_blank" rel="noopener">この言葉で Google 検索を開く ↗</a></p>':''); }
				else if(h.url){ extra='<p><a href="'+esc(h.url)+'" target="_blank" rel="noopener">ページを開く ↗</a></p>'; }
				$('gsc-detail').innerHTML='<h2 style="margin-top:0;padding-right:30px">'+esc(h.label||'')+'</h2><p class="rng">'+rng+'</p><svg viewBox="0 0 800 280" role="img" aria-label="順位の推移">'+g+'</svg><p class="description">'+esc(h.note)+'　期間：'+esc(h.from)+'〜'+esc(h.to)+'</p>'+snap+extra;
			}
			$('gsc-detail').addEventListener('click',function(e){ var b=e.target.closest('[data-days]'); if(b&&cur) openDetail(cur.kind,cur.hash,cur.row,+b.getAttribute('data-days')); });
			$('gsc-modal').addEventListener('click',function(e){ if(e.target===this||e.target.classList.contains('close')) this.hidden=true; });
			document.addEventListener('keydown',function(e){ if(e.key==='Escape') $('gsc-modal').hidden=true; });
			document.addEventListener('click',function(e){ var a=e.target.closest('a.open'); if(!a||!data) return; e.preventDefault(); var k=a.getAttribute('data-kind'), h=a.getAttribute('data-hash'); var list=k==='page'?data.pages:data.rows; openDetail(k,h,list.filter(function(r){return r.hash===h;})[0]); });
			var AGO=['w1','w2','w3','30','60','90'];
			function agoCells(r){ return AGO.map(function(k){ var v=r.ago?r.ago[k]:null, base=r.ago?r.ago.w0:null; var t=pos(v); if(v!==null&&v!==undefined&&base!==null&&base!==undefined){ var d=Math.round((v-base)*10)/10; if(d) t+='<br><span class="'+(d>0?'up':'down')+'" title="今週とくらべて">'+(d>0?'▲':'▼')+Math.abs(d)+'</span>'; } return '<td>'+t+'</td>'; }).join(''); }
			function render(){
				if(!data) return;
				var t=data.totals,p=data.previous,f=$('gsc-filter').value;
				$('gsc-totals').innerHTML=card('表示回数',t.impressions,p.impressions)+card('クリック',t.clicks,p.clicks)+card('クリック率（%）',t.ctr,p.ctr)+card('平均順位',t.position,p.position,true)+card('検索に出たページの数',t.pages,p.pages)+card('分かっている言葉の数',t.queries,p.queries);
				$('gsc-known').textContent=t.impressions?('表示回数 '+t.impressions+' 回のうち、検索された言葉が分かっているのは '+t.known_impressions+' 回（'+t.known_share+'%）です。残りは、検索の少ない言葉を Google が個人保護のため出していない分です。'):'';
				chart(data.daily||[]);
				$('gsc-pages').querySelector('tbody').innerHTML=(data.pages||[]).map(function(g){
					var qs=(g.top_queries||[]).map(function(q){return esc(q.query)+'（'+(q.position===null?'—':q.position+'位')+'・'+q.impressions+'回）';}).join('<br>');
					if(g.queries>3) qs+='<br><span class="description">ほか '+(g.queries-3)+' 語</span>';
					return '<tr><td><a class="clip open" href="#" data-kind="page" data-hash="'+esc(g.hash)+'" title="押すと推移のグラフ">'+esc(g.title||g.page)+'</a>'+(g.type?'<span class="typ">'+(g.type==='page'?'固定ページ':g.type==='post'?'記事':esc(g.type))+'</span>':'')+' <a href="'+esc(g.page)+'" target="_blank" rel="noopener" title="ページを開く">↗</a></td><td>'+g.impressions+'</td><td>'+g.impressions_prev+'</td><td>'+g.clicks+'</td><td>'+pos(g.position)+'</td><td>'+spark(g.trend||[],g.move)+'</td>'+agoCells(g)+'<td>'+mv(g)+'</td><td>'+(qs||'<span class="description">言葉は隠れています</span>')+'</td></tr>';
				}).join('')||'<tr><td colspan="14">データがありません。</td></tr>';
				var rows=data.rows.filter(function(r){return f==='all'||(f==='reg'&&r.registered)||(f==='found'&&!r.registered)||(f==='target'&&(r.mark==='target'||r.mark==='important'));});
				var ig=data.ignored||[]; $('gsc-ignored-box').hidden=!ig.length; $('gsc-ignored-n').textContent=ig.length; $('gsc-ignored').innerHTML=ig.map(function(q){return '<span class="ig">'+esc(q)+' <button type="button" class="button-link" data-mark="none" data-term="'+esc(q)+'">戻す</button></span>';}).join('　');
				$('gsc-table').querySelector('tbody').innerHTML=rows.map(function(r){
					var page=r.top_page?('<a class="clip" href="'+esc(r.top_page)+'" target="_blank" rel="noopener" title="'+esc(r.top_title)+'">'+esc(r.top_title||'/')+'</a>'+(r.pages>1?'<span class="description">ほか '+(r.pages-1)+' ページ</span>':'')):'—';
					return '<tr class="mk-row-'+esc(r.mark)+'"><td><a class="open" href="#" data-kind="query" data-hash="'+esc(r.hash)+'" title="押すと推移のグラフ">'+esc(r.query)+'</a>'+(r.registered?'<span class="reg">登録済み</span>':'')+'</td><td>'+marks(r)+'</td><td>'+r.impressions+'</td><td>'+r.clicks+'</td><td>'+pos(r.position)+'</td><td>'+spark(r.trend||[],r.move)+'</td>'+agoCells(r)+'<td>'+mv(r)+'</td><td>'+page+'</td><td>'+r.receiving+'</td><td><span class="pill j-'+r.judge+'" title="次の手：'+esc(r.next)+'">'+esc(r.judge_label)+'</span></td></tr>';
				}).join('')||'<tr><td colspan="16">データがありません。</td></tr>';
				$('gsc-note').textContent=data.note+' 期間：'+data.period.from+'〜'+data.period.to+'（前の期間：'+data.period.prev_from+'〜'+data.period.prev_to+'）';
			}
			function marks(r){
				var b=function(m,l,t){ var on=r.mark===m; return '<button type="button" class="mk mk-'+m+(on?' on':'')+'" data-mark="'+(on?'none':m)+'" data-term="'+esc(r.query)+'" aria-pressed="'+(on?'true':'false')+'" title="'+t+'">'+l+'</button>'; };
				return '<span class="mks">'+b('target','目標','上げたい')+b('important','重要','いちばん上げたい')+b('ignore','不要','関係のない言葉（表とAIから外す）')+'</span>';
			}
			document.getElementById('aiag-rank').addEventListener('click',function(e){
				var b=e.target.closest('[data-mark]'); if(!b) return; e.preventDefault(); b.disabled=true;
				api('admin/keywords/mark','POST',{term:b.getAttribute('data-term'),mark:b.getAttribute('data-mark')}).then(function(r){ b.disabled=false; if(r.code){ alert(r.message); return; } var m=r.mark; data.rows.forEach(function(x){ if(x.query===b.getAttribute('data-term')){ x.mark=m; if(m!=='none') x.registered=true; } }); if(m==='ignore'){ data.rows=data.rows.filter(function(x){return x.query!==b.getAttribute('data-term');}); data.ignored=(data.ignored||[]).concat([b.getAttribute('data-term')]); } if(m==='none'&&(data.ignored||[]).indexOf(b.getAttribute('data-term'))>=0){ load(); return; } render(); });
			});
			var AUTOIMP=/[?&]autoimport=1/.test(location.search);
			function load(){ api('admin/gsc/table?days='+$('gsc-days').value).then(function(d){ if(d.code){ $('gsc-status').textContent=d.message; return; } data=d; status(d.status); render(); if(AUTOIMP){ AUTOIMP=false; var b=$('gsc-import'); if(b&&!b.disabled){ b.scrollIntoView({block:'center'}); b.click(); } } }); }
			$('gsc-days').addEventListener('change',load);
			$('gsc-filter').addEventListener('change',render);
			$('gsc-import').addEventListener('click',function(){
				var btn=this; btn.disabled=true; $('gsc-progress').textContent='準備中…';
				api('admin/gsc/plan').then(function(p){
					var dates=p.dates||[], i=0, done=0, ok=0, fail=0, stop=false, running=0;
					function finish(){ if(running>0) return; $('gsc-progress').textContent=stop?$('gsc-progress').textContent:('取り込みました（'+ok+'日'+(fail?'・失敗 '+fail+'日（もう一度押すと続きから取り込みます）':'')+'）'); btn.disabled=false; load(); }
					function next(){
						if(stop||i>=dates.length){ finish(); return; }
						var d=dates[i++]; running++;
						api('admin/gsc/import-day','POST',{date:d}).then(function(r){ if(r.code){ fail++; if(r.code==='aiag_sitekit_missing'){ stop=true; $('gsc-progress').textContent=r.message; } } else { ok++; } }).catch(function(){ fail++; }).then(function(){ running--; done++; if(!stop) $('gsc-progress').textContent='取り込み中… '+done+' / '+dates.length; next(); });
					}
					if(!dates.length){ finish(); return; }
					for(var k=0;k<3;k++) next();
				});
			});
			load();
		})();
		<?php } ); Admin::inline_script( $aiag_js ); ?>
		<?php
	}

	public static function improve() {
		if ( ! current_user_can( 'aiag_manage' ) ) {
			wp_die( esc_html__( '権限がありません。', 'misago-seo-check' ) );
		}
		// 0.9.34：［結果を見る］で開いたら、ホームの「次にすること」から外す（1.0.5：nonce を確かめる）
		$aiag_seen = isset( $_GET['_aiag_seen'] ) ? sanitize_text_field( wp_unslash( $_GET['_aiag_seen'] ) ) : '';
		if ( '' !== $aiag_seen && wp_verify_nonce( $aiag_seen, 'aiag_results_seen' ) && isset( $_GET['f'] ) && 'applied' === sanitize_key( wp_unslash( $_GET['f'] ) ) ) {
			NextStep::mark_results_seen();
		}
		$nonce = wp_create_nonce( 'wp_rest' );
		$root  = esc_url_raw( rest_url( 'aiag/v1/' ) );
		$agent = (bool) Improve::writer();
		?>
		<div class="wrap" id="aiag-improve">
			<h1>改善</h1>
			<?php NextStep::freshness_bar(); ?>
			<?php if ( ! $agent ) : ?>
			<div class="aiag-box">
				<p>公開している記事・固定ページについて、AIが<strong>改善案</strong>を出します。本文は書き換えません。案を見て、直すかどうかは管理者が決めます。</p>
				<ul class="aiag-rules">
					<li><strong>足すとよい見出し（H2）</strong>：どの章の後に、どんな見出しで、何を書くとよいか。今の字数と目標の字数も出します。</li>
					<li><strong>誤字・言い回し・古い情報</strong>：「どのページの、どこを、どう直すか」のアドバイスとして出します。</li>
					<li>直すときは、記事の編集画面で直してください。使わない案は［見送る］で片付けます。</li>
				</ul>
				<details><summary>AIへの頼み方（ふだんは、ホームの「今日の頼み文」を使います。改善だけを頼みたいときの文）</summary>
					<textarea id="imp-ask" rows="6" class="large-text" readonly>このサイトの公開済みの記事の改善案を出してください。記事は書き換えないでください。
1. 「はじめに」→「AIに頼む」タブで GET /improve/targets を開き、管理者が選んだ「上げたいキーワード」を上から順に1つずつ進める（重要が先）。キーワードごとに、そのキーワードで今出ているページ（page_post_id）を直す。POST /improve には keyword_id を必ず付け、reason に「キーワード・今の順位（7日・28日）・目標の順位・なぜこの直しで上がるか」を書く。
2. そのページを GET /improve/posts/{id} で読み、足りない内容を見出し（H2）で2〜3個足す案を POST /improve に送る（base_hash に、読んだときの page_hash を必ず入れる）。足す場所は sections の after に、headings にあるH2の文字を入れる。
   「薄い」「足りない」と言うだけにしない。必ず次の3つを書く：
   - target_chars：直した後の目標の字数（今の字数は chars。薄いページは3,000字前後を目安にする）
   - plan：何が足りないか、どう厚くするか
   - sections の heading と aim：H2ごとに「何を書き、読む人のどんな疑問に答えるか」
   本文（body）は書かない。
3. 誤字・分かりにくい文・古いかもしれない情報は、advice に where（どこ）・problem（何が問題か）・suggestion（どう直すか）を書く。
4. 会社のサービス・料金・実績は、サイトに書いてあることだけを使う。分からないことは advice で質問する。</textarea>
					<p><button type="button" class="button" id="imp-copy">コピー</button></p>
				</details>
			</div>
			<div class="notice notice-info inline"><p>案を記事に反映する［反映する］［直して］は、直販版（MISAGO Pro）の機能です。詳しくは<a href="<?php echo esc_url( admin_url( 'admin.php?page=aiag&tab=addon' ) ); ?>">「設定」→「アドオン」タブ</a>をご覧ください。前に反映したものの［元に戻す］は、このまま使えます。</p></div>
			<?php else : ?>
			<div class="aiag-box">
				<p>公開している記事・固定ページを、AIが<strong>見出し（H2）を2〜3個足す</strong>形で手直しします。今ある文章は消しません。</p>
				<ul class="aiag-rules">
					<li><strong>AIが作った記事</strong>：AIがH2を足すと、すぐ記事に反映します（下の設定で止められます）。</li>
					<li><strong>人が作った記事・固定ページ</strong>：必ずここで確かめてから［反映する］を押します。押すまで記事は変わりません。</li>
					<li><strong>誤字・言い回し・古い情報</strong>：「どのページの、どこを、どう直すか」のアドバイスとして出します。［直して］を押したものだけ直します。</li>
					<li>反映した前の本文は残しているので、いつでも［元に戻す］ができます。反映した日から<strong>14日後</strong>に、検索の順位と表示回数を前と比べます（表示回数が少ないページは、28日・56日に延ばして比べます）。</li>
				</ul>
				<details><summary>AIへの頼み方（ふだんは、ホームの「今日の頼み文」を使います。改善だけを頼みたいときの文）</summary>
					<textarea id="imp-ask" rows="6" class="large-text" readonly>このサイトの公開済みの記事を改善してください。
1. 「はじめに」→「AIに頼む」タブで GET /improve/targets を開き、管理者が選んだ「上げたいキーワード」を上から順に1つずつ進める（重要が先）。キーワードごとに、そのキーワードで今出ているページ（page_post_id）を直す。POST /improve には keyword_id を必ず付け、reason に「キーワード・今の順位（7日・28日）・目標の順位・なぜこの直しで上がるか」を書く。
2. そのページを GET /improve/posts/{id} で読み、足りない内容をH2で2〜3個足す案を POST /improve に送る（base_hash に、読んだときの page_hash を必ず入れる）。今ある文章は消さない。足す場所は sections の after に、headings にあるH2の文字を入れる（申し込み・お問い合わせの囲みより前になるように）。layout が html のページは、HTMLの中のその章の終わりに足される。
   「薄い」「足りない」と言うだけにしない。必ず次の3つを書く：
   - target_chars：直した後の目標の字数（今の字数は chars。薄いページは3,000字前後を目安にする）
   - plan：何が足りないか、どう厚くするか（例：「機能の一覧だけで、導入するとどう楽になるか・事務所ごとの違い・申し込みの流れがない。この3つをH2で足して1,209字を約3,000字にする」）
   - sections の aim：H2ごとに「何を書き、読む人のどんな疑問に答えるか」
   足すH2の body の合計で、目標の字数の9割に届くように書く。
3. 誤字・分かりにくい文・古いかもしれない情報は、advice に「どこを・どう直すか」を書く（本文からそのまま写した find と、直した replace を付ける）。
   何か所もまとめて直すとき（見出しをH2・H3にするなど）は replacements に [{find, replace}, …]（40か所まで）。
   Rank Math のSEOタイトル・説明文は meta に {title（70字まで）, description（200字まで）}。
   ［AIに直してもらう］を押されたもの（GET /improve?status=fix_requested）は、POST /improve/{id}/fix に同じ形で送ると、そのまま反映される。
4. 会社のサービス・料金・実績は、サイトに書いてあることだけを使う。分からないことは書かずに advice で質問する。</textarea>
					<p><button type="button" class="button" id="imp-copy">コピー</button></p>
				</details>
				<label><input type="checkbox" id="imp-auto"> AIが作った記事は、H2の追加をすぐ反映する</label> <span id="imp-auto-msg" class="description"></span>
			</div>
			<?php endif; ?>
			<div id="imp-targets" class="aiag-box"><p>読み込み中…</p></div>
			<div id="imp-cands" class="aiag-box" hidden></div>
			<p class="aiag-tabs2">
				<a href="#" data-f="wait" class="current">確認待ち <span id="c-wait"></span></a> ｜
				<a href="#" data-f="ai">AIに直してもらう待ち <span id="c-ai"></span></a> ｜
				<a href="#" data-f="applied">反映済み（順位の確認） <span id="c-applied"></span></a> ｜
				<a href="#" data-f="done">見送り・元に戻した <span id="c-done"></span></a>
			</p>
			<div id="imp-msg"></div>
			<div id="imp-list"><p>読み込み中…</p></div>
		</div>
		<?php $aiag_js = Admin::capture( function () use ( $agent, $nonce, $root ) { ?>
		(function(){
			var root='<?php echo esc_js( $root ); ?>', nonce='<?php echo esc_js( $nonce ); ?>', AGENT=<?php echo $agent ? 'true' : 'false'; ?>, INSTALLED=<?php echo Plugin::agent_active() ? 'true' : 'false'; ?>;
			var UP_TRY=<?php echo wp_json_encode( Onboarding::links()['agent_page'] ); ?>, UP_ADDON=<?php echo wp_json_encode( admin_url( 'admin.php?page=aiag&tab=addon' ) ); ?>;
			function upsell(kind){
				var what=kind==='h2'?'この案（足す見出しと中身）を、AIが本文に書き足して反映します':'このアドバイスどおりに、AIが本文を直して反映します';
				if(INSTALLED) return '<div class="imp-up" hidden><p><strong>ライセンスが有効ではありません。</strong>'+what+'。この機能は、MISAGO Pro のライセンスが有効な間だけ使えます。</p><p><a class="button button-primary" href="'+UP_ADDON+'">ライセンスの画面へ（更新の手続き）</a></p><p class="description">今のまま直すときは、［編集画面で見る］からご自身で直してください。</p></div>';
				return '<div class="imp-up" hidden><p style="font-size:14px"><strong>この改善を、AIがそのまま実行します。</strong></p><ul style="list-style:disc;padding-left:2em;margin:6px 0"><li>'+what+'。キーワードに合わせて見出し（H2）と中身を書き足し、記事に厚みを出します（押すまで記事は変わりません）。</li><li>直す前の本文を残すので、［元に戻す］でいつでも戻せます。直さない案は［見送る］で、何も変えません。</li><li>上げたいキーワードの新しい記事も、毎週の順位を見ながら、AIが1日1本ずつ下書きで用意します。新しいページ・LP・ECショップ・アフィリエイトのページも、頼めば作れます。</li></ul><p style="background:#fff;border-radius:6px;padding:8px 12px;margin:8px 0"><strong>お名前・サイトのURL・メールアドレスだけで、今すぐ始められます。</strong>それ以外の個人情報はいただきません（情報の流出を防ぐため、最低限だけにしています）。<br><strong>最初の3か月は無料です。</strong>3か月で順位とアクセスがどう変わったかを確かめてから、続けるかを決められます。続けるときだけ、お支払いの登録をしていただきます。</p><p><a class="button button-primary" href="'+esc(UP_TRY)+'" target="_blank" rel="noopener">3か月無料で、この改善を始める（MISAGO Pro）</a> <a class="button" href="'+UP_ADDON+'">できることを見る</a></p><p class="description">今のまま直すときは、［編集画面で見る］からご自身で直してください。</p></div>';
			}
			function api(path,method,body){if(root.indexOf('?')>=0)path=path.replace('?','&');return fetch(root+path,{method:method||'GET',credentials:'same-origin',headers:{'X-WP-Nonce':nonce,'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined}).then(function(r){return r.json();});}
			function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML.replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
			var items=[], filter=(location.search.match(/[?&]f=(wait|ai|applied|done)\b/)||[])[1]||'wait', $=function(id){return document.getElementById(id);};
			var GROUP={proposed:'wait',fix_requested:'ai',applied:'applied',skipped:'done',reverted:'done'};
			function msg(t,err){$('imp-msg').innerHTML=t?'<div class="notice '+(err?'notice-error':'notice-success')+' inline"><p>'+esc(t)+'</p></div>':'';}
			function stat(s){if(!s)return '数字なし';return '表示 '+s.impr_day+'回/日・順位 '+(s.position==null?'—':s.position+'位');}
			function card(it,inGroup){
				var p=it.payload||{}, h='';
				h+='<div class="imp-card '+(it.kind==='advice'?'advice ':'')+(it.status==='applied'?'applied':'')+'">';
				if(!inGroup)h+='<h3><a href="'+esc(it.url)+'" target="_blank" rel="noopener">'+esc(it.post_title||'(タイトルなし)')+'</a></h3>';
				h+='<span class="imp-badge '+(it.ai_post?'ai':'human')+'">'+(it.ai_post?'AIが作った記事':(it.post_type==='page'?'固定ページ（人が作成）':'人が作った記事'))+'</span>';
				h+='<span class="imp-badge">'+esc(it.kind_label)+'</span>';
				if(it.auto)h+='<span class="imp-badge ai">自動で反映</span>';
				h+=' <span class="description">'+esc(it.created)+' の案</span>';
				var tg=p.target;
				if(tg){var now=tg.position_7d!==null&&tg.position_7d!==undefined?tg.position_7d+'位（7日）':(tg.position_28d!==null&&tg.position_28d!==undefined?tg.position_28d+'位（28日）':'圏外');
					h+='<p class="imp-target"><span class="imp-kw">'+esc(tg.term)+'</span>'+(tg.mark==='important'?'<span class="imp-badge imp-imp">重要</span>':'')+' 今 <b>'+esc(now)+'</b>'+(tg.position_28d!==null&&tg.position_28d!==undefined&&tg.position_7d!==null&&tg.position_7d!==undefined?'<span class="description">（28日 '+esc(tg.position_28d)+'位）</span>':'')+' → 目標 <b>'+esc(tg.goal_label)+'</b>'+(tg.at?' <span class="description">'+esc(tg.at)+' 時点</span>':'')+'</p>';}
				else h+='<p class="description imp-target-none">（上げたいキーワードを選ぶ前に出た案です。どのキーワードのための案かは分かりません）</p>';
				if(it.reason)h+='<p><strong>理由：</strong>'+esc(it.reason)+'</p>';
				if(it.kind==='h2'){
					if(p.plan){var pl=p.plan,fmt=function(n){return Number(n).toLocaleString('ja-JP');};
						h+='<div class="imp-plan"><p><strong>どう厚くするか：</strong>'+esc(pl.summary)+'</p>';
						h+=(pl.added_chars===null||pl.added_chars===undefined)?'<p class="imp-chars">今 <b>'+fmt(pl.current_chars)+'字</b> → 目標 <b>'+fmt(pl.target_chars)+'字</b></p>':'<p class="imp-chars">今 <b>'+fmt(pl.current_chars)+'字</b> → この案で約 <b>'+fmt(pl.current_chars+pl.added_chars)+'字</b>（+'+fmt(pl.added_chars)+'字）／目標 <b>'+fmt(pl.target_chars)+'字</b></p>';
						h+='<ol>'+(p.sections||[]).map(function(s){return '<li><strong>'+esc(s.heading)+'</strong>'+(s.aim?'：'+esc(s.aim):'')+'</li>';}).join('')+'</ol></div>';}
					(p.sections||[]).forEach(function(s){
						h+='<div class="imp-sec"><div class="where">'+(s.after?'「'+esc(s.after)+'」の章の後に足す':'「よくある質問」「まとめ」の前（なければ最後）に足す')+'</div>'+(s.needs_ok?'<p class="imp-warn">⚠ この見出しには、上げたいキーワードの言葉が入っていません。自然な見出しなら、このままで構いません。</p>':'')+'<h2>'+esc(s.heading)+'</h2>'+(s.body!==undefined?s.body:'<p class="description">書く内容：'+esc(s.aim||'')+'</p>')+'</div>';
					});
				}else{
					if((p.sections||[]).length){h+='<p><strong>AIが直した中身（H2を足す）：</strong></p>';(p.sections||[]).forEach(function(s){h+='<div class="imp-sec"><div class="where">'+(s.after?'「'+esc(s.after)+'」の章の後に足す':'「よくある質問」「まとめ」の前（なければ最後）に足す')+'</div>'+(s.needs_ok?'<p class="imp-warn">⚠ この見出しには、上げたいキーワードの言葉が入っていません。自然な見出しなら、このままで構いません。</p>':'')+'<h2>'+esc(s.heading)+'</h2>'+(s.body||'')+'</div>';});}
					h+='<p><strong>どこ：</strong>'+esc(p.where)+'</p>';
					if(p.problem)h+='<p><strong>気になる点：</strong>'+esc(p.problem)+'</p>';
					h+='<p><strong>直し方：</strong>'+esc(p.suggestion)+'</p>';
					if(p.find&&!(p.replacements||[]).length)h+='<p>前：<span class="imp-del">'+esc(p.find)+'</span><br>後：<span class="imp-ins">'+esc(p.replace)+'</span></p>';
					if((p.replacements||[]).length){var rs=p.replacements;
						h+='<details'+(rs.length<=3?' open':'')+'><summary>置き換え '+rs.length+'か所</summary>'+rs.map(function(r,i){return '<p>'+(i+1)+'. 前：<span class="imp-del">'+esc(r.find)+'</span><br>後：<span class="imp-ins">'+esc(r.replace)+'</span></p>';}).join('')+'</details>';}
					if(p.meta){var ML={title:'SEOタイトル',description:'説明文'},mb=p.meta_before||{},MK={title:'rank_math_title',description:'rank_math_description'};
						Object.keys(p.meta).forEach(function(f){h+='<p>'+ML[f]+'：'+(it.status==='applied'?'前「<span class="imp-del">'+esc((function(x){if(x&&typeof x==='object')return x.exists?(x.value||'（空）'):'（なし）';return x||'（空）';})(mb[MK[f]]))+'</span>」→ ':'')+'<span class="imp-ins">'+esc(p.meta[f])+'</span>（'+String(p.meta[f]).length+'字）</p>';});}
				}
				if(it.status==='applied'){
					h+='<div class="imp-res">反映：'+esc(it.applied)+'（順位の確認：'+esc(it.check_on)+' 以降）<br>反映前の'+((it.result&&it.result.base&&it.result.base.days)||(it.base&&it.base.days)||14)+'日：'+esc(stat((it.result&&it.result.base)||it.base));
					if(it.result&&it.verdict==='measuring'){h+='<br><span class="description">計測中：'+esc(it.result.note||'')+'（'+esc(it.result.next_days)+'日たったら、もう一度比べます）</span>';}
					else if(it.result){h+='<br>反映後の'+(it.result.days||14)+'日：'+esc(stat(it.result.after))+' → <span class="'+esc(it.verdict)+'">'+esc(it.verdict_label)+'</span>'+(it.result.note?'<span class="description">（'+esc(it.result.note)+'）</span>':'')+(it.result.reference?'<span class="description">（参考：前の版の記録を、期間の長さをならして比べました）</span>':'');}
					else h+='<br>反映後の数字は、14日たって Search Console の数字が届いてから出ます。';
					h+='</div>';
				}
				if(it.status==='reverted')h+='<p class="description">元に戻しました。</p>';
				if(it.status==='skipped')h+='<p class="description">見送りました。</p>';
				if(it.legacy)h+='<p class="imp-warn">更新前の案です。反映するときに、今の中身をもう一度確かめてもらいます。</p>';
				if(p.protect_review)h+='<p class="imp-warn">このページは「守る」ページです。10位以下に下がったので「検討」として出た、小さな直しです。</p>';
				if(p.ai_fixed&&it.status==='proposed')h+='<p class="imp-warn">AIが直した中身です。確かめてから［反映する］を押してください。押すまで記事は変わりません。</p>';
				if(it.status==='fix_requested')h+='<p class="description">AIに直してもらうのを待っています。'+(AUTO_ON?'AIが直すと、そのまま記事に反映されます。':'AIが直したら、ここに戻ってきます。中身を確かめてから反映します。')+'</p>';
				h+='<div class="imp-btns">';
				var needOk=(p.sections||[]).some(function(s){return s.needs_ok;});
				if(AGENT&&it.status==='proposed'&&it.kind==='h2')h+='<button class="button button-primary" data-a="apply" data-id="'+it.id+'" data-ver="'+esc(it.ver||'')+'"'+(needOk?' data-ok="1">この見出しで OK・反映する':'>反映する')+'</button>';
				if(AGENT&&it.status==='proposed'&&it.kind==='advice'){h+=(p.find||(p.replacements||[]).length||p.meta||(p.sections||[]).length)?'<button class="button button-primary" data-a="fix" data-id="'+it.id+'" data-ver="'+esc(it.ver||'')+'"'+(needOk?' data-ok="1">この見出しで OK・反映する':'>'+(p.ai_fixed?'反映する':'直して'))+'</button>':'<button class="button button-primary" data-a="request_fix" data-id="'+it.id+'" data-ver="'+esc(it.ver||'')+'">AIに直してもらう</button>';}
				if(!AGENT&&it.status==='proposed'&&(it.kind==='h2'||it.kind==='advice'))h+='<button type="button" class="button-link" data-up="1" aria-expanded="false">有料版（MISAGO Pro）でできること</button>';
				if(it.status==='proposed'||it.status==='fix_requested')h+='<button class="button" data-a="skip" data-id="'+it.id+'" data-ver="'+esc(it.ver||'')+'">見送る</button>';
				if(it.can_revert)h+='<button class="button" data-a="revert" data-id="'+it.id+'" data-ver="'+esc(it.ver||'')+'">元に戻す</button>';
				if(it.edit_url)h+='<a class="button-link" href="'+esc(it.edit_url)+'" target="_blank" rel="noopener">編集画面で見る</a>';
				h+='</div>';
				if(!AGENT&&it.status==='proposed'&&(it.kind==='h2'||it.kind==='advice'))h+=upsell(it.kind);
				h+='</div>';
				return h;
			}
			// 0.9.33：同じページの案は1つの枠にまとめる（同じ題名の案が何枚も並ばないように）
			function grouped(list){
				var order=[], by={};
				list.forEach(function(it){var k=String(it.post_id||('x'+it.id));if(!by[k]){by[k]=[];order.push(k);}by[k].push(it);});
				return order.map(function(k){
					var g=by[k];
					if(g.length===1)return card(g[0]);
					var first=g[0];
					return '<div class="imp-group" style="border:2px solid #c3c4c7;border-radius:6px;padding:8px 12px;margin:0 0 16px;background:#fff">'+
						'<h3 style="margin:4px 0"><a href="'+esc(first.url)+'" target="_blank" rel="noopener">'+esc(first.post_title||'(タイトルなし)')+'</a></h3>'+
						'<p class="description" style="margin:0 0 8px">このページへの案が <strong>'+g.length+'件</strong> あります（直す場所がそれぞれ違います）。上から1件ずつ確かめてください。</p>'+
						g.map(function(it,i){return '<div class="imp-sub"><p style="margin:10px 0 0;font-weight:bold">'+(i+1)+' / '+g.length+'</p>'+card(it,true)+'</div>';}).join('')+'</div>';
				}).join('');
			}
			function render(){
				var c={wait:0,ai:0,applied:0,done:0};
				items.forEach(function(it){c[GROUP[it.status]||'done']++;});
				Object.keys(c).forEach(function(k){$('c-'+k).textContent='('+c[k]+')';});
				var list=items.filter(function(it){return (GROUP[it.status]||'done')===filter;});
				$('imp-list').innerHTML=list.length?grouped(list):'<p>ここに出すものはありません。'+(filter==='wait'?'AIに「公開済みの記事を改善して」と頼むと、案がここに届きます。':'')+'</p>';
			}
			var RANK=<?php echo wp_json_encode( admin_url( 'admin.php?page=aiag&tab=rankings' ) ); ?>;
			function targets(t){
				var box=$('imp-targets');
				if(!t.length){ box.innerHTML='<p><strong>まず、上げたいキーワードを選んでください。</strong> 「<a href="'+RANK+'">検索順位</a>」の表で、上げたい言葉に［目標］（いちばん上げたいものは［重要］、関係のない言葉は［不要］）を押します。AIは、選んだキーワードを今の順位から順に上げる案を出します（圏外の言葉は、まず50位以内を目指します）。</p>'; return; }
				var pos=function(v){return v===null||v===undefined?'<span class="description">圏外</span>':esc(v)+'位';};
				box.innerHTML='<h2 style="margin-top:0">上げたいキーワード（上から順に取りかかります）</h2><table class="widefat striped"><thead><tr><th>順</th><th>キーワード</th><th>今（7日）</th><th>28日</th><th>目標</th><th>今出ているページ</th><th>案</th></tr></thead><tbody>'+t.map(function(x){
					var pr=x.proposals||{}, n=(pr.proposed||0)+(pr.fix_requested||0), a=pr.applied||0;
					return '<tr><td>'+x.order+'</td><td><b>'+esc(x.term)+'</b>'+(x.mark==='important'?' <span class="imp-badge imp-imp">重要</span>':'')+'</td><td>'+pos(x.position_7d)+'</td><td>'+pos(x.position_28d)+'</td><td>'+esc(x.goal_label)+'</td><td>'+(x.page_url?'<a href="'+esc(x.page_url)+'" target="_blank" rel="noopener">'+esc(x.page_title||x.page_url)+'</a>':'<span class="description">まだ無い（新しい記事が要る）</span>')+'</td><td>'+(n?'確認待ち '+n:'')+(a?(n?'・':'')+'反映済み '+a:'')+(!n&&!a?'<span class="description">まだ</span>':'')+'</td></tr>';
				}).join('')+'</tbody></table><p class="description">キーワードを足す・外すときは「<a href="'+RANK+'">検索順位</a>」の表で。順位は Search Console の平均掲載順位です。</p>';
			}
			var AUTO_ON=false;
			function cands(c){var box=$('imp-cands');if(!c||!c.length){box.hidden=true;return;}box.hidden=false;
				box.innerHTML='<h2 style="margin-top:0">数字から見た、直す候補</h2><p class="description">Search Console の数字だけで、プラグインが見つけた候補です。AI に改善を頼むと、ここから先に取りかかります（直すかどうかは、案を見てから決められます）。</p><table class="widefat striped"><thead><tr><th>ページ</th><th>理由</th><th>今は</th></tr></thead><tbody>'+c.map(function(x){return '<tr><td><a href="'+esc(x.url)+'" target="_blank" rel="noopener">'+esc(x.title||x.url)+'</a></td><td>'+x.reasons.map(esc).join('<br>')+'</td><td>'+(x.skip?'<span class="description">直さない：'+esc(x.skip)+'</span>':'直せる')+'</td></tr>';}).join('')+'</tbody></table>';}
			function load(){api('admin/improve').then(function(r){AUTO_ON=r.auto==='on';items=r.items||[];targets(r.targets||[]);cands(r.candidates);if($('imp-auto'))$('imp-auto').checked=r.auto==='on';render();});}
			document.querySelectorAll('#aiag-improve .aiag-tabs2 a').forEach(function(x){x.classList.toggle('current',x.getAttribute('data-f')===filter);});
			document.querySelectorAll('#aiag-improve .aiag-tabs2 a').forEach(function(a){a.addEventListener('click',function(e){e.preventDefault();filter=a.getAttribute('data-f');if(filter==='applied')api('admin/improve/results-seen','POST',{});document.querySelectorAll('#aiag-improve .aiag-tabs2 a').forEach(function(x){x.classList.toggle('current',x===a);});render();});});
			$('imp-copy').addEventListener('click',function(){var me=this;window.aiagCopy($('imp-ask').value,true).then(function(ok){if(ok)me.textContent='コピーしました';});});
			if($('imp-auto'))$('imp-auto').addEventListener('change',function(){api('admin/improve/settings','POST',{auto:this.checked?'on':'off'}).then(function(r){$('imp-auto-msg').textContent=r.code?r.message:'保存しました';});});
			var CONFIRM={apply:'この案を記事に反映します。よろしいですか？（あとで元に戻せます）',fix:'この直しを記事に反映します。よろしいですか？（あとで元に戻せます）',revert:'反映する前の本文に戻します。よろしいですか？'};
			$('imp-list').addEventListener('click',function(e){
				var u=e.target.closest('button[data-up]');
				if(u){var box=u.closest('.imp-btns').parentNode.querySelector('.imp-up');if(box){box.hidden=!box.hidden;u.setAttribute('aria-expanded',box.hidden?'false':'true');}return;}
				var b=e.target.closest('button[data-a]'); if(!b)return;
				var a=b.getAttribute('data-a'), id=b.getAttribute('data-id');
				var go=function(){
				var send=function(force,seen){b.disabled=true;api('admin/improve/'+id,'POST',{action:a,force:force?1:0,seen:seen||'',heading_ok:b.getAttribute('data-ok')?1:0,ver:b.getAttribute('data-ver')||''}).then(function(r){
					b.disabled=false;
					if(r.code==='aiag_changed'&&(a!=='revert'||!force)){aiagConfirm(r.message+'\n'+(r.data&&r.data.hint||'')+(force?'\n（確かめている間に、また変わりました）':'')).then(function(ok){if(ok)send(true,r.data&&r.data.page_hash);});return;}
					if(r.code==='aiag_stale'){msg(r.message+'画面を読み直しました。もう一度確かめてください。',true);load();return;}
					if(r.code){msg(r.message+(r.data&&r.data.hint?'（'+r.data.hint+'）':''),true);return;}
					msg({apply:'反映しました。',fix:'直しました。',revert:'元に戻しました。',skip:'見送りました。',request_fix:'AIに直してもらう待ちにしました。'}[a]);load();
				});};
				send(false);
				};
				if(CONFIRM[a]) aiagConfirm(CONFIRM[a]).then(function(ok){if(ok)go();}); else go();
			});
			load();
		})();
		<?php } ); Admin::inline_script( $aiag_js ); ?>
		<?php
	}
}
