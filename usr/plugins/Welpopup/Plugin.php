<?php
namespace TypechoPlugin\Welpopup;

use Typecho\Config;
use Typecho\Plugin\Exception as PluginException;
use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Select;
use Typecho\Widget\Helper\Form\Element\Text;
use TypechoPlugin\Welpopup\libs\GeoIp;
use Utils\Helper;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 访客欢迎弹窗插件
 *
 * 在页面右上角展示一个带进度条的访客欢迎弹窗，可自定义四行文字、
 * 进度条颜色、流动时间、触发范围、文字大小、弹窗宽度与内边距。
 *
 * @package Welpopup
 * @author Hinataiko
 * @version 1.0.0
 * @link https://github.com/Hinataiko
 * @since 1.2.0
 */
class Plugin implements PluginInterface
{
    /** 插件版本号 */
    private const VERSION = '1.0.0';

    /** 插件资源目录（CSS / JS 文件，读取后内联输出） */
    private static string $assetsDir;

    /** 后台配置字段默认值 */
    private const DEFAULTS = [
        'line1'     => 'Halo！欢迎访问 {title}',
        'line2'     => '您的IP：{ip}',
        'line3'     => '来自 {country} {province} {city} 的朋友',
        'line4'     => '请您规范访问哦',
        'barColor'  => '#FFB6C1',
        'duration'  => 5,
        'scope'     => 'index',
        'path'      => '',
        'fontSize'    => '14',
        'width'       => '280',
        'padding'     => 16,
        'position'    => 'top-right',
        'cardStyle'   => 'solid',
        'glassBlur'   => 14,
        'glassRefraction' => '1',
    ];

    /**
     * 插件激活：注册钩子并做冲突检查
     */
    public static function activate()
    {
        self::checkConflict();

        \Typecho\Plugin::factory('Widget_Archive')->header = [__CLASS__, 'render'];

        return _t('欢迎弹窗插件已激活，请前往「设置 → Welpopup」配置弹窗内容。');
    }

    /**
     * 插件停用：钩子由 Typecho 自动清理，此处清理文件缓存
     */
    public static function deactivate()
    {
        $cacheDir = GeoIp::getCacheDir();
        if (is_dir($cacheDir)) {
            foreach ((array) glob($cacheDir . '/*.json') as $file) {
                @unlink($file);
            }
            @rmdir($cacheDir);
        }
    }

