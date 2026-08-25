<?php
namespace TypechoPlugin\Welpopup\libs;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * IP 归属地查询类
 *
 * 查询优先级：文件缓存 → ip2region 本地库 → 免费 API（ip-api.com）→ 未知地区。
 * 查询结果默认缓存 30 天，避免对 API 的重复请求。
 */
class GeoIp
{
    /** 缓存有效期（秒）。IP 归属地极少变动，30 天缓存一次即可 */
    private const CACHE_TTL = 2592000;

    /** 免费查询 API（ip-api.com，lang=zh-CN 返回中文。免费版仅支持 HTTP） */
    private const API_URL = 'http://ip-api.com/json/%s?lang=zh-CN&fields=status,country,regionName,city';

    /** 缓存目录 */
    private static ?string $cacheDir = null;

    /**
     * 获取 IP 归属地
     *
     * @param string $ip IPv4 地址
     * @return array{country: string, province: string, city: string} 查询失败返回空字符串
     */
    public static function getLocation(string $ip): array
    {
        $empty = ['country' => '', 'province' => '', 'city' => ''];

        /* 非 IPv4 或内网/保留地址直接返回空 */
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || self::isReservedIp($ip)) {
            return $empty;
        }

        /* 1. 命中文件缓存 */
        $cacheFile = self::cacheFile($ip);
        $cached = self::readCache($cacheFile);
        if (null !== $cached) {
            return $cached;
        }

        /* 2. 优先使用本地 ip2region 数据库（离线，无网络请求） */
        $location = self::queryIp2region($ip);

        /* 3. 本地库不可用时回退免费 API */
        if ('' === $location['country']) {
            $location = self::queryApi($ip);
        }

        /* 查询成功则写入缓存 */
        if ('' !== $location['country']) {
            self::writeCache($cacheFile, $location);
        }

        return $location;
    }

    /**
     * 获取并确保缓存目录存在（供主插件停用/冲突检查时使用）
     */
    public static function getCacheDir(): string
    {
        if (null === self::$cacheDir || !is_dir(self::$cacheDir)) {
            $dir = __TYPECHO_ROOT_DIR__ . '/usr/cache/welpopup';
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                /* 目录创建失败则退回系统临时目录 */
                $dir = sys_get_temp_dir() . '/welpopup';
                @mkdir($dir, 0755, true);
            }
            self::$cacheDir = $dir;
        }

        return self::$cacheDir;
    }

    /**
     * 是否内网 / 保留地址
     */
    private static function isReservedIp(string $ip): bool
    {
        return false === filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }

    /**
     * 读取文件缓存，过期或损坏返回 null
     */
    private static function readCache(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }

        $data = @json_decode((string) @file_get_contents($file), true);
        if (!is_array($data) || !isset($data['time'])) {
            return null;
        }

        if (time() - (int) $data['time'] > self::CACHE_TTL) {
            return null;
        }

        return [
            'country'  => isset($data['country']) ? (string) $data['country'] : '',
            'province' => isset($data['province']) ? (string) $data['province'] : '',
            'city'     => isset($data['city']) ? (string) $data['city'] : '',
        ];
    }

    /**
     * 写入文件缓存
     */
    private static function writeCache(string $file, array $location): void
    {
        $data = array_merge($location, ['time' => time()]);
        @file_put_contents($file, (string) json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    /**
     * 查询本地 ip2region 数据库
     *
     * 需要用户自行放置官方文件（见 libs/ip2region/README.md）：
     *   - ip2region.xdb    （v2 数据库文件）
     *   - XdbSearcher.php  （官方 PHP 查询器）
     */
    private static function queryIp2region(string $ip): array
    {
        $libDir = __DIR__ . '/ip2region';
        $xdbFile = $libDir . '/ip2region.xdb';
        $searcherFile = $libDir . '/XdbSearcher.php';

        if (!is_file($xdbFile) || !is_file($searcherFile)) {
            return ['country' => '', 'province' => '', 'city' => ''];
        }

        require_once $searcherFile;

        if (!class_exists('XdbSearcher')) {
            return ['country' => '', 'province' => '', 'city' => ''];
        }

        try {
            $searcher = \XdbSearcher::newWithFileOnly($xdbFile);
            $region = $searcher->search($ip);
            if (empty($region)) {
                return ['country' => '', 'province' => '', 'city' => ''];
            }

            /* v2 数据格式：国家|区域|省份|城市|ISP */
            $parts = explode('|', $region);

            return [
                'country'  => self::normalizeRegion($parts[0] ?? ''),
                'province' => self::normalizeRegion($parts[2] ?? ''),
                'city'     => self::normalizeRegion($parts[3] ?? ''),
            ];
        } catch (\Throwable $e) {
            return ['country' => '', 'province' => '', 'city' => ''];
        }
    }

    /**
     * 查询免费 API（ip-api.com）
     */
    private static function queryApi(string $ip): array
    {
        $url = sprintf(self::API_URL, $ip);
        $content = self::httpGet($url);

        if (false === $content || '' === $content) {
            return ['country' => '', 'province' => '', 'city' => ''];
        }

        $data = @json_decode($content, true);
        if (!is_array($data) || !isset($data['status']) || 'success' !== $data['status']) {
            return ['country' => '', 'province' => '', 'city' => ''];
        }

        return [
            'country'  => isset($data['country']) ? (string) $data['country'] : '',
            'province' => isset($data['regionName']) ? (string) $data['regionName'] : '',
            'city'     => isset($data['city']) ? (string) $data['city'] : '',
        ];
    }

    /**
     * HTTP GET 请求，优先 cURL，回退 file_get_contents；均设置超时
     *
     * @return string|false 失败返回 false
     */
    private static function httpGet(string $url)
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT      => 'Welpopup/1.0.0 (+https://github.com/Hinataiko)',
            ]);
            $response = curl_exec($ch);
            $errno = curl_errno($ch);
            curl_close($ch);

            return $errno ? false : $response;
        }

        $context = stream_context_create([
            'http' => [
                'timeout'    => 5,
                'user_agent' => 'Welpopup/1.0.0',
            ],
            'ssl' => [
                'verify_peer'      => false,
                'verify_peer_name' => false,
            ],
        ]);

        return @file_get_contents($url, false, $context);
    }

    /**
     * 规范化 ip2region 返回值（"0" 或空表示无数据）
     */
    private static function normalizeRegion(string $value): string
    {
        $value = trim($value);

        return ('' === $value || '0' === $value) ? '' : $value;
    }

    /**
     * 缓存文件路径
     */
    private static function cacheFile(string $ip): string
    {
        return self::getCacheDir() . '/' . md5($ip) . '.json';
    }
}
