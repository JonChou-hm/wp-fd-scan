<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Multixor_Site_Cloner {

    public function create_destination( $source_blog_id, array $site_data ) {
        $source_blog_id = absint( $source_blog_id );
        if ( ! get_site( $source_blog_id ) ) return new WP_Error( 'bad_source', 'Source site not found.' );

        $title = sanitize_text_field( $site_data['title'] ?? '' );
        $admin_email = sanitize_email( $site_data['admin_email'] ?? get_site_option( 'admin_email' ) );
        $slug = sanitize_title( $site_data['slug'] ?? '' );

        if ( ! $title || ! $slug || ! is_email( $admin_email ) ) {
            return new WP_Error( 'missing_site_data', 'Site title, URL/path and valid admin email are required.' );
        }

        $network = get_network();

        if ( is_subdomain_install() ) {
            $domain = $slug . '.' . preg_replace( '#^www\.#', '', $network->domain );
            $path = $network->path;
        } else {
            $domain = $network->domain;
            $path = trailingslashit( $network->path ) . trim( $slug, '/' ) . '/';
        }

        $user = get_user_by( 'email', $admin_email );

        if ( ! $user ) {
            $login = sanitize_user( current( explode( '@', $admin_email ) ), true );
            if ( username_exists( $login ) ) $login .= wp_rand( 100, 999 );

            $uid = wpmu_create_user( $login, wp_generate_password( 24, true ), $admin_email );
            if ( ! $uid ) return new WP_Error( 'user_create_failed', 'Could not create site administrator.' );

            $user = get_user_by( 'id', $uid );
        }

        $new_blog_id = wpmu_create_blog( $domain, $path, $title, $user->ID, array( 'public' => 1 ), $network->id );
        if ( is_wp_error( $new_blog_id ) ) return $new_blog_id;

        add_user_to_blog( $new_blog_id, $user->ID, 'administrator' );
        return (int) $new_blog_id;
    }

    public function clone_setup_components( $source_blog_id, $dest_blog_id, array $components ) {
        $source_blog_id = absint( $source_blog_id );
        $dest_blog_id   = absint( $dest_blog_id );

        if ( ! get_site( $source_blog_id ) || ! get_site( $dest_blog_id ) || $source_blog_id === $dest_blog_id ) {
            return new WP_Error( 'bad_sites', 'Invalid source or destination site.' );
        }

        if ( ! empty( $components['theme'] ) ) {
            switch_to_blog( $source_blog_id );
            $stylesheet = get_option( 'stylesheet' );
            $template   = get_option( 'template' );
            $mods       = get_theme_mods();
            $sidebars   = get_option( 'sidebars_widgets' );
            restore_current_blog();

            switch_to_blog( $dest_blog_id );
            if ( $template ) switch_theme( $template, $stylesheet );
            if ( is_array( $mods ) ) foreach ( $mods as $k => $v ) set_theme_mod( $k, $v );
            if ( $sidebars ) update_option( 'sidebars_widgets', $sidebars );
            restore_current_blog();
        }

        if ( ! empty( $components['site_options'] ) ) {
            $allowed = array(
                'blogdescription','timezone_string','date_format','time_format','start_of_week',
                'posts_per_page','show_on_front','page_on_front','page_for_posts',
                'woocommerce_currency','woocommerce_price_num_decimals','woocommerce_currency_pos',
                'permalink_structure'
            );

            switch_to_blog( $source_blog_id );
            $opts = array();
            foreach ( $allowed as $key ) $opts[ $key ] = get_option( $key );
            restore_current_blog();

            switch_to_blog( $dest_blog_id );
            foreach ( $opts as $k => $v ) update_option( $k, $v );
            restore_current_blog();
        }

        if ( ! empty( $components['users'] ) ) {
            $users = get_users( array( 'blog_id' => $source_blog_id ) );

            foreach ( $users as $u ) {
                $role = 'subscriber';
                switch_to_blog( $source_blog_id );
                $ud = get_userdata( $u->ID );
                if ( $ud && $ud->roles ) $role = reset( $ud->roles );
                restore_current_blog();

                add_user_to_blog( $dest_blog_id, $u->ID, $role );
            }
        }

        return true;
    }

    public function clone_menus_public( $source_blog_id, $dest_blog_id ) {
        return $this->clone_menus( $source_blog_id, $dest_blog_id );
    }

    public function create_and_clone( $source_blog_id, array $site_data, array $components ) {
        $source_blog_id = absint( $source_blog_id );
        if ( ! get_site( $source_blog_id ) ) return new WP_Error( 'bad_source', 'Source site not found.' );

        $title = sanitize_text_field( $site_data['title'] ?? '' );
        $admin_email = sanitize_email( $site_data['admin_email'] ?? get_site_option( 'admin_email' ) );
        $slug = sanitize_title( $site_data['slug'] ?? '' );
        if ( ! $title || ! $slug || ! is_email( $admin_email ) ) return new WP_Error( 'missing_site_data', 'Site title, URL/path and valid admin email are required.' );

        $network = get_network();
        if ( is_subdomain_install() ) {
            $domain = $slug . '.' . preg_replace( '#^www\.#', '', $network->domain );
            $path = $network->path;
        } else {
            $domain = $network->domain;
            $path = trailingslashit( $network->path ) . trim( $slug, '/' ) . '/';
        }

        $user = get_user_by( 'email', $admin_email );
        if ( ! $user ) {
            $login = sanitize_user( current( explode( '@', $admin_email ) ), true );
            if ( username_exists( $login ) ) $login .= wp_rand( 100, 999 );
            $uid = wpmu_create_user( $login, wp_generate_password( 24, true ), $admin_email );
            if ( ! $uid ) return new WP_Error( 'user_create_failed', 'Could not create site administrator.' );
            $user = get_user_by( 'id', $uid );
        }

        $new_blog_id = wpmu_create_blog( $domain, $path, $title, $user->ID, array( 'public' => 1 ), $network->id );
        if ( is_wp_error( $new_blog_id ) ) return $new_blog_id;

        add_user_to_blog( $new_blog_id, $user->ID, 'administrator' );
        $result = $this->clone_to_existing( $source_blog_id, $new_blog_id, $components );
        if ( is_wp_error( $result ) ) return $result;
        $result['new_blog_id'] = (int) $new_blog_id;
        $result['site_url'] = get_site_url( $new_blog_id );
        return $result;
    }

    public function clone_to_existing( $source_blog_id, $dest_blog_id, array $components ) {
        $source_blog_id = absint( $source_blog_id );
        $dest_blog_id = absint( $dest_blog_id );
        if ( ! get_site( $source_blog_id ) || ! get_site( $dest_blog_id ) || $source_blog_id === $dest_blog_id ) return new WP_Error( 'bad_sites', 'Invalid source or destination site.' );

        $media_mode = sanitize_key( $components['media_mode'] ?? 'duplicate' );
        $copy_options = array(
            'existing' => 'update', 'status' => 'same', 'slug_mode' => 'source', 'media_mode' => $media_mode,
            'elementor' => 'auto', 'featured' => true, 'taxonomies' => true, 'meta' => true, 'keep_date' => true,
            'elementor_regenerate' => true, 'elementor_dynamic' => true,
        );
        $counts = array( 'posts' => 0, 'terms' => 0, 'users' => 0 );
        $copier = new Multixor_Copier();

        if ( ! empty( $components['theme'] ) ) {
            switch_to_blog( $source_blog_id );
            $stylesheet = get_option( 'stylesheet' ); $template = get_option( 'template' );
            $mods = get_theme_mods(); $sidebars = get_option( 'sidebars_widgets' );
            restore_current_blog();
            switch_to_blog( $dest_blog_id );
            if ( $template ) switch_theme( $template, $stylesheet );
            if ( is_array( $mods ) ) foreach ( $mods as $k => $v ) set_theme_mod( $k, $v );
            if ( $sidebars ) update_option( 'sidebars_widgets', $sidebars );
            restore_current_blog();
        }

        if ( ! empty( $components['site_options'] ) ) {
            $allowed = array( 'blogdescription','timezone_string','date_format','time_format','start_of_week','posts_per_page','show_on_front','page_on_front','page_for_posts','woocommerce_currency','woocommerce_price_num_decimals','woocommerce_currency_pos','permalink_structure' );
            switch_to_blog( $source_blog_id );
            $opts = array(); foreach ( $allowed as $key ) $opts[$key] = get_option( $key );
            restore_current_blog();
            switch_to_blog( $dest_blog_id ); foreach ( $opts as $k => $v ) update_option( $k, $v ); restore_current_blog();
        }

        if ( ! empty( $components['users'] ) ) {
            $users = get_users( array( 'blog_id' => $source_blog_id ) );
            foreach ( $users as $u ) {
                $role = 'subscriber';
                switch_to_blog( $source_blog_id ); $ud = get_userdata( $u->ID ); if ( $ud && $ud->roles ) $role = reset( $ud->roles ); restore_current_blog();
                add_user_to_blog( $dest_blog_id, $u->ID, $role ); $counts['users']++;
            }
        }

        // Copy standalone public terms first so dynamic queries can resolve on copied pages.
        if ( ! empty( $components['taxonomies'] ) ) {
            switch_to_blog( $source_blog_id );
            $taxes = get_taxonomies( array( 'public' => true ), 'names' );
            restore_current_blog();
            foreach ( $taxes as $tax ) {
                if ( in_array( $tax, array( 'post_format','nav_menu','link_category' ), true ) ) continue;
                switch_to_blog( $source_blog_id ); $ids = get_terms( array( 'taxonomy'=>$tax,'hide_empty'=>false,'fields'=>'ids' ) ); restore_current_blog();
                if ( ! is_wp_error( $ids ) && $ids ) { $copier->copy_terms( $source_blog_id, $tax, array_map('intval',$ids), array($dest_blog_id), $copy_options ); $counts['terms'] += count($ids); }
            }
        }

        if ( ! empty( $components['content'] ) ) {
            switch_to_blog( $source_blog_id );
            $types = get_post_types( array( 'public' => true ), 'names' );
            $types = array_values( array_diff( $types, array( 'attachment' ) ) );
            if ( empty( $components['products'] ) ) $types = array_values( array_diff( $types, array( 'product' ) ) );
            if ( empty( $components['elementor_templates'] ) ) $types = array_values( array_diff( $types, array( 'elementor_library' ) ) );
            restore_current_blog();
            foreach ( $types as $type ) {
                switch_to_blog( $source_blog_id );
                $ids = get_posts( array( 'post_type'=>$type, 'post_status'=>'any', 'posts_per_page'=>-1, 'fields'=>'ids', 'orderby'=>'ID','order'=>'ASC' ) );
                restore_current_blog();
                foreach ( $ids as $id ) { $r = $copier->copy( $source_blog_id, (int)$id, array($dest_blog_id), $copy_options ); if ( ! is_wp_error($r) ) $counts['posts']++; }
            }
        }

        if ( ! empty( $components['menus'] ) ) $this->clone_menus( $source_blog_id, $dest_blog_id );
        Multixor_Logger::add( array( 'type'=>'full_site', 'source_blog'=>$source_blog_id, 'source_post'=>0, 'results'=>array($dest_blog_id=>array('ok'=>true,'counts'=>$counts)) ) );
        return array( 'ok' => true, 'counts' => $counts, 'destination_blog_id' => $dest_blog_id );
    }

    private function clone_menus( $source_blog_id, $dest_blog_id ) {
        switch_to_blog( $source_blog_id );
        $menus = wp_get_nav_menus(); $locations = get_nav_menu_locations(); $snapshot = array();
        foreach ( $menus as $menu ) {
            $items = wp_get_nav_menu_items( $menu->term_id );
            $snapshot[] = array( 'name'=>$menu->name, 'slug'=>$menu->slug, 'items'=>$items ?: array(), 'locations'=>array_keys(array_filter($locations,fn($id)=>(int)$id===(int)$menu->term_id)) );
        }
        restore_current_blog();
        switch_to_blog( $dest_blog_id );
        $new_locations = get_nav_menu_locations();
        foreach ( $snapshot as $m ) {
            $obj = wp_get_nav_menu_object( $m['slug'] ); $menu_id = $obj ? $obj->term_id : wp_create_nav_menu( $m['name'] ); if ( is_wp_error($menu_id) ) continue;
            foreach ( $m['items'] as $item ) {
                wp_update_nav_menu_item( $menu_id, 0, array(
                    'menu-item-title'=>$item->title,'menu-item-url'=>$item->url,'menu-item-status'=>'publish','menu-item-type'=>'custom','menu-item-target'=>$item->target,'menu-item-classes'=>implode(' ',(array)$item->classes)
                ) );
            }
            foreach ( $m['locations'] as $loc ) $new_locations[$loc] = $menu_id;
        }
        set_theme_mod( 'nav_menu_locations', $new_locations );
        restore_current_blog();
    }
}
