<?php
defined('ABSPATH') || die();
$connections = array_column(LSD_Auth_Store::identities($user->ID), null, 'provider');
$connection_context = ['inline_connections' => true] + LSD_Auth::context();
$connection_view = LSD_Auth_State::read('view', LSD_Security_Account::input('lsd_auth_flow', $_GET));
if (empty($connection_view['context']['inline_connections'])) $connection_view = [];
$message = $connection_view['message'] ?? '';
?>
<div id="lsd-account-connections">
    <?php if ($message !== ''): ?>
        <div class="lsd-alert <?php echo !empty($connection_view['error']) ? 'lsd-error' : 'lsd-success'; ?>" role="<?php echo !empty($connection_view['error']) ? 'alert' : 'status'; ?>"><?php echo esc_html($message); ?></div>
    <?php endif; ?>
    <?php foreach (LSD_Auth_Providers::all() as $provider => $definition): ?>
        <?php
        if (!isset($connections[$provider]) && !LSD_Auth_Providers::enabled($provider)) continue;
        $operation = (isset($connections[$provider]) ? 'unlink:' : 'link:') . $provider;
        ?>
        <div class="lsd-native-account-entry" role="group" aria-label="<?php echo esc_attr($definition['label']); ?>">
            <?php
            // Translators: %s is the identity provider name.
            $label = sprintf(isset($connections[$provider]) ? __('Disconnect %s', 'listdom') : __('Connect %s', 'listdom'), $definition['label']);
            LSD_Auth_Accounts::form($operation, $label, false, $connection_context);
            ?>
        </div>
    <?php endforeach; ?>
    <div class="lsd-auth-switcher-links"><a class="lsd-auth-security-link" href="<?php echo esc_url(wp_lostpassword_url()); ?>"><?php esc_html_e('Set or recover your password', 'listdom'); ?></a></div>
</div>
