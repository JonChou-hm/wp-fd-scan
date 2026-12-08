<?php
/**
 * Printable document. Rendered only from the stored, immutable snapshot.
 *
 * Labels are Bulgarian by law, independent of the site language.
 *
 * @var \BulCommerce\Documents\Document $document
 * @var array                             $payload
 * @var string                            $pdf_url
 * @var bool                              $toolbar whether the download and print bar is shown (unset: yes)
 *
 * @package BulCommerce
 */

use BulCommerce\Documents\DocumentType;
use BulCommerce\Documents\N18Document;
use BulCommerce\Pdf\QrCode;
use BulCommerce\Vat\AmountInWords;
use BulCommerce\Vat\Money;
use BulCommerce\Vat\Rate;

defined( 'ABSPATH' ) || exit;

$bulcommerce_money = static fn( int $minor ): string => Money::format( $minor );
$bulcommerce_date  = static fn( ?string $ymd ): string => $ymd ? implode( '.', array_reverse( explode( '-', substr( $ymd, 0, 10 ) ) ) ) : '';
$bulcommerce_party = static function ( array $party, string $heading ): void {
	?>
	<div class="party">
		<h3><?php echo esc_html( $heading ); ?></h3>
		<p class="party-name"><?php echo esc_html( $party['name'] ?? '' ); ?></p>
		<dl>
			<?php if ( ! empty( $party['eik'] ) ) : ?>
				<dt>ЕИК</dt><dd><?php echo esc_html( $party['eik'] ); ?></dd>
			<?php endif; ?>
			<?php if ( ! empty( $party['vat_number'] ) ) : ?>
				<dt>ДДС №</dt><dd><?php echo esc_html( $party['vat_number'] ); ?></dd>
			<?php endif; ?>
			<?php
			$bulcommerce_address = trim( implode( ', ', array_filter( array( $party['city'] ?? '', $party['address'] ?? '' ) ) ) );
			if ( '' !== $bulcommerce_address ) :
				?>
				<dt>Адрес</dt><dd><?php echo esc_html( $bulcommerce_address ); ?></dd>
			<?php endif; ?>
			<?php if ( ! empty( $party['mol'] ) ) : ?>
				<dt>МОЛ</dt><dd><?php echo esc_html( $party['mol'] ); ?></dd>
			<?php endif; ?>
			<?php if ( ! empty( $party['iban'] ) ) : ?>
				<dt>IBAN</dt><dd><?php echo esc_html( $party['iban'] . ( ! empty( $party['bank'] ) ? ' (' . $party['bank'] . ')' : '' ) ); ?></dd>
			<?php endif; ?>
		</dl>
	</div>
	<?php
};
$bulcommerce_currency = $payload['currency'] ?? $document->currency;
$bulcommerce_sign     = DocumentType::CREDIT_NOTE === $document->type ? -1 : 1;
$bulcommerce_logo     = '';
if ( ! empty( $payload['logo_file'] ) ) {
	$bulcommerce_uploads = wp_get_upload_dir();
	if ( is_readable( $bulcommerce_uploads['basedir'] . '/' . $payload['logo_file'] ) ) {
		$bulcommerce_logo = $bulcommerce_uploads['baseurl'] . '/' . $payload['logo_file'];
	}
}
if ( '' === $bulcommerce_logo && ! empty( $payload['logo'] ) ) {
	$bulcommerce_logo = (string) wp_get_attachment_image_url( (int) $payload['logo'], 'medium' );
}
$bulcommerce_groups   = ! empty( $payload['n18']['groups'] );
$bulcommerce_words    = ! empty( $payload['amount_in_words'] ) ? AmountInWords::text( (int) ( $payload['gross_minor'] ?? $document->gross_minor ), (string) $bulcommerce_currency ) : '';
$bulcommerce_qr       = '';
if ( '' !== N18Document::qr_text( $payload ) ) {
	try {
		$bulcommerce_qr = QrCode::svg( N18Document::qr_text( $payload ), 120 );
	} catch ( \InvalidArgumentException $e ) {
		$bulcommerce_qr = '';
	}
}
?>
<!doctype html>
<html lang="bg">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( ( $payload['title'] ?? '' ) . ( empty( $payload['demo'] ) ? ' № ' . $document->formatted_number() : ' (демо)' ) ); ?></title>
<style>
	:root { --ink: #1d1d1f; --muted: #5f6368; --rule: #d7d9dc; --soft: #f4f5f6; }
	* { box-sizing: border-box; }
	body { margin: 0; background: #e9eaec; color: var(--ink); font: 13px/1.45 "Helvetica Neue", Arial, sans-serif; }
	.sheet { max-width: 210mm; margin: 24px auto; background: #fff; padding: 16mm 14mm; box-shadow: 0 1px 4px rgba(0,0,0,.12); }
	.toolbar { max-width: 210mm; margin: 16px auto 0; text-align: right; }
	.toolbar button, .toolbar a { display: inline-block; font: inherit; padding: 8px 16px; border: 1px solid var(--ink); background: var(--ink); color: #fff; border-radius: 4px; cursor: pointer; text-decoration: none; margin-left: 6px; }
	.toolbar a { background: #fff; color: var(--ink); }
	header { display: flex; justify-content: space-between; align-items: flex-start; gap: 24px; border-bottom: 2px solid var(--ink); padding-bottom: 12px; }
	h1 { font-size: 22px; letter-spacing: .04em; margin: 0 0 4px; }
	.meta { text-align: right; font-size: 12px; }
	.meta div { white-space: nowrap; }
	.meta strong { font-size: 15px; }
	.annulled-mark { margin: 6px 0 0; padding: 4px 8px; border: 1px solid #b32d2e; border-radius: 4px; color: #b32d2e; font-size: 12px; font-weight: 600; }
	/* Demo mode: a document that was never issued must never be taken for one, on screen or on paper. */
	.demo-sheet { position: relative; }
	.demo-mark { margin: 0 0 12px; padding: 6px 10px; border: 1px solid #b32d2e; border-radius: 4px; color: #b32d2e; font-size: 12px; font-weight: 600; }
	.demo-stamp { position: absolute; top: 45%; left: 0; right: 0; text-align: center; font-size: 86px; font-weight: 700; letter-spacing: .2em; color: rgba(179,45,46,.14); transform: rotate(-24deg); pointer-events: none; }
	.original { display: inline-block; margin-top: 4px; font-size: 11px; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); }
	.related { margin: 10px 0 0; padding: 8px 10px; background: var(--soft); }
	.parties { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin: 18px 0; }
	.party h3 { margin: 0 0 4px; font-size: 11px; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); }
	.party-name { font-weight: 700; font-size: 14px; margin: 0 0 4px; }
	.party dl { display: grid; grid-template-columns: auto 1fr; gap: 1px 10px; margin: 0; }
	.party dt { color: var(--muted); }
	.party dd { margin: 0; }
	table { width: 100%; border-collapse: collapse; }
	th, td { padding: 6px 6px; border-bottom: 1px solid var(--rule); vertical-align: top; }
	th { text-align: left; font-size: 11px; color: var(--muted); font-weight: 600; border-bottom: 1px solid var(--ink); }
	.num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
	.summary { display: flex; justify-content: space-between; gap: 24px; margin-top: 14px; }
	.summary .notes { flex: 1 1 45%; min-width: 0; font-size: 12px; }
	.totals { width: auto; flex: 0 0 auto; min-width: 300px; }
	.totals td { border: 0; padding: 3px 6px; }
	.totals .grand td { border-top: 2px solid var(--ink); font-weight: 700; font-size: 15px; padding-top: 8px; }
	.disclaimer { margin-top: 16px; padding: 8px 10px; border: 1px dashed var(--muted); font-size: 12px; }
	footer { margin-top: 28px; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 4px 24px; font-size: 12px; color: var(--muted); }
	.logo { display: block; max-width: 200px; max-height: 60px; width: auto; height: auto; margin-bottom: 10px; }
	.words { font-size: 12px; color: var(--muted); padding-top: 4px; }
	.qr { display: flex; align-items: center; gap: 14px; margin-top: 16px; font-size: 12px; color: var(--muted); }
	.qr svg { width: 22mm; height: 22mm; flex: 0 0 auto; }
	.free-text { margin-top: 18px; padding-top: 8px; border-top: 1px solid var(--rule); font-size: 11px; color: var(--muted); white-space: pre-line; }
	.annulment { margin: 18px 0 6px; line-height: 1.6; }
	.annulment .kept { color: #555; font-size: 12px; margin-top: 14px; }
	.annulment .signatures { display: flex; gap: 24px; margin-top: 28px; }
	.annulment .signatures > div { flex: 1; font-size: 12px; }
	.annulment .signatures .line { display: block; border-bottom: 1px solid #333; margin-top: 26px; }
	@media (max-width: 640px) { .sheet { padding: 16px; margin: 0; } .parties, .summary { display: block; } header { display: block; } .meta { text-align: left; margin-top: 8px; } .table-wrap { overflow-x: auto; } }
	@media print { body { background: #fff; } .sheet { box-shadow: none; margin: 0; padding: 0; max-width: none; } .toolbar { display: none; } @page { size: A4; margin: 14mm; } }
</style>
</head>
<body>
<?php // The sample document on the settings screen has nothing to download or print, so it gets no bar. ?>
<?php if ( ! isset( $toolbar ) || $toolbar ) : ?>
<div class="toolbar">
	<?php
	if ( ! empty( $pdf_url ) ) :
		?>
	<a href="<?php echo esc_url( $pdf_url ); ?>">Изтегли PDF</a><?php endif; ?><button type="button" onclick="window.print()">Печат</button></div>
<?php endif; ?>
<?php $bulcommerce_demo = ! empty( $payload['demo'] ); ?>
<main class="sheet<?php echo $bulcommerce_demo ? ' demo-sheet' : ''; ?>">
	<?php if ( $bulcommerce_demo ) : ?>
		<div class="demo-stamp" aria-hidden="true">ДЕМО</div>
		<p class="demo-mark">ДЕМО. Това е примерен документ: не е издаден, няма номер и не е данъчен документ. Магазинът работи в демо режим.</p>
	<?php endif; ?>
	<header>
		<div>
			<?php if ( '' !== $bulcommerce_logo ) : ?>
				<img class="logo" src="<?php echo esc_url( $bulcommerce_logo ); ?>" alt="<?php echo esc_attr( $payload['seller']['name'] ?? '' ); ?>">
			<?php endif; ?>
			<h1><?php echo esc_html( $payload['title'] ?? '' ); ?></h1>
			<?php if ( in_array( $document->type, array( DocumentType::INVOICE, DocumentType::CREDIT_NOTE ), true ) ) : ?>
				<span class="original">Оригинал</span>
			<?php endif; ?>
			<?php
			// An annulled document is kept and can be printed, but it must never be taken for a valid one.
			// Only a stored document can have been annulled; a drawn one (the sample on the settings
			// screen, a demo document) has no id to look one up by, and no query is made for it.
			$bulcommerce_annulled = $document->id > 0 ? ( new \BulCommerce\Documents\DocumentRepository() )->annulment_for( $document->id ) : null;
			if ( $bulcommerce_annulled ) :
				?>
				<p class="annulled-mark">Анулиран с протокол № <?php echo esc_html( $bulcommerce_annulled->formatted_number() ); ?> от <?php echo esc_html( $bulcommerce_date( substr( $bulcommerce_annulled->issued_at, 0, 10 ) ) ); ?> по чл. 116 от ЗДДС.</p>
			<?php endif; ?>
		</div>
		<div class="meta">
			<div>№ <strong><?php echo esc_html( $bulcommerce_demo ? '-' : $document->formatted_number() ); ?></strong></div>
			<div>Дата на издаване: <?php echo esc_html( $bulcommerce_date( $payload['issue_date'] ?? $document->issued_at ) ); ?></div>
			<?php if ( ! empty( $payload['tax_event_date'] ) ) : ?>
				<div>Дата на данъчното събитие: <?php echo esc_html( $bulcommerce_date( $payload['tax_event_date'] ) ); ?></div>
			<?php endif; ?>
			<div>Поръчка № <?php echo esc_html( (string) ( $payload['order_number'] ?? $document->order_id ) ); ?><?php echo ! empty( $payload['order_date'] ) ? ' от ' . esc_html( $bulcommerce_date( $payload['order_date'] ) ) : ''; ?></div>
			<?php if ( ! empty( $payload['due_date'] ) ) : ?>
				<div>Падеж: <?php echo esc_html( $bulcommerce_date( $payload['due_date'] ) ); ?></div>
			<?php endif; ?>
		</div>
	</header>

	<?php if ( ! empty( $payload['related'] ) ) : ?>
		<p class="related">
			Към <?php echo esc_html( mb_strtolower( $payload['related']['title'] ) ); ?>
			№ <?php echo esc_html( $payload['related']['number'] ); ?>
			от <?php echo esc_html( $bulcommerce_date( $payload['related']['issue_date'] ) ); ?>.
			<?php if ( ! empty( $payload['reason'] ) ) : ?>
				Основание: <?php echo esc_html( $payload['reason'] ); ?>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<section class="parties">
		<?php $bulcommerce_party( $payload['seller'] ?? array(), 'Доставчик' ); ?>
		<?php $bulcommerce_party( $payload['buyer'] ?? array(), 'Получател' ); ?>
	</section>

	<?php if ( DocumentType::ANNULMENT === $document->type ) : ?>
		<section class="annulment">
			<p>
				На основание чл. 116 от ЗДДС се анулира
				<?php echo esc_html( mb_strtolower( (string) ( $payload['annulled']['title'] ?? '' ) ) ); ?>
				№ <strong><?php echo esc_html( (string) ( $payload['annulled']['number'] ?? '' ) ); ?></strong>
				от <?php echo esc_html( $bulcommerce_date( $payload['annulled']['issue_date'] ?? '' ) ); ?>
				на стойност <?php echo esc_html( $bulcommerce_money( (int) ( $payload['annulled']['gross_minor'] ?? 0 ) ) . ' ' . $bulcommerce_currency ); ?>.
			</p>
			<p>Основание за анулирането: <strong><?php echo esc_html( (string) ( $payload['reason'] ?? '' ) ); ?></strong></p>
			<?php if ( ! empty( $payload['replacement'] ) ) : ?>
				<p>
					Вместо него е издаден(а)
					<?php echo esc_html( mb_strtolower( (string) $payload['replacement']['title'] ) ); ?>
					№ <strong><?php echo esc_html( (string) $payload['replacement']['number'] ); ?></strong>
					от <?php echo esc_html( $bulcommerce_date( $payload['replacement']['issue_date'] ) ); ?>.
				</p>
			<?php else : ?>
				<p>Нов документ не е издаван.</p>
			<?php endif; ?>
			<p class="kept">Анулираният документ се съхранява при издателя. Протоколът се съставя в два екземпляра - по един за всяка от страните.</p>
			<div class="signatures">
				<div>За доставчика: <?php echo esc_html( (string) ( $payload['author'] ?? '' ) ); ?><span class="line"></span></div>
				<div>За получателя: <?php echo esc_html( ! empty( $payload['buyer']['is_company'] ) ? (string) ( $payload['buyer']['mol'] ?? '' ) : (string) ( $payload['buyer']['name'] ?? '' ) ); ?><span class="line"></span></div>
			</div>
		</section>
	<?php else : ?>
	<div class="table-wrap">
	<table>
		<thead>
			<tr>
				<th>№</th>
				<th>Наименование</th>
				<th class="num">Кол.</th>
				<th>Мярка</th>
				<th class="num">Ед. цена<?php echo ! empty( $payload['vat_registered'] ) ? ' без ДДС' : ''; ?></th>
				<?php if ( ! empty( $payload['vat_registered'] ) ) : ?>
					<th class="num">ДДС %</th>
				<?php endif; ?>
				<?php if ( $bulcommerce_groups ) : ?>
					<th class="num">Дан. група</th>
				<?php endif; ?>
				<th class="num">Стойност<?php echo ! empty( $payload['vat_registered'] ) ? ' без ДДС' : ''; ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( \BulCommerce\Documents\Subtotals::lines( $payload, ! empty( $payload['vat_registered'] ) ) as $bulcommerce_i => $bulcommerce_line ) : ?>
				<tr>
					<td><?php echo esc_html( (string) ( $bulcommerce_i + 1 ) ); ?></td>
					<td><?php echo esc_html( $bulcommerce_line['name'] ); ?><?php echo ! empty( $bulcommerce_line['sku'] ) ? '<br><small>' . esc_html( $bulcommerce_line['sku'] ) . '</small>' : ''; ?></td>
					<td class="num"><?php echo esc_html( str_replace( '.', ',', (string) $bulcommerce_line['quantity'] ) ); ?></td>
					<td><?php echo esc_html( $bulcommerce_line['unit'] ); ?></td>
					<td class="num"><?php echo esc_html( $bulcommerce_money( $bulcommerce_sign * (int) $bulcommerce_line['unit_net_minor'] ) ); ?></td>
					<?php if ( ! empty( $payload['vat_registered'] ) ) : ?>
						<td class="num"><?php echo esc_html( \BulCommerce\Vat\EuVatRegime::rate_cell( (array) $bulcommerce_line ) ?? Rate::label( (int) $bulcommerce_line['rate_bp'] ) ); ?></td>
					<?php endif; ?>
					<?php if ( $bulcommerce_groups ) : ?>
						<td class="num"><?php echo esc_html( N18Document::line_group( $payload, $bulcommerce_line ) ); ?></td>
					<?php endif; ?>
					<td class="num"><?php echo esc_html( $bulcommerce_money( $bulcommerce_sign * (int) $bulcommerce_line['net_minor'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	</div>

	<section class="summary">
		<div class="notes">
			<?php if ( ! empty( $payload['payment']['title'] ) ) : ?>
				<p>Начин на плащане: <?php echo esc_html( $payload['payment']['title'] ); ?><?php echo ! empty( $payload['payment']['paid_date'] ) && in_array( $document->type, array( DocumentType::INVOICE, DocumentType::RECEIPT, DocumentType::CONFIRMATION ), true ) ? ' (платено на ' . esc_html( $bulcommerce_date( $payload['payment']['paid_date'] ) ) . ')' : ''; ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $payload['refund_method'] ) ) : ?>
				<p>Начин на връщане на сумата: <?php echo esc_html( $payload['refund_method'] ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $payload['n18'] ) ) : ?>
				<p>Референтен номер на финансовата трансакция: <?php echo esc_html( '' !== (string) ( $payload['n18']['transaction'] ?? '' ) ? $payload['n18']['transaction'] : '-' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $payload['vat_notes'] ?? array() as $bulcommerce_note ) : ?>
				<p><?php echo esc_html( $bulcommerce_note ); ?></p>
			<?php endforeach; ?>
		</div>
		<table class="totals">
			<?php foreach ( \BulCommerce\Documents\Subtotals::rows( $payload, ! empty( $payload['vat_registered'] ) ) as $bulcommerce_row ) : ?>
				<tr><td><?php echo esc_html( $bulcommerce_row[0] ); ?></td><td class="num"><?php echo esc_html( $bulcommerce_money( $bulcommerce_sign * (int) $bulcommerce_row[1] ) . ' ' . $bulcommerce_currency ); ?></td></tr>
			<?php endforeach; ?>
			<?php if ( ! empty( $payload['vat_registered'] ) ) : ?>
				<?php foreach ( \BulCommerce\Vat\EuVatRegime::summary_rows( $payload ) as $bulcommerce_row ) : ?>
					<tr><td><?php echo esc_html( $bulcommerce_row[0] ); ?></td><td class="num"><?php echo esc_html( $bulcommerce_money( $bulcommerce_sign * (int) $bulcommerce_row[1] ) . ' ' . $bulcommerce_currency ); ?></td></tr>
				<?php endforeach; ?>
			<?php endif; ?>
			<tr class="grand"><td><?php echo DocumentType::CREDIT_NOTE === $document->type ? 'Обща сума на корекцията' : ( \BulCommerce\Documents\Settlements::settled( $payload ) ? 'Обща сума' : 'Сума за плащане' ); ?></td><td class="num"><?php echo esc_html( $bulcommerce_money( $bulcommerce_sign * (int) ( $payload['gross_minor'] ?? $document->gross_minor ) ) . ' ' . $bulcommerce_currency ); ?></td></tr>
			<?php if ( '' !== $bulcommerce_words ) : ?>
				<tr><td colspan="2" class="words">Словом: <?php echo esc_html( $bulcommerce_words ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( \BulCommerce\Documents\Settlements::payment_rows( $payload ) as $bulcommerce_row ) : ?>
				<tr><td><?php echo esc_html( $bulcommerce_row[0] ); ?></td><td class="num"><?php echo esc_html( $bulcommerce_money( $bulcommerce_sign * (int) $bulcommerce_row[1] ) . ' ' . $bulcommerce_currency ); ?></td></tr>
			<?php endforeach; ?>
		</table>
	</section>

		<?php if ( DocumentType::PROFORMA === $document->type ) : ?>
		<p class="disclaimer">Проформа фактурата не е данъчен документ и не поражда задължение за ДДС.</p>
	<?php elseif ( DocumentType::CONFIRMATION === $document->type ) : ?>
		<p class="disclaimer">Потвърждението на поръчка не е данъчен или фискален документ.</p>
	<?php elseif ( DocumentType::RECEIPT === $document->type ) : ?>
		<p class="disclaimer">Документът не е фискален бон.</p>
	<?php endif; ?>

	<?php endif; ?>

	<?php if ( '' !== $bulcommerce_qr ) : ?>
		<div class="qr">
			<?php echo $bulcommerce_qr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built by QrCode from rectangles only. ?>
			<div>Документ по чл. 52о от Наредба № Н-18<br>Уникален номер на електронния магазин: <?php echo esc_html( $payload['n18']['e_shop_n'] ?? '' ); ?></div>
		</div>
	<?php endif; ?>

	<?php if ( DocumentType::ANNULMENT !== $document->type ) : ?>
	<footer>
		<span>Съставил: <?php echo esc_html( $payload['author'] ?? '' ); ?></span>
		<span>Получател: <?php echo esc_html( ! empty( $payload['buyer']['is_company'] ) ? ( $payload['buyer']['mol'] ?? '' ) : ( $payload['buyer']['name'] ?? '' ) ); ?></span>
		<?php if ( ! empty( $payload['id_code'] ) ) : ?>
			<span style="flex-basis:100%">Идентификационен код: <?php echo esc_html( $payload['id_code'] ); ?></span>
		<?php endif; ?>
	</footer>
	<?php endif; ?>
	<?php if ( ! empty( $payload['footer'] ) ) : ?>
		<p class="free-text"><?php echo esc_html( $payload['footer'] ); ?></p>
	<?php endif; ?>
</main>
</body>
</html>
