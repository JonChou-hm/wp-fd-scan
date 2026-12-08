<?php
/**
 * LAGEPLAN-EDITOR (1.2.0, #227) - Kahraman 16.11.2026: „fang mit dem Lageplan
 * an". Bis 1.1.0 standen die Tische nur als Textzeilen `Nummer;Plaetze;x;y` in
 * den Einstellungen; x und y musste man am Bild abschaetzen. DineKit setzt die
 * Tische per Ziehen auf den Plan - das ist hier jetzt auch so.
 *
 * DAS TEXTFELD BLEIBT DIE QUELLE. Der Editor liest die Zeilen, zeichnet die
 * Tische auf das Bild und schreibt jede Aenderung sofort zurueck; gespeichert
 * wird wie bisher mit dem Formular. Damit bleibt alles gueltig, was der
 * Speicher-Code prueft (Nummern, Tokens, „;nein"), ohne zweiten Weg zum Server.
 * Ohne JavaScript bleibt es beim Textfeld.
 *
 * Zeilen, die der Editor nicht versteht, laesst er unveraendert stehen.
 *
 * @package kaatai-table
 */

if (!defined('ABSPATH')) {
	exit;
}

/** Der Editor ueber dem Textfeld - versteckt, bis das Skript ihn einrichtet. */
function kaatai_tisch_lageplan_editor_html() {
	return '<div id="kaatai-lageplan-editor" class="kaatai-lp" hidden>'
		. '<p class="kaatai-lp__leiste"><button type="button" class="button" data-lp-neu>' . esc_html__('+ Table', 'kaatai-table') . '</button> '
		. '<span class="description">' . esc_html__('Drag the tables onto the floor plan (mouse, finger or arrow keys). Tap a table to change its number or seats. Save at the bottom of the page.', 'kaatai-table') . '</span></p>'
		. '<p class="description" data-lp-ohne-bild hidden>' . esc_html__('No floor plan image yet – the tables are placed on a grid. Choose an image above.', 'kaatai-table') . '</p>'
		. '<div class="kaatai-lp__flaeche" data-lp-flaeche><img data-lp-bild alt="" hidden></div>'
		. '<div class="kaatai-lp__tisch" data-lp-panel hidden>'
		. '<label>' . esc_html__('Table number', 'kaatai-table') . ' <input type="text" data-lp-nr maxlength="12" size="6"></label> '
		. '<label>' . esc_html__('Seats', 'kaatai-table') . ' <input type="number" data-lp-plaetze min="0" max="99" style="width:5em"></label> '
		. '<label><input type="checkbox" data-lp-nein> ' . esc_html__('Walk-ins only (not bookable online)', 'kaatai-table') . '</label> '
		. '<button type="button" class="button-link button-link-delete" data-lp-weg>' . esc_html__('Remove table', 'kaatai-table') . '</button>'
		. '<p class="description" data-lp-meldung></p>'
		. '</div></div>';
}

