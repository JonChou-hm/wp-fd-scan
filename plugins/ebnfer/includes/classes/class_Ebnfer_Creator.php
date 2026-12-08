<?php
//error_reporting(E_ALL|E_STRICT);
 
// Possibly make an option for this
define('META', '');
 
// parser
define('EBNF_OPERATOR_TOKEN', 1);
define('EBNF_LITERAL_TOKEN', 2);
define('EBNF_WHITESPACE_TOKEN', 3);
define('EBNF_IDENTIFIER_TOKEN', 4);
 
// rendering
define('FONT', 3);
define('UNIT', 10);
define('AW', 3);        

class Ebnfer_Creator {
    private $parser;
    private $renderer;    
    function __construct() {
        $this->parser   = new Ebnfer_Parser;
        $this->renderer = new Ebnfer_Renderer;
    }
    public function create_diagram($input, $format, $file, $arrows = false) {
        try {
            // Get tokens from input
            $tokens = $this->parser->ebnf_scan($input, true);
            // Create XML
            $dom = $this->parser->ebnf_parse_syntax($tokens);
            if ($format == 'xml') {
                header('Content-Type: application/xml');
                echo $dom->saveXML();
            } else {
                // Render XML
                $this->renderer->set_arrows($arrows);
                imagepng($this->renderer->render_node($dom->firstChild, true), EBNFER_PATH . "/images/$file.png");
            }
        } catch (Exception $e) {            
            $dom    = new DOMDocument();
            $syntax = $dom->createElement("syntax");
            $syntax->setAttribute('title', 'EBNF - Syntax Error');
            $syntax->setAttribute('meta', $e->getMessage());
            $dom->appendChild($syntax);
            imagepng($this->renderer->render_node($dom->firstChild, true), EBNFER_PATH . "/images/$file.png");
        }         
    }   
}
class Ebnfer_Renderer {
    private $white;
    private $black;
    private $blue;
    private $red;
    private $green;
    private $silver;    
    
    private $term;
    private $rule;
    private $literal;
    private $bg;
    
    private $arrows = false;
        
