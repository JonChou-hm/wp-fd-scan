<?php
/**
 * Yedekalma — BÜYÜK ARŞİV İÇİN PARÇALI YÜKLEME (1.68.0, STO-501/STO-502).
 *
 * S3 / S3-uyumlu hedefte 100 MiB üstü arşiv panelin açtığı MULTIPART oturumuna parça parça
 * (her parça `Content-MD5` ile; Object Lock kovası bunu şart koşar) gider — tek PUT'un 5 GiB
 * tavanı kalkar, eklenti S3 gizli anahtarını görmez. Dropbox'ta 150 MB üstü arşiv
 * `upload_session` (start → append_v2 → finish) ile gider. Her parça ayrı yeniden denenir;
 * başarısız S3 oturumu `AbortMultipartUpload` ile kapatılır.
 *
 * Denetim 2026-10-14 (STO-101…107): WP HTTP başlıkları nesne olarak okunur (ETag artık görülür); Abort 3
 * deneme; S3 `400 RequestTimeout` geçici; aynı biletle süreçler arası devam (`<arşiv>.ya-s3mp`);
 * sonuçta `s3_upload_id` · `s3_etag` · `belirsiz` — sözleşme modül dosyasının başlığında.
 *
 * İKİZ: sınıf gövdesi modüldeki `client_agent/ya_parcali_yukleme.php` ile BİREBİR aynıdır
 * (`scripts/check-twin-parity.mjs`). HTTP katmanı enjekte edilir: burada WP HTTP API'si
 * (`yedekalma_parcali_wp_http`), adres kapısı köprüde (`ya_url_is_safe`).
 *
 * @package Yedekalma
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'Yedekalma_Parcali_Yukleme' ) ) {

class Yedekalma_Parcali_Yukleme
{
    /** @var callable|null Testler gerçek `sleep` yerine bunu verir. */
    public static $bekleyici = null;

    /** Bu motorun uyguladığı bilet yöntemleri — istemci yetenek listesine eklenir. */
    public static function yontemler()
    {
        return array('s3_multipart', 'dropbox_session');
    }

    /**
     * @param array    $tk      panel bileti
     * @param callable $http    function($yontem, $url, array $basliklar, $govde): array{code:int, body:string, headers:array, err:string}
     * @param callable|null $ilerleme function(float $oran, string $mesaj)
     * @return array{ok:bool, remote_id:string, detail:string, belirsiz:bool, s3_upload_id?:string, s3_etag?:string}
     */
    public static function yukle($tk, $dosya, $boyut, $http, $ilerleme = null)
    {
        $m = isset($tk['method']) ? (string)$tk['method'] : '';
        if ($m === 's3_multipart') {
            return self::s3Parcali($tk, $dosya, (int)$boyut, $http, $ilerleme);
        }
        if ($m === 'dropbox_session') {
            return self::dropboxOturum($tk, $dosya, (int)$boyut, $http, $ilerleme);
        }
        return self::sonuc(false, 'parçalı yükleme motoru bu yöntemi tanımıyor: ' . $m);
    }

    public static function s3Parcali($tk, $dosya, $boyut, $http, $ilerleme = null)
    {
        $parcaBoyu = isset($tk['part_size']) ? (int)$tk['part_size'] : 0;
        $parcalar  = (isset($tk['parts']) && is_array($tk['parts'])) ? $tk['parts'] : array();
        $tamamla   = isset($tk['complete_url']) ? (string)$tk['complete_url'] : '';
        $iptal     = isset($tk['abort_url']) ? (string)$tk['abort_url'] : '';
        if ($boyut <= 0 || $parcaBoyu < 5242880 || $parcaBoyu > 536870912) {
            return self::sonuc(false, 'bilet geçersiz: parça boyu ' . $parcaBoyu . ' / arşiv ' . $boyut);
        }
        $beklenen = (int)ceil($boyut / $parcaBoyu);
        if (count($parcalar) !== $beklenen || !self::httpsMi($tamamla) || !self::httpsMi($iptal)) {
            return self::sonuc(false, 'bilet geçersiz: ' . count($parcalar) . ' parça adresi var, ' . $beklenen . ' gerekiyor (ya da tamamla/iptal adresi yok)');
        }
        // STO-104: UploadId her sonuçta panele döner (`s3_upload_id`) — Abort tutmazsa ya da süreç
        // ölürse yarım oturumu panel kendi anahtarıyla kapatabilsin.
        $uploadId = self::s3UploadId($tk, $tamamla);
        $ek = array('s3_upload_id' => $uploadId);
        $fp = @fopen($dosya, 'rb');
        if (!$fp) {
            return self::sonuc(false, 'arşiv okunamadı: ' . $dosya, '', $ek);
        }
        // STO-105: AYNI bilet (aynı UploadId) yeniden gelirse — barındırıcı süreci öldürdü, panel
        // aynı gövdeyi tekrar gönderdi — biten parçalar yeniden YÜKLENMEZ. Kayıt arşivin yanında,
        // ekle-yalnız bir yan dosyadadır: `{upload_id, part_size, boyut, mtime}` başlığı + parça
        // başına `{n, md5, etag}` satırı. Başlık tutmazsa (yeni bilet / arşiv değişti) yok sayılır.
        $durumYolu = ($uploadId !== '') ? $dosya . '.ya-s3mp' : '';
        $kayit = self::devamOku($durumYolu, self::devamBasligi($uploadId, $parcaBoyu, $boyut, $dosya), $beklenen);
        $etiketler = $kayit['etag'];
        $md5ler    = $kayit['md5'];
        if ($durumYolu !== '' && $kayit['yeni']) {
            self::devamYaz($durumYolu, self::devamBasligi($uploadId, $parcaBoyu, $boyut, $dosya) . "\n", true);
        }
        $hata = '';
        foreach ($parcalar as $i => $p) {
            $no  = (int)(isset($p['n']) ? $p['n'] : 0);
            $url = isset($p['url']) ? (string)$p['url'] : '';
            if ($no !== $i + 1 || !self::httpsMi($url)) {
                $hata = 'parça adresi sırası bozuk (#' . ($i + 1) . ')';
                break;
            }
            $ofset = ($no - 1) * $parcaBoyu;
            $uzun  = (int)min($parcaBoyu, $boyut - $ofset);
            if (isset($etiketler[$no], $md5ler[$no])) {
                if ($ilerleme) { call_user_func($ilerleme, ($ofset + $uzun) / $boyut, 'S3 parça ' . $no . '/' . $beklenen . ' (önceki denemede yüklenmişti)'); }
                continue;
            }
            $veri  = self::oku($fp, $ofset, $uzun);
            if ($veri === null) {
                $hata = 'arşiv okunamadı (ofset ' . $ofset . ')';
                break;
            }
            $ham = md5($veri, true);
            $basliklar = array('Content-MD5: ' . base64_encode($ham), 'Content-Length: ' . $uzun);
            $etag = '';
            $son  = null;
            for ($d = 1; $d <= 3 && $etag === ''; $d++) {
                if ($d > 1) { self::bekle($d * 2); }
                $son = call_user_func($http, 'PUT', $url, $basliklar, $veri);
                if (self::basariliMi($son)) {
                    $etag = self::baslik($son, 'etag');
                    if ($etag === '') { $son['err'] = 'yanıtta ETag yok'; }
                } elseif (!self::tekrarDenenir($son)) {
                    break;
                }
            }
            unset($veri);
            if ($etag === '') {
                $hata = 'parça #' . $no . ' yüklenemedi — ' . self::ozet($son);
                break;
            }
            $etiketler[$no] = $etag;
            $md5ler[$no]    = bin2hex($ham);
            if ($durumYolu !== '') { self::devamYaz($durumYolu, 'P ' . $no . ' ' . $md5ler[$no] . ' ' . rawurlencode($etag) . "\n", false); }
            if ($ilerleme) { call_user_func($ilerleme, ($ofset + $uzun) / $boyut, 'S3 parça ' . $no . '/' . $beklenen); }
        }
        fclose($fp);
        if ($hata === '') {
            ksort($etiketler);
            ksort($md5ler);
            // STO-102: S3'ün bileşik ETag'i = md5(parça md5'lerinin HAM birleşimi) + "-N". Panel
            // HEAD ETag'iyle karşılaştırır → parçalı nesne de uçtan uca bütünlük kanıtı taşır.
            $birlesik = '';
            foreach ($md5ler as $h) { $birlesik .= (string)hex2bin($h); }
            $ek['s3_etag'] = md5($birlesik) . '-' . count($md5ler);
            $xml = '<CompleteMultipartUpload>';
            foreach ($etiketler as $no => $etag) {
                $xml .= '<Part><PartNumber>' . $no . '</PartNumber><ETag>'
                      . htmlspecialchars($etag, ENT_XML1 | ENT_NOQUOTES, 'UTF-8') . '</ETag></Part>';
            }
            $xml .= '</CompleteMultipartUpload>';
            // STO-107: yanıtı kaybolan (kod 0) bir Complete S3'te GERÇEKLEŞMİŞ olabilir; ardından
            // gelen `404 NoSuchUpload` "oturum yok" değil "zaten tamamlandı" da demektir. Önceki
            // süreç Complete'i göndermiş ama ölmüşse (`C` satırı) aynı belirsizlik baştan vardır.
            $kopuk = $kayit['tamamla'];
            if ($durumYolu !== '') { self::devamYaz($durumYolu, "C\n", false); }
            $son = null;
            for ($d = 1; $d <= 3; $d++) {
                if ($d > 1) { self::bekle($d * 2); }
                $son = call_user_func($http, 'POST', $tamamla, array('Content-Type: application/xml'), $xml);
                // S3, Complete'te HTTP 200 ile HATA gövdesi dönebilir (belgelenmiş davranış).
                if (self::basariliMi($son) && stripos((string)$son['body'], '<Error>') === false) {
                    self::devamSil($durumYolu);
                    return self::sonuc(true, 'S3 parçalı yükleme tamamlandı (' . $beklenen . ' parça)', '', $ek);
                }
                $kod = is_array($son) ? (int)$son['code'] : 0;
                if ($kod === 0) { $kopuk = true; }
                if ($kopuk && $kod === 404 && stripos((string)$son['body'], 'NoSuchUpload') !== false) {
                    self::devamSil($durumYolu);
                    $ek['belirsiz'] = true;
                    return self::sonuc(false, 'CompleteMultipartUpload yanıtı kayboldu, yeniden denemede oturum artık yok (NoSuchUpload) — '
                        . 'nesne hedefte TAMAMLANMIŞ olabilir; panel varlığını doğrulamalı', '', $ek);
                }
                if (self::basariliMi($son) || !self::tekrarDenenir($son)) { break; }
            }
            $hata = 'CompleteMultipartUpload başarısız — ' . self::ozet($son);
        }
        // Yetim parça bırakma: kovada faturalanır ve listede görünmez.
        $iptalSonucu = self::s3Iptal($http, $iptal);
        self::devamSil($durumYolu);
        return self::sonuc(false, $hata . ' (' . $iptalSonucu . ')', '', $ek);
    }

    /** STO-104: Abort 3 denemeye kadar; 2xx ya da 404 (oturum zaten yok) = kapandı. Sonuç metni döner. */
    private static function s3Iptal($http, $iptal)
    {
        $son = null;
        for ($d = 1; $d <= 3; $d++) {
            if ($d > 1) { self::bekle($d * 2); }
            $son = call_user_func($http, 'DELETE', $iptal, array(), '');
            if (self::basariliMi($son) || (is_array($son) && (int)$son['code'] === 404)) {
                return 'oturum iptal edildi';
            }
            if (!self::tekrarDenenir($son)) { break; }
        }
        return 'oturum İPTAL EDİLEMEDİ — ' . self::ozet($son) . '; yarım parçaları panel upload_id ile kapatmalı';
    }

    /** Biletin UploadId'si: `upload_id` alanı, yoksa Complete adresinin `uploadId` sorgusu. */
    private static function s3UploadId($tk, $tamamla)
    {
        if (isset($tk['upload_id']) && is_string($tk['upload_id']) && $tk['upload_id'] !== '') {
            return $tk['upload_id'];
        }
        $q = array();
        parse_str((string)parse_url($tamamla, PHP_URL_QUERY), $q);
        return (isset($q['uploadId']) && is_string($q['uploadId'])) ? $q['uploadId'] : '';
    }

    private static function devamBasligi($uploadId, $parcaBoyu, $boyut, $dosya)
    {
        clearstatcache(true, $dosya);
        return 'YA-S3MP 1 ' . rawurlencode($uploadId) . ' ' . (int)$parcaBoyu . ' ' . (int)$boyut . ' ' . (int)@filemtime($dosya);
    }

    /**
     * Devam kaydını okur. Başlık tutmazsa (başka bilet / arşiv değişti) boş döner ve `yeni`=true.
     * @return array{etag:array<int,string>, md5:array<int,string>, tamamla:bool, yeni:bool}
     */
    private static function devamOku($yol, $baslik, $adet)
    {
        $bos = array('etag' => array(), 'md5' => array(), 'tamamla' => false, 'yeni' => true);
        if ($yol === '' || !is_file($yol)) { return $bos; }
        $satirlar = explode("\n", (string)@file_get_contents($yol));
        if (trim((string)$satirlar[0]) !== $baslik) { return $bos; }
        $r = array('etag' => array(), 'md5' => array(), 'tamamla' => false, 'yeni' => false);
        foreach ($satirlar as $s) {
            $m = array();
            if (preg_match('/^P (\d+) ([0-9a-f]{32}) (\S+)$/', $s, $m) && (int)$m[1] >= 1 && (int)$m[1] <= $adet) {
                $r['etag'][(int)$m[1]] = rawurldecode($m[3]);
                $r['md5'][(int)$m[1]]  = $m[2];
            } elseif ($s === 'C') {
                $r['tamamla'] = true;
            }
        }
        return $r;
    }

    /** Ekle-yalnız yazım (her parçada tüm dosyayı yeniden yazmak 10 000 parçada karesel olurdu). */
    private static function devamYaz($yol, $satir, $bastan)
    {
        if (@file_put_contents($yol, $satir, $bastan ? LOCK_EX : (FILE_APPEND | LOCK_EX)) !== false && $bastan) {
            @chmod($yol, 0600);
        }
    }

    private static function devamSil($yol)
    {
        if ($yol !== '' && is_file($yol)) { @unlink($yol); }
    }

    public static function dropboxOturum($tk, $dosya, $boyut, $http, $ilerleme = null)
    {
        $jeton = isset($tk['access_token']) ? (string)$tk['access_token'] : '';
        $yol   = isset($tk['path']) ? (string)$tk['path'] : '';
        $parca = isset($tk['chunk_size']) ? (int)$tk['chunk_size'] : 16777216;
        $parca = max(4194304, min(67108864, $parca));
        if ($jeton === '' || $yol === '' || $yol[0] !== '/' || $boyut <= 0) {
            return self::sonuc(false, 'bilet geçersiz: Dropbox jetonu/yolu yok');
        }
        $kok = 'https://content.dropboxapi.com/2/files/upload_session/';
        $fp = @fopen($dosya, 'rb');
        if (!$fp) {
            return self::sonuc(false, 'arşiv okunamadı: ' . $dosya);
        }
        $oturum = '';
        $ofset  = 0;
        $son    = null;
        $hata   = '';
        $deneme = 0;
        while ($hata === '' && ($oturum === '' || $ofset < $boyut)) {
            $uzun = (int)min($parca, $boyut - $ofset);
            $veri = self::oku($fp, $ofset, $uzun);
            if ($veri === null) { $hata = 'arşiv okunamadı (ofset ' . $ofset . ')'; break; }
            if ($oturum === '') {
                $arg = array('close' => false);
                $url = $kok . 'start';
            } else {
                $arg = array('cursor' => array('session_id' => $oturum, 'offset' => $ofset), 'close' => false);
                $url = $kok . 'append_v2';
            }
            $son = call_user_func($http, 'POST', $url, self::dropboxBasliklari($jeton, $arg), $veri);
            unset($veri);
            if (self::basariliMi($son)) {
                if ($oturum === '') {
                    $j = json_decode((string)$son['body'], true);
                    $oturum = (is_array($j) && !empty($j['session_id'])) ? (string)$j['session_id'] : '';
                    if ($oturum === '') { $hata = 'oturum kimliği alınamadı'; break; }
                }
                $ofset += $uzun;
                $deneme = 0;
                if ($ilerleme) { call_user_func($ilerleme, $ofset / $boyut, 'Dropbox ' . round($ofset / 1048576) . ' MB'); }
                continue;
            }
            // Dropbox sunucusu baytları ALMIŞ ama yanıt kaybolmuş olabilir: doğru ofseti söyler.
            $dogru = self::dropboxDogruOfset($son);
            if ($oturum !== '' && $dogru !== null && $dogru >= 0 && $dogru <= $boyut) {
                $ofset = $dogru;
                if (++$deneme > 5) { $hata = 'ofset uyuşmazlığı çözülemedi'; }
                continue;
            }
            if (!self::tekrarDenenir($son) || ++$deneme > 3) {
                $hata = (((int)$son['code'] === 401) ? 'Dropbox jetonu reddedildi/süresi doldu (yükleme 4 saatten uzun sürdü?) — ' : '')
                      . 'parça yüklenemedi (ofset ' . $ofset . ') — ' . self::ozet($son);
                break;
            }
            self::bekle($deneme * 2);
        }
        fclose($fp);
        if ($hata === '') {
            $arg = array(
                'cursor' => array('session_id' => $oturum, 'offset' => $boyut),
                'commit' => array('path' => $yol, 'mode' => 'overwrite', 'autorename' => false, 'mute' => true),
            );
            $kopuk = false;
            for ($d = 1; $d <= 3; $d++) {
                if ($d > 1) { self::bekle($d * 2); }
                $son = call_user_func($http, 'POST', $kok . 'finish', self::dropboxBasliklari($jeton, $arg), '');
                if (self::basariliMi($son)) {
                    $j = json_decode((string)$son['body'], true);
                    $gelen = (is_array($j) && isset($j['size'])) ? (int)$j['size'] : -1;
                    if ($gelen !== $boyut) {
                        return self::sonuc(false, 'Dropbox oturumu kapandı ama boyut tutmuyor (' . $gelen . ' ≠ ' . $boyut . ')');
                    }
                    return self::sonuc(true, 'Dropbox oturumlu yükleme tamamlandı', $yol);
                }
                // STO-107: yanıtı kaybolan finish dosyayı KAYDETMİŞ olabilir; sonraki deneme kapanmış
                // oturum için `409 lookup_failed` alır. Bu "başarısız" değil "belirsiz"dir.
                $kod = is_array($son) ? (int)$son['code'] : 0;
                if ($kod === 0) { $kopuk = true; }
                if ($kopuk && $kod === 409 && stripos((string)$son['body'], 'lookup_failed') !== false) {
                    return self::sonuc(false, 'upload_session/finish yanıtı kayboldu, yeniden denemede oturum kapalı (lookup_failed) — '
                        . 'dosya hedefte KAYDEDİLMİŞ olabilir; panel varlığını doğrulamalı', $yol, array('belirsiz' => true));
                }
                if (!self::tekrarDenenir($son)) { break; }
            }
            $hata = 'upload_session/finish başarısız — ' . self::ozet($son);
        }
        return self::sonuc(false, $hata);
    }

    private static function dropboxBasliklari($jeton, $arg)
    {
        // JSON_UNESCAPED_SLASHES DEĞİL: Dropbox-API-Arg başlığı ASCII olmalı; varsayılan
        // kaçışlar (\/ ve \uXXXX) hem geçerli JSON hem başlık-güvenli.
        return array('Authorization: Bearer ' . $jeton, 'Content-Type: application/octet-stream',
                     'Dropbox-API-Arg: ' . json_encode($arg));
    }

    /** `incorrect_offset` hatası → sunucunun beklediği ofset; değilse null. */
    private static function dropboxDogruOfset($yanit)
    {
        if (!is_array($yanit) || (int)$yanit['code'] !== 409) { return null; }
        $j = json_decode((string)$yanit['body'], true);
        if (!is_array($j)) { return null; }
        $h = isset($j['error']) && is_array($j['error']) ? $j['error'] : array();
        $ic = (isset($h['lookup_failed']) && is_array($h['lookup_failed'])) ? $h['lookup_failed'] : $h;
        if (isset($ic['.tag']) && $ic['.tag'] === 'incorrect_offset' && isset($ic['correct_offset'])) {
            return (int)$ic['correct_offset'];
        }
        return null;
    }

    /** Tam `$uzun` bayt okur; kısa okuma = null (kesik parça yüklemek, bozuk nesne demektir). */
    private static function oku($fp, $ofset, $uzun)
    {
        if (fseek($fp, $ofset) !== 0) { return null; }
        $veri = '';
        while (strlen($veri) < $uzun) {
            $par = fread($fp, $uzun - strlen($veri));
            if ($par === false || $par === '') { return null; }
            $veri .= $par;
        }
        return $veri;
    }

    private static function basariliMi($y)
    {
        return is_array($y) && (int)$y['code'] >= 200 && (int)$y['code'] < 300;
    }

    /**
     * 0 (ağ) · 408 · 429 · 5xx geçicidir; 4xx kalıcı (yeniden denemek aynı cevabı alır).
     * STO-106 istisnası: S3 yavaş/kesik bağlantıda `400` + `<Code>RequestTimeout</Code>` döner —
     * paylaşımlı hostingin tipik arızasıdır ve yeniden denemede geçer.
     */
    private static function tekrarDenenir($y)
    {
        $c = is_array($y) ? (int)$y['code'] : 0;
        if ($c === 400 && stripos((string)(isset($y['body']) ? $y['body'] : ''), '<Code>RequestTimeout</Code>') !== false) {
            return true;
        }
        return $c === 0 || $c === 408 || $c === 429 || $c >= 500;
    }

    private static function baslik($y, $ad)
    {
        $h = (is_array($y) && isset($y['headers']) && is_array($y['headers'])) ? $y['headers'] : array();
        foreach ($h as $k => $v) {
            if (strtolower((string)$k) === $ad) { return trim(is_array($v) ? (string)end($v) : (string)$v); }
        }
        return '';
    }

    private static function ozet($y)
    {
        if (!is_array($y)) { return 'yanıt yok'; }
        $govde = substr(preg_replace('/\s+/', ' ', (string)(isset($y['body']) ? $y['body'] : '')), 0, 300);
        $err = isset($y['err']) ? (string)$y['err'] : '';
        return 'HTTP ' . (int)$y['code'] . ($govde !== '' ? ': ' . $govde : '') . ($err !== '' ? ' [' . $err . ']' : '');
    }

    private static function httpsMi($url)
    {
        return is_string($url) && stripos($url, 'https://') === 0;
    }

    private static function bekle($sn)
    {
        if (is_callable(self::$bekleyici)) { call_user_func(self::$bekleyici, $sn); return; }
        sleep((int)$sn);
    }

    /**
     * Sonuç sözleşmesi: ok · remote_id · detail · belirsiz (STO-107) + S3'te s3_upload_id (STO-104)
     * ve başarı/belirsizlikte s3_etag (STO-102). Çağıran son üçünü tamamlama gövdesinde panele
     * iletir (`s3_upload_id`, `s3_etag`, `upload_uncertain`).
     */
    private static function sonuc($ok, $detay, $remoteId = '', $ek = array())
    {
        return array_merge(array('ok' => (bool)$ok, 'remote_id' => (string)$remoteId, 'detail' => (string)$detay,
                                 'belirsiz' => false), $ek);
    }
}

}