add_action('admin_enqueue_scripts', function ($seite) {
	if ('woocommerce_page_kaatai-tische' !== $seite || 'einstellungen' !== (kaatai_tisch_admin_get()['tab'] ?? '') || kaatai_tisch_qr_bogen_aktiv()) {
		return;
	}
	wp_register_style('kaatai-table-lageplan-editor', false, array(), KAATAI_TISCH_VERSION);
	wp_enqueue_style('kaatai-table-lageplan-editor');
	wp_add_inline_style('kaatai-table-lageplan-editor', '.kaatai-lp{max-width:900px;margin:0 0 12px}'
		. '.kaatai-lp__flaeche{position:relative;border:1px solid #c3c4c7;border-radius:8px;background:#fff;overflow:hidden;touch-action:none;user-select:none;-webkit-user-select:none}'
		. '.kaatai-lp__flaeche img{display:block;width:100%;height:auto;pointer-events:none}.kaatai-lp__flaeche img[hidden]{display:none}'
		. '.kaatai-lp__flaeche.ist-leer{aspect-ratio:4/3;background-image:linear-gradient(#eee 1px,transparent 1px),linear-gradient(90deg,#eee 1px,transparent 1px);background-size:5% 6.6667%}'
		// Die Marke IST der Tisch (Form nach Plaetzen, kaatai_tisch_form_css) - Holzton wie ein gezeichneter Tisch.
		. '.kaatai-lp__marke{position:absolute;transform:translate(-50%,-50%);box-sizing:border-box;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:2px;border:3px solid #8a7a64;border-radius:10px;background:#d9cbb5;color:#1b1b1b;font:700 16px/1.1 sans-serif;text-align:center;cursor:grab;touch-action:none}'
		. '.kaatai-lp__marke small{display:block;font-weight:400;font-size:11px}'
		. '.kaatai-lp__marke.ist-nein{border-style:dashed}'
		. '.kaatai-lp__marke[aria-pressed=true]{border-color:#1f7a4d;box-shadow:0 0 0 3px #1f7a4d}'
		. '.kaatai-lp__marke.zieht{cursor:grabbing;box-shadow:0 4px 12px rgba(0,0,0,.25);z-index:2}'
		. '.kaatai-lp__marke:focus-visible{outline:3px solid #2271b1;outline-offset:2px}'
		. '.kaatai-lp__tisch{margin:8px 0;padding:10px 12px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:8px}'
		. '.kaatai-lp__tisch label{margin-right:12px}.kaatai-lp__tisch [data-lp-meldung]{margin:6px 0 0}'
		. '.kaatai-lp__tisch .ist-fehler{border-color:#d63638}');

	wp_register_script('kaatai-table-lageplan-editor', false, array(), KAATAI_TISCH_VERSION, true);
	wp_enqueue_script('kaatai-table-lageplan-editor');
	wp_add_inline_script('kaatai-table-lageplan-editor', 'window.kaataiLageplan=' . wp_json_encode(array(
		// Das Wort fuer „nur Laufkundschaft" in der Sprache der Einstellungsseite - der Server versteht beide.
		'nein'      => 0 === strpos(get_locale(), 'de') ? 'nein' : 'no',
		/* translators: %d: number of seats. */
		'platz'     => _n('%d seat', '%d seats', 1, 'kaatai-table'),
		/* translators: %d: number of seats. */
		'plaetze'   => _n('%d seat', '%d seats', 2, 'kaatai-table'),
		/* translators: %s: table number. */
		'weg'       => __('Remove table %s?', 'kaatai-table'),
		'doppelt'   => __('This number already exists.', 'kaatai-table'),
		'ungueltig' => __('Only letters, digits, - and _.', 'kaatai-table'),
		'neuerQr'   => __('A new number gives the table a new QR code – print it again after saving.', 'kaatai-table'),
	)) . ';' . kaatai_tisch_lageplan_editor_skript());
});