    public function set_arrows($arrows) {
        $this->arrows = $arrows;
    }    
    public function render_node($node, $lefttoright) { 
      if ($node->nodeName=='identifier' || $node->nodeName=='terminal') {
        $text = $node->getAttribute('value');
        $w = imagefontwidth(FONT)*(strlen($text)) + 4*UNIT;
        $h = 2*UNIT;
        $im = $this->create_image($w, $h);
     
        if ($node->nodeName!='terminal') {
            imagerectangle($im, UNIT, 0, $w-UNIT-1, $h-1, $this->black);
          imagestring($im, FONT, 2*UNIT, ($h-imagefontheight(FONT))/2,   $text, $this->term);
        } else {
          if ($text!="...")
              $this->rr($im, UNIT, 0, $w-UNIT-1, $h-1, UNIT/2, $this->black);
          imagestring($im, FONT, 2*UNIT, ($h-imagefontheight(FONT))/2,
            $text, $text!="..."?$this->literal:$this->black);
        }
        // horizontals coming right off of nodes
        imageline($im,0,UNIT, UNIT, UNIT, $this->black);
        imageline($im,$w-UNIT,UNIT, $w+1, UNIT, $this->black);
        return $im;
        } else if ($node->nodeName=='option' || $node->nodeName=='loop') {
            if ($node->nodeName=='loop')
                $lefttoright = ! $lefttoright;
            $inner = $this->render_node($node->firstChild, $lefttoright); // recurse
        
            // Size of image portion to create
            $w = imagesx($inner)+6*UNIT;
            $h = imagesy($inner)+2*UNIT;
            $im = $this->create_image($w, $h);
            imagecopy($im, $inner, 3*UNIT, 2*UNIT, 0,0, imagesx($inner), imagesy($inner));
            imageline($im,0,UNIT, $w, UNIT, $this->black);
    
            $this->arrow($im, $w/2+UNIT/2, UNIT, $node->nodeName=='loop'?!$lefttoright:$lefttoright);
            $this->arrow($im, 3*UNIT, 3*UNIT, $lefttoright);
            $this->arrow($im, $w-2*UNIT, 3*UNIT, $lefttoright);
            
            // Loop bottom corners - NOT single passes
                 
imageline($im,2*UNIT, 3*UNIT,3*UNIT, 3*UNIT, $black);
            imageline($im,$w-3*UNIT-1,3*UNIT, $w-2*UNIT, 3*UNIT, $black);                 
                      
            imagearc(   $im,                    // L and R bottom L corner
                        2*UNIT       , 2*UNIT, 
                        2*UNIT      , 2*UNIT,
                        90          , 180,
                        $this->black
                );
            if ($lefttoright) {
                imagearc(   $im,                    // Upper left R to R
                            0       , 2*UNIT, 
                            2*UNIT      , 2*UNIT,
                            270          , 0,
                            $this->black
                    );                
            } else {
                 imagearc(   $im,                    // Upper left L to R
                            2*UNIT      , 2*UNIT, 
                            2*UNIT      , 2*UNIT,
                            180          , 270,
                            $this->black
                    );                
            }            
            imagearc(   $im,                    // Bottom r corner
                        $w-2*UNIT       , 2*UNIT, 
                        2*UNIT      , 2*UNIT,
                        0          , 90,
                        $this->black
                );   
            if ($lefttoright) {
              imagearc(   $im,                    // Upper R to L
                        $w       , 2*UNIT, 
                        2*UNIT      , 2*UNIT,
                        180          , 270,
                        $this->black
                );              
            } else {
              imagearc(   $im,                    // Upper R to L
                        $w-2*UNIT       , 2*UNIT, 
                        2*UNIT      , 2*UNIT,
                        270          , 0,
                        $this->black
                );                
            }                                  
            return $im;
    } else if ($node->nodeName=='sequence') {
        $inner = $this->render_childs($node, $lefttoright);
        if (!$lefttoright)
            $inner = array_reverse($inner);
        $w = count($inner)*UNIT-UNIT; $h = 0;
        for ($i = 0; $i<count($inner); $i++) {
            $w += imagesx($inner[$i]);
            $h = max($h, imagesy($inner[$i]));
        } $im = $this->create_image($w, $h);
        imagecopy($im, $inner[0], 0, 0, 0,0, imagesx($inner[0]), imagesy($inner[0]));
        $x = imagesx($inner[0])+UNIT;
        for ($i = 1; $i<count($inner); $i++) {
            // Arrows in between nodes            
            imageline($im, $x-UNIT-1, UNIT, $x, UNIT, $this->black);
            $this->arrow($im, $x, UNIT, $lefttoright);
            imagecopy($im, $inner[$i], $x, 0, 0,0, imagesx($inner[$i]), imagesy($inner[$i]));
            $x += imagesx($inner[$i])+UNIT;
        } return $im;
    } else if ($node->nodeName=='choise') {
        $inner = $this->render_childs($node, $lefttoright);
        $h = (count($inner)-1)*UNIT; $w = 0;
        for ($i = 0; $i<count($inner); $i++) {
            $h += imagesy($inner[$i]);
            $w = max($w, imagesx($inner[$i]));
        } $w += 6*UNIT; $im = $this->create_image($w, $h); $y = 0;
        // Before and after block of choices 
        imageline($im, 0, UNIT, UNIT, UNIT, $this->black);        
        imagearc(   $im,                    // L to D
            0       , 2*UNIT, 
            2*UNIT      , 2*UNIT,
            270          , 0,
            $this->black
        );          
        imageline($im, $w-UNIT, UNIT, $w, UNIT, $this->black);
        imagearc(   $im,                    // U to R
            $w      , 2*UNIT, 
            2*UNIT      , 2*UNIT,
            180          , 270,
            $this->black
        );         
        for ($i = 0; $i<count($inner); $i++) {
            // Lines before and after choices that connect to verticals
            if ($i)
                imageline($im, 2*UNIT, $y+UNIT, $w-2*UNIT, $y+UNIT, $this->black);
            else
                imageline($im, UNIT, $y+UNIT, $w-UNIT, $y+UNIT, $this->black);
            if ($i) {
                imagearc(   $im,                    // D to R
                    2*UNIT      , $y, 
                    2*UNIT      , 2*UNIT,
                    90          , 180,
                    $this->black
                );
                imagearc(   $im,                    // D to R
                    $w-2*UNIT      , $y, 
                    2*UNIT      , 2*UNIT,
                    0          , 90,
                    $this->black
                );                  
            }
            imagecopy($im, $inner[$i], 3*UNIT, $y, 0,0, imagesx($inner[$i]), imagesy($inner[$i]));
            $this->arrow($im, 3*UNIT, $y+UNIT, $lefttoright);
            $this->arrow($im, $w-2*UNIT, $y+UNIT, $lefttoright);
            $top = $y + UNIT;
            $y += imagesy($inner[$i])+UNIT;
        }
        // Verticals off of which choice go
        imageline($im, UNIT, 2*UNIT, UNIT, $top-UNIT, $this->black);
        imageline($im, $w-UNIT, 2*UNIT, $w-UNIT, $top-UNIT, $this->black);
        return $im;
    } else if ($node->nodeName=='syntax') {
        $title = $node->getAttribute('title');
        $meta = $node->getAttribute('meta');
        $node = $node->firstChild;
        $names = array();
        $images = array();
        while ($node!=null) {
           $names[] = $node->getAttribute('name');
           $im = $this->render_node($node->firstChild, $lefttoright); // Recurse
           $images[] = $im;
           $node = $node->nextSibling;
        } $wn  = 0; $wr = 0; $h = 5*UNIT;
        for ($i = 0; $i<count($images); $i++) {
          $wn = max($wn, imagefontwidth(FONT)*strlen($names[$i]));
          $wr = max($wr, imagesx($images[$i]));
          $h += imagesy($images[$i])+2*UNIT;
        }
        if ($title=='') $h -= 2*UNIT;
        if ($meta=='') $h -= 2*UNIT;
        $w = max($wr+$wn+3*UNIT, imagefontwidth(1)*strlen($meta)+2*UNIT);
        $im = $this->create_image($w, $h);
        $y = 2*UNIT;
        if ($title!='') {
          imagestring($im, FONT, UNIT, (2*UNIT-imagefontheight(FONT))/2,
          $title, $this->title);
          imageline($im, 0, 2*UNIT, $w, 2*UNIT, $this->title);
          $y += 2*UNIT;
        }
        for ($i = 0; $i<count($images); $i++) {
          imagestring($im, FONT, UNIT, $y-UNIT+(2*UNIT-imagefontheight(FONT))/2, $names[$i], $this->rule);
          imagecopy($im, $images[$i], $wn+2*UNIT, $y, 0,0, imagesx($images[$i]) , imagesy($images[$i]));
          // Big horizontal start and ends
          imageline($im, UNIT, $y+UNIT, $wn+2*UNIT, $y+UNIT, $this->black);
          imageline($im, $wn+2*UNIT+imagesx($images[$i])-1, $y+UNIT, $w-UNIT, $y+UNIT, $this->black);
          imageline($im, $w-UNIT, $y+UNIT/2, $w-UNIT ,$y+1.5*UNIT, $this->black);
          $y += 2*UNIT + imagesy($images[$i]);
        }
        imagestring($im, 1, UNIT, $h-2*UNIT+(2*UNIT-imagefontheight(1))/2,
          $meta, $this->silver);
        $this->rr($im, 0,0,$w-1, $h-1, UNIT/2, $this->title);      
        return $im;
      }
    }  
    private function render_childs($node, $lefttoright) {
       $childs = array();
       $node = $node->firstChild;
       while ($node!=null) {
         $childs[] = $this->render_node($node, $lefttoright);
         $node = $node->nextSibling;
       } return $childs;
    }  
    private function rr($im, $x1, $y1, $x2, $y2, $r){
      imageline($im, $x1+$r, $y1, $x2-$r, $y1, $this->black);
      imageline($im, $x1+$r, $y2, $x2-$r, $y2, $this->black);
      imageline($im, $x1, $y1+$r, $x1, $y2-$r, $this->black);
      imageline($im, $x2, $y1+$r, $x2, $y2-$r, $this->black);
      imagearc($im, $x1+$r, $y1+$r, 2*$r, 2*$r, 180, 270, $this->black);
      imagearc($im, $x2-$r, $y1+$r, 2*$r, 2*$r, 270, 360, $this->black);
      imagearc($im, $x1+$r, $y2-$r, 2*$r, 2*$r, 90, 180, $this->black);
      imagearc($im, $x2-$r, $y2-$r, 2*$r, 2*$r, 0, 90, $this->black);
    }
     
