<?php

class FEIT_Admin
{
    private $eit_settings_options;

    public function __construct()
    {
        add_action('admin_menu', array($this, 'eit_settings_add_plugin_page'));
        add_action('admin_init', array($this, 'eit_settings_page_init'));
    }

    public function eit_settings_add_plugin_page()
    {
        add_menu_page(
            'IzınIzın',
            'İzinizin',
            'manage_options',
            'custom-izin-page',
            array($this, 'eit_settings_create_admin_page'), // function
            plugin_dir_url(__FILE__) . 'images/izin.png'
        );
    }

    public function eit_settings_create_admin_page()
    {
        $this->eit_settings_options = get_option('eit_settings_option_name');
?>
        <div class="wrap">
            <h2>Elektronik İzin Toplama Ayarları</h2>
            <?php settings_errors(); ?>
            <div class="notice notice-error is-dismissible" id="eit-notice-fail" style="border-color: #d63638; display: none;">
                <p style="color: black; max-height: 70px; overflow-y: scroll;"></p>
            </div>
            <form onsubmit="return checkApiKey()" method="post" action="options.php">
                <?php
                settings_fields('eit_settings_option_group');
                do_settings_sections('eit-settings-admin');
                ?>
                <p style="font-size: 14px; font-weight: 600;">Not: Bu bilgilerin kaydedilmesi için Figensoft teknik ekibine ulaşınız. Tel: (212) 346 0944 Email: info@figensoft.com </p>
                <input type="submit" name="submit" id="submit" class="button button-primary" value="Değişiklikleri Kaydet">
            </form>
        </div>
        <script>
            function checkApiKey() {
                var apiKey = document.getElementById("api_key").value;
                var url = document.getElementById("form_url").value;
                var isValidUrl = false;
                var uri = "http://ext.figensoft.com/SPresult/default.aspx?oprtn=rpt_izinizin_form_get&spresultkey=spresult-94C6-48B9-A54A-CC514A16005D&apikey=" + apiKey;

                var xHttp = new XMLHttpRequest();
                xHttp.open("GET", uri, false);
                xHttp.send();
                var myJSON = JSON.parse(xHttp.response);

                const links = [];
                for (var i = 0; i < myJSON['Table'].length; i++) {
                    var elem = myJSON['Table'][i]['FormLink'];
                    links.push(elem);
                    if (url == elem) {
                        isValidUrl = true;
                    }
                }

                if (!isValidUrl) {
                    var fail_msg = "Api Key ile Form Url eşleşmemektedir. Bu url adreslerinden birini kullanabilirsiniz: " + links.join(" ");
                    var fail_msg_doc = document.getElementById("eit-notice-fail");
                    fail_msg_doc.style.display = "inherit";
                    fail_msg_doc.firstElementChild.innerHTML = fail_msg;
                    return false;
                }
            }
        </script>
<?php }

    public function eit_settings_page_init()
    {
        register_setting(
            'eit_settings_option_group', // option_group
            'eit_settings_option_name', // option_name
            array($this, 'eit_settings_sanitize') // sanitize_callback
        );

        add_settings_section(
            'eit_settings_setting_section', // id
            'Kurulumu tamamlamak için üye ol sayfanıza aşağıdaki meta etiketini eklemeniz gerekmektedir.<xmp style="font-weight: 550; color: #d63638;"><meta name="figensoft_eit" content="eit_form"></xmp>', // title
            array($this, 'eit_settings_section_info'), // callback
            'eit-settings-admin' // page
        );

        add_settings_field(
            'api_key', // id
            'İzinİzin ApiKey', // title
            array($this, 'api_key_callback'), // callback
            'eit-settings-admin', // page
            'eit_settings_setting_section' // section
        );

        add_settings_field(
            'form_url', // id
            'İzinİzin Form Url', // title
            array($this, 'form_url_callback'), // callback
            'eit-settings-admin', // page
            'eit_settings_setting_section' // section
        );

        add_settings_field(
            'form_post', // id
            'Üyelik Formu Validasyon Bilgisi', // title
            array($this, 'form_post_callback'), // callback
            'eit-settings-admin', // page
            'eit_settings_setting_section' // section
        );

        add_settings_field(
            'save_button', // id
            'Üyelik Formu Kaydetme Bilgisi', // title
            array($this, 'save_button_callback'), // callback
            'eit-settings-admin', // page
            'eit_settings_setting_section' // section
        );

        add_settings_field(
            'form_email', // id
            'Üyelik Formu E-mail Bilgisi', // title
            array($this, 'form_email_callback'), // callback
            'eit-settings-admin', // page
            'eit_settings_setting_section' // section
        );

        add_settings_field(
            'form_phone', // id
            'Üyelik Formu Telefon Bilgisi', // title
            array($this, 'form_phone_callback'), // callback
            'eit-settings-admin', // page
            'eit_settings_setting_section' // section
        );

        add_settings_field(
            'other_data', // id
            'Üyelik Formu Diğer Alanlar', // title
            array($this, 'other_data_callback'), // callback
            'eit-settings-admin', // page
            'eit_settings_setting_section' // section
        );
    }

