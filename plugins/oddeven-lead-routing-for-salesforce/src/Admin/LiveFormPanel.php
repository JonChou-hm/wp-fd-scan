<?php
/**
 * Start a mapping from a live form's page.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\Http\ClientInterface;
use OddevenLeadRouting\Http\Response;
use OddevenLeadRouting\Import\FormPageAnalyzer;
use OddevenLeadRouting\Import\MappingCsvTemplate;
use OddevenLeadRouting\Import\WebToLeadFormReader;
use OddevenLeadRouting\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Give it the URL of a page with a form on it; get back what the form is, whether
 * this plugin can deliver from it, and a mapping CSV to fill in and import.
 *
 * This is the half of "connect a form" that used to mean viewing the page source
 * and reading `item_meta[82][first]` out of it. The page is fetched once, on an
 * explicit click, with the same guarded HTTP wrapper every other call goes through:
 * no redirects are followed, private addresses are refused by `wp_http_validate_url`,
 * and the body is capped. Nothing is written by the analysis -- the result sits in a
 * ten-minute, per-user transient so the CSV can be downloaded from it.
 *
 * The CSV is streamed from that result and never touches disk, which keeps it inside
 * the posture rule against writing to paths the plugin chose.
 */
final class LiveFormPanel {

	/**
	 * The admin-post action that fetches and analyses a page.
	 */
	public const ACTION_ANALYZE = 'lbsf_analyze_form';

	/**
	 * The admin-post action that downloads a template CSV for an analysed form.
	 */
	public const ACTION_CSV = 'lbsf_form_csv';

	/**
	 * Query flag that shows a pending analysis.
	 */
	public const QUERY_FLAG = 'lbsf_analysis';

	/**
	 * Transient prefix, keyed by user.
	 */
	private const TRANSIENT = 'lbsf_form_analysis_';

	/**
	 * Largest page body read, in bytes. A page is not two megabytes of HTML.
	 */
	private const MAX_BYTES = 2097152;

	/**
	 * HTTP client.
	 *
	 * @var ClientInterface
	 */
	private $http;

	/**
	 * Connections, to pre-fill the CSV when there is exactly one.
	 *
	 * @var ConnectionRepository
	 */
	private $connections;

	/**
	 * Constructor.
	 *
	 * @param ClientInterface      $http        HTTP client.
	 * @param ConnectionRepository $connections Connection store.
	 */
	public function __construct( ClientInterface $http, ConnectionRepository $connections ) {
		$this->http        = $http;
		$this->connections = $connections;
	}

	/**
	 * Hook the two actions.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION_ANALYZE, array( $this, 'handle_analyze' ) );
		add_action( 'admin_post_' . self::ACTION_CSV, array( $this, 'handle_csv' ) );
	}

	/**
	 * Fetch a page, analyse it, and hold the result for the screen.
	 *
	 * @return void
	 */
	public function handle_analyze(): void {
		$this->require_capability();
		check_admin_referer( self::ACTION_ANALYZE );

		$url = isset( $_POST['page_url'] ) && is_string( $_POST['page_url'] ) ? trim( esc_url_raw( wp_unslash( $_POST['page_url'] ) ) ) : '';

		$analysis        = $this->analyze_url( $url );
		$analysis['w2l'] = $this->uploaded_web_to_lead_form();

		$this->hold( $analysis );

		wp_safe_redirect( add_query_arg( self::QUERY_FLAG, '1', admin_url( 'admin.php?page=' . FeedsPage::SLUG ) ) . '#lbsf-live-form' );
		exit;
	}

	/**
	 * Analyse the page at a URL.
	 *
	 * Separated from the request handling so the decisions are readable in one
	 * place: what is refused, and what each refusal says.
	 *
	 * @param string $url Page URL.
	 * @return array{url: string, error: string, detail: string, other_site: bool, forms: array<int, array<string, mixed>>, w2l?: array<string, mixed>|null}
	 */
	private function analyze_url( string $url ): array {
		$result = array(
			'url'        => $url,
			'error'      => '',
			'detail'     => '',
			'other_site' => false,
			'forms'      => array(),
		);

		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );

