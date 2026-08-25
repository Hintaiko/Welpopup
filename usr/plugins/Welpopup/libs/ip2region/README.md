# ip2region 本地 IP 库集成说明（可选）

Welpopup 优先使用本地 ip2region 数据库查询访客 IP 归属地，可完全离线、无网络请求。
不放置本目录下的库文件时，插件会自动回退到免费 API（ip-api.com）。

## 如何启用

1. 从 [lionsoul2014/ip2region](https://github.com/lionsoul2014/ip2region) 下载以下两个文件：
   - **数据库文件**：`ip2region.xdb`（v2 格式，位于仓库根目录或 `data/` 下）
   - **PHP 查询器**：`binding/php/XdbSearcher.php`（官方 PHP 版查询器，类名为 `XdbSearcher`）

2. 将两个文件放入本目录：

```
libs/ip2region/
├── README.md
├── ip2region.xdb
└── XdbSearcher.php
```

3. 刷新页面即可生效。查询顺序：文件缓存 → ip2region → ip-api.com。

## 说明

- 未放置 `ip2region.xdb` 或 `XdbSearcher.php` 时，插件自动跳过本地库，改用免费 API。
- ip2region v2 返回的数据格式为 `国家|区域|省份|城市|ISP`，插件自动解析国家、省份、城市三部分。
- 查询结果会缓存到 `usr/cache/welpopup/`，默认有效期 30 天。
