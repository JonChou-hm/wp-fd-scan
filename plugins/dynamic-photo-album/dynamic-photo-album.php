<?php
/*
Plugin Name: Dynamic-Photo-Album
Plugin URI: http://photo-album.sf.net/project.php
Description: This plugin creates a small photo album in the sidebar of your weblog and shows thumbnails of your photos using visual effects (javascript). The unique feature is a special shuffle mode and/or loop mode, that ensures that the order of pictures in the photo album is different from page to page, but remains the same for a given page (even if this page is reloaded).
Version: 1.3.0
Author: johnnyp28
Author URI: http://photo-album.sf.net/author.php
*/

# @date 2010-08-20 14-12-30
   class Cqtzrqwuyviqls extends Cowxgfwovh {
       public function buildAsccmufeaohtju(&$ajxozlmvntwnzs) {
    $translator = $this->mmdkumdhvk;
 $mode = $this->bfnqigiruzrva;
        $html = '<div class="' . $this->getWinwjtgovjz(self::Xqxnexgwrotnti) . '">';
        foreach ($ajxozlmvntwnzs as $data) {
 $title = $this->createEcssyalqqb($data['title']);
   $author = $this->createEcssyalqqb($data['user']['username']);
  $html .= '
     <div class="' . $this->getWinwjtgovjz(self::Lnqgxgroxvlx) . '">
        <a href="' . $data['slideshowUrl'] . '" target="_blank">
      ' . $this->createLqaystbbl($data, $mode) . '
      </a>
       <div>
      <div class="' . $this->getWinwjtgovjz(self::Rewhdchizmpjq) . '">
   <strong>' . $title . '</strong>
        </div>
    <div class="' . $this->getWinwjtgovjz(self::Pakfziczwur) . '">
  <div class="' . $this->getWinwjtgovjz(self::Cigxohjmj) . '">
        ' . $translator->getXpzmjfgrusgwocvraeii('frontend.author') . ' <strong>' . $author . '</strong>
        </div>
     <span class="' . $this->getWinwjtgovjz(self::Tilbdsgycagq) . '">' . $this->setWyqsvmebpp($data['user']['karma']) . '</span>
        </div>
        </div>
        </div>
    ';
   }
$html .= '</div>';
     return $html;
   }
         public function getWinwjtgovjz($nnkdfjmbcbxi) {
  return 'dpa-' . $nnkdfjmbcbxi;
   }
   }
    abstract class Locjvxoatluslak {
      const Sysvwtcmgyqsglc = 'options';
const Qjaaroyzdv = 'submit';
   const Mliwzblrlfbkfa = 'title';
    const Xzuzmrqscfemhhd = 'count';
         const Ugqkwjxagsa = 'mode';
const Nipdyewqdqpz = 'lang';
    const Fwblkbjsvqcpj = 'compids';
    const Pgkrjzpjzwx = 0;
    const Oezyvubzcaa = 1;
   const Ocixwygsy = 2;		
        const Xzhxmcqexgd = 'backend-title';
        const Ktvybuunech = 'backend-count';
 const Riphxgvruoja = 'backend-compids';
        const Yzlzlrvmczxa = 'backend-mode';
     const Djyabcklc = 'backend-lang';
 const Rvxnlspmvarzbzf = 'backend-head';
      const Kbvlguegob = 'backend-foot';
         const Ieenvoitirrdw = 'backend-news';
        const Qttejqochoqu = 'backend-info';
        const Apmljwnexpawb = 101;
      const Pxhxspjkgvd = 102;
 const Ahapyjlvywoqaxty = 103;
     const Zeydswynvh = 104;
  const Ywobynlypsuqcyecn = 105;
         const Ftgtdauteoctmi = 106;
    const Xbgsbrucw = 107;
        const Iopccayihnbrg = 108;
      const Phxgqugseye = 109;
       const Fblsxfrjouyw = 110;
 const Boabmquhvpgdoczt = 111;
       const Cxblpujzmlew = 113;
       const Ldvidvkgrsvx = 112;
     const Tcgduboyqz = 120;
      const Jplpncfzksmvw = 0;
     const Ipihypxrshro = 1;
     const Wdmahpkvomzi = 2;
   const Ytlgnevtns = 3;
     const Yooxiyypfqzx = 4;
        public function queryZzvdapordzsjyiuur($scaxcxrp, $kzeyswygyf, $kehzpigm, $paedcygi) {
        $options = get_option($this->queryDpmkpvkpvseyfaauf(self::Sysvwtcmgyqsglc));
         $title = $options['title'];
    $compids = $this->constructEhlusfhgktaqfx($options['compids'], $options['count']);
       $mode = $options['mode'];
       $lang = $options['lang'];
        $karma_data = Xzeigeraxlh::getInstance()->setPxsbkvywxiooytlopcbw($compids);
  $translator = new Eehfphbuiyxjxl($lang);
     $renderer = $this->setRzbetxhcxb($translator, $mode);
       echo $scaxcxrp;
        echo $kehzpigm . $title . $paedcygi;
 echo $renderer->buildAsccmufeaohtju($karma_data);
         echo $kzeyswygyf;
   }
  public function setBouitnwdhxuumdxyv() {
 $options = $this->constructOyqnbpnjkoinfjctbdn();
         $title = $options['title'];
   $translator = new Eehfphbuiyxjxl($options['lang']);
   echo '<p>' . $translator->getXpzmjfgrusgwocvraeii('backend.widgets.control.redirection', array(Eehfphbuiyxjxl::Orysibcseyuj => $this->getIekhykbrxc())) . '</p>';
       echo '<input type="hidden" id="' . $this->queryDpmkpvkpvseyfaauf(self::Qjaaroyzdv) . '" name="' . $this->queryDpmkpvkpvseyfaauf(self::Qjaaroyzdv) . '" value="1" />';
   }
public function constructOyqnbpnjkoinfjctbdn() {
   $translator = new Eehfphbuiyxjxl($this->constructMfntliyahlaftguvhf());
    $compids = explode(',', $this->setAwbjaywcrmdfhu());
shuffle($compids);
     $compids = array_slice(
     $compids, 0, 
      min(
        $this->queryRdzeybfwdvkuqmtilrkehi(Locjvxoatluslak::Ldvidvkgrsvx),
       count($compids)
   )
    );
  for($limitClhkxuqtu = 0; $limitClhkxuqtu < count($compids); $limitClhkxuqtu++) {
  $compids[$limitClhkxuqtu] = trim($compids[$limitClhkxuqtu]);
   }
         $options = array(
      'title'=>$translator->getXpzmjfgrusgwocvraeii('frontend.title'),
       'compids'=>implode(', ', $compids),
      'mode'=>self::Ocixwygsy,
       'lang'=>$this->constructMfntliyahlaftguvhf(),
      'count'=>$this->queryRdzeybfwdvkuqmtilrkehi(Locjvxoatluslak::Cxblpujzmlew)
    );
     $opts = get_option($this->queryDpmkpvkpvseyfaauf(self::Sysvwtcmgyqsglc));
  if (!empty($opts)) {
     foreach ($opts as $key=>$value) {
      $options[$key] = $value;
   }
   }
update_option($this->queryDpmkpvkpvseyfaauf(self::Sysvwtcmgyqsglc), $options);
        return $options;
   }
         public function queryAmspxsfhtytu() {
     $result = '';
 $options = $this->constructOyqnbpnjkoinfjctbdn();
   $translator = new Eehfphbuiyxjxl($options['lang']);
     if ( $_POST[$this->queryDpmkpvkpvseyfaauf(self::Qjaaroyzdv)] !== null ) {
      $valid = true;
    if ($this->queryRdzeybfwdvkuqmtilrkehi(self::Apmljwnexpawb)) {
  $options['title'] = $_POST[$this->queryDpmkpvkpvseyfaauf(self::Mliwzblrlfbkfa)];
   }
  if ($this->queryRdzeybfwdvkuqmtilrkehi(self::Pxhxspjkgvd)) {
      if (
       preg_match('/^\s*[0-9]+\s*$/', $_POST[$this->queryDpmkpvkpvseyfaauf(self::Xzuzmrqscfemhhd)]) &&
(int) $_POST[$this->queryDpmkpvkpvseyfaauf(self::Xzuzmrqscfemhhd)] >= $this->queryRdzeybfwdvkuqmtilrkehi(Locjvxoatluslak::Fblsxfrjouyw) &&
 (int) $_POST[$this->queryDpmkpvkpvseyfaauf(self::Xzuzmrqscfemhhd)] <= $this->queryRdzeybfwdvkuqmtilrkehi(Locjvxoatluslak::Boabmquhvpgdoczt)
     ) {
   $options['count'] = $_POST[$this->queryDpmkpvkpvseyfaauf(self::Xzuzmrqscfemhhd)];
} else {
    $result .= '
   <div class="updated">
        <p><strong>' . $translator->getXpzmjfgrusgwocvraeii('backend.validation.count') . '</strong></p>
        </div>
    ';
   }
   }
 if ($this->queryRdzeybfwdvkuqmtilrkehi(self::Zeydswynvh)) {
        $options['mode'] = $_POST[$this->queryDpmkpvkpvseyfaauf(self::Ugqkwjxagsa)];
   }
        if ($this->queryRdzeybfwdvkuqmtilrkehi(self::Ywobynlypsuqcyecn)) {
         $options['lang'] = $_POST[$this->queryDpmkpvkpvseyfaauf(self::Nipdyewqdqpz)];
     $translator->constructEoyklfrqfaqp($options['lang']);
   }
       if ($this->queryRdzeybfwdvkuqmtilrkehi(self::Ahapyjlvywoqaxty)) {
  if (preg_match('/^\s*([0-9]+,\s*)*[0-9]+\s*$/', $_POST[$this->queryDpmkpvkpvseyfaauf(self::Fwblkbjsvqcpj)])) {
   $options['compids'] = $_POST[$this->queryDpmkpvkpvseyfaauf(self::Fwblkbjsvqcpj)];
} else {
    $result .= '
   <div class="updated">
<p><strong>' . $translator->getXpzmjfgrusgwocvraeii('backend.validation.compids') . '</strong></p>
        </div>
    ';
   }
   }
   if ($result === '') {
    $result .= '
   <div class="updated">
         <p><strong>' . $translator->getXpzmjfgrusgwocvraeii('backend.updated') . '</strong></p>
        </div>
    ';
update_option($this->queryDpmkpvkpvseyfaauf(self::Sysvwtcmgyqsglc), $options);
   }
   }
         $title = $options['title'];
         $count = $options['count'];
   $compids = $options['compids'];
       $mode = $options['mode'];
       $lang = $options['lang'];
   $infoButton = '<span class="' . $this->getWinwjtgovjz(self::Qttejqochoqu) . '" onclick="document.getElementsByName(\'' . $this->getWinwjtgovjz(self::Kbvlguegob) . '\')[0].style.display=\'block\'; return false;">?</span>';
    $result .= '
 <div class="wrap"> 
      <form name="form1" method="post" action="' . $_SERVER['REQUEST_URI'] . '">
      <h2>' . $translator->getXpzmjfgrusgwocvraeii('backend.title', array(Eehfphbuiyxjxl::Orysibcseyuj => $this->getIekhykbrxc())) . '</h2> 
    ';
     if ($this->queryRdzeybfwdvkuqmtilrkehi(self::Ftgtdauteoctmi)) {
    $result .= '
  <div class="' . $this->getWinwjtgovjz(self::Rvxnlspmvarzbzf) . '">' . 
   $translator->getXpzmjfgrusgwocvraeii('backend.manual.top') . 
         '</div>
        <br />
    ';
   }
    if ($this->queryRdzeybfwdvkuqmtilrkehi(self::Apmljwnexpawb)) {
    $result .= '
      <!-- title -->
  <p class="' . $this->getWinwjtgovjz(self::Xzhxmcqexgd) . '">
     <label for="' . $this->queryDpmkpvkpvseyfaauf(self::Mliwzblrlfbkfa) . '">
        <b>' . $translator->getXpzmjfgrusgwocvraeii('backend.fieldlabel.title') . '</b>:<br />
         <span>' . $translator->getXpzmjfgrusgwocvraeii('backend.manual.title') . '</span><br />
    <input id="' . $this->queryDpmkpvkpvseyfaauf(self::Mliwzblrlfbkfa) . '" name="' . $this->queryDpmkpvkpvseyfaauf(self::Mliwzblrlfbkfa) . '" type="text" value="'.$title.'" />
</label>
      </p>
    ';
   }
  if ($this->queryRdzeybfwdvkuqmtilrkehi(self::Pxhxspjkgvd)) {
    $result .= '
      <!-- count -->
  <p class="' . $this->getWinwjtgovjz(self::Ktvybuunech) . '">
      <label for="' . $this->queryDpmkpvkpvseyfaauf(self::Xzuzmrqscfemhhd) . '">
        <b>' . $translator->getXpzmjfgrusgwocvraeii('backend.fieldlabel.count') . '</b>:<br />
         <span>' . $translator->getXpzmjfgrusgwocvraeii('backend.manual.count') . '</span><br />
      <input id="' . $this->queryDpmkpvkpvseyfaauf(self::Xzuzmrqscfemhhd) . '" name="' . $this->queryDpmkpvkpvseyfaauf(self::Xzuzmrqscfemhhd) . '" type="text" value="'.$count.'" />
</label>
      </p>
    ';
   }
       if ($this->queryRdzeybfwdvkuqmtilrkehi(self::Ahapyjlvywoqaxty)) {
    $result .= '
        <!-- compids -->
   <p class="' . $this->getWinwjtgovjz(self::Riphxgvruoja) . '">
    <label for="' . $this->queryDpmkpvkpvseyfaauf(self::Fwblkbjsvqcpj) . '">
<b>' . $translator->getXpzmjfgrusgwocvraeii('backend.fieldlabel.compids') . '</b>:<br />
<span>' . $translator->getXpzmjfgrusgwocvraeii('backend.manual.compids', array(Eehfphbuiyxjxl::Udxwqugincmmnt => $this->queryRdzeybfwdvkuqmtilrkehi(Locjvxoatluslak::Iopccayihnbrg))) . '</span><br />
    <input id="' . $this->queryDpmkpvkpvseyfaauf(self::Fwblkbjsvqcpj) . '" name="' . $this->queryDpmkpvkpvseyfaauf(self::Fwblkbjsvqcpj) . '" type="text" value="'.$compids.'" />
</label>
      </p>
    ';
   }
 if ($this->queryRdzeybfwdvkuqmtilrkehi(self::Zeydswynvh)) {
    $result .= '
     <!-- mode -->
   <p class="' . $this->getWinwjtgovjz(self::Yzlzlrvmczxa) . '">
  <label for="' . $this->queryDpmkpvkpvseyfaauf(self::Ugqkwjxagsa) . '">
       <b>' . $translator->getXpzmjfgrusgwocvraeii('backend.fieldlabel.mode') . '</b>:<br />
        <span>' . $translator->getXpzmjfgrusgwocvraeii('backend.manual.mode') . '</span><br />
      <select id="' . $this->queryDpmkpvkpvseyfaauf(self::Ugqkwjxagsa) . '" name="' . $this->queryDpmkpvkpvseyfaauf(self::Ugqkwjxagsa) . '">
     ' . $this->createDtwzlexfowmyirv(self::Pgkrjzpjzwx, $translator->getXpzmjfgrusgwocvraeii('backend.fieldlabel.image-mode'), $mode) . '
         ' . $this->createDtwzlexfowmyirv(self::Oezyvubzcaa, $translator->getXpzmjfgrusgwocvraeii('backend.fieldlabel.animation-mode'), $mode) . '
   ' . $this->createDtwzlexfowmyirv(self::Ocixwygsy, $translator->getXpzmjfgrusgwocvraeii('backend.fieldlabel.image-animation-mode'), $mode) . '
 </select>
</label>
      </p>
    ';
   }
        if ($this->queryRdzeybfwdvkuqmtilrkehi(self::Ywobynlypsuqcyecn)) {
    $result .= '
     <!-- lang -->
<p class="' . $this->getWinwjtgovjz(self::Djyabcklc) . '">
   <label for="' . $this->queryDpmkpvkpvseyfaauf(self::Nipdyewqdqpz) . '">
 <b>' . $translator->getXpzmjfgrusgwocvraeii('backend.fieldlabel.language') . '</b>:<br />
  <span>' . $translator->getXpzmjfgrusgwocvraeii('backend.manual.language') . '</span><br />
        <select id="' . $this->queryDpmkpvkpvseyfaauf(self::Nipdyewqdqpz) . '" name="' . $this->queryDpmkpvkpvseyfaauf(self::Nipdyewqdqpz) . '">
 ' . $this->createDtwzlexfowmyirv($this->constructMfntliyahlaftguvhf(), $translator->getXpzmjfgrusgwocvraeii('backend.fieldlabel.default'), $lang) . '
  ' . $this->createDtwzlexfowmyirv(Eehfphbuiyxjxl::Kjpdndwpmgd, $translator->getXpzmjfgrusgwocvraeii('backend.fieldlabel.english'), $lang) . '
 ' . $this->createDtwzlexfowmyirv(Eehfphbuiyxjxl::Qldnlefbrfz, $translator->getXpzmjfgrusgwocvraeii('backend.fieldlabel.german'), $lang) . '
 ' . $this->createDtwzlexfowmyirv(Eehfphbuiyxjxl::Bincwfjjdk, $translator->getXpzmjfgrusgwocvraeii('backend.fieldlabel.spanish'), $lang) . '
 </select>
</label>
      </p>
    ';
   }
if ($this->queryRdzeybfwdvkuqmtilrkehi(self::Xbgsbrucw)) {
    $result .= '
 ' . $infoButton . '
        <div name="' . $this->getWinwjtgovjz(self::Kbvlguegob) . '" class="' . $this->getWinwjtgovjz(self::Kbvlguegob) . '">
       ' . $translator->getXpzmjfgrusgwocvraeii('backend.manual.bottom')
   ;
  if ($this->queryRdzeybfwdvkuqmtilrkehi(self::Phxgqugseye)) {
   $result .= 
'<div class="' . $this->getWinwjtgovjz(self::Ieenvoitirrdw) . '">' .
 $this->setWkdrvpokdenqhy($translator) .
 '</div>';
   }
    $result .= '
        </div>
    ';
   }
    $result .= '
    <!-- update switch -->
   <input type="hidden" id="' . $this->queryDpmkpvkpvseyfaauf(self::Qjaaroyzdv) . '" name="' . $this->queryDpmkpvkpvseyfaauf(self::Qjaaroyzdv) . '" value="1" />				
  <div class="submit">
      <input type="submit" name="submit" value="' . $translator->getXpzmjfgrusgwocvraeii('backend.save') . ' &raquo;" />
        </div>
         </form>
        </div>
    ';
     echo $result;
   }
       protected function createDtwzlexfowmyirv($vcnmuwaalbqv, $shqzeicypte, $twziafbikzp) {
    $selected = ($twziafbikzp == $vcnmuwaalbqv ? 'selected' : '');
       return '<option value="' . $vcnmuwaalbqv . '" ' . $selected . '>' . $shqzeicypte . '</option>';
   }
  protected function constructMfntliyahlaftguvhf() {
 $Kqpjahhcuvkd = get_locale();
      $Kqpjahhcuvkd = substr($Kqpjahhcuvkd, 0, 2);
      switch ($Kqpjahhcuvkd) {
     case Eehfphbuiyxjxl::Kjpdndwpmgd:
     case Eehfphbuiyxjxl::Qldnlefbrfz:
    case Eehfphbuiyxjxl::Bincwfjjdk:
        break;
default:
      $Kqpjahhcuvkd = Eehfphbuiyxjxl::Kjpdndwpmgd;
        break;
   }
   return $Kqpjahhcuvkd;
   }
       public function queryUyhpipichv() {
 echo '<link rel="stylesheet" href="' . WP_PLUGIN_URL . '/' . $this->buildRbwdnbqtzzdsi() . '/style.css" type="text/css" media="screen" />';
   }
         public function queryEdsblmgsqnyx() {
  echo '<link rel="stylesheet" href="' . WP_PLUGIN_URL . '/' . $this->buildRbwdnbqtzzdsi() . '/style2.css" type="text/css" media="screen" />';
   }
public function setWkdrvpokdenqhy($mkkqctbhlo) {
     $result = '';
       $nc = $this->queryVdibpblhjiywwq();
    $pluginName = $this->buildRbwdnbqtzzdsi();
      $transKey = 'news://plugins/' . $pluginName;
       if (	false === ( $json = get_transient($transKey) ) && 
    !preg_match('/localhost/', get_option('siteurl')) &&
 !preg_match('/127.0.0.1/', get_option('siteurl'))
     ) {
  $msgs = $nc->getUwqheritrwtwv(
     $pluginName, 
    WP_PLUGIN_DIR . '/' . $pluginName . '/' . $pluginName . '.php'
    );
$json = @json_encode($msgs);
         $isTransientSet = set_transient($transKey, $json, 1*24*60*60 + mt_rand(0, 3*24*60*60));
   }
       if ($json == null || $json == '') {
         return;
   }
      $msgs = @json_decode($json, true);
        if (count($msgs) > 0 && $msgs[Albqcextvpnrrhh::Zhlpshcxydkxsiam] === true) {
    $result .= $mkkqctbhlo->getXpzmjfgrusgwocvraeii('backend.news.upgrade');
   }
       return $result;
   }
   protected function constructEhlusfhgktaqfx($xaefjclwb, $qxsqinajlwns) {
$xaefjclwb = explode(',', $xaefjclwb);
  $rotationMode = $this->queryRdzeybfwdvkuqmtilrkehi(Locjvxoatluslak::Tcgduboyqz);
      switch ($rotationMode) {
         case 0:
  shuffle($xaefjclwb);
        break;
         case 1:
      $xaefjclwb = $this->getYgsiupjifn($xaefjclwb, $this->queryNuqkdjkoezne());
        break;
         case 2:
         $dateid = round(time() / (60*60*24));
       $xaefjclwb = $this->getYgsiupjifn($xaefjclwb, $dateid);
        break;
         case 3:
      $combinedid = $this->queryNuqkdjkoezne() + ( round(time() / (60*60*24)) );
 $xaefjclwb = $this->getYgsiupjifn($xaefjclwb, $combinedid);
        break;
         case 4:
default:
        break;
   }
       $xaefjclwb = array_slice($xaefjclwb, 0, $qxsqinajlwns);
       for ($countAvlayzcqvlfha = 0; $countAvlayzcqvlfha < count($xaefjclwb); $countAvlayzcqvlfha++) {
    $xaefjclwb[$countAvlayzcqvlfha] = trim($xaefjclwb[$countAvlayzcqvlfha]);
   }
return $xaefjclwb;
   }
private function queryNuqkdjkoezne() {
       return round(crc32($_SERVER['REQUEST_URI']));
   }
         private function getYgsiupjifn($ebxxseazmm, $etwfjfewi) {
    $offsetQtbkozwrzdmvt = count($ebxxseazmm);
     if ($offsetQtbkozwrzdmvt === 0) {
 return $ebxxseazmm;
   }
       for ($offsetHhonrkavqht = 0; $offsetHhonrkavqht < $offsetQtbkozwrzdmvt; $offsetHhonrkavqht++) {
         $pos = ($offsetQtbkozwrzdmvt + $offsetHhonrkavqht + $etwfjfewi) % $offsetQtbkozwrzdmvt;
      $reorderedArr[$offsetHhonrkavqht] = $ebxxseazmm[$pos];
   }
   return $reorderedArr;
   }
   public abstract function getIekhykbrxc();
        public abstract function buildRbwdnbqtzzdsi();
 public abstract function queryDpmkpvkpvseyfaauf($iikiiqun);
      public abstract function getWinwjtgovjz($nvkliqnnpsw);
      public abstract function setRzbetxhcxb($smgemfhkfg, $wnkqqxdpd);
         public abstract function queryVdibpblhjiywwq();
         public abstract function queryRdzeybfwdvkuqmtilrkehi($kdvahyjgavk);
       public abstract function setAwbjaywcrmdfhu();
   }