		if ( '' === $url || ! in_array( $scheme, array( 'http', 'https' ), true ) || ! wp_http_validate_url( $url ) ) {
			$result['error'] = 'bad_url';

			return $result;
		}

		$host                 = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$own_host             = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$result['other_site'] = '' !== $own_host && $host !== $own_host;

		$fetched = $this->http->get( $url, array( 'Accept' => 'text/html' ), 15 );

		if ( ! $fetched->is_ok() ) {
			$result['error']  = 'unreachable';
			$result['detail'] = $fetched->get_error_message();

			return $result;
		}

		$response = $fetched->get_value();

		if ( ! $response instanceof Response ) {
			$result['error'] = 'unreachable';

			return $result;
		}

		$status = $response->get_status();

		if ( in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
			$result['error']  = 'redirected';
			$result['detail'] = $response->get_header( 'location' );

			return $result;
		}

		if ( 200 !== $status ) {
			$result['error']  = 'http_status';
			$result['detail'] = (string) $status;

			return $result;
		}

		$body = $response->get_body();

		if ( strlen( $body ) > self::MAX_BYTES ) {
			$result['error'] = 'too_large';

			return $result;
		}

		if ( false === stripos( $body, '<form' ) ) {
			$result['error'] = 'no_form';

			return $result;
		}

		$result['forms'] = FormPageAnalyzer::analyze( $body );

		if ( array() === $result['forms'] ) {
			$result['error'] = 'no_form';
		}

