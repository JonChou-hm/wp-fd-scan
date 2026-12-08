<?php

namespace SrwVendor\Core\Emails;

use SrwVendor\PluginBuilder\Plugin\Hookable;
class RegisterEmails implements Hookable {
    public function hooks() {
        add_filter(
            'woocommerce_email_classes',
            [$this, 'add_email_classes'],
            999,
            1
        );
    }

    public function add_email_classes( $classes ) {
        // Free-tier e-mails, tied to the Free statuses.
        $classes[EmailRefundRequested::ID] = new EmailRefundRequested();
        $classes[EmailRefundApproved::ID] = new EmailRefundApproved();
        $classes[EmailRefundCompleted::ID] = new EmailRefundCompleted();
        $classes[EmailRefundCancelled::ID] = new EmailRefundCancelled();
        $classes[EmailRefundRefused::ID] = new EmailRefundRefused();
        $classes[EmailRefundRequestedAdmin::ID] = new EmailRefundRequestedAdmin();
        $classes[EmailRefundCancelledAdmin::ID] = new EmailRefundCancelledAdmin();
        return $classes;
    }

}
