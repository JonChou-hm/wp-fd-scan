<?php
/**
 * Die Mail „Küchenbon" - geladen aus gastro-kuechenbon.php, sobald
 * WooCommerce seine Mails aufbaut.
 *
 * Kein Vorlagenpfad unter woocommerce/emails/: Der Bon hat keinen Kopf, kein
 * Logo und keinen Fuss, weil der WooCommerce-Rahmen auf einem 80-mm-Bon oder
 * am Handy am Pass nur Platz frisst. Der Inhalt entsteht hier vollstaendig.
 *
 * @package kaatai-tisch
 */

if (!defined('ABSPATH')) {
	exit;
}

class Kaatai_Tisch_Email_Kuechenbon extends WC_Email {

	/**
	 * Gesetzt waehrend eines Storno-Bons: die zurueckgenommenen Positionen.
	 *
	 * @var array|null
	 */
	private $storno = null;

	public function __construct() {
		$this->id             = 'kaatai_kuechenbon';
		$this->customer_email = false;
		$this->title          = __('Kitchen ticket', 'kaatai-table');
		$this->description    = __('Every new order as a short ticket for the kitchen or bar: type, time, items with options, note. No prices.', 'kaatai-table');
		$this->placeholders   = array(
			'{order_date}'   => '',
			'{order_number}' => '',
			'{bon_art}'      => '',
		);

		/*
		 * NUR WAS BEZAHLT ODER PER BARZAHLUNG BESTAETIGT IST.
		 *
		 * Barzahlung geht von `pending` direkt auf `processing`, eine
		 * Online-Zahlung erst nach der Bestaetigung. Wer nur auf
		 * `woocommerce_new_order` hoert, schickt der Kueche auch Bestellungen,
		 * deren Zahlung danach scheitert.
		 *
		 * ANDERS ALS „NEUE BESTELLUNG": kein `…_to_on-hold`. Dorthin geht eine
		 * Vorkasse-Bestellung (Ueberweisung), die noch nicht bezahlt ist - die
		 * Mail an den Inhaber soll davon wissen, die Kueche soll nicht anfangen.
		 * Wird sie bezahlt, geht sie auf `processing`, und erst dann kommt der Bon.
		 */
		foreach (array(
			'pending_to_processing',
			'pending_to_completed',
			'failed_to_processing',
			'failed_to_completed',
			'cancelled_to_processing',
			'cancelled_to_completed',
			'on-hold_to_processing',
			'on-hold_to_completed',
		) as $wechsel) {
			add_action('woocommerce_order_status_' . $wechsel . '_notification', array($this, 'trigger'), 10, 2);
		}

		parent::__construct();

		$this->recipient = $this->get_option('recipient', get_option('admin_email'));
	}

	public function get_default_subject() {
		return __('Kitchen: {bon_art} #{order_number}', 'kaatai-table');
	}

