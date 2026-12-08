<?php
/**
 * The "Passes" tab: recent bookings and the wallet pass belonging to each.
 */

if (!defined('ABSPATH')) {
    exit;
}

class ATW_Bookly_Passes_List {

    const PER_PAGE = 20;

    /**
     * Bookings for one page of the list, each with its pass attached if one exists.
     *
     * @return array {rows: array[], total: int, page: int, pages: int}
     */
    public static function page($page = 1, $search = '') {
        $providers = ATW_Bookly_Providers::available();
        if (!$providers) {
            return ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 0];
        }

        $page   = max(1, (int) $page);
        $offset = ($page - 1) * self::PER_PAGE;

        $rows  = [];
        $total = 0;

        foreach ($providers as $id => $provider) {
            $total += $provider->count_bookings($search);

            $bookings = $provider->list_bookings(self::PER_PAGE, $offset, $search);
            if (!$bookings) {
                continue;
            }

            // One store query for the whole page rather than one per booking.
            $keys = [];
            foreach ($bookings as $booking) {
                $keys[] = $id . ':' . $booking['booking_id'];
            }
            $passes = ATW_Bookly_Pass_Store::get_many($keys);

            foreach ($bookings as $booking) {
                $key             = $id . ':' . $booking['booking_id'];
                $booking['provider'] = $provider->label();
                $stored              = isset($passes[$key]) ? $passes[$key] : null;
                $booking['pass']     = $stored && !empty($stored['share_url']) ? $stored : null;
                $booking['failure']  = $stored && empty($stored['share_url']) && !empty($stored['create_error']) ? $stored['create_error'] : null;
                $rows[]              = $booking;
            }
        }