    private function create_image($w, $h) {
      $im = imagecreatetruecolor($w, $h) or die("no img");
      imageantialias($im, true);
      $this->white  = imagecolorallocate ($im, 255, 255, 255);
      $this->black  = imagecolorallocate ($im, 0, 0, 0);
      $this->blue   = imagecolorallocate ($im, 0, 0, 255);
      $this->red    = imagecolorallocate ($im, 255, 0, 0);
      $this->green  = imagecolorallocate ($im, 0, 200, 0);
      $this->silver = imagecolorallocate ($im, 127, 127, 127);
      
      $this->rule   = imagecolorallocate ($im, 0x05, 0x32, 0x6D);
      $this->term   = imagecolorallocate ($im, 0x39, 0x92, 0x00);      
      $this->literal= imagecolorallocate ($im, 0xA6, 0x66, 0x00);
      $this->bg     = imagecolorallocate ($im, 0xFF, 0xFF, 0xFF);
      $this->title  = imagecolorallocate ($im, 0xA6, 0x00, 0x00);
      
      imagefilledrectangle($im, 0,0,$w,$h,$this->bg);
      return $im;
    }
     
    private function arrow($image, $x, $y, $lefttoright) {
      if (! $this->arrows)
          return;
      if (!$lefttoright)
        imagefilledpolygon($image,
          array($x, $y-UNIT/3, $x-UNIT, $y, $x, $y+UNIT/3), 3, $this->black);
      else
        imagefilledpolygon($image,
          array($x-UNIT, $y-UNIT/3, $x, $y, $x-UNIT, $y+UNIT/3), 3, $this->black);
    }  
}
class Ebnfer_Parser {
    private $ebnf_lexemes; 
    private $tokens;   
    function __construct() {        
        // lexemes
        $this->ebnf_lexemes[] = array( 'type' => EBNF_OPERATOR_TOKEN,    'expr' => '[={}()|.;[\]]' );
        $this->ebnf_lexemes[] = array( 'type' => EBNF_LITERAL_TOKEN,     'expr' => "\"[^\"]*\"" );
        $this->ebnf_lexemes[] = array( 'type' => EBNF_LITERAL_TOKEN,     'expr' => "'[^']*'" );
        $this->ebnf_lexemes[] = array( 'type' => EBNF_IDENTIFIER_TOKEN,  'expr' => "[a-zA-Z0-9_-]+" );
        $this->ebnf_lexemes[] = array( 'type' => EBNF_WHITESPACE_TOKEN,  'expr' => "\\s+" );                        
    }
    // Scan input - validate - and create tokens 
    public function ebnf_scan($input) {        
        $i = 0; 
        $n = strlen($input); 
        $m = count($this->ebnf_lexemes); 
        $this->tokens = array();
        while ($i < $n) {
            $j = 0;
            while ($j < $m &&
            preg_match("/^{$this->ebnf_lexemes[$j]['expr']}/", substr($input, $i), $matches)==0) $j++;
            if ($j<$m) {
                if ($this->ebnf_lexemes[$j]['type']!= EBNF_WHITESPACE_TOKEN)
                    $this->tokens[] = array(  'type'  => $this->ebnf_lexemes[$j]['type'],
                                        'value' => $matches[0], 'pos' => $i);
                $i += strlen($matches[0]);
            } else
                throw new Exception("Invalid token '" . substr($input, $i-5, 10) . "' at position: $i");
        } return $this->tokens;
    } 
    public function ebnf_parse_syntax() {
      $dom = new DOMDocument();
      $syntax = $dom->createElement("syntax");
      $syntax->setAttribute('meta', META);
      $dom->appendChild($syntax);
      $i = 0; $token = $this->tokens[$i++];
      if ($token['type'] == EBNF_LITERAL_TOKEN) {
        $syntax->setAttribute('title',
          stripcslashes(substr($token['value'], 1, strlen($token['value'])-2 )));
        $token = $this->tokens[$i++];
      }
      if (!$this->ebnf_check_token($token, EBNF_OPERATOR_TOKEN, '{') )
        throw new Exception("Syntax must start with '{': {$token['pos']}");
      $token = $this->tokens[$i];
      while ($i < count($this->tokens) && $token['type'] == EBNF_IDENTIFIER_TOKEN) {
        $syntax->appendChild($this->ebnf_parse_production($dom, $this->tokens, $i));
        if ($i<count($this->tokens)) $token = $this->tokens[$i];
      } $i++; if (!$this->ebnf_check_token($token, EBNF_OPERATOR_TOKEN, '}'))
        throw new Exception("Syntax must end with '}': ".$this->tokens[count($this->tokens)-1]['pos']);
      if ($i<count($this->tokens)) {
        $token = $this->tokens[$i];
        if ($token['type'] == EBNF_LITERAL_TOKEN) {
          $syntax->setAttribute('meta',
            stripcslashes(substr($token['value'], 1, strlen($token['value'])-2 )));
        }
      }
        return $dom;
    }   
private function ebnf_check_token($token, $type, $value) {
  return $token['type']==$type && $token['value']==$value;
}
private function ebnf_parse_production(&$dom, &$tokens, &$i) {
  $token = $tokens[$i++];
  if ($token['type']!=EBNF_IDENTIFIER_TOKEN)
    throw new Exception("Production must start with an identifier'{': {$token['pos']}");
  $production = $dom->createElement("rule");
  $production->setAttribute('name', $token['value']);
  $token = $tokens[$i++];
  if (!$this->ebnf_check_token($token, EBNF_OPERATOR_TOKEN, "="))
    throw new Exception("Identifier must be followed by '=': {$token['pos']}");
  $production->appendChild( $this->ebnf_parse_expression($dom, $tokens, $i));
  $token = $tokens[$i++];
  if (!$this->ebnf_check_token($token, EBNF_OPERATOR_TOKEN, '.')
    && !$this->ebnf_check_token($token, EBNF_OPERATOR_TOKEN, ';'))
    throw new Exception("Rule must end with '.' or ';' : {$token['pos']}");
  return $production;
}
 
private function ebnf_parse_expression(&$dom, &$tokens, &$i) {
  $choise = $dom->createElement("choise");
  $choise->appendChild($this->ebnf_parse_term($dom, $tokens, $i));
  $token=$tokens[$i]; $mul = false;
  while ($this->ebnf_check_token($token, EBNF_OPERATOR_TOKEN, '|')) {
    $i++;
    $choise->appendChild($this->ebnf_parse_term($dom, $tokens, $i));
    $token=$tokens[$i]; $mul = true;
  } return $mul ? $choise : $choise->removeChild($choise->firstChild);
}
 
private function ebnf_parse_term(&$dom, &$tokens, &$i) {
  $sequence = $dom->createElement("sequence");
  $factor = $this->ebnf_parse_factor($dom, $tokens, $i);
  $sequence->appendChild($factor);
  $token=$tokens[$i]; $mul = false;
  while ($token['value']!='.' && $token['value']!='=' && $token['value']!='|'
    && $token['value']!=')' && $token['value']!=']' && $token['value']!='}') {
    $sequence->appendChild($this->ebnf_parse_factor($dom, $tokens, $i));
    $token=$tokens[$i]; $mul = true;
  } return $mul ? $sequence: $sequence->removeChild($sequence->firstChild);
}
 
private function ebnf_parse_factor(&$dom, &$tokens, &$i) {
  $token = $tokens[$i++];
  if ($token['type']==EBNF_IDENTIFIER_TOKEN) {
    $identifier = $dom->createElement("identifier");
    $identifier->setAttribute('value', $token['value']);
    return $identifier;
  } if ($token['type']==EBNF_LITERAL_TOKEN){
    $literal = $dom->createElement("terminal");
    $literal->setAttribute('value', stripcslashes(substr($token['value'], 1, strlen($token['value'])-2 )));
    return $literal;
  } if ($this->ebnf_check_token($token, EBNF_OPERATOR_TOKEN, '(')) {
    $expression =$this->ebnf_parse_expression($dom, $tokens, $i);
    $token = $tokens[$i++];
    if (!$this->ebnf_check_token($token, EBNF_OPERATOR_TOKEN, ')'))
      throw new Exception("Group must end with ')': {$token['pos']}");
    return $expression;
  } if ($this->ebnf_check_token($token, EBNF_OPERATOR_TOKEN, '[')) {
    $option = $dom->createElement("option");
    $option->appendChild($this->ebnf_parse_expression($dom, $tokens, $i));
    $token = $tokens[$i++];
    if (!$this->ebnf_check_token($token, EBNF_OPERATOR_TOKEN, ']'))
      throw new Exception("Option must end with ']': {$token['pos']}");
    return $option;
  } if ($this->ebnf_check_token($token, EBNF_OPERATOR_TOKEN, '{')) {
    $loop = $dom->createElement("loop");
    $loop->appendChild($this->ebnf_parse_expression($dom, $tokens, $i));
    $token = $tokens[$i++];
    if (!$this->ebnf_check_token($token, EBNF_OPERATOR_TOKEN, '}'))
      throw new Exception("Loop must end with '}': {$token['pos']}");
    return $loop;
  }
  throw new Exception("Factor expected: {$token['pos']}");
}           
}
?>