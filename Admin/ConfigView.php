<?php

declare(strict_types=1);

namespace TypechoPlugin\Sitemap\Admin;

use Typecho\Common;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element;
use Typecho\Widget\Helper\Form\Element\Checkbox;
use Typecho\Widget\Helper\Form\Element\Radio;
use Typecho\Widget\Helper\Form\Element\Text;
use Typecho\Widget\Helper\Form\Element\Textarea;
use Typecho\Widget\Helper\Layout;
use TypechoPlugin\Sitemap\Core\Config;
use TypechoPlugin\Sitemap\Plugin;
use Widget\Options;
use Widget\Security;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * Renders the tabbed, progressive-disclosure plugin settings UI.
 *
 * Uses standard Typecho Form::addInput() for every setting so value hydration
 * and submission remain 100% native across Typecho 1.2 & 1.3.
 */
final class ConfigView
{
    public static function render(Form $form, Config $currentConfig): void
    {
        $defaults = Config::defaultFormValues();
        $options = Options::alloc();
        $security = Security::alloc();

        $form->addItem(self::buildStylesAndTabBar());

        // Tab 1: Overview
        $form->addItem(self::buildOverviewPanel($currentConfig, $options, $security));

        // Tab 2: Sitemap (XML + HTML)
        $form->addItem(self::buildSectionHeader('sitemap', 'XML Sitemap', true));

        self::addField($form, new Checkbox(
            'sitemapDimensions',
            [
                'home' => _t('首页'),
                'posts' => _t('文章'),
                'pages' => _t('独立页面'),
                'categories' => _t('分类'),
                'tags' => _t('标签'),
            ],
            $defaults['sitemapDimensions'],
            _t('包含内容'),
            _t('草稿、加密内容、未到发布时间的定时文章及空分类/标签不会输出。')
        ), 'sitemap');

        self::addField($form, new Radio(
            'sitemapMode',
            [
                Config::MODE_AUTO => _t('自动（超出单分片上限时切换为 Sitemap Index）'),
                Config::MODE_SINGLE => _t('单文件（超出 50,000 条协议上限时自动分片）'),
                Config::MODE_INDEX => _t('始终使用 Sitemap Index'),
            ],
            $defaults['sitemapMode'],
            _t('输出模式')
        ), 'sitemap');

        self::addField($form, new Text(
            'shardSize',
            null,
            $defaults['shardSize'],
            _t('单分片 URL 上限'),
            _t('范围 100–50000，默认 1000。单文件模式下仅在超 50,000 条自动分片时生效。')
        ), 'sitemap', 'mode-not-single');

        self::addField($form, new Checkbox(
            'xmlOptions',
            [
                'includeImages' => _t('输出图片扩展（提取正文图片写入 &lt;image:image&gt;）'),
                'includeLegacyFields' => _t('输出 &lt;changefreq&gt; 与 &lt;priority&gt; 标签（主流搜索引擎已基本忽略，默认关闭）'),
            ],
            $defaults['xmlOptions'],
            _t('附加选项')
        ), 'sitemap');

        $form->addItem(self::buildSectionHeader('sitemap', 'HTML 站点地图'));

        self::addField($form, new Checkbox(
            'htmlOptions',
            [
                'enableHtmlSitemap' => _t('启用 sitemap.html'),
                'htmlNoIndex' => _t('附加 X-Robots-Tag: noindex, follow 响应头'),
            ],
            $defaults['htmlOptions'],
            _t('页面选项')
        ), 'sitemap');

        // Tab 3: AI Discovery (llms.txt)
        $form->addItem(self::buildSectionHeader('llms', 'AI 发现（llms.txt）', true));

        self::addField($form, new Checkbox(
            'llmsOptions',
            [
                'enableLlmsTxt' => _t('启用 llms.txt（站点摘要索引）'),
                'enableLlmsFullTxt' => _t('启用 llms-full.txt（文章 Markdown 全文）'),
            ],
            $defaults['llmsOptions'],
            _t('输出文件')
        ), 'llms');

        self::addField($form, new Textarea(
            'llmsIntro',
            null,
            $defaults['llmsIntro'],
            _t('站点简介'),
            _t('留空则使用 Typecho 站点描述。')
        ), 'llms', 'llms-any');

        self::addField($form, new Text(
            'llmsExcerptLength',
            null,
            $defaults['llmsExcerptLength'],
            _t('单篇摘要字数上限'),
            _t('范围 0–500，设为 0 则不输出摘要。')
        ), 'llms', 'llms-summary');

        self::addField($form, new Text(
            'llmsMaxPosts',
            null,
            $defaults['llmsMaxPosts'],
            _t('llms.txt 文章数上限'),
            _t('范围 0–5000，设为 0 表示不限制。')
        ), 'llms', 'llms-summary');

        self::addField($form, new Text(
            'llmsFullMaxPosts',
            null,
            $defaults['llmsFullMaxPosts'],
            _t('llms-full.txt 文章数上限'),
            _t('范围 0–5000，设为 0 表示导出全部公开文章；正整数按发布时间倒序截取。')
        ), 'llms', 'llms-full');

        // Tab 4: IndexNow
        $form->addItem(self::buildSectionHeader('indexnow', 'IndexNow', true));

        self::addField($form, new Checkbox(
            'indexNowOptions',
            [
                'enableIndexNow' => _t('启用 IndexNow 推送（文章或页面发布、更新、删除时提交变更 URL）'),
                'indexNowSkipLocal' => _t('跳过 localhost 与内网域名'),
            ],
            $defaults['indexNowOptions'],
            _t('推送设置')
        ), 'indexnow');

        self::addField($form, new Text(
            'indexNowKey',
            null,
            $defaults['indexNowKey'],
            _t('API Key'),
            _t('8–128 位字母、数字或连字符。启用后自动托管 /&lt;key&gt;.txt 校验文件。')
        ), 'indexnow', 'indexnow');

        self::addField($form, new Text(
            'indexNowEndpoint',
            null,
            $defaults['indexNowEndpoint'],
            _t('提交地址'),
            _t('默认 https://api.indexnow.org/indexnow。')
        ), 'indexnow', 'indexnow');

        $form->addItem(self::buildIndexNowLogPanel($currentConfig, $options, $security));

        // Tab 5: Filters & Cache
        $form->addItem(self::buildSectionHeader('advanced', '内容过滤', true));

        self::addField($form, new Text(
            'excludeCategorySlugs',
            null,
            $defaults['excludeCategorySlugs'],
            _t('排除分类'),
            _t('填写分类缩略名（slug），多个值用逗号或空格分隔。仅归属被排除分类的文章一并排除。')
        ), 'advanced');

        self::addField($form, new Text(
            'excludePostCids',
            null,
            $defaults['excludePostCids'],
            _t('排除文章'),
            _t('填写文章 CID，多个值用逗号或空格分隔，例如：12, 34。')
        ), 'advanced');

        self::addField($form, new Text(
            'excludePageSlugs',
            null,
            $defaults['excludePageSlugs'],
            _t('排除独立页面'),
            _t('填写页面缩略名（slug），多个值用逗号或空格分隔，例如：links, guestbook。')
        ), 'advanced');

        $form->addItem(self::buildSectionHeader('advanced', '缓存设置'));

        self::addField($form, new Checkbox(
            'cacheOptions',
            [
                'enableCache' => _t('启用文件缓存（内容变更或定时文章发布时自动更新）'),
            ],
            $defaults['cacheOptions'],
            _t('文件缓存')
        ), 'advanced');

        self::addField($form, new Text(
            'cacheTtl',
            null,
            $defaults['cacheTtl'],
            _t('缓存有效期（秒）'),
            _t('范围 60–2592000，默认 3600。')
        ), 'advanced', 'cache');

        self::addField($form, new Text(
            'httpCacheMaxAge',
            null,
            $defaults['httpCacheMaxAge'],
            _t('HTTP 缓存时间（秒）'),
            _t('对应 Cache-Control max-age，范围 0–86400，默认 600。')
        ), 'advanced');

        $form->addItem(self::buildScript());
    }

