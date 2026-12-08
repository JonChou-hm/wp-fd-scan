<?php
namespace ArrkhiveMemory;
defined('ABSPATH') || exit;

/** Small, bounded MIME profile for an isolated email-to-review proof. No network. */
final class MailMessage
{
    public const MAX_WIRE = 16777216;
    public const MAX_PHOTO = 5242880;
    private const MAX_PHOTOS = 5;

    public static function parse(string $raw): array
    {
        if ($raw === '' || strlen($raw) > self::MAX_WIRE) throw new \DomainException('message_size');
        $raw=str_replace("\r\n","\n",$raw);
        [$headers,$body]=self::split($raw);
        $parts=0;
        $message=self::part($headers,$body,0,$parts);
        $text=trim($message['plain']!==''?$message['plain']:$message['html']);
        if ($text==='' || strlen($text)>131072) throw new \DomainException('story_missing_or_large');
        $subject=self::decodedHeader($headers['subject']??'');
        $from=self::decodedHeader($headers['from']??'');
        $date=self::decodedHeader($headers['date']??'');
        $messageId=strtolower(trim($headers['message-id']??''));
        $fingerprint=hash('sha256',serialize([$messageId,$subject,$from,$date,$text,array_map(static fn($p)=>hash('sha256',$p['bytes']),$message['photos'])]));
        // Separate reference metadata preserves the historical replay fingerprint.
        $refs=$message['photos']?[]:self::safeReferences($message['plain']!==''?wp_extract_urls($text):array_merge(wp_extract_urls($text),$message['html_refs']));
        // Sender and subject are untrusted/display-only; never used for authorisation.
        return ['subject'=>$subject,'from'=>$from,'date'=>$date,'story'=>$text,'photos'=>$message['photos'],'references'=>$refs,'signature_images'=>$message['signature_images'],'fingerprint'=>$fingerprint];
    }

