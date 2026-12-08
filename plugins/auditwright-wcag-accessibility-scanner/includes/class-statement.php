<?php
/**
 * The accessibility statement.
 *
 * Publishing one is a legal expectation under the European Accessibility Act,
 * and it has to say specific things: the standard aimed at, how the site was
 * assessed, when it was last reviewed, and what is still wrong with it.
 *
 * Free generators for this already exist. Every one of them is a form: you type
 * the date, you type the method, you type the barriers, and the document is
 * accurate for exactly one day. A statement that claims a compliance level the
 * site no longer holds is worse than no statement, because it is now a written
 * false claim.
 *
 * Auditwright already knows the date, the method and the barriers. So this
 * generates from the scan rather than from a form, and says out loud when the
 * scan behind it has been superseded.
 *
 * @package Auditwright
 */

namespace Auditwright;

defined( 'ABSPATH' ) || exit;

/**
 * Builds, renders and publishes the statement.
 */
class Statement {

	const PAGE_SLUG = 'auditwright-statement';

	/**
	 * The site meets everything tested, and a human tested the rest.
	 */
	const STATUS_FULL = 'full';

	/**
	 * Some of it conforms. This is the honest answer for almost every site.
	 */
	const STATUS_PARTIAL = 'partial';

	/**
	 * It does not conform, and the owner is saying so.
	 */
	const STATUS_NONE = 'none';

	/**
	 * Stored fields, with their defaults and sanitisers.
	 *
	 * @return array<string,array{default:mixed,sanitize:callable}>
	 */
	public static function fields() {
		return array(
			'auditwright_statement_org'        => array(
				'default'  => get_bloginfo( 'name' ),
				'sanitize' => 'sanitize_text_field',
			),
			'auditwright_statement_contact'    => array(
				'default'  => get_bloginfo( 'admin_email' ),
				'sanitize' => 'sanitize_text_field',
			),
			'auditwright_statement_manual'     => array(
				'default'  => '',
				'sanitize' => 'sanitize_text_field',
			),
			'auditwright_statement_manual_date' => array(
				'default'  => '',
				'sanitize' => 'sanitize_text_field',
			),
			'auditwright_statement_enforcement' => array(
				'default'  => '',
				'sanitize' => 'sanitize_textarea_field',
			),
			'auditwright_statement_status'     => array(
				'default'  => self::STATUS_PARTIAL,
				'sanitize' => 'sanitize_key',
			),
		);
	}

