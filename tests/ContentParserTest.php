<?php

declare(strict_types=1);

use TypechoPlugin\Sitemap\Util\ContentParser;

return static function (TestRunner $t): void {
    $t->test('ContentParser extracts clean excerpt before <!--more--> and strips code blocks', static function (): void {
        $raw = "<!--markdown--># 标题\n\n这是**第一段**，包含 [链接](https://example.com) 和 `代码`。\n```php\necho 'skip me';\n```\n<!--more-->\n这是折叠后的正文，不应出现在摘要里。";

        $excerpt = ContentParser::extractExcerpt($raw, 100);
        assertStringContains('这是第一段，包含 链接 和 代码。', $excerpt);
        assertStringNotContains('skip me', $excerpt);
        assertStringNotContains('折叠后的正文', $excerpt);
    });

    $t->test('ContentParser truncates multibyte Chinese text cleanly', static function (): void {
        $raw = '<!--markdown-->今天记录一次完整的容器化部署与网络排障过程，涵盖反向代理与证书续签细节。';
        $excerpt = ContentParser::extractExcerpt($raw, 12);
        assertSame('今天记录一次完整的容器化…', $excerpt);
    });

    $t->test('ContentParser extracts, normalizes, and deduplicates Markdown and HTML images', static function (): void {
        $raw = <<<MD
<!--markdown-->
![pic1](/usr/uploads/a.png "title")
![pic2](https://cdn.example.com/b.webp)
![dup](/usr/uploads/a.png)
![inline](data:image/png;base64,AAAA)
<img src="//img.example.com/c.jpg" alt="c">
<img src="images/d.png">
<img src="javascript:alert(1)">
MD;

        $images = ContentParser::extractImages($raw, 'https://blog.example.com/sub/', 10);
        assertSame([
            'https://blog.example.com/usr/uploads/a.png',
            'https://cdn.example.com/b.webp',
            'https://img.example.com/c.jpg',
            'https://blog.example.com/sub/images/d.png',
        ], $images);
    });

    $t->test('ContentParser cleans Markdown for llms-full.txt', static function (): void {
        $raw = "<!--markdown-->第一段\r\n\r\n<!--more-->\r\n\r\n\r\n第二段";
        assertSame("第一段\n\n第二段", ContentParser::toCleanMarkdown($raw));
    });
};
