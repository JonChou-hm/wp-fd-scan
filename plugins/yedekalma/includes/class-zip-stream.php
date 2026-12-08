<?php
/**
 * Ya_Zip_Stream — EKLEYEREK yazan (append-only) ZIP üreteci.
 *
 * NEDEN VAR
 * ─────────
 * ZipArchive::close() arşivi HER SEFERİNDE BAŞTAN YAZAR. Yedekleme motoru işi HTTP
 * dilimlerine böldüğü için her dilim sonunda close() çağrılıyor ve N dilimlik bir yedekte
 * arşiv N kez yeniden yazılıyordu → maliyet O(n²). Ölçüm (gerçek site, 5502 dosya/118 MB):
 * 400 dosyada close() 56 sn, 5502 dosyada 153 sn. Ayrıca close() yeniden yazarken geçici
 * kopya tuttuğu için yedeğin ~2 KATI boş disk alanı gerekiyordu; yer yetmeyince PHP dosyayı
 * SESSİZCE sıfırlıyor ve "arşiv boş üretildi" hatası çıkıyordu.
 *
 * Bu sınıf ZIP'i olması gerektiği gibi yazar: her dosya arşivin SONUNA eklenir, daha önce
 * yazılmış hiçbir bayta dokunulmaz. Merkezi dizin (central directory) yalnızca EN SONDA bir
 * kez yazılır. Maliyet O(n), geçici kopya YOK, close() uçurumu YOK.
 *
 * DİLİMLER ARASI SÜREKLİLİK
 * ─────────────────────────
 * Arşiv 'ab' (append) kipinde açılır; merkezi dizin kayıtları arşivin YANINDAKİ bir yan
 * dosyada (<zip>.cd) biriktirilir. Böylece iş birden çok HTTP isteğine yayılsa bile durum
 * korunur — bellekte tutulmaz, wp_options'a yazılmaz.
 *
 * UYUMLULUK
 * ─────────
 * Ürettiği arşiv standart ZIP'tir; ZipArchive, unzip, Windows Gezgini ve mevcut geri yükleme
 * kodumuz sorunsuz okur. 4 GB üstü arşivler / 65535 üstü dosya sayısı için ZIP64 alanları
 * otomatik yazılır (yedeklerde 4 GB sık aşılır — bu ŞART).
 *
 * Bu dosya PHP modülündeki client_agent/ya_zipstream.php ile AYNIDIR (bilerek kopya: modül
 * tek başına dağıtılır, eklentiye bağımlı olamaz). Birinde düzeltme yapılırsa DİĞERİ DE
 * güncellenmelidir — 2026-08-06'da eklenti kopyası 119 satır GERİDE kalmıştı ve modülde
 * çözülmüş bozuk-arşiv hataları (kalıntı .cd, mükerrer ad, canlı dosya büyümesi, yanlış
 * UTF-8 bayrağı) eklentide hâlâ duruyordu.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'YA_AGENT_STANDALONE' ) ) {
    exit;
}

if ( ! class_exists( 'Ya_Zip_Stream' ) ) {

class Ya_Zip_Stream {

    /** 4 GB - 1: bu değeri aşan boyut/offset ZIP64 gerektirir. */
    const LIMIT32 = 4294967295;

    /** Bu boyuttan büyük dosyalar sıkıştırılmadan (STORE) akıtılır — bellek güvenliği. */
    const STORE_OVER = 8388608; // 8 MB

    /** Akıtma tampon boyutu. */
    const CHUNK = 1048576; // 1 MB

    /**
     * AGENT-002: mükerrer-ad defterinde tutulacak EN FAZLA girdi sayısı.
     *
     * DENETÇİ TURU 2 (2026-08-19): tavan 250.000'den 50.000'e ÇEKİLDİ. Defter parçalı yolda
     * HER dilimde yeniden kuruluyor ve parçalı yol tam da bellek/kaynak limitli hostingler
     * için var; 250k ad PHP hashtable'ında ~40 MB'dır ve dilim başına diskten okunan dosya
     * listesinin ÜSTÜNE biner. 50k ad ~8-10 MB'dır ve gerçek dosya sayısı dağılımını
     * fazlasıyla kapsar. Aşılırsa defter büyümez ve davranış AGENT-002 öncesine (deftersiz
     * resume) döner — koruma kapsamı daralır, bellek tavanı aşılmaz; durum `seenTruncated`
     * ile işaretlenip teşhise yazılır (sessiz kalmaz).
     */
    const SEEN_MAX = 50000;

    /** Zaten sıkıştırılmış türler: deflate boşuna CPU yakar, kazanç ~0. */
    private static $storeExt = [
        'jpg','jpeg','png','gif','webp','avif','ico','bmp','tif','tiff',
        'mp3','mp4','m4a','m4v','mov','avi','mkv','webm','ogg','ogv','wav','flac',
        'zip','gz','tgz','bz2','xz','7z','rar','woff','woff2','pdf','swf',
    ];

    /** @var resource|null Arşiv dosya tanıtıcısı ('ab'). */
    private $fh = null;

    /** @var resource|null Merkezi dizin yan dosyası ('ab'). */
    private $cdh = null;

    private $zipPath = '';
    private $cdPath  = '';

    /** @var int Arşivde şu anki yazma ofseti (= dosya boyutu). */
    private $offset = 0;

    /** @var int Bu nesne ömründe eklenen dosya sayısı. */
    public $numFiles = 0;

    /** @var string Son hata (boş = yok). */
    public $lastError = '';

    /**
     * ── CORE-008 (denetim 2026-08-14): "ZEHİRLİ" BAYRAĞI ────────────────────────
     * Bir `fwrite` başarısız olduğunda kısmi bayt yazılmış olabilir ama `$this->offset`
     * ilerletilmeden `false` dönülüyordu → izlenen ofset ile dosyanın GERÇEK boyutu
     * ayrışır ve sonraki TÜM merkezi dizin girdileri yanlış ofsete işaret eder
     * (yapısal olarak bozuk arşiv). İlk yazma hatasında nesne zehirlenir; sonraki
     * addFile/addFromString/finish çağrıları reddedilir.
     *
     * ⚠ Bu dosya client_agent/ya_zipstream.php ile İKİZDİR ve parite kapısı
     * (scripts/check-twin-parity.mjs) gövdeleri karşılaştırır — birini
     * değiştirirken diğerini de değiştirin.
     *
     * @var bool
     */
    public $poisoned = false;

    /** AGT-020: son `addFile()` cagrisinin ARSIVE YAZDIGI boyut/mtime (kopya ONCESI stat). */
    public $lastSize = 0;
    public $lastMtime = 0;

    /**
     * Arşivi açar.
     *
     * @param string $zipPath    Arşiv yolu.
     * @param bool   $truncate   true → sıfırdan başla (varsa sil). false → varsa DEVAM ET.
     * @param bool   $loadLedger false → mükerrer-ad defteri YÜKLENMEZ. Yalnız SONLANDIRMA
     *                           için: orada yeni girdi eklenmiyor, defter işe yaramıyor ama
     *                           `.cd` bir kez daha baştan ayrıştırılıp belleğe alınıyordu —
     *                           hem de arşivin EN BÜYÜK olduğu anda.
     * @return bool
     */
    public function open( $zipPath, $truncate = false, $loadLedger = true ) {
        $this->zipPath = $zipPath;
        $this->cdPath  = $zipPath . '.cd';
        if ( $truncate ) {
            if ( file_exists( $zipPath ) ) { @unlink( $zipPath ); }
            if ( file_exists( $this->cdPath ) ) { @unlink( $this->cdPath ); }
            // SAYAÇ DA SİLİNMELİ: '.cd.n' merkezi dizindeki KAYIT SAYISINI tutar ve EOCD'ye
            // yazılır. Sıfırdan başlarken silinmezse yeni arşiv "N+M kayıt var" diye beyan
            // eder, oysa M tanesi yoktur → libzip ZIP_ER_INCONS (kod 21) verir.
            if ( file_exists( $this->cdPath . '.n' ) ) { @unlink( $this->cdPath . '.n' ); }
        }
        // ── KALINTI MERKEZİ DİZİN KENDİLİĞİNDEN TEMİZLENİR (KRİTİK) ──
        // Arşiv YOK ama yan dosya (.cd) VAR ise, bu önceki BAŞARISIZ turdan kalmadır: doğrulama
        // başarısız olunca zip siliniyor, yan dosyalar kalıyordu. Sonraki tur zip'i sıfırdan
        // yazıp .cd'ye EKLEDİĞİ için merkezi dizin ESKİ arşivin ofsetlerini taşıyor ve arşiv
        // KALICI olarak bozuk çıkıyordu — domain bir daha asla yedeklenemiyordu (canlı:
        // dorukhospital.com, üst üste "bozuk zip", kod 21). Zip yoksa/boşsa yan dosyaları at.
        clearstatcache( true, $zipPath );
        if ( ! file_exists( $zipPath ) || (int) @filesize( $zipPath ) === 0 ) {
            if ( file_exists( $this->cdPath ) )        { @unlink( $this->cdPath ); }
            if ( file_exists( $this->cdPath . '.n' ) ) { @unlink( $this->cdPath . '.n' ); }
        }
        $this->fh = @fopen( $zipPath, 'ab' );
        if ( ! $this->fh ) { $this->lastError = 'Arşiv yazmak için açılamadı: ' . $zipPath; return false; }
        $this->cdh = @fopen( $this->cdPath, 'ab' );
        if ( ! $this->cdh ) {
            $this->lastError = 'Merkezi dizin dosyası açılamadı: ' . $this->cdPath;
            fclose( $this->fh ); $this->fh = null;
            return false;
        }
        clearstatcache( true, $zipPath );
        $this->offset = (int) @filesize( $zipPath );
        // AGENT-002: mükerrer-ad defterini ÖNCEKİ dilimlerden geri yükle (aşağıdaki nota bak).
        if ( $loadLedger ) { $this->loadSeenNames(); }
        return true;
    }

    /**
     * ── AGENT-002 (denetim 2026-08-19): AD DEFTERİ ARTIK DİLİMLER ARASI YAŞIYOR ──────────
     *
     * NE YANLIŞTI: `$seenNames` İSTEK ÖMÜRLÜYDÜ, arşiv ise dilimler arası `ab` kipinde
     * yaşıyor. Süreç bir dilimin ORTASINDA öldürülürse (kaynak limiti, bellek tavanı,
     * hosting süreç öldürme) zip ve `.cd` o girdileri İÇERİR ama state dilimin başındadır →
     * resume aynı dosyaları TEKRAR ekler ve mükerrer koruması yeni istekte BOŞ defterle
     * başladığı için devreye girmez. Sonuç: aynı ada sahip iki girdi → libzip arşivi
     * TUTARSIZ sayar (`ZIP_ER_INCONS`, kod 21) → doğrulama yedeği iptal eder. Kaynak limiti
     * yüzünden DÜZENLİ öldürülen bir hostingte bu döngü kendini tekrarlar (sahada yaşandı) —
     * yani yedek KALICI olarak alınamaz hâle gelir.
     *
     * Kalıcı çözüm: defterin OTORİTESİ arşivin kendisidir. Merkezî dizin yan dosyası (`.cd`)
     * zaten sırayla ayrıştırılabiliyor (`finish()` aynı ayrıştırmayı yapıyor). DİKKAT: `.cd`
     * kaydının VARLIĞI tek başına yeterli DEĞİLDİR — kayıt veriden ÖNCE yazılır. Bu yüzden
     * aşağıda ayrıca "verisi arşivde tam mı" kapısı vardır; ad ancak o kapıyı geçerse deftere
     * alınır (bkz. gövdedeki DENETÇİ TURU 2 notu).
     *
     * BELLEK: ad kümesi dosya sayısıyla büyür. ANA yol zaten tüm koşu boyunca aynı kümeyi
     * bellekte tutuyor (tek istekte N dosya), yani bu, parçalı yolu ana yolla EŞİTLER —
     * yeni bir tavan getirmez. Yine de üst sınır konur: `SEEN_MAX` aşılırsa yükleme durur
     * ve davranış BUGÜNKÜNE (deftersiz) döner — daha kötü değil, sadece koruma kapsamı
     * dışında kalır. Sessiz kalmasın diye `seenTruncated` ile işaretlenir.
     *
     * ⚠ Bu metot client_agent/ya_zipstream.php ile İKİZDİR — birini değiştirirken
     * diğerini de değiştirin.
     *
     * @return void
     */
    private function loadSeenNames() {
        if ( '' === $this->cdPath || ! file_exists( $this->cdPath ) ) { return; }
        $h = @fopen( $this->cdPath, 'rb' );
        if ( ! $h ) { return; }
        // ── DENETÇİ TURU 2 (2026-08-19): AD, ANCAK VERİSİ TAM YAZILMIŞSA DEFTERE GİRER ──
        // AGENT-002'nin ilk hâli `.cd`deki HER adı "yazılmış" sayıyordu. Oysa merkezî dizin
        // kaydı VERİDEN ÖNCE yazılır (`writeLocalHeader()`); girdinin verisi ondan sonra
        // akıtılır. Süreç tam o sırada öldürülürse (kaynak limiti, timeout, hosting süreç
        // öldürme) `.cd`de kayıt VARDIR ama arşivdeki veri YARIMDIR. Ad deftere alınınca
        // resume o girdiyi ATLIYOR, bir sonraki girdinin yerel başlığı yarım verinin üstüne
        // yazılıyor ve arşiv "kendi içinde tutarlı" göründüğü için doğrulama ONAYLIYOR
        // → SESSİZ bozuk yedek (DB dökümü kesik, dosya CRC'si hatalı). AGENT-002 öncesinde
        // aynı senaryo mükerrer ad üretip ZIP_ER_INCONS ile GÜRÜLTÜLÜ patlıyordu; yani
        // düzeltme, tam da kendi gerekçesindeki senaryoda gürültüyü sessizliğe çevirmişti.
        //
        // Kural: her kaydın verisinin BİTTİĞİ ofset hesaplanır (yerel başlık + ad + ZIP64 ek
        // alanı + csize) ve arşivin GERÇEK boyutuyla karşılaştırılır. Yetişmeyen ilk kayıtta
        // durulur — o kayıt (ve varsa sonrakiler) deftere GİRMEZ, resume girdiyi yeniden
        // yazar ve mükerrer ad gürültülü hatayı geri getirir. Sessiz bozulmaktan iyidir.
        clearstatcache( true, $this->zipPath );
        $zipSize = (int) @filesize( $this->zipPath );
        // BLOK OKUMA (kayıt başına fread DEĞİL): `open()` her dilimde çağrılıyor; kayıt
        // başına iki `fread` 100 bin girdide dilim başına 200 bin sistem çağrısı demekti.
        // 1 MB'lık tamponla ayrıştırma bellekte yapılır, bellek kullanımı sabit kalır.
        $buf = ''; $pos = 0; $eof = false;
        while ( true ) {
            if ( ! $eof && ( strlen( $buf ) - $pos ) < 65536 ) {
                if ( $pos > 0 ) { $buf = substr( $buf, $pos ); $pos = 0; }
                $more = fread( $h, self::CHUNK );
                if ( false === $more || '' === $more ) { $eof = true; }
                else { $buf .= $more; }
            }
            // Aynı kapı `finish()` ile birebir: yarım/artık kayıtta DUR (arşiv sonlandırma
            // da yalnız buraya kadarını geçerli sayar — iki taraf aynı sınırı görmeli).
            if ( ( strlen( $buf ) - $pos ) < 46 ) { break; }
            if ( substr( $buf, $pos, 4 ) !== "PK\x01\x02" ) { break; }
            $u = @unpack( 'vnlen/velen/vclen', substr( $buf, $pos + 28, 6 ) );
            if ( ! is_array( $u ) ) { break; }
            $nlen = (int) $u['nlen'];
            $rec  = 46 + $nlen + (int) $u['elen'] + (int) $u['clen'];
            if ( ( strlen( $buf ) - $pos ) < $rec ) {
                if ( $eof ) { break; }                  // yarım kayıt → dur
                if ( $pos > 0 ) { $buf = substr( $buf, $pos ); $pos = 0; }
                $more = fread( $h, max( self::CHUNK, $rec ) );
                if ( false === $more || '' === $more ) { $eof = true; }
                else { $buf .= $more; }
                continue;
            }
            // VERİ TAMLIĞI KAPISI (yukarıdaki nota bakın).
            $__cs = @unpack( 'V', substr( $buf, $pos + 20, 4 ) );
            $__lo = @unpack( 'V', substr( $buf, $pos + 42, 4 ) );
            if ( ! is_array( $__cs ) || ! is_array( $__lo ) ) { break; }
            $csize = (int) $__cs[1]; if ( $csize < 0 ) { $csize += 4294967296; }
            $loff  = (int) $__lo[1]; if ( $loff  < 0 ) { $loff  += 4294967296; }
            $lextra = 0;
            if ( self::LIMIT32 === $csize || self::LIMIT32 === $loff ) {
                // ZIP64: gerçek csize/ofset ek alandadır. Yazıcımız üçünü de (usize, csize,
                // localOffset) DAİMA yazar → 4 + 24 bayt. Çözemezsek fail-closed: dururuz.
                $__ex = substr( $buf, $pos + 46 + $nlen, (int) $u['elen'] );
                $__z  = ( strlen( $__ex ) >= 28 ) ? @unpack( 'vid/vsz/Pusize/Pcsize/Poff', substr( $__ex, 0, 28 ) ) : null;
                if ( ! is_array( $__z ) || 1 !== (int) $__z['id'] ) { $this->seenTruncated = true; break; }
                $csize  = (int) $__z['csize'];
                $loff   = (int) $__z['off'];
                $lextra = 20;   // yerel başlıktaki ZIP64 ek alanı: 4 başlık + 16 gövde
            }
            // Yerel başlık: 30 sabit + ad + (varsa) ZIP64 ek alanı; ardından csize bayt veri.
            if ( $loff + 30 + $nlen + $lextra + $csize > $zipSize ) {
                // Bu girdinin verisi arşivde TAM DEĞİL → deftere ALMA (resume yeniden yazsın).
                $this->seenTruncated = true;
                break;
            }
            if ( $nlen > 0 ) {
                $name = substr( $buf, $pos + 46, $nlen );
                if ( ! isset( $this->seenNames[ $name ] ) ) {
                    if ( count( $this->seenNames ) >= self::SEEN_MAX ) { $this->seenTruncated = true; break; }
                    $this->seenNames[ $name ] = 1;
                }
            }
            $pos += $rec;
        }
        fclose( $h );
        $this->seenLoaded = count( $this->seenNames );
    }

    /**
     * Diskteki bir dosyayı arşive ekler — ANINDA yazar (ZipArchive gibi close()'a ERTELEMEZ).
     *
     * Erteleme, "dosya sonradan silinirse arşive hiç girmez" sınıfı sessiz veri kayıplarının
     * kaynağıydı; burada dosya okunur okunmaz arşive işlenir.
     *
     * @param string $src        Kaynak dosya (mutlak yol).
     * @param string $entryName  Arşiv içi yol.
     * @return bool
     */
    public function addFile( $src, $entryName ) {
        if ( ! $this->fh ) { $this->lastError = 'Arşiv açık değil.'; return false; }
        // CORE-008: bir kez yazma hatası olduysa ofset takibi güvenilmez → devam ETME.
        if ( $this->poisoned ) { $this->lastError = 'Arşiv yazma hatası sonrası kullanılamaz (ofset güvenilmez).'; return false; }
        $size = @filesize( $src );
        if ( false === $size ) { $this->lastError = 'Boyut okunamadı: ' . $src; return false; }
        $mtime = (int) @filemtime( $src );
        if ( $mtime <= 0 ) { $mtime = time(); }
        // AGT-020: ARSIVE GIREN bayt kumesini tarif eden degerler BUNLARDIR (kopyalama
        // BASINDA okundu). Cagiran manifesti bunlarla yazar; kopya SONRASI stat ile
        // yazarsa, kopyalama sirasinda degisen dosya icin arsiv ESKI baytlari, manifest
        // YENI boyut/mtime tasir ve sonraki artimli "degismemis" deyip ATLAR.
        $this->lastSize  = (int) $size;
        $this->lastMtime = $mtime;

        $ext   = strtolower( (string) pathinfo( $entryName, PATHINFO_EXTENSION ) );
        $store = ( $size >= self::STORE_OVER ) || in_array( $ext, self::$storeExt, true ) || $size === 0;

        if ( $store ) {
            // STORE: CRC'yi akıtarak hesapla (bellek sabit), veriyi olduğu gibi kopyala.
            $crcHex = @hash_file( 'crc32b', $src );
            if ( false === $crcHex ) { $this->lastError = 'CRC hesaplanamadı: ' . $src; return false; }
            $crc = (int) hexdec( $crcHex );
            $in  = @fopen( $src, 'rb' );
            if ( ! $in ) { $this->lastError = 'Okunamadı: ' . $src; return false; }
            $__wh = $this->writeLocalHeader( $entryName, 0, $crc, $size, $size, $mtime );
            if ( null === $__wh ) { fclose( $in ); return true; }   // mükerrer → atlandı
            if ( ! $__wh ) { fclose( $in ); return false; }
            $written = 0;
            // ── BEYAN EDİLEN BOYUTTA KES (KRİTİK — ARŞİV BOZULMASININ KÖK NEDENİ) ──
            // Yerel başlıkta $size yazdık ve aşağıda ofseti $size kadar ilerletiyoruz. Döngü
            // eskiden feof'a kadar okuyordu; CANLI sitede dosya kopyalama sırasında BÜYÜRSE
            // (log, cache, oturum dosyası) beyan edilenden FAZLA bayt yazılıyordu. Sonuç:
            // gerçek dosya konumu ile izlediğimiz ofset kayıyor → merkezi dizindeki tüm
            // girdiler YANLIŞ ofsete işaret ediyor → arşiv yapısal olarak bozuk oluyor ve
            // CHECKCONS "bozuk zip" diyerek yedeği iptal ediyordu (canlı: dorukhospital.com,
            // 16.258 dosya / 1.114 MB paketlendikten SONRA). Yorum "fazlaysa kesmiştik" diyordu
            // ama kesen kod YOKTU. Artık okuma $size ile sınırlı.
            $remaining = $size;
            // ── CORE-012 (denetim 2026-08-14): OKUMA HATASI ≠ DOSYANIN KÜÇÜLMESİ ──────────
            // Döngü eskiden `false === $buf || '' === $buf` ile İKİSİNDE DE aynı şekilde
            // kırılıyordu ve eksik baytlar aşağıda NUL ile DOLDURULUP `addFile` **true**
            // dönüyordu. Geçici bir okuma hatası dosyayı yedekte NUL DOLGULU hâle getiriyor,
            // çağıran onu manifeste "doğru boyut/mtime" ile yazıyor ve SONRAKİ TÜM
            // ARTIMLILAR o dosyayı atlıyordu → bozukluk bir sonraki TAM yedeğe kadar kalıyordu.
            //
            // Ayrım şart: dosyanın KÜÇÜLMESİ canlı sitede olağandır (log rotasyonu, cache
            // temizliği) ve NUL dolgusu orada DOĞRU çözümdür (ofset korunur). Okuma HATASI
            // ise veri kaybıdır ve sessiz kalmamalıdır.
            //
            // ⚠ BU DÜZELTME ÖNCE YALNIZ MODÜL KOPYASINA UYGULANDI; ikiz parite kapısı
            // ayrışmayı yakaladı ve buraya taşındı. Kapının var olma sebebi tam olarak bu:
            // 2026-08-06'da eklenti kopyası 119 satır geride kalmış, modülde çözülmüş
            // bozuk-arşiv hataları eklentide durmaya devam etmişti.
            $readError = false;
            while ( $remaining > 0 && ! feof( $in ) ) {
                $buf = fread( $in, (int) min( self::CHUNK, $remaining ) );
                if ( false === $buf ) { $readError = true; break; }   // gerçek I/O hatası
                if ( '' === $buf ) { break; }                          // EOF → dosya küçülmüş
                if ( ! $this->w( $this->fh, $buf ) ) {
                    fclose( $in );
                    // CORE-008: yerel başlık ZATEN yazıldı ve kısmi veri gitmiş olabilir →
                    // ofset artık gerçeği yansıtmıyor. Nesneyi zehirle.
                    $this->poisoned = true;
                    $this->lastError = 'Arşive yazılamadı (disk dolu olabilir): ' . $entryName;
                    $this->addFailed++;
                    return false;
                }
                $written   += strlen( $buf );
                $remaining -= strlen( $buf );
            }
            fclose( $in );
            // CANLI DOSYA UYARISI: boyut/mtime kopyalama sırasında değiştiyse bu girdinin
            // CRC'si (kopyalamadan ÖNCE hesaplandı) yazılan baytlarla uyuşmayabilir. Arşiv
            // YAPISAL olarak sağlamdır (ofsetler doğru) ama o tek dosya geri yüklenirken
            // CRC uyarısı verebilir. Sessiz kalmak yerine sayıyoruz — teşhis edilebilir olsun.
            clearstatcache( true, $src );
            if ( (int) @filesize( $src ) !== (int) $size || (int) @filemtime( $src ) !== (int) $mtime ) {
                $this->changedDuringCopy++;
                $this->lastChanged = $entryName;
            }
            // Dosya okuma sırasında KÜÇÜLDÜYSE beyan edilen boyutu sıfırla tamamla — yoksa
            // yine ofset kayar. (Büyüme durumu yukarıda kesilerek çözülür.)
            if ( $written < $size ) {
                $pad = $size - $written;
                while ( $pad > 0 ) {
                    $n = min( $pad, self::CHUNK );
                    // BKP-108: dolgu yazmasi da kontrol edilir. Kontrolsuzken dolgu yarim
                    // kaliyor, `$this->offset += $size` yine de calisiyordu -> ofset kaymasi.
                    if ( ! $this->w( $this->fh, str_repeat( "\0", $n ) ) ) {
                        $this->poisoned = true;
                        $this->lastError = 'Arsive yazilamadi (dolgu, disk dolu olabilir): ' . $entryName;
                        $this->addFailed++;
                        return false;
                    }
                    $pad -= $n;
                }
            }
            $this->offset += $size;
            // CORE-012: dolgu YAPILDI (arşiv yapısal olarak sağlam kalsın) ama girdi GÜVENİLİR
            // DEĞİL. Çağıran `false` görünce manifeste YAZMAZ → dosya bir sonraki artımlıda
            // yeniden denenir. Arşivde bozuk bir kopya kalır ama sistem onu "iyi" sanmaz:
            // sessiz kalıcı kayıp yerine görünür ve kendini onaran bir durum.
            if ( $readError ) {
                $this->addFailed++;
                $this->lastError = 'Dosya okunurken hata (girdi güvenilmez, manifeste yazılmayacak): ' . $entryName;
                $this->numFiles++;   // girdi fiziksel olarak arşivde → merkezi dizin sayımı doğru kalmalı
                return false;
            }
        } else {
            // DEFLATE: küçük dosya → tek seferde oku, ham deflate uygula.
            $data = @file_get_contents( $src );
            if ( false === $data ) { $this->lastError = 'Okunamadı: ' . $src; return false; }
            return $this->addFromString( $entryName, $data, $mtime );
        }

        $this->numFiles++;
        return true;
    }

    /**
     * Bellekteki veriyi arşive ekler.
     *
     * @param string   $entryName Arşiv içi yol.
     * @param string   $data      Ham veri.
     * @param int|null $mtime     Değiştirilme zamanı (varsayılan: şimdi).
     * @return bool
     */
    public function addFromString( $entryName, $data, $mtime = null ) {
        if ( ! $this->fh ) { $this->lastError = 'Arşiv açık değil.'; return false; }
        // CORE-008: zehirli nesneye yeni girdi eklenmez (ofset takibi güvenilmez).
        if ( $this->poisoned ) { $this->lastError = 'Arşiv yazma hatası sonrası kullanılamaz (ofset güvenilmez).'; return false; }
        if ( null === $mtime ) { $mtime = time(); }
        $size = strlen( $data );
        $crc  = crc32( $data );

        $ext = strtolower( (string) pathinfo( $entryName, PATHINFO_EXTENSION ) );
        if ( $size >= self::STORE_OVER || in_array( $ext, self::$storeExt, true ) || 0 === $size ) {
            $method = 0;
            $payload = $data;
        } else {
            // AGT-024 (denetim 2026-09-19): `gzdeflate()` KORUMASIZDI — `@` TANIMSIZ
            // fonksiyonu kurtarmaz (PHP 8: fatal). zlib kapaliysa dogru davranis
            // SAKLAMAKtir: arsiv buyur ama URETILIR. Ikizi `client_agent/ya_zipstream.php`.
            $payload = function_exists( 'gzdeflate' ) ? @gzdeflate( $data, 6 ) : false;
            if ( false === $payload || strlen( $payload ) >= $size ) {
                $method = 0;          // sıkıştırma kazandırmadı → olduğu gibi sakla
                $payload = $data;
            } else {
                $method = 8;
            }
        }
        $csize = strlen( $payload );

        $__wh = $this->writeLocalHeader( $entryName, $method, $crc, $csize, $size, $mtime );
        if ( null === $__wh ) { return true; }   // mükerrer → atlandı
        if ( ! $__wh ) { return false; }
        if ( ! $this->w( $this->fh, $payload ) ) {
            // CORE-008: yerel başlık yazıldı, veri yazılamadı → ofset güvenilmez.
            $this->poisoned = true;
            $this->lastError = 'Arşive yazılamadı (disk dolu olabilir): ' . $entryName;
            $this->addFailed++;
            return false;
        }
        $this->offset += $csize;
        $this->numFiles++;
        return true;
    }

    /**
     * Arşivi sonlandırır: merkezi dizin + son kayıt yazılır.
     *
     * @return bool
     */
    public function finish() {
        if ( ! $this->fh ) { $this->lastError = 'Arşiv açık değil.'; return false; }
        // CORE-008: YARIM bir arşivi SONLANDIRMA. Merkezi dizin yazılırsa dosya
        // "geçerli zip" görünür ama girdilerin bir kısmı yanlış ofsete işaret eder —
        // bozukluk ancak geri yükleme gününde anlaşılır. Sonlandırmamak, çağıranın
        // dilimi hata ile bitirip oturumu sıfırlamasını sağlar.
        if ( $this->poisoned ) { $this->lastError = 'Arşiv yazma hatası nedeniyle sonlandırılmadı (ofset güvenilmez).'; return false; }
        // AGT-023: son <=8 KB'da ENOSPC gorunmezdi — `fflush`/`fclose` donusu OKUNMUYORDU.
        if ( ! $this->kapat( $this->cdh, 'merkezi dizin' ) ) { return false; }
        $this->cdh = null;

        $cdOffset = $this->offset;
        $count    = 0;
        $cdSize   = 0;

        // ── ÖNCE AYRIŞTIR, SONRA TAM O KADARINI KOPYALA (KRİTİK) ──
        // Eskiden yan dosya (.cd) OLDUĞU GİBİ arşive ekleniyor, kayıt sayısı ise ayrı bir
        // sayaçtan alınıyordu. Dosyanın sonunda yarım/artık bir kayıt kalırsa (yarıda kesilen
        // tur, disk dolması, eşzamanlı yazma) EOCD "N kayıt, M bayt" derken arşivde fazladan
        // baytlar kalıyor ve libzip arşivi TUTARSIZ ilan edip AÇAMIYOR (ZIP_ER_INCONS, 21) —
        // sahada bir site bu yüzden hiç yedeklenemedi. Artık kayıtlar sırayla ayrıştırılır,
        // GEÇERLİ kısmın uzunluğu ölçülür ve arşive YALNIZCA o kısım kopyalanır; EOCD de bu
        // ölçüme göre yazılır. Artık bayt varsa sayılır ve teşhis için saklanır.
        $validLen = 0;
        $chk = @fopen( $this->cdPath, 'rb' );
        if ( ! $chk ) { $this->lastError = 'Merkezi dizin okunamadı.'; return false; }
        while ( true ) {
            $h = fread( $chk, 46 );
            if ( false === $h || strlen( $h ) < 46 || substr( $h, 0, 4 ) !== "PK\x01\x02" ) { break; }
            $u = @unpack( 'vnlen/velen/vclen', substr( $h, 28, 6 ) );
            if ( ! is_array( $u ) ) { break; }
            $skip = (int) $u['nlen'] + (int) $u['elen'] + (int) $u['clen'];
            $rest = fread( $chk, $skip );
            if ( false === $rest || strlen( $rest ) < $skip ) { break; }   // yarım kayıt → dur
            $validLen += 46 + $skip;
            $count++;
        }
        $cdFileSize = (int) @filesize( $this->cdPath );
        if ( $validLen < $cdFileSize ) { $this->cdTailBytes = $cdFileSize - $validLen; }
        fclose( $chk );
        if ( $count <= 0 ) { $this->lastError = 'Merkezi dizin boş/okunamadı — arşiv sonlandırılamaz.'; return false; }

        $in = @fopen( $this->cdPath, 'rb' );
        if ( ! $in ) { $this->lastError = 'Merkezi dizin okunamadı.'; return false; }
        $remain = $validLen;
        while ( $remain > 0 ) {
            $buf = fread( $in, (int) min( self::CHUNK, $remain ) );
            if ( false === $buf || '' === $buf ) { break; }
            if ( ! $this->w( $this->fh, $buf ) ) {
                fclose( $in );
                $this->lastError = 'Merkezi dizin yazılamadı (disk dolu olabilir).';
                return false;
            }
            $cdSize += strlen( $buf );
            $remain -= strlen( $buf );
        }
        fclose( $in );

        // (Kayıt sayısı ve geçerli uzunluk yukarıda ayrıştırma sırasında hesaplandı.)
        $counterFile = (int) @file_get_contents( $this->cdPath . '.n' );
        if ( $counterFile !== $count ) { $this->countMismatch = $counterFile . '!=' . $count; }

        $needZip64 = ( $count > 65535 ) || ( $cdOffset > self::LIMIT32 ) || ( $cdSize > self::LIMIT32 );
        if ( $needZip64 ) {
            $z64 = "\x50\x4b\x06\x06"
                 . pack( 'P', 44 )          // bu kaydın kalan boyutu
                 . pack( 'v', 45 )          // sürüm (yapan)
                 . pack( 'v', 45 )          // sürüm (gereken)
                 . pack( 'V', 0 )           // bu disk
                 . pack( 'V', 0 )           // merkezi dizinin başladığı disk
                 . pack( 'P', $count )      // bu diskteki kayıt sayısı
                 . pack( 'P', $count )      // toplam kayıt sayısı
                 . pack( 'P', $cdSize )
                 . pack( 'P', $cdOffset );
            $z64 .= "\x50\x4b\x06\x07"
                 . pack( 'V', 0 )
                 . pack( 'P', $cdOffset + $cdSize )   // ZIP64 son kaydının ofseti
                 . pack( 'V', 1 );
            // BKP-108: ZIP64 son kaydinin donusu hic kontrol edilmiyordu; yazilamazsa
            // EOCD yine yaziliyor ve >4 GB arsiv sessizce bozuk sonlaniyordu.
            if ( ! $this->w( $this->fh, $z64 ) ) {
                $this->lastError = 'ZIP64 son kaydi yazilamadi (disk dolu olabilir).';
                return false;
            }
        }

        $eocd = "\x50\x4b\x05\x06"
              . pack( 'v', 0 )
              . pack( 'v', 0 )
              . pack( 'v', $needZip64 ? 0xFFFF : $count )
              . pack( 'v', $needZip64 ? 0xFFFF : $count )
              . pack( 'V', $needZip64 ? 0xFFFFFFFF : $cdSize )
              . pack( 'V', $needZip64 ? 0xFFFFFFFF : $cdOffset )
              . pack( 'v', 0 );
        if ( ! $this->w( $this->fh, $eocd ) ) {
            $this->lastError = 'Arşiv sonlandırılamadı (disk dolu olabilir).';
            return false;
        }
        // AGT-023: burada dusersek `.cd` kaniti SILINMEZ — sonraki dilim yeniden denesin.
        if ( ! $this->kapat( $this->fh, 'arsiv' ) ) { return false; }
        $this->fh = null;
        @unlink( $this->cdPath );
        @unlink( $this->cdPath . '.n' );
        return true;
    }

    /** Sonlandırmadan bırakır (dilim sonu) — arşiv bir sonraki dilimde DEVAM eder. */
    /**
     * TAM YAZMA (BKP-108, denetim 2026-08-16).
     *
     * CORE-008 tum yazma noktalarina `if ( false === fwrite(...) )` kapisi koydu. Ama `fwrite`
     * KISMI yazdiginda `false` DEGIL, yazilan bayt sayisini dondurur - hicbir yerde
     * `!== strlen($buf)` karsilastirmasi yoktu ve ofset kosulsuz ilerletiliyordu. Disk/kota
     * sinirinda kismi yazma -> izlenen ofset ile dosyanin gercek boyutu ayrisir -> merkezi
     * dizindeki SONRAKI TUM girdiler yanlis ofsete isaret eder = yapisal olarak bozuk arsiv.
     *
     * Bu yardimci kisa yazmayi HATA saymaz; TAMAMLAR. Yalnizca ilerleme duruncaya kadar
     * (fwrite `false` ya da 0 dondurene kadar) yazar. Boylece gecici kisa yazmalar sorunsuz
     * tamamlanir, gercek disk-dolu durumu ise `false` ile bildirilir ve cagiran nesneyi
     * zehirler. Ofset ancak yazma TAM bittiginde ilerletilir.
     *
     * @param resource $fh
     * @param string   $buf
     * @return bool TAMAMI yazildiysa true.
     */
    private function w( $fh, $buf ) {
        $len = strlen( $buf );
        if ( 0 === $len ) { return true; }
        $off = 0;
        while ( $off < $len ) {
            $n = @fwrite( $fh, 0 === $off ? $buf : substr( $buf, $off ) );
            if ( false === $n || 0 === (int) $n ) { return false; }
            $off += (int) $n;
        }
        return true;
    }

    /**
     * AGT-023: akisi GUVENLE kapat — `fflush` VE `fclose` donusu OKUNUR.
     * @return bool false = son tampon DISKE INMEDI (disk/kota dolu) — arsiv EKSIK.
     */
    private function kapat( $akis, $ad ) {
        if ( ! is_resource( $akis ) ) { return true; }
        $ok = @fflush( $akis );
        if ( ! @fclose( $akis ) ) { $ok = false; }
        if ( ! $ok ) {
            $this->poisoned = true;
            $this->lastError = $ad . ' kapatilamadi — son tampon diske inmedi (disk/kota dolu olabilir).';
        }
        return $ok;
    }

    /**
     * Parça sonu: akışları bırak (merkezi dizin YAZILMAZ — sonraki dilim `ab` ile sürer).
     *
     * BKP-4007 (denetim 2026-10-08): AGT-023'ün `finish()`e koyduğu `kapat()` buraya
     * taşınmamıştı — `fflush`/`fclose` dönüşü okunmuyordu. Disk/kota tam dilim sonunda
     * dolarsa `.cd`nin son kayıtları ya da arşivin son ≤8 KB'si kaybolur, çağıran ise
     * ilerlemeyi kalıcılaştırırdı. Modül kopyasıyla (client_agent/ya_zipstream.php) AYNI gövde.
     * @return bool false = son tampon DISKE INMEDI — arşiv ZEHİRLİ, çağıran ilerlemeyi YAZMAMALI.
     */
    public function suspend() {
        $ok = true;
        if ( $this->cdh ) { if ( ! $this->kapat( $this->cdh, 'merkezi dizin' ) ) { $ok = false; } $this->cdh = null; }
        if ( $this->fh )  { if ( ! $this->kapat( $this->fh, 'arsiv' ) ) { $ok = false; } $this->fh = null; }
        return $ok;
    }

    /** Şimdiye kadar arşive yazılmış toplam bayt (ilerleme göstergesi için). */
    public function bytesWritten() { return $this->offset; }

    /** Kopyalama sırasında DEĞİŞEN dosya sayısı (canlı site) — teşhis için. */
    public $changedDuringCopy = 0;
    public $lastChanged = '';
    /** Eklenemeyen (hata dönen) girdi sayısı — bozuk arşiv teşhisinde kritik. */
    public $addFailed = 0;
    /** Yan sayaç ile gerçek kayıt sayısı uyuşmazsa '<sayaç>!=<gerçek>' — teşhis izi. */
    public $countMismatch = '';
    /** UTF-8 olmayan (eski kodlamalı) dosya adı sayısı — teşhis izi. */
    public $nonUtf8Names = 0;
    public $lastNonUtf8 = '';
    /** Merkezi dizin dosyasının sonunda kalan ARTIK bayt (yarım kayıt) — teşhis izi. */
    public $cdTailBytes = 0;
    /** Mükerrer olduğu için atlanan girdi sayısı + sonuncusunun adı. */
    public $dupSkipped = 0;
    public $lastDup = '';
    /**
     * Arşive yazılmış girdi adları (mükerrer engelleme).
     * AGENT-002: artık YALNIZ bu çalıştırmanınkiler değil — `open()` defteri `.cd` yan
     * dosyasından geri yükler, yani ÖNCEKİ dilimlerde yazılan adlar da burada bulunur.
     */
    private $seenNames = array();

    /** AGENT-002: `.cd`'den geri yüklenen ad sayısı (teşhis izi). */
    public $seenLoaded = 0;
    /** AGENT-002: defter SEEN_MAX'a dayandı → mükerrer koruması bu koşuda EKSİK. */
    public $seenTruncated = false;

    /** Merkezi dizine yazılmış girdi sayısı. */
    public function entryCount() { return $this->numFiles; }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Yerel başlığı yazar ve merkezi dizin kaydını yan dosyaya biriktirir.
     */
    private function writeLocalHeader( $name, $method, $crc, $csize, $size, $mtime ) {
        $name = str_replace( '\\', '/', (string) $name );
        $name = ltrim( $name, '/' );
        if ( '' === $name ) { $this->lastError = 'Boş arşiv yolu.'; return false; }
        // ── MÜKERRER GİRDİ ADI ENGELLENİR ──
        // Aynı ad iki kez yazılırsa libzip arşivi TUTARSIZ sayar (ZIP_ER_INCONS, kod 21) ve
        // doğrulama başarısız olur → yedek iptal edilir. Dosya listesi aynı yolu iki kez
        // üretebiliyor (farklı tarama kökleri, sembolik bağ, aynı dosyanın iki yoldan
        // görünmesi). İlk kopya korunur, ikincisi ATLANIR — içerik kaybı yok, arşiv geçerli.
        if ( isset( $this->seenNames[ $name ] ) ) {
            $this->dupSkipped++;
            $this->lastDup = $name;
            return null;   // null = "yazılmadı ama hata değil"
        }
        // AGT-022: tavan YALNIZ yuklemede uygulaniyordu; vaat edilen bellek tavani, tam da
        // onun icin var oldugu (bellek-limitli host) yazma yolunda YOKTU.
        if ( count( $this->seenNames ) >= self::SEEN_MAX ) {
            $this->seenTruncated = true;
        } else {
            $this->seenNames[ $name ] = 1;
        }

        list( $dosTime, $dosDate ) = self::dosTime( $mtime );
        $zip64 = ( $size > self::LIMIT32 ) || ( $csize > self::LIMIT32 ) || ( $this->offset > self::LIMIT32 );

        // ── UTF-8 BAYRAĞI YALNIZCA AD GERÇEKTEN UTF-8 İSE ──
        // Bit 11 "bu ad UTF-8'dir" beyanıdır. Her girdiye koşulsuz basılıyordu; oysa paylaşımlı
        // hostinglerde dosya adları ISO-8859-9/Windows-1254 gibi eski kodlamalarda olabiliyor
        // (Türkçe karakterli eski yüklemeler). Böyle bir adda bayrak yanlış beyandır ve libzip
        // arşivi TUTARSIZ sayıp AÇMAYI REDDEDER (ZIP_ER_INCONS, kod 21) → yedek iptal.
        // Sahada bir site tam bu yüzden hiç yedeklenemedi (16.258 dosya paketlendikten sonra).
        // Ad geçerli UTF-8 ise bayrağı basarız (Türkçe adlar doğru çözülür), değilse basmayız —
        // arşiv geçerli kalır, ad da eski kodlamayla saklanır.
        $isUtf8 = ( '' === $name ) || ( function_exists( 'mb_check_encoding' )
            ? mb_check_encoding( $name, 'UTF-8' )
            : (bool) preg_match( '//u', $name ) );
        if ( ! $isUtf8 ) { $this->nonUtf8Names++; $this->lastNonUtf8 = $name; }
        $flags  = $isUtf8 ? 0x0800 : 0x0000;
        $verNeed = $zip64 ? 45 : ( 8 === $method ? 20 : 10 );

        $extraLocal = '';
        if ( $zip64 ) {
            // Yerel başlıkta ZIP64 ek alanı: usize + csize (offset YALNIZ merkezi dizinde).
            $extraLocal = pack( 'v', 0x0001 ) . pack( 'v', 16 ) . pack( 'P', $size ) . pack( 'P', $csize );
        }

        $localOffset = $this->offset;
        $hdr = "\x50\x4b\x03\x04"
             . pack( 'v', $verNeed )
             . pack( 'v', $flags )
             . pack( 'v', $method )
             . pack( 'v', $dosTime )
             . pack( 'v', $dosDate )
             . pack( 'V', $crc & 0xFFFFFFFF )
             . pack( 'V', $zip64 ? 0xFFFFFFFF : $csize )
             . pack( 'V', $zip64 ? 0xFFFFFFFF : $size )
             . pack( 'v', strlen( $name ) )
             . pack( 'v', strlen( $extraLocal ) )
             . $name
             . $extraLocal;
        if ( ! $this->w( $this->fh, $hdr ) ) {
            // CORE-008: başlığın BİR KISMI yazılmış olabilir → ofset güvenilmez.
            $this->poisoned = true;
            $this->lastError = 'Yerel başlık yazılamadı (disk dolu olabilir): ' . $name;
            return false;
        }
        $this->offset += strlen( $hdr );

        // ── Merkezi dizin kaydı (yan dosyaya) ──
        $extraCd = '';
        if ( $zip64 ) {
            $extraCd = pack( 'v', 0x0001 ) . pack( 'v', 24 )
                     . pack( 'P', $size ) . pack( 'P', $csize ) . pack( 'P', $localOffset );
        }
        $cd = "\x50\x4b\x01\x02"
            . pack( 'v', $zip64 ? 45 : 20 )       // sürüm (yapan)
            . pack( 'v', $verNeed )
            . pack( 'v', $flags )
            . pack( 'v', $method )
            . pack( 'v', $dosTime )
            . pack( 'v', $dosDate )
            . pack( 'V', $crc & 0xFFFFFFFF )
            . pack( 'V', $zip64 ? 0xFFFFFFFF : $csize )
            . pack( 'V', $zip64 ? 0xFFFFFFFF : $size )
            . pack( 'v', strlen( $name ) )
            . pack( 'v', strlen( $extraCd ) )
            . pack( 'v', 0 )                      // yorum uzunluğu
            . pack( 'v', 0 )                      // disk no
            . pack( 'v', 0 )                      // iç öznitelik
            . pack( 'V', 0100644 << 16 )          // dış öznitelik (unix 0644)
            . pack( 'V', $zip64 ? 0xFFFFFFFF : $localOffset )
            . $name
            . $extraCd;
        if ( ! $this->w( $this->cdh, $cd ) ) {
            // CORE-008: yerel başlık arşive GİRDİ ama merkezi dizin kaydı girmedi →
            // arşiv ile CD ayrıştı; devam etmek bozuk arşiv üretir.
            $this->poisoned = true;
            $this->lastError = 'Merkezi dizin kaydı yazılamadı (disk dolu olabilir).';
            return false;
        }
        // Sayaç: merkezi dizin kayıt sayısını ayrı tut (yan dosyayı ayrıştırmaya gerek kalmasın).
        $n = (int) @file_get_contents( $this->cdPath . '.n' );
        @file_put_contents( $this->cdPath . '.n', (string) ( $n + 1 ), LOCK_EX );
        return true;
    }

    /** Unix zaman damgasını DOS tarih/saat çiftine çevirir. */
    private static function dosTime( $ts ) {
        $y = (int) gmdate( 'Y', $ts );
        if ( $y < 1980 ) { $ts = 315532800; $y = 1980; } // ZIP 1980 öncesini temsil edemez
        $dosDate = ( ( $y - 1980 ) << 9 ) | ( (int) gmdate( 'n', $ts ) << 5 ) | (int) gmdate( 'j', $ts );
        $dosTime = ( (int) gmdate( 'G', $ts ) << 11 ) | ( (int) gmdate( 'i', $ts ) << 5 ) | ( (int) gmdate( 's', $ts ) >> 1 );
        return [ $dosTime, $dosDate ];
    }
}

}
