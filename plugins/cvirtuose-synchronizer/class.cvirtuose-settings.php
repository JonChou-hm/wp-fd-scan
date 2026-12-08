<?php

if (!class_exists('CVirtuose_Settings')) {
    class CVirtuose_Settings
    {
        public static $options;

        public function __construct()
        {
            self::$options = get_option('cvirtuose_options');
            add_action('admin_init', [$this, 'admin_init']);
        }

        public function admin_init()
        {
            register_setting('cvirtuose_group', 'cvirtuose_options', [$this, 'cvirtuose_validate']);
            register_setting('cvirtuose_synchro_group', 'cvirtuose_synchro');

            // Section Configuration du module
            add_settings_section(
                'cvirtuose_main_section',
                "Configuration du module",
                [$this, 'cvirtuose_how_it_works_callback'],
                'cvirtuose_page1'
            );

            add_settings_field(
                'cvirtuose_how_it_works',
                'Description',
                [$this, 'cvirtuose_description_field_callback'],
                'cvirtuose_page1',
                'cvirtuose_main_section',
            );

            add_settings_section(
                'cvirtuose_second_section',
                "Configuration du module",
                [$this, 'cvirtuose_how_it_works_callback'],
                'cvirtuose_page2'
            );

            add_settings_field(
                'cvirtuose_api_key',
                "Clé d'API CVirtuose",
                [$this, 'cvirtuose_api_key_field_callback'],
                'cvirtuose_page2',
                'cvirtuose_second_section',
            );

            add_settings_field(
                'cvirtuose_scope',
                "Scopes (OAuth)",
                [$this, 'cvirtuose_scopes_field_callback'],
                'cvirtuose_page2',
                'cvirtuose_second_section',
            );
	        // END - Section Configuration du module
        }

        public function cvirtuose_how_it_works_callback()
        {
            //
        }

        public function cvirtuose_description_field_callback()
        {

            ?>
            <span>
                Pour utiliser le module de CVirtuose dans votre projet Wordpress, vous devez enregistrer la clé
                d'API fournie par Folks et indiquer également le scope que vous souhaitez associer à votre token.<br>
                <b>Exemple : ["Candidate.write","JobOffer.read","AllJobOffer.read"]</b>
            </span>
            <?php
        }

        public function cvirtuose_api_key_field_callback()
        {

            ?>
                <input
                    type="text"
                    name="cvirtuose_options[api_key]"
                    id="cvirtuose_api_key"
                    value="<?php echo isset(self::$options['api_key']) ? esc_attr(self::$options['api_key']) : ''; ?>"
                />
            <?php
        }

        public function cvirtuose_scopes_field_callback()
        {

            ?>
                <input
                    type="text"
                    name="cvirtuose_options[scopes]"
                    id="cvirtuose_scope"
                    value="<?php echo isset(self::$options['scopes']) ? esc_attr(self::$options['scopes']) : ''; ?>"
                />
            <?php
        }

        /**
         * Function used to sanitize the inputs before submitting into the database.
         * @param $inputs
         * @return array
         */
        public function cvirtuose_validate($inputs)
        {
            $new_inputs = [];
            foreach ($inputs as $key => $value)
            {
                $new_inputs[$key] = sanitize_text_field($value);
            }
            return $new_inputs;
        }
    }
}