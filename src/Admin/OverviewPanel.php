<?php

declare(strict_types=1);

namespace SymPress\NginxCache\Admin;

use SymPress\NginxCache\Settings\WordPressCacheSettings;

/** Read-only setup summary and purge history; every setting is edited in its own section. */
final readonly class OverviewPanel
{
    private const int HISTORY_ROWS = 5;

    /**
     * @param list<array{string, string, string}> $setup Label, current value and the section that holds the setting.
     * @param list<array<string, mixed>> $history
     */
    public function render(array $setup, array $history): void
    {
        ?>
        <div class="sympress-dashboard-grid">
            <div class="sympress-card">
                <h3><?php echo esc_html__('Current setup', WordPressCacheSettings::TEXT_DOMAIN); ?></h3>
                <dl class="sympress-setup-list">
                    <?php foreach ($setup as [$label, $value, $section]) : ?>
                        <div>
                            <dt><?php echo esc_html($label); ?></dt>
                            <dd><?php echo esc_html($value); ?></dd>
                            <dd><a href="#<?php echo esc_attr($section); ?>"><?php echo esc_html__('Change', WordPressCacheSettings::TEXT_DOMAIN); ?><span class="screen-reader-text">: <?php echo esc_html($label); ?></span></a></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </div>
            <div class="sympress-card">
                <h3><?php echo esc_html__('Recent purges', WordPressCacheSettings::TEXT_DOMAIN); ?></h3>
                <?php if ($history === []) : ?>
                    <p><?php echo esc_html__('Nothing has been purged yet.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
                <?php else : ?>
                    <ul class="sympress-history-list">
                        <?php foreach (array_slice($history, 0, self::HISTORY_ROWS) as $entry) : ?>
                            <li>
                                <strong><?php echo esc_html($this->target($entry)); ?></strong>
                                <span class="<?php echo empty($entry['successful']) ? 'is-failed' : ''; ?>"><?php echo esc_html($this->result($entry)); ?></span>
                                <small><?php echo esc_html($this->time((int) ($entry['created_at'] ?? 0)) . ' · ' . $this->trigger($entry)); ?></small>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /** @param array<string, mixed> $entry */
    private function target(array $entry): string
    {
        $urls = count((array) ($entry['requested_urls'] ?? []));
        $target = ($entry['mode'] ?? '') === 'urls'
            ? sprintf(_n('%s address', '%s addresses', $urls, WordPressCacheSettings::TEXT_DOMAIN), number_format_i18n($urls))
            : __('Whole cache', WordPressCacheSettings::TEXT_DOMAIN);

        return empty($entry['dry_run']) ? $target : sprintf(__('%s (dry run)', WordPressCacheSettings::TEXT_DOMAIN), $target);
    }

    /** @param array<string, mixed> $entry */
    private function result(array $entry): string
    {
        if (empty($entry['successful'])) {
            return sprintf(__('Failed: %s', WordPressCacheSettings::TEXT_DOMAIN), (string) ($entry['message'] ?? ''));
        }
        $removed = (int) ($entry['removed_entries'] ?? 0);
        $text = empty($entry['dry_run'])
            ? _n('%s cache entry removed', '%s cache entries removed', $removed, WordPressCacheSettings::TEXT_DOMAIN)
            : _n('%s cache entry would be removed', '%s cache entries would be removed', $removed, WordPressCacheSettings::TEXT_DOMAIN);

        return sprintf($text, number_format_i18n($removed));
    }

    /** @param array<string, mixed> $entry */
    private function trigger(array $entry): string
    {
        $source = (string) ($entry['source'] ?? '');
        if (str_starts_with($source, 'admin-')) {
            $user = get_userdata((int) ($entry['actor']['id'] ?? 0));

            return $user === false
                ? __('Manually', WordPressCacheSettings::TEXT_DOMAIN)
                : sprintf(__('Manually by %s', WordPressCacheSettings::TEXT_DOMAIN), $user->display_name);
        }

        return match ($source) {
            'cli' => __('WP-CLI', WordPressCacheSettings::TEXT_DOMAIN),
            'rest' => __('REST API', WordPressCacheSettings::TEXT_DOMAIN),
            default => __('Automatically', WordPressCacheSettings::TEXT_DOMAIN),
        };
    }

    private function time(int $timestamp): string
    {
        return $timestamp > 0 ? (string) wp_date(get_option('date_format') . ' ' . get_option('time_format'), $timestamp) : '—';
    }
}