/**
 * WP HTTP katmanı — motorun beklediği biçimde döner. Adres güvenliği (SSRF) ÇAĞIRANDA
 * (köprü `ya_url_is_safe`) sınanır; burada yalnız taşıma.
 */
if ( ! function_exists( 'yedekalma_parcali_wp_http' ) ) {
    function yedekalma_parcali_wp_http( $yontem, $url, $basliklar, $govde ) {
        $assoc = array();
        foreach ( (array) $basliklar as $h ) {
            $p = explode( ':', (string) $h, 2 );
            if ( count( $p ) === 2 ) { $assoc[ trim( $p[0] ) ] = trim( $p[1] ); }
        }
        $args = array( 'method' => $yontem, 'headers' => $assoc, 'timeout' => 1800, 'sslverify' => true,
                       'redirection' => 0 );
        if ( $yontem !== 'DELETE' && $yontem !== 'GET' ) { $args['body'] = (string) $govde; }
        $r = wp_remote_request( $url, $args );
        if ( is_wp_error( $r ) ) {
            return array( 'code' => 0, 'body' => '', 'headers' => array(), 'err' => $r->get_error_message() );
        }
        // STO-101 (denetim 2026-10-14): WP 4.6'dan beri dönüş `CaseInsensitiveDictionary` NESNESİDİR.
        // `(array)` dönüşümü onu korumalı özelliğin tek anahtarına (`"\0*\0data"`) indiriyordu →
        // ETag HİÇ okunamıyor, 1.68.0'da 100 MiB üstü her S3 yedeği düşüyordu. Nesne doğrudan
        // dolaşılır (IteratorAggregate); `getAll()` varsa o kullanılır. Ölçen test:
        // backend/tests/Unit/ParcaliYuklemeWpBagdastiriciTest.php. `(array)` GERİ KONMASIN —
        // `scripts/check-twin-parity.mjs` bağdaştırıcı sözleşmesi bunu kırmızı yapar.
        $ham = wp_remote_retrieve_headers( $r );
        if ( is_object( $ham ) && method_exists( $ham, 'getAll' ) ) { $ham = $ham->getAll(); }
        $hdr = array();
        if ( is_array( $ham ) || $ham instanceof Traversable ) {
            foreach ( $ham as $k => $v ) { $hdr[ strtolower( (string) $k ) ] = $v; }
        }
        return array( 'code' => (int) wp_remote_retrieve_response_code( $r ), 'body' => (string) wp_remote_retrieve_body( $r ),
                      'headers' => $hdr, 'err' => '' );
    }
}
