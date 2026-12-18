<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Gravatar in tests: answers with $picture (PNG) or 404 and remembers the requested URLs
 * (static, because the client reboots the kernel between requests).
 */
final class FakeGravatarClient extends MockHttpClient
{
    public static ?string $picture = null;

    /** @var list<string> */
    public static array $urls = [];

    public function __construct()
    {
        parent::__construct(static function (string $method, string $url): MockResponse {
            self::$urls[] = $url;

            return null === self::$picture
                ? new MockResponse('', ['http_code' => 404])
                : new MockResponse(self::$picture, ['http_code' => 200, 'response_headers' => ['content-type' => 'image/png']]);
        });
    }

    /** @phpstan-impure */
    public static function lastUrl(): ?string
    {
        return [] === self::$urls ? null : self::$urls[array_key_last(self::$urls)];
    }

    public static function clear(): void
    {
        self::$picture = null;
        self::$urls = [];
    }
}