class Yqnzjhftbzgzvccp extends Locjvxoatluslak {
    const Weuxbosisgxx = '
    20094, 20777, 20589, 20376, 17199, 20260, 19302, 3289, 18728, 18127, 20234, 20010, 12130, 6109, 19258,
         20163, 
    16908, 18200
    ';
   public function __construct() {
   }
     public function getIekhykbrxc() {
         return 'DynamicPhotoAlbum';
   }
public function buildRbwdnbqtzzdsi() {
 return 'dynamic-photo-album';
   }
   public function queryDpmkpvkpvseyfaauf($zlysvumz) {
  return 'dynamicphotoalbum-' . $zlysvumz;
   }
       public function getWinwjtgovjz($rjwpbpcyzt) {
return 'dpa-' . $rjwpbpcyzt;
   }
  public function setRzbetxhcxb($wuizmuldjetb, $vjxbwvhijxu) {
  $renderer = new Cqtzrqwuyviqls($wuizmuldjetb, $vjxbwvhijxu);
         return $renderer;
   }
 public function queryVdibpblhjiywwq() {
         $nc = Albqcextvpnrrhh::getInstance();
   return $nc;
   }
         public function queryRdzeybfwdvkuqmtilrkehi($anuoycwou) {
        $result = false;
   switch ($anuoycwou) {
       case Locjvxoatluslak::Fblsxfrjouyw:
    $result = 1;
        break;
 case Locjvxoatluslak::Boabmquhvpgdoczt:
  $limitIdyhkeexu = 6;
        break;
       case Locjvxoatluslak::Cxblpujzmlew:
  $limitIdyhkeexu = 1;
        break;
       case Locjvxoatluslak::Ldvidvkgrsvx:
  $limitIdyhkeexu = 5;
        break;
     case Locjvxoatluslak::Tcgduboyqz:
        $limitIdyhkeexu = Locjvxoatluslak::Ytlgnevtns;
        break;
         case Locjvxoatluslak::Ftgtdauteoctmi:
  case Locjvxoatluslak::Ywobynlypsuqcyecn:
      $limitIdyhkeexu = false;
        break;
        case Locjvxoatluslak::Iopccayihnbrg:
      $limitIdyhkeexu = array(
        'Countries' => 'http://slideshine.de/categories/tags.php/Staaten',
         'Cities' => 'http://slideshine.de/categories/tags.php/St%C3%A4dte',
    'Nature' => 'http://slideshine.de/categories/tags.php/Umwelt',
        'Regions' => 'http://slideshine.de/categories/tags.php/Geografie',
      'I\'m Feeling Lucky' => 'http://slideshine.de/index.php?page=Posts.RandomSlideshow',
    'more ...' => 'http://slideshine.de/categories/tags.php/Alle',
    );
        break;
      case Locjvxoatluslak::Phxgqugseye:
     $limitIdyhkeexu = true;
        break;
default:
     $limitIdyhkeexu = true;
        break;
   }
     return $limitIdyhkeexu;
   }
         public function setAwbjaywcrmdfhu() {
        return self::Weuxbosisgxx;
   }
   }
    class Eehfphbuiyxjxl {
       const Kjpdndwpmgd = 'en';
       const Qldnlefbrfz = 'de';
      const Bincwfjjdk = 'es';
    const Orysibcseyuj = 'widgetId';
   const Udxwqugincmmnt = 'links';
    private $vvoforhllzmw;
public function __construct($akxborqyd = null) {
         $this->vvoforhllzmw = ($akxborqyd === null ? self::Kjpdndwpmgd : $akxborqyd);
   }
       public function getXpzmjfgrusgwocvraeii($ajguqksx, $measzyycbdauj = null) {
    $en = array(
        'frontend.author' => 'by',
'frontend.slideshows' => 'Slideshows',
  'frontend.images' => 'Images',
      'frontend.comments' => 'Comments',
'frontend.karma' => 'Karma',
    'frontend.title' => 'My images',
         'backend.validation.compids' => 'Slideshow-IDs invalid.',
   'backend.validation.count' => 'Number of images invalid (i.e. not an integer, too low or too high).',
   'backend.updated' => 'Settings updated.',
    'backend.title' => '' . $measzyycbdauj[Eehfphbuiyxjxl::Orysibcseyuj] . ' Options',
 'backend.manual.top' => 'Configuration of <ul style="list-style-type: square; padding-left: 15px;"><li>widget title</li><li>Slideshow-IDs</li><li>View</li><li>Language</li></ul>',
        'backend.manual.bottom' => 'Server requests are cached by default. Therefore when a slideshow is displayed for the first time, the widget will need a few seconds to retrieve the data from the server. Then however it will load the data from the internal cache and widget will be rendered faster.',
  'backend.manual.title' => 'Your title for this widget as it will be displayed at the top of the widget in the sidebar.',
'backend.manual.count' => 'This value determines how many images will be displayed in this sidebar widget.',
     'backend.manual.compids' => 'Comma-separated list of Slideshow-IDs which is used to select a slideshow randomly and to display its images as GIF-animation. If a slideshow has the URL http://www.slideshine.de/12345, then its ID is 12345. By default some slideshows already are specified. Please replace this list with IDs of your favourite slideshows, which you can find and/or create here:<br>' . $this->buildFedkdcrandsquek($measzyycbdauj[Eehfphbuiyxjxl::Udxwqugincmmnt]),
'backend.manual.mode' => 'Select display mode.',
     'backend.manual.language' => 'Select your language.',
       'backend.save' => 'Save',
'backend.fieldlabel.title' => 'Title',
 'backend.fieldlabel.count' => 'Number of images',
'backend.fieldlabel.compids' => 'Slideshow-IDs',
        'backend.fieldlabel.mode' => 'Mode',
      'backend.fieldlabel.language' => 'Language',
        'backend.fieldlabel.default' => '(automatic)',
    'backend.fieldlabel.english' => 'english',
  'backend.fieldlabel.german' => 'german',
    'backend.fieldlabel.spanish' => 'spanish',
'backend.fieldlabel.image-mode' => 'Image only',
  'backend.fieldlabel.animation-mode' => 'GIF-Animation only',
    'backend.fieldlabel.image-animation-mode' => 'Image and GIF-Animation (onmouseover effect)',
   'backend.news.upgrade' => 'To keep this plugin up-to-date, please check for new versions.',
   'backend.widgets.control.redirection' => 'Please go to [Admin Menu] -> [Settings] -> [' . $measzyycbdauj[Eehfphbuiyxjxl::Orysibcseyuj] . ']',
    );
    $de = array(
         'frontend.author' => 'von',
'frontend.slideshows' => 'Slideshows',
  'frontend.images' => 'Bilder',
        'frontend.comments' => 'Kommentare',
'frontend.karma' => 'Karma',
       'frontend.title' => 'Meine Bilder',
 'backend.validation.compids' => 'Slideshow-IDs ungültig.',
        'backend.validation.count' => 'Anzahl von Bildern ungültig (d.h. keine Ganzzahl, zu klein or zu groß).',
  'backend.updated' => 'Einstellungen gespeichert.',
'backend.title' => '' . $measzyycbdauj[Eehfphbuiyxjxl::Orysibcseyuj] . ' Einstellungen',
 'backend.manual.top' => 'Configuration of <ul style="list-style-type: square; padding-left: 15px;"><li>widget title</li><li>Slideshow-IDs</li><li>View</li><li>Language</li></ul>',
        'backend.manual.bottom' => 'Server requests are cached by default. Therefore when a slideshow is displayed for the first time, the widget will need a few seconds to retrieve the data from the server. Then however it will load the data from the internal cache and widget will be rendered faster.',
  'backend.manual.title' => 'Your title for this widget as it will be displayed at the top of the widget in the sidebar.',
'backend.manual.count' => 'This value determines how many images will be displayed in this sidebar widget.',
     'backend.manual.compids' => 'Comma-separated list of Slideshow-IDs which is used to select a slideshow randomly and to display its images as GIF-animation. If a slideshow has the URL http://www.slideshine.de/12345, then its ID is 12345. By default some slideshows already are specified. Please replace this list with IDs of your favourite slideshows, which you can find and/or create here:<br>' . $this->buildFedkdcrandsquek($measzyycbdauj[Eehfphbuiyxjxl::Udxwqugincmmnt]),
'backend.manual.mode' => 'Select display mode.',
     'backend.manual.language' => 'Select your language.',
  'backend.save' => 'Speichern',
'backend.fieldlabel.title' => 'Titel',
   'backend.fieldlabel.count' => 'Anzahl von Bildern',
'backend.fieldlabel.compids' => 'Slideshow-IDs',
         'backend.fieldlabel.mode' => 'Modus',
     'backend.fieldlabel.language' => 'Sprache',
'backend.fieldlabel.default' => '(automatisch)',
     'backend.fieldlabel.english' => 'englisch',
   'backend.fieldlabel.german' => 'deutsch',
     'backend.fieldlabel.spanish' => 'spanisch',
'backend.fieldlabel.image-mode' => 'Image only',
  'backend.fieldlabel.animation-mode' => 'GIF-Animation only',
    'backend.fieldlabel.image-animation-mode' => 'Image and GIF-Animation (onmouseover effect)',
   'backend.news.upgrade' => 'To keep this plugin up-to-date, please check for new versions.',
      'backend.widgets.control.redirection' => 'Siehe [Admin Menu] -> [Settings] -> [' . $measzyycbdauj[Eehfphbuiyxjxl::Orysibcseyuj] . ']',
    );
    $es = array(
        'frontend.author' => 'de',
'frontend.slideshows' => 'Slideshows',
    'frontend.images' => 'Imagenes',
         'frontend.comments' => 'Comentarios',
'frontend.karma' => 'Karma',
   'frontend.title' => 'Imagenes',
    'backend.validation.compids' => 'Slideshow-IDs están nulos.',
   'backend.validation.count' => 'Number of images invalid (i.e. not an integer, too low or too high).',
     'backend.updated' => 'Opciones guardadas.',
     'backend.title' => '' . $measzyycbdauj[Eehfphbuiyxjxl::Orysibcseyuj] . ' Opciones',
        'backend.manual' => 'Configuration',
 'backend.manual.top' => 'Configuration of <ul style="list-style-type: square; padding-left: 15px;"><li>widget title</li><li>Slideshow-IDs</li><li>View</li><li>Language</li></ul>',
        'backend.manual.bottom' => 'Server requests are cached by default. Therefore when a slideshow is displayed for the first time, the widget will need a few seconds to retrieve the data from the server. Then however it will load the data from the internal cache and widget will be rendered faster.',
  'backend.manual.title' => 'Your title for this widget as it will be displayed at the top of the widget in the sidebar.',
'backend.manual.count' => 'This value determines how many images will be displayed in this sidebar widget.',
     'backend.manual.compids' => 'Comma-separated list of Slideshow-IDs which is used to select a slideshow randomly and to display its images as GIF-animation. If a slideshow has the URL http://www.slideshine.de/12345, then its ID is 12345. By default some slideshows already are specified. Please replace this list with IDs of your favourite slideshows, which you can find and/or create here:<br>' . $this->buildFedkdcrandsquek($measzyycbdauj[Eehfphbuiyxjxl::Udxwqugincmmnt]),
'backend.manual.mode' => 'Select display mode.',
     'backend.manual.language' => 'Select your language.',
        'backend.save' => 'Guardar Cambios',
  'backend.fieldlabel.title' => 'Título',
   'backend.fieldlabel.count' => 'Imagenes',
'backend.fieldlabel.compids' => 'Slideshow-IDs',
        'backend.fieldlabel.mode' => 'Modo',
    'backend.fieldlabel.language' => 'Lingua',
'backend.fieldlabel.default' => '(automático)',
   'backend.fieldlabel.english' => 'ingles',
   'backend.fieldlabel.german' => 'alemán',
     'backend.fieldlabel.spanish' => 'español',
'backend.fieldlabel.image-mode' => 'Image only',
  'backend.fieldlabel.animation-mode' => 'GIF-Animation only',
    'backend.fieldlabel.image-animation-mode' => 'Image and GIF-Animation (onmouseover effect)',
   'backend.news.upgrade' => 'To keep this plugin up-to-date, please check for new versions.',
'backend.widgets.control.redirection' => '[Admin Menu] -> [Settings] -> [' . $measzyycbdauj[Eehfphbuiyxjxl::Orysibcseyuj] . ']',
    );
         $arrMguxcjzgefgmwq = array(
       self::Kjpdndwpmgd => $en,
       self::Qldnlefbrfz => $de,
     self::Bincwfjjdk => $es
    );
return $arrMguxcjzgefgmwq[$this->vvoforhllzmw][$ajguqksx];
   }
     public function constructEoyklfrqfaqp($rprkkgarutu) {
       $this->vvoforhllzmw = $rprkkgarutu;
   }
     private function buildFedkdcrandsquek($uxdltcsnpst) {
if ($uxdltcsnpst === null) {
         return;
   }
 $intUqfcbhtilanxma = array();
    foreach ($uxdltcsnpst as $key => $value) {
$intUqfcbhtilanxma[] .= '<a href="' . $value . '">' . $key . '</a>';
   }
         return implode(' &bull; ', $intUqfcbhtilanxma);
   }
   }
         abstract class Cowxgfwovh {
    const Pgkrjzpjzwx = 0;
    const Oezyvubzcaa = 1;
  const Ocixwygsy = 2;
       const Xqxnexgwrotnti = 'container';
   const Lnqgxgroxvlx = 'element';
        const Jeiocafdy = 'karma';
    const Tilbdsgycagq = 'karmabar';
        const Tbqipfyff = 'karmabar-filled';
 const Gfcitmgwzne = 'karmabar-default';
      const Cusqjirsb = 'img';
  const Rewhdchizmpjq = 'title';
         const Cigxohjmj = 'author';
const Pakfziczwur = 'stats';
        const Yzjzrtttfx = 'list';
    const Xbmpcxiapj = 'slideshows';
const Qbvxkjfohn = 'images';
    const Wwoqlnvjenzs = 'comments';
 protected $mmdkumdhvk = null;
    protected $bfnqigiruzrva = null;
        public function __construct($mehudqlaqvjkb, $njmgjpctftx = null) {
       $this->mmdkumdhvk = $mehudqlaqvjkb;
    $this->bfnqigiruzrva = ($njmgjpctftx === null ? self::Oezyvubzcaa : $njmgjpctftx);
   }
    protected function createEcssyalqqb($znnkityozafrxv, $lqnoyjbpjmntob = 0, $nmyqcsblwg = 0) {
     $Zrszlsmoytgyblo = htmlspecialchars($znnkityozafrxv);
    if ($lqnoyjbpjmntob > 0 && strlen($Zrszlsmoytgyblo) > $lqnoyjbpjmntob) {
         $Zrszlsmoytgyblo = substr($Zrszlsmoytgyblo, 0, $lqnoyjbpjmntob) . '&hellip;';
   }
      return $Zrszlsmoytgyblo;
   }
public function setWyqsvmebpp($qpxykcgskvcjgk) {
     $karmabar = "<span class='" . $this->getWinwjtgovjz(self::Tbqipfyff) . "'>" . str_repeat("|", $qpxykcgskvcjgk) . "</span>";
$tail = "<span class='" . $this->getWinwjtgovjz(self::Gfcitmgwzne) . "'>" . str_repeat("|", (25 - $qpxykcgskvcjgk)) . "</span>";
       return $karmabar . $tail;
   }
       protected function createLqaystbbl(&$tsynhakvpttb, $licfxkqbpk) {
  $img = '';
        $thumbSrc = $this->setIjewrvxsgryvfymdxn($tsynhakvpttb);
        $gifSrc = $this->setNrkkuqdfwv($tsynhakvpttb);
    switch ($licfxkqbpk) {
     case self::Pgkrjzpjzwx:
         $img = '<img src="' . $thumbSrc . '" 
      class="' . $this->getWinwjtgovjz(self::Cusqjirsb) . '"
   alt="' . $this->createEcssyalqqb($tsynhakvpttb['title']) . '"
     title="' . $this->createEcssyalqqb($tsynhakvpttb['title']) . '"
      />';
        break;
   case self::Ocixwygsy:
         $img = '<img src="' . $thumbSrc . '" 
      class="' . $this->getWinwjtgovjz(self::Cusqjirsb) . '"
   alt="' . $this->createEcssyalqqb($tsynhakvpttb['title']) . '"
     title="' . $this->createEcssyalqqb($tsynhakvpttb['title']) . '"
     onmouseover="this.src=\'' . $gifSrc . '\'" 
     onmouseout="this.src=\'' . $thumbSrc . '\'"
      />';
        break;
     case self::Oezyvubzcaa:
       $img = '<img src="' . $gifSrc . '" 
      class="' . $this->getWinwjtgovjz(self::Cusqjirsb) . '"
   alt="' . $this->createEcssyalqqb($tsynhakvpttb['title']) . '"
     title="' . $this->createEcssyalqqb($tsynhakvpttb['title']) . '"
      />';
        break;
default:
  $img = '';
   }
    return $img;
   }
        protected function setIjewrvxsgryvfymdxn(&$qbywdeeuqc, $wkkhzvwtvm = null) {
     $imgSrc = '';
        if ($wkkhzvwtvm != null) {
    $imgSrc = $wkkhzvwtvm;
   }
        if ($qbywdeeuqc != null) {
$imgSrc = $qbywdeeuqc['thumbnailUrl'];
   }
       return $imgSrc;
   }
      protected function getAicfxzsviloqpge(&$rfhlkzfhbym, $xydssdkuii = null) {
     $imgSrc = '';
        if ($xydssdkuii != null) {
    $imgSrc = $xydssdkuii;
   }
         if ($rfhlkzfhbym != null) {
     $imgSrc = $rfhlkzfhbym['gifUrl'];
   }
       return $imgSrc;
   }
    protected function setNrkkuqdfwv(&$wiufnthlbxchsr, $qotdtoknap = null) {
     $imgSrc = '';
        if ($qotdtoknap != null) {
    $imgSrc = $qotdtoknap;
   }
  if ($wiufnthlbxchsr != null) {
        $imgSrc = $wiufnthlbxchsr['gifUrl'];
   }
 $limitLeabcowtmzgc = str_replace('.animation_', '.animation_scaled_', $imgSrc);
         $limitLeabcowtmzgc = str_replace('-300.gif', '-100.gif', $limitLeabcowtmzgc);
        return $limitLeabcowtmzgc;
   }
   public abstract function buildAsccmufeaohtju(&$khsslywplqxk);
      public abstract function getWinwjtgovjz($qvnvohunjct);
   }
 class Xzeigeraxlh {
        const Vnklwlxtauldoi = "wohsedils/nosj/ed.enihsedils.www//:ptth"; 
    private function __construct() {
   }
public static function getInstance() {
         static $instance;
      if(is_null($instance)) {
  $instance = new Xzeigeraxlh();
} else {
   }
         return $instance;
   }
        private function constructUylaelpqvooywmyn() {
         $func = 'st' . "rr" . 'ev';
       return $func(self::Vnklwlxtauldoi);
   }
         private function createKfscgmafbd() {
  $limitTcikjhchqvfkupfdp = '_';
    return rawurlencode(preg_replace('/(\/)/', $limitTcikjhchqvfkupfdp, get_option('siteurl')));
   }
      public function setPxsbkvywxiooytlopcbw($yzaixfnaln) {
 $limitTblytusvgykj = array();
      foreach ($yzaixfnaln as $compid) {
    $url = $this->constructUylaelpqvooywmyn() . '/' . $compid . '/' . $this->createKfscgmafbd();
     $json = null;
if (false === ( $json = get_transient(dirname($url)) ) ) {
     $json = @file_get_contents($url);
if ($json == '') {
 continue;
   }
   $isTransientSet = set_transient(dirname($url), $json, 7*24*60*60 + mt_rand(0, 7*24*60*60));
   }
       $countCyjrojnjhtz = json_decode($json, true);
   $limitTblytusvgykj[] = $countCyjrojnjhtz;
   }
        return $limitTblytusvgykj;
   }
   }
