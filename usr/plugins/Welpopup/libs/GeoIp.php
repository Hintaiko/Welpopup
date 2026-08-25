<?php
namespace TypechoPlugin\Welpopup\libs;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * IP 归属地查询类
 *
 * 查询优先级：文件缓存 → ip2region 本地库 → ipwho.is 在线 API → ip-api.com 兜底 → 未知地区。
 * 查询结果默认缓存 30 天，避免对 API 的重复请求。
 *
 * 主源选择：ipwho.is（基于 MaxMind GeoIP2 数据，免费无需 token，1000 次/天，
 * 数据准确度远高于 ip-api.com 的二手库。如：114.114.114.114 ip-api 给山东济南
 * 是错的，ipwho.is 给江苏南京才是正确的）。
 */
class GeoIp
{
    /** 缓存有效期（秒）。IP 归属地极少变动，30 天缓存一次即可 */
    private const CACHE_TTL = 2592000;

    /** 主 API：ipwho.is（基于 MaxMind GeoIP2，免费 HTTPS，无需 token） */
    private const API_PRIMARY = 'https://ipwho.is/%s';

    /** 备用 API：ip-api.com（中文，HTTP，免费 45 req/min） */
    private const API_FALLBACK = 'http://ip-api.com/json/%s?lang=zh-CN&fields=status,country,regionName,city';

    /** 缓存目录 */
    private static ?string $cacheDir = null;

    /**
     * country_code (ISO 3166-1 alpha-2) → 中文国家名映射
     * 仅收录常见国家，未收录的保留英文原名
     */
    private const COUNTRY_ZH = [
        'CN' => '中国', 'HK' => '中国香港', 'MO' => '中国澳门', 'TW' => '中国台湾',
        'US' => '美国', 'CA' => '加拿大', 'MX' => '墨西哥',
        'JP' => '日本', 'KR' => '韩国', 'KP' => '朝鲜', 'MN' => '蒙古',
        'SG' => '新加坡', 'MY' => '马来西亚', 'TH' => '泰国', 'VN' => '越南',
        'ID' => '印度尼西亚', 'PH' => '菲律宾', 'IN' => '印度', 'PK' => '巴基斯坦',
        'BD' => '孟加拉国', 'KH' => '柬埔寨', 'LA' => '老挝', 'MM' => '缅甸',
        'NP' => '尼泊尔', 'LK' => '斯里兰卡',
        'AU' => '澳大利亚', 'NZ' => '新西兰',
        'GB' => '英国', 'IE' => '爱尔兰', 'FR' => '法国', 'DE' => '德国',
        'IT' => '意大利', 'ES' => '西班牙', 'PT' => '葡萄牙', 'NL' => '荷兰',
        'BE' => '比利时', 'CH' => '瑞士', 'AT' => '奥地利', 'LU' => '卢森堡',
        'DK' => '丹麦', 'SE' => '瑞典', 'NO' => '挪威', 'FI' => '芬兰', 'IS' => '冰岛',
        'PL' => '波兰', 'CZ' => '捷克', 'SK' => '斯洛伐克', 'HU' => '匈牙利',
        'RO' => '罗马尼亚', 'BG' => '保加利亚', 'GR' => '希腊', 'RU' => '俄罗斯',
        'UA' => '乌克兰', 'TR' => '土耳其',
        'BR' => '巴西', 'AR' => '阿根廷', 'CL' => '智利', 'CO' => '哥伦比亚',
        'PE' => '秘鲁', 'VE' => '委内瑞拉',
        'EG' => '埃及', 'ZA' => '南非', 'NG' => '尼日利亚', 'KE' => '肯尼亚',
        'MA' => '摩洛哥', 'DZ' => '阿尔及利亚', 'ET' => '埃塞俄比亚',
        'AE' => '阿联酋', 'SA' => '沙特阿拉伯', 'IL' => '以色列', 'IR' => '伊朗',
        'IQ' => '伊拉克', 'JO' => '约旦', 'LB' => '黎巴嫩', 'SY' => '叙利亚',
    ];

