<?php
/** Event occurrence engine and occurrence cache. */
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Occurrence_Engine {
    private const MAX_QUERY_RANGE_DAYS = 730;
    private const MAX_QUERY_LIMIT = 1000;
    private const CACHE_GROUP = 'evqra_occurrences';
    private const CACHE_TTL = 60;

    public static function table() { global $wpdb; return $wpdb->prefix . 'evqra_event_occurrences'; }
    private static function ensure_table() { static $installed = false; if ($installed) return; self::install(); $installed = true; }

    public static function install() {
        global $wpdb; require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table=self::table(); $charset=$wpdb->get_charset_collate();
        $sql="CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_id bigint(20) unsigned NOT NULL,
            occurrence_key varchar(64) NOT NULL,
            start_utc datetime NOT NULL,
            end_utc datetime NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'scheduled',
            override_start_utc datetime NULL,
            override_end_utc datetime NULL,
            override_venue_id bigint(20) unsigned NULL,
            override_capacity bigint(20) unsigned NULL,
            source_hash char(64) NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY event_occurrence (event_id, occurrence_key),
            KEY range_lookup (start_utc, end_utc),
            KEY event_range (event_id, start_utc),
            KEY status_range (status, start_utc)
        ) {$charset};";
        dbDelta($sql);
    }

    public static function invalidate_event($event_id) {
        global $wpdb; $event_id=absint($event_id); if(!$event_id)return;

        self::ensure_table(); $wpdb->delete(self::table(),['event_id'=>$event_id],['%d']);
        self::bump_event_cache_version($event_id);
    }
    public static function maybe_invalidate_event($event_id) {
        global $wpdb; $event_id=absint($event_id); if(!$event_id)return false; self::ensure_table();
        $stored=$wpdb->get_var($wpdb->prepare('SELECT source_hash FROM %i WHERE event_id=%d ORDER BY id DESC LIMIT 1',self::table(),$event_id));
        if(!$stored)return false; $current=self::event_source_hash($event_id); if(hash_equals((string)$stored,(string)$current))return false;
        self::invalidate_event($event_id); return true;
    }
