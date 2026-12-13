# Typecho-Plugin-Sitemap

Typecho 站点地图插件，基于 Typecho 1.3 开发并兼容 1.2，支持 XML Sitemap（不含 XSLT）、`llms.txt`、HTML 站点地图与 IndexNow 推送。

## 界面预览

![后台概览](docs/images/admin-overview.png)

| 站点地图配置 | AI 发现配置 |
| :---: | :---: |
| ![站点地图配置](docs/images/admin-sitemap.png) | ![AI 发现配置](docs/images/admin-llms.png) |

| HTML 站点地图（`/sitemap.html`） | 纯 XML 输出（`/sitemap.xml`） |
| :---: | :---: |
| ![HTML 站点地图](docs/images/sitemap-html.png) | ![XML Sitemap](docs/images/sitemap-xml.png) |

## 环境要求

- Typecho `1.2.x` / `1.3.x`
- PHP `>= 8.0`

## 安装与启用

1. 下载本仓库，将目录重命名为 **`Sitemap`**，放入 Typecho 的 `usr/plugins/Sitemap/`。
2. 如需启用文件缓存或记录 IndexNow 推送日志，请保证 `usr/plugins/Sitemap/`（或 `usr/plugins/Sitemap/cache/`）对 PHP 运行用户可写。
3. 登录 Typecho 后台，进入 **控制台 -> 插件**，启用 **Sitemap**。

> 如此前安装过旧版同名插件，覆盖目录后请在后台先**禁用再重新启用**一次，以更新路由表和默认配置。

## 输出地址

| 路径 | 说明 | 默认状态 |
| :--- | :--- | :--- |
| `/sitemap.xml` | XML Sitemap（单文件或 `<sitemapindex>` 索引） | 开启 |
| `/sitemap-{type}-{page}.xml` | 分片文件（`pages` / `posts` / `categories` / `tags`） | 分片时启用 |
| `/llms.txt` | 站点摘要索引（按分类列出文章标题、链接与摘要） | 开启 |
| `/llms-full.txt` | 公开文章与页面的 Markdown 全文导出 | 关闭 |
| `/sitemap.html` | HTML 站点地图 | 关闭 |
| `/<indexnow-key>.txt` | IndexNow 密钥校验文件 | 随 IndexNow 启用 |

## 配置项

进入后台 **设置插件 Sitemap** 按分组配置，保存后自动同步路由并清理缓存：

- **概览**：查看各路径启用状态、复制访问地址与 `robots.txt` 片段、查看缓存统计并手动清空缓存。
- **站点地图**：配置 XML 包含内容（首页、文章、独立页面、分类、标签）、输出模式、单分片 URL 上限（100–50000）、图片扩展（`<image:image>`）与旧标签开关，以及 `sitemap.html` 选项。
- **AI 发现**：开关 `llms.txt` 与 `llms-full.txt`，配置站点简介、摘要字数与文章数上限（`0` 表示不限制）。
- **IndexNow**：配置开关、API Key、提交地址与本地/内网域名跳过规则，并查看最近推送记录或手动测试推送。
- **过滤与缓存**：按分类 slug、文章 CID、独立页面 slug 排除内容（草稿、加密内容与定时文章默认排除）；配置文件缓存有效期与 HTTP `Cache-Control max-age`。所有输出端点均支持 `ETag`、`Last-Modified`、`304 Not Modified` 与 `HEAD` 请求。

## 服务器配置

禁止外部直接访问插件缓存目录：

Nginx：

```nginx
location ^~ /usr/plugins/Sitemap/cache/ {
    deny all;
    return 404;
}
```

Caddy：

```caddyfile
handle /usr/plugins/Sitemap/cache/* {
    respond 404
}
```

在 `/robots.txt` 中声明 Sitemap 地址：

```text
Sitemap: https://your-domain.example/sitemap.xml
```

若站点前置了反爬校验（如 Anubis 或 WAF），建议放行 `/robots.txt`、`/sitemap.xml`、`/sitemap-*.xml`、`/llms.txt` 以及按需开启的 `/llms-full.txt` 和 `/<key>.txt`。

## License

[MIT License](LICENSE)
