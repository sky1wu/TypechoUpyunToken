<?php

namespace Typecho\Plugin {
    interface PluginInterface
    {
        public static function activate();
        public static function deactivate();
        public static function config(\Typecho\Widget\Helper\Form $form);
        public static function personalConfig(\Typecho\Widget\Helper\Form $form);
    }
}

namespace Typecho {
    class Plugin
    {
        public static function factory(string $name): object
        {
            return new class {
            };
        }
    }
}

namespace Typecho\Widget\Helper {
    class Form
    {
    }
}

namespace Typecho\Widget\Helper\Form\Element {
    class Hidden
    {
        public function __construct(...$args)
        {
        }
    }

    class Password
    {
        public function __construct(...$args)
        {
        }
    }

    class Text
    {
        public function __construct(...$args)
        {
        }

        public function addRule(...$args): self
        {
            return $this;
        }
    }

    class Textarea
    {
        public function __construct(...$args)
        {
        }
    }
}

namespace Widget {
    class Options
    {
        public static function alloc(): self
        {
            return new self();
        }

        public function plugin(string $name): object
        {
            return (object) [];
        }
    }
}

namespace {
    require __DIR__ . '/../Plugin.php';

    use TypechoPlugin\TypechoUpyunToken\Plugin;

    $settings = [
        'domains' => "images.example.com\ncdn.example.com",
        'secret' => 'secret',
        'ttl' => 600,
        'scheme' => 'https',
    ];
    $now = 1370000000;
    $expiresAt = $now + 600;

    $cases = [
        'bare url gets https and token' => [
            '<img src="images.example.com/a.jpg">',
            '~<img src="https://images\.example\.com/a\.jpg\?_upt=[a-f0-9]{8}' . $expiresAt . '">~',
        ],
        'query is preserved' => [
            '<img src="https://images.example.com/a.jpg?v=1">',
            '~<img src="https://images\.example\.com/a\.jpg\?v=1&_upt=[a-f0-9]{8}' . $expiresAt . '">~',
        ],
        'old token is replaced' => [
            '<img src="https://images.example.com/a.jpg?_upt=old&v=1">',
            '~<img src="https://images\.example\.com/a\.jpg\?v=1&_upt=[a-f0-9]{8}' . $expiresAt . '">~',
        ],
        'non-whitelisted domain is unchanged' => [
            '<img src="https://other.example.com/a.jpg">',
            '~^<img src="https://other\.example\.com/a\.jpg">$~',
        ],
        'non-image url is unchanged' => [
            '<a href="images.example.com/file.zip">zip</a>',
            '~^<a href="images\.example\.com/file\.zip">zip</a>$~',
        ],
        'srcset urls are signed' => [
            '<img srcset="images.example.com/a.jpg 1x, //cdn.example.com/b.webp 2x">',
            '~<img srcset="https://images\.example\.com/a\.jpg\?_upt=[a-f0-9]{8}' . $expiresAt . ' 1x, https://cdn\.example\.com/b\.webp\?_upt=[a-f0-9]{8}' . $expiresAt . ' 2x">~',
        ],
    ];

    foreach ($cases as $name => [$input, $expected]) {
        $actual = Plugin::transformHtml($input, $settings, $now);

        if (preg_match($expected, $actual) !== 1) {
            fwrite(STDERR, "Failed: {$name}\nExpected pattern: {$expected}\nActual: {$actual}\n");
            exit(1);
        }
    }

    $signed = Plugin::signUrl('https', 'test.example.com', '/dir/pic.jpg', 'secret', $expiresAt);
    $expectedToken = substr(md5('secret&' . $expiresAt . '&/dir/pic.jpg'), 12, 8) . $expiresAt;

    if ($signed !== 'https://test.example.com/dir/pic.jpg?_upt=' . $expectedToken) {
        fwrite(STDERR, "Failed: official algorithm shape\nActual: {$signed}\n");
        exit(1);
    }

    echo "All transform tests passed.\n";
}
