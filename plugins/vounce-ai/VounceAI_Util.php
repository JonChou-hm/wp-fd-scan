<?php

if (!defined('ABSPATH')) {
    exit;
}

class VounceAI_Util
{
    public static function array_select_by_key(
        $input,
        $keep
    ) {
        return array_intersect_key(
            $input,
            array_flip($keep)
        );
    }

    public static function array_fetch(
        $array,
        $index,
        $default = null
    ) {
        return isset($array[$index])
            ? $array[$index]
            : $default;
    }

    public static function time_ago(
        $timestamp
    ) {
        $now = new DateTime('now');
        $from = new DateTime();

        $from->setTimestamp(
            absint($timestamp)
        );

        $diff = date_diff(
            $now,
            $from
        );

        if ($diff->y > 0) {
            $message =
                $diff->y .
                ' year' .
                ($diff->y > 1 ? 's' : '');

        } elseif ($diff->m > 0) {
            $message =
                $diff->m .
                ' month' .
                ($diff->m > 1 ? 's' : '');

        } elseif ($diff->d > 0) {
            $message =
                $diff->d .
                ' day' .
                ($diff->d > 1 ? 's' : '');

        } elseif ($diff->h > 0) {
            $message =
                $diff->h .
                ' hour' .
                ($diff->h > 1 ? 's' : '');

        } elseif ($diff->i > 0) {
            $message =
                $diff->i .
                ' minute' .
                ($diff->i > 1 ? 's' : '');

        } elseif ($diff->s > 0) {
            $message =
                $diff->s .
                ' second' .
                ($diff->s > 1 ? 's' : '');

        } else {
            $message = 'a moment';
        }

        return $message . ' ago';
    }

    public static function clear_flash()
    {
        foreach (
            $_COOKIE as
            $cookie_name => $value
        ) {
            if (
                strpos(
                    $cookie_name,
                    'ub-flash-'
                ) === 0
            ) {
                setcookie(
                    $cookie_name,
                    '',
                    time() - 60
                );
            }
        }
    }

   public static function get_flash(
		$cookie_name,
		$default = null
	) {
		return sanitize_text_field(
			wp_unslash(
				self::array_fetch(
					$_COOKIE,
					'ub-flash-' . $cookie_name,
					$default
				)
			)
		);
	}

	    public static function set_flash(
	        $cookie_name,
	        $value
	    ) {
        setcookie(
            'ub-flash-' .
            sanitize_key(
                $cookie_name
            ),
            sanitize_text_field(
                $value
            ),
            time() + 60,
            COOKIEPATH,
            COOKIE_DOMAIN,
            is_ssl(),
            true
	        );
	    }

	    public static function admin_button_kses_allowed_html()
	    {
	        return array(
	            'p'     => array(
	                'class' => array(),
	            ),
	            'input' => array(
	                'class'                 => array(),
	                'data-api-client-id'    => array(),
	                'data-api-url'          => array(),
	                'data-clipboard-target' => array(),
	                'data-redirect-uri'     => array(),
	                'data-set-domains-url'  => array(),
	                'data-wordpress-domain-name' => array(),
	                'id'                    => array(),
	                'name'                  => array(),
	                'onclick'               => array(),
	                'style'                 => array(),
	                'type'                  => array(),
	                'value'                 => array(),
	            ),
	        );
	    }

    public static function get_lock()
    {
        global $wpdb;

        try {

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL named locks require direct DB access and should not be cached.
            $lock = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COALESCE(GET_LOCK(%s, 0), 0)',
                    VounceAI_Config::VOUNCE_LOCK_NAME
                )
            );

            return (bool) $lock;

        } catch (Exception $e) {

            // Ensure backward compatibility.
            return true;
        }
    }

    public static function release_lock()
    {
        global $wpdb;

        try {

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL named locks require direct DB access and should not be cached.
            $release = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COALESCE(RELEASE_LOCK(%s), 0)',
                    VounceAI_Config::VOUNCE_LOCK_NAME
                )
            );

            return (bool) $release;

        } catch (Exception $e) {

            // Ensure backward compatibility.
            return true;
        }
    }

    /**
     * Checks whether the current
     * page is a WordPress preview.
     *
     * Needed because is_preview()
     * only returns true for
     * published content.
     *
     * @param array $get_params GET parameters.
     *
     * @return bool
     */
    public static function is_wordpress_preview(
        $get_params
    ) {
        return isset(
            $get_params['preview']
        ) && (
            isset(
                $get_params['p']
            ) ||
            isset(
                $get_params['page_id']
            ) ||
            isset(
                $get_params['preview_id']
            )
        );
    }
}