    /** Save a small set of unverified HTTPS targets as text. Never request them. */
    private static function safeReferences(array $candidates): array
    {
        $out=[];
        foreach ($candidates as $url) {
            if (!is_string($url) || strlen($url)>2048 || preg_match('/[\s\x00-\x1f\x7f]/',$url) || str_contains($url,'\\')) continue;
            $parts=wp_parse_url($url);
            if (!is_array($parts) || strtolower($parts['scheme']??'')!=='https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) continue;
            $clean=esc_url_raw($url,['https']);
            if ($clean!=='') $out[$clean]=$clean;
            if (count($out)>=5) break;
        }
        return array_values($out);
    }

    private static function split(string $part): array
    {
        $end=strpos($part,"\n\n");
        if ($end===false || $end>32768) throw new \DomainException('mime_headers');
        $head=substr($part,0,$end);
        $head=preg_replace('/\n[ \t]+/',' ',$head);
        $result=[];
        foreach (explode("\n",$head) as $line) {
            if (!preg_match('/^([A-Za-z0-9-]+):[ \t]*(.*)$/D',$line,$m)) throw new \DomainException('mime_headers');
            $key=strtolower($m[1]);
            if (isset($result[$key]) && in_array($key,['content-type','content-transfer-encoding','content-disposition','message-id','from','subject'],true)) throw new \DomainException('mime_duplicate_header');
            $result[$key]=$m[2];
        }
        return [$result,substr($part,$end+2)];
    }

    public static function decodedHeader(string $value): string
    {
        if (function_exists('iconv_mime_decode')) {
            $decoded=@iconv_mime_decode($value,ICONV_MIME_DECODE_CONTINUE_ON_ERROR,'UTF-8');
            if (is_string($decoded)) $value=$decoded;
        }
        return substr(wp_check_invalid_utf8($value,true),0,300);
    }

    private static function parameter(string $value,string $name): string
    {
        if (!preg_match('/(?:^|;)\s*'.preg_quote($name,'/').'\s*=\s*(?:"((?:[^"\\\\]|\\\\.)*)"|([^;\s]+))/i',$value,$m)) return '';
        return isset($m[2])?$m[2]:stripcslashes($m[1]);
    }

    private static function part(array $head,string $body,int $depth,int &$parts): array
    {
        if (++$parts>30 || $depth>6) throw new \DomainException('mime_complexity');
        $content=$head['content-type']??'text/plain';
        $type=strtolower(trim(explode(';',$content,2)[0]));
        $r=['plain'=>'','html'=>'','photos'=>[],'html_refs'=>[],'signature_images'=>0];
        if (str_starts_with($type,'multipart/')) {
            if (!in_array($type,['multipart/mixed','multipart/alternative','multipart/related'],true)) throw new \DomainException('mime_unsupported');
            $boundary=self::parameter($content,'boundary');
            if ($boundary===''||strlen($boundary)>70||preg_match('/[^\x20-\x7e]/',$boundary)) throw new \DomainException('mime_boundary');
            $pattern='/^--'.preg_quote($boundary,'/').'(--)?[ \t]*(?=\n|$)/m';
            preg_match_all($pattern,$body,$markers,PREG_OFFSET_CAPTURE);
            $end=count($markers[0]);
            if ($end<2||$end>31||($markers[1][$end-1][0]??'')!=='--') throw new \DomainException('mime_boundary');
            for ($i=0;$i<$end-1;$i++) {
                if (($markers[1][$i][0]??'')==='--') throw new \DomainException('mime_boundary');
                [$marker,$pos]=$markers[0][$i];
                $start=$pos+strlen($marker)+1;
                [$child,$payload]=self::split(substr($body,$start,$markers[0][$i+1][1]-$start-1));
                $result=self::part($child,$payload,$depth+1,$parts);
                foreach (['plain','html'] as $kind) {
                    if ($result[$kind]==='') continue;
                    if ($type==='multipart/alternative') {
                        if ($r[$kind]==='') {
                            $r[$kind]=$result[$kind];
                            if ($kind==='html') $r['html_refs']=$result['html_refs'];
                        }
                    } else {
                        $r[$kind].=($r[$kind]===''?'':"\n\n").$result[$kind];
                        if ($kind==='html') $r['html_refs']=self::safeReferences(array_merge($r['html_refs'],$result['html_refs']));
                    }
                }
                $r['photos']=array_merge($r['photos'],$result['photos']);
                $r['signature_images']+=$result['signature_images'];
                if (count($r['photos'])>self::MAX_PHOTOS) throw new \DomainException('too_many_photos');
            }
            return $r;
        }
        $disposition=$head['content-disposition']??'';
        $kind=strtolower(trim(explode(';',$disposition,2)[0]));
        if (!in_array($type,['text/plain','text/html','image/jpeg','image/png'],true)) throw new \DomainException('attachment_type');
        if (str_starts_with($type,'text/') && ($kind==='attachment'||self::parameter($disposition,'filename')!==''||self::parameter($content,'name')!=='')) throw new \DomainException('attachment_type');
        $encoding=strtolower(trim($head['content-transfer-encoding']??'7bit'));
        if ($encoding==='base64') $body=base64_decode($body,true);
        elseif ($encoding==='quoted-printable') $body=quoted_printable_decode($body);
        elseif (!in_array($encoding,['7bit','8bit'],true)) throw new \DomainException('mime_encoding');
        if (!is_string($body)) throw new \DomainException('mime_encoding');
        if (str_starts_with($type,'image/')) {
            if ($encoding!=='base64' || strlen($body)>self::MAX_PHOTO || $body==='') throw new \DomainException('photo_size_or_encoding');
            $size=@getimagesizefromstring($body);
            if (!$size||($size['mime']??'')!==$type||$size[0]<1||$size[1]<1||$size[0]>8000||$size[1]>8000||$size[0]*$size[1]>24000000) throw new \DomainException('photo_invalid');
            $extension=$type==='image/png'?'png':'jpg';
            $name=self::parameter($disposition,'filename')?:self::parameter($content,'name');
            // A filename and a small size by themselves are not evidence of a signature.
            // Only explicitly inline CID parts labelled as signatures are skipped; report the skip to the reviewer.
            if ($kind==='inline' && !empty($head['content-id']) && preg_match('/^(?:email[-_ ]?)?signature(?:[-_ ][a-z0-9]+)*\.(?:png|jpe?g)$/iD',$name)) {
                $r['signature_images']=1;return $r;
            }
            $name=sanitize_file_name(substr((string)pathinfo(self::decodedHeader($name),PATHINFO_FILENAME),0,100));
            $r['photos'][]=['name'=>($name?:'email-photo').'.'.$extension,'bytes'=>$body];
            return $r;
        }
        if (strlen($body)>131072) throw new \DomainException('story_size');
        $charset=self::parameter($content,'charset')?:'UTF-8';
        if (!in_array(strtolower($charset),['utf-8','us-ascii'],true)) {
            $body=function_exists('iconv')&&preg_match('/^[A-Za-z0-9_-]{1,32}$/D',$charset)?@iconv($charset,'UTF-8',$body):false;
            if (!is_string($body)) throw new \DomainException('mime_charset');
        }
        if (!preg_match('//u',$body) || strpos($body,"\0")!==false) throw new \DomainException('mime_text');
        if ($type==='text/html') {
            $tokens=new \WP_HTML_Tag_Processor($body);
            $targets=[];
            while ($tokens->next_tag('A')) {
                $href=$tokens->get_attribute('href');
                if (is_string($href)) $targets[]=$href;
                if (count($targets)>=20) break;
            }
            $r['html_refs']=self::safeReferences($targets);
            $body=preg_replace('/<\s*(?:br\b[^>]*|\/(?:p|div|li|h[1-6])\s*)>/i',"\n",$body);
            $r['html']=html_entity_decode(wp_strip_all_tags($body),ENT_QUOTES|ENT_HTML5,'UTF-8');
        } else $r['plain']=$body;
        return $r;
    }
}
