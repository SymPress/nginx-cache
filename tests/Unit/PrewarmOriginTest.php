<?php

declare(strict_types=1);

namespace SymPress\NginxCache\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use SymPress\NginxCache\Purge\Prewarmer;
use SymPress\NginxCache\Purge\SitemapUrlProvider;
use SymPress\NginxCache\Security\UrlPolicy;
use SymPress\NginxCache\Settings\CompatibilitySettings;
use SymPress\NginxCache\Settings\WordPressCacheSettings;
use SymPress\NginxCache\Time\CacheClock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class PrewarmOriginTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testInternalOriginCarriesThePublicHostForPagesRedirectsAndSitemaps(): void
    {
        require_once __DIR__ . '/PurgeUrlCollectorTest.php'; // Defines home_url().
        define('SYMPRESS_NGINX_CACHE_PREWARM_ORIGIN', 'http://127.0.0.1:8080');
        $calls = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$calls): MockResponse {
            $calls[] = $url;
            self::assertContains('Host: example.test', $options['headers']);
            self::assertContains('X-Forwarded-Proto: https', $options['headers']);
            return match ((string) parse_url($url, PHP_URL_PATH)) {
                '/old/' => new MockResponse('', ['http_code' => 301, 'response_headers' => ['Location: https://example.test/new/?a=1']]),
                '/wp-sitemap.xml' => new MockResponse('<urlset><url><loc>https://example.test/a/</loc></url><url><loc>http://127.0.0.1:8080/b/</loc></url></urlset>'),
                default => new MockResponse('<html></html>'),
            };
        });
        $settings = new WordPressCacheSettings('/fixture');
        $policy = new UrlPolicy();
        $clock = new CacheClock(new MockClock());

        $result = (new Prewarmer($http, $settings, $policy, $clock))->warmUrls(['https://example.test/old/', 'https://foreign.test/', 'http://127.0.0.1:8080/']);
        self::assertSame(['https://example.test/old/' => 200], $result->responses);
        self::assertSame(['urls' => ['https://example.test/a/'], 'errors' => []], (new SitemapUrlProvider($http, new CompatibilitySettings($settings), $policy, $clock))->discover(5));
        self::assertSame(['http://127.0.0.1:8080/old/', 'http://127.0.0.1:8080/new/?a=1', 'http://127.0.0.1:8080/wp-sitemap.xml'], $calls);
    }

    #[RunInSeparateProcess]
    #[DataProvider('invalidOrigins')]
    public function testInvalidOriginKeepsThePublicUrl(string $origin): void
    {
        define('SYMPRESS_NGINX_CACHE_PREWARM_ORIGIN', $origin);
        self::assertSame(['https://example.test/a/', []], (new UrlPolicy())->prewarmRequest('https://example.test/a/'));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidOrigins(): iterable
    {
        yield 'credentials' => ['http://user:pass@127.0.0.1'];
        yield 'path' => ['http://127.0.0.1/private'];
        yield 'scheme' => ['ftp://127.0.0.1'];
        yield 'line break' => ["http://127.0.0.1\n"];
    }

    public function testWithoutConstantThePublicUrlIsRequested(): void
    {
        self::assertSame(['https://example.test/a/', []], (new UrlPolicy())->prewarmRequest('https://example.test/a/'));
    }
}
