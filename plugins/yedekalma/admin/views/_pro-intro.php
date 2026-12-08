<?php
/**
 * "Yedekalma nedir / Pro ne işe yarar" TANITIM BÖLÜMÜ — YALNIZCA BAĞLI DEĞİLKEN.
 *
 * Bağlantı sekmesinde daha önce yalnız dört maddelik bir liste ve "Google ile bağlan"
 * düğmesi vardı; kullanıcı yedekalma.com'un ne olduğunu, verisinin nereye gittiğini ve
 * neden bağlanacağını anlamadan tıklamak zorunda kalıyordu. Burada akış şeması (satır içi
 * SVG — dışarıdan görsel çekilmez), 3 adımlık kurulum ve özellik kartları var.
 *
 * Görseller SVG olarak GÖMÜLÜDÜR: uzak sunucudan istek YAPILMAZ (gizlilik + WP.org kuralı),
 * dosya boyutu büyümez ve koyu/açık admin şemasında da okunur kalır.
 *
 * @package Yedekalma
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

$ya_site_host = wp_parse_url( home_url(), PHP_URL_HOST );
if ( ! $ya_site_host ) { $ya_site_host = __( 'siteniz.com', 'yedekalma' ); }
?>

<!-- ── NE İŞE YARAR: akış şeması ─────────────────────────────────────────────── -->
<div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:22px;margin-top:14px;">
	<h3 style="margin:0 0 4px;font-size:16px;"><?php esc_html_e( 'Yedekalma nedir?', 'yedekalma' ); ?></h3>
	<p style="margin:0 0 4px;color:#475569;font-size:13px;line-height:1.7;max-width:820px;">
		<?php esc_html_e( 'Yedekalma (yedekalma.com), sitenizin yedeklerini sizin yerinize planlayan, çalıştıran ve takip eden bir bulut hizmetidir. Yedeği bu eklenti kendi sunucunuzda hazırlar ve doğrudan sizin depolama alanınıza (Google Drive, S3, OneDrive, domain içi depolama…) gönderir; isterseniz yedek şifrelemesini açabilirsiniz. Yedeğin içeriği ve depolama parolalarınız Yedekalma sunucusunda TUTULMAZ — panel yalnızca "ne zaman, neyi yedekle" der ve sonucu izler.', 'yedekalma' ); ?>
	</p>

	<!-- Akış şeması (satır içi SVG). Kırmızı-yeşil ayrımına GÜVENMEZ: her kutunun kendi
	     etiketi vardır (renk körlüğü + yazdırma). max-width ile küçük ekranda ölçeklenir. -->
	<svg viewBox="0 0 760 250" role="img" aria-labelledby="ya-flow-title ya-flow-desc"
		style="width:100%;max-width:760px;height:auto;margin:14px 0 6px;">
		<title id="ya-flow-title"><?php esc_html_e( 'Yedekleme akışı', 'yedekalma' ); ?></title>
		<desc id="ya-flow-desc"><?php esc_html_e( 'Yedek sitenizde hazırlanır (şifreleme açıksa şifrelenir) ve doğrudan kendi depolamanıza (Google Drive, S3, OneDrive, domain içi depolama) gider. Yedekalma paneli yalnızca planlar ve izler.', 'yedekalma' ); ?></desc>

		<!-- Panel (üstte, yöneten taraf) -->
		<rect x="270" y="8" width="220" height="58" rx="10" fill="#eff6ff" stroke="#93c5fd"/>
		<text x="380" y="32" text-anchor="middle" font-size="13" font-weight="700" fill="#1e40af"><?php esc_html_e( 'Yedekalma paneli', 'yedekalma' ); ?></text>
		<text x="380" y="51" text-anchor="middle" font-size="11" fill="#475569"><?php esc_html_e( 'plan · izleme · uyarı', 'yedekalma' ); ?></text>

		<!-- Panelden iki yöne kesikli "yönetir" okları -->
		<path d="M300 66 L150 120" stroke="#93c5fd" stroke-width="2" stroke-dasharray="5 4" fill="none"/>
		<path d="M460 66 L610 120" stroke="#93c5fd" stroke-width="2" stroke-dasharray="5 4" fill="none"/>
		<text x="205" y="98" font-size="10.5" fill="#64748b"><?php esc_html_e( 'başlatır', 'yedekalma' ); ?></text>
		<text x="540" y="98" font-size="10.5" fill="#64748b"><?php esc_html_e( 'sonucu izler', 'yedekalma' ); ?></text>

		<!-- Siteniz -->
		<rect x="20" y="122" width="230" height="104" rx="12" fill="#f8fafc" stroke="#cbd5e1"/>
		<circle cx="54" cy="156" r="15" fill="#2563eb" opacity=".12"/>
		<text x="54" y="161" text-anchor="middle" font-size="14">🌐</text>
		<text x="80" y="153" font-size="13" font-weight="700" fill="#0f172a"><?php esc_html_e( 'Siteniz', 'yedekalma' ); ?></text>
		<text x="80" y="170" font-size="11" fill="#64748b"><?php echo esc_html( $ya_site_host ); ?></text>
		<text x="38" y="198" font-size="11" fill="#475569"><?php esc_html_e( 'Yedek BURADA hazırlanır ve', 'yedekalma' ); ?></text>
		<text x="38" y="214" font-size="11" fill="#475569"><?php esc_html_e( 'isteğe bağlı AES-256 şifreleme.', 'yedekalma' ); ?></text>

		<!-- Şifreli aktarım oku -->
		<line x1="252" y1="174" x2="500" y2="174" stroke="#16a34a" stroke-width="3"/>
		<polygon points="500,166 518,174 500,182" fill="#16a34a"/>
		<rect x="292" y="140" width="172" height="26" rx="13" fill="#dcfce7" stroke="#86efac"/>
		<text x="378" y="158" text-anchor="middle" font-size="11.5" font-weight="700" fill="#166534">🔒 <?php esc_html_e( 'şifreli bağlantı', 'yedekalma' ); ?></text>
		<text x="378" y="199" text-anchor="middle" font-size="10.5" fill="#64748b"><?php esc_html_e( 'Yedekalma sunucusuna UĞRAMAZ', 'yedekalma' ); ?></text>

		<!-- Kendi depolamanız -->
		<rect x="520" y="122" width="220" height="104" rx="12" fill="#f0fdf4" stroke="#86efac"/>
		<circle cx="554" cy="156" r="15" fill="#16a34a" opacity=".14"/>
		<text x="554" y="161" text-anchor="middle" font-size="14">☁</text>
		<text x="580" y="153" font-size="13" font-weight="700" fill="#0f172a"><?php esc_html_e( 'Kendi depolamanız', 'yedekalma' ); ?></text>
		<text x="580" y="170" font-size="11" fill="#64748b">Drive · S3 · OneDrive · <?php esc_html_e( 'domain içi', 'yedekalma' ); ?></text>
		<text x="538" y="198" font-size="11" fill="#475569"><?php esc_html_e( 'Yedekler sizin alanınızda,', 'yedekalma' ); ?></text>
		<text x="538" y="214" font-size="11" fill="#475569"><?php esc_html_e( 'sizin kontrolünüzde durur.', 'yedekalma' ); ?></text>
	</svg>
</div>

<!-- ── 3 ADIMDA KURULUM ──────────────────────────────────────────────────────── -->
<div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:22px;margin-top:14px;">
	<h3 style="margin:0 0 12px;font-size:16px;"><?php esc_html_e( '3 adımda başlayın', 'yedekalma' ); ?></h3>
	<div style="display:flex;flex-wrap:wrap;gap:12px;">
		<?php
		$ya_steps = array(
			array( '1', __( 'Google ile bağlanın', 'yedekalma' ), __( 'Tek tıkla hesap açılır; ayrı parola oluşturmanız gerekmez. Site bu hesaba bağlanır.', 'yedekalma' ) ),
			array( '2', __( 'Depolamanızı seçin', 'yedekalma' ), __( 'Panelden Google Drive, S3, OneDrive ya da domain içi depolama alanınızı tanıtın. Yedekler doğrudan oraya gider.', 'yedekalma' ) ),
			array( '3', __( 'Planı kurun, unutun', 'yedekalma' ), __( 'Hangi gün ve saatte, neyin (dosya · veritabanı · e-posta) yedekleneceğini seçin; gerisi otomatik.', 'yedekalma' ) ),
		);
		foreach ( $ya_steps as $ya_s ) :
			?>
			<div style="flex:1 1 220px;min-width:220px;border:1px solid #e2e8f0;border-radius:8px;padding:14px;background:#f8fafc;">
				<span style="display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:50%;background:#2563eb;color:#fff;font-weight:700;font-size:13px;"><?php echo esc_html( $ya_s[0] ); ?></span>
				<strong style="display:block;margin:8px 0 4px;font-size:13.5px;color:#0f172a;"><?php echo esc_html( $ya_s[1] ); ?></strong>
				<span style="font-size:12.5px;color:#475569;line-height:1.6;"><?php echo esc_html( $ya_s[2] ); ?></span>
			</div>
		<?php endforeach; ?>
	</div>
</div>

<!-- ── PRO NE KAZANDIRIR ─────────────────────────────────────────────────────── -->
<div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:22px;margin-top:14px;">
	<h3 style="margin:0 0 4px;font-size:16px;"><?php esc_html_e( 'Bağlanınca ne kazanırsınız?', 'yedekalma' ); ?></h3>
	<p style="margin:0 0 12px;color:#64748b;font-size:12.5px;">
		<?php esc_html_e( 'Eklentinin ücretsiz yerel yedeklemesi çalışmaya devam eder; aşağıdakiler bağlantı kurulunca eklenir.', 'yedekalma' ); ?>
	</p>
	<div style="display:flex;flex-wrap:wrap;gap:12px;">
		<?php
		$ya_feats = array(
			array( 'dashicons-clock', '#2563eb', __( 'Otomatik plan', 'yedekalma' ), __( 'Günlük, haftalık ya da saatlik yedekleme panelden yönetilir — sitenizin cron\'una bel bağlamaz.', 'yedekalma' ) ),
			array( 'dashicons-cloud-upload', '#0891b2', __( 'Site dışı depolama', 'yedekalma' ), __( 'Yedek başka bir yerde durur. Sunucunuz çökse, hacklense ya da hosting hesabı kapansa bile yedeğiniz elinizde kalır.', 'yedekalma' ) ),
			array( 'dashicons-lock', '#16a34a', __( 'İsteğe bağlı şifreleme', 'yedekalma' ), __( 'Şifrelemeyi açarsanız yedek sitenizden çıkmadan AES-256 ile şifrelenir. Parola yalnız sitenizde durur; Yedekalma onu saklamaz.', 'yedekalma' ) ),
			array( 'dashicons-backup', '#7c3aed', __( 'Tek tıkla geri yükleme', 'yedekalma' ), __( 'Dosyalar, veritabanı ve e-postalar panelden ya da bu ekrandan geri yüklenir.', 'yedekalma' ) ),
			array( 'dashicons-email', '#db2777', __( 'E-posta yedeği', 'yedekalma' ), __( 'Sitenizin yanında posta kutularınız da yedeklenir — çoğu eklentinin atladığı yer burasıdır.', 'yedekalma' ) ),
			array( 'dashicons-warning', '#d97706', __( 'Kaçırılan yedek uyarısı', 'yedekalma' ), __( 'Bir yedek alınamazsa haberiniz olur. "Yedeğim var sanıyordum" durumu ancak böyle önlenir.', 'yedekalma' ) ),
		);
		foreach ( $ya_feats as $ya_f ) :
			?>
			<div style="flex:1 1 300px;min-width:260px;display:flex;gap:10px;border:1px solid #e2e8f0;border-radius:8px;padding:12px 14px;">
				<span class="dashicons <?php echo esc_attr( $ya_f[0] ); ?>" style="color:<?php echo esc_attr( $ya_f[1] ); ?>;font-size:20px;width:20px;height:20px;line-height:20px;flex:none;margin-top:2px;"></span>
				<span>
					<strong style="display:block;font-size:13.5px;color:#0f172a;margin-bottom:2px;"><?php echo esc_html( $ya_f[2] ); ?></strong>
					<span style="font-size:12.5px;color:#475569;line-height:1.6;"><?php echo esc_html( $ya_f[3] ); ?></span>
				</span>
			</div>
		<?php endforeach; ?>
	</div>

	<p style="margin:16px 0 0;display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
		<a href="https://yedekalma.com" target="_blank" rel="noopener" class="button" style="display:inline-flex;align-items:center;gap:6px;">
			<span class="dashicons dashicons-external" style="font-size:16px;width:16px;height:16px;line-height:16px;"></span>
			<?php esc_html_e( 'yedekalma.com\'u inceleyin', 'yedekalma' ); ?>
		</a>
		<span style="font-size:12px;color:#64748b;"><?php esc_html_e( 'Fiyatlar ve paketler sitede; bağlanmak ücretsizdir ve dilediğinizde bağlantıyı kesebilirsiniz.', 'yedekalma' ); ?></span>
	</p>
</div>
