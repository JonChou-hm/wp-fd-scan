<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 「調べる・なおす」→「アクセス解析」タブ：サイトに来た人数・経路・よく見られたページ（Google アナリティクス、Site Kit 経由）。
 */
final class AccessPage {

	public static function page() {
		if ( ! current_user_can( 'aiag_manage' ) ) {
			wp_die( esc_html__( '権限がありません。', 'misago-seo-check' ) );
		}
		$nonce = wp_create_nonce( 'wp_rest' );
		$root  = esc_url_raw( rest_url( 'aiag/v1/' ) );
		?>
		<div class="wrap" id="aiag-acc">
			<h1>アクセス解析</h1>
			<p>期間：
				<select id="ga-days"><option value="7">7日</option><option value="28" selected>28日</option><option value="90">90日</option></select>
				<button type="button" class="button" id="ga-refresh">読み直す</button>
				<span id="ga-msg" class="description"></span>
			</p>
			<p class="aiag-ga-share"><label><input type="checkbox" id="ga-share"<?php checked( Ga::share_on() ); ?>> <strong>AI にアクセス解析の数字を渡す</strong></label> <span class="description">ページごとの訪問の数（28日）だけを渡します。来た人の個人の情報は渡しません。この画面を開いたときの数字が、AI に渡ります。外すと、とっておいた数字も消えます。</span> <span id="ga-share-msg" class="description"></span></p>
			<div id="ga-error" class="notice notice-warning inline" style="display:none"><p></p></div>
			<div id="ga-cards" class="cards"></div>
			<div id="ga-chart" class="box" style="display:none"></div>
			<div class="two">
				<div>
					<h2>どこから来たか</h2>
					<table class="widefat striped" id="ga-channels"><thead><tr><th>来た経路</th><th>訪問</th><th style="width:30%">割合</th><th>ユーザー</th><th>前の期間</th></tr></thead><tbody></tbody></table>
				</div>
				<div>
					<h2>使っている端末</h2>
					<table class="widefat striped" id="ga-devices"><thead><tr><th>端末</th><th>ユーザー</th><th style="width:45%">割合</th></tr></thead><tbody></tbody></table>
					<h2>参照元（上位20）</h2>
					<p class="description" id="ga-ai"></p>
					<table class="widefat striped" id="ga-sources"><thead><tr><th>参照元</th><th>種類</th><th>訪問</th><th>ユーザー</th></tr></thead><tbody></tbody></table>
				</div>
			</div>
			<h2>よく見られたページ</h2>
			<table class="widefat striped" id="ga-pages"><thead><tr><th>ページ</th><th>表示</th><th>ユーザー</th><th>前の期間</th><th>変化</th></tr></thead><tbody></tbody></table>
			<h2>入口のページ（最初に開かれたページ）</h2>
			<p class="description">検索から入ってきた訪問が多い順です。「検索」の数が増えれば、SEOの効果が出ています。</p>
			<table class="widefat striped" id="ga-landing"><thead><tr><th>ページ</th><th>入った訪問</th><th>検索</th><th>直接</th><th>ほかのサイト</th><th>SNS</th><th>その他</th></tr></thead><tbody></tbody></table>
			<details class="box" style="margin-top:12px"><summary><b>言葉の意味</b></summary><ul class="ul-disc">
				<li><b>ユーザー</b>：来た人の数。同じ人が何度来ても1人と数えます</li>
				<li><b>訪問</b>：来た回数。1人が2回来れば2回です</li>
				<li><b>見られたページ数</b>：開かれたページの合計</li>
				<li><b>しっかり見られた訪問</b>：10秒以上いた・2ページ以上見た・申し込みなどをした訪問の割合</li>
				<li><b>直接</b>：URLを入力した・ブックマーク・メールやLINEのリンクなど、どこから来たか分からないもの</li>
			</ul></details>
			<p class="description" id="ga-note"></p>
		</div>
		<?php $aiag_js = Admin::capture( function () use ( $nonce, $root ) { ?>
		(function(){
			var root='<?php echo esc_js( $root ); ?>', nonce='<?php echo esc_js( $nonce ); ?>';
			function api(path){ if(root.indexOf('?')>=0) path=path.replace('?','&'); return fetch(root+path,{credentials:'same-origin',headers:{'X-WP-Nonce':nonce}}).then(function(r){return r.json();}); }
			function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML.replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
			function $(id){return document.getElementById(id);}
			$('ga-share').addEventListener('change',function(){var on=this.checked;fetch(root+'admin/ga/share',{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':nonce,'Content-Type':'application/json'},body:JSON.stringify({on:on})}).then(function(r){return r.json();}).then(function(r){$('ga-share-msg').textContent=r.code?r.message:(on?'渡します（28日を選んで開いたときの数字）。':'渡さないようにしました。');});});
			function diff(cur,prev,unit){ if(prev===null||prev===undefined||cur===null) return ''; var d=Math.round((cur-prev)*10)/10; if(!d) return '<span class="sub">前と同じ</span>'; return '<span class="'+(d>0?'up':'down')+'">'+(d>0?'▲ ':'▼ ')+Math.abs(d)+(unit||'')+'</span>'; }
			function dur(s){ if(s===null||s===undefined) return '—'; var m=Math.floor(s/60); return (m?m+'分':'')+(s%60)+'秒'; }
			function card(label,cur,prev,fmt,unit){ return '<div class="card">'+esc(label)+'<b>'+(fmt?fmt(cur):(cur===null?'—':esc(cur)))+'</b>'+diff(cur,prev,unit)+'</div>'; }
			function bar(p){ return p===null?'—':'<span class="bar" style="width:'+Math.max(2,Math.round(p*1.6))+'px"></span>'+p+'%'; }
			var MED={organic:'検索',referral:'リンク','(none)':'直接',cpc:'広告',email:'メール',social:'SNS','(not set)':'不明'};
			function chart(days){
				var box=$('ga-chart'); if(!days.length){box.style.display='none';return;} box.style.display='';
				var max=Math.max.apply(null,days.map(function(d){return d.views;}).concat([1])), w=100/days.length;
				var g=days.map(function(d,i){ var hv=Math.round(100*d.views/max), hu=Math.round(100*d.users/max); return '<g><title>'+d.d+'　ユーザー '+d.users+'・訪問 '+d.sessions+'・表示 '+d.views+'</title><rect x="'+(i*w+w*0.1)+'" y="'+(100-hv)+'" width="'+(w*0.8)+'" height="'+hv+'" fill="#c5d9ed"></rect><rect x="'+(i*w+w*0.25)+'" y="'+(100-hu)+'" width="'+(w*0.5)+'" height="'+hu+'" fill="#2271b1"></rect></g>'; }).join('');
				box.innerHTML='<strong>日ごとのアクセス</strong> <span class="sub">（薄い色＝見られたページ数、濃い色＝ユーザー。棒にマウスを乗せると数字が出ます）</span><svg viewBox="0 0 100 100" preserveAspectRatio="none" style="display:block;width:100%;height:140px">'+g+'</svg><span class="sub">'+esc(days[0].d)+' 〜 '+esc(days[days.length-1].d)+'（一番多い日：'+max+'ページ）</span>';
			}
			function render(d){
				var t=d.totals,p=d.previous||{};
				$('ga-cards').innerHTML=card('ユーザー',t.users,p.users)+card('新しいユーザー',t.new_users,p.new_users)+card('訪問',t.sessions,p.sessions)+card('見られたページ数',t.views,p.views)+card('しっかり見られた訪問（%）',t.engaged,p.engaged,null,'ポイント')+card('1回の訪問の平均',t.avg_duration,p.avg_duration,dur,'秒');
				chart(d.daily||[]);
				$('ga-channels').querySelector('tbody').innerHTML=(d.channels||[]).map(function(c){ return '<tr><td'+(c.key==='Organic Search'?' class="hl"':'')+'>'+esc(c.label)+'</td><td>'+c.sessions+'</td><td>'+bar(c.share)+'</td><td>'+c.users+'</td><td>'+(c.sessions_prev===null?'—':c.sessions_prev)+' '+diff(c.sessions,c.sessions_prev)+'</td></tr>'; }).join('')||'<tr><td colspan="5">データがありません。</td></tr>';
				$('ga-devices').querySelector('tbody').innerHTML=(d.devices||[]).map(function(x){ return '<tr><td>'+esc(x.label)+'</td><td>'+x.users+'</td><td>'+bar(x.share)+'</td></tr>'; }).join('')||'<tr><td colspan="3">データがありません。</td></tr>';
				$('ga-sources').querySelector('tbody').innerHTML=(d.sources||[]).map(function(x){ return '<tr><td>'+(x.ai?'<b>'+esc(x.label)+'</b>':esc(x.label))+(x.label!==x.source&&x.source!=='(direct)'?'<span class="sub"> '+esc(x.source)+'</span>':'')+'</td><td>'+esc(MED[x.medium]||x.medium)+'</td><td>'+x.sessions+'</td><td>'+x.users+'</td></tr>'; }).join('')||'<tr><td colspan="4">データがありません。</td></tr>';
				$('ga-ai').textContent='ChatGPT などのAIから来た訪問：'+(d.ai_sessions||0)+'回（AIの回答でこのサイトが紹介され、リンクが押された数）';
				var titles={}; (d.pages||[]).forEach(function(g){ titles[g.path]=g.title; });
				$('ga-pages').querySelector('tbody').innerHTML=(d.pages||[]).map(function(g){ return '<tr><td><a class="clip" href="'+esc(g.url)+'" target="_blank" rel="noopener">'+esc(g.title||g.path)+'</a><span class="sub">'+esc(decodeURIComponentSafe(g.path))+'</span></td><td>'+g.views+'</td><td>'+g.users+'</td><td>'+(g.views_prev===null?'—':g.views_prev)+'</td><td>'+diff(g.views,g.views_prev)+'</td></tr>'; }).join('')||'<tr><td colspan="5">データがありません。</td></tr>';
				$('ga-landing').querySelector('tbody').innerHTML=(d.landing||[]).map(function(g){ var name=titles[g.path]||decodeURIComponentSafe(g.path); return '<tr><td>'+(g.url?'<a class="clip" href="'+esc(g.url)+'" target="_blank" rel="noopener">'+esc(name)+'</a>':esc(name))+'</td><td>'+g.sessions+'</td><td'+(g.search?' class="hl"':'')+'>'+g.search+'</td><td>'+g.direct+'</td><td>'+g.referral+'</td><td>'+g.social+'</td><td>'+g.other+'</td></tr>'; }).join('')||'<tr><td colspan="7">データがありません。</td></tr>';
				var e=$('ga-error'); if(d.errors&&d.errors.length){ e.style.display=''; e.querySelector('p').textContent='一部を読めませんでした：'+d.errors.join(' ／ '); } else e.style.display='none';
				$('ga-note').textContent=d.note+' 期間：'+d.period.from+'〜'+d.period.to+'（前の期間：'+d.period.prev_from+'〜'+d.period.prev_to+'）';
			}
			function decodeURIComponentSafe(s){ try{ return decodeURIComponent(s); }catch(e){ return s; } }
			function load(refresh){
				$('ga-msg').textContent='読み込み中…（初めては少し時間がかかります）';
				api('admin/ga/overview?days='+$('ga-days').value+(refresh?'&refresh=1':'')).then(function(d){
					if(d.code){ $('ga-msg').textContent=''; var e=$('ga-error'); e.style.display=''; e.querySelector('p').textContent=d.message+(d.data&&d.data.hint?' '+d.data.hint:''); return; }
					$('ga-msg').textContent=''; render(d);
				}).catch(function(){ $('ga-msg').textContent='読み込めませんでした。'; });
			}
			$('ga-days').addEventListener('change',function(){load(false);});
			$('ga-refresh').addEventListener('click',function(){load(true);});
			load(false);
		})();
		<?php } ); Admin::inline_script( $aiag_js ); ?>
		<?php
	}
}
