<?php

declare(strict_types=1);

namespace SymPress\NginxCache\Admin;

use SymPress\NginxCache\Settings\WordPressCacheSettings;

final readonly class CacheMetricsPanel
{
    public function enqueueStyles(): void
    {
        wp_enqueue_style('sympress-nginx-cache-simple', plugins_url('Resources/assets/cache-simple.css', dirname(__DIR__, 2) . '/ns-nginx-cache.php'), [], (string) filemtime(__DIR__ . '/../../Resources/assets/cache-simple.css'));
        wp_enqueue_style(
            'sympress-nginx-cache-metrics',
            plugins_url('Resources/assets/cache-metrics.css', dirname(__DIR__, 2) . '/ns-nginx-cache.php'),
            [],
            (string) filemtime(__DIR__ . '/../../Resources/assets/cache-metrics.css'),
        );
    }

    /** @param array<string, mixed> $metrics */
    public function render(array $metrics): void
    {
        $requests = max(0, (int) ($metrics['requests'] ?? 0));
        $hits = min($requests, max(0, (int) ($metrics['hits'] ?? 0)));
        $hasData = $requests > 0 && is_numeric($metrics['hit_rate'] ?? null);
        $hitRate = $hasData ? max(0.0, min(100.0, (float) $metrics['hit_rate'])) : null;
        $smallSample = $hasData && !empty($metrics['small_sample']);
        $sampled = !empty($metrics['sampled']);
        $coverageGap = !empty($metrics['coverage_gap']);
        $measuredAt = (int) ($metrics['measured_at'] ?? time());
        $windowMinutes = max(1, (int) ceil((int) ($metrics['window_seconds'] ?? 3600) / 60));
        $states = is_array($metrics['states'] ?? null) ? $metrics['states'] : [];
        $emptyDescription = match ($metrics['log_state'] ?? 'unavailable') {
            'no_requests' => __('No cacheable requests were recorded in this period.', WordPressCacheSettings::TEXT_DOMAIN),
            'missing' => __('The Nginx metrics log is missing. Install the metrics part of the generated Nginx config to measure the hit rate.', WordPressCacheSettings::TEXT_DOMAIN),
            'unreadable' => __('The Nginx metrics log cannot be read. Check its path and file permissions on the server.', WordPressCacheSettings::TEXT_DOMAIN),
            default => __('No measurements available. Check the metrics part of the generated Nginx config.', WordPressCacheSettings::TEXT_DOMAIN),
        };
        ?>
        <section class="sympress-cache-performance" aria-labelledby="sympress-cache-performance-title">
            <div class="sympress-performance-heading">
                <h2 id="sympress-cache-performance-title"><?php echo esc_html__('HTTP hit rate', WordPressCacheSettings::TEXT_DOMAIN); ?></h2>
                <span class="sympress-performance-window"><?php echo esc_html(sprintf(__('Last %s minutes', WordPressCacheSettings::TEXT_DOMAIN), number_format_i18n($windowMinutes))); ?></span>
            </div>
            <p class="sympress-performance-window"><?php echo esc_html__('Counts single HTTP requests, not different pages or visitors. Repeated requests, bots and preloading are included; older requests drop out continuously.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
            <div class="sympress-performance-result">
                <strong class="sympress-performance-rate" data-sympress-hit-rate><?php echo esc_html($hitRate !== null ? number_format_i18n($hitRate, 1) . ' %' : '—'); ?></strong>
                <p><?php echo esc_html($hasData ? sprintf(__('%1$s of %2$s requests from cache', WordPressCacheSettings::TEXT_DOMAIN), number_format_i18n($hits), number_format_i18n($requests)) : (($metrics['log_state'] ?? '') === 'no_requests' ? __('No requests in this period', WordPressCacheSettings::TEXT_DOMAIN) : __('No measurements available', WordPressCacheSettings::TEXT_DOMAIN))); ?></p>
            </div>
            <?php if ($hitRate !== null) : ?>
                <div class="sympress-performance-bar" aria-hidden="true">
                    <span class="sympress-performance-bar__hit" style="width: <?php echo esc_attr((string) $hitRate); ?>%"></span>
                    <span class="sympress-performance-bar__fresh" style="width: <?php echo esc_attr((string) (100 - $hitRate)); ?>%"></span>
                </div>
                <div class="sympress-performance-totals">
                    <span><i class="sympress-performance-dot" aria-hidden="true"></i><strong data-sympress-cache-hits><?php echo esc_html(number_format_i18n($hits)); ?></strong> <?php echo esc_html__('from cache', WordPressCacheSettings::TEXT_DOMAIN); ?></span>
                    <span><i class="sympress-performance-dot sympress-performance-dot--fresh" aria-hidden="true"></i><strong data-sympress-cache-fresh><?php echo esc_html(number_format_i18n($requests - $hits)); ?></strong> <?php echo esc_html__('newly requested', WordPressCacheSettings::TEXT_DOMAIN); ?></span>
                </div>
            <?php else : ?>
                <p class="sympress-performance-empty"><?php echo esc_html($emptyDescription); ?></p>
            <?php endif; ?>
            <div class="sympress-performance-meta">
                <?php if ($hasData) : ?>
                    <span class="<?php echo esc_attr($smallSample ? 'sympress-performance-note' : 'sympress-performance-count'); ?>"><?php echo esc_html(sprintf($smallSample ? __('Little data · %s requests', WordPressCacheSettings::TEXT_DOMAIN) : __('%s requests', WordPressCacheSettings::TEXT_DOMAIN), number_format_i18n($requests))); ?></span>
                <?php endif; ?>
                <?php if ($sampled) : ?>
                    <span class="sympress-performance-note"><?php echo esc_html__('Limited sample', WordPressCacheSettings::TEXT_DOMAIN); ?></span>
                <?php endif; ?>
                <?php if ($coverageGap) : ?>
                    <span class="sympress-performance-note" data-sympress-coverage-gap><?php echo esc_html__('Period incomplete', WordPressCacheSettings::TEXT_DOMAIN); ?></span>
                <?php endif; ?>
                <span><?php echo esc_html__('As of', WordPressCacheSettings::TEXT_DOMAIN); ?> <time datetime="<?php echo esc_attr((string) wp_date('c', $measuredAt)); ?>"><?php echo esc_html((string) wp_date('H:i', $measuredAt)); ?></time></span>
            </div>
            <details class="sympress-performance-details" data-sympress-metric-details>
                <summary><?php echo esc_html__('Details and counting method', WordPressCacheSettings::TEXT_DOMAIN); ?></summary>
                <?php if ($hasData) : ?>
                    <dl class="sympress-performance-states">
                        <?php foreach (['HIT', 'MISS', 'EXPIRED', 'STALE', 'UPDATING', 'REVALIDATED'] as $state) : ?>
                            <div><dt><?php echo esc_html($state); ?></dt><dd><?php echo esc_html(number_format_i18n(max(0, (int) ($states[$state] ?? 0)))); ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                <?php endif; ?>
                <p><?php echo esc_html__('HIT, STALE, UPDATING and REVALIDATED count as cache hits. MISS and EXPIRED need a new response.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
                <p><?php echo esc_html__('BYPASS, admin and logged-in requests are excluded. Preload requests are included.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
                <?php if ($smallSample) : ?>
                    <p><?php echo esc_html__('Fewer than 100 requests: a single MISS changes the rate noticeably.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
                <?php endif; ?>
                <?php if ($coverageGap) : ?>
                    <p><?php echo esc_html__('A rotated metrics log for this period cannot be read, for example because it is already compressed. Requests and rate do not cover the full period.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
                <?php endif; ?>
                <?php if ($sampled) : ?>
                    <p><?php echo esc_html__('The rate is based on a limited part of the metrics log. Further requests in this period may be missing.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
                <?php endif; ?>
                <p><?php echo esc_html(sprintf(__('Updated when the page is reloaded · Period: last %s minutes.', WordPressCacheSettings::TEXT_DOMAIN), number_format_i18n($windowMinutes))); ?></p>
            </details>
        </section>
        <?php
    }
}