    /**
     * 插件配置面板
     *
     * 说明：Typecho 1.2 后使用命名空间版 Typecho_Widget_Helper_Form，
     * 即本文件引入的 Typecho\Widget\Helper\Form，两者等价。
     */
    public static function config(Form $form)
    {
        /* 四行弹窗文字 */
        $line1 = new Text(
            'line1',
            null,
            self::DEFAULTS['line1'],
            _t('第 1 行文字'),
            _t('支持占位符：{title} 站点名、{ip} 访客IP、{country} 国家、{province} 省份、{city} 城市')
        );
        $form->addInput($line1);

        $line2 = new Text(
            'line2',
            null,
            self::DEFAULTS['line2'],
            _t('第 2 行文字'),
            _t('支持占位符：{title} 站点名、{ip} 访客IP、{country} 国家、{province} 省份、{city} 城市')
        );
        $form->addInput($line2);

        $line3 = new Text(
            'line3',
            null,
            self::DEFAULTS['line3'],
            _t('第 3 行文字'),
            _t('支持占位符：{title} 站点名、{ip} 访客IP、{country} 国家、{province} 省份、{city} 城市')
        );
        $form->addInput($line3);

        $line4 = new Text(
            'line4',
            null,
            self::DEFAULTS['line4'],
            _t('第 4 行文字'),
            _t('支持占位符：{title} 站点名、{ip} 访客IP、{country} 国家、{province} 省份、{city} 城市')
        );
        $form->addInput($line4);

        /* 进度条颜色（HTML5 颜色选择器） */
        $barColor = new Text(
            'barColor',
            null,
            self::DEFAULTS['barColor'],
            _t('弹窗顶部进度条颜色'),
            _t('点击颜色块弹出取色器，默认：素粉色 #FFB6C1')
        );
        $barColor->setInputsAttribute('type', 'color');
        $form->addInput($barColor);

        /* 进度条流动时间（HTML5 number 输入；Typecho 1.2 没有 Number 元素，Text + type=number 兼容） */
        $duration = new Text(
            'duration',
            null,
            self::DEFAULTS['duration'],
            _t('进度条流动时间'),
            _t('单位：秒。流动完成后弹窗自动淡出关闭，默认 5 秒')
        );
        $duration->setInputsAttribute('type', 'number');
        $duration->setInputsAttribute('min', 1);
        $duration->setInputsAttribute('max', 60);
        $duration->setInputsAttribute('step', 1);
        $form->addInput($duration);

        /* 触发范围 */
        $scope = new Select(
            'scope',
            [
                'index' => _t('仅首页'),
                'all'   => _t('全部页面'),
                'path'  => _t('指定路径'),
            ],
            self::DEFAULTS['scope'],
            _t('触发范围'),
            _t('选择弹窗在哪些页面展示，默认仅首页')
        );
        $form->addInput($scope);

        /* 指定路径 */
        $path = new Text(
            'path',
            null,
            self::DEFAULTS['path'],
            _t('指定路径'),
            _t('当触发范围选择「指定路径」时生效，填写 URL 路径，如 /about.html、/category/（留空则不展示）')
        );
        $form->addInput($path);

        /* 文字大小 */
        $fontSize = new Select(
            'fontSize',
            [
                '12' => '12px',
                '14' => '14px',
                '16' => '16px',
                '18' => '18px',
                '20' => '20px',
                '22' => '22px',
                '24' => '24px',
            ],
            self::DEFAULTS['fontSize'],
            _t('文字大小'),
            _t('弹窗内文字字号，默认 14px')
        );
        $form->addInput($fontSize);

        /* 弹窗宽度 */
        $width = new Select(
            'width',
            [
                '200' => '200px',
                '240' => '240px',
                '280' => '280px',
                '320' => '320px',
                '360' => '360px',
                '400' => '400px',
                '480' => '480px',
            ],
            self::DEFAULTS['width'],
            _t('弹窗宽度'),
            _t('弹窗宽度，高度自适应文字内容，默认 280px')
        );
        $form->addInput($width);

        /* 内边距（HTML5 number 输入） */
        $padding = new Text(
            'padding',
            null,
            self::DEFAULTS['padding'],
            _t('弹窗内边距'),
            _t('单位：px，弹窗内容距边缘的距离，默认 16px')
        );
        $padding->setInputsAttribute('type', 'number');
        $padding->setInputsAttribute('min', 0);
        $padding->setInputsAttribute('max', 100);
        $padding->setInputsAttribute('step', 1);
        $form->addInput($padding);

        /* 显示位置（四角） */
        $position = new Select(
            'position',
            [
                'top-right'    => _t('右上角'),
                'top-left'     => _t('左上角'),
                'bottom-right' => _t('右下角'),
                'bottom-left'  => _t('左下角'),
            ],
            self::DEFAULTS['position'],
            _t('显示位置'),
            _t('弹窗在页面中的显示位置，默认右上角')
        );
        $form->addInput($position);

        /* 卡片样式：实心 / 液态玻璃 */
        $cardStyle = new Select(
            'cardStyle',
            [
                'solid' => _t('实心卡片'),
                'glass' => _t('液态玻璃'),
            ],
            self::DEFAULTS['cardStyle'],
            _t('卡片样式'),
            _t('实心卡片使用纯色背景，液态玻璃使用 backdrop-filter 实现毛玻璃效果')
        );
        $form->addInput($cardStyle);

        /* 玻璃模糊程度 */
        $glassBlur = new Text(
            'glassBlur',
            null,
            self::DEFAULTS['glassBlur'],
            _t('玻璃模糊度'),
            _t('仅液态玻璃生效：背景模糊半径，单位 px，建议 8-24')
        );
        $glassBlur->setInputsAttribute('type', 'number');
        $glassBlur->setInputsAttribute('min', 0);
        $glassBlur->setInputsAttribute('max', 40);
        $glassBlur->setInputsAttribute('step', 1);
        $form->addInput($glassBlur);

        /* 玻璃折射程度 */
        $glassRefraction = new Select(
            'glassRefraction',
            [
                '0' => _t('关闭（仅模糊）'),
                '1' => _t('轻微（推荐）'),
                '2' => _t('中等'),
                '3' => _t('强烈'),
            ],
            self::DEFAULTS['glassRefraction'],
            _t('玻璃折射度'),
            _t('仅液态玻璃生效：通过 SVG 滤镜对弹窗背后画面做位移扭曲，0 为不启用')
        );
        $form->addInput($glassRefraction);
    }

