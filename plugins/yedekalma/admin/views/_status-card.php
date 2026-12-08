<?php
/**
 * "Yedekleme durumu" + "Abonelik" KARTI — TEK KAYNAK.
 *
 * Hem pro.php (senkron) hem _pro-status.php (AJAX) bunu include eder; metin/tasarım
 * iki dosyada ayrı ayrı yaşarken sürekli birbirinden ayrı düşüyordu.
 *
 * Kart İKİ SÜTUNDUR: solda yedeklemenin fiilen çalışıp çalışmadığı + son yedek zamanı,
 * sağda abonelik (kalan gün / bitiş tarihi) + panel butonu. Eskiden hepsi tek uzun
 * paragraftı ve okunmuyordu.
 *
 * Beklenen: $pro_status (array), $pro_panel_url (string).
 *
 * @package Yedekalma
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

$ya_ps = isset( $pro_status ) && is_array( $pro_status ) ? $pro_status : null;
if ( ! $ya_ps ) { return; }

$ya_state  = isset( $ya_ps['state'] ) ? $ya_ps['state'] : 'active';
$ya_active = ! empty( $ya_ps['backups_active'] );

// Duruma göre renk paleti.
if ( 'active' === $ya_state ) {
	$ya_bg = '#f0fdf4'; $ya_bd = '#16a34a'; $ya_ic = 'dashicons-yes-alt'; $ya_icc = '#16a34a';
} elseif ( 'payment_pending' === $ya_state ) {
	$ya_bg = '#eff6ff'; $ya_bd = '#2563eb'; $ya_ic = 'dashicons-clock'; $ya_icc = '#2563eb';
} elseif ( 'expired' === $ya_state ) {
	$ya_bg = '#fef2f2'; $ya_bd = '#dc2626'; $ya_ic = 'dashicons-warning'; $ya_icc = '#dc2626';
} else { // suspended / diğer
	$ya_bg = '#f8fafc'; $ya_bd = '#94a3b8'; $ya_ic = 'dashicons-marker'; $ya_icc = '#64748b';
}

$ya_last = ! empty( $ya_ps['last_backup_at'] ) ? $ya_ps['last_backup_at'] : '';
$ya_has  = ! empty( $ya_ps['has_backups'] );
$ya_panel = isset( $pro_panel_url ) && $pro_panel_url ? $pro_panel_url : 'https://yedekalma.com';

// GERİYE UYUM: eski panel sürümleri yalnız 'message' döndürür → soldaki kutuya yazılır,
// sağ sütun yalnızca yeni alanlar geldiğinde ayrışır.
$ya_bmsg  = ! empty( $ya_ps['backup_message'] ) ? $ya_ps['backup_message'] : ( ! empty( $ya_ps['message'] ) ? $ya_ps['message'] : '' );
$ya_smsg  = ! empty( $ya_ps['subscription_message'] ) ? $ya_ps['subscription_message'] : '';
$ya_slab  = ! empty( $ya_ps['subscription_label'] ) ? $ya_ps['subscription_label'] : '';
$ya_days  = isset( $ya_ps['days_remaining'] ) && null !== $ya_ps['days_remaining'] ? (int) $ya_ps['days_remaining'] : null;
$ya_exp   = ! empty( $ya_ps['expires_at_text'] ) ? $ya_ps['expires_at_text'] : '';
// Son 7 gün → sağ sütun kırmızıya döner (yenileme unutuluyordu).
$ya_soon  = ( null !== $ya_days && $ya_days <= 7 );
$ya_sbd   = ( 'active' === $ya_state ) ? ( $ya_soon ? '#dc2626' : '#16a34a' ) : $ya_bd;
?>
<div style="background:<?php echo esc_attr( $ya_bg ); ?>;border:1px solid #e2e8f0;border-left:4px solid <?php echo esc_attr( $ya_bd ); ?>;border-radius:10px;padding:16px;">
	<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:stretch;">

		<!-- SOL: yedekleme fiilen çalışıyor mu -->
		<div style="flex:1 1 300px;min-width:260px;">
			<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
				<span class="dashicons <?php echo esc_attr( $ya_ic ); ?>" style="color:<?php echo esc_attr( $ya_icc ); ?>;font-size:20px;width:20px;height:20px;line-height:20px;flex:none;"></span>
				<strong style="font-size:14px;color:#1e293b;">
					<?php esc_html_e( 'Yedekleme', 'yedekalma' ); ?>:
					<span style="color:<?php echo esc_attr( $ya_bd ); ?>;"><?php echo esc_html( isset( $ya_ps['label'] ) ? $ya_ps['label'] : '' ); ?></span>
				</strong>
				<?php if ( $ya_active ) : ?>
					<span style="font-size:11px;font-weight:600;color:#16a34a;background:#dcfce7;padding:2px 8px;border-radius:10px;"><?php esc_html_e( 'Çalışıyor', 'yedekalma' ); ?></span>
				<?php else : ?>
					<span style="font-size:11px;font-weight:600;color:#b45309;background:#fef3c7;padding:2px 8px;border-radius:10px;"><?php esc_html_e( 'Durdu', 'yedekalma' ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( $ya_bmsg ) : ?>
				<p style="margin:8px 0 0;font-size:13px;color:#475569;line-height:1.6;"><?php echo esc_html( $ya_bmsg ); ?></p>
			<?php endif; ?>
			<p style="margin:8px 0 0;font-size:12px;color:#64748b;display:flex;align-items:center;gap:6px;">
				<span class="dashicons dashicons-backup" style="font-size:15px;width:15px;height:15px;line-height:15px;"></span>
				<?php esc_html_e( 'Son yedekleme:', 'yedekalma' ); ?>
				<strong style="color:<?php echo $ya_has ? '#334155' : '#dc2626'; ?>;"><?php echo $ya_has ? esc_html( $ya_last ) : esc_html__( 'Hiç alınmadı', 'yedekalma' ); ?></strong>
			</p>

			<?php
			// PLANLANAN SAATLER: "çalışıyor" demek yetmiyordu — ne zaman, neyin yedekleneceği
			// için müşteri panele gitmek zorunda kalıyordu. Panel bunu hazır metin olarak
			// gönderir (status.schedules); eski panel sürümünde alan yoksa blok çizilmez.
			$ya_scheds = ! empty( $ya_ps['schedules'] ) && is_array( $ya_ps['schedules'] ) ? $ya_ps['schedules'] : array();
			if ( $ya_scheds ) :
				$ya_sicons = array(
					'files'    => 'dashicons-media-default',
					'database' => 'dashicons-database',
					'email'    => 'dashicons-email',
				);
				?>
				<div style="margin:10px 0 0;padding-top:10px;border-top:1px solid rgba(148,163,184,.35);">
					<div style="font-size:11px;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.03em;margin-bottom:6px;">
						<?php esc_html_e( 'Yedekleme saatleri', 'yedekalma' ); ?>
					</div>
					<?php foreach ( $ya_scheds as $ya_sc ) :
						$ya_sk = isset( $ya_sc['key'] ) ? $ya_sc['key'] : '';
						$ya_st = isset( $ya_sc['text'] ) ? (string) $ya_sc['text'] : '';
						if ( '' === $ya_st ) { continue; }
						// Kapalı bileşen soluk kalsın — plan varmış gibi durmasın. Karar
						// panelden gelen 'off' bayrağına göre verilir, metne bakılmaz.
						$ya_soff = ! empty( $ya_sc['off'] );
						?>
						<div style="display:flex;align-items:center;gap:6px;font-size:12px;color:#475569;padding:2px 0;">
							<span class="dashicons <?php echo esc_attr( isset( $ya_sicons[ $ya_sk ] ) ? $ya_sicons[ $ya_sk ] : 'dashicons-clock' ); ?>" style="font-size:15px;width:15px;height:15px;line-height:15px;color:<?php echo $ya_soff ? '#94a3b8' : '#2563eb'; ?>;"></span>
							<span style="min-width:78px;color:#334155;"><?php echo esc_html( isset( $ya_sc['label'] ) ? $ya_sc['label'] : '' ); ?></span>
							<strong style="font-weight:600;color:<?php echo $ya_soff ? '#94a3b8' : '#334155'; ?>;"><?php echo esc_html( $ya_st ); ?></strong>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php
			// YEDEKLEME HEDEFİ: "çalışıyor" bilgisi yedeklerin NEREYE gittiğini söylemiyordu;
			// müşteri bunun için panele gitmek zorundaydı. Panel hazır metin gönderir
			// (status.destinations); eski panel sürümünde alan yoksa blok çizilmez.
			$ya_dests = ! empty( $ya_ps['destinations'] ) && is_array( $ya_ps['destinations'] ) ? $ya_ps['destinations'] : array();
			if ( $ya_dests ) :
				$ya_dicons = array(
					'domain'   => 'dashicons-admin-home',
					'receiver' => 'dashicons-admin-site-alt3',
					'cloud'    => 'dashicons-cloud',
				);
				?>
				<div style="margin:10px 0 0;padding-top:10px;border-top:1px solid rgba(148,163,184,.35);">
					<div style="font-size:11px;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.03em;margin-bottom:6px;">
						<?php esc_html_e( 'Yedekleme hedefi', 'yedekalma' ); ?>
					</div>
					<?php foreach ( $ya_dests as $ya_di => $ya_d ) :
						$ya_dl = isset( $ya_d['label'] ) ? (string) $ya_d['label'] : '';
						if ( '' === $ya_dl ) { continue; }
						$ya_dk = isset( $ya_d['kind'] ) ? $ya_d['kind'] : 'cloud';
						$ya_dd = isset( $ya_d['detail'] ) ? (string) $ya_d['detail'] : '';
						?>
						<div style="display:flex;align-items:center;gap:6px;font-size:12px;color:#475569;padding:2px 0;">
							<span class="dashicons <?php echo esc_attr( isset( $ya_dicons[ $ya_dk ] ) ? $ya_dicons[ $ya_dk ] : 'dashicons-cloud' ); ?>" style="font-size:15px;width:15px;height:15px;line-height:15px;color:#2563eb;"></span>
							<strong style="font-weight:600;color:#334155;"><?php echo esc_html( $ya_dl ); ?></strong>
							<?php if ( '' !== $ya_dd ) : ?>
								<span style="color:#64748b;"><?php echo esc_html( $ya_dd ); ?></span>
							<?php endif; ?>
							<?php if ( count( $ya_dests ) > 1 ) : ?>
								<span style="font-size:10px;font-weight:600;color:#475569;background:rgba(148,163,184,.25);padding:1px 6px;border-radius:8px;">
									<?php echo 0 === $ya_di ? esc_html__( 'birincil', 'yedekalma' ) : esc_html__( 'kopya', 'yedekalma' ); ?>
								</span>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>

		<!-- SAĞ: abonelik -->
		<div style="flex:1 1 300px;min-width:260px;background:rgba(255,255,255,.7);border:1px solid #e2e8f0;border-radius:8px;padding:12px 14px;">
			<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
				<span class="dashicons dashicons-calendar-alt" style="color:<?php echo esc_attr( $ya_sbd ); ?>;font-size:20px;width:20px;height:20px;line-height:20px;flex:none;"></span>
				<strong style="font-size:14px;color:#1e293b;">
					<?php esc_html_e( 'Üyelik', 'yedekalma' ); ?><?php echo $ya_slab ? ': ' : ''; ?>
					<?php if ( $ya_slab ) : ?><span style="color:<?php echo esc_attr( $ya_sbd ); ?>;"><?php echo esc_html( $ya_slab ); ?></span><?php endif; ?>
				</strong>
				<?php if ( null !== $ya_days && 'active' === $ya_state ) : ?>
					<span style="font-size:11px;font-weight:700;padding:2px 8px;border-radius:10px;<?php echo $ya_soon ? 'color:#b91c1c;background:#fee2e2;' : 'color:#166534;background:#dcfce7;'; ?>">
						<?php
						/* translators: %d: kalan gün sayısı */
						echo esc_html( sprintf( _n( '%d gün kaldı', '%d gün kaldı', $ya_days, 'yedekalma' ), $ya_days ) );
						?>
					</span>
				<?php endif; ?>
			</div>
			<?php if ( $ya_exp ) : ?>
				<p style="margin:8px 0 0;font-size:12px;color:#64748b;">
					<?php esc_html_e( 'Bitiş tarihi:', 'yedekalma' ); ?>
					<strong style="color:#334155;"><?php echo esc_html( $ya_exp ); ?></strong>
				</p>
			<?php endif; ?>
			<?php if ( $ya_smsg ) : ?>
				<p style="margin:6px 0 0;font-size:13px;color:#475569;line-height:1.6;"><?php echo esc_html( $ya_smsg ); ?></p>
			<?php endif; ?>
			<p style="margin:10px 0 0;">
				<a href="<?php echo esc_url( $ya_panel ); ?>" target="_blank" rel="noopener" class="button <?php echo ( ! $ya_active || $ya_soon ) ? 'button-primary' : ''; ?>" style="display:inline-flex;align-items:center;gap:6px;">
					<span class="dashicons dashicons-external" style="font-size:16px;width:16px;height:16px;line-height:16px;"></span>
					<?php echo $ya_active ? esc_html__( 'Aboneliği yönet', 'yedekalma' ) : esc_html__( 'Panelden tamamla', 'yedekalma' ); ?>
				</a>
			</p>
		</div>

	</div>
</div>
