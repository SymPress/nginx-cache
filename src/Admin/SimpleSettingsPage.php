<?php

declare(strict_types=1);

namespace SymPress\NginxCache\Admin;

use SymPress\NginxCache\Settings\CachePresets;
use SymPress\NginxCache\Settings\OptionSource;
use SymPress\NginxCache\Settings\UiMode;
use SymPress\NginxCache\Settings\WordPressCacheSettings;
use SymPress\NginxCache\Value\CacheStatus;

final readonly class SimpleSettingsPage
{
    public function __construct(private WordPressCacheSettings $settings, private UiMode $mode, private CachePresets $presets, private OptionSource $options)
    {
    }

    /**
     * @param array<string, mixed> $diagnostics
     * @param array<string, string> $actions
     */
    public function render(CacheStatus $status, array $diagnostics, string $config, string $version, array $actions): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only allowlisted preset preview.
        $candidate = isset($_GET['preset-preview']) && is_string($_GET['preset-preview']) ? sanitize_key(wp_unslash($_GET['preset-preview'])) : '';
        $preview = in_array($candidate, ['small', 'standard', 'large'], true) ? $candidate : null;
        $metrics = is_array($diagnostics['metrics'] ?? null) ? $diagnostics['metrics'] : [];
        $coverage = is_array($diagnostics['coverage'] ?? null) ? $diagnostics['coverage'] : [];
        $worker = is_array($diagnostics['worker'] ?? null) ? $diagnostics['worker'] : [];
        $tagStats = is_array($diagnostics['tag_index'] ?? null) ? $diagnostics['tag_index'] : [];
        ?>
        <header class="sympress-product-bar">
            <div class="sympress-product-brand"><span class="sympress-product-logo" aria-hidden="true">N</span><h1>Nginx Cache</h1><span class="sympress-version"><?php echo esc_html('v' . $version); ?></span></div>
            <div class="sympress-product-actions"><a class="button" href="<?php echo esc_url($this->mode->toggleUrl()); ?>"><?php echo esc_html__('All settings', WordPressCacheSettings::TEXT_DOMAIN); ?></a></div>
        </header>
        <hr class="wp-header-end" />
        <?php settings_errors(); ?>
        <main class="sympress-simple-content">
            
        <?php if (!empty($worker['warning'])) : ?>
                <p class="sympress-simple-warning" role="status"><?php echo esc_html__('Background tasks have not run for more than five minutes. Check the cache worker or the system cron job.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
            
        <?php endif; ?>

            <div class="sympress-cache-overview">
                <?php (new PageCoveragePanel())->render($coverage); ?>
                <dl class="sympress-simple-stats">
                    
        <?php foreach ([__('Cache files', WordPressCacheSettings::TEXT_DOMAIN) => $status->error === null && $status->exists ? $status->files . ($status->scanComplete ? '' : '+') : '—', __('Cache size', WordPressCacheSettings::TEXT_DOMAIN) => $status->error === null && $status->exists ? $status->formattedSize() : '—', __('Pending purges', WordPressCacheSettings::TEXT_DOMAIN) => $diagnostics['queue']['pending'] ?? 0, __('Tag index', WordPressCacheSettings::TEXT_DOMAIN) => sprintf(__('%1$d tags · %2$d rows', WordPressCacheSettings::TEXT_DOMAIN), (int) ($tagStats['tags'] ?? 0), (int) ($tagStats['rows'] ?? 0))] as $label => $value) : ?>
                        <div><dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html((string) $value); ?></dd></div>
                    
        <?php endforeach; ?>

                </dl>
            </div>
            <div class="sympress-quick-actions">
                
        <?php foreach ($actions as $label => $url) : ?>
                    <a class="button <?php echo array_key_first($actions) === $label ? 'button-primary' : ''; ?>" href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a>
                
        <?php endforeach; ?>

            </div>
            <details class="sympress-card sympress-simple-statistics"><summary class="button"><?php echo esc_html__('Technical statistics (HTTP requests)', WordPressCacheSettings::TEXT_DOMAIN); ?></summary><?php (new CacheMetricsPanel())->render($metrics); ?></details>
            <section class="sympress-card sympress-simple-settings" aria-labelledby="sympress-simple-title">
                <h2 id="sympress-simple-title"><?php echo esc_html__('Set up the cache', WordPressCacheSettings::TEXT_DOMAIN); ?></h2>
                <p><?php echo esc_html__('The most important settings for this site. More options are under All settings.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php $this->formFields('save'); ?>
                    <div class="sympress-simple-field"><label for="sympress-simple-path"><?php echo esc_html__('Cache folder', WordPressCacheSettings::TEXT_DOMAIN); ?></label><input id="sympress-simple-path" class="code" type="text" name="<?php echo esc_attr(WordPressCacheSettings::OPTION_PATH); ?>" value="<?php echo esc_attr($this->settings->cachePath()); ?>" <?php disabled($this->options->locked(WordPressCacheSettings::OPTION_PATH)); ?> aria-describedby="sympress-simple-path-help" /><p id="sympress-simple-path-help" class="description"><?php echo esc_html($this->options->locked(WordPressCacheSettings::OPTION_PATH) ? __('Set by the network or by a constant in the server configuration.', WordPressCacheSettings::TEXT_DOMAIN) : __('The folder in which Nginx stores its cache. It must match the Nginx config on the server.', WordPressCacheSettings::TEXT_DOMAIN)); ?></p></div>
                    
        <?php foreach ([WordPressCacheSettings::OPTION_AUTO_PURGE => [__('Purge automatically when content changes', WordPressCacheSettings::TEXT_DOMAIN), $this->settings->autoPurgeEnabled()], WordPressCacheSettings::OPTION_PREWARM_ENABLED => [__('Preload pages after a purge', WordPressCacheSettings::TEXT_DOMAIN), $this->settings->prewarmEnabled()]] as $option => [$label, $checked]) : ?>
                        <div class="sympress-simple-field"><input type="hidden" name="<?php echo esc_attr($option); ?>" value="0" <?php disabled($this->options->locked($option)); ?> /><label><input type="checkbox" name="<?php echo esc_attr($option); ?>" value="1" <?php checked($checked); ?> <?php disabled($this->options->locked($option)); ?> /> <?php echo esc_html($label); ?></label>
            <?php if ($this->options->locked($option)) : ?>
<p class="description"><?php echo esc_html__('Set by the network or by a constant in the server configuration.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
            <?php endif; ?>
</div>
                    
        <?php endforeach; ?>

                    <?php submit_button(__('Save changes', WordPressCacheSettings::TEXT_DOMAIN), 'primary', 'submit', false); ?>
                </form>
            </section>
            <section class="sympress-card" aria-labelledby="sympress-presets-title">
                <h2 id="sympress-presets-title"><?php echo esc_html__('Presets', WordPressCacheSettings::TEXT_DOMAIN); ?></h2>
                <p><?php echo esc_html__('Each preset shows its changes before it is applied. Limits and the validity of cached pages stay the same.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
                <div class="sympress-preset-list">
                    
        <?php foreach (['small' => [__('Small site', WordPressCacheSettings::TEXT_DOMAIN), __('Purge at once, preload the homepage and the sitemap. No tag index.', WordPressCacheSettings::TEXT_DOMAIN)], 'standard' => [__('Standard site', WordPressCacheSettings::TEXT_DOMAIN), __('Collect changes for five seconds and use the tag index.', WordPressCacheSettings::TEXT_DOMAIN)], 'large' => [__('Large site', WordPressCacheSettings::TEXT_DOMAIN), __('Collect changes for 15 seconds and preload only changed pages. Needs a cache worker.', WordPressCacheSettings::TEXT_DOMAIN)]] as $id => [$title, $description]) : ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><div><h3><?php echo esc_html($title); ?></h3><p><?php echo esc_html($description); ?></p></div><?php $this->formFields('preview', $id); ?><button class="button" type="submit"><?php echo esc_html__('Preview', WordPressCacheSettings::TEXT_DOMAIN); ?><span class="screen-reader-text">: <?php echo esc_html($title); ?></span></button></form>
                    
        <?php endforeach; ?>

                </div>
                <?php if ($preview !== null) {
                    $this->preview($preview);
                } ?>
            </section>
            <details class="sympress-card sympress-simple-config"><summary class="button"><?php echo esc_html__('Show Nginx config', WordPressCacheSettings::TEXT_DOMAIN); ?></summary><label class="screen-reader-text" for="sympress-simple-config"><?php echo esc_html__('Generated Nginx config', WordPressCacheSettings::TEXT_DOMAIN); ?></label><textarea id="sympress-simple-config" class="large-text code" rows="16" readonly><?php echo esc_textarea($config); ?></textarea><p><?php echo esc_html__('This config must be installed on the server. The plugin does not change or reload Nginx itself.', WordPressCacheSettings::TEXT_DOMAIN); ?></p></details>
        </main>
        <?php
    }

    private function formFields(string $operation, string $preset = ''): void
    {
        wp_nonce_field(SimpleSettingsActions::ACTION);
        echo '<input type="hidden" name="action" value="' . esc_attr(SimpleSettingsActions::ACTION) . '" /><input type="hidden" name="operation" value="' . esc_attr($operation) . '" /><input type="hidden" name="preset" value="' . esc_attr($preset) . '" />';
    }

    private function displayValue(string $option, mixed $value): string
    {
        $key = str_replace('sympress_nginx_cache_', '', $option);
        if (in_array($key, ['selective_purge', 'queue_enabled', 'prewarm_enabled', 'prewarm_sitemap', 'prewarm_affected_only', 'tag_index_enabled'], true)) {
            return (int) $value !== 0 ? __('On', WordPressCacheSettings::TEXT_DOMAIN) : __('Off', WordPressCacheSettings::TEXT_DOMAIN);
        }
        return match ($value) {
            'local_files' => __('Local cache files', WordPressCacheSettings::TEXT_DOMAIN),
            '' => __('None', WordPressCacheSettings::TEXT_DOMAIN),
            default => (string) $value,
        };
    }

    private function preview(string $preset): void
    {
        $labels = ['purge_backend' => __('Cache storage', WordPressCacheSettings::TEXT_DOMAIN), 'full_purge_mode' => __('Clearing the whole cache', WordPressCacheSettings::TEXT_DOMAIN), 'selective_purge' => __('Purge only affected pages', WordPressCacheSettings::TEXT_DOMAIN), 'queue_enabled' => __('Collect changes', WordPressCacheSettings::TEXT_DOMAIN), 'debounce_seconds' => __('Collect for (seconds)', WordPressCacheSettings::TEXT_DOMAIN), 'prewarm_enabled' => __('Preload', WordPressCacheSettings::TEXT_DOMAIN), 'prewarm_urls' => __('Pages to preload', WordPressCacheSettings::TEXT_DOMAIN), 'prewarm_sitemap' => __('Preload pages from the sitemap', WordPressCacheSettings::TEXT_DOMAIN), 'prewarm_affected_only' => __('Preload only changed pages', WordPressCacheSettings::TEXT_DOMAIN), 'tag_index_enabled' => __('Tag index', WordPressCacheSettings::TEXT_DOMAIN), 'tag_urls_per_tag' => __('URLs per tag', WordPressCacheSettings::TEXT_DOMAIN), 'tag_max_tags' => __('Maximum tags', WordPressCacheSettings::TEXT_DOMAIN)];
        ?>
        <div class="sympress-preset-preview" id="sympress-preset-preview"><h3><?php echo esc_html__('Preview of changes', WordPressCacheSettings::TEXT_DOMAIN); ?></h3><div class="sympress-table-scroll"><table class="widefat striped"><thead><tr><th><?php echo esc_html__('Setting', WordPressCacheSettings::TEXT_DOMAIN); ?></th><th><?php echo esc_html__('Now', WordPressCacheSettings::TEXT_DOMAIN); ?></th><th><?php echo esc_html__('Afterwards', WordPressCacheSettings::TEXT_DOMAIN); ?></th></tr></thead><tbody>
            
        <?php foreach ($this->presets->preview($preset) as $row) : ?>
<tr><th scope="row"><?php echo esc_html($labels[str_replace('sympress_nginx_cache_', '', $row['option'])] ?? $row['option']); ?></th><td data-label="<?php echo esc_attr__('Now', WordPressCacheSettings::TEXT_DOMAIN); ?>"><?php echo esc_html($this->displayValue($row['option'], $row['current'])); ?></td><td data-label="<?php echo esc_attr__('Afterwards', WordPressCacheSettings::TEXT_DOMAIN); ?>"><?php echo esc_html($row['managed'] ? __('Locked · stays the same', WordPressCacheSettings::TEXT_DOMAIN) : $this->displayValue($row['option'], $row['value'])); ?></td></tr>
        <?php endforeach; ?>

        </tbody></table></div>
        
        <?php if ($preset === 'large') : ?>
<p class="sympress-simple-warning"><?php echo esc_html__('Set up a cache worker that runs regularly. Without it or a reliable cron job, purges can get stuck.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
        <?php endif; ?>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php $this->formFields('apply', $preset); ?><button type="submit" class="button button-primary"><?php echo esc_html__('Apply preset', WordPressCacheSettings::TEXT_DOMAIN); ?></button> <a class="button" href="<?php echo esc_url(admin_url('tools.php?page=sympress-nginx-cache')); ?>"><?php echo esc_html__('Cancel', WordPressCacheSettings::TEXT_DOMAIN); ?></a></form></div>
        <?php
    }
}