    /**
     * 个人配置面板（无个人配置项）
     */
    public static function personalConfig(Form $form)
    {
    }

    /**
     * Widget_Archive::header 钩子回调：输出欢迎弹窗
     *
     * Typecho 1.2 的 Widget_Archive::header 是「过滤器」式钩子：
     * Archive 内部调用 self::pluginHandle()->header($header, $this)，
     * Plugin::__call 会把第一个参数（$header 字符串）一并透传给回调，
     * 回调返回修改后的 header。弹窗作为副作用在回调内 echo 输出。
     *
     * @param string $header  头部 HTML 字符串（需原样返回）
     * @param mixed  $archive Widget_Archive 实例
     * @return string 原样返回 $header
     */
    public static function render($header, $archive)
    {
        /* feed 等场景不输出 */
        if (is_object($archive) && !empty($archive->feed)) {
            return $header;
        }

        $config = self::getConfig();

        /* 触发范围判断 */
        if (!self::shouldShow($archive, $config)) {
            return $header;
        }

        /* 访客 IP 与归属地 */
        $ip = self::getClientIp();
        $location = GeoIp::getLocation($ip);

        /* 占位符数据 */
        $data = [
            '{title}'    => (string) Helper::options()->title,
            '{ip}'       => $ip,
            '{country}'  => '' !== $location['country'] ? $location['country'] : _t('未知地区'),
            '{province}' => $location['province'],
            '{city}'     => $location['city'],
        ];

        /* 组装四行文字 */
        $lines = [];
        for ($i = 1; $i <= 4; $i++) {
            $template = $config->{'line' . $i};
            if ('' === (string) $template) {
                continue;
            }
            $line = strtr((string) $template, $data);
            $line = preg_replace('/\s+/u', ' ', trim($line));
            $lines[] = htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
        }

        if (empty($lines)) {
            return $header;
        }

        self::output($lines, $config);

        return $header;
    }