	/**
	 * @param int           $order_id
	 * @param WC_Order|bool $order
	 */
	public function trigger($order_id, $order = false) {
		$this->setup_locale();

		if ($order_id && !is_a($order, 'WC_Order')) {
			$order = wc_get_order($order_id);
		}

		if (is_a($order, 'WC_Order')) {
			$this->object                         = $order;
			$this->placeholders['{order_date}']   = wc_format_datetime($order->get_date_created());
			$this->placeholders['{order_number}'] = $order->get_order_number();
			$this->placeholders['{bon_art}']      = kaatai_tisch_kuechenbon_art_text(kaatai_tisch_kuechenbon_art($order), $order);

			/*
			 * JEDE BESTELLUNG GENAU EIN BON. Eine Bestellung kann mehrere der
			 * Wechsel oben durchlaufen (bezahlt, storniert, wieder bezahlt) -
			 * ein zweiter Bon heisst: zweimal gekocht. Der Merker steht erst
			 * nach erfolgreichem Versand, damit ein gescheiterter Versand beim
			 * naechsten Wechsel nachgeholt wird.
			 */
			if ($this->is_enabled() && $this->get_recipient() && !$order->get_meta('_kaatai_kuechenbon_gesendet')) {
				$gesendet = $this->send($this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
				if ($gesendet) {
					$order->update_meta_data('_kaatai_kuechenbon_gesendet', time());
					$order->save_meta_data();
				}
			}
		}

		$this->restore_locale();
	}

	/**
	 * Storno-Bon (#179): dieselbe Mail, derselbe Empfaenger, oben „STORNO".
	 *
	 * Kein eigener Schalter: Wer den Kuechenbon bekommt, muss auch erfahren,
	 * was davon nicht mehr gekocht wird. Ohne vorherigen Bon kein Storno-Bon -
	 * das prueft der Aufrufer (betrieb.php).
	 *
	 * @param WC_Order $order
	 * @param array    $positionen Format von kaatai_tisch_kuechenbon_positionen(), Menge = storniert.
	 * @return bool Ob der Bon rausging.
	 */
	public function storno_senden($order, $positionen) {
		if (!$this->is_enabled() || !$this->get_recipient() || !$positionen) {
			return false;
		}
		$this->setup_locale();
		$this->object = $order;
		$this->storno = $positionen;
		/*
		 * Die Instanz ist geteilt (eine je Anfrage). Wirft der Versand, darf sie
		 * nicht im Storno-Zustand haengen bleiben - der naechste normale Bon
		 * stuende sonst als STORNO da (Review #180).
		 */
		try {
			$art = kaatai_tisch_kuechenbon_art_text(kaatai_tisch_kuechenbon_art($order), $order);
			/* translators: 1: Art (Tisch 3), 2: Bestellnummer. */
			$betreff = sprintf(__('VOID Kitchen: %1$s #%2$s', 'kaatai-table'), $art, $order->get_order_number());
			return (bool) $this->send($this->get_recipient(), $betreff, $this->get_content(), $this->get_headers(), array());
		} finally {
			$this->storno = null;
			$this->restore_locale();
		}
	}

	/** Die Positionen des Bons - beim Storno nur die zurueckgenommenen. */
	private function positionen() {
		return null !== $this->storno ? $this->storno : kaatai_tisch_kuechenbon_positionen($this->object);
	}

	/**
	 * Die Kopfdaten, die HTML- und Textfassung teilen.
	 *
	 * @return array{art:string, termin:string, nummer:string, zeit:string, name:string, telefon:string, adresse:string, anmerkung:string}
	 */
	private function kopf() {
		$order = $this->object;
		$art   = kaatai_tisch_kuechenbon_art($order);

		$termin = kaatai_tisch_kuechenbon_termin($order);

		$erstellt = $order->get_date_created();
		$telefon  = $order->get_billing_phone();
		if (!$telefon && method_exists($order, 'get_shipping_phone')) {
			$telefon = $order->get_shipping_phone();
		}

		/*
		 * Die Adresse nur bei Lieferung: Bei Abholung ist es die des Gastes,
		 * nicht der Weg. Ohne Namen - der steht schon eine Zeile darueber, und
		 * auf einem 80-mm-Bon zaehlt jede Zeile.
		 */
		$adresse = '';
		if ('lieferung' === $art) {
			$teile = $order->get_address('shipping');
			if (empty($teile['address_1'])) {
				$teile = $order->get_address('billing');
			}
			unset($teile['first_name'], $teile['last_name'], $teile['email'], $teile['phone']);
			$adresse = (string) WC()->countries->get_formatted_address($teile);
			/*
			 * Das Land nur, wenn es nicht das des Betriebs ist. WooCommerce 10
			 * schreibt „Deutschland" auch bei einem deutschen Shop in die Zeile
			 * (gemessen im Shop-Labor, 06.11.2026) - der Fahrer braucht es nicht.
			 */
			$land = isset($teile['country']) ? $teile['country'] : '';
			if ($land && $land === WC()->countries->get_base_country()) {
				$name_land = WC()->countries->get_countries()[$land] ?? '';
				$zeilen    = preg_split('/<br\s*\/?>/i', $adresse);
				$zeilen    = array_filter($zeilen, function ($z) use ($name_land) {
					return trim($z) !== $name_land;
				});
				$adresse = implode('<br/>', $zeilen);
			}
		}

		return array(
			'art'       => kaatai_tisch_kuechenbon_art_text($art, $order),
			'termin'    => $termin,
			'nummer'    => (string) $order->get_order_number(),
			'zeit'      => $erstellt ? $erstellt->date_i18n('d.m. H:i') : '',
			'name'      => trim($order->get_formatted_billing_full_name()),
			'telefon'   => (string) $telefon,
			'adresse'   => $adresse,
			'anmerkung' => trim((string) $order->get_customer_note()),
		);
	}

	public function get_content_html() {
		$k   = $this->kopf();
		$pos = $this->positionen();

		ob_start();
		?>
<div style="font-family:Arial,Helvetica,sans-serif;color:#000;background:#fff;max-width:480px;padding:12px;text-align:left">
	<?php if (null !== $this->storno) : ?>
	<p style="font-size:34px;font-weight:bold;margin:0 0 4px;background:#000;color:#fff;padding:4px 8px"><?php esc_html_e('VOID – do not cook', 'kaatai-table'); ?></p>
	<?php endif; ?>
	<p style="font-size:34px;font-weight:bold;text-transform:uppercase;margin:0 0 4px"><?php echo esc_html($k['art']); ?></p>
	<?php if ($k['termin']) : ?>
	<p style="font-size:22px;font-weight:bold;margin:0 0 8px"><?php echo esc_html($k['termin']); ?></p>
	<?php endif; ?>
	<p style="font-size:16px;margin:0 0 12px;line-height:1.4">
		#<?php echo esc_html($k['nummer']); ?> · <?php echo esc_html($k['zeit']); ?><br>
		<?php echo esc_html($k['name']); ?><?php echo $k['telefon'] ? ' · ' . esc_html($k['telefon']) : ''; ?>
		<?php if ($k['adresse']) : ?><br><?php echo wp_kses($k['adresse'], array('br' => array())); ?><?php endif; ?>
	</p>
	<table cellspacing="0" cellpadding="0" style="width:100%;border-collapse:collapse;border-top:3px solid #000">
		<?php foreach ($pos as $p) : ?>
		<tr>
			<td style="font-size:24px;font-weight:bold;vertical-align:top;padding:8px 10px 8px 0;border-bottom:1px solid #000;white-space:nowrap;text-align:left"><?php echo esc_html($p['menge']); ?>×</td>
			<td style="vertical-align:top;padding:8px 0;border-bottom:1px solid #000;text-align:left">
				<span style="font-size:24px;font-weight:bold"><?php echo esc_html(trim($p['nummer'] . ' ' . $p['name'])); ?></span>
				<?php foreach ($p['optionen'] as $o) : ?>
				<br><span style="font-size:19px"><?php echo esc_html($o[0] ? $o[0] . ': ' . $o[1] : $o[1]); ?></span>
				<?php endforeach; ?>
			</td>
		</tr>
		<?php endforeach; ?>
	</table>
	<?php if ($k['anmerkung']) : ?>
	<p style="font-size:20px;font-weight:bold;border:3px solid #000;padding:8px;margin:12px 0 0"><?php esc_html_e('Note:', 'kaatai-table'); ?> <?php echo esc_html($k['anmerkung']); ?></p>
	<?php endif; ?>
</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Die Textfassung: fuer Drucker, die Mails als Text drucken.
	 */
	public function get_content_plain() {
		$k   = $this->kopf();
		$z   = array();
		if (null !== $this->storno) {
			$z[] = __('*** VOID - do not cook ***', 'kaatai-table');
		}
		// Ohne mbstring kein mb_strtoupper - und WordPress bringt dafuer keinen Ersatz mit.
		$z[] = function_exists('mb_strtoupper') ? mb_strtoupper($k['art']) : strtoupper($k['art']);
		if ($k['termin']) {
			$z[] = $k['termin'];
		}
		// Bindestrich statt Mittelpunkt: Bondrucker mit Codepage 437 kennen kein `·`.
		$z[] = '#' . $k['nummer'] . ' - ' . $k['zeit'];
		$z[] = $k['name'] . ($k['telefon'] ? ' - ' . $k['telefon'] : '');
		if ($k['adresse']) {
			$z[] = wp_strip_all_tags(str_replace(array('<br/>', '<br />', '<br>'), "\n", $k['adresse']));
		}
		$z[] = str_repeat('=', 32);
		foreach ($this->positionen() as $p) {
			$z[] = $p['menge'] . 'x ' . trim($p['nummer'] . ' ' . $p['name']);
			foreach ($p['optionen'] as $o) {
				$z[] = '   ' . ($o[0] ? $o[0] . ': ' . $o[1] : $o[1]);
			}
			$z[] = str_repeat('-', 32);
		}
		if ($k['anmerkung']) {
			$z[] = __('Note:', 'kaatai-table') . ' ' . $k['anmerkung'];
		}
		return implode("\n", $z) . "\n";
	}

	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'    => array(
				'title'   => __('Enable', 'kaatai-table'),
				'type'    => 'checkbox',
				'label'   => __('Send a kitchen ticket for every new order', 'kaatai-table'),
				'default' => 'no',
			),
			'recipient'  => array(
				'title'       => __('Recipient', 'kaatai-table'),
				'type'        => 'text',
				'description' => __('Address of the kitchen, the bar, or a printer that prints emails. Separate multiple addresses with commas.', 'kaatai-table'),
				'placeholder' => get_option('admin_email'),
				'default'     => '',
				'desc_tip'    => true,
			),
			'subject'    => array(
				'title'       => __('Subject', 'kaatai-table'),
				'type'        => 'text',
				'placeholder' => $this->get_default_subject(),
				'default'     => '',
				'desc_tip'    => true,
				'description' => __('Placeholders: {bon_art}, {order_number}, {order_date}', 'kaatai-table'),
			),
			'email_type' => array(
				'title'   => __('Email format', 'kaatai-table'),
				'type'    => 'select',
				'default' => 'html',
				'class'   => 'email_type wc-enhanced-select',
				'options' => $this->get_email_type_options(),
			),
		);
	}
}
