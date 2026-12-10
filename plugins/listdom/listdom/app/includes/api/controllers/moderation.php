<?php

class LSD_API_Controllers_Moderation extends LSD_API_Controller
{
    public function report(WP_REST_Request $request): WP_REST_Response
    {
        $user = wp_get_current_user();
        if (!$user->exists()) return $this->security_error(new WP_Error('invalid_user_token', __('Please sign in to report content.', 'listdom'), ['status' => 401]));

        $kind = sanitize_key((string) $request->get_param('kind'));
        $id = absint($request->get_param('id'));
        $reason = sanitize_textarea_field((string) $request->get_param('reason'));
        $length = mb_strlen($reason, 'UTF-8');
        if (!in_array($kind, ['listing', 'comment', 'review', 'user'], true) || !$id || $length < 10 || $length > 1000)
            return $this->security_error(new WP_Error('lsd_report_invalid', __('Choose content and describe the problem in 10 to 1000 characters.', 'listdom')));

        $target = null;
        if ($kind === 'listing')
        {
            $target = get_post($id);
            if (!$target || $target->post_type !== LSD_Base::PTYPE_LISTING || $target->post_status !== 'publish') $target = null;
        }
        else if ($kind === 'comment')
        {
            $target = get_comment($id);
            if (!$target || $target->comment_approved !== '1') $target = null;
        }
        else if ($kind === 'user') $target = get_userdata($id);
        else
        {
            // Validate the stored review and its listing without calling optional add-on APIs.
            $listing_id = absint($request->get_param('listing_id'));
            $review = get_post($id);
            $listing = get_post($listing_id);
            if ($review && $review->post_type === 'listdom-review' && $review->post_status === 'publish' && (int) get_post_meta($id, 'lsd_listing', true) === $listing_id && $listing && $listing->post_type === LSD_Base::PTYPE_LISTING && $listing->post_status === 'publish') $target = $review;
        }
        if (!$target) return $this->security_error(new WP_Error('lsd_report_missing', __('This content is no longer available.', 'listdom'), ['status' => 404]));

        $reporter = 'user:' . $user->ID;
        $limit = LSD_Security_Rate::check('content_report', $reporter . ':' . $kind . ':' . $id);
        if (is_wp_error($limit)) return $this->security_error($limit);

        // Save the authenticated reporter, not the owner of the reported content.
        $name = LSD_PTypes_Report::target_name($kind, $id, absint($request->get_param('listing_id')));
        $contact = [
            '_lsd_report_name' => sprintf(__('User #%1$d - %2$s', 'listdom'), $user->ID, sanitize_text_field($user->user_login)),
            '_lsd_report_email' => sanitize_email($user->user_email),
            '_lsd_report_phone' => sanitize_text_field(get_user_meta($user->ID, 'lsd_phone', true)),
            '_lsd_report_target_name' => $name,
        ];

        $report_id = wp_insert_post(wp_slash([
            'post_type' => self::PTYPE_REPORT,
            'post_status' => 'private',
            'post_title' => ucfirst($kind) . ' #' . $id . ($name !== '' ? ' - ' . $name : ''),
            'post_content' => $reason,
            'post_author' => get_current_user_id(),
            'meta_input' => $contact,
        ]), true);
        if (is_wp_error($report_id)) return $this->security_error($report_id);
        update_post_meta($report_id, '_lsd_report_kind', $kind);
        update_post_meta($report_id, '_lsd_report_target', $id);

        // Source is a client label only; authentication and reporter identity stay server-controlled.
        $source = $request->get_param('source') === 'mobile' ? 'mobile' : 'api';
        update_post_meta($report_id, '_lsd_report_source', $source);

        if ($kind === 'review') update_post_meta($report_id, '_lsd_report_listing', absint($request->get_param('listing_id')));
        wp_mail(get_option('admin_email'), __('Listdom content report', 'listdom'), sprintf(
            /* translators: %s: URL to review the report. */
            __('A user reported content. Review the report and take action: %s', 'listdom'),
            admin_url('post.php?post=' . $report_id . '&action=edit')
        ));
        return $this->response(['data' => ['success' => 1, 'message' => __('Your report was sent for review.', 'listdom')]]);
    }

    public function blocked(WP_REST_Request $request): WP_REST_Response
    {
        $users = self::blocked_users();
        $names = [];
        foreach ($users as $id)
        {
            $user = get_userdata($id);
            if ($user) $names[$id] = $user->display_name;
        }
        return $this->response(['data' => ['success' => 1, 'users' => $users, 'names' => $names]]);
    }

    public function block(WP_REST_Request $request): WP_REST_Response
    {
        $user_id = absint($request->get_param('user_id'));
        if (!$user_id || $user_id === get_current_user_id() || !get_userdata($user_id))
            return $this->security_error(new WP_Error('lsd_block_invalid', __('This user cannot be blocked.', 'listdom')));
        $users = self::blocked_users();
        if (!in_array($user_id, $users, true)) $users[] = $user_id;
        update_user_meta(get_current_user_id(), '_lsd_blocked_users', $users);
        return $this->response(['data' => ['success' => 1, 'users' => $users, 'message' => __('User blocked.', 'listdom')]]);
    }

    public function unblock(WP_REST_Request $request): WP_REST_Response
    {
        $user_id = absint($request->get_param('user_id'));
        $users = array_values(array_diff(self::blocked_users(), [$user_id]));
        update_user_meta(get_current_user_id(), '_lsd_blocked_users', $users);
        return $this->response(['data' => ['success' => 1, 'users' => $users, 'message' => __('User unblocked.', 'listdom')]]);
    }

    private static function blocked_users(): array
    {
        return array_values(array_filter(array_map('absint', (array) get_user_meta(get_current_user_id(), '_lsd_blocked_users', true))));
    }
}