        return [
            'rows'  => $rows,
            'total' => $total,
            'page'  => $page,
            'pages' => (int) ceil($total / self::PER_PAGE),
        ];
    }

    /**
     * 'Y-m-d H:i:s' in the booking's zone to something readable, or a dash when absent.
     * The zone is named alongside the time, because it can be the customer's zone (when
     * Bookly shows customers their own) and need not be the site's.
     */
    private static function when($value, $timezone = '') {
        if (empty($value)) {
            return '—';
        }
        try {
            $zone = $timezone !== '' ? new DateTimeZone($timezone) : wp_timezone();
            $date = new DateTimeImmutable($value, $zone);
        } catch (Exception $e) {
            return '—';
        }
        $text = wp_date('D, j M Y', $date->getTimestamp(), $zone) . ' · ' . $date->format('H:i');
        return $timezone !== '' ? $text . ' (' . $zone->getName() . ')' : $text;
    }

    /**
     * The wallet pass cell: a status pill, then the pass id and a link to it.
     */
    private static function pass_cell(array $row, $allowed) {
        $pass = $row['pass'];
        if ($pass) {
            $expired = !empty($pass['expired']);
            echo '<span class="atw-bookly-status ' . ($expired ? 'atw-bookly-status-muted' : 'atw-bookly-status-ok') . '">'
                . esc_html($expired ? __('Expired', 'addtowallet-for-bookly') : __('Issued', 'addtowallet-for-bookly'))
                . '</span>';
            echo '<span class="atw-bookly-block">';
            echo '<a class="atw-bookly-pass-link" href="' . esc_url($pass['share_url']) . '" target="_blank" rel="noopener noreferrer">';
            if (!empty($pass['card_id'])) {
                echo '<code>' . esc_html($pass['card_id']) . '</code> ';
            }
            echo esc_html__('Open', 'addtowallet-for-bookly') . ' &#8599;</a></span>';
            if ($expired) {
                echo '<span class="atw-bookly-block atw-bookly-muted atw-bookly-small">';
                /* translators: %s: when the pass was expired */
                echo esc_html(sprintf(__('Expired %s', 'addtowallet-for-bookly'), $pass['expired']));
                echo '</span>';
            } elseif (!empty($pass['expire_error']['message'])) {
                echo '<span class="atw-bookly-block atw-bookly-low atw-bookly-small">';
                /* translators: 1: when expiring was attempted, 2: the error */
                echo esc_html(sprintf(__('Expiring failed %1$s: %2$s', 'addtowallet-for-bookly'), $pass['expire_error']['at'], $pass['expire_error']['message']));
                echo '</span>';
            }
            if (empty($pass['expired']) && !empty($pass['update_error']['message'])) {
                echo '<span class="atw-bookly-block atw-bookly-low atw-bookly-small">';
                /* translators: 1: when updating was attempted, 2: the error */
                echo esc_html(sprintf(__('Updating after a reschedule failed %1$s: %2$s', 'addtowallet-for-bookly'), $pass['update_error']['at'], $pass['update_error']['message']));
                echo '</span>';
            } elseif (empty($pass['expired']) && !empty($pass['updated'])) {
                echo '<span class="atw-bookly-block atw-bookly-muted atw-bookly-small">';
                /* translators: %s: when the pass was last updated */
                echo esc_html(sprintf(__('Updated %s', 'addtowallet-for-bookly'), $pass['updated']));
                echo '</span>';
            }
            return;
        }

        if (!empty($row['failure']['message'])) {
            echo '<span class="atw-bookly-status atw-bookly-status-failed">' . esc_html__('Failed', 'addtowallet-for-bookly') . '</span>';
            echo '<span class="atw-bookly-block atw-bookly-low atw-bookly-small">';
            /* translators: 1: when the pass was attempted, 2: the error from AddToWallet */
            echo esc_html(sprintf(__('Not issued %1$s: %2$s', 'addtowallet-for-bookly'), $row['failure']['at'], $row['failure']['message']));
            echo '</span>';
            return;
        }

        echo '<span class="atw-bookly-status">' . esc_html__('Not issued', 'addtowallet-for-bookly') . '</span>';
        if (!$allowed) {
            echo '<span class="atw-bookly-block atw-bookly-muted atw-bookly-small">';
            /* translators: %s: booking status, e.g. Cancelled */
            echo esc_html(sprintf(__('Status is %s', 'addtowallet-for-bookly'), ATW_Bookly_Template::status_label($row['status'])));
            echo '</span>';
        }
    }

    public static function render() {
        $settings = ATW_Bookly_Settings::get();

        if (!ATW_Bookly_Providers::available()) {
            echo '<div class="atw-bookly-card"><p>' . esc_html__('Bookly is not active, so there are no bookings to show.', 'addtowallet-for-bookly') . '</p></div>';
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filter
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $paged  = isset($_GET['paged']) ? absint($_GET['paged']) : 1;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $data = self::page($paged, $search);

        $with_pass = 0;
        foreach ($data['rows'] as $row) {
            if (!empty($row['pass'])) {
                $with_pass++;
            }
        }
        $base = ATW_Bookly_Admin::url('passes');
        ?>
        <div class="atw-bookly-card">
            <div class="atw-bookly-card-head">
                <div>
                    <h2><?php esc_html_e('Bookings & passes', 'addtowallet-for-bookly'); ?></h2>
                    <p class="atw-bookly-muted atw-bookly-flush">
                        <?php
                        printf(
                            /* translators: 1: bookings on this page with a pass, 2: bookings on this page, 3: total bookings */
                            esc_html__('%1$d of %2$d bookings on this page have a wallet pass. %3$d bookings in total.', 'addtowallet-for-bookly'),
                            (int) $with_pass,
                            count($data['rows']),
                            (int) $data['total']
                        );
                        ?>
                    </p>
                </div>
                <form method="get" class="atw-bookly-search" role="search">
                    <?php
                    /**
                     * Carried through as hidden fields, not left to the browser: this form
                     * replaces the whole query string, so without them searching would
                     * drop you back to the first tab.
                     */
                    ?>
                    <input type="hidden" name="page" value="<?php echo esc_attr(ATW_Bookly_Settings::PAGE); ?>" />
                    <input type="hidden" name="tab" value="passes" />
                    <label class="screen-reader-text" for="atw-search"><?php esc_html_e('Search bookings', 'addtowallet-for-bookly'); ?></label>
                    <input type="search" id="atw-search" class="atw-bookly-input" name="s" value="<?php echo esc_attr($search); ?>"
                           placeholder="<?php esc_attr_e('Name, email, service or booking id', 'addtowallet-for-bookly'); ?>" />
                    <button type="submit" class="atw-bookly-btn atw-bookly-btn-ghost"><?php esc_html_e('Search', 'addtowallet-for-bookly'); ?></button>
                    <?php if ($search !== '') : ?>
                        <a href="<?php echo esc_url($base); ?>" class="atw-bookly-btn-text"><?php esc_html_e('Clear', 'addtowallet-for-bookly'); ?></a>
                    <?php endif; ?>
                </form>
            </div>

            <?php if (empty($settings['api_key'])) : ?>
                <div class="notice notice-warning inline"><p><?php esc_html_e('No API key is set, so no passes are being created.', 'addtowallet-for-bookly'); ?></p></div>
            <?php endif; ?>

            <div class="atw-bookly-table-wrap">
            <table class="widefat atw-bookly-table">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e('Booking', 'addtowallet-for-bookly'); ?></th>
                        <th scope="col"><?php esc_html_e('Customer', 'addtowallet-for-bookly'); ?></th>
                        <th scope="col"><?php esc_html_e('Service', 'addtowallet-for-bookly'); ?></th>
                        <th scope="col"><?php esc_html_e('Date', 'addtowallet-for-bookly'); ?></th>
                        <th scope="col"><?php esc_html_e('Status', 'addtowallet-for-bookly'); ?></th>
                        <th scope="col"><?php esc_html_e('Wallet pass', 'addtowallet-for-bookly'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$data['rows']) : ?>
                    <tr><td colspan="6" class="atw-bookly-empty">
                        <?php
                        if ($search !== '') {
                            printf(
                                /* translators: %s: the search term */
                                esc_html__('No bookings match “%s”.', 'addtowallet-for-bookly'),
                                esc_html($search)
                            );
                        } else {
                            esc_html_e('No bookings yet. Every booking appears here, with its wallet pass once it has one.', 'addtowallet-for-bookly');
                        }
                        ?>
                    </td></tr>
                <?php else : ?>
                    <?php foreach ($data['rows'] as $row) :
                        $allowed = in_array($row['status'], (array) $settings['allowed_statuses'], true);
                        ?>
                        <tr>
                            <td><span class="atw-bookly-chip">#<?php echo (int) $row['booking_id']; ?></span></td>
                            <td>
                                <strong><?php echo esc_html($row['customer_name'] !== '' ? $row['customer_name'] : '—'); ?></strong>
                                <?php if ($row['customer_email'] !== '') : ?>
                                    <span class="atw-bookly-block atw-bookly-muted atw-bookly-small"><?php echo esc_html($row['customer_email']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo esc_html($row['service_name'] !== '' ? $row['service_name'] : '—'); ?>
                                <?php if ($row['provider_name'] !== '') : ?>
                                    <span class="atw-bookly-block atw-bookly-muted atw-bookly-small"><?php echo esc_html($row['provider_name']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html(self::when($row['booking_start'], isset($row['timezone']) ? (string) $row['timezone'] : '')); ?></td>
                            <td><span class="atw-bookly-status atw-bookly-status-<?php echo esc_attr(sanitize_html_class($row['status'])); ?>"><?php echo esc_html(ATW_Bookly_Template::status_label($row['status'])); ?></span></td>
                            <td><?php self::pass_cell($row, $allowed); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
            </div>

            <?php if ($data['pages'] > 1) : ?>
                <div class="tablenav"><div class="tablenav-pages">
                    <?php
                    echo wp_kses_post(paginate_links([
                        'base'      => esc_url_raw(add_query_arg(['paged' => '%#%', 's' => $search !== '' ? rawurlencode($search) : false], $base)),
                        'format'    => '',
                        'prev_text' => '&laquo;',
                        'next_text' => '&raquo;',
                        'total'     => (int) $data['pages'],
                        'current'   => (int) $data['page'],
                    ]));
                    ?>
                </div></div>
            <?php endif; ?>
        </div>
        <?php
    }
}
