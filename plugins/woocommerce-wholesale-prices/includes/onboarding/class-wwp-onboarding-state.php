<?php
/**
 * Onboarding checklist state store.
 *
 * Owns every persisted bit of onboarding state so the rest of the backbone (data-contract
 * assembler, REST controller) and the consuming sub-issues read/write state through one place
 * rather than touching options directly:
 *
 * - Card-level state (whole-card dismissal and turn-off, per-step first-completion timestamps, per-section
 *   one-time flags, install/first-seen timestamp, re-entry count) lives in the per-site option
 *   {@see WWP_ONBOARDING_STATE} as a single array to keep the options table lean.
 * - Per-user UI state (which sections a user has collapsed) lives in BLOG-PREFIXED user meta so
 *   the same account keeps independent state on each site of a multisite network, mirroring how
 *   WordPress scopes the `capabilities` meta key.
 *
 * Scaffold for epic #1031. Consumed by: WWP-section detectors (#1034), activation/completion
 * emails (#1035), telemetry (#1036) and — via the REST controller — the card UI renderer (#1033).
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.3.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1032
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Onboarding_State' ) ) {

    /**
     * Reads and writes the onboarding checklist's persisted state.
     *
     * @since 2.3.0
     */
    class WWP_Onboarding_State {

        /**
         * Seconds a write waits for the state lock before it writes without one.
         *
         * @since 2.3.1
         * @var int
         */
        const LOCK_TIMEOUT = 2;

        /**
         * Single main instance of WWP_Onboarding_State.
         *
         * @since 2.3.0
         * @access private
         * @var WWP_Onboarding_State|null
         */
        private static $_instance = null;

        /**
         * Ensure only one instance of WWP_Onboarding_State is loaded (Singleton Pattern).
         *
         * @since 2.3.0
         * @access public
         *
         * @return WWP_Onboarding_State
         */
        public static function instance() {
            if ( ! self::$_instance instanceof self ) {
                self::$_instance = new self();
            }

            return self::$_instance;
        }

        /**
         * Default shape of the card-level state option.
         *
         * @since 2.3.0
         * @since 2.3.1 Added `turned_off`, `baseline_sections`, `baseline_celebrated` and `baseline_pending`.
         * @access private
         *
         * @return array{dismissed:bool,turned_off:bool,install_ts:int,completed_ts:array<string,int>,celebrated:array<string,int>,reentry_count:int,baseline_sections:array<string,int>,baseline_celebrated:array<string,bool>,baseline_pending:bool}
         */
        private function default_state() {
            return array(
                'dismissed'           => false,
                'turned_off'          => false,
                'install_ts'          => 0,
                'completed_ts'        => array(),
                'celebrated'          => array(),
                'reentry_count'       => 0,
                'baseline_sections'   => array(),
                'baseline_celebrated' => array(),
                'baseline_pending'    => true,
            );
        }

        /**
         * Get the full card-level state, defaults merged over whatever is stored.
         *
         * @since 2.3.0
         * @access public
         *
         * @return array The card-level state array.
         */
        public function get_state() {
            $stored = get_option( WWP_ONBOARDING_STATE, array() );

            if ( ! is_array( $stored ) ) {
                $stored = array();
            }

            $state = wp_parse_args( $stored, $this->default_state() );

            // Guard the nested maps against a corrupted option value.
            $state['completed_ts']        = is_array( $state['completed_ts'] ) ? $state['completed_ts'] : array();
            $state['celebrated']          = is_array( $state['celebrated'] ) ? $state['celebrated'] : array();
            $state['baseline_sections']   = is_array( $state['baseline_sections'] ) ? $state['baseline_sections'] : array();
            $state['baseline_celebrated'] = is_array( $state['baseline_celebrated'] ) ? $state['baseline_celebrated'] : array();
            $state['dismissed']           = (bool) $state['dismissed'];
            $state['turned_off']          = (bool) $state['turned_off'];
            $state['install_ts']          = (int) $state['install_ts'];
            $state['reentry_count']       = (int) $state['reentry_count'];
            $state['baseline_pending']    = (bool) $state['baseline_pending'];

            return $state;
        }

        /**
         * Persist the card-level state.
         *
         * @since 2.3.0
         * @access private
         *
         * @param array $state The full state array to store.
         * @return bool True if the option value changed, false otherwise.
         */
        private function save_state( $state ) {
            return update_option( WWP_ONBOARDING_STATE, $state, false );
        }

        /**
         * Get the card-level state as stored right now, bypassing this request's cached copy.
         *
         * Writers call this while holding the state lock: the cached copy can predate another
         * request's write, and saving a change on top of it would overwrite that write.
         *
         * @since 2.3.1
         * @access private
         *
         * @return array The card-level state array.
         */
        private function get_fresh_state() {
            // save_state() never autoloads the row, but one written elsewhere (e.g. WP-CLI) may be. Drop
            // just this row from the autoloaded cache, as update_option() does, so get_option() reads it
            // from the table. The cached copy can't simply be bypassed: update_option() compares against
            // it and skips a save that matches it, even when the stored value differs.
            $alloptions = wp_load_alloptions( true );

            if ( isset( $alloptions[ WWP_ONBOARDING_STATE ] ) ) {
                unset( $alloptions[ WWP_ONBOARDING_STATE ] );
                wp_cache_set( 'alloptions', $alloptions, 'options' );
            }

            wp_cache_delete( WWP_ONBOARDING_STATE, 'options' );

            // A request that started before the option existed has it cached as missing.
            $notoptions = wp_cache_get( 'notoptions', 'options' );

            if ( is_array( $notoptions ) && isset( $notoptions[ WWP_ONBOARDING_STATE ] ) ) {
                unset( $notoptions[ WWP_ONBOARDING_STATE ] );
                wp_cache_set( 'notoptions', $notoptions, 'options' );
            }

            return $this->get_state();
        }

        /**
         * Run a read-modify-write while holding a database named lock.
         *
         * The card fires several writes at once (one celebrate and one collapse per finished
         * section), and each write saves the whole stored array. Without the lock, the last request
         * to save wins and drops the other requests' keys. If the lock cannot be taken (timeout, or a
         * database without GET_LOCK), the callback still runs, as it did before the lock existed.
         *
         * @since 2.3.1
         * @access private
         *
         * @param string   $table    The table the callback writes to.
         * @param string   $name     What the lock guards in that table. Scoped to this database before use.
         * @param callable $callback The read-modify-write to run.
         * @return mixed The callback's return value.
         */
        private function with_lock( $table, $name, callable $callback ) {
            global $wpdb;

            // Lock names are server-wide in MySQL, and limited to 64 characters.
            $lock = 'wwp_onboarding_' . md5( DB_NAME . '|' . $table . '|' . $name );

            // Replica drop-ins (HyperDB, LudicrousDB) send SELECTs to replicas, where the lock and the
            // fresh read would not see the primary's state. Send every query to the primary while the
            // lock is held, then restore the drop-in's routing for the rest of the request.
            $srtm = null;

            if ( method_exists( $wpdb, 'send_reads_to_masters' ) ) {
                $srtm       = $wpdb->srtm;
                $wpdb->srtm = true;
            }

            $suppress = $wpdb->suppress_errors( true );
            $locked   = '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $lock, self::LOCK_TIMEOUT ) );
            $wpdb->suppress_errors( $suppress );

            try {
                return $callback();
            } finally {
                if ( $locked ) {
                    $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
                }

                if ( null !== $srtm ) {
                    // The drop-in doesn't record writes made while every read goes to the primary. Record
                    // this table, as it would have, so later reads of it don't hit a lagging replica.
                    if ( is_array( $srtm ) ) {
                        $srtm[ $table ] = true;
                    }

                    $wpdb->srtm = $srtm;
                }
            }
        }

        /**
         * Change the card-level state under the state lock, starting from the stored state.
         *
         * Every card-level writer goes through here, so none can skip the lock or the fresh read.
         *
         * @since 2.3.1
         * @access private
         *
         * @param callable $mutate Receives the stored state by reference and changes it.
         * @return mixed What $mutate returns, or whether the stored value changed if it returns null.
         */
        private function update_state( callable $mutate ) {
            global $wpdb;

            return $this->with_lock(
                $wpdb->options,
                WWP_ONBOARDING_STATE,
                function () use ( $mutate ) {
                    $state  = $this->get_fresh_state();
                    $result = $mutate( $state );
                    $saved  = $this->save_state( $state );

                    return null === $result ? $saved : $result;
                }
            );
        }

        /**
         * Whether the whole card has been dismissed.
         *
         * @since 2.3.0
         * @access public
         *
         * @return bool
         */
        public function is_dismissed() {
            $state = $this->get_state();

            return (bool) $state['dismissed'];
        }

        /**
         * Set (or clear) the whole-card dismissal flag.
         *
         * Re-opening a dismissed card (a dismissed → shown transition) increments the re-entry
         * counter that onboarding telemetry reports, so the write and the count stay in one place and
         * no caller has to remember to bump it.
         *
         * While the checklist is turned off, `dismissed` stays forced to true and the value is kept
         * for Undo to restore instead (see {@see self::set_turned_off()}).
         *
         * @since 2.3.0
         * @since 2.3.1 Write under the state lock so a concurrent write is not lost.
         * @since 2.3.1 Keep `dismissed` true while the checklist is turned off.
         * @access public
         *
         * @param bool $dismissed Whether the card is dismissed.
         * @return bool True if the stored value changed.
         */
        public function set_dismissed( $dismissed ) {
            $dismissed = (bool) $dismissed;

            return $this->update_state(
                function ( array &$state ) use ( $dismissed ) {
                    // Nothing is shown while turned off, so this is no re-entry: record it for Undo.
                    if ( $state['turned_off'] ) {
                        $state['dismissed_before_turn_off'] = $dismissed;
                        return;
                    }

                    // A re-entry is the card being shown again after it was dismissed.
                    if ( $state['dismissed'] && ! $dismissed ) {
                        ++$state['reentry_count'];
                    }

                    $state['dismissed'] = $dismissed;
                }
            );
        }

        /**
         * Whether the checklist has been turned off ("Don't show this again").
         *
         * Separate from {@see self::is_dismissed()}: a dismissed card still shows a summary bar with a
         * way back, while a turned-off checklist shows nothing at all.
         *
         * @since 2.3.1
         * @access public
         *
         * @return bool
         */
        public function is_turned_off() {
            $state = $this->get_state();

            return (bool) $state['turned_off'];
        }

        /**
         * Turn the checklist off, or back on (Undo).
         *
         * Turning it off also sets `dismissed`, because the add-ons' WooCommerce "Things to do next"
         * tasks read only that flag to decide onboarding is finished. The previous `dismissed` value is
         * kept and restored on Undo. Step progress and celebrations are untouched, so turning it back on
         * restores the card exactly as it was. Undo writes `dismissed` directly, so it is not counted as
         * a re-entry.
         *
         * @since 2.3.1
         * @access public
         *
         * @param bool $turned_off Whether the checklist is turned off.
         * @return bool True if the stored value changed.
         */
        public function set_turned_off( $turned_off ) {
            $turned_off = (bool) $turned_off;

            return $this->update_state(
                function ( array &$state ) use ( $turned_off ) {
                    if ( $turned_off && ! $state['turned_off'] ) {
                        $state['dismissed_before_turn_off'] = $state['dismissed'];
                        $state['dismissed']                 = true;
                    } elseif ( ! $turned_off && $state['turned_off'] ) {
                        $state['dismissed'] = ! empty( $state['dismissed_before_turn_off'] );
                        unset( $state['dismissed_before_turn_off'] );
                    }

                    $state['turned_off'] = $turned_off;
                }
            );
        }

        /**
         * How many times the card has been re-opened after being dismissed.
         *
         * @since 2.3.0
         * @access public
         *
         * @return int
         */
        public function get_reentry_count() {
            $state = $this->get_state();

            return (int) $state['reentry_count'];
        }

        /**
         * Get the install/first-seen timestamp, lazily setting it on first read.
         *
         * The onboarding card measures "time since setup began" from this value, so it must be the
         * moment the store first became aware of the card rather than the plugin's own install time.
         *
         * @since 2.3.0
         * @since 2.3.1 Write under the state lock so a concurrent write is not lost.
         * @access public
         *
         * @return int Unix timestamp (UTC).
         */
        public function get_install_ts() {
            $state = $this->get_state();

            if ( $state['install_ts'] > 0 ) {
                return $state['install_ts'];
            }

            return $this->update_state(
                function ( array &$state ) {
                    // Another request may have set it since the cached read above.
                    if ( $state['install_ts'] <= 0 ) {
                        $state['install_ts'] = time();
                    }

                    return $state['install_ts'];
                }
            );
        }

        /**
         * First-completion timestamp for a step, or 0 if never completed.
         *
         * @since 2.3.0
         * @access public
         *
         * @param string $step_id Step identifier.
         * @return int Unix timestamp (UTC), or 0.
         */
        public function get_completed_ts( $step_id ) {
            $state = $this->get_state();

            return isset( $state['completed_ts'][ $step_id ] ) ? (int) $state['completed_ts'][ $step_id ] : 0;
        }

        /**
         * Record a step's first completion. First write wins: a step already completed keeps its
         * original timestamp so "completed on" never moves if the step is re-detected later.
         *
         * @since 2.3.0
         * @since 2.3.1 Write under the state lock so a concurrent write is not lost.
         * @access public
         *
         * @param string $step_id Step identifier.
         * @return int The stored completion timestamp (the original if it already existed).
         */
        public function mark_completed( $step_id ) {
            $step_id = (string) $step_id;
            $stored  = $this->get_completed_ts( $step_id );

            if ( $stored > 0 ) {
                return $stored;
            }

            return $this->update_state(
                function ( array &$state ) use ( $step_id ) {
                    if ( empty( $state['completed_ts'][ $step_id ] ) || (int) $state['completed_ts'][ $step_id ] <= 0 ) {
                        $state['completed_ts'][ $step_id ] = time();
                    }

                    return (int) $state['completed_ts'][ $step_id ];
                }
            );
        }

        /**
         * Whether a section's one-time celebration has already fired.
         *
         * @since 2.3.0
         * @access public
         *
         * @param string $section_plugin Section identifier (the registering plugin's slug).
         * @return bool
         */
        public function is_celebrated( $section_plugin ) {
            $state = $this->get_state();

            return ! empty( $state['celebrated'][ $section_plugin ] );
        }

        /**
         * Mark a section's one-time celebration as fired. First write wins.
         *
         * @since 2.3.0
         * @since 2.3.1 Write under the state lock so concurrent celebrations are not lost.
         * @access public
         *
         * @param string $section_plugin Section identifier (the registering plugin's slug).
         * @return int The stored celebration timestamp (the original if it already existed).
         */
        public function mark_celebrated( $section_plugin ) {
            $section_plugin = (string) $section_plugin;
            $state          = $this->get_state();

            if ( ! empty( $state['celebrated'][ $section_plugin ] ) ) {
                return (int) $state['celebrated'][ $section_plugin ];
            }

            return $this->update_state(
                function ( array &$state ) use ( $section_plugin ) {
                    if ( empty( $state['celebrated'][ $section_plugin ] ) ) {
                        $state['celebrated'][ $section_plugin ] = time();
                    }

                    return (int) $state['celebrated'][ $section_plugin ];
                }
            );
        }

        /**
         * Whether the celebration baseline still has to check the registered sections: true until the
         * first check runs, and again after any plugin is activated or updated.
         *
         * @since 2.3.1
         * @access public
         *
         * @return bool
         */
        public function is_baseline_pending() {
            $state = $this->get_state();

            return $state['baseline_pending'];
        }

        /**
         * Ask the celebration baseline to check the registered sections again, so a section a plugin
         * activation or update has just added is baselined on the next eligible request.
         *
         * @since 2.3.1
         * @access public
         *
         * @return bool True if the flag was raised by this call.
         */
        public function rearm_baseline() {
            $state = $this->get_state();

            if ( $state['baseline_pending'] ) {
                return false;
            }

            return $this->update_state(
                function ( array &$state ) {
                    $state['baseline_pending'] = true;
                }
            );
        }

        /**
         * Record the celebration baseline for every section not seen before: mark the ones already at
         * 100% as celebrated without playing anything (flagged in `baseline_celebrated`), so work done
         * before the store first saw a section is never congratulated. A section is baselined once; on
         * later calls it is skipped, so finishing it afterwards still celebrates. Sections already
         * celebrated keep their original timestamp. Clears the pending flag.
         *
         * @since 2.3.1
         * @access public
         *
         * @param array<string,bool> $sections Whether each registered section is at 100%, keyed by plugin.
         * @return bool True if the state changed.
         */
        public function seed_celebration_baseline( $sections ) {
            return $this->update_state(
                function ( array &$state ) use ( $sections ) {
                    $now = time();

                    foreach ( $sections as $section_plugin => $is_complete ) {
                        if ( isset( $state['baseline_sections'][ $section_plugin ] ) ) {
                            continue;
                        }

                        $state['baseline_sections'][ $section_plugin ] = $now;

                        if ( $is_complete && empty( $state['celebrated'][ $section_plugin ] ) ) {
                            $state['celebrated'][ $section_plugin ]          = $now;
                            $state['baseline_celebrated'][ $section_plugin ] = true;
                        }
                    }

                    $state['baseline_pending'] = false;
                }
            );
        }

        /**
         * Whether a section's celebration was recorded by the baseline rather than played, so the time
         * it actually reached 100% is unknown.
         *
         * @since 2.3.1
         * @access public
         *
         * @param array  $state          Card-level state snapshot from {@see self::get_state()}.
         * @param string $section_plugin Section identifier.
         * @return bool
         */
        public function is_baseline_celebration( $state, $section_plugin ) {
            return ! empty( $state['baseline_celebrated'][ $section_plugin ] );
        }

        /**
         * The blog-prefixed user-meta key for per-user UI state.
         *
         * Prefixing with {@see wpdb::get_blog_prefix()} scopes the value to the current site so the
         * same account collapses sections independently on each site of a network.
         *
         * @since 2.3.0
         * @access private
         *
         * @return string
         */
        private function ui_state_meta_key() {
            global $wpdb;

            return $wpdb->get_blog_prefix() . WWP_ONBOARDING_UI_STATE_META;
        }

        /**
         * Get a user's per-site UI state (which sections they have collapsed).
         *
         * @since 2.3.0
         * @access public
         *
         * @param int $user_id User ID.
         * @return array{collapsed:array<string,bool>}
         */
        public function get_ui_state( $user_id ) {
            $stored = get_user_meta( (int) $user_id, $this->ui_state_meta_key(), true );

            if ( ! is_array( $stored ) ) {
                $stored = array();
            }

            $collapsed = isset( $stored['collapsed'] ) && is_array( $stored['collapsed'] ) ? $stored['collapsed'] : array();

            return array( 'collapsed' => array_map( 'boolval', $collapsed ) );
        }

        /**
         * Set the collapsed flag for one section in a user's per-site UI state.
         *
         * @since 2.3.0
         * @since 2.3.1 Write under a per-user lock from a fresh read so concurrent collapses are not lost.
         * @access public
         *
         * @param int    $user_id        User ID.
         * @param string $section_plugin Section identifier (the registering plugin's slug).
         * @param bool   $collapsed      Whether that section is collapsed.
         * @return bool True on success.
         */
        public function set_section_collapsed( $user_id, $section_plugin, $collapsed ) {
            global $wpdb;

            $user_id  = (int) $user_id;
            $meta_key = $this->ui_state_meta_key();

            return $this->with_lock(
                $wpdb->usermeta,
                $user_id . '|' . $meta_key,
                function () use ( $user_id, $meta_key, $section_plugin, $collapsed ) {
                    // Drop this request's cached user meta so the change starts from what is stored now.
                    wp_cache_delete( $user_id, 'user_meta' );

                    $state = $this->get_ui_state( $user_id );
                    $state['collapsed'][ (string) $section_plugin ] = (bool) $collapsed;

                    return (bool) update_user_meta( $user_id, $meta_key, $state );
                }
            );
        }
    }
}