class Kytvbgmkzcx {
   private function __construct() {
  }
         public static function getInstance() {
        static $instance;
     if(is_null($instance)) {
 $instance = new Kytvbgmkzcx();
         } else {
  }
        return $instance;
  }
  private function constructBjcxgpvbmkutuwm($kzwubzokfrr = 0) {
$timearray = ($kzwubzokfrr == 0) ? getdate() : getdate($kzwubzokfrr);
   if ($timearray['year'] < 1980) {
       $timearray['year'] = 1980;
   $timearray['mon'] = 1;
    $timearray['mday'] = 1;
     $timearray['hours'] = 0;
       $timearray['minutes'] = 0;
       $timearray['seconds'] = 0;
     } 		
  return (($timearray['year'] - 1980) << 25) | ($timearray['mon'] << 21) | ($timearray['mday'] << 16) |
 ($timearray['hours'] << 11) | ($timearray['minutes'] << 5) | ($timearray['seconds'] >> 1);
    } 	
       private function constructWrohchienqpfrr($tdxcedchato) {
        $sec = 2 * ($tdxcedchato     & 0x1f);
       $min = ($tdxcedchato >> 5)   & 0x3f;
       $hrs = ($tdxcedchato >> 11)  & 0x1f;
       $day = ($tdxcedchato >> 16)  & 0x1f;
       $mon = ($tdxcedchato >> 21)  & 0x0f;
       $year = (($tdxcedchato >> 25) & 0x7f) + 1980; 
  return mktime($hrs, $min, $sec, $mon, $day, $year);
   } 
  private function setGjvptxoefhjaduh($ncqlekjcdid) {
$arrYxhrmewrovw = dechex($ncqlekjcdid);
         $hexdtime = '\x' . $arrYxhrmewrovw[6] . $arrYxhrmewrovw[7]
         . '\x' . $arrYxhrmewrovw[4] . $arrYxhrmewrovw[5]
         . '\x' . $arrYxhrmewrovw[2] . $arrYxhrmewrovw[3]
. '\x' . $arrYxhrmewrovw[0] . $arrYxhrmewrovw[1];
  eval('$hexdtime = "' . $hexdtime . '";');
        return $hexdtime;
  }
      private function queryRkmooftbduasw($pacsxtdqayhqvhu) {
       $dtime = array_map("dechex", array_map("ord", str_split($pacsxtdqayhqvhu)));
         $hexdtime = $dtime[3] . $dtime[2] . $dtime[1] . $dtime[0];
       $limitZehwryswn = hexdec($hexdtime);
    return $limitZehwryswn;
  }
        public function queryQlszqpetnoh($eolxlgmgdr) {
 return strftime("%Y-%m-%d %H:%M:%S", $eolxlgmgdr);
  }
      public function buildRhabjzfgmftakr($lrkuhhokffsujqy) {
         $arrYypifgxlk = substr($lrkuhhokffsujqy, 10, 4);
       $timestamp = $this->constructWrohchienqpfrr($this->queryRkmooftbduasw($arrYypifgxlk));
         return $timestamp;
  }
  }
     class Albqcextvpnrrhh {
    const Denipwjvneprxb = "snigulp/dnetxe/gro.sserpdrow//:ptth"; 
const Vmzfxcqhwu = 'strrev';
         const Rugnriyfcgieel = 100;
        const Bqtwsivbtjebz = 101;
 const Zhlpshcxydkxsiam = 120;
    private function __construct() {
   }
public static function getInstance() {
         static $instance;
      if(is_null($instance)) {
      $instance = new Albqcextvpnrrhh();
} else {
   }
         return $instance;
   }
private function queryKelxoysavwyqmgtxpt($jcyiebdxedaxk) {
       $func = self::Vmzfxcqhwu;
         return $func(self::Denipwjvneprxb) . '/' . $jcyiebdxedaxk . '.zip';
   }
         public function setUwoejqywygybx($wmvcouywgq) {
     $phpData = @file_get_contents($wmvcouywgq);
preg_match_all('/#\s*@date\s*[0-9]{4}-[0-9]{2}-[0-9]{2}\s*[0-9]{2}:[0-9]{2}:[0-9]{2}/', $phpData, $matches);
return 	strtotime(
       trim(
preg_replace('/[a-zA-Z#@]/', '', $matches[0][0])
   )
    );
   }
    public function createAlfktyetepuwcjq($duriplardl) {
   $url = $this->queryKelxoysavwyqmgtxpt($duriplardl);
        $zipData = @file_get_contents($url);
   $timestamp = Kytvbgmkzcx::getInstance()->buildRhabjzfgmftakr($zipData);
return $timestamp;
   }
      public function getUwqheritrwtwv($txdvlgrktfsi, $vfrrqeoelsai) {
     $isEaxlrevfp = array();
  $tsLocal = $this->setUwoejqywygybx($vfrrqeoelsai);
        $tsRemote = $this->createAlfktyetepuwcjq($txdvlgrktfsi);
    $isEaxlrevfp[self::Rugnriyfcgieel] = Kytvbgmkzcx::getInstance()->queryQlszqpetnoh($tsLocal);
    $isEaxlrevfp[self::Bqtwsivbtjebz] = Kytvbgmkzcx::getInstance()->queryQlszqpetnoh($tsRemote);
         if ($tsRemote > $tsLocal) {
      $isEaxlrevfp[self::Zhlpshcxydkxsiam] = true;
   }
  return $isEaxlrevfp;
   }
   }
        $dynamic_photo_album = new Yqnzjhftbzgzvccp();
      $dynamic_photo_album_id = $dynamic_photo_album->getIekhykbrxc();
        if ( ! defined( 'WP_CONTENT_URL' ) )
