<?php

declare(strict_types=1);

namespace SymPress\NginxCache\Admin;

use SymPress\NginxCache\Config\MultisiteMapGenerator;
use SymPress\NginxCache\Security\Capabilities;
use SymPress\NginxCache\Settings\CompatibilitySettings;
use SymPress\NginxCache\Settings\TagIndexSettings;
use SymPress\NginxCache\Settings\WordPressCacheSettings;

final readonly class CompatibilityFields
{
    public function __construct(
        private CompatibilitySettings $settings,
        private ?MultisiteMapGenerator $maps = null,
    ) {
    }

    public function renderStorage(): void
    {
        $option = CompatibilitySettings::PREFIX . 'purge_backend';
        ?>
        <div class="sympress-card sympress-form-card">
            <h3><?php echo esc_html__('Cache storage', WordPressCacheSettings::TEXT_DOMAIN); ?></h3>
            <label class="sympress-field">
                <span class="sympress-field__label"><?php echo esc_html__('Where Nginx stores the cache', WordPressCacheSettings::TEXT_DOMAIN); ?></span>
                <select data-sympress-backend-select name="<?php echo esc_attr($option); ?>" <?php FieldOwnership::attributes($option); ?>>
                    <?php foreach (['local_files' => __('Local cache files', WordPressCacheSettings::TEXT_DOMAIN), 'redis' => __('Redis page cache', WordPressCacheSettings::TEXT_DOMAIN), 'http' => __('Nginx GET purge location', WordPressCacheSettings::TEXT_DOMAIN)] as $value => $label) : ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($this->settings->string('purge_backend'), $value); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="sympress-field__description"><?php echo esc_html__('Must match the way your Nginx server stores its cache.', WordPressCacheSettings::TEXT_DOMAIN); ?></span>
            </label>
            <div class="sympress-form-card" data-sympress-backend="redis">
                <?php
                $this->renderInput('redis_host', __('Redis hostname', WordPressCacheSettings::TEXT_DOMAIN));
                $this->renderInput('redis_port', __('Redis port', WordPressCacheSettings::TEXT_DOMAIN));
                $this->renderInput('redis_database', __('Redis database', WordPressCacheSettings::TEXT_DOMAIN));
                $this->renderInput('redis_prefix', __('Redis page-cache prefix (dedicated to this site)', WordPressCacheSettings::TEXT_DOMAIN));
                $this->renderInput('redis_socket', __('Redis Unix socket (optional)', WordPressCacheSettings::TEXT_DOMAIN));
                $this->renderInput('redis_username', __('Redis ACL username (optional)', WordPressCacheSettings::TEXT_DOMAIN));
                SecretField::render(CompatibilitySettings::REDIS_PASSWORD, __('Redis password', WordPressCacheSettings::TEXT_DOMAIN));
                ?>
            </div>
            <div class="sympress-form-card" data-sympress-backend="http">
                <p><?php echo esc_html__('Requires a protected Nginx location and the signing secret below. To clear the whole cache, the secured endpoint must also be set up.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
                <?php $this->renderInput('http_purge_prefix', __('Nginx URL purge prefix', WordPressCacheSettings::TEXT_DOMAIN)); ?>
            </div>
        </div>
        <?php
    }

    private function renderInput(string $name, string $label): void
    {
        $numeric = in_array($name, ['redis_port', 'redis_database'], true);
        ?>
        <label class="sympress-field">
            <span class="sympress-field__label"><?php echo esc_html($label); ?></span>
            <input type="<?php echo $numeric ? 'number' : 'text'; ?>" class="regular-text code sympress-input" name="<?php echo esc_attr(CompatibilitySettings::PREFIX . $name); ?>" value="<?php echo esc_attr($numeric ? (string) $this->settings->integer($name) : $this->settings->string($name)); ?>" <?php FieldOwnership::attributes(CompatibilitySettings::PREFIX . $name); ?>/>
        </label>
        <?php
    }

    public function renderIndexLimits(): void
    {
        $limits = new TagIndexSettings();
        foreach (['tag_urls_per_tag' => [__('URLs per tag', WordPressCacheSettings::TEXT_DOMAIN), $limits->urlsPerTag(), 5000], 'tag_max_tags' => [__('Maximum tags', WordPressCacheSettings::TEXT_DOMAIN), $limits->maxTags(), 200000], 'tag_ttl_seconds' => [__('Retention (seconds)', WordPressCacheSettings::TEXT_DOMAIN), $limits->ttl(), 604800]] as $name => [$label, $value, $maximum]) {
            $option = CompatibilitySettings::PREFIX . $name;
            echo '<label class="sympress-field"><span class="sympress-field__label">' . esc_html($label) . '</span><input type="number" min="1" max="' . esc_attr((string) $maximum) . '" name="' . esc_attr($option) . '" value="' . esc_attr((string) $value) . '" ';
            FieldOwnership::attributes($option);
            echo ' /></label>';
        }
    }

    public function renderRules(): void
    {
        $events = [
            'edit'           => __('Edit / publish', WordPressCacheSettings::TEXT_DOMAIN),
            'delete'         => __('Delete / trash', WordPressCacheSettings::TEXT_DOMAIN),
            'comment_new'    => __('New / approved comment', WordPressCacheSettings::TEXT_DOMAIN),
            'comment_delete' => __('Removed / unapproved comment', WordPressCacheSettings::TEXT_DOMAIN),
        ];
        ?>
        <fieldset>
            <legend><h3><?php echo esc_html__('What is purged when', WordPressCacheSettings::TEXT_DOMAIN); ?></h3></legend>
            <p><?php echo esc_html__('Choose which pages are purged after each kind of change. By default all of them are. Clearing the whole cache always removes everything.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
            <div class="sympress-table-scroll" tabindex="0" role="region" aria-label="<?php echo esc_attr__('What is purged when', WordPressCacheSettings::TEXT_DOMAIN); ?>">
                <table class="widefat">
                    <thead><tr><th scope="col"><?php echo esc_html__('Pages', WordPressCacheSettings::TEXT_DOMAIN); ?></th>
                        <?php foreach ($events as $label) :
                            ?><th scope="col"><?php echo esc_html($label); ?></th><?php
                        endforeach; ?>
                    </tr></thead>
                    <tbody>
                        <?php foreach (['home' => __('Homepage', WordPressCacheSettings::TEXT_DOMAIN), 'page' => __('Changed page', WordPressCacheSettings::TEXT_DOMAIN), 'archive' => __('Archives / listings', WordPressCacheSettings::TEXT_DOMAIN)] as $scope => $scopeLabel) : ?>
                            <tr><th scope="row"><?php echo esc_html($scopeLabel); ?></th>
                                <?php foreach ($events as $event => $label) :
                                    $name = 'purge_' . $scope . '_' . $event; ?>
                                    <td><label><input type="hidden" name="<?php echo esc_attr(CompatibilitySettings::PREFIX . $name); ?>" value="0"  <?php FieldOwnership::attributes(CompatibilitySettings::PREFIX . $name); ?>/><input type="checkbox" name="<?php echo esc_attr(CompatibilitySettings::PREFIX . $name); ?>" value="1" <?php checked($this->settings->integer($name) !== 0); ?>  <?php FieldOwnership::attributes(CompatibilitySettings::PREFIX . $name); ?>/><span class="screen-reader-text"><?php echo esc_html($scopeLabel . ': ' . $label); ?></span></label></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </fieldset>
        <?php
    }

    public function renderPurgeUrls(): void
    {
        ?>
        <label class="sympress-field">
            <span class="sympress-field__label"><?php echo esc_html__('Also purge these pages', WordPressCacheSettings::TEXT_DOMAIN); ?></span>
            <textarea class="large-text code sympress-input" rows="3" name="<?php echo esc_attr(CompatibilitySettings::PREFIX . 'additional_purge_urls'); ?>" <?php FieldOwnership::attributes(CompatibilitySettings::PREFIX . 'additional_purge_urls'); ?>><?php echo esc_textarea($this->settings->string('additional_purge_urls')); ?></textarea>
            <span><?php echo esc_html__('One address or path of this site per line.', WordPressCacheSettings::TEXT_DOMAIN); ?></span>
        </label>
        <?php
    }

    public function renderHtmlStamp(): void
    {
        $this->renderCheckbox('html_stamp', __('Add creation time, query count and duration as a comment to public pages', WordPressCacheSettings::TEXT_DOMAIN));
    }

    public function renderMultisiteMap(): void
    {
        if ($this->maps === null || !is_multisite() || !current_user_can(Capabilities::PURGE_NETWORK)) {
            return;
        }
        ?>
        <h3><?php echo esc_html__('Multisite Nginx map', WordPressCacheSettings::TEXT_DOMAIN); ?></h3>
        <p><a href="<?php echo esc_url(add_query_arg(['page' => 'sympress-nginx-cache', 'tab' => 'network'], network_admin_url('settings.php'))); ?>"><?php echo esc_html__('Open the Multisite map in network administration', WordPressCacheSettings::TEXT_DOMAIN); ?></a></p>
        <?php
        $error = get_site_transient('sympress_nginx_cache_multisite_map_error');
        if (!is_string($error) || $error === '') {
            return;
        }

        echo '<p role="alert">' . esc_html($error) . '</p>';
    }

    public function renderPrewarmSitemap(): void
    {
        ?>
        <fieldset>
            <legend><h3><?php echo esc_html__('Pages from the sitemap', WordPressCacheSettings::TEXT_DOMAIN); ?></h3></legend>
            <?php $this->renderCheckbox('prewarm_sitemap', __('Preload pages from the sitemap after the whole cache was cleared', WordPressCacheSettings::TEXT_DOMAIN)); ?>
            <label class="sympress-field">
                <span class="sympress-field__label"><?php echo esc_html__('Sitemap URL', WordPressCacheSettings::TEXT_DOMAIN); ?></span>
                <input type="url" class="regular-text code sympress-input" name="<?php echo esc_attr(CompatibilitySettings::PREFIX . 'prewarm_sitemap_url'); ?>" value="<?php echo esc_attr($this->settings->string('prewarm_sitemap_url')); ?>" placeholder="<?php echo esc_attr(home_url('/wp-sitemap.xml')); ?>"  <?php FieldOwnership::attributes(CompatibilitySettings::PREFIX . 'prewarm_sitemap_url'); ?>/>
                <span class="sympress-field__description"><?php echo esc_html__('Leave empty for the WordPress sitemap. Only pages of this site are preloaded, up to the limit above.', WordPressCacheSettings::TEXT_DOMAIN); ?></span>
            </label>
        </fieldset>
        <fieldset>
            <legend><h3><?php echo esc_html__('Large sites', WordPressCacheSettings::TEXT_DOMAIN); ?></h3></legend>
            <?php $this->renderCheckbox('prewarm_affected_only', __('Preload only changed pages', WordPressCacheSettings::TEXT_DOMAIN)); ?>
            <p><?php echo esc_html__('Skips the homepage, the pages listed above and the sitemap. After clearing the whole cache nothing is preloaded.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
        </fieldset>
        <?php
    }

    private function renderCheckbox(string $name, string $label): void
    {
        ?>
        <label class="sympress-field"><input type="hidden" name="<?php echo esc_attr(CompatibilitySettings::PREFIX . $name); ?>" value="0"  <?php FieldOwnership::attributes(CompatibilitySettings::PREFIX . $name); ?>/><span><input type="checkbox" name="<?php echo esc_attr(CompatibilitySettings::PREFIX . $name); ?>" value="1" <?php checked($this->settings->integer($name) !== 0); ?>  <?php FieldOwnership::attributes(CompatibilitySettings::PREFIX . $name); ?>/> <?php echo esc_html($label); ?></span></label>
        <?php
    }
}
