<?php
declare(strict_types=1);

/** Notification only: no update package is downloaded, executed or installed. */
final class Updates {
    public const VERSION = '2.1.0-beta.3';
    private const ENDPOINT = 'https://api.github.com/repos/isihussain/Textolime/releases?per_page=30';
    private const RELEASES = 'https://github.com/isihussain/Textolime/releases/tag/';
    private const MAX_BYTES = 1048576;
    private const SUCCESS_TTL = 43200;
    private const FAILURE_TTL = 900;

    public static function validTag(string $tag): bool {
        return strlen($tag) <= 60 && preg_match('/^v?(?:0|[1-9][0-9]{0,8})\.(?:0|[1-9][0-9]{0,8})\.(?:0|[1-9][0-9]{0,8})(?:-(?:alpha|beta|rc)\.(?:0|[1-9][0-9]{0,8}))?$/D', $tag) === 1;
    }
    /** Do not trust remote URLs, release body, title or other arbitrary markup. */
    public static function select(string $json, string $installed = self::VERSION): ?string {
        $items=json_decode($json,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($items) || !array_is_list($items)) throw new RuntimeException('Invalid release metadata.');
        $candidate=null; $beta=str_contains($installed,'-');
        foreach ($items as $item) {
            if (!is_array($item) || ($item['draft']??true)!==false || !is_bool($item['prerelease']??null)) continue;
            $tag=$item['tag_name']??null;
            if (!is_string($tag) || !self::validTag($tag)) continue;
            $version=ltrim($tag,'v');
            $pre=str_contains($version,'-');
            if ($pre!==$item['prerelease'] || (!$beta && $pre)) continue;
            if ($candidate===null || version_compare($version,ltrim($candidate,'v'),'>')) $candidate=$tag;
        }
        return $candidate;
    }
    private static function fetch(): string {
        // Fixed, public HTTPS endpoint. No tokens, cookies, site URL, content, or installed version sent.
        $ctx=stream_context_create([
            'http'=>['method'=>'GET','header'=>"Accept: application/vnd.github+json\r\nUser-Agent: Textolime-Release-Check\r\nX-GitHub-Api-Version: 2022-11-28\r\n", 'timeout'=>4.0,'follow_location'=>0,'max_redirects'=>0,'ignore_errors'=>false],
            'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false]
        ]);
        $raw=@file_get_contents(self::ENDPOINT,false,$ctx,0,self::MAX_BYTES+1);
        if (!is_string($raw) || strlen($raw)>self::MAX_BYTES) throw new RuntimeException('Release check unavailable.');
        return $raw;
    }
    private static function cache(string $path): array {
        if (!is_file($path) || is_link($path) || filesize($path)>4096) return [];
        $data=json_decode((string)@file_get_contents($path),true);
        if (!is_array($data) || !is_int($data['attempted']??null) || !is_int($data['checked']??null) || !is_bool($data['ok']??null)) return [];
        $tag=$data['tag']??null;
        if ($tag!==null && (!is_string($tag) || !self::validTag($tag))) return [];
        return $data;
    }
    private static function response(array $cache): array {
        $tag=$cache['tag']??null;
        $found=is_string($tag) && version_compare(ltrim($tag,'v'),self::VERSION,'>');
        return ['installed'=>self::VERSION,'enabled'=>true,'available'=>$found,'latest'=>$tag,
            'url'=>$found?self::RELEASES.rawurlencode($tag):null,'checked'=>$cache['checked']??0,
            'state'=>($cache['ok']??false)?($found?'available':($tag===null?'no_release':'current')):'unavailable'];
    }
    /** The optional fetch callback and timestamp are exclusively for isolated tests. */
    public static function check(string $storage, bool $enabled=true, ?callable $fetch=null, ?int $now=null): array {
        if (!$enabled) return ['installed'=>self::VERSION,'enabled'=>false,'available'=>false,'latest'=>null,'url'=>null,'checked'=>0,'state'=>'disabled'];
        $now??=time();$path=$storage.'/release-check.json';
        $cache=self::cache($path);
        $fresh=static function(array $c)use($now):bool{
            return isset($c['attempted']) && $c['attempted']<=$now && $now-$c['attempted']<($c['ok']?self::SUCCESS_TTL:self::FAILURE_TTL);
        };
        if ($fresh($cache)) return self::response($cache);
        $lock=@fopen($storage.'/release-check.lock','c');
        if (!$lock) return self::response($cache);
        if (!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);return self::response($cache);}
        try {
            $cache=self::cache($path);
            if ($fresh($cache)) return self::response($cache);
            try {
                $tag=self::select(($fetch??self::fetch(...))());
                $cache=['attempted'=>$now,'checked'=>$now,'ok'=>true,'tag'=>$tag];
            } catch(Throwable) {
                $cache=['attempted'=>$now,'checked'=>$cache['checked']??0,'ok'=>false,'tag'=>$cache['tag']??null];
            }
            try { Store::atomic($path,json_encode($cache,JSON_THROW_ON_ERROR)); } catch(Throwable) {}
            return self::response($cache);
        } finally {flock($lock,LOCK_UN);fclose($lock);}
    }
}
