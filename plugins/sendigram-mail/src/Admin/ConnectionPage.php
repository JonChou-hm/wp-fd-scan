<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Admin;

/**
 * Connection screen. Renders only the React mount container; all state and
 * actions live in the React app (assets/src/connection) talking to the REST API.
 */
class ConnectionPage
{
    public const SLUG = 'sendigram-mail';

    /**
     * Admin page hook suffix, set by AdminMenu on registration so Assets can
     * enqueue only on this page.
     *
     * @var string
     */
    public static $hookSuffix = '';

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap"><div id="sendigram-connection-root"></div></div>';
    }
}