		return $result;
	}

	/**
	 * The Web-to-Lead form uploaded alongside the address, read, or a reason it was not.
	 *
	 * Optional: most people will not have one to hand. When they do, it is the form
	 * Salesforce generated under Setup → Web-to-Lead, and it carries the destination
	 * side of the mapping -- every custom field by its 00N… id -- so nobody has to
	 * look those up.
	 *
	 * @return array{found: bool, oid: string, sandbox: bool, fields: array<string, array{label: string, type: string}>, fixed: array<string, string>, error: string}|null
	 *         Null when no file was chosen.
	 */
	private function uploaded_web_to_lead_form(): ?array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- check_admin_referer() runs in handle_analyze() before this is called.
		if ( ! isset( $_FILES['web_to_lead_html'] ) || ! is_array( $_FILES['web_to_lead_html'] ) ) {
			return null;
		}

		$error = isset( $_FILES['web_to_lead_html']['error'] ) ? absint( wp_unslash( $_FILES['web_to_lead_html']['error'] ) ) : UPLOAD_ERR_NO_FILE;
		$size  = isset( $_FILES['web_to_lead_html']['size'] ) ? absint( wp_unslash( $_FILES['web_to_lead_html']['size'] ) ) : 0;
		$tmp   = isset( $_FILES['web_to_lead_html']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['web_to_lead_html']['tmp_name'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( UPLOAD_ERR_NO_FILE === $error ) {
			return null;
		}

		$empty = array(
			'found'   => false,
			'oid'     => '',
			'sandbox' => false,
			'fields'  => array(),
			'fixed'   => array(),
			'error'   => '',
		);

		if ( UPLOAD_ERR_OK !== $error || '' === $tmp || 0 === $size || ! is_uploaded_file( $tmp ) ) {
			$empty['error'] = 'unreadable';

			return $empty;
		}

		if ( $size > self::MAX_BYTES ) {
			$empty['error'] = 'too_large';

			return $empty;
		}

		$html = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a PHP upload from its temp path; the WP_Filesystem API does not cover $_FILES.

		if ( ! is_string( $html ) || '' === $html ) {
			$empty['error'] = 'unreadable';

			return $empty;
		}

		$read = WebToLeadFormReader::read( $html );

		return $read + array( 'error' => $read['found'] ? '' : 'not_web_to_lead' );
	}

	/**
	 * Stream the template CSV for one analysed form.
	 *
	 * With `kind=w2l` and a Web-to-Lead form held from the same analysis, the CSV
	 * pairs the two forms and targets Web-to-Lead; otherwise it is the Confirmed
	 * (REST) template.
	 *
	 * @return void
	 */
	public function handle_csv(): void {
		$this->require_capability();
		check_admin_referer( self::ACTION_CSV );

		$held  = $this->held();
		$index = isset( $_GET['form'] ) ? absint( wp_unslash( $_GET['form'] ) ) : -1;
		$kind  = isset( $_GET['kind'] ) && 'w2l' === $_GET['kind'] ? 'w2l' : 'rest';
		$form  = null !== $held && isset( $held['forms'][ $index ] ) && is_array( $held['forms'][ $index ] ) ? $held['forms'][ $index ] : null;
		$w2l   = null !== $held && isset( $held['w2l'] ) && is_array( $held['w2l'] ) && ! empty( $held['w2l']['found'] ) ? $held['w2l'] : null;

		if ( null === $form || empty( $form['supported'] ) || ( 'w2l' === $kind && null === $w2l ) ) {
			wp_die( esc_html__( 'That analysis has expired, or the form cannot be mapped. Analyse the page again.', 'oddeven-lead-routing-for-salesforce' ), '', array( 'response' => 404 ) );
		}

		$feed_name = ( '' !== (string) $form['title'] ? (string) $form['title'] : (string) $form['plugin_label'] . ' #' . (string) $form['form_id'] ) . ' to Lead';
		$csv       = 'w2l' === $kind && null !== $w2l
			? MappingCsvTemplate::build_for_web_to_lead( $form, $w2l, $feed_name, $this->only_connection_label() )
			: MappingCsvTemplate::build( $form, $feed_name, $this->only_connection_label() );
		$filename  = sanitize_file_name( strtolower( (string) $form['plugin'] ) . '-form-' . (string) $form['form_id'] . ( 'w2l' === $kind ? '-web-to-lead' : '' ) . '-mapping.csv' );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A CSV file being downloaded, not HTML; MappingCsvTemplate has quoted every cell.
		echo $csv;
		exit;
	}

	/**
	 * The panel, with the pending analysis when there is one.
	 *
	 * @return void
	 */
	public function render(): void {
		echo '<h2 id="lbsf-live-form">' . esc_html__( 'Start from a live form', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';
		echo '<p class="description" style="max-width:46em">';
		esc_html_e( 'Paste the address of a page that shows the form. Oddeven Lead Routing reads the form from the page, tells you whether it can deliver from it, and gives you a mapping CSV with the fields filled in. Complete the Salesforce column, then import it above.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p>';

		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_ANALYZE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_ANALYZE ) . '">';
		echo '<p><label for="lbsf-page-url">' . esc_html__( 'Page address', 'oddeven-lead-routing-for-salesforce' ) . '</label><br>';
		echo '<input type="url" id="lbsf-page-url" name="page_url" class="regular-text" placeholder="https://example.com/contact/" required></p>';
		echo '<p><label for="lbsf-w2l-html">' . esc_html__( 'Salesforce Web-to-Lead form (optional)', 'oddeven-lead-routing-for-salesforce' ) . '</label><br>';
		echo '<input type="file" id="lbsf-w2l-html" name="web_to_lead_html" accept=".html,.htm,.txt,text/html,text/plain"><br>';
		echo '<span class="description">' . esc_html__( 'The HTML Salesforce generated under Setup → Web-to-Lead, saved as a file. With it, the CSV is written for Web-to-Lead with every field paired to Salesforce\'s own names and 00N… ids, the org id filled in, and hidden values such as the record type carried as fixed values.', 'oddeven-lead-routing-for-salesforce' ) . '</span></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Analyse the form', 'oddeven-lead-routing-for-salesforce' ) . '</button></p>';
		echo '</form>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Choosing to view a held analysis changes nothing.
		if ( ! isset( $_GET[ self::QUERY_FLAG ] ) ) {
			return;
		}

		$held = $this->held();

		if ( null === $held ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'That analysis has expired. Results are held for ten minutes; analyse the page again.', 'oddeven-lead-routing-for-salesforce' ) . '</p></div>';

			return;
		}

		$this->render_result( $held );
	}

	/**
	 * The outcome of one analysis.
	 *
	 * @param array{url: string, error: string, detail: string, other_site: bool, forms: array<int, array<string, mixed>>, w2l?: array<string, mixed>|null} $held Held analysis.
	 * @return void
	 */
	private function render_result( array $held ): void {
		if ( '' !== $held['error'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $this->explain( $held['error'], $held['detail'] ) ) . '</p></div>';

			return;
		}

		if ( $held['other_site'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'That page is on a different site from this one. The form ids in the CSV are that site\'s, so the feed will only work where this plugin is installed alongside that form.', 'oddeven-lead-routing-for-salesforce' ) . '</p></div>';
		}

		$w2l = isset( $held['w2l'] ) && is_array( $held['w2l'] ) ? $held['w2l'] : null;

		if ( null !== $w2l ) {
			$this->render_web_to_lead_summary( $w2l );
		}

		$others = array();

		echo '<table class="widefat striped" style="max-width:60em"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Form', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Can this plugin deliver from it?', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Fields', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col"></th>';
		echo '</tr></thead><tbody>';

		foreach ( $held['forms'] as $index => $form ) {
			if ( 'not_a_form_plugin' === ( $form['reason'] ?? '' ) ) {
				$others[] = (string) $form['plugin_label'];
				continue;
			}

			$name = '' !== (string) $form['title'] ? (string) $form['title'] : (string) $form['plugin_label'] . ' #' . (string) $form['form_id'];

			echo '<tr><td><strong>' . esc_html( $name ) . '</strong><br><span class="description">' . esc_html( (string) $form['plugin_label'] ) . '</span></td>';

			if ( ! empty( $form['supported'] ) ) {
				echo '<td>' . esc_html__( 'Yes', 'oddeven-lead-routing-for-salesforce' ) . '</td>';
				echo '<td>' . esc_html( implode( ', ', array_map( static fn( $field ): string => (string) $field['label'], $form['fields'] ) ) ) . '</td>';
				echo '<td style="white-space:nowrap">';

				if ( null !== $w2l && ! empty( $w2l['found'] ) ) {
					echo '<a class="button button-primary" href="' . esc_url( $this->csv_url( (int) $index, 'w2l' ) ) . '">' . esc_html__( 'Download Web-to-Lead mapping CSV', 'oddeven-lead-routing-for-salesforce' ) . '</a><br>';
					echo '<a class="button" style="margin-top:.4em" href="' . esc_url( $this->csv_url( (int) $index ) ) . '">' . esc_html__( 'Download Confirmed (REST) mapping CSV', 'oddeven-lead-routing-for-salesforce' ) . '</a>';
				} else {
					echo '<a class="button button-primary" href="' . esc_url( $this->csv_url( (int) $index ) ) . '">' . esc_html__( 'Download mapping CSV', 'oddeven-lead-routing-for-salesforce' ) . '</a>';
				}

				echo '</td>';
			} else {
				echo '<td><strong>' . esc_html__( 'No', 'oddeven-lead-routing-for-salesforce' ) . '</strong> — ' . esc_html( $this->explain_form( (string) $form['reason'], (string) $form['plugin_label'] ) ) . '</td>';
				echo '<td></td><td></td>';
			}

			echo '</tr>';
		}

		echo '</tbody></table>';

		if ( array() !== $others ) {
			echo '<p class="description">';
			printf(
				/* translators: %s: comma separated list of form identifiers. */
				esc_html__( 'Also on the page, and not from a form plugin: %s.', 'oddeven-lead-routing-for-salesforce' ),
				esc_html( implode( ', ', $others ) )
			);
			echo '</p>';
		}

		echo '<p class="description" style="max-width:46em">';
		esc_html_e( 'The CSV has one row per field. Fields that are plainly one of Salesforce\'s standard Lead fields are filled in as suggestions and say so; check them. Fill in the Salesforce field for each remaining row, or delete the row, then import the file above. The feed arrives switched off and in Test Mode.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p>';
	}

	/**
	 * What was read from the uploaded Web-to-Lead form, or why nothing was.
	 *
	 * @param array<string, mixed> $w2l The read form.
	 * @return void
	 */
	private function render_web_to_lead_summary( array $w2l ): void {
		$error = isset( $w2l['error'] ) ? (string) $w2l['error'] : '';

		if ( '' !== $error ) {
			$messages = array(
				'unreadable'      => __( 'The Web-to-Lead file did not arrive. Choose it again.', 'oddeven-lead-routing-for-salesforce' ),
				'too_large'       => __( 'The Web-to-Lead file is larger than two megabytes, which a form is not. Save just the form Salesforce generated.', 'oddeven-lead-routing-for-salesforce' ),
				'not_web_to_lead' => __( 'That file has no Web-to-Lead form in it: nothing posts to Salesforce\'s WebToLead servlet and nothing carries an oid. Save the HTML from Setup → Web-to-Lead → Create Web-to-Lead Form and upload that.', 'oddeven-lead-routing-for-salesforce' ),
			);

			echo '<div class="notice notice-warning inline"><p>' . esc_html( $messages[ $error ] ?? $messages['not_web_to_lead'] ) . ' ' . esc_html__( 'The page analysis below stands on its own.', 'oddeven-lead-routing-for-salesforce' ) . '</p></div>';

			return;
		}

		$fields = isset( $w2l['fields'] ) && is_array( $w2l['fields'] ) ? $w2l['fields'] : array();
		$fixed  = isset( $w2l['fixed'] ) && is_array( $w2l['fixed'] ) ? $w2l['fixed'] : array();

		echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'Salesforce Web-to-Lead form read.', 'oddeven-lead-routing-for-salesforce' ) . '</strong> ';
		printf(
			/* translators: 1: number of fields, 2: org id, 3: production or sandbox. */
			esc_html__( '%1$d fields, org id %2$s (%3$s).', 'oddeven-lead-routing-for-salesforce' ),
			count( $fields ),
			esc_html( '' !== (string) $w2l['oid'] ? (string) $w2l['oid'] : __( 'not found', 'oddeven-lead-routing-for-salesforce' ) ),
			! empty( $w2l['sandbox'] ) ? esc_html__( 'sandbox', 'oddeven-lead-routing-for-salesforce' ) : esc_html__( 'production', 'oddeven-lead-routing-for-salesforce' )
		);

		if ( array() !== $fixed ) {
			echo ' ';
			printf(
				/* translators: %s: comma separated name=value pairs. */
				esc_html__( 'Fixed values it sends: %s.', 'oddeven-lead-routing-for-salesforce' ),
				esc_html( implode( ', ', array_map( static fn( $name, $value ): string => $name . ' = ' . $value, array_keys( $fixed ), $fixed ) ) )
			);
		}

		echo ' ' . esc_html__( 'The Web-to-Lead CSV pairs each of its fields with the WordPress form by label; check the pairs before importing.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p></div>';
	}

	/**
	 * Why a page could not be analysed, in terms of what to do.
	 *
	 * @param string $code   Error code.
	 * @param string $detail Detail, where one helps.
	 * @return string
	 */
	private function explain( string $code, string $detail ): string {
		switch ( $code ) {
			case 'bad_url':
				return __( 'That is not a public web address this site can fetch. It needs to start with http:// or https://, and it cannot point at a private or local address.', 'oddeven-lead-routing-for-salesforce' );

			case 'unreachable':
				return sprintf(
					/* translators: %s: technical reason. */
					__( 'The page could not be fetched: %s. Check the address opens in a browser, then try again.', 'oddeven-lead-routing-for-salesforce' ),
					$detail
				);

			case 'redirected':
				return sprintf(
					/* translators: %s: URL. */
					__( 'That address redirects to %s. Paste the address it redirects to.', 'oddeven-lead-routing-for-salesforce' ),
					'' !== $detail ? $detail : __( 'another address', 'oddeven-lead-routing-for-salesforce' )
				);

			case 'http_status':
				return sprintf(
					/* translators: %s: HTTP status code. */
					__( 'The page answered with HTTP %s rather than a page. If it needs a login, this cannot read it; publish the form on a public page to analyse it.', 'oddeven-lead-routing-for-salesforce' ),
					$detail
				);

			case 'too_large':
				return __( 'That page is larger than two megabytes of HTML, which is more than a page with a form on it should be. Try the page the form is actually on.', 'oddeven-lead-routing-for-salesforce' );

			case 'no_form':
			default:
				return __( 'No form was found on that page. If the form is loaded by script after the page appears, this cannot see it; if it is on a different page, paste that page\'s address.', 'oddeven-lead-routing-for-salesforce' );
		}
	}

	/**
	 * Why a form that was found cannot be mapped.
	 *
	 * @param string $reason Reason code.
	 * @param string $plugin Plugin name.
	 * @return string
	 */
	private function explain_form( string $reason, string $plugin ): string {
		switch ( $reason ) {
			case 'unsupported_plugin':
				return sprintf(
					/* translators: %s: form plugin name. */
					__( '%s forms are not supported by this plugin. It delivers from Contact Form 7, Formidable Forms, and forms your own code handles.', 'oddeven-lead-routing-for-salesforce' ),
					$plugin
				);

			case 'no_form_id':
				return __( 'The form has no id in its markup, so a feed could not be bound to it.', 'oddeven-lead-routing-for-salesforce' );

			case 'no_fields':
			default:
				return __( 'The form has no fields this plugin could map.', 'oddeven-lead-routing-for-salesforce' );
		}
	}

	/**
	 * Nonced download URL for one form of the held analysis.
	 *
	 * @param int    $index Form index.
	 * @param string $kind  rest for the Confirmed template, w2l for the Web-to-Lead pairing.
	 * @return string
	 */
	private function csv_url( int $index, string $kind = 'rest' ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION_CSV,
					'form'   => $index,
					'kind'   => $kind,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION_CSV
		);
	}

	/**
	 * The one connection's label, when there is exactly one; otherwise empty.
	 *
	 * @return string
	 */
	private function only_connection_label(): string {
		$connections = $this->connections->find_all();

		if ( 1 !== count( $connections ) ) {
			return '';
		}

		$connection = reset( $connections );

		return is_object( $connection ) && method_exists( $connection, 'get_label' ) ? (string) $connection->get_label() : '';
	}

	/**
	 * Hold an analysis for the current user.
	 *
	 * @param array<string, mixed> $analysis The analysis.
	 * @return void
	 */
	private function hold( array $analysis ): void {
		set_transient( self::TRANSIENT . get_current_user_id(), $analysis, 10 * MINUTE_IN_SECONDS );
	}

	/**
	 * The held analysis, if any.
	 *
	 * @return array{url: string, error: string, detail: string, other_site: bool, forms: array<int, array<string, mixed>>, w2l?: array<string, mixed>|null}|null
	 */
	private function held(): ?array {
		$held = get_transient( self::TRANSIENT . get_current_user_id() );

		return is_array( $held ) && isset( $held['forms'], $held['error'] ) ? $held : null;
	}

	/**
	 * Both actions need the right to edit feeds, which is what the CSV is for.
	 *
	 * @return void
	 */
	private function require_capability(): void {
		if ( ! Capabilities::current_user_can( Capabilities::EDIT_FEEDS ) ) {
			wp_die(
				esc_html__( 'You do not have permission to connect forms.', 'oddeven-lead-routing-for-salesforce' ),
				'',
				array( 'response' => 403 )
			);
		}
	}
}
