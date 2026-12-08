<?php
/**
 * SEOkinda Brand Progress Loader Component.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- SEOkinda Brand Progress Loader Modal Overlay -->
<div id="kinda-seo-loader-overlay" class="ks-loader-overlay" style="display:none;" aria-live="assertive" role="dialog" aria-modal="true">
	<div class="ks-loader-card">
		<div class="ks-loader-brand">
			<div class="ks-loader-logo-wrap">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 280 80" class="ks-loader-logo-svg" width="230" height="65">
					<!-- Digital stepping pixels above K -->
					<rect x="144" y="8" width="4.5" height="4.5" fill="#00c9e0" />
					<rect x="151" y="3" width="4.5" height="4.5" fill="#00c9e0" />
					<rect x="137" y="13" width="4.5" height="4.5" fill="#00c9e0" />

					<!-- Insect Antennas above 'i' -->
					<path d="M 172 10 Q 166 6 164 10" stroke="#00c9e0" stroke-width="1.3" fill="none" stroke-linecap="round" />
					<circle cx="163.5" cy="10.5" r="1.2" fill="#00c9e0" />
					<path d="M 174 10 Q 180 6 182 10" stroke="#00c9e0" stroke-width="1.3" fill="none" stroke-linecap="round" />
					<circle cx="182.5" cy="10.5" r="1.2" fill="#00c9e0" />
					<circle cx="173" cy="13.5" r="3.5" fill="#00c9e0" />

					<!-- SEO Text -->
					<text x="12" y="48" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif" font-weight="900" font-size="38" fill="#0b1020" letter-spacing="-0.03em">SEO</text>

					<!-- K in Cyan -->
					<text x="96" y="48" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif" font-weight="900" font-size="38" fill="#00c9e0" letter-spacing="-0.03em">K</text>

					<!-- Gradient for 'inda' -->
					<defs>
						<linearGradient id="ksIndaLoaderGrad" x1="0%" y1="0%" x2="100%" y2="0%">
							<stop offset="0%" stop-color="#00c9e0" />
							<stop offset="35%" stop-color="#5538ec" />
							<stop offset="100%" stop-color="#7c3aed" />
						</linearGradient>
					</defs>
					<text x="123" y="48" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif" font-weight="900" font-size="38" fill="url(#ksIndaLoaderGrad)" letter-spacing="-0.03em">inda</text>

					<!-- DATA DRIVEN SEO Subtitle -->
					<text x="140" y="66" text-anchor="middle" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif" font-weight="700" font-size="8.5" fill="#475569" letter-spacing="0.26em">DATA DRIVEN SEO</text>
				</svg>
			</div>
		</div>

		<!-- Thin Progress Bar Line -->
		<div class="ks-loader-progress-wrap">
			<div id="ks-loader-progress-bar" class="ks-loader-progress-bar"></div>
		</div>

		<!-- Percentage -->
		<div id="ks-loader-percent" class="ks-loader-percent">0%</div>

		<!-- Dynamic Status Subtext -->
		<div id="ks-loader-status" class="ks-loader-status">Updating...</div>
	</div>
</div>
