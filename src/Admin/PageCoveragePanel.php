<?php

declare(strict_types=1);

namespace SymPress\NginxCache\Admin;

use SymPress\NginxCache\Inspection\PageCoverageInspector;
use SymPress\NginxCache\Settings\WordPressCacheSettings;

final readonly class PageCoveragePanel
{
    /** @param array<string, mixed> $coverage */
    public function render(array $coverage): void
    {
        $count = static fn (string $key): int => max(0, (int) ($coverage[$key] ?? 0));
        $available = ($coverage['state'] ?? 'unavailable') === 'ok';
        [$total, $checked, $cached, $expired, $missing, $excluded, $unknown] = array_map($count, ['total', 'checked', 'cached', 'expired', 'missing', 'excluded', 'unknown']);
        // Excluded and undeterminable pages are reported separately, never as missing coverage.
        $cacheable = $cached + $expired + $missing;
        $rate = $available && $cacheable > 0 ? 100.0 * $cached / $cacheable : null;
        $limited = $available && $checked < $total;
        $measuredAt = (int) ($coverage['measured_at'] ?? time());
        ?>
        <section class="sympress-cache-performance" aria-labelledby="sympress-cache-coverage-title" data-sympress-page-coverage>
            <div class="sympress-performance-heading">
                <h2 id="sympress-cache-coverage-title"><?php echo esc_html__('Cache coverage', WordPressCacheSettings::TEXT_DOMAIN); ?></h2>
                <span class="sympress-performance-window"><?php echo esc_html__('Public pages', WordPressCacheSettings::TEXT_DOMAIN); ?></span>
            </div>
            <div class="sympress-performance-result">
                <strong class="sympress-performance-rate" data-sympress-coverage-rate><?php echo esc_html($rate !== null ? number_format_i18n($rate, 1) . ' %' : '—'); ?></strong>
                <p><?php echo esc_html($available ? sprintf(__('%1$s of %2$s cacheable pages in the cache', WordPressCacheSettings::TEXT_DOMAIN), number_format_i18n($cached), number_format_i18n($cacheable)) : __('Cache coverage cannot be determined', WordPressCacheSettings::TEXT_DOMAIN)); ?></p>
            </div>
            <?php if ($rate !== null) : ?>
                <div class="sympress-performance-bar" aria-hidden="true">
                    <span class="sympress-performance-bar__hit" style="width: <?php echo esc_attr((string) $rate); ?>%"></span>
                    <span class="sympress-performance-bar__fresh" style="width: <?php echo esc_attr((string) (100 - $rate)); ?>%"></span>
                </div>
            <?php endif; ?>
            <?php if ($available) : ?>
                <dl class="sympress-performance-states" data-sympress-coverage-counts>
                    <?php foreach ([__('Public pages', WordPressCacheSettings::TEXT_DOMAIN) => $total, __('In the cache', WordPressCacheSettings::TEXT_DOMAIN) => $cached, __('Expired', WordPressCacheSettings::TEXT_DOMAIN) => $expired, __('Not in the cache', WordPressCacheSettings::TEXT_DOMAIN) => $missing, __('Excluded by rule', WordPressCacheSettings::TEXT_DOMAIN) => $excluded, __('Unknown', WordPressCacheSettings::TEXT_DOMAIN) => $unknown] as $label => $value) : ?>
                        <div><dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html(number_format_i18n($value)); ?></dd></div>
                    <?php endforeach; ?>
                </dl>
            <?php else : ?>
                <p class="sympress-performance-empty"><?php echo esc_html__('There is no readable local cache folder, or the cache is stored elsewhere. It is unknown which pages are cached.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
            <?php endif; ?>
            <div class="sympress-performance-meta">
                <?php if ($limited) : ?>
                    <span class="sympress-performance-note"><?php echo esc_html(sprintf(__('Limited check · %1$s of %2$s pages checked', WordPressCacheSettings::TEXT_DOMAIN), number_format_i18n($checked), number_format_i18n($total))); ?></span>
                <?php endif; ?>
                <span><?php echo esc_html__('As of', WordPressCacheSettings::TEXT_DOMAIN); ?> <time datetime="<?php echo esc_attr((string) wp_date('c', $measuredAt)); ?>"><?php echo esc_html((string) wp_date('H:i', $measuredAt)); ?></time></span>
            </div>
            <details class="sympress-performance-details">
                <summary><?php echo esc_html__('What is counted', WordPressCacheSettings::TEXT_DOMAIN); ?></summary>
                <p><?php echo esc_html__('Counted per URL: the homepage and published content of public post types. Every language version is a separate URL. Archives, pagination and feeds are not included.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
                <p><?php echo esc_html__('Several cache files or key variants of the same URL count as one page.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
                <p><?php echo esc_html__('Expired: the cache file exists but is out of date; Nginx renews it on the next visit. Excluded by rule: the URL is deliberately never cached and does not count as missing. Unknown: the cache file exists but cannot be read.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
                <p><?php echo esc_html(sprintf(__('Reloading checks the cache files on disk without requesting, purging or preloading pages. Up to %s recently changed items are checked.', WordPressCacheSettings::TEXT_DOMAIN), number_format_i18n(PageCoverageInspector::LIMIT))); ?></p>
            </details>
        </section>
        <?php
    }
}
