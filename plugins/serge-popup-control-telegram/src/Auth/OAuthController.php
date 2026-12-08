<?php

namespace PopupControl\Auth;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * @todo Phase 1F: replace the manual token generation in Admin\AdminMenu
 * with a real "Connect WordPress <-> Popup Control" OAuth-style flow once
 * the simplified pairing/token approach (TokenAuthenticator) has proven
 * itself. AWS/the external system would act as the OAuth client, this
 * plugin as the resource owner endpoint.
 */
class OAuthController
{
}
