<?php
defined('ABSPATH') || die();

/** @var string $message */
/** @var bool $submitted */
?>
<?php get_header(); ?>
<main id="primary" class="site-main">
    <div class="wui lsd-auth-wrapper">
        <div class="lsd-auth-form-container">
            <div class="lsd-fe-box-white lsd-native-flow">
                <h1 class="lsd-fe-title"><?php esc_html_e('Request account deletion', 'listdom'); ?></h1>
                <p class="lsd-fe-description"><?php esc_html_e('Enter the email address associated with your account. You will receive a confirmation email. After you confirm, an administrator will review and complete the erasure request. Your account and listings remain available until that process finishes. Records that must be retained for legal or financial reasons may remain.', 'listdom'); ?></p>
                <?php if ($message): ?>
                    <div class="lsd-alert <?php echo $submitted ? 'lsd-success' : 'lsd-error'; ?>" role="status" aria-live="polite"><?php echo esc_html($message); ?></div>
                <?php endif; ?>
                <?php if (!$submitted): ?>
                    <form class="lsd-deletion-request-form lsd-native-flow" method="post" action="<?php echo esc_url(add_query_arg('listdom_delete_account', '1', home_url('/'))); ?>">
                        <?php wp_nonce_field('lsd_deletion_web'); ?>
                        <div class="form-group">
                            <?php
                            echo LSD_Form::label(['for' => 'lsd-deletion-email', 'title' => esc_html__('Account email', 'listdom'), 'class' => 'lsd-fields-label']);
                            echo LSD_Form::input([
                                'id' => 'lsd-deletion-email',
                                'name' => 'email',
                                'class' => 'lsd-fe-input',
                                'value' => sanitize_email(LSD_Security_Account::input('email')),
                                'attributes' => ['autocomplete' => 'email'],
                                'required' => true,
                            ], 'email');
                            ?>
                        </div>
                        <div class="form-group">
                            <?php echo LSD_Form::submit(['class' => 'lsd-general-button', 'label' => esc_html__('Request deletion', 'listdom')]); ?>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>
<?php get_footer(); ?>
