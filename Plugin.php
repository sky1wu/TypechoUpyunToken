<?php

namespace TypechoPlugin\TypechoUpyunToken;

use Typecho\Plugin\PluginInterface;
use Typecho\Plugin as TypechoPluginManager;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Hidden;
use Typecho\Widget\Helper\Form\Element\Password;
use Typecho\Widget\Helper\Form\Element\Text;
use Typecho\Widget\Helper\Form\Element\Textarea;
use Widget\Options;

/**
 * 为又拍云 CDN 图片资源自动追加 Token 防盗链参数。
 *
 * @package TypechoUpyunToken
 * @author Sky1Wu
 * @version 1.0.0
 * @link https://help.upyun.com/knowledge-base/cdn-token-limite/
 */
class Plugin implements PluginInterface
{
    private const IMAGE_EXTENSIONS = 'jpg|jpeg|png|gif|webp|avif|svg|bmp|ico';

    private static ?int $bufferLevel = null;

    public static function activate()
    {
        TypechoPluginManager::factory('index.php')->begin = [self::class, 'beginBuffer'];
        TypechoPluginManager::factory('index.php')->end = [self::class, 'endBuffer'];

        return _t('TypechoUpyunToken 已启用，请配置又拍云 CDN 域名、Token 密钥和有效期。');
    }

    public static function deactivate()
    {
        if (self::$bufferLevel !== null && ob_get_level() >= self::$bufferLevel) {
            ob_end_flush();
            self::$bufferLevel = null;
        }

        return _t('TypechoUpyunToken 已禁用。');
    }

    public static function config(Form $form)
    {
        $domains = new Textarea(
            'domains',
            null,
            '',
            _t('又拍云 CDN 域名白名单'),
            _t('支持一行一个或用逗号分隔，例如：images.example.com。只会为这些域名下的图片链接追加 Token。')
        );
        $form->addInput($domains);

        $secret = new Password(
            'secret',
            null,
            '',
            _t('Token 密钥'),
            _t('需要与又拍云 CDN 控制台 Token 防盗链中配置的密钥一致。')
        );
        $form->addInput($secret);

        $ttl = new Text(
            'ttl',
            null,
            '600',
            _t('Token 有效期（秒）'),
            _t('默认 600 秒。生成的 _upt 参数会在当前时间基础上加上该有效期。')
        );
        $form->addInput($ttl->addRule('isInteger', _t('Token 有效期必须是整数')));

        $scheme = new Hidden('scheme', null, 'https');
        $form->addInput($scheme);
    }

    public static function personalConfig(Form $form)
    {
    }

    public static function beginBuffer(): void
    {
        if (self::$bufferLevel !== null) {
            return;
        }

        ob_start();
        self::$bufferLevel = ob_get_level();
    }

    public static function endBuffer(): void
    {
        if (self::$bufferLevel === null || ob_get_level() < self::$bufferLevel) {
            return;
        }

        $html = ob_get_clean();
        self::$bufferLevel = null;

        echo self::filterOutput($html);
    }

    public static function filterOutput(string $html): string
    {
        $settings = self::loadSettings();

        return self::transformHtml($html, $settings);
    }

    /**
     * 公开此方法是为了让 CLI 测试和未来的定制调用可以复用同一套改写逻辑。
     *
     * @param array{domains?: string|array<int, string>, secret?: string, ttl?: int|string, scheme?: string} $settings
     */
    public static function transformHtml(string $html, array $settings, ?int $now = null): string
    {
        $domains = self::normalizeDomains($settings['domains'] ?? []);
        $secret = trim((string) ($settings['secret'] ?? ''));
        $ttl = max(1, (int) ($settings['ttl'] ?? 600));
        $scheme = self::normalizeScheme((string) ($settings['scheme'] ?? 'https'));

        if ($html === '' || $domains === [] || $secret === '') {
            return $html;
        }

        $quotedDomains = array_map(static fn(string $domain): string => preg_quote($domain, '~'), $domains);
        $domainPattern = '(?:' . implode('|', $quotedDomains) . ')';
        $extensions = self::IMAGE_EXTENSIONS;

        $pattern = '~(?<![A-Za-z0-9@._/-])(?:(https?:)?//)?(' . $domainPattern . ')(/[^\\s"\'<>(),]+?\\.(' . $extensions . ')(?:\\?[^\\s"\'<>(),]*)?)~i';
        $expiresAt = ($now ?? time()) + $ttl;

        return preg_replace_callback(
            $pattern,
            static function (array $matches) use ($secret, $scheme, $expiresAt): string {
                return self::signUrl($scheme, $matches[2], $matches[3], $secret, $expiresAt);
            },
            $html
        ) ?? $html;
    }

    public static function signUrl(string $scheme, string $domain, string $pathAndQuery, string $secret, int $expiresAt): string
    {
        $parts = parse_url('https://' . $domain . $pathAndQuery);
        if ($parts === false || empty($parts['path'])) {
            return $scheme . '://' . $domain . $pathAndQuery;
        }

        $path = $parts['path'];
        $query = self::removeTokenFromQuery($parts['query'] ?? '');
        $signature = substr(md5($secret . '&' . $expiresAt . '&' . $path), 12, 8);
        $token = $signature . $expiresAt;
        $separator = $query === '' ? '?' : '&';

        return $scheme . '://' . $domain . $path . ($query === '' ? '' : '?' . $query) . $separator . '_upt=' . $token;
    }

    /**
     * @return array<int, string>
     */
    private static function normalizeDomains(string|array $domains): array
    {
        if (is_array($domains)) {
            $items = $domains;
        } else {
            $items = preg_split('/[,\r\n]+/', $domains) ?: [];
        }

        $normalized = [];
        foreach ($items as $domain) {
            $domain = strtolower(trim((string) $domain));
            $domain = preg_replace('~^https?://~i', '', $domain) ?? $domain;
            $domain = preg_replace('~/.*$~', '', $domain) ?? $domain;

            if ($domain !== '') {
                $normalized[$domain] = $domain;
            }
        }

        return array_values($normalized);
    }

    private static function normalizeScheme(string $scheme): string
    {
        return strtolower($scheme) === 'http' ? 'http' : 'https';
    }

    private static function removeTokenFromQuery(string $query): string
    {
        if ($query === '') {
            return '';
        }

        $parts = [];
        foreach (explode('&', $query) as $part) {
            if ($part === '') {
                continue;
            }

            $name = explode('=', $part, 2)[0];
            if (rawurldecode($name) === '_upt') {
                continue;
            }

            $parts[] = $part;
        }

        return implode('&', $parts);
    }

    /**
     * @return array{domains: string, secret: string, ttl: int, scheme: string}
     */
    private static function loadSettings(): array
    {
        try {
            $options = Options::alloc();
            $plugin = $options->plugin('TypechoUpyunToken');

            return [
                'domains' => (string) ($plugin->domains ?? ''),
                'secret' => (string) ($plugin->secret ?? ''),
                'ttl' => (int) ($plugin->ttl ?? 600),
                'scheme' => (string) ($plugin->scheme ?? 'https'),
            ];
        } catch (\Throwable) {
            return [
                'domains' => '',
                'secret' => '',
                'ttl' => 600,
                'scheme' => 'https',
            ];
        }
    }
}