	/**
	 * Hook registration.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 20 );
		add_action( 'admin_post_auditwright_statement_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_auditwright_statement_publish', array( $this, 'handle_publish' ) );
	}

	/**
	 * Submenu under Accessibility.
	 */
	public function add_menu() {
		add_submenu_page(
			Admin::PAGE_SLUG,
			__( 'Accessibility statement', 'auditwright-wcag-accessibility-scanner' ),
			__( 'Statement', 'auditwright-wcag-accessibility-scanner' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * One stored field.
	 *
	 * @param string $key Option name.
	 * @return string
	 */
	public static function get( $key ) {
		$fields = self::fields();

		if ( ! isset( $fields[ $key ] ) ) {
			return '';
		}

		return (string) get_option( $key, $fields[ $key ]['default'] );
	}

	/**
	 * Whether somebody has recorded that manual testing happened.
	 *
	 * This gates the "fully conformant" wording. An automated scan finding
	 * nothing is not conformance, it is the absence of the subset of problems
	 * a machine can see, and letting a plugin declare full conformance off the
	 * back of that would make this the same kind of tool as the overlays.
	 *
	 * @return bool
	 */
	public static function has_manual_testing() {
		return '' !== trim( self::get( 'auditwright_statement_manual' ) );
	}

	/**
	 * Everything the statement needs, from the scan rather than from a form.
	 *
	 * @return array
	 */
	public static function context() {
		$summary  = Database::get_scoped_summary();
		$run_id   = Database::latest_run_id();
		$runs     = Database::get_runs( 1 );
		$run      = $runs ? $runs[0] : null;
		$barriers = Database::get_known_barriers();
		$rules    = Database::get_top_rules();

		$outstanding = Database::outstanding_failures();

		return array(
			'org'          => self::get( 'auditwright_statement_org' ),
			'contact'      => self::get( 'auditwright_statement_contact' ),
			'manual'       => self::get( 'auditwright_statement_manual' ),
			'manual_date'  => self::get( 'auditwright_statement_manual_date' ),
			'enforcement'  => self::get( 'auditwright_statement_enforcement' ),
			'status'       => self::resolved_status( $outstanding ),
			'site_name'    => get_bloginfo( 'name' ),
			'site_url'     => home_url(),
			'run_id'       => $run_id,
			'assessed_on'  => $run && ! empty( $run['started_at'] ) ? $run['started_at'] : '',
			'pages'        => (int) ( $summary['pages'] ?? 0 ),
			'outstanding'  => $outstanding,
			'needs_review' => (int) ( $summary['needs_review'] ?? 0 ),
			'barriers'     => $barriers,
			'rules'        => $rules,
			'has_scan'     => (bool) $run_id,
		);
	}

	/**
	 * The status that may actually be published.
	 *
	 * A stored choice of "fully conformant" is silently downgraded when the
	 * evidence does not support it. Someone can still publish that claim, but
	 * they will have to write it themselves rather than have us print it.
	 *
	 * @param int $outstanding Unresolved automated failures.
	 * @return string
	 */
	public static function resolved_status( $outstanding ) {
		$stored = self::get( 'auditwright_statement_status' );

		if ( self::STATUS_NONE === $stored ) {
			return self::STATUS_NONE;
		}

		if ( self::STATUS_FULL === $stored && 0 === $outstanding && self::has_manual_testing() ) {
			return self::STATUS_FULL;
		}

		return self::STATUS_PARTIAL;
	}

	/**
	 * Whether the full-conformance option can honestly be offered.
	 *
	 * @param int $outstanding Unresolved automated failures.
	 * @return bool
	 */
	public static function may_claim_full( $outstanding ) {
		return 0 === $outstanding && self::has_manual_testing();
	}

	/**
	 * The run the published page was generated from.
	 *
	 * @return int
	 */
	public static function published_run_id() {
		return (int) get_option( 'auditwright_statement_run_id', 0 );
	}

	/**
	 * The page holding the statement, if there is one.
	 *
	 * @return int
	 */
	public static function page_id() {
		$id = (int) get_option( 'auditwright_statement_page_id', 0 );

		if ( $id && 'page' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) ) {
			return $id;
		}

		return 0;
	}

	/**
	 * Whether the published statement is behind the latest scan.
	 *
	 * The entire argument for generating this from scan data rather than a form
	 * is that a statement goes stale. Not saying so would be the same failure
	 * in a different wrapper.
	 *
	 * @return bool
	 */
	public static function is_stale() {
		if ( ! self::page_id() ) {
			return false;
		}

		$published = self::published_run_id();
		$current   = Database::latest_run_id();

		return $published && $current && $published !== $current;
	}

	/**
	 * How the site was assessed, in a sentence somebody can repeat.
	 *
	 * @param array $context Statement context.
	 * @return string
	 */
	public static function method_sentence( $context ) {
		$automated = sprintf(
			/* translators: %d: number of pages tested. */
			_n(
				'Automated testing with axe-core against WCAG 2.2 Level A and AA, covering %d page.',
				'Automated testing with axe-core against WCAG 2.2 Level A and AA, covering %d pages.',
				$context['pages'],
				'auditwright-wcag-accessibility-scanner'
			),
			$context['pages']
		);

		if ( '' === trim( (string) $context['manual'] ) ) {
			return $automated . ' ' . __( 'No manual testing has been recorded.', 'auditwright-wcag-accessibility-scanner' );
		}

		return $automated . ' ' . $context['manual'];
	}

	/**
	 * The statement itself.
	 *
	 * Returned as HTML because that is what goes on the page. Plain, semantic,
	 * unstyled: it inherits the site's own typography, and a statement about
	 * accessibility that shipped its own broken markup would be embarrassing.
	 *
	 * @param array $context Statement context.
	 * @return string
	 */
	public static function render_html( $context ) {
		$out = array();

		$statuses = array(
			self::STATUS_FULL    => __( 'fully conformant', 'auditwright-wcag-accessibility-scanner' ),
			self::STATUS_PARTIAL => __( 'partially conformant', 'auditwright-wcag-accessibility-scanner' ),
			self::STATUS_NONE    => __( 'non-conformant', 'auditwright-wcag-accessibility-scanner' ),
		);

		$out[] = '<h2>' . esc_html__( 'Accessibility statement', 'auditwright-wcag-accessibility-scanner' ) . '</h2>';

		$out[] = '<p>' . sprintf(
			/* translators: 1: organisation name, 2: site name. */
			esc_html__( '%1$s is committed to making %2$s accessible, in line with the Web Content Accessibility Guidelines (WCAG) 2.2 Level AA. EN 301 549 incorporates WCAG at this level.', 'auditwright-wcag-accessibility-scanner' ),
			'<strong>' . esc_html( $context['org'] ) . '</strong>',
			esc_html( $context['site_name'] )
		) . '</p>';

		$out[] = '<h3>' . esc_html__( 'Conformance status', 'auditwright-wcag-accessibility-scanner' ) . '</h3>';

		$out[] = '<p>' . sprintf(
			/* translators: 1: site name, 2: conformance status. */
			esc_html__( '%1$s is %2$s with WCAG 2.2 Level AA.', 'auditwright-wcag-accessibility-scanner' ),
			esc_html( $context['site_name'] ),
			'<strong>' . esc_html( $statuses[ $context['status'] ] ) . '</strong>'
		) . '</p>';

		if ( self::STATUS_PARTIAL === $context['status'] ) {
			$out[] = '<p>' . esc_html__( 'Partially conformant means some parts of the site do not fully meet the standard. Those parts are listed below.', 'auditwright-wcag-accessibility-scanner' ) . '</p>';
		}

		$out[] = '<h3>' . esc_html__( 'How this site was assessed', 'auditwright-wcag-accessibility-scanner' ) . '</h3>';
		$out[] = '<p>' . esc_html( self::method_sentence( $context ) ) . '</p>';

		if ( $context['assessed_on'] ) {
			$out[] = '<p>' . sprintf(
				/* translators: %s: date of the most recent review. */
				esc_html__( 'Most recent review: %s.', 'auditwright-wcag-accessibility-scanner' ),
				'<strong>' . esc_html( mysql2date( get_option( 'date_format' ), $context['assessed_on'] ) ) . '</strong>'
			) . '</p>';
		}

		if ( '' === trim( (string) $context['manual'] ) ) {
			$out[] = '<p>' . esc_html__( 'Automated testing cannot detect every accessibility problem. Some success criteria require human judgement and testing with assistive technology, and this assessment does not cover those.', 'auditwright-wcag-accessibility-scanner' ) . '</p>';
		}

		$out[] = '<h3>' . esc_html__( 'Known barriers', 'auditwright-wcag-accessibility-scanner' ) . '</h3>';

		$has_barriers = ! empty( $context['barriers'] ) || $context['outstanding'] > 0;

		if ( ! $has_barriers ) {
			$out[] = '<p>' . esc_html__( 'Automated testing found no outstanding failures at the most recent review. This does not mean the site is free of accessibility barriers.', 'auditwright-wcag-accessibility-scanner' ) . '</p>';
		} else {
			$out[] = '<p>' . esc_html__( 'We know about the following problems and are working on them.', 'auditwright-wcag-accessibility-scanner' ) . '</p>';
			$out[] = '<ul>';

			foreach ( $context['barriers'] as $barrier ) {
				$line = esc_html( (string) $barrier['help'] );

				$page = get_the_title( (int) $barrier['post_id'] );
				if ( $page ) {
					/* translators: %s: page title. */
					$line .= ' ' . sprintf( esc_html__( '(on %s)', 'auditwright-wcag-accessibility-scanner' ), esc_html( $page ) );
				}

				if ( '' !== trim( (string) $barrier['note'] ) ) {
					$line .= ' &mdash; ' . esc_html( (string) $barrier['note'] );
				}

				$out[] = '<li>' . $line . '</li>';
			}

			foreach ( array_slice( $context['rules'], 0, 15 ) as $rule ) {
				$out[] = '<li>' . sprintf(
					/* translators: 1: description of the problem, 2: number of pages affected. */
					esc_html__( '%1$s (affecting %2$d pages)', 'auditwright-wcag-accessibility-scanner' ),
					esc_html( (string) $rule['help'] ),
					(int) $rule['pages']
				) . '</li>';
			}

			$out[] = '</ul>';
		}

		if ( $context['needs_review'] > 0 ) {
			$out[] = '<p>' . sprintf(
				/* translators: %d: number of findings needing manual review. */
				esc_html( _n(
					'A further %d finding could not be decided automatically and is awaiting manual review.',
					'A further %d findings could not be decided automatically and are awaiting manual review.',
					$context['needs_review'],
					'auditwright-wcag-accessibility-scanner'
				) ),
				$context['needs_review']
			) . '</p>';
		}

		$out[] = '<h3>' . esc_html__( 'Feedback', 'auditwright-wcag-accessibility-scanner' ) . '</h3>';

		$out[] = '<p>' . sprintf(
			/* translators: %s: contact detail. */
			esc_html__( 'If you find an accessibility barrier on this site, please tell us: %s. We aim to respond within five working days.', 'auditwright-wcag-accessibility-scanner' ),
			self::contact_link( $context['contact'] )
		) . '</p>';

		if ( '' !== trim( (string) $context['enforcement'] ) ) {
			$out[] = '<h3>' . esc_html__( 'If you are not satisfied with our response', 'auditwright-wcag-accessibility-scanner' ) . '</h3>';
			$out[] = wpautop( esc_html( $context['enforcement'] ) );
		}

		$out[] = '<p><em>' . sprintf(
			/* translators: %s: date the statement was prepared. */
			esc_html__( 'This statement was prepared on %s.', 'auditwright-wcag-accessibility-scanner' ),
			esc_html( date_i18n( get_option( 'date_format' ) ) )
		) . '</em></p>';

		return implode( "\n\n", $out );
	}

	/**
	 * A contact detail as a link where that makes sense.
	 *
	 * @param string $contact Email address or URL.
	 * @return string
	 */
	private static function contact_link( $contact ) {
		$contact = trim( (string) $contact );

		if ( is_email( $contact ) ) {
			return '<a href="mailto:' . esc_attr( antispambot( $contact ) ) . '">' . esc_html( antispambot( $contact ) ) . '</a>';
		}

		if ( 0 === strpos( $contact, 'http' ) ) {
			return '<a href="' . esc_url( $contact ) . '">' . esc_html( $contact ) . '</a>';
		}

		return esc_html( $contact );
	}

	/**
	 * Save the fields.
	 */
	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'auditwright-wcag-accessibility-scanner' ) );
		}

		check_admin_referer( 'auditwright_statement' );

		foreach ( self::fields() as $key => $field ) {
			$raw = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			update_option( $key, call_user_func( $field['sanitize'], $raw ) );
		}

		wp_safe_redirect( add_query_arg( 'notice', 'saved', admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) );
		exit;
	}

	/**
	 * Put the statement on a page, or bring an existing one up to date.
	 */
	public function handle_publish() {
		if ( ! current_user_can( 'publish_pages' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'auditwright-wcag-accessibility-scanner' ) );
		}

		check_admin_referer( 'auditwright_statement_publish' );

		$context = self::context();

		if ( ! $context['has_scan'] ) {
			wp_safe_redirect( add_query_arg( 'notice', 'no-scan', admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) );
			exit;
		}

		$content = self::render_html( $context );
		$page_id = self::page_id();

		if ( $page_id ) {
			wp_update_post(
				array(
					'ID'           => $page_id,
					'post_content' => $content,
				)
			);
			$notice = 'updated';
		} else {
			$page_id = wp_insert_post(
				array(
					'post_type'    => 'page',
					// Created as a draft. Publishing a legal statement about
					// somebody's site is their decision, not a side effect of
					// clicking a button in a plugin.
					'post_status'  => 'draft',
					'post_title'   => __( 'Accessibility statement', 'auditwright-wcag-accessibility-scanner' ),
					'post_content' => $content,
				)
			);

			if ( is_wp_error( $page_id ) || ! $page_id ) {
				wp_safe_redirect( add_query_arg( 'notice', 'page-failed', admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) );
				exit;
			}

			update_option( 'auditwright_statement_page_id', (int) $page_id );
			$notice = 'created';
		}

		update_option( 'auditwright_statement_run_id', (int) $context['run_id'] );
		update_option( 'auditwright_statement_generated_at', current_time( 'mysql' ) );

		wp_safe_redirect( add_query_arg( 'notice', $notice, admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) );
		exit;
	}

	/**
	 * The screen.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$context = self::context();
		$page_id = self::page_id();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';

		require AUDITWRIGHT_DIR . 'views/statement.php';
	}
}
