<?php
namespace LSDPACCON;

class Shortcodes extends Base
{
    public $options;

    public function init()
    {
        add_shortcode('listdom-received-inquiries', [$this, 'received']);
        add_shortcode('listdom-sent-inquiries', [$this, 'sent']);
    }

    public function received($atts)
    {
        // Listdom Pre Shortcode
        $pre = apply_filters('lsd_pre_shortcode', '', $atts, 'listdom-received-inquiries');
        if (trim($pre)) return $pre;

        // Received Inquiries
        ob_start();
        include $this->template('shortcodes/received-inquiries.php');
        return \LSD_Kses::page(ob_get_clean());
    }

    public function sent($atts)
    {
        // Listdom Pre Shortcode
        $pre = apply_filters('lsd_pre_shortcode', '', $atts, 'listdom-sent-inquiries');
        if (trim($pre)) return $pre;

        // Sent Inquiries
        ob_start();
        include $this->template('shortcodes/sent-inquiries.php');
        return \LSD_Kses::page(ob_get_clean());
    }
}