public static function invalidate_all(){global $wpdb;self::ensure_table();$wpdb->query($wpdb->prepare('TRUNCATE TABLE %i',self::table()));wp_cache_delete('all_version',self::CACHE_GROUP);}
    public static function event_source_hash($event_id){$parts=[get_post_meta($event_id,'_evqra_event_date',true),get_post_meta($event_id,'_evqra_event_time',true),get_post_meta($event_id,'_evqra_event_end_date',true),get_post_meta($event_id,'_evqra_event_end_time',true),get_post_meta($event_id,'_evqra_event_timezone',true),get_post_meta($event_id,'_evqra_event_all_day',true)];return hash('sha256',wp_json_encode($parts));}

    public static function ensure_range($range_start,$range_end,$event_ids=[]) {
        $range_start=self::normalize_datetime($range_start,false);$range_end=self::normalize_datetime($range_end,false);
        if(!$range_start||!$range_end||$range_end<=$range_start||!self::range_allowed($range_start,$range_end))return 0; self::ensure_table();
        if(!$event_ids){$query=new WP_Query(['post_type'=>'evqra_event','post_status'=>'publish','posts_per_page'=>5000,'fields'=>'ids','no_found_rows'=>true,'meta_query'=>[['key'=>'_evqra_event_date','value'=>$range_end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d'),'compare'=>'<=','type'=>'DATE']]]);$event_ids=$query->posts;}
        $created=0;foreach(array_unique(array_map('absint',(array)$event_ids)) as $event_id){if(!$event_id||get_post_type($event_id)!=='evqra_event'||get_post_status($event_id)!=='publish')continue;self::maybe_invalidate_event($event_id);$created+=self::sync_event_range($event_id,$range_start,$range_end);}return $created;
    }

    public static function sync_event_range($event_id,DateTimeInterface $range_start,DateTimeInterface $range_end){
        global $wpdb;$event_id=absint($event_id);if(!$event_id||$range_end<=$range_start||!self::range_allowed($range_start,$range_end))return 0;self::ensure_table();
        $source_hash=self::event_source_hash($event_id);$now=current_time('mysql',true);$occurrences=apply_filters('evqra_occurrence_generate',null,$event_id,$range_start,$range_end,5000);if(is_wp_error($occurrences))return 0;if($occurrences===null){$start=EVQRA_Core::event_datetime($event_id,'start');$end=EVQRA_Core::event_datetime($event_id,'end');$duration=EVQRA_Core::event_duration_seconds($event_id);$occurrences=$start?[[ 'event_id'=>$event_id,'occurrence_key'=>$start->format('Y-m-d\\TH:i:sP'),'start'=>$start,'end'=>$end?: (clone $start)->modify('+'.$duration.' seconds') ]]:[];}if(!$occurrences)return 0;
        $count=0;foreach($occurrences as $occurrence){if(empty($occurrence['occurrence_key'])||empty($occurrence['start'])||empty($occurrence['end']))continue;$key=sanitize_key(substr(hash('sha256',$occurrence['occurrence_key']),0,40));if(!$key)continue;$start=DateTimeImmutable::createFromInterface($occurrence['start'])->setTimezone(new DateTimeZone('UTC'));$end=DateTimeImmutable::createFromInterface($occurrence['end'])->setTimezone(new DateTimeZone('UTC'));$existing=$wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE event_id=%d AND occurrence_key=%s LIMIT 1',self::table(),$event_id,$key));$data=['event_id'=>$event_id,'occurrence_key'=>$key,'start_utc'=>$start->format('Y-m-d H:i:s'),'end_utc'=>$end->format('Y-m-d H:i:s'),'status'=>($existing&&in_array($existing->status,['cancelled','modified'],true))?$existing->status:'scheduled','source_hash'=>$source_hash,'created_at'=>$existing?$existing->created_at:$now,'updated_at'=>$now];$formats=['%d','%s','%s','%s','%s','%s','%s','%s'];if($existing){$result=$wpdb->update(self::table(),$data,['id'=>absint($existing->id)],$formats,['%d']);if($result!==false)$count++;}else{$result=$wpdb->insert(self::table(),$data,$formats);if($result===1)$count++;}}
        if($count)self::bump_event_cache_version($event_id);return $count;
    }

    public static function query($args=[]) {
        global $wpdb;
        $args=wp_parse_args($args,['start'=>null,'end'=>null,'event_ids'=>[],'limit'=>200,'offset'=>0,'include_cancelled'=>false]);
        $start=self::normalize_datetime($args['start'],false);
        $end=self::normalize_datetime($args['end'],false);
        if(!$start||!$end||$end<=$start||!self::range_allowed($start,$end))return [];
        $event_ids=array_values(array_filter(array_unique(array_map('absint',(array)$args['event_ids']))));
        $limit=max(1,min(self::MAX_QUERY_LIMIT,absint($args['limit'])));
        $offset=max(0,absint($args['offset']));
        if($event_ids){
            $event_ids=array_values(array_filter($event_ids,function($event_id){return get_post_type($event_id)==='evqra_event'&&get_post_status($event_id)==='publish';}));
            if(!$event_ids)return [];
        }
        foreach($event_ids as $event_id)self::maybe_invalidate_event($event_id);
        $cacheable=true;
        $cache_key=self::query_cache_key($start,$end,$event_ids,$limit,$offset,!empty($args['include_cancelled']));
        if($cacheable){
            $cached=wp_cache_get($cache_key,self::CACHE_GROUP);
            if(is_array($cached))return self::hydrate_rows($cached);
        }
        self::ensure_range($start,$end,$event_ids);
        $start_sql=$start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $end_sql=$end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $include_cancelled=!empty($args['include_cancelled']);
        $limit_args=[$end_sql,$start_sql,$end_sql,$start_sql,$limit,$offset];
        if($event_ids){
            $event_filter=implode(',',array_map('absint',$event_ids));
            if($include_cancelled){
                $rows=$wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM %i WHERE ((status = 'modified' AND override_start_utc IS NOT NULL AND override_end_utc IS NOT NULL AND override_start_utc < %s AND override_end_utc > %s) OR ((status <> 'modified' OR override_start_utc IS NULL OR override_end_utc IS NULL) AND start_utc < %s AND end_utc > %s)) AND event_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type = 'evqra_event' AND post_status = 'publish') AND FIND_IN_SET(event_id,%s) > 0 ORDER BY CASE WHEN status = 'modified' AND override_start_utc IS NOT NULL THEN override_start_utc ELSE start_utc END ASC, id ASC LIMIT %d OFFSET %d",
                    self::table(),$end_sql,$start_sql,$end_sql,$start_sql,$event_filter,$limit,$offset
                ));
            } else {
                $rows=$wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM %i WHERE ((status = 'modified' AND override_start_utc IS NOT NULL AND override_end_utc IS NOT NULL AND override_start_utc < %s AND override_end_utc > %s) OR ((status <> 'modified' OR override_start_utc IS NULL OR override_end_utc IS NULL) AND start_utc < %s AND end_utc > %s)) AND status <> 'cancelled' AND event_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type = 'evqra_event' AND post_status = 'publish') AND FIND_IN_SET(event_id,%s) > 0 ORDER BY CASE WHEN status = 'modified' AND override_start_utc IS NOT NULL THEN override_start_utc ELSE start_utc END ASC, id ASC LIMIT %d OFFSET %d",
                    self::table(),$end_sql,$start_sql,$end_sql,$start_sql,$event_filter,$limit,$offset
                ));
            }
        } elseif($include_cancelled){
            $rows=$wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE ((status = 'modified' AND override_start_utc IS NOT NULL AND override_end_utc IS NOT NULL AND override_start_utc < %s AND override_end_utc > %s) OR ((status <> 'modified' OR override_start_utc IS NULL OR override_end_utc IS NULL) AND start_utc < %s AND end_utc > %s)) AND event_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type = 'evqra_event' AND post_status = 'publish') ORDER BY CASE WHEN status = 'modified' AND override_start_utc IS NOT NULL THEN override_start_utc ELSE start_utc END ASC, id ASC LIMIT %d OFFSET %d",
                self::table(),$end_sql,$start_sql,$end_sql,$start_sql,$limit,$offset
            ));
        } else {
            $rows=$wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE ((status = 'modified' AND override_start_utc IS NOT NULL AND override_end_utc IS NOT NULL AND override_start_utc < %s AND override_end_utc > %s) OR ((status <> 'modified' OR override_start_utc IS NULL OR override_end_utc IS NULL) AND start_utc < %s AND end_utc > %s)) AND status <> 'cancelled' AND event_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type = 'evqra_event' AND post_status = 'publish') ORDER BY CASE WHEN status = 'modified' AND override_start_utc IS NOT NULL THEN override_start_utc ELSE start_utc END ASC, id ASC LIMIT %d OFFSET %d",
                self::table(),$end_sql,$start_sql,$end_sql,$start_sql,$limit,$offset
            ));
        }
        $raw_rows=[];
        foreach($rows as $row)$raw_rows[]=self::row_to_cache_array($row);
        wp_cache_set($cache_key,$raw_rows,self::CACHE_GROUP,self::CACHE_TTL);
        return self::hydrate_rows($raw_rows);
    }



    public static function get($occurrence_id) {
        global $wpdb;
        $occurrence_id = absint($occurrence_id);
        if (!$occurrence_id) return null;
        self::ensure_table();
        $cache_key = 'occurrence_' . $occurrence_id;
        $cached = wp_cache_get($cache_key, self::CACHE_GROUP);
        if (is_array($cached)) {
            $rows = self::hydrate_rows([$cached]);
            return $rows ? $rows[0] : null;
        }
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d LIMIT 1', self::table(), $occurrence_id));
        if (!$row) return null;
        $cached_row = self::row_to_cache_array($row);
        wp_cache_set($cache_key, $cached_row, self::CACHE_GROUP, self::CACHE_TTL);
        $rows = self::hydrate_rows([$cached_row]);
        return $rows ? $rows[0] : null;
    }
    public static function upcoming($limit=10){$start=new DateTime('now',EVQRA_Core::timezone());$end=(clone $start)->modify('+2 years');return self::query(['start'=>$start,'end'=>$end,'limit'=>max(1,min(100,absint($limit)))]);}
    public static function get_for_event($event_id,$range_start=null,$range_end=null){$start=$range_start?:new DateTime('now',EVQRA_Core::timezone());$end=$range_end?:(clone $start)->modify('+1 year');return self::query(['event_ids'=>[absint($event_id)],'start'=>$start,'end'=>$end,'limit'=>self::MAX_QUERY_LIMIT,'include_cancelled'=>true]);}
    public static function save_override($event_id,$occurrence_key,$data){global $wpdb;$event_id=absint($event_id);$occurrence_key=sanitize_text_field($occurrence_key);if(!$event_id||!$occurrence_key)return false;self::ensure_table();$allowed=['status','override_start_utc','override_end_utc','override_venue_id','override_capacity'];$update=[];foreach($allowed as $field){if(!array_key_exists($field,$data))continue;if($field==='status')$update[$field]=in_array($data[$field],['scheduled','cancelled','modified'],true)?$data[$field]:'scheduled';elseif(strpos($field,'venue')!==false)$update[$field]=absint($data[$field]);elseif(strpos($field,'capacity')!==false)$update[$field]=is_null($data[$field])?null:max(0,absint($data[$field]));else$update[$field]=self::normalize_datetime($data[$field],true);}if(!$update)return false;$update['updated_at']=current_time('mysql',true);$result=false!==$wpdb->update(self::table(),$update,['event_id'=>$event_id,'occurrence_key'=>$occurrence_key]);if($result)self::bump_event_cache_version($event_id);return $result;}
    public static function reset_override($event_id,$occurrence_key){global $wpdb;$event_id=absint($event_id);$occurrence_key=sanitize_text_field($occurrence_key);if(!$event_id||!$occurrence_key)return false;self::ensure_table();$result=false!==$wpdb->query($wpdb->prepare('UPDATE %i SET status=%s, override_start_utc=NULL, override_end_utc=NULL, override_venue_id=NULL, override_capacity=NULL, updated_at=%s WHERE event_id=%d AND occurrence_key=%s',self::table(),'scheduled',current_time('mysql',true),$event_id,$occurrence_key));if($result)self::bump_event_cache_version($event_id);return $result;}     private static function range_allowed(DateTimeInterface $start,DateTimeInterface $end){return $end->getTimestamp()-$start->getTimestamp()<=self::MAX_QUERY_RANGE_DAYS*DAY_IN_SECONDS;}
    private static function cache_version_key($event_id){return 'version_'.absint($event_id);}
    private static function bump_event_cache_version($event_id){$key=self::cache_version_key($event_id);$version=wp_cache_get($key,self::CACHE_GROUP);wp_cache_set($key,absint($version)+1,self::CACHE_GROUP,HOUR_IN_SECONDS);$global_key='all_version';$global_version=wp_cache_get($global_key,self::CACHE_GROUP);wp_cache_set($global_key,absint($global_version)+1,self::CACHE_GROUP,HOUR_IN_SECONDS);wp_cache_delete('occurrence_'.absint($event_id),self::CACHE_GROUP);}
    private static function query_cache_key(DateTimeInterface $start,DateTimeInterface $end,array $event_ids,$limit,$offset,$include_cancelled){sort($event_ids,SORT_NUMERIC);$versions=[];foreach($event_ids as $event_id){$version=wp_cache_get(self::cache_version_key($event_id),self::CACHE_GROUP);$versions[]=absint($version);}$global_version=absint(wp_cache_get('all_version',self::CACHE_GROUP));return 'query_'.md5(wp_json_encode([$start->format('c'),$end->format('c'),$event_ids,$versions,$global_version,$limit,$offset,(bool)$include_cancelled]));}
    private static function row_to_cache_array($row){return ['id'=>absint($row->id),'event_id'=>absint($row->event_id),'occurrence_key'=>(string)$row->occurrence_key,'start_utc'=>(string)$row->start_utc,'end_utc'=>(string)$row->end_utc,'status'=>(string)$row->status,'override_start_utc'=>$row->override_start_utc,'override_end_utc'=>$row->override_end_utc,'override_venue_id'=>$row->override_venue_id,'override_capacity'=>$row->override_capacity,'source_hash'=>(string)$row->source_hash,'created_at'=>(string)$row->created_at,'updated_at'=>(string)$row->updated_at];}
    private static function hydrate_rows(array $rows){$hydrated=[];foreach($rows as $row){$row=(object)$row;$effective_start_utc=($row->status==='modified'&&!empty($row->override_start_utc))?$row->override_start_utc:$row->start_utc;$effective_end_utc=($row->status==='modified'&&!empty($row->override_end_utc))?$row->override_end_utc:$row->end_utc;$row->start=new DateTimeImmutable($effective_start_utc,new DateTimeZone('UTC'));$row->end=new DateTimeImmutable($effective_end_utc,new DateTimeZone('UTC'));$row->start_local=$row->start->setTimezone(EVQRA_Core::event_timezone($row->event_id));$row->end_local=$row->end->setTimezone(EVQRA_Core::event_timezone($row->event_id));$row->effective_venue_id=!empty($row->override_venue_id)?absint($row->override_venue_id):0;$row->effective_capacity=isset($row->override_capacity)&&$row->override_capacity!==null?absint($row->override_capacity):null;$row->effective_organizer_id=class_exists('EVQRA_Occurrence_Overrides')?EVQRA_Occurrence_Overrides::get_effective_organizer_id($row->event_id,$row->occurrence_key):absint(get_post_meta($row->event_id,'_evqra_event_organizer_id',true));$row->override_note=class_exists('EVQRA_Occurrence_Overrides')?EVQRA_Occurrence_Overrides::get_note($row->event_id,$row->occurrence_key):'';$hydrated[]=$row;}return $hydrated;}
    private static function normalize_datetime($value,$allow_null=true){if($value instanceof DateTimeInterface)return DateTimeImmutable::createFromInterface($value);if($value===null||$value==='')return $allow_null?null:new DateTimeImmutable('now',EVQRA_Core::timezone());try{return new DateTimeImmutable((string)$value,EVQRA_Core::timezone());}catch(Exception $e){return $allow_null?null:false;}}
}
require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-occurrence-overrides.php';