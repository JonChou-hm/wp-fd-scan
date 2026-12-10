<?php

declare(strict_types=1);

namespace MailerPress\Actions\Pages;

\defined('ABSPATH') || exit;

use DI\DependencyException;
use DI\NotFoundException;
use MailerPress\Core\Attributes\Action;
use MailerPress\Core\Attributes\Filter;
use MailerPress\Core\Kernel;
use MailerPress\Core\TemplateRenderer;
use MailerPress\Models\Contacts;
use MailerPress\Services\InactiveContactManager;
use MailerPress\Services\ManageSubscriptionLink;
use MailerPress\Services\MyListsChangeRequest;

class Pages
{
    public const ACTION_CONFIRM = 'confirm';
    public const ACTION_CONFIRM_UNSUBSCRIBE = 'confirm_unsubscribe';
    public const ACTION_MANAGE = 'manage';
    public const ACTION_REENGAGEMENT_CONFIRM = 'reengagement_confirm';
    public const ACTION_UNSUBSCRIBE = 'unsubscribe';

    private Contacts $contacts;

	private static array $reengagement_results = [];

    public function __construct(Contacts $contacts)
    {
        $this->contacts = $contacts;
    }

	private ?array $confirmation = null;

	/** Resolve once because the title, shortcode and redirect share the same request. */
	private function confirmation(): array
    {
		if ( null !== $this->confirmation ) {
			return $this->confirmation;
        }

		$cid = sanitize_text_field( wp_unslash( $_GET['cid'] ?? '' ) );
		$contact = '' !== $cid ? $this->contacts->getByAccessToken( $cid ) : null;
		$isChange = isset( $_GET[MyListsChangeRequest::QUERY_ARG] );
		$token = sanitize_text_field( wp_unslash( $_GET[$isChange ? MyListsChangeRequest::QUERY_ARG : 'data'] ?? '' ) );
		$choices = $contact && $isChange ? MyListsChangeRequest::choices( $contact, $token ) : [];
		$legacy = ! $isChange && $contact && 'pending' === $contact->subscription_status
			&& '' !== $token && hash_equals( (string) $contact->unsubscribe_token, $token );
		$this->confirmation = [ 'state' => 'invalid' ];
		if ( ! $choices && ! $legacy ) {
			// Reopening a used link, or refreshing after the POST, shows the success page again.
			$alreadyConfirmed = $contact && ($isChange
				? MyListsChangeRequest::isConfirmed( $contact, $token )
				: '' !== $token && 'subscribed' === $contact->subscription_status);
			if ( $alreadyConfirmed ) {
				$this->confirmation = [ 'state' => 'confirmed', 'contact' => $contact ];
			}
			return $this->confirmation;
        }

		$nonceAction = 'mailerpress_confirm_' . hash( 'sha256', $cid . ':' . $token );
		if ( 'POST' !== ($_SERVER['REQUEST_METHOD'] ?? 'GET') ) {
			return $this->confirmation = [
				'state' => 'review',
				'choices' => $legacy ? [ 'signup' => '' ] : array_map(
					static fn( array $request ): string => MyListsChangeRequest::describe( $request, 'subscribed' === $contact->subscription_status ),
					$choices
				),
				'nonce_action' => $nonceAction,
				'button' => 'subscribed' === $contact->subscription_status
					? __( 'Confirm these changes', 'mailerpress' )
					: __( 'Confirm subscription', 'mailerpress' ),
			];
		}
		$choice = sanitize_text_field( wp_unslash( $_POST['mailerpress_choice'] ?? '' ) );
		$nonce = sanitize_text_field( wp_unslash( $_POST['mailerpress_confirm_nonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, $nonceAction . $choice ) ) {
			return $this->confirmation;
		}
		$confirmed = $isChange
			? MyListsChangeRequest::confirm( $contact, $token, $choice )
			: $this->contacts->subscribe( (string) $contact->contact_id, $token );
		if ( $confirmed ) {
			$this->confirmation = [ 'state' => 'confirmed', 'contact' => $contact ];
		}
		return $this->confirmation;
    }

    #[Action('init')]
    public function shortcodes(): void
    {
        add_shortcode('mailerpress_pages', [$this, 'renderMailerpressShortcode']);
    }

    public function render($atts): bool|string
    {
        if (!isset($_GET['contact_id'])) {
            return esc_html__('The unsubscribe link is invalid.', 'mailerpress');
        }

        $contactId = absint(wp_unslash($_GET['contact_id']));
        if ($contactId === 0) {
            return esc_html__('The unsubscribe link is invalid.', 'mailerpress');
        }

        $contact = $this->contacts->get($contactId);

        ob_start();

        $theme_template = locate_template('unsubscribe-template.php');

        if ($theme_template) {
            // Load the theme's unsubscribe template
            include $theme_template;
        } else {
            if (file_exists(Kernel::$config['root'] . '/src/Templates/unsubscribe.php')) {
                include Kernel::$config['root'] . '/src/Templates/unsubscribe.php';
            }
        }

        return ob_get_clean();
    }

    /**
     * @throws DependencyException
     * @throws NotFoundException
     * @throws \Exception
     */
    #[Filter('the_title')]
    public function pageTitle($pageTitle)
    {
        global $post;
        if (
            empty($_GET['action'])
            || !isset($post)
            || $post->post_type !== Kernel::getContainer()->get('cpt-page-slug')
            || $pageTitle !== single_post_title('', false)
        ) {
            return $pageTitle;
        }

        $pageTitle = $this->getPageTitle(sanitize_text_field(wp_unslash($_GET['action'])));

        return $pageTitle;
    }

    /**
     * @throws DependencyException
     * @throws NotFoundException
     * @throws \Exception
     */
    //    #[Filter('wp_title', scope: 'front', priority: 10, acceptedArgs: 3)]
    //    public function wpTitle($title, $separator, $separatorLocation = 'right')
    //    {
    //        global $post;
    //        if (
    //            $post->post_type === Kernel::getContainer()->get('cpt-page-slug')
    //            && (!empty($_GET['data']) || null !== $this->contacts->getContactByToken(sanitize_text_field(wp_unslash($_GET['data']))))
    //        ) {
    //            return implode('coucou', " {$separator} ");
    //        }
    //    }

    public function renderMailerpressShortcode($atts): string
    {
        // Parse shortcode attributes
        $atts = shortcode_atts([
            'redirect_url' => '',
            'after_unsubscribe_url' => '',
            'confirm_title' => '',
        ], $atts, 'mailerpress_pages');

        $renderer = TemplateRenderer::getInstance(
            Kernel::$config['root'] . '/templates'
        );

        $action = isset($_GET['action']) ? sanitize_text_field(wp_unslash($_GET['action'])) : '';
        $content = '';

        $is_preview = $this->isBuilderPreview();

        switch ($action) {
            case self::ACTION_CONFIRM:
                if ( $is_preview ) {
                    $content = $renderer->render('double-option-confirmation', [
                        'contact' => null,
                        'title'   => ! empty( $atts['confirm_title'] )
                            ? esc_html( $atts['confirm_title'] )
                            : esc_html__( 'We have added you to our list. You will receive our next newsletter.', 'mailerpress' ),
                    ]);
                    break;
                }
				$confirmation = $this->confirmation();
				if ( 'review' === $confirmation['state'] ) {
                    $content = $renderer->render('double-option-confirmation', [
						'title' => __( 'Please confirm your subscription.', 'mailerpress' ),
						'confirmation' => $confirmation,
                    ]);
				} elseif ( 'invalid' === $confirmation['state'] ) {
                    $content = $renderer->render('double-option-confirmation', [
                        'contact' => null,
                        'title' => esc_html__('This confirmation link is invalid or has expired.', 'mailerpress'),
                    ]);
				} else {
					$contact = $confirmation['contact'];
                    $content = $renderer->render('double-option-confirmation', [
                        'contact' => $contact,
                        'title' => !empty($atts['confirm_title'])
                            ? esc_html($atts['confirm_title'])
                            : esc_html__(
                                'We have added you to our list. You will receive our next newsletter.',
                                'mailerpress'
                            ),
                    ]);
                }
                break;

            case self::ACTION_REENGAGEMENT_CONFIRM:
                if ($is_preview) {
                    $content = $renderer->render('double-option-confirmation', [
                        'contact' => null,
                        'title' => esc_html__('Your subscription has been confirmed.', 'mailerpress'),
                    ]);
                    break;
                }

                $contact = $this->getReengagementContact();

                $content = $renderer->render('double-option-confirmation', [
                    'contact' => $contact,
                    'title' => null !== $contact
                        ? esc_html__('Your subscription has been confirmed.', 'mailerpress')
                        : esc_html__('This re-engagement link is invalid or has expired.', 'mailerpress'),
                ]);
                break;

            case self::ACTION_MANAGE:
                $linkParams = ManageSubscriptionLink::params($_GET);
                if ( ! $is_preview ) {
                    $contact = '' !== $linkParams['cid'] ? $this->contacts->getByAccessToken($linkParams['cid']) : null;

                    // The page shows personal data: only a signed, unexpired link opens it.
                    if (
                        null === $contact
                        || ManageSubscriptionLink::VALID !== ManageSubscriptionLink::check($linkParams['cid'], $linkParams['exp'], $linkParams['sig'])
                    ) {
                        $content = $renderer->render('manage-subscription-expired', [
                            'linkParams' => $linkParams,
                            'notice' => isset($_GET['mp_notice']) ? sanitize_key(wp_unslash($_GET['mp_notice'])) : '',
                            'ttlDays' => max(1, (int) round(ManageSubscriptionLink::ttl() / DAY_IN_SECONDS)),
                        ]);
                        break;
                    }
                } else {
                    $admin_email = get_option('admin_email');
                    $user = get_user_by('email', $admin_email);

                    $contact = new \stdClass();
                    $contact->email = $admin_email;
                    $contact->first_name = get_user_meta($user->ID, 'first_name', true) ?? '';
                    $contact->last_name = get_user_meta($user->ID, 'last_name', true) ?? '';
                    $contact->subscription_status = 'unsubscribed';
                }
                $defaultSettings = get_option('mailerpress_default_settings', []);
                if (is_string($defaultSettings)) {
                    $defaultSettings = json_decode($defaultSettings, true) ?: [];
                }
                $disableListManagement = wp_validate_boolean($defaultSettings['disableListManagement'] ?? false);

                $content = $renderer->render('manage-subscription', [
                    'contact' => $contact,
                    'linkParams' => $linkParams,
                    'disableListManagement' => $disableListManagement,
                ]);
                break;

            case self::ACTION_UNSUBSCRIBE:
                if ( $is_preview ) {
                    $content = $renderer->render('double-option-confirmation', [
                        'contact' => null,
                        'title'   => esc_html__( 'You have successfully unsubscribed from our emails.', 'mailerpress' ),
                    ]);
                    break;
                }
                $contact = isset($_GET['data']) ? $this->contacts->getContactByToken(sanitize_text_field(wp_unslash($_GET['data']))) : null;
                $batchId = !empty($_GET['batchId']) ? sanitize_text_field(wp_unslash($_GET['batchId'])) : null;
                if ($contact) {
                    $this->contacts->unsubscribe($contact->contact_id, $batchId);
                    do_action('mailerpress_contact_unsubscribed', (int) $contact->contact_id);
                }
                do_action('mailerpress_unsubscribe');

                $content = $renderer->render('double-option-confirmation', [
                    'contact' => $contact,
                    'title' => esc_html__('You have successfully unsubscribed from our emails.', 'mailerpress'),
                ]);
                break;

            case self::ACTION_CONFIRM_UNSUBSCRIBE:
                if ( ! $is_preview ) {
                    // Build unsubscribe URL with query parameters
                    $unsubscribe_params = [
                        'action' => 'unsubscribe',
                    ];

                    if (isset($_GET['data'])) {
                        $unsubscribe_params['data'] = sanitize_text_field(wp_unslash($_GET['data']));
                    }
                    if (isset($_GET['batchId'])) {
                        $unsubscribe_params['batchId'] = sanitize_text_field(wp_unslash($_GET['batchId']));
                    }

                    // Add after_unsubscribe_url as query parameter if provided
                    if (!empty($atts['after_unsubscribe_url'])) {
                        $unsubscribe_params['after_unsubscribe_url'] = urlencode($atts['after_unsubscribe_url']);
                    }

                    $unsubscribe_url = add_query_arg($unsubscribe_params, mailerpress_get_page('unsub_page'));

                    $content = $renderer->render('confirm-unsubscribe-template', [
                        'title' => esc_html__('Just click this link to unsubscribe from our emails.', 'mailerpress'),
                        'email' => 'john.doe@example.com', // Replace with actual logic
                        'unsubscribe_url' => $unsubscribe_url,
                    ]);
                } else {
                    // Build unsubscribe URL for preview
                    $unsubscribe_params = [
                        'action' => 'unsubscribe',
                    ];

                    // Add after_unsubscribe_url as query parameter if provided
                    if (!empty($atts['after_unsubscribe_url'])) {
                        $unsubscribe_params['after_unsubscribe_url'] = urlencode($atts['after_unsubscribe_url']);
                    }

                    $unsubscribe_url = add_query_arg($unsubscribe_params, mailerpress_get_page('unsub_page'));

                    $content = $renderer->render('confirm-unsubscribe-template', [
                        'title' => esc_html__('Just click this link to unsubscribe from our emails.', 'mailerpress'),
                        'email' => 'john.doe@example.com', // Replace with actual logic
                        'unsubscribe_url' => $unsubscribe_url,
                    ]);
                }
                break;

            default:
                if ( $is_preview ) {
                    $content = $this->renderPreviewDashboard( get_permalink() );
                }
                break;
        }

        return (string) apply_filters('mailerpress_pages_rendered_content', $content, [
            'action' => $action,
            'atts' => $atts,
            'is_preview' => $is_preview,
        ]);
    }

    /**
     * Returns true when any known page-builder preview/edit mode is active.
     *
     * Supported builders:
     *  - Gutenberg / WordPress core  : is_preview() or ?preview=true
     *  - Manual override             : ?mp_preview=1
     *  - Elementor                   : ?elementor-preview=<post_id>
     *  - Bricks Builder              : ?bricks=run
     *  - Divi Visual Builder         : ?et_fb=1
     *
     * The preview fills the pages with site data (admin email, list names), so it is
     * reserved to logged-in users who can edit content. Visitors get the normal pages.
     */
    private function isBuilderPreview(): bool
    {
        if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
            return false;
        }

        return is_preview()
            || ! empty( $_GET['mp_preview'] )
            || ! empty( $_GET['elementor-preview'] )
            || ( isset( $_GET['bricks'] ) && 'run' === $_GET['bricks'] )
            || ! empty( $_GET['et_fb'] );
    }

    private function renderPreviewDashboard( string $base_url ): string
    {
        $actions = [
            self::ACTION_CONFIRM             => esc_html__( 'Subscription confirmed', 'mailerpress' ),
            self::ACTION_UNSUBSCRIBE         => esc_html__( 'Unsubscribed', 'mailerpress' ),
            self::ACTION_CONFIRM_UNSUBSCRIBE => esc_html__( 'Confirm unsubscribe', 'mailerpress' ),
            self::ACTION_MANAGE              => esc_html__( 'Manage subscription', 'mailerpress' ),
        ];

        $items = '';
        foreach ( $actions as $action_key => $label ) {
            $url    = esc_url( add_query_arg( [ 'action' => $action_key, 'mp_preview' => '1' ], $base_url ) );
            $items .= sprintf(
                '<li><a href="%s">%s</a></li>',
                $url,
                esc_html( $label )
            );
        }

        return sprintf(
            '<div class="mailerpress-shortcode-preview-notice" style="border:1px solid #c3c4c7;border-left:4px solid #72aee6;padding:16px 20px;background:#fff;font-family:sans-serif;">'
            . '<p style="margin:0 0 8px;font-weight:600;">%s</p>'
            . '<p style="margin:0 0 12px;color:#50575e;">%s</p>'
            . '<ul style="margin:0;padding-left:20px;">%s</ul>'
            . '</div>',
            esc_html__( 'MailerPress Dynamic Page — Preview mode', 'mailerpress' ),
            esc_html__( 'This shortcode renders different content depending on the URL parameters sent in email links. Click a state below to preview it:', 'mailerpress' ),
            $items
        );
    }


    #[Filter('document_title_parts', priority: 10, acceptedArgs: 1)]
    public function setWindowTitleParts($meta = [])
    {
        global $post;

        if (empty($post)) {
            return $meta;
        }

		if ( self::ACTION_CONFIRM === ($_GET['action'] ?? '') && (
			$post->post_type === Kernel::getContainer()->get( 'cpt-page-slug' ) ||
			has_shortcode( $post->post_content, 'mailerpress_pages' )
		) ) {
			$meta['title'] = $this->getPageTitle( self::ACTION_CONFIRM );
			return $meta;
		}

        if (
            $post->post_type === Kernel::getContainer()->get('cpt-page-slug')
            && (!empty($_GET['data']) && null !== $this->contacts->getContactByToken(sanitize_text_field(wp_unslash($_GET['data']))))
            && (!empty($_GET['cid']) && null !== $this->contacts->get((int)wp_unslash($_GET['cid'])))
        ) {
            if (!empty($_GET['action'])) {
                $meta['title'] = $this->getPageTitle(sanitize_text_field(wp_unslash($_GET['action'])));
            }
        }

        return $meta;
    }

    #[Action('template_redirect', priority: 5)]
    public function handleEarlyRedirects(): void
    {
        global $post;

        if ( empty( $post ) ) {
            return;
        }

        if (
            $post->post_type !== Kernel::getContainer()->get( 'cpt-page-slug' ) &&
            ! has_shortcode( $post->post_content, 'mailerpress_pages' )
        ) {
            return;
        }

        if ( $this->isBuilderPreview() ) {
            return;
        }

        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';

        if ( '' === $action ) {
            return;
        }

		if ( in_array( $action, [ self::ACTION_MANAGE, self::ACTION_CONFIRM ], true ) ) {
            if ( ! defined( 'DONOTCACHEPAGE' ) ) {
                define( 'DONOTCACHEPAGE', true );
            }

            nocache_headers();
        }

        $atts = $this->getShortcodeAttributesFromContent( $post->post_content );

        switch ( $action ) {
            case self::ACTION_CONFIRM:
                $redirect_url      = '';
                $confirmation_data = mailerpress_get_signup_confirmation_option();
                if ( $confirmation_data && ! empty( $confirmation_data['confirmRedirectUrl'] ) ) {
                    $redirect_url = $confirmation_data['confirmRedirectUrl'];
                    if ( is_numeric( $redirect_url ) ) {
                        $redirect_url = get_permalink( (int) $redirect_url );
                    }
                }

                if ( ! empty( $atts['redirect_url'] ) ) {
                    $redirect_url = $atts['redirect_url'];
                }

                if ( ! empty( $redirect_url ) ) {
					if ( 'confirmed' !== $this->confirmation()['state'] ) {
                        // Let the page explain that the link is no longer valid.
                        break;
                    }
                    wp_redirect( esc_url_raw( $redirect_url ) );
                    exit;
                }
                break;

            case self::ACTION_UNSUBSCRIBE:
                $after_unsubscribe_url = ! empty( $atts['after_unsubscribe_url'] ) ? $atts['after_unsubscribe_url'] : '';

                if ( ! empty( $after_unsubscribe_url ) ) {
                    $contact = isset( $_GET['data'] ) ? $this->contacts->getContactByToken( sanitize_text_field( wp_unslash( $_GET['data'] ) ) ) : null;
                    $batchId = ! empty( $_GET['batchId'] ) ? sanitize_text_field( wp_unslash( $_GET['batchId'] ) ) : null;
                    if ( $contact ) {
                        $this->contacts->unsubscribe( $contact->contact_id, $batchId );
                        do_action( 'mailerpress_contact_unsubscribed', (int) $contact->contact_id );
                    }
                    do_action( 'mailerpress_unsubscribe' );
                    wp_redirect( esc_url_raw( $after_unsubscribe_url ) );
                    exit;
                }
                break;

            case self::ACTION_CONFIRM_UNSUBSCRIBE:
                if ( ! empty( $atts['redirect_url'] ) ) {
                    wp_redirect( esc_url_raw( $atts['redirect_url'] ) );
                    exit;
                }
                break;
        }
    }

    private function getShortcodeAttributesFromContent( string $content ): array
    {
        $defaults = [
            'redirect_url'         => '',
            'after_unsubscribe_url' => '',
            'confirm_title'        => '',
        ];

        $pattern = get_shortcode_regex( [ 'mailerpress_pages' ] );
        if ( preg_match( "/$pattern/s", $content, $matches ) ) {
            $parsed = shortcode_parse_atts( $matches[3] );
            if ( ! is_array( $parsed ) ) {
                $parsed = [];
            }

            return shortcode_atts( $defaults, $parsed, 'mailerpress_pages' );
        }

        return $defaults;
    }

    #[Action('template_redirect', priority: 10)]
    public function redirectTo404(): void
    {
        global $post, $wp_query;

        if (empty($post)) {
            return;
        }

        if (
            (
                $post->post_type === Kernel::getContainer()->get('cpt-page-slug') ||
                has_shortcode($post->post_content, 'mailerpress_pages')
            )
        ) {
            if (
                isset($_GET['action']) &&
                $_GET['action'] === 'confirm_unsubscribe' &&
                ! $this->isBuilderPreview() && // only validate if not a preview
                (
                    empty($_GET['cid']) ||
                    empty($_GET['data'])
                )
            ) {
                $wp_query->set_404();
                status_header(404);
                nocache_headers();

                $template_404 = get_query_template( '404' );
                if ( $template_404 ) {
                    include $template_404;
                }
                exit;
            }
        }


        if ((
            $post->post_type === Kernel::getContainer()->get('cpt-page-slug') ||
            has_shortcode($post->post_content, 'mailerpress_pages')
        )) {
            if ( ! empty( $_GET['action'] ) && $_GET['action'] === 'manage' && empty( $_GET['cid'] ) && ! $this->isBuilderPreview() ) {
                $wp_query->set_404();
                status_header(404);
                nocache_headers();

                $template_404 = get_query_template( '404' );
                if ( $template_404 ) {
                    include $template_404;
                }
                exit;
            }
        }

        if (
            (
                $post->post_type === Kernel::getContainer()->get('cpt-page-slug') ||
                has_shortcode($post->post_content, 'mailerpress_pages')
            )
            && (
                (!empty($_GET['data']) && null === $this->contacts->getContactByToken(sanitize_text_field(wp_unslash($_GET['data']))))
                || (!empty($_GET['cid']) && null === $this->contacts->getByAccessToken(sanitize_text_field(wp_unslash($_GET['cid']))))
            )
        ) {
            $wp_query->set_404();
            status_header(404);
            nocache_headers();

            $template_404 = get_query_template( '404' );
            if ( $template_404 ) {
                include $template_404;
            }
            exit;
        }
    }


    #[Action('wp_head')]
    public function wp_head(): void
    {
        global $post;

        if (empty($post)) {
            return;
        }

        if (
            $post->post_type === Kernel::getContainer()->get('cpt-page-slug')
            && (!empty($_GET['data']) && null !== $this->contacts->getContactByToken(sanitize_text_field(wp_unslash($_GET['data']))))
            && (!empty($_GET['cid']) && null !== $this->contacts->get((int)wp_unslash($_GET['cid'])))
        ) {
            remove_action('wp_head', 'noindex', 1);
            echo '<meta name="robots" content="noindex,nofollow">';
        }
    }

    private function getPageTitle(mixed $action)
    {
        $pageTitle = '';
        if (!empty($action)) {
            switch ($action) {
                case self::ACTION_CONFIRM:
					$state = $this->isBuilderPreview() ? 'confirmed' : $this->confirmation()['state'];
					$pageTitle = match ( $state ) {
						'confirmed' => esc_html__( 'You have successfully subscribed.', 'mailerpress' ),
						'review' => esc_html__( 'Confirm your subscription.', 'mailerpress' ),
						default => esc_html__( 'This confirmation link is invalid or has expired.', 'mailerpress' ),
					};

                    break;

                case self::ACTION_REENGAGEMENT_CONFIRM:
                    $pageTitle = $this->isBuilderPreview() || null !== $this->getReengagementContact()
                        ? esc_html__('Your subscription has been confirmed.', 'mailerpress')
                        : esc_html__('This re-engagement link is invalid or has expired.', 'mailerpress');

                    break;

                case self::ACTION_UNSUBSCRIBE:
                    $pageTitle = esc_html__('You have successfully unsubscribed.', 'mailerpress');

                    break;

                case self::ACTION_CONFIRM_UNSUBSCRIBE:
                    $pageTitle = esc_html__('Confirm your unsubscribe request.', 'mailerpress');

                    break;

                case self::ACTION_MANAGE:
                    $pageTitle = esc_html__('Manage your email subscription.', 'mailerpress');

                    break;
            }
        }

        return $pageTitle;
    }

	private function getReengagementContact(): ?object
	{
		if ( empty( $_GET['cid'] ) || empty( $_GET['token'] ) ) {
			return null;
		}

		$cid   = sanitize_text_field( wp_unslash( $_GET['cid'] ) );
		$token = sanitize_text_field( wp_unslash( $_GET['token'] ) );
		$key   = hash( 'sha256', $cid . "\0" . $token );

		if ( ! array_key_exists( $key, self::$reengagement_results ) ) {
			self::$reengagement_results[ $key ] = ( new InactiveContactManager() )->confirmReengagement(
				$cid,
				$token
			);
		}

		return self::$reengagement_results[ $key ];
	}
}