    /**
     * 英文省级名 → 中文（美国/英国/澳大利亚/加拿大常见州省）
     */
    private const REGION_ZH = [
        // 美国州
        'California' => '加利福尼亚州', 'New York' => '纽约州', 'Texas' => '德克萨斯州',
        'Washington' => '华盛顿州', 'Florida' => '佛罗里达州', 'Illinois' => '伊利诺伊州',
        'Massachusetts' => '马萨诸塞州', 'Pennsylvania' => '宾夕法尼亚州',
        'Virginia' => '弗吉尼亚州', 'Georgia' => '佐治亚州', 'Ohio' => '俄亥俄州',
        'North Carolina' => '北卡罗来纳州', 'Michigan' => '密歇根州',
        'New Jersey' => '新泽西州', 'Colorado' => '科罗拉多州', 'Arizona' => '亚利桑那州',
        'Oregon' => '俄勒冈州', 'Nevada' => '内华达州', 'Utah' => '犹他州',
        // 中国省级
        'Beijing' => '北京', 'Shanghai' => '上海', 'Tianjin' => '天津', 'Chongqing' => '重庆',
        'Guangdong' => '广东', 'Guangdong Sheng' => '广东', 'Jiangsu' => '江苏',
        'Jiangsu Sheng' => '江苏', 'Zhejiang' => '浙江', 'Zhejiang Sheng' => '浙江',
        'Sichuan' => '四川', 'Sichuan Sheng' => '四川', 'Hubei' => '湖北',
        'Hunan' => '湖南', 'Henan' => '河南', 'Hebei' => '河北', 'Shandong' => '山东',
        'Shandong Sheng' => '山东', 'Shanxi' => '山西', 'Shaanxi' => '陕西',
        'Liaoning' => '辽宁', 'Jilin' => '吉林', 'Heilongjiang' => '黑龙江',
        'Fujian' => '福建', 'Anhui' => '安徽', 'Jiangxi' => '江西', 'Hainan' => '海南',
        'Yunnan' => '云南', 'Guizhou' => '贵州', 'Gansu' => '甘肃', 'Qinghai' => '青海',
        'Inner Mongolia' => '内蒙古', 'Ningxia' => '宁夏', 'Xinjiang' => '新疆',
        'Tibet' => '西藏', 'Guangxi' => '广西', 'Hong Kong' => '香港', 'Macao' => '澳门',
        'Taiwan' => '台湾',
        // 日本
        'Tokyo' => '东京都', 'Osaka' => '大阪府', 'Kyoto' => '京都府', 'Hokkaido' => '北海道',
        // 英国
        'England' => '英格兰', 'Scotland' => '苏格兰', 'Wales' => '威尔士',
        'Northern Ireland' => '北爱尔兰', 'London' => '伦敦',
        // 澳大利亚
        'New South Wales' => '新南威尔士州', 'Victoria' => '维多利亚州',
        'Queensland' => '昆士兰州', 'Western Australia' => '西澳大利亚州',
        // 加拿大
        'Ontario' => '安大略省', 'Quebec' => '魁北克省', 'British Columbia' => '不列颠哥伦比亚省',
        'Alberta' => '阿尔伯塔省',
    ];