    /**
     * 输出内联 CSS、弹窗 HTML 与内联 JS
     *
     * @param array  $lines  已转义的行文字
     * @param Config $config 合并默认值后的配置
     */
    private static function output(array $lines, Config $config)
    {
        /* 读取资源文件（内联输出，不产生外部请求） */
        self::$assetsDir = dirname(__FILE__) . '/assets';
        $css = @file_get_contents(self::$assetsDir . '/css/style.css');
        $js  = @file_get_contents(self::$assetsDir . '/js/script.js');

        if (false === $css || false === $js) {
            return;
        }

        /* 配置项通过内联 CSS 变量传递到弹窗元素 */
        $barColor = self::sanitizeColor($config->barColor, '#FFB6C1');
        $duration = max(1, (int) $config->duration);
        $fontSize = self::pick((string) $config->fontSize, ['12', '14', '16', '18', '20', '22', '24'], '14');
        $width    = self::pick((string) $config->width, ['200', '240', '280', '320', '360', '400', '480'], '280');
        $padding  = max(0, min(100, (int) $config->padding));
        $position = self::pick(
            (string) $config->position,
            ['top-right', 'top-left', 'bottom-right', 'bottom-left'],
            'top-right'
        );
        $cardStyle = self::pick(
            (string) $config->cardStyle,
            ['solid', 'glass'],
            'solid'
        );
        $glassBlur = max(0, min(40, (int) $config->glassBlur));
        $glassRefraction = self::pick(
            (string) $config->glassRefraction,
            ['0', '1', '2', '3'],
            '1'
        );

        $cssVars = '--welpopup-bar-color:' . $barColor . ';'
            . '--welpopup-duration:' . $duration . 's;'
            . '--welpopup-font-size:' . $fontSize . 'px;'
            . '--welpopup-width:' . $width . 'px;'
            . '--welpopup-padding:' . $padding . 'px;'
            . '--welpopup-glass-blur:' . $glassBlur . 'px;';

        /* 内联样式 */
        echo '<style id="welpopup-style">' . "\n"
            . $css . "\n"
            . '</style>' . "\n";

        /* 液态玻璃的 SVG 折射滤镜：feTurbulence + feDisplacementMap
         * 仅在 cardStyle=glass 且折射等级 > 0 时输出。
         * 通过 backdrop-filter: url(#welpopup-glass) 扭曲弹窗背后画面。
         * 不支持的浏览器（Firefox）会忽略 url() 部分，仅保留 blur 效果。 */
        if ('glass' === $cardStyle && '0' !== $glassRefraction) {
            $scale = ['1' => 10, '2' => 25, '3' => 50][$glassRefraction];
            echo '<svg width="0" height="0" style="position:absolute;width:0;height:0;overflow:hidden" aria-hidden="true">' . "\n"
                . '<defs>' . "\n"
                . '<filter id="welpopup-glass" x="-10%" y="-10%" width="120%" height="120%">' . "\n"
                . '  <feTurbulence type="fractalNoise" baseFrequency="0.012 0.018" numOctaves="2" seed="3" stitchTiles="stitch" result="noise"/>' . "\n"
                . '  <feGaussianBlur in="noise" stdDeviation="0.6" result="noiseBlur"/>' . "\n"
                . '  <feDisplacementMap in="SourceGraphic" in2="noiseBlur" scale="' . $scale . '" xChannelSelector="R" yChannelSelector="G"/>' . "\n"
                . '</filter>' . "\n"
                . '</defs>' . "\n"
                . '</svg>' . "\n";
        }

        /* 弹窗结构：固定定位 + 顶级 z-index，位置/样式由 welpopup-pos-* / welpopup-card-* 类控制 */
        $cardClass = ('glass' === $cardStyle)
            ? 'welpopup-container welpopup-pos-' . $position . ' welpopup-card-glass welpopup-refraction-' . $glassRefraction
            : 'welpopup-container welpopup-pos-' . $position;

        echo '<div id="welpopup-container"'
            . ' class="' . $cardClass . '"'
            . ' data-welpopup-duration="' . $duration . '"'
            . ' data-welpopup-position="' . $position . '"'
            . ' data-welpopup-card="' . $cardStyle . '"'
            . ' style="' . $cssVars . '">' . "\n";

        /* 顶部进度条 */
        echo '<div class="welpopup-progress"><span class="welpopup-progress-inner"></span></div>' . "\n";

        /* 关闭按钮 */
        echo '<button type="button" id="welpopup-close" class="welpopup-close"'
            . ' aria-label="' . _t('关闭') . '">&times;</button>' . "\n";

        /* 文字内容 */
        echo '<div class="welpopup-content">' . "\n";
        foreach ($lines as $line) {
            echo '<p class="welpopup-line">' . $line . '</p>' . "\n";
        }
        echo '</div>' . "\n";
        echo '</div>' . "\n";

        /* 内联脚本 */
        echo '<script id="welpopup-script">' . "\n"
            . $js . "\n"
            . '</script>' . "\n";
    }