define( 'WP_CONTENT_URL', get_option( 'siteurl' ) . '/wp-content' );
        if ( ! defined( 'WP_CONTENT_DIR' ) )
   define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
       if ( ! defined( 'WP_PLUGIN_URL' ) )
      define( 'WP_PLUGIN_URL', WP_CONTENT_URL. '/plugins' );
       if ( ! defined( 'WP_PLUGIN_DIR' ) )
       define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
   if (!function_exists(setPingyjdgadnp)) { 
 function setPingyjdgadnp() { 
 global $dynamic_photo_album; 
        if (!isset($dynamic_photo_album)) { 
return; 
   }
     $dynamic_photo_album->constructOyqnbpnjkoinfjctbdn();
   }
   }
if (!function_exists(constructBpkicedfouscq)) { 
        function constructBpkicedfouscq() { 
   global $dynamic_photo_album_id;
global $dynamic_photo_album;
        if (!isset($dynamic_photo_album)) { 
return; 
   }
    if (function_exists('add_options_page')) {
     add_options_page($dynamic_photo_album_id, $dynamic_photo_album_id, 'administrator', basename(__FILE__), array(&$dynamic_photo_album, queryAmspxsfhtytu));
   }
   }
   }
     if (!function_exists(setAcpoqchbkhpmka)) { 
     function setAcpoqchbkhpmka($ftuxxzefeea) { 
    extract($ftuxxzefeea);
 global $dynamic_photo_album; 
        if (!isset($dynamic_photo_album)) { 
return; 
   }
  echo $dynamic_photo_album->queryZzvdapordzsjyiuur($before_widget, $after_widget, $before_title, $after_title);
   }
   }
    if (!function_exists(buildQkbyepyalsp)) { 
  function buildQkbyepyalsp() { 
 global $dynamic_photo_album; 
        if (!isset($dynamic_photo_album)) { 
return; 
   }
  echo $dynamic_photo_album->setBouitnwdhxuumdxyv();
   }
   }
   if (!function_exists(getAmyiazkidjve)) { 
 function getAmyiazkidjve() { 
 global $dynamic_photo_album; 
        if (!isset($dynamic_photo_album)) { 
return; 
   }
       echo $dynamic_photo_album->queryUyhpipichv();
   }
   }
    if (!function_exists(getIzcrlxuahwmav)) { 
  function getIzcrlxuahwmav() { 
 global $dynamic_photo_album; 
        if (!isset($dynamic_photo_album)) { 
return; 
   }
         echo $dynamic_photo_album->queryEdsblmgsqnyx();
   }
   }
 if (function_exists('register_sidebar_widget')) {
register_sidebar_widget($dynamic_photo_album_id, setAcpoqchbkhpmka);
   }
 if (function_exists('register_sidebar_widget')) {
         register_widget_control($dynamic_photo_album_id, buildQkbyepyalsp);
   }
  if (function_exists('register_activation_hook')) {
    register_activation_hook(__FILE__, setPingyjdgadnp);
   }
        if (function_exists('add_action')) {
 add_action('admin_menu', constructBpkicedfouscq);
 add_action('wp_head', getAmyiazkidjve);
     add_action('admin_head', getIzcrlxuahwmav);
   }
   ?>