    public function eit_settings_sanitize($input)
    {
        $sanitary_values = array();
        if (isset($input['api_key'])) {
            $sanitary_values['api_key'] = sanitize_text_field($input['api_key']);
        }

        if (isset($input['form_url'])) {
            $sanitary_values['form_url'] = sanitize_text_field($input['form_url']);
        }

        if (isset($input['form_post'])) {
            $sanitary_values['form_post'] = sanitize_text_field($input['form_post']);
        }

        if (isset($input['save_button'])) {
            $sanitary_values['save_button'] = sanitize_text_field($input['save_button']);
        }

        if (isset($input['form_email'])) {
            $sanitary_values['form_email'] = sanitize_text_field($input['form_email']);
        }

        if (isset($input['form_phone'])) {
            $sanitary_values['form_phone'] = sanitize_text_field($input['form_phone']);
        }

        if (isset($input['other_data'])) {
            $sanitary_values['other_data'] = sanitize_text_field($input['other_data']);
        }

        return $sanitary_values;
    }

    public function eit_settings_section_info()
    {
    }

    public function api_key_callback()
    {
        printf(
            '<input class="regular-text" type="text" name="eit_settings_option_name[api_key]" id="api_key" value="%s" required> 
                    <p><i style="color: gray;">Figensoft tarafından tanımlanan Api Anahtarı</i></p>',
            isset($this->eit_settings_options['api_key']) ? esc_attr($this->eit_settings_options['api_key']) : ''
        );
    }

    public function form_url_callback()
    {
        printf(
            '<input class="regular-text" type="text" name="eit_settings_option_name[form_url]" id="form_url" value="%s" placeholder="https://izinizin.com/formurl" required>
                    <p><i style="color: gray;">Kullanmak istediğiniz formun url adresi</i></p>',
            isset($this->eit_settings_options['form_url']) ? esc_attr($this->eit_settings_options['form_url']) : ''
        );
    }

    public function form_post_callback()
    {
        printf(
            '<input class="regular-text" type="text" name="eit_settings_option_name[form_post]" id="form_post" value="%s" required>
                    <p><i style="color: gray;">Kullanıcı üye bilgilerini alırken kullandığınız form bilgisi</i></p>',
            isset($this->eit_settings_options['form_post']) ? esc_attr($this->eit_settings_options['form_post']) : ''
        );
    }

    public function save_button_callback()
    {
        printf(
            '<input class="regular-text" type="text" name="eit_settings_option_name[save_button]" id="save_button" value="%s" required>
                    <p><i style="color: gray;">Kullanıcı üye bilgilerini alırken kullandığınız "üye ol" butonu bilgisi</i></p>',
            isset($this->eit_settings_options['save_button']) ? esc_attr($this->eit_settings_options['save_button']) : ''
        );
    }

    public function form_email_callback()
    {
        printf(
            '<input class="regular-text" type="text" name="eit_settings_option_name[form_email]" id="form_email" value="%s" required>
                    <p><i style="color: gray;">Kullanıcı üye bilgilerini alırken kullandığınız email alan bilgisi</i></p>',
            isset($this->eit_settings_options['form_email']) ? esc_attr($this->eit_settings_options['form_email']) : ''
        );
    }

    public function form_phone_callback()
    {
        printf(
            '<input class="regular-text" type="text" name="eit_settings_option_name[form_phone]" id="form_phone" value="%s" required>
                    <p><i style="color: gray;">Kullanıcı üye bilgilerini alırken kullandığınız telefon alan bilgisi</i></p>',
            isset($this->eit_settings_options['form_phone']) ? esc_attr($this->eit_settings_options['form_phone']) : ''
        );
    }

    public function other_data_callback()
    {
        printf(
            '<textarea class="large-text" rows="6" name="eit_settings_option_name[other_data]" id="other_data" placeholder="{  
  &#34;AdSoyad&#34;:&#34;namesurname&#34;,
  &#34;Ad&#34;:&#34;name&#34;,
  &#34;Soyad&#34;:&#34;surname&#34;,
  &#34;TelefonNo&#34;:&#34;gsmNo&#34;,
  &#34;Meslek&#34;:&#34;info1&#34;,
  &#34;wcFormdakiAlan&#34;:&#34;izinizinFormAlan&#34;
}" required>%s</textarea>
                    <p><i style="color: gray;">Örnekte belirtilen formatta json girilmelidir. Sol tarafta woocoommerce form alan adı sağdaki alana karşılık gelen izin izin formu üzerindeki alan bilgisi eşleşecek şekilde oluşturulmalıdır.</i></p>',
            isset($this->eit_settings_options['other_data']) ? esc_attr($this->eit_settings_options['other_data']) : ''
        );
    }
}
if (is_admin())
    $eit_settings = new FEIT_Admin();

/*
 * Retrieve this value with:
 * $eit_settings_options = get_option( 'eit_settings_option_name' ); // Array of All Options
 * $api_key = $eit_settings_options['api_key']; // Api Key
 * $form_url = $eit_settings_options['form_url']; // Form Url
 * $form_post = $eit_settings_options['form_post']; // Form Post
 * $save_button = $eit_settings_options['save_button']; // Save Button
 */
