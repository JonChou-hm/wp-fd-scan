<?php
/**
 * Ayuda contextual de la pantalla de ajustes: la pestaña «Ayuda» nativa de WordPress, con un panel
 * por cada bloque de la pantalla. La versión completa vive en la web y se enlaza desde el lateral.
 *
 * @package APG_GDPR_texts_for_forms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Añade los paneles de ayuda a la pantalla de ajustes del plugin.
 */
class APG_RGPD_Help {

	/**
	 * Sustituye la ayuda de la pantalla por los paneles del plugin.
	 *
	 * La pantalla cuelga de Ajustes y es del plugin entera, así que lo que hubiera antes no habla
	 * de ella.
	 *
	 * @return void
	 */
	public static function add_tabs() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$screen->remove_help_tabs();

		foreach ( self::get_panels() as $id => $panel ) {
			$screen->add_help_tab(
				array(
					'id'      => 'apg_rgpd_help_' . $id,
					'title'   => $panel['title'],
					'content' => self::render( $panel['items'] ),
				)
			);
		}

		$screen->set_help_sidebar( self::sidebar() );
	}

	/**
	 * Lateral con el enlace a la documentación completa.
	 *
	 * @return string
	 */
	private static function sidebar() {
		return '<p><strong>' . esc_html__( 'More help', 'apg-gdpr-texts-for-forms' ) . '</strong></p>' .
			'<p><a href="' . esc_url( self::documentacion() ) . '" target="_blank">' . esc_html__( 'Full documentation', 'apg-gdpr-texts-for-forms' ) . '</a></p>';
	}

	/**
	 * Dirección de la documentación en el idioma de quien lee la pantalla.
	 *
	 * @return string
	 */
	private static function documentacion() {
		//El idioma lo decide apg_rgpd_textos(), que es quien guarda las dos direcciones.
		$textos = apg_rgpd_textos();

		return $textos['documentacion'];
	}

	/**
	 * Pinta un panel: un párrafo de entrada y una lista de término => explicación.
	 *
	 * @param array $items Primer elemento: texto de entrada (cadena). Después, término => explicación.
	 * @return string
	 */
	private static function render( array $items ) {
		$html = '';
		$list = '';

		foreach ( $items as $term => $text ) {
			if ( is_int( $term ) ) {
				$html .= '<p>' . esc_html( $text ) . '</p>';
			} else {
				$list .= '<li><strong>' . esc_html( $term ) . '</strong>: ' . esc_html( $text ) . '</li>';
			}
		}

		return $html . ( '' !== $list ? '<ul>' . $list . '</ul>' : '' );
	}

	/**
	 * Paneles de la pantalla, en el orden de sus bloques.
	 *
	 * La pantalla esconde bloques según el contexto —la página de privacidad ya configurada, los
	 * comentarios cerrados, WooCommerce ausente—, pero la ayuda los lleva todos y dice de qué
	 * depende cada uno: es más útil saber por qué algo no está que no encontrarlo.
	 *
	 * @return array ID del panel => array( title, items ).
	 */
	private static function get_panels() {
		return array(
			'intro'     => array(
				'title' => __( 'What this does', 'apg-gdpr-texts-for-forms' ),
				'items' => array(
					__( 'The plugin adds to your forms the data protection information the GDPR requires, and the acceptance checkbox that goes with it, without you having to touch a single template.', 'apg-gdpr-texts-for-forms' ),
					__( 'It reaches the native comment form, the WooCommerce registration form, the checkout —both the classic one and the Checkout block— and anywhere else you place its shortcode. The acceptance is checked on the server too, not only in the browser.', 'apg-gdpr-texts-for-forms' ),
					__( 'Everything on this screen is wording', 'apg-gdpr-texts-for-forms' ) => __( 'the texts come filled in with a sensible default, and what you write here replaces it. Read them before you publish: only you know what your site does with the data it collects.', 'apg-gdpr-texts-for-forms' ),
				),
			),

			'privacy'   => array(
				'title' => __( 'Privacy Policy link', 'apg-gdpr-texts-for-forms' ),
				'items' => array(
					__( 'The block ends with a link to your privacy policy, which is what makes the information complete. This block only appears when WordPress has no privacy page set under Settings > Privacy: with one set, that is the one used and there is nothing to choose here.', 'apg-gdpr-texts-for-forms' ),
					__( 'Select a page', 'apg-gdpr-texts-for-forms' ) => __( 'the page to link to when the site setting is not available.', 'apg-gdpr-texts-for-forms' ),
					__( 'Custom URL', 'apg-gdpr-texts-for-forms' )   => __( 'an address outside this site, which takes priority over the page chosen above. Only shown after choosing Custom page.', 'apg-gdpr-texts-for-forms' ),
				),
			),

			'block'     => array(
				'title' => __( 'The information block', 'apg-gdpr-texts-for-forms' ),
				'items' => array(
					__( 'What the visitor sees: one line that opens and closes, and under it who is responsible, what the data is used for and what rights they have.', 'apg-gdpr-texts-for-forms' ),
					__( 'Show information block', 'apg-gdpr-texts-for-forms' ) => __( 'unticked, only the acceptance checkbox is shown, and the block, its stylesheet and its script are not loaded at all. For a site that already states this somewhere else.', 'apg-gdpr-texts-for-forms' ),
					__( 'Title', 'apg-gdpr-texts-for-forms' )                  => __( 'the heading in bold at the start of the line, DATA PROTECTION by default.', 'apg-gdpr-texts-for-forms' ),
					__( 'Title description', 'apg-gdpr-texts-for-forms' )      => __( 'the rest of that line, the one that ends with the (+) that opens the block.', 'apg-gdpr-texts-for-forms' ),
				),
			),

			'texts'     => array(
				'title' => __( 'Who, what for and which rights', 'apg-gdpr-texts-for-forms' ),
				'items' => array(
					__( 'The three entries of the block. Each one has a label, which is the word in bold, and a text next to it.', 'apg-gdpr-texts-for-forms' ),
					__( 'Responsible / Company or Individual', 'apg-gdpr-texts-for-forms' ) => __( 'who answers for the data. The name of the site is used until you write your own.', 'apg-gdpr-texts-for-forms' ),
					__( 'Treatment purposes', 'apg-gdpr-texts-for-forms' )                  => __( 'what the data is used for, with one text per form: Comments, WooCommerce and Default. The Comments one only appears when comments are open on this site, and the WooCommerce one only with WooCommerce installed.', 'apg-gdpr-texts-for-forms' ),
					__( 'Your rights', 'apg-gdpr-texts-for-forms' )                         => __( 'what the visitor can ask for. Write [privacy_policy] where the link to your privacy policy should go and the plugin puts it there.', 'apg-gdpr-texts-for-forms' ),
				),
			),

			'checkbox'  => array(
				'title' => __( 'Checkbox and validation', 'apg-gdpr-texts-for-forms' ),
				'items' => array(
					__( 'The acceptance itself. It is required, and it is checked on the server as well as in the browser, so turning JavaScript off or posting straight to the API does not get around it.', 'apg-gdpr-texts-for-forms' ),
					__( 'Label for checkbox', 'apg-gdpr-texts-for-forms' )        => __( 'what the visitor reads next to the box they have to tick.', 'apg-gdpr-texts-for-forms' ),
					__( 'Description for validation', 'apg-gdpr-texts-for-forms' ) => __( 'the error shown when somebody sends the form without ticking it.', 'apg-gdpr-texts-for-forms' ),
				),
			),

			'woo'       => array(
				'title' => __( 'WooCommerce', 'apg-gdpr-texts-for-forms' ),
				'items' => array(
					__( 'These two only appear with WooCommerce installed. They are the wording of the account deletion button that the plugin adds to My account, for the customer to exercise their right to erasure themselves.', 'apg-gdpr-texts-for-forms' ),
					__( 'Label for account deletion', 'apg-gdpr-texts-for-forms' )      => __( 'what the button says at the end of the account details form.', 'apg-gdpr-texts-for-forms' ),
					__( 'Description for deletion confirmation', 'apg-gdpr-texts-for-forms' ) => __( 'the question asked before deleting. Deleting is final and takes the customer\'s content with it, so this is the last chance to stop it. The button is never shown to an administrator.', 'apg-gdpr-texts-for-forms' ),
				),
			),

			'css'       => array(
				'title' => __( 'CSS', 'apg-gdpr-texts-for-forms' ),
				'items' => array(
					__( 'Four fields instead of a box to write CSS in, so that nothing typed here can become an arbitrary rule. The screen shows below exactly the stylesheet they produce.', 'apg-gdpr-texts-for-forms' ),
					__( 'Header size', 'apg-gdpr-texts-for-forms' )           => __( 'the size of the line that opens and closes the block. 100% by default.', 'apg-gdpr-texts-for-forms' ),
					__( 'Information text size', 'apg-gdpr-texts-for-forms' ) => __( 'the size of what is inside once it is open. 80% by default.', 'apg-gdpr-texts-for-forms' ),
					__( 'Text colour', 'apg-gdpr-texts-for-forms' )           => __( 'empty, the block inherits the colour of your theme, which is what keeps it readable on a dark one.', 'apg-gdpr-texts-for-forms' ),
					__( 'Top spacing', 'apg-gdpr-texts-for-forms' )           => __( 'the gap between the block and whatever is above it. Empty, none is added.', 'apg-gdpr-texts-for-forms' ),
					__( 'Units', 'apg-gdpr-texts-for-forms' )                 => __( 'the sizes accept %, px, em, rem, pt, vw, vh, ch and ex. A number on its own means % in the sizes and px in the spacing, and anything else is discarded and falls back to the default.', 'apg-gdpr-texts-for-forms' ),
				),
			),

			'consents'  => array(
				'title' => __( 'Consent log', 'apg-gdpr-texts-for-forms' ),
				'items' => array(
					__( 'Each acceptance of the checkbox is recorded where it belongs: in the comment, in the customer who registers from My account, or in the order of the checkout, both the classic one and the Checkout block. Forms built with other plugins keep their own acceptance field and are not recorded here.', 'apg-gdpr-texts-for-forms' ),
					__( 'Text versions', 'apg-gdpr-texts-for-forms' )            => __( 'the plugin keeps a literal copy of every set of texts that has been shown, including the privacy policy address. When you change a text, the next consent gets a new version and the earlier ones keep pointing to theirs. With WPML each language has its own version.', 'apg-gdpr-texts-for-forms' ),
					__( 'Export consent log (CSV)', 'apg-gdpr-texts-for-forms' ) => __( 'downloads one row per consent with the date and time in UTC, the form, the comment, customer or order it belongs to, the email, the version and the exact text shown. Cells that a spreadsheet could read as a formula are neutralised.', 'apg-gdpr-texts-for-forms' ),
					__( 'When uninstalling', 'apg-gdpr-texts-for-forms' )        => __( 'the consents and the text versions are kept, because they are your proof that the visitor accepted.', 'apg-gdpr-texts-for-forms' ),
				),
			),

			'shortcode' => array(
				'title' => __( 'The shortcode', 'apg-gdpr-texts-for-forms' ),
				'items' => array(
					__( 'For any other form: a contact form, a newsletter form, one built with a page builder. The screen shows a live preview of it under its description.', 'apg-gdpr-texts-for-forms' ),
					'[apg_rgpd]'                                 => __( 'the information block, with the Default purposes text.', 'apg-gdpr-texts-for-forms' ),
					__( 'type', 'apg-gdpr-texts-for-forms' )     => __( 'which purposes text to use: comments, woocommerce, or contact, which is the default. An unknown value falls back to contact.', 'apg-gdpr-texts-for-forms' ),
					__( 'class', 'apg-gdpr-texts-for-forms' )    => __( 'an extra CSS class on the block, to style that one differently.', 'apg-gdpr-texts-for-forms' ),
					__( 'Contact Form 7', 'apg-gdpr-texts-for-forms' ) => __( 'works out of the box: the plugin makes its forms expand shortcodes, so the block can be placed straight in the form.', 'apg-gdpr-texts-for-forms' ),
				),
			),
		);
	}
}
