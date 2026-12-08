<?php
/**
 * Admin View for Amit Indexing Engine.
 *
 * @package AmitIndexingEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="aie" class="wrap">

<!-- HEADER -->
<div class="aie-hd">
	<div>
		<h1>&#x1F680; Amit <em>Indexing Engine</em></h1>
		<p>Notify search engines about pages on <strong><?php echo esc_html( $site ); ?></strong></p>
	</div>
	<div class="aie-hd-r">
		<small>v<?php echo esc_html( AMITINEN_VER ); ?></small>
		<a href="https://www.devotioncommerce.com/" target="_blank" rel="noopener">By Devotion Commerce</a>
	</div>
</div>

<!-- STATS -->
<div class="aie-sg">
	<div class="aie-st"><b><?php echo esc_html( $total ); ?></b><span>Total URLs</span></div>
	<div class="aie-st"><b><?php echo esc_html( $pages ); ?></b><span>Pages</span></div>
	<div class="aie-st"><b><?php echo esc_html( $posts ); ?></b><span>Posts</span></div>
	<div class="aie-st"><b><?php echo esc_html( $cpts ); ?></b><span>Custom Types</span></div>
</div>

<!-- QUICK ACTIONS -->
<div class="aie-cd">
	<h2><i style="background:#dbeafe;color:#3b82f6">&#x26A1;</i> Quick Actions</h2>
	<div class="aie-ag">
		<button class="aie-ab" onclick="aPG()">
			<em style="background:#fee2e2;color:#dc2626">G</em>
			<strong>Google</strong>
			<small>Ping sitemap</small>
		</button>
		<button class="aie-ab" onclick="aPB()">
			<em style="background:#cffafe;color:#0891b2">B</em>
			<strong>Bing</strong>
			<small>Ping sitemap</small>
		</button>
		<button class="aie-ab" style="opacity:.35;cursor:default">
			<em style="background:#f1f5f9;color:#94a3b8">+</em>
			<strong>More</strong>
			<small>Coming soon</small>
		</button>
		<button class="aie-ab aie-abk" onclick="aBK()">
			<em style="background:#10b981;color:#fff;font-size:30px">&#x1F680;</em>
			<div style="flex:1">
				<strong style="font-size:16px">Submit ALL <?php echo esc_html( $total ); ?> URLs to IndexNow</strong><br>
				<small>Notify Bing, Yandex, Seznam, Naver about all your pages</small>
			</div>
		</button>
	</div>
	<div id="r1" class="aie-tt"></div>
	<div class="aie-pg" id="p1"><div class="aie-pgb"><div class="aie-pgf" id="f1"></div></div><div class="aie-pgt" id="t1"></div></div>
</div>

<!-- SINGLE URL -->
<div class="aie-cd">
	<h2><i style="background:#f0fdf4;color:#10b981">&#x1F4E4;</i> Submit Individual URL</h2>
	<div class="aie-ig">
		<input type="url" id="aU" placeholder="https://<?php echo esc_attr( $host ); ?>/your-page/">
		<button onclick="aSI()">Submit to IndexNow</button>
	</div>
	<div id="r2" class="aie-tt" style="margin-top:12px"></div>
</div>

<!-- AUTO-SCHEDULER -->
<div class="aie-cd aie-cg">
	<h2>
		<i style="background:#10b981;color:#fff">&#x1F916;</i> Auto-Indexing Scheduler
		<span class="aie-bg aie-bg-ok" style="margin-left:auto;font-size:11px">&#x2713; ACTIVE</span>
	</h2>
	<p style="color:#64748b;font-size:13px;margin:0 0 20px">Automatically submits <strong>10 highest-priority unindexed URLs</strong> every day at 3 AM.</p>

	<div class="aie-as">
		<div class="aie-st"><b id="sT">&#x2014;</b><span>Total</span></div>
		<div class="aie-st" style="border-color:#fbbf24"><b id="sP" style="color:#f59e0b">&#x2014;</b><span>Pending</span></div>
		<div class="aie-st" style="border-color:#60a5fa"><b id="sS" style="color:#3b82f6">&#x2014;</b><span>Submitted</span></div>
		<div class="aie-st" style="border-color:#34d399"><b id="sI" style="color:#10b981">&#x2014;</b><span>Indexed</span></div>
		<div class="aie-st" style="background:#f8fafc"><b id="sN" style="font-size:14px;color:#475569">&#x2014;</b><span>Next Run</span></div>
	</div>

	<div style="display:flex;gap:14px;flex-wrap:wrap;margin-bottom:18px">
		<button class="aie-ab" style="flex:1;min-width:180px;border-color:#10b981;background:#ecfdf5" onclick="aRN()">
			<em style="background:#10b981;color:#fff">&#x25B6;</em>
			<strong>Run Now</strong><small>Submit next 10</small>
		</button>
		<button class="aie-ab" style="flex:1;min-width:180px" onclick="aSY()">
			<em style="background:#3b82f6;color:#fff">&#x1F504;</em>
			<strong>Sync URLs</strong><small>Scan for new pages</small>
		</button>
	</div>

	<div id="r3" class="aie-tt" style="margin-bottom:18px"></div>

	<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
		<h3 style="font-size:15px;font-weight:700;margin:0;color:#334155">URL Tracker</h3>
		<div class="aie-fl">
			<label><input type="radio" name="af" value="all" checked onchange="aFi(this.value)">All</label>
			<label><input type="radio" name="af" value="pending" onchange="aFi(this.value)">&#x23F3; Pending</label>
			<label><input type="radio" name="af" value="submitted" onchange="aFi(this.value)">&#x1F4E4; Submitted</label>
			<label><input type="radio" name="af" value="indexed" onchange="aFi(this.value)">&#x2705; Indexed</label>
		</div>
	</div>
	<div class="aie-sc" id="tT"><p style="color:#94a3b8;padding:24px;text-align:center">Loading tracker data...</p></div>
	<p style="color:#94a3b8;font-size:11px;margin:12px 0 0">After verifying in Google Search Console, click &#x2713; Indexed to remove URLs from the auto-queue.</p>
</div>

<!-- ALL URLS -->
<div class="aie-cd">
	<h2><i style="background:#f1f5f9;color:#475569">&#x1F4CB;</i> All Published URLs (<?php echo esc_html( $total ); ?>)</h2>
	<div class="aie-sc" id="aA"><p style="color:#94a3b8;padding:24px;text-align:center">Loading...</p></div>
</div>

<!-- LOG -->
<div class="aie-cd">
	<h2 style="justify-content:space-between">
		<span style="display:flex;align-items:center;gap:12px"><i style="background:#f1f5f9;color:#475569">&#x1F4DC;</i> Submission Log</span>
		<button onclick="aCL()" style="padding:6px 16px;background:#fff;border:1.5px solid #fca5a5;border-radius:10px;font-size:11px;cursor:pointer;color:#991b1b;font-weight:700;transition:all .2s" onmouseover="this.style.background='#fef2f2'" onmouseout="this.style.background='#fff'">Clear Log</button>
	</h2>
	<?php if ( empty( $logs ) ) : ?>
		<p style="color:#94a3b8;font-size:13px;text-align:center;padding:24px">No submissions yet. Use the actions above to start indexing!</p>
	<?php else : ?>
	<div class="aie-sc" style="max-height:350px">
		<table class="aie-tb">
			<thead><tr><th>Date</th><th>URL</th><th>Engine</th><th>Status</th><th>Response</th></tr></thead>
			<tbody>
			<?php foreach ( $logs as $lg ) : ?>
				<?php $bc = 'submitted' === $lg->status ? 'ok' : ( 'partial' === $lg->status ? 'w' : 'er' ); ?>
				<tr>
					<td style="white-space:nowrap"><?php echo esc_html( gmdate( 'M j, g:ia', strtotime( $lg->created_at ) ) ); ?></td>
					<td style="max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php echo esc_html( $lg->url ); ?></td>
					<td><span class="aie-bg aie-bg-gy"><?php echo esc_html( $lg->engine ); ?></span></td>
					<td><span class="aie-bg aie-bg-<?php echo esc_attr( $bc ); ?>"><?php echo esc_html( $lg->status ); ?></span></td>
					<td style="color:#94a3b8"><?php echo esc_html( $lg->response ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</div>

<!-- HOW IT WORKS -->
<div class="aie-cd aie-nf">
	<h2><i style="background:#fbbf24;color:#fff">&#x1F4A1;</i> How It Works</h2>
	<div class="aie-nf-g">
		<div><strong>&#x1F310; IndexNow Protocol</strong>Instant notification to Bing, Yandex, Seznam, Naver. Pages are typically crawled within minutes to hours.</div>
		<div><strong>&#x1F50D; Google Ping</strong>Notifies Google your sitemap changed. For fastest results, also use Search Console URL Inspection (max ~10/day).</div>
		<div><strong>&#x1F916; Auto-Scheduler</strong>Runs daily at 3 AM. Picks 10 highest-priority unsubmitted URLs. After all URLs are done, re-submits unindexed ones after 30 days.</div>
		<div><strong>&#x1F4E2; Auto-Publish</strong>Every new post/page is automatically submitted to IndexNow + Google the moment you publish. Zero manual work needed.</div>
	</div>
</div>

<!-- FOOTER -->
<div class="aie-ft">
	<p>Built with &#x2764; by <a href="https://www.devotioncommerce.com/" target="_blank" rel="noopener">Amit Rajdev &#x2014; Devotion Commerce</a></p>
	<p>Need SEO help? <a href="https://www.devotioncommerce.com/contact/" target="_blank" rel="noopener">Book a free consultation &#x2192;</a></p>
	<small>Amit Indexing Engine v<?php echo esc_html( AMITINEN_VER ); ?> &#x2014; Free forever. No limits.</small>
</div>

</div>
