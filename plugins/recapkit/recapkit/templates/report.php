<?php
/**
 * The report: one HTML document for the PDF (Dompdf) and the browser preview.
 *
 * In scope: $data (RecapKit_Render::data()), $images (attachment id => [ src, w, h ]), $logo ([ src, w, h ] or null),
 * $web (true for the browser preview).
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

$recapkit_accent = sanitize_hex_color( $data['brand']['accent'] );
$recapkit_accent = $recapkit_accent ? $recapkit_accent : '#2f5bea';
$recapkit_on     = RecapKit_Render::on( $recapkit_accent );
$recapkit_ink    = RecapKit_Render::shade( $recapkit_accent, 0.55 );
$recapkit_tint   = RecapKit_Render::tint( $recapkit_accent, 0.92 );
$recapkit_soft   = RecapKit_Render::tint( $recapkit_accent, 0.82 );
$recapkit_bold   = 'clean' !== $data['brand']['cover'];
$recapkit_font   = static function ( $file ) use ( $web ) {
	return $web ? RECAPKIT_URL . 'assets/fonts/' . $file : 'file://' . RECAPKIT_PATH . 'assets/fonts/' . $file;
};
$recapkit_d      = $data['details'];
$recapkit_rows   = array_filter(
	array(
		__( 'Prepared for', 'recapkit' ) => $recapkit_d['client'],
		__( 'Website', 'recapkit' )      => $recapkit_d['host'],
		__( 'Period', 'recapkit' )       => $recapkit_d['period'],
		__( 'Date', 'recapkit' )         => $recapkit_d['date'],
		__( 'Prepared by', 'recapkit' )  => $recapkit_d['prepared'],
	),
	'strlen'
);
?>
<!DOCTYPE html>
<html <?php echo $web ? get_language_attributes() : 'lang="' . esc_attr( str_replace( '_', '-', get_locale() ) ) . '"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core escapes language attributes ?>>
<head>
<meta charset="utf-8">
<?php if ( $web ) : ?>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<?php endif; ?>
<title><?php echo esc_html( '' !== $data['title'] ? $data['title'] : $data['cover'] ); ?></title>
<style>
<?php foreach ( array( array( 'Regular', 'normal', 'normal' ), array( 'Bold', 'bold', 'normal' ), array( 'Italic', 'normal', 'italic' ), array( 'BoldItalic', 'bold', 'italic' ) ) as $recapkit_f ) : ?>
@font-face { font-family: 'Roboto'; src: url('<?php echo esc_attr( $recapkit_font( 'Roboto-' . $recapkit_f[0] . '.ttf' ) ); ?>') format('truetype'); font-weight: <?php echo esc_attr( $recapkit_f[1] ); ?>; font-style: <?php echo esc_attr( $recapkit_f[2] ); ?>; }
<?php endforeach; ?>
@page { margin: 22mm 18mm 20mm 18mm; }
@page :first { margin: 0; }
* { box-sizing: border-box; }
body { margin: 0; font-family: 'Roboto', 'DejaVu Sans', sans-serif; font-size: 9.4pt; line-height: 1.55; color: #1f2937; }
p { margin: 0 0 6pt; }
a { color: <?php echo esc_attr( $recapkit_ink ); ?>; text-decoration: none; }
table { border-collapse: collapse; width: 100%; }
td, th { word-wrap: break-word; }
ul, ol { margin: 0 0 6pt; padding-left: 14pt; }
li { margin-bottom: 2.5pt; }

/* Cover */
.cover { position: relative; height: 296.6mm; overflow: hidden; page-break-after: always; <?php echo $recapkit_bold ? 'background: ' . esc_attr( $recapkit_accent ) . '; color: ' . esc_attr( $recapkit_on ) . ';' : 'background: #ffffff; color: #111827;'; ?> }
.cover .stripe { position: absolute; left: 0; top: 0; width: 7mm; height: 296.6mm; background: <?php echo esc_attr( $recapkit_accent ); ?>; }
.cover .orb { position: absolute; border-radius: 50%; background: <?php echo esc_attr( $recapkit_bold ? RecapKit_Render::tint( $recapkit_accent, 0.12 ) : $recapkit_tint ); ?>; }
.cover .orb-1 { right: -45mm; top: -45mm; width: 150mm; height: 150mm; }
.cover .orb-2 { right: 38mm; top: 70mm; width: 34mm; height: 34mm; background: <?php echo esc_attr( $recapkit_bold ? RecapKit_Render::tint( $recapkit_accent, 0.22 ) : $recapkit_soft ); ?>; }
.cover .brand { position: absolute; left: 22mm; top: 20mm; }
.cover .brand .logo { display: inline-block; <?php echo $recapkit_bold ? 'background: #ffffff; padding: 7pt 10pt; border-radius: 6pt;' : ''; ?> }
.cover .brand .name { font-size: 12pt; font-weight: bold; letter-spacing: 0.2pt; }
.cover .main { position: absolute; left: 22mm; top: 92mm; width: 160mm; }
.cover .label { font-size: 8pt; font-weight: bold; letter-spacing: 1.6pt; text-transform: uppercase; <?php echo $recapkit_bold ? 'opacity: 0.8;' : 'color: ' . esc_attr( $recapkit_accent ) . ';'; ?> }
.cover h1 { font-size: 34pt; line-height: 1.08; margin: 8pt 0 10pt; font-weight: bold; }
.cover .who { font-size: 13pt; <?php echo $recapkit_bold ? 'opacity: 0.9;' : 'color: #4b5563;'; ?> }
.cover .card { position: absolute; left: 22mm; top: 214mm; width: 166mm; background: #ffffff; color: #111827; border-radius: 10pt; padding: 14pt 16pt; <?php echo $recapkit_bold ? '' : 'border: 0.7pt solid #e5e7eb;'; ?> }
.cover .card td { vertical-align: top; padding: 0 12pt 0 0; }
.cover .card .k { font-size: 6.6pt; letter-spacing: 1pt; text-transform: uppercase; color: #6b7280; margin-bottom: 2pt; }
.cover .card .v { font-size: 9pt; font-weight: bold; color: #111827; }
.cover .foot { position: absolute; left: 22mm; top: 280mm; font-size: 7pt; <?php echo $recapkit_bold ? 'opacity: 0.75;' : 'color: #6b7280;'; ?> }

/* Sections */
.section { margin: 0 0 16pt; }
.section-head { page-break-after: avoid; margin: 0 0 10pt; border-bottom: 0.8pt solid #e5e7eb; }
.section-head td { vertical-align: bottom; padding: 0 0 6pt; }
.section-head .n { width: 26pt; font-size: 15pt; font-weight: bold; color: <?php echo esc_attr( $recapkit_accent ); ?>; }
.section-head h2 { font-size: 15pt; line-height: 1.2; color: #111827; margin: 0; }
.intro { color: #4b5563; margin: 0 0 10pt; }
.block { margin: 0 0 12pt; }
.block h3 { font-size: 10pt; color: #111827; margin: 0 0 5pt; page-break-after: avoid; }
tr, .ho-callout, .ho-images td, .ho-signoff td { page-break-inside: avoid; }

/* Blocks */
.ho-rich p:last-child { margin-bottom: 0; }
.ho-note { background: #f9fafb; border: 0.7pt solid #eef0f3; border-radius: 6pt; padding: 9pt 11pt; color: #374151; }
.ho-facts th { width: 34%; text-align: left; font-weight: normal; color: #6b7280; padding: 5pt 10pt 5pt 0; border-bottom: 0.6pt solid #f0f1f3; vertical-align: top; }
.ho-facts td { font-weight: bold; color: #111827; padding: 5pt 0; border-bottom: 0.6pt solid #f0f1f3; vertical-align: top; }
.ho-checklist td { padding: 5pt 0; border-bottom: 0.6pt solid #f0f1f3; vertical-align: top; }
.ho-checklist .ho-check-state { width: 82pt; padding: 6.5pt 8pt 4pt 0; }
.ho-check-note { color: #6b7280; font-size: 8.4pt; margin-top: 1pt; }
.ho-pill { display: inline-block; font-size: 7pt; font-weight: bold; line-height: 1; letter-spacing: 0.3pt; border-radius: 8pt; padding: 3.5pt 7pt; }
.ho-pill-done { background: #dcfce7; color: #166534; }
.ho-pill-todo { background: #fef3c7; color: #92400e; }
.ho-pill-na { background: #f3f4f6; color: #4b5563; }
.ho-table th { text-align: left; font-size: 7.6pt; letter-spacing: 0.3pt; text-transform: uppercase; color: <?php echo esc_attr( $recapkit_ink ); ?>; background: <?php echo esc_attr( $recapkit_tint ); ?>; padding: 5pt 7pt; }
.ho-table td { padding: 5pt 7pt; border-bottom: 0.6pt solid #eef0f3; vertical-align: top; }
.ho-metrics th { text-align: left; font-size: 7.6pt; letter-spacing: 0.3pt; text-transform: uppercase; color: #6b7280; padding: 0 7pt 5pt 0; border-bottom: 0.8pt solid #e5e7eb; }
.ho-metrics td { padding: 6pt 7pt 6pt 0; border-bottom: 0.6pt solid #f0f1f3; }
.ho-num { text-align: right; white-space: nowrap; }
th.ho-num { text-align: right; }
.ho-strong { font-weight: bold; color: #111827; }
.ho-change { display: inline-block; font-size: 7.6pt; font-weight: bold; line-height: 1; border-radius: 8pt; padding: 3pt 6pt; }
.ho-change-good { background: #dcfce7; color: #166534; }
.ho-change-bad { background: #fee2e2; color: #991b1b; }
.ho-change-flat { background: #f3f4f6; color: #4b5563; }
.ho-images { margin-bottom: 8pt; }
.ho-images td { text-align: center; vertical-align: top; padding: 0 4pt; }
.ho-images img { border: 0.6pt solid #e5e7eb; }
.ho-caption { font-size: 7.8pt; color: #6b7280; margin-top: 3pt; }
.ho-links { list-style: none; padding: 0; }
.ho-links li { padding: 4pt 0; border-bottom: 0.6pt solid #f0f1f3; }
.ho-links a { font-weight: bold; }
.ho-link-url { display: block; font-size: 7.8pt; color: #6b7280; }
.ho-callout { padding: 10pt 12pt; font-size: 10pt; line-height: 1.5; border-left: 3pt solid; }
.ho-callout-info { background: <?php echo esc_attr( $recapkit_tint ); ?>; border-color: <?php echo esc_attr( $recapkit_accent ); ?>; color: <?php echo esc_attr( $recapkit_ink ); ?>; }
.ho-callout-success { background: #f0fdf4; border-color: #22c55e; color: #14532d; }
.ho-callout-warning { background: #fffbeb; border-color: #f59e0b; color: #78350f; }
.ho-callout-danger { background: #fef2f2; border-color: #ef4444; color: #7f1d1d; }
.ho-signoff td { width: 50%; padding: 22pt 18pt 0 0; vertical-align: bottom; }
.ho-sign-line { border-bottom: 0.8pt solid #9ca3af; padding-bottom: 3pt; font-weight: bold; min-height: 14pt; }
.ho-sign-label { font-size: 7.8pt; color: #6b7280; margin-top: 3pt; }
.ho-code { font-family: 'DejaVu Sans Mono', monospace; font-size: 7.4pt; line-height: 1.45; color: #1f2937; background: #f6f8fa; border: 0.6pt solid #e5e7eb; padding: 8pt 10pt; margin: 0; white-space: pre-wrap; word-wrap: break-word; }

<?php if ( $web ) : ?>
/* Browser preview: pages drawn as sheets */
html { background: #e5e7eb; }
body { padding: 64px 16px 40px; }
.bar { position: fixed; top: 0; left: 0; right: 0; z-index: 2; display: flex; gap: 12px; align-items: center; justify-content: space-between; padding: 10px 18px; background: #111827; color: #f9fafb; font: 13px/1.4 -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
.bar a { color: #111827; background: #ffffff; border-radius: 4px; padding: 6px 12px; font-weight: 600; }
.sheet { width: 210mm; max-width: 100%; margin: 0 auto 24px; background: #ffffff; box-shadow: 0 1px 3px rgba(0,0,0,.12); }
.cover { height: auto; min-height: 296.6mm; }
.sheet-body { padding: 22mm 18mm 20mm; }
.draft-note { margin: 0 auto 12px; width: 210mm; max-width: 100%; background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; border-radius: 4px; padding: 8px 12px; font: 13px/1.4 sans-serif; }
@media (max-width: 820px) {
	.cover { min-height: 0; padding-bottom: 24px; }
	.cover .brand, .cover .main, .cover .card, .cover .foot { position: static; width: auto; margin: 20px 20px 0; }
	.cover .orb { display: none; }
	.sheet-body { padding: 24px 18px; }
	.cover .card td { display: block; padding: 0 0 8px; }
}
@media print { .bar, .draft-note { display: none; } html, body { background: none; padding: 0; } .sheet { box-shadow: none; margin: 0; } }
<?php endif; ?>
</style>
</head>
<body>
<?php if ( $web ) : ?>
	<div class="bar">
		<span><?php echo esc_html( '' !== $data['title'] ? $data['title'] : $data['cover'] ); ?></span>
		<?php if ( $data['post_id'] ) : ?>
			<a href="<?php echo esc_url( RecapKit_Reports::action_url( 'recapkit_pdf', $data['post_id'] ) ); ?>"><?php esc_html_e( 'Download PDF', 'recapkit' ); ?></a>
		<?php endif; ?>
	</div>
	<?php if ( $data['draft'] ) : ?>
		<p class="draft-note"><?php esc_html_e( 'Not approved yet: the PDF carries a watermark until it is.', 'recapkit' ); ?></p>
	<?php endif; ?>
	<div class="sheet">
<?php endif; ?>

<div class="cover">
	<?php if ( $recapkit_bold ) : ?>
		<div class="orb orb-1"></div><div class="orb orb-2"></div>
	<?php else : ?>
		<div class="stripe"></div><div class="orb orb-1"></div>
	<?php endif; ?>
	<div class="brand">
		<?php if ( $logo ) : ?>
			<span class="logo"><img src="<?php echo esc_attr( $logo['src'] ); ?>" width="<?php echo esc_attr( (string) $logo['w'] ); ?>" height="<?php echo esc_attr( (string) $logo['h'] ); ?>" alt="<?php echo esc_attr( $data['brand']['company'] ); ?>"></span>
		<?php elseif ( '' !== $data['brand']['company'] ) : ?>
			<span class="name"><?php echo esc_html( $data['brand']['company'] ); ?></span>
		<?php endif; ?>
	</div>
	<div class="main">
		<div class="label"><?php echo esc_html( '' !== $recapkit_d['period'] ? $recapkit_d['period'] : ( '' !== $recapkit_d['date'] ? $recapkit_d['date'] : $data['template'] ) ); ?></div>
		<h1><?php echo esc_html( $data['cover'] ); ?></h1>
		<?php if ( '' !== $recapkit_d['client'] || '' !== $recapkit_d['host'] ) : ?>
			<div class="who"><?php echo esc_html( implode( '  ·  ', array_filter( array( $recapkit_d['client'], $recapkit_d['host'] ), 'strlen' ) ) ); ?></div>
		<?php endif; ?>
	</div>
	<?php if ( $recapkit_rows ) : ?>
		<div class="card">
			<table><tr>
				<?php foreach ( array_slice( $recapkit_rows, 0, 4, true ) as $recapkit_k => $recapkit_v ) : ?>
					<td><div class="k"><?php echo esc_html( $recapkit_k ); ?></div><div class="v"><?php echo esc_html( $recapkit_v ); ?></div></td>
				<?php endforeach; ?>
			</tr></table>
		</div>
	<?php endif; ?>
	<div class="foot"><?php echo esc_html( $data['brand']['footer'] ); ?></div>
</div>

<?php if ( $web ) : ?>
	</div>
	<div class="sheet"><div class="sheet-body">
<?php endif; ?>

<?php if ( ! $data['sections'] ) : ?>
	<p class="intro"><?php esc_html_e( 'This report is empty so far.', 'recapkit' ); ?></p>
<?php endif; ?>

<?php foreach ( $data['sections'] as $recapkit_i => $recapkit_section ) : ?>
	<div class="section">
		<table class="section-head"><tr><td class="n"><?php echo esc_html( str_pad( (string) ( $recapkit_i + 1 ), 2, '0', STR_PAD_LEFT ) ); ?></td><td><h2><?php echo esc_html( $recapkit_section['title'] ); ?></h2></td></tr></table>
		<?php if ( '' !== $recapkit_section['intro'] ) : ?>
			<p class="intro"><?php echo nl2br( esc_html( $recapkit_section['intro'] ) ); ?></p>
		<?php endif; ?>
		<?php foreach ( $recapkit_section['blocks'] as $recapkit_item ) : ?>
			<div class="block">
				<?php if ( '' !== $recapkit_item['block']['label'] && 0 !== strcasecmp( $recapkit_item['block']['label'], $recapkit_section['title'] ) ) : ?>
					<h3><?php echo esc_html( $recapkit_item['block']['label'] ); ?></h3>
				<?php endif; ?>
				<?php echo RecapKit_Blocks::output( $recapkit_item['block'], $recapkit_item['value'], $images ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped in RecapKit_Blocks::output() ?>
			</div>
		<?php endforeach; ?>
	</div>
<?php endforeach; ?>

<?php if ( $web ) : ?>
	</div></div>
<?php endif; ?>
</body>
</html>