/** Das Skript - als Text, damit es ueber wp_add_inline_script kommt (wp.org, Review #221). */
function kaatai_tisch_lageplan_editor_skript() {
	return <<<'JS'
(function () {
	var cfg = window.kaataiLageplan || {}, ed = document.getElementById('kaatai-lageplan-editor'),
		ta = document.getElementById('tische'), url = document.getElementById('lageplan');
	if (!ed || !ta || !window.PointerEvent) { return; }
	var flaeche = ed.querySelector('[data-lp-flaeche]'), bild = ed.querySelector('[data-lp-bild]'),
		ohneBild = ed.querySelector('[data-lp-ohne-bild]'), panel = ed.querySelector('[data-lp-panel]'),
		fNr = panel.querySelector('[data-lp-nr]'), fPl = panel.querySelector('[data-lp-plaetze]'),
		fNein = panel.querySelector('[data-lp-nein]'), meldung = panel.querySelector('[data-lp-meldung]'),
		zeilen = [], gewaehlt = null;

	function zahl(s) { var v = parseFloat(String(s || '0').replace(',', '.')); return isNaN(v) ? 0 : Math.min(100, Math.max(0, v)); }
	function runden(v) { return Math.round(v * 10) / 10; }
	function tische() { return zeilen.filter(function (z) { return z.roh === undefined; }); }
	function finden(nr) { return tische().filter(function (z) { return z.nr === nr; })[0] || null; }

	// Textfeld -> Zeilen. Unverstandenes bleibt als Rohzeile stehen.
	function lesen() {
		zeilen = ta.value.split(/\r?\n/).map(function (z) {
			var t = z.split(';').map(function (s) { return s.trim(); }), nr = (t[0] || '').replace(/[^0-9A-Za-z_-]/g, '');
			if ('' === z.trim()) { return null; }
			if (!nr || nr !== t[0]) { return { roh: z }; }
			return { nr: nr, plaetze: Math.max(0, parseInt(t[1], 10) || 0), x: zahl(t[2]), y: zahl(t[3]), nein: /^(nein|no)$/i.test(t[4] || '') };
		}).filter(Boolean);
	}
	// Zeilen -> Textfeld, im Format, das der Speicher-Code erwartet.
	function schreiben() {
		ta.value = zeilen.map(function (z) {
			return z.roh !== undefined ? z.roh : [z.nr, z.plaetze, runden(z.x), runden(z.y)].concat(z.nein ? [cfg.nein] : []).join(';');
		}).join('\n');
	}

	function marke(z) {
		var m = document.createElement('button');
		m.type = 'button';
		m.className = 'kaatai-lp__marke' + (z.nein ? ' ist-nein' : '');
		m.dataset.nr = z.nr;
		m.setAttribute('aria-pressed', gewaehlt === z.nr ? 'true' : 'false');
		m.style.left = z.x + '%';
		m.style.top = z.y + '%';
		// Gleiche Form wie in Reservierung und Service (kaatai_tisch_form_css).
		var b = Math.min(22, 6 + 3.3 * Math.ceil(Math.max(1, z.plaetze) / 2));
		m.style.width = b + '%';
		m.style.aspectRatio = String(Math.round(Math.max(1, b / 8.3) * 100) / 100);
		m.textContent = z.nr;
		var s = document.createElement('small');
		s.textContent = String((1 === z.plaetze ? cfg.platz : cfg.plaetze) || '%d').replace('%d', z.plaetze);
		m.appendChild(s);
		ziehbar(m, z);
		return m;
	}
	function zeichnen() {
		Array.prototype.forEach.call(flaeche.querySelectorAll('.kaatai-lp__marke'), function (m) { m.remove(); });
		tische().forEach(function (z) { flaeche.appendChild(marke(z)); });
		var z = gewaehlt ? finden(gewaehlt) : null;
		panel.hidden = !z;
		if (z) {
			if (document.activeElement !== fNr) { fNr.value = z.nr; }
			if (document.activeElement !== fPl) { fPl.value = z.plaetze; }
			fNein.checked = z.nein;
		}
	}
	function waehlen(nr) { gewaehlt = nr; meldung.textContent = ''; fNr.classList.remove('ist-fehler'); zeichnen(); }

	function ziehbar(m, z) {
		var start = null;
		m.addEventListener('pointerdown', function (e) {
			if (e.button > 0) { return; }
			start = { x: e.clientX, y: e.clientY, bewegt: false };
			m.setPointerCapture(e.pointerId);
			m.classList.add('zieht');
		});
		m.addEventListener('pointermove', function (e) {
			if (!start) { return; }
			if (Math.abs(e.clientX - start.x) + Math.abs(e.clientY - start.y) > 3) { start.bewegt = true; }
			if (!start.bewegt) { return; }
			var r = flaeche.getBoundingClientRect();
			z.x = zahl((e.clientX - r.left) / r.width * 100);
			z.y = zahl((e.clientY - r.top) / r.height * 100);
			m.style.left = z.x + '%';
			m.style.top = z.y + '%';
		});
		function ende() {
			if (!start) { return; }
			var bewegt = start.bewegt;
			start = null;
			m.classList.remove('zieht');
			schreiben();
			if (!bewegt) { waehlen(z.nr); } else { gewaehlt = z.nr; zeichnen(); }
			var neu = flaeche.querySelector('.kaatai-lp__marke[data-nr="' + z.nr + '"]');
			if (neu) { neu.focus(); }
		}
		m.addEventListener('pointerup', ende);
		m.addEventListener('pointercancel', ende);
		// Pfeiltasten: 1 %, mit Umschalt 5 %.
		m.addEventListener('keydown', function (e) {
			var d = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key];
			if (!d) { return; }
			e.preventDefault();
			var f = e.shiftKey ? 5 : 1;
			z.x = zahl(z.x + d[0] * f);
			z.y = zahl(z.y + d[1] * f);
			gewaehlt = z.nr;
			schreiben();
			zeichnen();
			flaeche.querySelector('.kaatai-lp__marke[data-nr="' + z.nr + '"]').focus();
		});
	}

	ed.querySelector('[data-lp-neu]').addEventListener('click', function () {
		var hoechste = 0;
		tische().forEach(function (z) { var n = parseInt(z.nr, 10); if (!isNaN(n) && String(n) === z.nr) { hoechste = Math.max(hoechste, n); } });
		var nr = String(hoechste + 1);
		zeilen.push({ nr: nr, plaetze: 4, x: 50, y: 50, nein: false });
		schreiben();
		waehlen(nr);
	});

	fNr.addEventListener('input', function () {
		var z = finden(gewaehlt), neu = fNr.value.trim();
		if (!z) { return; }
		fNr.classList.remove('ist-fehler');
		if (!/^[0-9A-Za-z_-]+$/.test(neu)) { meldung.textContent = cfg.ungueltig; fNr.classList.add('ist-fehler'); return; }
		if (neu !== z.nr && finden(neu)) { meldung.textContent = cfg.doppelt; fNr.classList.add('ist-fehler'); return; }
		meldung.textContent = neu !== z.nr || z.alteNr ? cfg.neuerQr : '';
		if (neu !== z.nr) { z.alteNr = z.alteNr || z.nr; }
		z.nr = neu;
		gewaehlt = neu;
		schreiben();
		zeichnen();
	});
	fPl.addEventListener('input', function () {
		var z = finden(gewaehlt);
		if (!z) { return; }
		z.plaetze = Math.max(0, parseInt(fPl.value, 10) || 0);
		schreiben();
		zeichnen();
	});
	fNein.addEventListener('change', function () {
		var z = finden(gewaehlt);
		if (!z) { return; }
		z.nein = fNein.checked;
		schreiben();
		zeichnen();
	});
	panel.querySelector('[data-lp-weg]').addEventListener('click', function () {
		var z = finden(gewaehlt);
		if (!z || !window.confirm(String(cfg.weg || '%s').replace('%s', z.nr))) { return; }
		zeilen.splice(zeilen.indexOf(z), 1);
		gewaehlt = null;
		schreiben();
		zeichnen();
	});

	// Wer im Textfeld tippt, sieht es sofort auf dem Plan.
	ta.addEventListener('input', function () { lesen(); if (gewaehlt && !finden(gewaehlt)) { gewaehlt = null; } zeichnen(); });

	function bildSetzen() {
		var u = url ? url.value.trim() : '';
		bild.hidden = !u;
		flaeche.classList.toggle('ist-leer', !u);
		ohneBild.hidden = !!u;
		if (u && bild.getAttribute('src') !== u) { bild.src = u; }
	}
	if (url) { url.addEventListener('input', bildSetzen); url.addEventListener('change', bildSetzen); }

	lesen();
	bildSetzen();
	ed.hidden = false;
	zeichnen();
})();
JS;
}
