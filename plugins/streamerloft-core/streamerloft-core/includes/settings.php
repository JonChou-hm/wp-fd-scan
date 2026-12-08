<?php
namespace StreamerLoft\Core;
if (!defined('ABSPATH')) { exit; }

function defaults(): array {
    return ['mode' => 'unconfigured', 'name' => '', 'tagline' => '', 'bio' => '', 'accent' => '#8950ff', 'avatar' => 0, 'hero' => 0, 'provider' => 'twitch', 'platforms'=>[], 'collections' => ['home'=>'','clips'=>'','status'=>'','schedule'=>''], 'schedule_source'=>'manual', 'schedule_fallback'=>false, 'channel' => '', 'community' => '', 'instagram' => '', 'youtube' => '', 'timezone' => 'Europe/Berlin', 'schedule' => [], 'featured' => [], 'demo_status' => 'live'];
}
function demo_defaults(): array {
    return array_replace(defaults(), ['mode' => 'demo', 'name' => 'Rynex', 'tagline' => __('Variety games, good vibes and a cozy community.', 'streamerloft-core'), 'bio' => __("Variety gamer, night owl, and your next favorite background noise. Welcome to my little corner of the internet.\n\nCome for the games. Stay for the people.", 'streamerloft-core'), 'schedule' => [['day' => 2, 'time' => '19:00', 'title' => __('Cozy games & catch-ups', 'streamerloft-core')], ['day' => 4, 'time' => '19:00', 'title' => __('A new adventure', 'streamerloft-core')], ['day' => 6, 'time' => '18:00', 'title' => __('Community game night', 'streamerloft-core')]]]);
}
function settings(): array {
    $option = function_exists(__NAMESPACE__ . '\previewing') && previewing() ? 'streamerloft_setup_draft' : 'streamerloft_settings';
    return array_replace(defaults(), (array) get_option($option, []));
}
function channel_login(string $value): string {
    $value = trim($value);
    if (preg_match('~^https://(?:www\.)?twitch\.tv/([a-zA-Z0-9_]{1,25})/?$~D', $value, $match)) { $value = $match[1]; }
    return preg_match('/^[a-zA-Z0-9_]{1,25}$/D', $value) ? strtolower($value) : '';
}
function provider_channel(string $provider,string $value): string {
    $value=trim($value);
    if($provider==='twitch')return channel_login($value);
    if($provider==='youtube'){
        if(preg_match('~^https://(?:www\.)?youtube\.com/channel/(UC[A-Za-z0-9_-]{22})/?$~D',$value,$m))$value=$m[1];
        return preg_match('/^UC[A-Za-z0-9_-]{22}$/D',$value)?$value:'';
    }
    if($provider==='kick'){
        if(preg_match('~^https://(?:www\.)?kick\.com/([A-Za-z0-9_-]{1,25})/?$~D',$value,$m))$value=$m[1];
        return preg_match('/^[A-Za-z0-9_-]{1,25}$/D',$value)?strtolower($value):'';
    }
    return '';
}
function provider_name(string $provider): string {return match($provider){'youtube'=>'YouTube','kick'=>'Kick',default=>'Twitch'};}
function channel_url(array $config): string {
    if(!$config['channel'])return '';
    return match($config['provider']??'twitch'){'youtube'=>'https://www.youtube.com/channel/','kick'=>'https://kick.com/',default=>'https://www.twitch.tv/'}.$config['channel'];
}
/** Markup of the collection assigned to a page area by an extension, or '' for the standard section. */
function assigned_collection(string $area,array $config): string {
    $slug=$config['collections'][$area]??'';
    return $slug?(string)apply_filters('streamerloft_collection_html','',$slug,previewing()):'';
}
/** Schedule rows from a selected provider source, or null to use the manual weekly plan. */
function selected_schedule(array $config): ?array {
    if(($config['schedule_source']??'manual')==='manual')return null;
    // Without a source that answers, honour the creator's fallback choice.
    $items=apply_filters('streamerloft_selected_schedule',!empty($config['schedule_fallback'])?null:[],$config);
    return is_array($items)?$items:null;
}
function https_url($value): string {
    if (!is_string($value) || !filter_var($value, FILTER_VALIDATE_URL) || wp_parse_url($value, PHP_URL_SCHEME) !== 'https') { return ''; }
    return esc_url_raw($value, ['https']);
}
function clean_settings(array $input): array|\WP_Error {
    $result = defaults();
    if (!in_array($input['mode'] ?? '', ['demo', 'real'], true)) { return new \WP_Error('mode', __('Choose sample content or your own channel.', 'streamerloft-core')); }
    $result['mode'] = $input['mode'];
    foreach (['name' => 70, 'tagline' => 200, 'bio' => 3000] as $key => $max) {
        $result[$key] = mb_substr(sanitize_textarea_field(is_scalar($input[$key] ?? '') ? (string) ($input[$key] ?? '') : ''), 0, $max);
    }
    if (!$result['name']) { return new \WP_Error('name', __('Enter a creator name.', 'streamerloft-core')); }
    $result['accent'] = sanitize_hex_color(is_string($input['accent'] ?? '') ? ($input['accent'] ?? '') : '') ?: '#8950ff';
    foreach (['avatar', 'hero'] as $key) {
        $id = is_scalar($input[$key] ?? 0) ? absint($input[$key] ?? 0) : 0;
        if ($id && !wp_attachment_is_image($id)) { return new \WP_Error('image', __('Choose an image from your media library.', 'streamerloft-core')); }
        $result[$key] = $id;
    }
    $raw_channel = is_string($input['channel'] ?? '') ? trim($input['channel'] ?? '') : '';
    $result['provider']=$input['provider']??'twitch';
    if(!in_array($result['provider'],['twitch','youtube','kick'],true))return new \WP_Error('provider',__('Choose Twitch, YouTube or Kick.', 'streamerloft-core'));
    $result['channel'] = provider_channel($result['provider'],$raw_channel);
    if ($raw_channel && !$result['channel']) { return new \WP_Error('channel', __('Use a valid channel name or official channel URL. YouTube requires its UC channel ID.', 'streamerloft-core')); }
    if ($result['mode'] === 'real' && !$result['channel']) { return new \WP_Error('channel', __('Enter your main platform channel.', 'streamerloft-core')); }
    foreach (['community', 'instagram', 'youtube'] as $key) {
        $raw = $input[$key] ?? '';
        if ($raw && !https_url($raw)) { return new \WP_Error('url', __('Social and community links must be valid HTTPS URLs.', 'streamerloft-core')); }
        $result[$key] = https_url($raw);
    }
    $zone = $input['timezone'] ?? 'Europe/Berlin';
    if (!is_string($zone) || !in_array($zone, timezone_identifiers_list(), true)) { return new \WP_Error('timezone', __('Choose a valid timezone.', 'streamerloft-core')); }
    $result['timezone'] = $zone;
    $rows = is_array($input['schedule'] ?? null) ? $input['schedule'] : [];
    if (count($rows) > 14) { return new \WP_Error('schedule', __('Use no more than fourteen weekly slots.', 'streamerloft-core')); }
    foreach ($rows as $row) {
        if (!is_array($row)) { return new \WP_Error('schedule', __('Invalid schedule.', 'streamerloft-core')); }
        $title = sanitize_text_field(is_scalar($row['title'] ?? '') ? (string) ($row['title'] ?? '') : '');
        if (!$title) { continue; }
        $day = filter_var($row['day'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 7]]);
        $time = $row['time'] ?? '';
        if (!$day || !is_string($time) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $time)) { return new \WP_Error('schedule', __('Each stream needs a weekday and a valid time.', 'streamerloft-core')); }
        $result['schedule'][] = ['day' => $day, 'time' => $time, 'title' => mb_substr($title, 0, 120)];
    }
    $result['demo_status'] = ($input['demo_status'] ?? '') === 'offline' ? 'offline' : 'live';
    $featured = is_array($input['featured'] ?? null) ? $input['featured'] : explode(',', (string) ($input['featured'] ?? ''));
    $result['featured'] = array_slice(array_values(array_unique(array_filter(array_map(function ($id) { return is_string($id) && preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', trim($id)) ? trim($id) : ''; }, $featured)))), 0, 12);
    $platforms=$input['platforms']??[];if(!is_array($platforms))return new \WP_Error('provider','Choose valid additional channels.');
    foreach(['twitch','youtube','kick'] as $provider){$value=$platforms[$provider]??'';if(!is_string($value))return new \WP_Error('provider','Invalid additional channel.');if($value){$channel=provider_channel($provider,$value);if(!$channel)return new \WP_Error('provider','Invalid additional '.$provider.' channel.');$result['platforms'][$provider]=$channel;}}
    $result['platforms'][$result['provider']]=$result['channel'];
    $collections=$input['collections']??[];
    if(!is_array($collections))return new \WP_Error('collections','Choose valid collections.');
    foreach($result['collections'] as $area=>$unused){$slug=$collections[$area]??'';if(!is_string($slug)||($slug&&!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug)))return new \WP_Error('collections','Choose valid collections.');$result['collections'][$area]=$slug;}
    $result['schedule_source']=$input['schedule_source']??'manual';
    if(!in_array($result['schedule_source'],['manual','collection'],true))return new \WP_Error('schedule','Choose a schedule source.');
    $result['schedule_fallback']=!empty($input['schedule_fallback']);
    return $result;
}
function next_stream(?array $config = null, ?\DateTimeImmutable $now = null): ?array {
    $config ??= settings();
    $selected=selected_schedule($config);
    if($selected!==null){$after=($now??new \DateTimeImmutable())->getTimestamp();$next=null;foreach($selected as $item){$at=strtotime($item['date']);if($at>$after&&(!$next||$at<$next['date']->getTimestamp()))$next=['date'=>(new \DateTimeImmutable('@'.$at))->setTimezone(new \DateTimeZone($config['timezone'])),'title'=>$item['title']];}return $next;}
    $zone = new \DateTimeZone($config['timezone']);
    $now = ($now ?? new \DateTimeImmutable('now', $zone))->setTimezone($zone);
    $next = null;
    foreach ($config['schedule'] as $slot) {
        $diff = ((int) $slot['day'] - (int) $now->format('N') + 7) % 7;
        [$hour, $minute] = array_map('intval', explode(':', $slot['time']));
        $when = $now->modify('+' . $diff . ' days')->setTime($hour, $minute);
        if ($when <= $now) { $when = $now->modify('+' . ($diff + 7) . ' days')->setTime($hour, $minute); }
        if (!$next || $when < $next['date']) { $next = ['date' => $when, 'title' => $slot['title']]; }
    }
    return $next;
}
function public_status(): array {
    $config = settings();
    $snapshot = ['state' => 'unknown', 'checked_at' => null, 'title' => '', 'category' => ''];
    if ($config['mode'] === 'demo') { $snapshot = ['state' => $config['demo_status'], 'checked_at' => null, 'title' => __('Cozy games & good company', 'streamerloft-core'), 'category' => 'Just Chatting']; }
    elseif ($config['mode'] === 'real') { $snapshot = apply_filters('streamerloft_status', $snapshot, $config); }
    $next = next_stream($config);
    return ['state' => $snapshot['state'], 'checked_at' => $snapshot['checked_at'], 'title' => $snapshot['title'], 'category' => $snapshot['category'], 'demo' => $config['mode'] === 'demo', 'preview_url' => $snapshot['preview_url'] ?? '', 'channel_url' => channel_url($config), 'next_stream' => $next ? ['title' => $next['title'], 'at' => $next['date']->format(DATE_ATOM), 'label' => wp_date(
            /* translators: weekday and time of the next stream. See https://www.php.net/manual/datetime.format.php */
            __('l · g:i A', 'streamerloft-core'),
            $next['date']->getTimestamp(),
            new \DateTimeZone($config['timezone'])
        ), 'timezone' => $config['timezone']] : null];
}
function demo_clips(): array {
    return [
        ['id' => 'demo-chat', 'title' => __('That clutch though', 'streamerloft-core'), 'category' => 'Just Chatting', 'duration' => 45, 'thumbnail' => STREAMERLOFT_CORE_URL . 'assets/rynex-stream.png', 'url' => '', 'demo' => true],
        ['id' => 'demo-adventure', 'title' => __('One more adventure', 'streamerloft-core'), 'category' => 'Gaming', 'duration' => 72, 'thumbnail' => STREAMERLOFT_CORE_URL . 'assets/fantasy-highlight.png', 'url' => '', 'demo' => true],
        ['id' => 'demo-view', 'title' => __('The view was worth it', 'streamerloft-core'), 'category' => 'Gaming', 'duration' => 58, 'thumbnail' => STREAMERLOFT_CORE_URL . 'assets/fantasy-highlight.png', 'url' => '', 'demo' => true],
        ['id' => 'demo-community', 'title' => __('Chat made my day', 'streamerloft-core'), 'category' => 'Just Chatting', 'duration' => 63, 'thumbnail' => STREAMERLOFT_CORE_URL . 'assets/rynex-stream.png', 'url' => '', 'demo' => true],
    ];
}
function clips(): array {
    $config = settings();
    $clips = $config['mode'] === 'demo' ? demo_clips() : apply_filters('streamerloft_clips', [], $config);
    $order = array_flip($config['featured']);
    usort($clips, fn($a, $b) => ($order[$a['id']] ?? PHP_INT_MAX) <=> ($order[$b['id']] ?? PHP_INT_MAX));
    return $clips;
}
function creator_image(string $kind = 'hero'): string {
    $config = settings();
    if (!in_array($kind, ['avatar', 'hero'], true)) { return ''; }
    if ($config[$kind]) {
        $local = wp_get_attachment_image_url($config[$kind], 'large');
        if ($local) { return $local; }
    }
    if ($config['mode'] === 'demo') { return STREAMERLOFT_CORE_URL . 'assets/rynex-stream.png'; }
    return esc_url_raw(apply_filters('streamerloft_creator_image', '', $kind, $config));
}