    /**
     * 读取插件配置并合并默认值
     */
    private static function getConfig(): Config
    {
        try {
            /* 插件配置缺失时 Options::plugin() 会抛出异常，回退默认值 */
            $config = Helper::options()->plugin('Welpopup');
        } catch (\Throwable $e) {
            $config = null;
        }

        $merged = [];
        foreach (self::DEFAULTS as $key => $value) {
            $field = null === $config ? null : $config->{$key};

            if (null === $field) {
                /* 从未配置过，使用默认值 */
                $merged[$key] = $value;
            } elseif (in_array($key, ['line1', 'line2', 'line3', 'line4', 'path'], true)) {
                /* 行文字与指定路径允许留空（留空表示该行/路径不展示） */
                $merged[$key] = $field;
            } else {
                /* 数值 / 枚举 / 颜色类配置，空值回退默认 */
                $merged[$key] = ('' !== $field) ? $field : $value;
            }
        }

        return new Config($merged);
    }

    /**
     * 触发范围判断
     *
     * @param mixed  $archive Widget_Archive 实例
     * @param Config $config  合并默认值后的配置
     */
    private static function shouldShow($archive, Config $config): bool
    {
        $scope = (string) $config->scope;

        switch ($scope) {
            case 'all':
                return true;

            case 'path':
                $path = trim((string) $config->path);
                if ('' === $path) {
                    return false;
                }

                $current = trim((string) $archive->request->getPathInfo());
                $path = '/' . ltrim(rtrim($path, '/'), '/');
                $current = '/' . ltrim(rtrim($current, '/'), '/');

                return $current === $path || 0 === strpos($current, $path . '/');

            case 'index':
            default:
                return $archive->is('index');
        }
    }

    /**
     * 获取访客真实 IP（过滤常见代理头，最终回退 REMOTE_ADDR）
     */
    private static function getClientIp(): string
    {
        $keys = [
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'REMOTE_ADDR',
        ];

        foreach ($keys as $key) {
            if (empty($_SERVER[$key])) {
                continue;
            }

            $ip = (string) $_SERVER[$key];
            if (false !== strpos($ip, ',')) {
                $ip = trim(explode(',', $ip)[0]);
            }

            $ip = trim($ip);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }

        return '0.0.0.0';
    }

    /**
     * 激活前冲突检查：检测同名类 / 全局函数，冲突则抛出异常
     */
    private static function checkConflict()
    {
        /* 同名旧式插件类冲突 */
        if (class_exists('Welpopup_Plugin', false)) {
            throw new PluginException(_t('检测到已存在同名插件类 Welpopup_Plugin，可能存在冲突，请先停用或删除旧版本插件。'));
        }

        /* 同名全局函数冲突 */
        if (function_exists('welpopup') || function_exists('Welpopup')) {
            throw new PluginException(_t('检测到与 Welpopup 同名的全局函数，可能存在插件冲突，请先停用相关插件。'));
        }

        /* 缓存目录可写性检查（失败仅提示，不阻断激活） */
        $cacheDir = GeoIp::getCacheDir();
        if (!is_dir($cacheDir)) {
            throw new PluginException(_t('无法创建缓存目录 ' . $cacheDir . '，请检查目录写入权限。'));
        }
    }

    /**
     * 校验颜色值，非法时回退默认色
     */
    private static function sanitizeColor($value, string $default): string
    {
        $value = trim((string) $value);
        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value)) {
            return strtolower($value);
        }
        return $default;
    }

    /**
     * 值必须在白名单内，否则回退默认值
     */
    private static function pick(string $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }
}
