<?php

declare(strict_types=1);

use SymPress\Kernel\Hook\HookCompilerPass;
use SymPress\Kernel\Hook\HookLoader;
use SymPress\NginxCache\Admin\SettingsPage;
use SymPress\NginxCache\Hook\SurrogateTagSubscriber;
use SymPress\NginxCache\Purge\CacheManager;
use SymPress\NginxCache\Purge\PurgeSideEffectProcessor;
use SymPress\NginxCache\Purge\PurgeUrlCollector;
use SymPress\NginxCache\Purge\SitemapUrlProvider;
use SymPress\NginxCache\Settings\CachePolicy;
use SymPress\NginxCache\Settings\CompatibilitySettings;
use SymPress\NginxCache\Settings\WordPressCacheSettings;
use SymPress\NginxCache\Support\MutationLockUnavailable;
use SymPress\NginxCache\Surrogate\TagIndexRepository;
use SymPress\NginxCache\Value\PurgeRequest;
use SymPress\NginxCache\Value\PurgeResult;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

// Exercise the consumer's real compiled service graph and hook compiler in WordPress.
$container = new ContainerBuilder();
(new YamlFileLoader($container, new FileLocator(dirname(__DIR__, 2) . '/Resources/config')))->load('services.yaml');
$container->register(HookLoader::class, HookLoader::class)->setPublic(true);
$container->addCompilerPass(new HookCompilerPass());
foreach ([CacheManager::class, PurgeUrlCollector::class, CompatibilitySettings::class, SettingsPage::class, SurrogateTagSubscriber::class] as $service) {
    $container->getDefinition($service)->setPublic(true);
}
$container->register(HttpClientInterface::class)->setSynthetic(true)->setPublic(true);
$container->compile();
$httpCalls = 0;
$container->set(HttpClientInterface::class, new MockHttpClient(static function () use (&$httpCalls): never {
    ++$httpCalls;
    throw new RuntimeException('Unexpected consumer HTTP request.');
}));
$container->get(HookLoader::class)->register();
check(has_filter('plugin_action_links_ns-nginx-cache/ns-nginx-cache.php') !== false, 'compiled kernel registers settings links for the new plugin basename');
check(str_contains(implode('', apply_filters('plugin_action_links_ns-nginx-cache/ns-nginx-cache.php', [])), 'page=sympress-nginx-cache'), 'plugin-list settings link opens the existing settings page');
require __DIR__ . '/plugin-identity-checks.php';
do_action('admin_init');
$registered = get_registered_settings();
check(isset($registered[CompatibilitySettings::PREFIX . 'purge_backend'], $registered[CompatibilitySettings::PREFIX . 'prewarm_sitemap'], $registered[CompatibilitySettings::REDIS_PASSWORD]), 'compiled kernel hooks register compatibility settings');
check(has_action('shutdown') !== false && has_action('wp_update_site') !== false, 'compiled kernel installs stamp and multisite hooks');

// Every preload setting is configured in exactly one place: the Preload tab.
wp_set_current_user(1);
ob_start();
$container->get(SettingsPage::class)->render();
$adminMarkup = (string) ob_get_clean();
$adminDocument = new DOMDocument();
@$adminDocument->loadHTML($adminMarkup);
$adminXpath = new DOMXPath($adminDocument);
foreach ([WordPressCacheSettings::OPTION_PREWARM_ENABLED, WordPressCacheSettings::OPTION_PREWARM_URLS, CompatibilitySettings::PREFIX . 'prewarm_sitemap', CompatibilitySettings::PREFIX . 'prewarm_sitemap_url', CompatibilitySettings::PREFIX . 'prewarm_affected_only', CachePolicy::RETENTION_OPTION] as $preloadOption) {
    $preloadFields = $adminXpath->query(sprintf('//*[@name="%s"]', $preloadOption))->length;
    check($preloadFields > 0 && $preloadFields === $adminXpath->query(sprintf('//section[@data-sympress-panel="preload"]//*[@name="%s"]', $preloadOption))->length, 'preload setting is only rendered in the Preload tab: ' . $preloadOption);
}
check($adminXpath->query('//section[@data-sympress-panel="dashboard"]//*[@data-sympress-tab-jump="preload"]')->length === 1, 'dashboard links to the central preload configuration');

// Issue #73: the follow-up notice names the queue state and the recorded sitemap failure.
$followUpNotice = static function (string $state) use ($container): string {
    update_option(PurgeSideEffectProcessor::HEALTH_OPTION, $state);
    ob_start();
    $container->get(SettingsPage::class)->renderAdminNotice();
    return (string) ob_get_clean();
};
check(str_contains($followUpNotice('exhausted'), '(exhausted)') && !str_contains($followUpNotice('exhausted'), 'sitemap'), 'follow-up notice names the queue state and no sitemap failure when none is recorded');
update_option(SitemapUrlProvider::FAILURE_OPTION, ['failed_at' => 1, 'errors' => [home_url('/wp-sitemap.xml') . ': Sitemap HTTP 401.']]);
check(str_contains($followUpNotice('exhausted'), 'Sitemap HTTP 401.'), 'exhausted follow-up notice shows the recorded sitemap failure');
check(!str_contains($followUpNotice('storage-error'), 'Sitemap HTTP 401.'), 'storage failure notice does not blame the sitemap');
delete_option(SitemapUrlProvider::FAILURE_OPTION);
delete_option(PurgeSideEffectProcessor::HEALTH_OPTION);