    /**
     * 英文城市名 → 中文（仅收录主要城市，避免翻译歧义）
     */
    private const CITY_ZH = [
        'Beijing' => '北京', 'Shanghai' => '上海', 'Guangzhou' => '广州', 'Shenzhen' => '深圳',
        'Hangzhou' => '杭州', 'Nanjing' => '南京', 'Wuhan' => '武汉', 'Chengdu' => '成都',
        'Xian' => '西安', 'Tianjin' => '天津', 'Chongqing' => '重庆', 'Suzhou' => '苏州',
        'Qingdao' => '青岛', 'Dalian' => '大连', 'Xiamen' => '厦门', 'Changsha' => '长沙',
        'Harbin' => '哈尔滨', 'Shenyang' => '沈阳', 'Jinan' => '济南', 'Zhengzhou' => '郑州',
        'Kunming' => '昆明', 'Fuzhou' => '福州', 'Hefei' => '合肥', 'Ningbo' => '宁波',
        'Hong Kong' => '香港', 'Macao' => '澳门', 'Taipei' => '台北',
        'Tokyo' => '东京', 'Osaka' => '大阪', 'Kyoto' => '京都', 'Yokohama' => '横滨',
        'Seoul' => '首尔', 'Busan' => '釜山',
        'Singapore' => '新加坡', 'Bangkok' => '曼谷', 'Kuala Lumpur' => '吉隆坡',
        'Manila' => '马尼拉', 'Jakarta' => '雅加达', 'Ho Chi Minh City' => '胡志明市',
        'Hanoi' => '河内', 'Phnom Penh' => '金边',
        'Sydney' => '悉尼', 'Melbourne' => '墨尔本', 'Brisbane' => '布里斯班',
        'Auckland' => '奥克兰', 'Wellington' => '惠灵顿',
        'Tokyo' => '东京', 'Mountain View' => '山景城', 'San Jose' => '圣何塞',
        'San Francisco' => '旧金山', 'Los Angeles' => '洛杉矶', 'Seattle' => '西雅图',
        'New York' => '纽约', 'Washington' => '华盛顿', 'Chicago' => '芝加哥',
        'Boston' => '波士顿', 'Houston' => '休斯顿', 'Dallas' => '达拉斯',
        'Ashburn' => '阿什本', 'Atlanta' => '亚特兰大', 'Miami' => '迈阿密',
        'London' => '伦敦', 'Paris' => '巴黎', 'Berlin' => '柏林', 'Madrid' => '马德里',
        'Rome' => '罗马', 'Amsterdam' => '阿姆斯特丹', 'Frankfurt' => '法兰克福',
        'Munich' => '慕尼黑', 'Moscow' => '莫斯科', 'Istanbul' => '伊斯坦布尔',
        'Toronto' => '多伦多', 'Vancouver' => '温哥华', 'Montreal' => '蒙特利尔',
        'Mexico City' => '墨西哥城', 'Sao Paulo' => '圣保罗', 'Buenos Aires' => '布宜诺斯艾利斯',
        'Cairo' => '开罗', 'Johannesburg' => '约翰内斯堡', 'Dubai' => '迪拜',
        'Mumbai' => '孟买', 'New Delhi' => '新德里', 'Bangalore' => '班加罗尔',
    ];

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

        /* 3. 主源 ipwho.is */
        if ('' === $location['country']) {
            $location = self::queryPrimary($ip);
        }

        /* 4. 兜底源 ip-api.com */
        if ('' === $location['country']) {
            $location = self::queryFallback($ip);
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
     * 查询主源 ipwho.is（基于 MaxMind GeoIP2）
     *
     * 返回字段：success / country / country_code / region / region_code / city
     * 该 API 仅返回英文国家/地区/城市名，因此查询后用本地映射表翻译成中文
     */
    private static function queryPrimary(string $ip): array
    {
        $url = sprintf(self::API_PRIMARY, $ip);
        $content = self::httpGet($url);

        if (false === $content || '' === $content) {
            return ['country' => '', 'province' => '', 'city' => ''];
        }

        $data = @json_decode($content, true);
        if (!is_array($data) || empty($data['success'])) {
            return ['country' => '', 'province' => '', 'city' => ''];
        }

        $countryCode = isset($data['country_code']) ? strtoupper((string) $data['country_code']) : '';
        $countryEn   = isset($data['country']) ? (string) $data['country'] : '';
        $regionEn    = isset($data['region']) ? (string) $data['region'] : '';
        $cityEn      = isset($data['city']) ? (string) $data['city'] : '';

        return [
            'country'  => self::translateCountry($countryCode, $countryEn),
            'province' => self::translateRegion($regionEn),
            'city'     => self::translateCity($cityEn),
        ];
    }

    /**
     * 查询备用源 ip-api.com（lang=zh-CN 直接返回中文）
     */
    private static function queryFallback(string $ip): array
    {
        $url = sprintf(self::API_FALLBACK, $ip);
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
     * country_code 优先映射为中文，未收录时回退原始英文
     */
    private static function translateCountry(string $code, string $fallback): string
    {
        if ('' !== $code && isset(self::COUNTRY_ZH[$code])) {
            return self::COUNTRY_ZH[$code];
        }

        return $fallback;
    }

    /**
     * 英文省级名翻译为中文，未收录保留原名
     */
    private static function translateRegion(string $name): string
    {
        if ('' === $name) {
            return '';
        }

        return self::REGION_ZH[$name] ?? $name;
    }

    /**
     * 英文城市名翻译为中文，未收录保留原名
     */
    private static function translateCity(string $name): string
    {
        if ('' === $name) {
            return '';
        }

        return self::CITY_ZH[$name] ?? $name;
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
