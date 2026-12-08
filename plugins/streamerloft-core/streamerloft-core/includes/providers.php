<?php
namespace StreamerLoft\Core\Providers;
if (!defined('ABSPATH')) { exit; }
const VERSION = '0.8.0';
function split_values(string $value): array { return array_values(array_unique(array_filter(preg_split('/[\s,]+/',trim($value))?:[]))); }
// Provider images are not hotlinked; an extension may supply a local proxy URL. Status bars never request thumbnails.
function image_url(mixed $url, string $kind='cover'): string { return (string) apply_filters('streamerloft_provider_image_url', '', $url, $kind); }
function provider_secret(string $key): string { $saved=(array)get_option('streamerloft_library_credentials',[]);return is_string($saved[$key]??null)&&function_exists('sodium_crypto_secretbox_open')?\StreamerLoft\Core\Connection\decrypt($saved[$key]):''; }
// Each message is a whole sentence with the provider as a placeholder. The
// old form glued a name onto a fragment starting with a space, which no
// language other than English can reorder.
function provider_error(string $provider,string $kind='unavailable'): \WP_Error {
    $name=ucfirst($provider);
    $message=match($kind){
        'credentials'=>sprintf(/* translators: %s is a platform name such as Twitch, YouTube or Kick. */__('%s connection needs administrator attention. Playback links remain available.', 'streamerloft-core'),$name),
        'quota'=>sprintf(/* translators: %s is a platform name such as Twitch, YouTube or Kick. */__('%s API quota or rate limit reached. Please retry later.', 'streamerloft-core'),$name),
        'not_found'=>sprintf(/* translators: %s is a platform name such as Twitch, YouTube or Kick. */__('%s source was not found.', 'streamerloft-core'),$name),
        'disabled'=>sprintf(/* translators: %s is a platform name such as Twitch, YouTube or Kick. */__('%s API is disabled. Ask the administrator to enable YouTube Data API v3.', 'streamerloft-core'),$name),
        'restricted'=>sprintf(/* translators: %s is a platform name such as Twitch, YouTube or Kick. */__('%s API key restrictions reject this server. Ask the administrator to check the key configuration.', 'streamerloft-core'),$name),
        'permissions'=>sprintf(/* translators: %s is a platform name such as Twitch, YouTube or Kick. */__('%s access is not permitted. Ask the administrator to check API permissions.', 'streamerloft-core'),$name),
        'budget'=>sprintf(/* translators: %s is a platform name such as Twitch, YouTube or Kick. */__('%s local daily request budget is exhausted. Other applications may also consume the Google project quota.', 'streamerloft-core'),$name),
        default=>sprintf(/* translators: %s is a platform name such as Twitch, YouTube or Kick. */__('%s is temporarily unavailable. No live state could be verified.', 'streamerloft-core'),$name),
    };
    return new \WP_Error('library_'.$kind,$message);
}
function youtube_error_kind(array $body): string {
    $reasons=[];
    foreach (['errors','details'] as $field) foreach ((array)($body['error'][$field]??[]) as $error) if(is_array($error)&&is_string($error['reason']??null))$reasons[]=$error['reason'];
    if(array_intersect($reasons,['quotaExceeded','dailyLimitExceeded','rateLimitExceeded','userRateLimitExceeded','RESOURCE_EXHAUSTED']))return 'quota';
    if(array_intersect($reasons,['accessNotConfigured','SERVICE_DISABLED']))return 'disabled';
    if(array_intersect($reasons,['keyInvalid','ipRefererBlocked','API_KEY_INVALID','API_KEY_SERVICE_BLOCKED','API_KEY_HTTP_REFERRER_BLOCKED','API_KEY_IP_ADDRESS_BLOCKED']))return 'restricted';
    return 'permissions';
}
function youtube_reserve(string $endpoint): true|\WP_Error {
    // This installation's reservations, not a reading of Google project usage.
    $limits=apply_filters('streamerloft_youtube_limits',array_replace(['search'=>80,'other'=>8000],(array)get_option('streamerloft_youtube_limits',[])));
    $bucket=$endpoint==='search'?'search':'other';
    if(!\StreamerLoft\Core\Connection\acquire('streamerloft_youtube_budget'))return provider_error('YouTube');
    try {
        $day=(new \DateTimeImmutable('now',new \DateTimeZone('America/Los_Angeles')))->format('Y-m-d');
        $usage=get_option('streamerloft_youtube_budget',[]);
        if(!is_array($usage)||($usage['day']??'')!==$day)$usage=['day'=>$day,'search'=>0,'other'=>0];
        if(($usage[$bucket]??0)>=max(0,(int)($limits[$bucket]??0)))return provider_error('YouTube','budget');
        $usage[$bucket]++;update_option('streamerloft_youtube_budget',$usage,false);return true;
    } finally {delete_option('streamerloft_youtube_budget_lock');}
}
function metric(mixed $value): ?int { return (is_int($value)&&$value>=0)||(is_string($value)&&ctype_digit($value))?min(PHP_INT_MAX,(int)$value):null; }
function cache_value(string $name,int $ttl,callable $fetch): array|\WP_Error {
    $key='streamerloft_lib_'.substr(hash('sha256',VERSION.$name.\StreamerLoft\Core\Connection\fingerprint().wp_json_encode(get_option('streamerloft_library_credentials',[]))),0,40);
    $value=get_transient($key);if($value!==false)return $value;
    if(!\StreamerLoft\Core\Connection\acquire($key))return provider_error('Provider');
    try{$value=$fetch();if(!is_wp_error($value)){foreach((is_array($value['items']??null)?$value['items']:[]) as $item){if(!is_array($item))continue;if(($item['state']??'')==='live'||(str_starts_with($name,'youtube-videos:')&&in_array($item['snippet']['liveBroadcastContent']??'',['live','upcoming'],true))||(($item['provider']??'')==='youtube'&&($item['state']??'')==='scheduled'))$ttl=min($ttl,60);}}set_transient($key,$value,is_wp_error($value)?60:$ttl);return $value;}finally{delete_option($key.'_lock');}
}
function kick_token(bool $refresh=false): string|\WP_Error {
    $id=provider_secret('kick_id');$secret=provider_secret('kick_secret');
    if(!$id||!$secret)return provider_error('Kick','credentials');
    $key='streamerloft_kick_token_'.substr(hash('sha256',$id.$secret),0,24);
    if(!$refresh&&($saved=get_transient($key)))return \StreamerLoft\Core\Connection\decrypt($saved)?:provider_error('Kick','credentials');
    $response=wp_remote_post('https://id.kick.com/oauth/token',['timeout'=>5,'redirection'=>0,'limit_response_size'=>16384,'body'=>['client_id'=>$id,'client_secret'=>$secret,'grant_type'=>'client_credentials']]);
    if(is_wp_error($response)||wp_remote_retrieve_response_code($response)!==200)return provider_error('Kick','credentials');
    $data=json_decode(wp_remote_retrieve_body($response),true);if(!is_array($data)||!is_string($data['access_token']??null)||(int)($data['expires_in']??0)<=60)return provider_error('Kick','credentials');
    set_transient($key,\StreamerLoft\Core\Connection\encrypt($data['access_token']),min(DAY_IN_SECONDS,(int)$data['expires_in']-60));return $data['access_token'];
}
function api(string $provider,string $endpoint,array $params=[],bool $retried=false): array|\WP_Error {
    $allow=['twitch'=>['users','streams','channels','teams','videos','clips','schedule','games','search/categories'],'youtube'=>['videos','channels','playlistItems','search'],'kick'=>['channels']];
    if(!isset($allow[$provider])||!in_array($endpoint,$allow[$provider],true))return provider_error('Provider');
    $backoff='streamerloft_lib_backoff_'.$provider;$quotaBackoff=$provider==='youtube'?$backoff.($endpoint==='search'?'_search':'_other'):$backoff;$blocked=get_transient($backoff)?:get_transient($quotaBackoff);if($blocked)return provider_error($provider,is_string($blocked)?$blocked:'quota');
    if($provider==='twitch'){$token=\StreamerLoft\Core\Connection\token($retried);if(is_wp_error($token))return provider_error('Twitch','credentials');$headers=['Client-ID'=>\StreamerLoft\Core\Connection\credentials()['client_id'],'Authorization'=>'Bearer '.$token];$base='https://api.twitch.tv/helix/';}
    elseif($provider==='youtube'){$key=provider_secret('youtube_key');if(!$key)return provider_error('YouTube','credentials');$headers=['X-Goog-Api-Key'=>$key];$base='https://www.googleapis.com/youtube/v3/';}
    else{$token=kick_token($retried);if(is_wp_error($token))return $token;$headers=['Authorization'=>'Bearer '.$token];$base='https://api.kick.com/public/v1/';}
    if($provider==='youtube'){$reserved=youtube_reserve($endpoint);if(is_wp_error($reserved))return $reserved;}
    $query=[];foreach($params as $name=>$values){foreach((array)$values as $value){if($value!=='')$query[]=rawurlencode($name).'='.rawurlencode((string)$value);}}
    $response=wp_remote_get($base.$endpoint.'?'.implode('&',$query),['timeout'=>5,'redirection'=>0,'limit_response_size'=>2097152,'headers'=>$headers]);
    if(is_wp_error($response))return provider_error($provider);
    $code=wp_remote_retrieve_response_code($response);
    if($code===401&&!$retried&&$provider!=='youtube')return api($provider,$endpoint,$params,true);
    if($code===404&&$provider==='twitch'&&$endpoint==='schedule')return ['data'=>['segments'=>[],'vacation'=>null],'pagination'=>[]];
    if($code===404)return provider_error($provider,'not_found');
    if($provider==='youtube'&&in_array($code,[400,401,403],true)){$body=json_decode(wp_remote_retrieve_body($response),true);$kind=youtube_error_kind(is_array($body)?$body:[]);if($code===400&&$kind==='permissions')return provider_error($provider);set_transient($kind==='quota'?$quotaBackoff:$backoff,$kind,$kind==='quota'?3600:DAY_IN_SECONDS);return provider_error($provider,$kind);}
    if($code===429){$retry=wp_remote_retrieve_header($response,'retry-after');set_transient($quotaBackoff,'quota',max(60,min(3600,is_numeric($retry)?(int)$retry:300)));return provider_error($provider,'quota');}
    if($code===401||$code===403)return provider_error($provider,'credentials');
    if($code!==200||strlen(wp_remote_retrieve_body($response))>=2097152)return provider_error($provider);
    $body=json_decode(wp_remote_retrieve_body($response),true);return is_array($body)?$body:provider_error($provider);
}
function list_data(array $data,string $key='data'): array|\WP_Error { return isset($data[$key])&&is_array($data[$key])&&array_is_list($data[$key])?$data[$key]:provider_error('Provider'); }
function text_value(mixed $value,int $max=300): string { return is_string($value)?mb_substr(sanitize_text_field($value),0,$max):''; }
function media(string $provider,string $id,string $kind='channel'): array { return ['provider'=>$provider,'id'=>$id,'kind'=>$kind,'name'=>$id,'title'=>'','category'=>'','game'=>'','language'=>'','state'=>'unknown','viewers'=>null,'views'=>null,'checked_at'=>null,'fresh_for'=>120,'duration'=>'','date'=>'','end'=>'','image'=>'','url'=>match($provider){'twitch'=>$kind==='clip'?'https://clips.twitch.tv/'.$id:($kind==='video'?'https://www.twitch.tv/videos/'.$id:'https://www.twitch.tv/'.$id),'youtube'=>$kind==='channel'?'https://www.youtube.com/channel/'.$id:($kind==='playlist'?'https://www.youtube.com/playlist?list='.$id:'https://www.youtube.com/watch?v='.$id),default=>'https://kick.com/'.$id}]; }
function twitch_channels(array $names): array|\WP_Error {
    if(!$names)return [];
    $users=api('twitch','users',['login'=>$names]);if(is_wp_error($users))return $users;$users=list_data($users);if(is_wp_error($users))return $users;
    $ids=[];$items=[];
    foreach($users as $user){if(!is_array($user))continue;$login=strtolower(text_value($user['login']??''));$id=$user['id']??'';if(!in_array($login,$names,true)||!is_string($id)||!ctype_digit($id))continue;$ids[]=$id;$items[$id]=array_replace(media('twitch',$login),['name'=>text_value($user['display_name']??$login),'image'=>(image_url($user['offline_image_url']??'') ?: image_url($user['profile_image_url']??'', 'avatar'))]);}
    if(!$ids)return [];
    $streams=api('twitch','streams',['user_id'=>$ids,'first'=>100]);if(is_wp_error($streams))return $streams;$streams=list_data($streams);if(is_wp_error($streams))return $streams;
    foreach($streams as $stream){if(!is_array($stream)||!is_string($stream['user_id']??null)||!is_string($stream['type']??null))return provider_error('Twitch');}
    foreach($items as &$item)$item['state']='offline';unset($item);
    $channels=api('twitch','channels',['broadcaster_id'=>$ids]);
    if(!is_wp_error($channels)){foreach((array)($channels['data']??[]) as $channel){$id=$channel['broadcaster_id']??'';if(isset($items[$id]))$items[$id]=array_replace($items[$id],['title'=>text_value($channel['title']??''),'category'=>text_value($channel['game_name']??''),'game'=>text_value($channel['game_id']??''),'language'=>text_value($channel['broadcaster_language']??'')]);}}
    foreach($streams as $stream){if(!is_array($stream))continue;$id=$stream['user_id']??'';if(isset($items[$id])&&($stream['type']??'')==='live')$items[$id]=array_replace($items[$id],stream_fields($stream));}
    $order=array_flip($names);uasort($items,fn($a,$b)=>($order[$a['id']]??PHP_INT_MAX)<=>($order[$b['id']]??PHP_INT_MAX));return array_values($items);
}
function stream_fields(array $stream): array {return ['state'=>'live','title'=>text_value($stream['title']??''),'category'=>text_value($stream['game_name']??''),'game'=>text_value($stream['game_id']??''),'language'=>text_value($stream['language']??''),'viewers'=>isset($stream['viewer_count'])&&is_numeric($stream['viewer_count'])?max(0,(int)$stream['viewer_count']):null,'date'=>text_value($stream['started_at']??''),'image'=>image_url(str_replace(['{width}','{height}'],['640','360'],text_value($stream['thumbnail_url']??'',1000)))];}
function youtube_duration(mixed $value): string {if(!is_string($value)||!preg_match('/^PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/D',$value,$m))return ''; $seconds=(int)($m[1]??0)*3600+(int)($m[2]??0)*60+(int)($m[3]??0);return $seconds>=3600?sprintf('%d:%02d:%02d',intdiv($seconds,3600),intdiv($seconds%3600,60),$seconds%60):sprintf('%d:%02d',intdiv($seconds,60),$seconds%60);}
function youtube_video_rows(array $rows,array $allowed=[]): array {
    $items=[];foreach($rows as $row){if(!is_array($row))continue;$id=$row['id']??'';if(!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{11}$/D',$id)||($allowed&&!in_array($id,$allowed,true)))continue;$snippet=$row['snippet']??[];$status=$row['status']??[];if(($status['privacyStatus']??'public')==='private'||($status['embeddable']??true)===false)continue;$broadcast=$snippet['liveBroadcastContent']??'none';$items[]=array_replace(media('youtube',$id,'video'),['fresh_for'=>$broadcast==='live'?120:960,'owner'=>text_value($snippet['channelId']??''),'title'=>text_value($snippet['title']??''),'name'=>text_value($snippet['channelTitle']??''),'date'=>text_value($snippet['publishedAt']??''),'state'=>$broadcast==='live'?'live':($broadcast==='upcoming'?'scheduled':'recorded'),'duration'=>youtube_duration($row['contentDetails']['duration']??''),'views'=>metric($row['statistics']['viewCount']??null),'viewers'=>$broadcast==='live'?metric($row['liveStreamingDetails']['concurrentViewers']??null):null,'image'=>image_url($snippet['thumbnails']['high']['url']??'')]);}return $items;
}
function youtube_results(array $config,string $after): array|\WP_Error {
    $source=$config['source'];$size=min(48,$config['page_size']);$next='';
    if($source==='youtube_videos'){$all=split_values($config['ids']);$offset=max(0,(int)$after);$ids=array_slice($all,$offset,$size);$next=count($all)>$offset+$size?(string)($offset+$size):'';}
    elseif($source==='youtube_live'){
        // Separate discovery cache is shared by collections; known IDs use videos.list.
        $body=cache_value('youtube-live:'.$config['youtube_channel'],HOUR_IN_SECONDS,function()use($config){$data=api('youtube','search',['part'=>'snippet','channelId'=>$config['youtube_channel'],'type'=>'video','eventType'=>'live','maxResults'=>1]);if(!is_wp_error($data))$data['_checked_at']=gmdate(DATE_ATOM);return $data;});if(is_wp_error($body))return $body;$liveChecked=$body['_checked_at']??null;$rows=list_data($body,'items');if(is_wp_error($rows))return $rows;$ids=[];foreach($rows as $row){if(($row['snippet']['channelId']??'')===$config['youtube_channel']&&is_string($row['id']['videoId']??null))$ids[]=$row['id']['videoId'];}if(!$ids)return ['items'=>[array_replace(media('youtube',$config['youtube_channel'],'channel'),['state'=>'offline','fresh_for'=>3660,'title'=>__('No live broadcast found at the last check', 'streamerloft-core')])],'next'=>'','message'=>__('New broadcasts are discovered hourly. Known video status is checked each minute.', 'streamerloft-core'),'checked_at'=>$liveChecked];
    }else{
        $playlist=$config['playlist'];
        if($source==='youtube_channel'){$channel=cache_value('youtube-uploads:'.$config['youtube_channel'],DAY_IN_SECONDS,fn()=>api('youtube','channels',['part'=>'contentDetails','id'=>$config['youtube_channel']]));if(is_wp_error($channel))return $channel;$playlist=$channel['items'][0]['contentDetails']['relatedPlaylists']['uploads']??'';if(!is_string($playlist)||!preg_match('/^[A-Za-z0-9_-]{10,100}$/D',$playlist))return provider_error('YouTube','not_found');}
        $body=cache_value('youtube-playlist:'.$playlist.':'.$size.':'.$after,900,fn()=>api('youtube','playlistItems',['part'=>'snippet,contentDetails','playlistId'=>$playlist,'maxResults'=>$size,'pageToken'=>$after]));if(is_wp_error($body))return $body;$rows=list_data($body,'items');if(is_wp_error($rows))return $rows;$ids=[];foreach($rows as $row){$id=$row['contentDetails']['videoId']??'';if(is_string($id)&&preg_match('/^[A-Za-z0-9_-]{11}$/D',$id))$ids[]=$id;}$next=is_string($body['nextPageToken']??null)?$body['nextPageToken']:'';
    }
    if(!$ids)return ['items'=>[],'next'=>$next];
    $body=cache_value('youtube-videos:'.($source==='youtube_live'?'live:':'metadata:').implode(',',$ids),$source==='youtube_live'?60:900,function()use($ids){$data=api('youtube','videos',['part'=>'snippet,contentDetails,status,statistics,liveStreamingDetails','id'=>implode(',',$ids)]);if(!is_wp_error($data))$data['_checked_at']=gmdate(DATE_ATOM);return $data;});if(is_wp_error($body))return $body;$rows=list_data($body,'items');if(is_wp_error($rows))return $rows;
    $items=youtube_video_rows($rows,$ids);if($source==='youtube_live'){foreach($items as &$item){if($item['state']==='recorded')$item=array_replace(media('youtube',$config['youtube_channel'],'channel'),['state'=>'offline','title'=>__('Last known broadcast has ended', 'streamerloft-core')]);$item['source_id']=$config['youtube_channel'];}unset($item);if(!$items)return ['items'=>[media('youtube',$config['youtube_channel'],'channel')],'next'=>'','message'=>__('The last broadcast is unavailable. Live discovery will run again after its cache expires.', 'streamerloft-core'),'checked_at'=>null];}$order=array_flip($ids);usort($items,fn($a,$b)=>($order[$a['id']]??PHP_INT_MAX)<=>($order[$b['id']]??PHP_INT_MAX));return ['items'=>$items,'next'=>$next,'message'=>$source==='youtube_live'?__('New broadcasts are discovered hourly. Known video status is checked each minute.', 'streamerloft-core'):'','checked_at'=>$body['_checked_at']??null];
}
function kick_channels(array $names): array|\WP_Error {
    if(!$names)return [];$body=api('kick','channels',['slug'=>$names]);if(is_wp_error($body))return $body;$rows=list_data($body);if(is_wp_error($rows))return $rows;$items=[];
    foreach($rows as $row){if(!is_array($row))continue;$name=strtolower(text_value($row['slug']??''));if(!in_array($name,$names,true))continue;$stream=$row['stream']??null;$state=is_array($stream)&&is_bool($stream['is_live']??null)?($stream['is_live']?'live':'offline'):'unknown';$items[]=array_replace(media('kick',$name),['title'=>text_value($row['stream_title']??''),'category'=>text_value($row['category']['name']??''),'language'=>text_value($stream['language']??''),'state'=>$state,'viewers'=>$state==='live'&&is_numeric($stream['viewer_count']??null)?max(0,(int)$stream['viewer_count']):null,'image'=>image_url($stream['thumbnail']??'')]);}return $items;
}