// Every admin page renders the notice; without the capability it must not read the queue.
$queueReads = 0;
$countQueueReads = static function (string $query) use (&$queueReads): string {
    $queueReads += str_contains(stripslashes($query), 'sympress_nginx_cache_queue') ? 1 : 0;
    return $query;
};
add_filter('query', $countQueueReads);
wp_set_current_user(0);
$container->get(SettingsPage::class)->renderAdminNotice();
check($queueReads === 0, 'admin notice reads no purge queue without the capability');
wp_set_current_user(1);
$container->get(SettingsPage::class)->renderAdminNotice();
check($queueReads > 0, 'admin notice still reads the purge queue for administrators');
remove_filter('query', $countQueueReads);

// Another process holds the tag index lock while this purge succeeds.
$lockedPurgePath = sys_get_temp_dir() . '/sympress-nginx-locked-index-' . bin2hex(random_bytes(6));
$useLockedPurgePath = static fn (): string => $lockedPurgePath;
add_filter('sympress_nginx_cache_path', $useLockedPurgePath);
$mainDatabase = $GLOBALS['wpdb'];
$otherDatabase = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$otherDatabase->set_prefix($mainDatabase->base_prefix);
$GLOBALS['wpdb'] = $otherDatabase;
try {
    $lockedPurge = testMutex()->synchronized(TagIndexRepository::LEGACY_OPTION, static function () use ($container, $mainDatabase): PurgeResult {
        $GLOBALS['wpdb'] = $mainDatabase;
        return $container->get(CacheManager::class)->purgeConfiguredPath(PurgeRequest::full());
    });
} catch (MutationLockUnavailable) {
    $lockedPurge = null;
} finally {
    $GLOBALS['wpdb'] = $mainDatabase;
    remove_filter('sympress_nginx_cache_path', $useLockedPurgePath);
    (new Filesystem())->remove($lockedPurgePath);
}
check($lockedPurge?->successful === true, 'a locked tag index does not turn a finished purge into a failure');

// With WordPress in a subdirectory, REQUEST_URI already carries the home path.
$subdirectoryHome = static fn (): string => 'https://example.test:8443/blog';
add_filter('pre_option_home', $subdirectoryHome);
$previousUri = $_SERVER['REQUEST_URI'] ?? null;
$_SERVER['REQUEST_URI'] = '/blog/article/?page=2';
$indexedUrl = (new ReflectionMethod(SurrogateTagSubscriber::class, 'currentUrl'))->invoke($container->get(SurrogateTagSubscriber::class));
check($indexedUrl === 'https://example.test:8443/blog/article/?page=2', 'tag index stores the requested URL of a subdirectory install');
$_SERVER['REQUEST_URI'] = $previousUri;
remove_filter('pre_option_home', $subdirectoryHome);

update_option(CompatibilitySettings::PREFIX . 'purge_backend', 'redis');
$dryResult = $container->get(CacheManager::class)->purgeConfiguredPath(PurgeRequest::full(dryRun: true, prewarm: true));
check($dryResult->successful && $dryResult->dryRun && $dryResult->path === 'redis' && $httpCalls === 0, 'Redis dry run through compiled manager needs no filesystem, Redis or HTTP');
delete_option(CompatibilitySettings::PREFIX . 'purge_backend');

$postId = wp_insert_post(['post_title' => 'Purge rule fixture', 'post_status' => 'publish']);
$permalink = get_permalink($postId);
$commentId = wp_insert_comment(['comment_post_ID' => $postId, 'comment_content' => 'Fixture comment', 'comment_approved' => 1]);
$collectorWithRules = $container->get(PurgeUrlCollector::class);
update_option(CompatibilitySettings::PREFIX . 'purge_home_edit', 0);
update_option(CompatibilitySettings::PREFIX . 'purge_archive_edit', 0);
$ruleUrls = $collectorWithRules->collect('save_post', [$postId, get_post($postId)]);
check(in_array($permalink, $ruleUrls, true) && !in_array(home_url('/'), $ruleUrls, true) && !in_array(home_url('/wp-sitemap.xml'), $ruleUrls, true), 'real post edit obeys homepage and archive exclusions');
check($collectorWithRules->collectTags('save_post', [$postId]) === [], 'limited rules prevent tag expansion from purging excluded scopes');
update_option(CompatibilitySettings::PREFIX . 'purge_page_comment_delete', 0);
$commentUrls = $collectorWithRules->collect('transition_comment_status', ['trash', 'approved', get_comment($commentId)]);
check(!in_array($permalink, $commentUrls, true) && in_array(home_url('/'), $commentUrls, true), 'real comment transition uses comment-delete rules instead of post-edit rules');
check($collectorWithRules->collect('comment_post', [$commentId, 0]) === [], 'unapproved comments do not invalidate public pages');
foreach (['purge_home_edit', 'purge_archive_edit', 'purge_page_comment_delete'] as $name) {
    delete_option(CompatibilitySettings::PREFIX . $name);
}

// Remove only the hooks registered by this disposable consumer; later harness cleanup remains isolated.
foreach ($container->getDefinition(HookLoader::class)->getArgument(1) as $hook) {
    remove_all_filters($hook['hook'], $hook['priority']);
}
