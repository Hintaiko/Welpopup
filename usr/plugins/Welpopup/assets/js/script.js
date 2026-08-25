/*
 * Welpopup - 访客欢迎弹窗脚本
 *
 * 说明：本文件由 Plugin.php 读取后内联输出到页面（<script>），
 * 不通过 <script src> 加载，避免路径问题。
 * 全部逻辑挂在 window.Welpopup 命名空间下，避免与主题脚本冲突。
 */
(function (root) {
    'use strict';

    var Welpopup = {
        inited: false,

        /**
         * 检测当前是否应该使用暗色主题
         *
         * 优先级：
         *   1. 系统 prefers-color-scheme: dark
         *   2. 页面 body / html 实际计算背景亮度（应对暗色主题博客）
         */
        isDark: function () {
            if (root.matchMedia && root.matchMedia('(prefers-color-scheme: dark)').matches) {
                return true;
            }
            try {
                var nodes = [document.body, document.documentElement];
                for (var i = 0; i < nodes.length; i++) {
                    var el = nodes[i];
                    if (!el) continue;
                    var bg = root.getComputedStyle(el).backgroundColor;
                    if (!bg || 'transparent' === bg || 'rgba(0, 0, 0, 0)' === bg) continue;
                    var m = bg.match(/rgba?\((\d+)\s*,\s*(\d+)\s*,\s*(\d+)/);
                    if (m) {
                        var r = +m[1], g = +m[2], b = +m[3];
                        var lum = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
                        if (lum < 0.5) return true;
                    }
                }
            } catch (e) { /* 忽略：取不到时按亮色处理 */ }
            return false;
        },

        /**
         * 将暗色类同步到弹窗容器
         */
        applyTheme: function (container) {
            if (!container) return;
            var dark = Welpopup.isDark();
            container.classList.toggle('welpopup-dark', dark);
            container.classList.toggle('welpopup-light', !dark);
        },

        /**
         * 关闭弹窗
         */
        close: function (container) {
            if (!container || container.classList.contains('welpopup-closing')) return;
            container.classList.add('welpopup-closing');
            root.setTimeout(function () {
                if (container.parentNode) {
                    container.parentNode.removeChild(container);
                }
            }, 450);
        },

        /**
         * 初始化：在 DOMContentLoaded 后调用，幂等
         */
        init: function () {
            if (Welpopup.inited) return;
            Welpopup.inited = true;

            var container = document.getElementById('welpopup-container');
            if (!container) return;

            Welpopup.applyTheme(container);

            /* 系统主题变化时实时跟随 */
            if (root.matchMedia) {
                var mql = root.matchMedia('(prefers-color-scheme: dark)');
                var handler = function () { Welpopup.applyTheme(container); };
                if (mql.addEventListener) {
                    mql.addEventListener('change', handler);
                } else if (mql.addListener) {
                    mql.addListener(handler);
                }
            }

            /* 淡入显示 */
            requestAnimationFrame(function () {
                container.classList.add('welpopup-visible');
            });

            /* 自动关闭（进度条走完） */
            var duration = parseInt(container.getAttribute('data-welpopup-duration'), 10);
            if (!(duration > 0)) duration = 5;
            root.setTimeout(function () {
                Welpopup.close(container);
            }, duration * 1000);

            /* 关闭按钮 */
            var closeBtn = document.getElementById('welpopup-close');
            if (closeBtn) {
                closeBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    Welpopup.close(container);
                });
            }
        }
    };

    root.Welpopup = Welpopup;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', Welpopup.init);
    } else {
        Welpopup.init();
    }
})(window);