    private static function addField(Form $form, Element $element, string $tab, ?string $dep = null): void
    {
        $element->setAttribute('data-sm-tab', $tab);
        if ($dep !== null) {
            $element->setAttribute('data-sm-dep', $dep);
        }
        $form->addInput($element);
    }

    private static function buildSectionHeader(string $tab, string $title, bool $isFirst = false): Layout
    {
        $layout = new Layout('div', [
            'class' => $isFirst ? 'sm-section-title sm-section-first' : 'sm-section-title',
            'data-sm-tab' => $tab,
        ]);
        $layout->html(self::e($title));
        return $layout;
    }

    private static function buildStylesAndTabBar(): Layout
    {
        $tabs = [
            ['overview', '概览'],
            ['sitemap', '站点地图'],
            ['llms', 'AI 发现'],
            ['indexnow', 'IndexNow'],
            ['advanced', '过滤与缓存'],
        ];

        $tabButtons = '';
        foreach ($tabs as [$id, $label]) {
            $tabButtons .= sprintf(
                '<button type="button" class="sm-tab" role="tab" aria-selected="false" data-sm-tab-btn="%s">%s</button>',
                self::e($id),
                self::e($label)
            );
        }

        $html = <<<HTML
<style>
.sm-tabs{display:none;flex-wrap:wrap;gap:4px;border-bottom:1px solid rgba(128,128,128,.28);margin:0 0 18px;padding:0}
.sm-tabs-ready .sm-tabs{display:flex}
.sm-tab{appearance:none;background:transparent;border:none;border-bottom:2px solid transparent;color:inherit;opacity:.68;padding:8px 14px;margin-bottom:-1px;font-size:13.5px;font-weight:500;cursor:pointer;border-radius:4px 4px 0 0;transition:opacity .15s,background-color .15s,border-color .15s}
.sm-tab:hover{opacity:1;background:rgba(128,128,128,.08)}
.sm-tab:focus:not(:focus-visible){outline:none}
.sm-tab.is-active{opacity:1;font-weight:600;border-bottom-color:#3b82f6;background:rgba(128,128,128,.1)}
.sm-section-title{font-size:13px;font-weight:600;letter-spacing:.02em;opacity:.75;padding:4px 0 6px;margin:18px 0 10px;border-bottom:1px solid rgba(128,128,128,.22)}
.sm-section-first{margin-top:0}
.sm-card{border:1px solid rgba(128,128,128,.28);border-radius:6px;padding:14px 16px;margin:0 0 16px;line-height:1.6}
.sm-card h4{margin:0 0 10px;font-size:14px;font-weight:600}
.sm-table{width:100%;border-collapse:collapse;margin:0;font-size:13px}
.sm-table td{padding:7px 6px;border-bottom:1px solid rgba(128,128,128,.16);vertical-align:middle}
.sm-table tr:last-child td{border-bottom:none}
.sm-table .sm-col-name{width:170px;font-weight:600;white-space:nowrap}
.sm-table .sm-col-status{width:70px;white-space:nowrap}
.sm-table .sm-col-url{word-break:break-all}
.sm-table .sm-col-act{width:68px;text-align:right;white-space:nowrap}
.sm-badge-on{color:#16a34a;font-weight:600}
.sm-badge-off{opacity:.6}
.sm-badge-skip{color:#d97706;font-weight:600}
.sm-badge-err{color:#dc2626;font-weight:600}
.sm-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:10px 0 0}
.sm-action-btn{display:inline-flex!important;align-items:center;justify-content:center;height:32px;line-height:1.2!important;padding:0 14px!important;text-decoration:none!important;box-sizing:border-box}
.sm-mini-btn{appearance:none;background:rgba(128,128,128,.12);border:1px solid rgba(128,128,128,.28);color:inherit;border-radius:4px;padding:2px 9px;font-size:12px;line-height:1.5;cursor:pointer;vertical-align:middle}
.sm-mini-btn:hover{background:rgba(128,128,128,.22)}
.sm-pre-wrap{display:flex;align-items:center;gap:10px;padding:8px 10px;background:rgba(128,128,128,.08);border:1px solid rgba(128,128,128,.25);border-radius:4px}
.sm-pre-wrap code{flex:1;overflow:auto;white-space:pre;background:transparent;border:none;padding:0;color:inherit}
.sm-log-list{margin:8px 0 0;padding-left:18px;font-size:12.5px}
.sm-log-list li{margin:4px 0;word-break:break-all}
.sm-muted{opacity:.68;font-size:12.5px;margin:6px 0 0}
.sm-key-tools{margin-top:6px;display:flex;align-items:center;gap:8px}
.sm-hidden{display:none!important}
.sm-dimmed{opacity:.55}
</style>
<div class="sm-tabs" role="tablist" aria-label="Sitemap 设置分类">{$tabButtons}</div>
HTML;

        $layout = new Layout('div', ['class' => 'sm-tabs-anchor']);
        $layout->html($html);
        return $layout;
    }

    private static function buildOverviewPanel(Config $config, Options $options, Security $security): Layout
    {
        $indexUrl = (string) $options->index;
        $sitemapUrl = Common::url('sitemap.xml', $indexUrl);
        $llmsUrl = Common::url('llms.txt', $indexUrl);
        $llmsFullUrl = Common::url('llms-full.txt', $indexUrl);
        $htmlUrl = Common::url('sitemap.html', $indexUrl);
        $keyUrl = $config->hasActiveIndexNowKey() ? Plugin::indexNowKeyUrl($config, $options) : '';

        $endpoints = [
            ['XML Sitemap', $sitemapUrl, true],
            ['llms.txt', $llmsUrl, $config->enableLlmsTxt],
            ['llms-full.txt', $llmsFullUrl, $config->enableLlmsFullTxt],
            ['HTML 站点地图', $htmlUrl, $config->enableHtmlSitemap],
            ['IndexNow 密钥文件', $keyUrl, $config->hasActiveIndexNowKey()],
        ];

        $rows = '';
        foreach ($endpoints as [$label, $url, $enabled]) {
            $badge = $enabled
                ? '<span class="sm-badge-on">已启用</span>'
                : '<span class="sm-badge-off">未启用</span>';
            if ($enabled && $url !== '') {
                $escapedUrl = self::e($url);
                $linkCell = sprintf('<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', $escapedUrl, $escapedUrl);
                $actCell = sprintf('<button type="button" class="sm-mini-btn" data-sm-copy="%s">复制</button>', $escapedUrl);
            } else {
                $linkCell = '<span class="sm-badge-off">—</span>';
                $actCell = '';
            }

            $rows .= sprintf(
                '<tr><td class="sm-col-name">%s</td><td class="sm-col-status">%s</td><td class="sm-col-url">%s</td><td class="sm-col-act">%s</td></tr>',
                self::e($label),
                $badge,
                $linkCell,
                $actCell
            );
        }

        $cacheStats = Plugin::cacheStore()->stats();
        $cacheLatest = $cacheStats['latestMtime'] > 0
            ? date('Y-m-d H:i:s', $cacheStats['latestMtime'])
            : '无';
        $cacheStatusText = $cacheStats['writable'] ? '可写' : '不可写（已回退为实时输出）';
        $clearUrl = self::e($security->getIndex('/action/' . Plugin::ADMIN_ACTION . '?do=clear-cache'));
        $robotsSnippet = 'Sitemap: ' . $sitemapUrl;
        $escapedRobots = self::e($robotsSnippet);

        $html = sprintf(
            '<div class="sm-card">'
            . '<h4>访问地址</h4>'
            . '<table class="sm-table"><tbody>%s</tbody></table>'
            . '</div>'
            . '<div class="sm-card">'
            . '<h4>缓存状态</h4>'
            . '<p style="margin:0">目录状态：%s；已缓存 %d 个文件（%.1f KB）；最近更新：%s</p>'
            . '<div class="sm-actions"><a class="btn primary sm-action-btn" href="%s">清空缓存</a></div>'
            . '</div>'
            . '<div class="sm-card">'
            . '<h4>robots.txt 参考配置</h4>'
            . '<div class="sm-pre-wrap"><code>%s</code><button type="button" class="sm-mini-btn" data-sm-copy="%s">复制</button></div>'
            . '</div>',
            $rows,
            $cacheStatusText,
            $cacheStats['fileCount'],
            $cacheStats['totalBytes'] / 1024,
            self::e($cacheLatest),
            $clearUrl,
            $escapedRobots,
            $escapedRobots
        );

        $layout = new Layout('div', ['data-sm-tab' => 'overview']);
        $layout->html($html);
        return $layout;
    }

    private static function buildIndexNowLogPanel(Config $config, Options $options, Security $security): Layout
    {
        $testPushUrl = self::e($security->getIndex('/action/' . Plugin::ADMIN_ACTION . '?do=test-indexnow'));
        $logs = array_slice(Plugin::pushLogStore()->recent(), 0, 5);

        $logHtml = '<p class="sm-muted">暂无 IndexNow 推送记录。</p>';
        if ($logs !== []) {
            $items = '';
            foreach ($logs as $item) {
                $timeText = date('Y-m-d H:i:s', (int) ($item['time'] ?? 0));
                $status = (string) ($item['status'] ?? '');
                $badgeClass = $status === 'ok' ? 'sm-badge-on' : ($status === 'skipped' ? 'sm-badge-skip' : 'sm-badge-err');
                $items .= sprintf(
                    '<li><code>%s</code> <span class="%s">[%s]</span> %s — <code>%s</code></li>',
                    self::e($timeText),
                    $badgeClass,
                    self::e((string) ($item['trigger'] ?? '')),
                    self::e((string) ($item['message'] ?? '')),
                    self::e((string) ($item['sampleUrl'] ?? ''))
                );
            }
            $logHtml = '<ul class="sm-log-list">' . $items . '</ul>';
        }

        $actionHtml = $config->hasActiveIndexNowKey()
            ? sprintf('<div class="sm-actions"><a class="btn sm-action-btn" href="%s">推送首页测试</a></div>', $testPushUrl)
            : '<p class="sm-muted">启用并保存设置后可在此测试推送。</p>';

        $html = sprintf(
            '<div class="sm-card">'
            . '<h4>最近推送记录</h4>'
            . '%s%s'
            . '</div>',
            $actionHtml,
            $logHtml
        );

        $layout = new Layout('div', ['data-sm-tab' => 'indexnow']);
        $layout->html($html);
        return $layout;
    }

    private static function buildScript(): Layout
    {
        $js = <<<'JS'
<script>
(function () {
  function init() {
  var anchor = document.querySelector('.sm-tabs-anchor');
  if (!anchor) return;
  var form = anchor.closest('form');
  if (!form) return;

  var STORAGE_KEY = 'typecho_sitemap_active_tab';
  var tabButtons = Array.prototype.slice.call(form.querySelectorAll('[data-sm-tab-btn]'));
  var tabItems = Array.prototype.slice.call(form.querySelectorAll('[data-sm-tab]'));
  if (!tabButtons.length) return;

  form.classList.add('sm-tabs-ready');

  function isChecked(name, value) {
    var input = form.querySelector('input[name="' + name + '"][value="' + value + '"]');
    return !!(input && input.checked);
  }

  function currentRadio(name) {
    var checked = form.querySelector('input[name="' + name + '"]:checked');
    return checked ? checked.value : '';
  }

  function isDepVisible(dep) {
    if (!dep) return true;
    switch (dep) {
      case 'llms-summary':
        return isChecked('llmsOptions[]', 'enableLlmsTxt');
      case 'llms-full':
        return isChecked('llmsOptions[]', 'enableLlmsFullTxt');
      case 'llms-any':
        return isChecked('llmsOptions[]', 'enableLlmsTxt') || isChecked('llmsOptions[]', 'enableLlmsFullTxt');
      case 'indexnow':
        return isChecked('indexNowOptions[]', 'enableIndexNow');
      case 'cache':
        return isChecked('cacheOptions[]', 'enableCache');
      default:
        return true;
    }
  }

  var activeTab = 'overview';
  var submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
  var submitRow = form.querySelector('.typecho-option-submit') || (submitBtn ? submitBtn.closest('.typecho-option') : null);

  function renderState() {
    tabButtons.forEach(function (btn) {
      var active = btn.getAttribute('data-sm-tab-btn') === activeTab;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });

    var isSingleMode = currentRadio('sitemapMode') === 'single';

    tabItems.forEach(function (el) {
      var tab = el.getAttribute('data-sm-tab');
      var dep = el.getAttribute('data-sm-dep');
      var visible = tab === activeTab && isDepVisible(dep);
      el.classList.toggle('sm-hidden', !visible);
      if (dep === 'mode-not-single') {
        el.classList.toggle('sm-dimmed', isSingleMode);
      }
    });

    if (submitRow) {
      submitRow.classList.toggle('sm-hidden', activeTab === 'overview');
    }
  }

  function switchTab(tabId, persist) {
    var exists = tabButtons.some(function (b) { return b.getAttribute('data-sm-tab-btn') === tabId; });
    activeTab = exists ? tabId : 'overview';
    if (persist) {
      try { sessionStorage.setItem(STORAGE_KEY, activeTab); } catch (e) {}
    }
    renderState();
  }

  tabButtons.forEach(function (btn) {
    btn.addEventListener('click', function () {
      switchTab(btn.getAttribute('data-sm-tab-btn'), true);
    });
  });

  form.addEventListener('change', function (ev) {
    if (ev.target && ev.target.tagName === 'INPUT') {
      renderState();
    }
  });

  // Add random IndexNow key generator beside indexNowKey input.
  var keyInput = form.querySelector('input[name="indexNowKey"]');
  if (keyInput && window.crypto && window.crypto.getRandomValues) {
    var tools = document.createElement('div');
    tools.className = 'sm-key-tools';
    var genBtn = document.createElement('button');
    genBtn.type = 'button';
    genBtn.className = 'sm-mini-btn';
    genBtn.textContent = '生成随机 Key';
    genBtn.addEventListener('click', function () {
      var bytes = new Uint8Array(16);
      window.crypto.getRandomValues(bytes);
      var hex = Array.prototype.map.call(bytes, function (b) {
        return ('0' + b.toString(16)).slice(-2);
      }).join('');
      keyInput.value = hex;
      var oldText = genBtn.textContent;
      genBtn.textContent = '已生成，请保存设置';
      setTimeout(function () { genBtn.textContent = oldText; }, 1800);
    });
    tools.appendChild(genBtn);
    keyInput.insertAdjacentElement('afterend', tools);
  }

  // Copy buttons for endpoints & robots.txt snippet.
  form.addEventListener('click', function (ev) {
    var btn = ev.target.closest('[data-sm-copy]');
    if (!btn) return;
    var text = btn.getAttribute('data-sm-copy') || '';
    var done = function () {
      var orig = btn.textContent;
      btn.textContent = '已复制';
      setTimeout(function () { btn.textContent = orig; }, 1400);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () {});
    } else {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); done(); } catch (e) {}
      document.body.removeChild(ta);
    }
  });

  // Restore tab from hash (#tab-xxx) or sessionStorage.
  var initial = 'overview';
  var hashMatch = (window.location.hash || '').match(/^#tab-([a-z]+)$/);
  if (hashMatch) {
    initial = hashMatch[1];
  } else {
    try {
      var saved = sessionStorage.getItem(STORAGE_KEY);
      if (saved) initial = saved;
    } catch (e) {}
  }
  switchTab(initial, false);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
</script>
JS;

        $layout = new Layout('div');
        $layout->html($js);
        return $layout;
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
