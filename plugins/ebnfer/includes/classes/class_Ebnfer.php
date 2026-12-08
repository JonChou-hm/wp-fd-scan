<?php
new Ebnfer;
class Ebnfer {
    // TODO: Create images on Post Update
    private $ebnf;
    function __construct() {        
        add_shortcode('ebnf' , array(&$this, 'ebnf_shortcode'));
        
        require_once EBNFER_PATH . '/includes/classes/class_Ebnfer_Creator.php';
        $this->ebnf = new Ebnfer_Creator;       
    }
    public function ebnf_shortcode($atts, $content = null) {              
        $arrows = false;
        $format = 'png';
        
        // Get user attributes        
        if (is_array($atts))
            extract($atts);
        
        // Clean up $contents        
        $find    = array(   '/[\s\h\v]|&nbsp;|&#160;/u'       , // whitespace!!!!!!!!   
                            '/&#8220;|&#8221;/' ,
                            '/&#8216;|&#8217;/');
        $replace = array(   ' '                 ,
                            '"'                 ,
                            "'");
        $content = preg_replace($find, $replace, $content);        
        $content = trim(strip_tags($content));                                                            
        $content = html_entity_decode($content, ENT_QUOTES, 'UTF-8');
                                               
        $hash = hash('md5', $arrows . $content, false);                
        // Check cache
        if (! file_exists(EBNFER_PATH . "/images/$hash.png")) {
            // Only create image if needed
            $this->ebnf->create_diagram($content, $format, $hash, $arrows);    
        }                        
        

        $href   =  EBNFER_URL . "/images/$hash.png";
        $title  = $title            ? 'title="'   . $title . '" '   : '';
        $alt    = 'alt="' . ($alt   ? $alt                          : 'EBNF Diagram') . '"';
        $link_l = ($link !== 'no')  ? '<a href="' . $href . '">'    : '';
        $link_r = ($link !== 'no')  ? '</a>'                        : '';         
        return $link_l . '<img ' . $title . $alt . 'src="' . $href . '" />' . $link_r;        
    }
}
?>