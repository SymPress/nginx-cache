<?php

declare(strict_types=1);

namespace SymPress\NginxCache\Admin;

use SymPress\NginxCache\Settings\CachePolicy;
use SymPress\NginxCache\Settings\CompatibilitySettings;
use SymPress\NginxCache\Settings\ConfigurationCatalog;
use SymPress\NginxCache\Settings\NetworkSettings;
use SymPress\NginxCache\Settings\WordPressCacheSettings;
use SymPress\NginxCache\Value\CacheProfile;

/** Renders every network option in named groups, with a control that matches its type. */
final readonly class NetworkFields
{
    private const string PREFIX = CompatibilitySettings::PREFIX;

    private const array MULTILINE = [
        WordPressCacheSettings::OPTION_PREWARM_URLS,
        WordPressCacheSettings::OPTION_REMOTE_ENDPOINTS,
        WordPressCacheSettings::OPTION_BYPASS_URIS,
        WordPressCacheSettings::OPTION_BYPASS_COOKIES,
        WordPressCacheSettings::OPTION_BYPASS_USER_AGENTS,
        WordPressCacheSettings::OPTION_QUERY_ALLOWLIST,
        WordPressCacheSettings::OPTION_FEED_VARIANTS,
        self::PREFIX . 'additional_purge_urls',
    ];

    private const array NUMBERS = [
        WordPressCacheSettings::OPTION_DEBOUNCE_SECONDS   => [0, 300],
        WordPressCacheSettings::OPTION_ARCHIVE_PAGE_LIMIT => [1, 50],
        WordPressCacheSettings::OPTION_HEARTBEAT_INTERVAL => [60, 300],
        self::PREFIX . 'redis_port'                       => [1, 65535],
        self::PREFIX . 'redis_database'                   => [0, 65535],
        self::PREFIX . 'tag_urls_per_tag'                 => [1, 5000],
        self::PREFIX . 'tag_max_tags'                     => [1, 200000],
        self::PREFIX . 'tag_ttl_seconds'                  => [1, 604800],
    ];

    public function __construct(private NetworkSettings $network)
    {
    }

    public function render(): void
    {
        $defaults = ConfigurationCatalog::defaults();
        $groups = $this->groups();
        $groups[__('Other', WordPressCacheSettings::TEXT_DOMAIN)] = array_map($this->fallbackLabel(...), array_diff_key(array_combine(array_keys($defaults), array_keys($defaults)), ...array_values($groups)));
        foreach ($groups as $title => $fields) {
            $fields = array_intersect_key($fields, $defaults);
            if ($fields === []) {
                continue;
            }
            echo '<h2>' . esc_html($title) . '</h2><table class="form-table"><tbody>';
            foreach ($fields as $option => $label) {
                $this->row($option, $label, $defaults[$option]);
            }
            echo '</tbody></table>';
        }
    }

    /** @param int|string|list<string> $default */
    private function row(string $option, string $label, int|string|array $default): void
    {
        $id = 'network-' . $option;
        $value = $this->network->value($option, $default);
        echo '<tr><th scope="row">' . (is_array($default) ? esc_html($label) : '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>') . '</th><td>';
        if (is_array($default)) {
            $this->roles($option, $label, is_array($value) ? $value : []);
        } else {
            $this->control($option, $id, $default, is_scalar($value) ? (string) $value : '');
        }
        if ($this->network->mandatory($option)) {
            echo '<p class="description">' . esc_html__('Always applies to every site.', WordPressCacheSettings::TEXT_DOMAIN) . '</p>';
        } else {
            $policy = $this->network->policy($option);
            echo '<p><select aria-label="' . esc_attr(sprintf(__('%s: may sites change it?', WordPressCacheSettings::TEXT_DOMAIN), $label)) . '" name="policies[' . esc_attr($option) . ']"><option value="default" ' . selected($policy, 'default', false) . '>' . esc_html__('Sites may change this', WordPressCacheSettings::TEXT_DOMAIN) . '</option><option value="network" ' . selected($policy, 'network', false) . '>' . esc_html__('Locked for all sites', WordPressCacheSettings::TEXT_DOMAIN) . '</option></select></p>';
        }
        echo '</td></tr>';
    }

    private function control(string $option, string $id, int|string $default, string $value): void
    {
        $attributes = ' id="' . esc_attr($id) . '" name="values[' . esc_attr($option) . ']"';
        $choices = $this->choices($option);
        $limits = self::NUMBERS[$option] ?? array_values(array_intersect_key(CachePolicy::LIMITS[substr($option, strlen(self::PREFIX))] ?? [], ['min' => 0, 'max' => 0]));
        if (ConfigurationCatalog::secret($option)) {
            echo '<input type="password" class="regular-text code" value="" autocomplete="new-password"' . $attributes . ' /><p class="description">' . esc_html($value === '' ? __('Nothing stored yet.', WordPressCacheSettings::TEXT_DOMAIN) : __('A value is stored. Leave empty to keep it.', WordPressCacheSettings::TEXT_DOMAIN)) . '</p>';
            if ($value !== '') {
                echo '<p><label><input type="checkbox" name="clear[' . esc_attr($option) . ']" value="1" /> ' . esc_html__('Delete the stored value', WordPressCacheSettings::TEXT_DOMAIN) . '</label></p>';
            }
        } elseif ($choices !== []) {
            echo '<select' . $attributes . '>';
            foreach ($choices as $choice => $label) {
                echo '<option value="' . esc_attr($choice) . '" ' . selected($value, $choice, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select>';
        } elseif (in_array($option, self::MULTILINE, true)) {
            echo '<textarea class="large-text code" rows="4"' . $attributes . '>' . esc_textarea($value) . '</textarea><p class="description">' . esc_html__('One entry per line.', WordPressCacheSettings::TEXT_DOMAIN) . '</p>';
        } elseif ($limits !== []) {
            echo '<input type="number" class="small-text" min="' . esc_attr((string) $limits[0]) . '" max="' . esc_attr((string) $limits[1]) . '" value="' . esc_attr($value) . '"' . $attributes . ' />';
        } elseif (is_int($default)) {
            echo '<input type="hidden" name="values[' . esc_attr($option) . ']" value="0" /><label><input type="checkbox" value="1" ' . checked((int) $value !== 0, true, false) . $attributes . ' /> ' . esc_html__('Enabled', WordPressCacheSettings::TEXT_DOMAIN) . '</label>';
        } else {
            echo '<input type="text" class="regular-text code" value="' . esc_attr($value) . '" autocomplete="off"' . $attributes . ' />';
        }
    }

    /** @param array<mixed> $selected */
    private function roles(string $option, string $label, array $selected): void
    {
        echo '<fieldset><legend class="screen-reader-text">' . esc_html($label) . '</legend><input type="hidden" name="values[' . esc_attr($option) . '][]" value="" />';
        foreach (wp_roles()->get_names() as $role => $name) {
            if ($role === 'administrator') {
                continue;
            }
            echo '<label><input type="checkbox" name="values[' . esc_attr($option) . '][]" value="' . esc_attr($role) . '" ' . checked(in_array($role, $selected, true), true, false) . ' /> ' . esc_html(translate_user_role($name)) . '</label><br />';
        }
        echo '</fieldset>';
    }

    /** @return array<string, string> */
    private function choices(string $option): array
    {
        return match ($option) {
            WordPressCacheSettings::OPTION_PROFILE => array_combine(array_column(CacheProfile::cases(), 'value'), array_column(CacheProfile::cases(), 'name')),
            WordPressCacheSettings::OPTION_FULL_PURGE_MODE => ['local_files' => __('Delete local files', WordPressCacheSettings::TEXT_DOMAIN), 'endpoint' => __('Call the endpoint below', WordPressCacheSettings::TEXT_DOMAIN)],
            WordPressCacheSettings::OPTION_FULL_PURGE_HTTP_METHOD => ['PURGE' => 'PURGE', 'POST' => 'POST', 'DELETE' => 'DELETE'],
            WordPressCacheSettings::OPTION_HEARTBEAT_MODE => ['default' => __('Do not limit', WordPressCacheSettings::TEXT_DOMAIN), 'reduce' => __('Reduce activity', WordPressCacheSettings::TEXT_DOMAIN), 'disable' => __('Disable outside editor', WordPressCacheSettings::TEXT_DOMAIN)],
            self::PREFIX . 'purge_backend' => ['local_files' => __('Local cache files', WordPressCacheSettings::TEXT_DOMAIN), 'redis' => __('Redis page cache', WordPressCacheSettings::TEXT_DOMAIN), 'http' => __('Nginx GET purge location', WordPressCacheSettings::TEXT_DOMAIN)],
            CachePolicy::RETENTION_OPTION => [CachePolicy::KEEP_WARM => __('Keep preloaded pages in the cache', WordPressCacheSettings::TEXT_DOMAIN), CachePolicy::EVICT_INACTIVE => __('Remove when not visited', WordPressCacheSettings::TEXT_DOMAIN)],
            default => [],
        };
    }

    private function fallbackLabel(string $option): string
    {
        return ucfirst(str_replace('_', ' ', str_replace([self::PREFIX, 'nginx_'], '', $option)));
    }

    /** @return array<string, array<string, string>> */
    private function groups(): array
    {
        $rules = [];
        foreach (['home' => __('Homepage', WordPressCacheSettings::TEXT_DOMAIN), 'page' => __('Changed page', WordPressCacheSettings::TEXT_DOMAIN), 'archive' => __('Archives / listings', WordPressCacheSettings::TEXT_DOMAIN)] as $scope => $scopeLabel) {
            foreach (['edit' => __('Edit / publish', WordPressCacheSettings::TEXT_DOMAIN), 'delete' => __('Delete / trash', WordPressCacheSettings::TEXT_DOMAIN), 'comment_new' => __('New / approved comment', WordPressCacheSettings::TEXT_DOMAIN), 'comment_delete' => __('Removed / unapproved comment', WordPressCacheSettings::TEXT_DOMAIN)] as $event => $eventLabel) {
                $rules[self::PREFIX . 'purge_' . $scope . '_' . $event] = $scopeLabel . ': ' . $eventLabel;
            }
        }

        return [
            __('Automatic purge', WordPressCacheSettings::TEXT_DOMAIN)         => [
                WordPressCacheSettings::OPTION_AUTO_PURGE         => __('Automatic purge', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_SELECTIVE_PURGE    => __('Purge only affected pages', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_QUEUE_ENABLED      => __('Collect changes', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_DEBOUNCE_SECONDS   => __('Collect for (seconds)', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'additional_purge_urls'            => __('Also purge these pages', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_ARCHIVE_PAGE_LIMIT => __('Archive pages to purge', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_PURGE_FEEDS        => __('Purge feeds', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_FEED_VARIANTS      => __('Feed addresses', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_PURGE_AMP          => __('Purge AMP pages', WordPressCacheSettings::TEXT_DOMAIN),
            ],
            __('What is purged when', WordPressCacheSettings::TEXT_DOMAIN)     => $rules,
            __('Preload', WordPressCacheSettings::TEXT_DOMAIN)                 => [
                WordPressCacheSettings::OPTION_PREWARM_ENABLED => __('Preload pages after a purge', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_PREWARM_URLS    => __('Pages to preload', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'prewarm_sitemap'               => __('Preload pages from the sitemap after the whole cache was cleared', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'prewarm_sitemap_url'           => __('Sitemap URL', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'prewarm_affected_only'         => __('Preload only changed pages', WordPressCacheSettings::TEXT_DOMAIN),
                CachePolicy::RETENTION_OPTION                  => __('Retention of preloaded pages', WordPressCacheSettings::TEXT_DOMAIN),
            ],
            __('Nginx server', WordPressCacheSettings::TEXT_DOMAIN)            => [
                WordPressCacheSettings::OPTION_PATH               => __('Cache folder', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_PROFILE            => __('Cache profile', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'valid_seconds'                    => __('Validity (seconds)', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'inactive_seconds'                 => __('Remove when not visited for (seconds)', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'max_size_mb'                      => __('Maximum disk space (MiB)', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'keys_zone_mb'                     => __('Memory for cache keys (MiB)', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'key_template'                     => __('Cache key template', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_BYPASS_URIS        => __('Never cache these addresses', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_BYPASS_COOKIES     => __('Never cache with these cookies', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_BYPASS_USER_AGENTS => __('Never cache for these browsers or bots', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_QUERY_ALLOWLIST    => __('Cache despite these URL parameters', WordPressCacheSettings::TEXT_DOMAIN),
            ],
            __('Cache storage and Redis', WordPressCacheSettings::TEXT_DOMAIN) => [
                self::PREFIX . 'purge_backend'                        => __('Cache storage', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'http_purge_prefix'                    => __('Nginx URL purge prefix', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_FULL_PURGE_MODE        => __('Clearing the whole cache', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_FULL_PURGE_ENDPOINT    => __('Address of the secured endpoint', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_FULL_PURGE_HTTP_METHOD => __('HTTP method', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'redis_host'                           => __('Redis hostname', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'redis_port'                           => __('Redis port', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'redis_database'                       => __('Redis database', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'redis_prefix'                         => __('Redis page-cache prefix', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'redis_socket'                         => __('Redis Unix socket (optional)', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'redis_username'                       => __('Redis ACL username (optional)', WordPressCacheSettings::TEXT_DOMAIN),
                CompatibilitySettings::REDIS_PASSWORD                 => __('Redis password', WordPressCacheSettings::TEXT_DOMAIN),
            ],
            __('CDN and other servers', WordPressCacheSettings::TEXT_DOMAIN)   => [
                WordPressCacheSettings::OPTION_CLOUDFLARE_ENABLED   => __('Also purge Cloudflare', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_CLOUDFLARE_ZONE_ID   => __('Cloudflare zone ID', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_CLOUDFLARE_API_TOKEN => __('Cloudflare API token', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_REMOTE_ENDPOINTS     => __('Addresses to notify', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_REMOTE_SECRET        => __('Signing secret', WordPressCacheSettings::TEXT_DOMAIN),
            ],
            __('Advanced', WordPressCacheSettings::TEXT_DOMAIN)                => [
                self::PREFIX . 'purge_roles'                         => __('Who may purge pages', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_REST_ENABLED          => __('REST API', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_TAG_INDEX_ENABLED     => __('Use the tag index', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'tag_urls_per_tag'                    => __('URLs per tag', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'tag_max_tags'                        => __('Maximum tags', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'tag_ttl_seconds'                     => __('Tag retention (seconds)', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_DEBUG_HEADERS_ENABLED => __('Debug headers', WordPressCacheSettings::TEXT_DOMAIN),
                self::PREFIX . 'html_stamp'                          => __('Add creation time, query count and duration as a comment to public pages', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_LAYER_SYNC_ENABLED    => __('Inform other caches', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_HEARTBEAT_MODE        => __('Heartbeat mode', WordPressCacheSettings::TEXT_DOMAIN),
                WordPressCacheSettings::OPTION_HEARTBEAT_INTERVAL    => __('Interval (seconds)', WordPressCacheSettings::TEXT_DOMAIN),
            ],
        ];
    }
}
