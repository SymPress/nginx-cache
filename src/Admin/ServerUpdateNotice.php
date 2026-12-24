<?php

declare(strict_types=1);

namespace SymPress\NginxCache\Admin;

use SymPress\NginxCache\Config\NginxConfigGenerator;
use SymPress\NginxCache\Settings\CompatibilitySettings;
use SymPress\NginxCache\Settings\ConfigurationCatalog;
use SymPress\NginxCache\Settings\WordPressCacheSettings;

/** Tells an administrator who saved a server setting that the generated config must still be installed. */
final readonly class ServerUpdateNotice
{
    private const array PATTERN_OPTIONS = [
        WordPressCacheSettings::OPTION_BYPASS_URIS,
        WordPressCacheSettings::OPTION_BYPASS_COOKIES,
        WordPressCacheSettings::OPTION_BYPASS_USER_AGENTS,
        WordPressCacheSettings::OPTION_QUERY_ALLOWLIST,
    ];

    private const array SERVER_OPTIONS = [
        ...self::PATTERN_OPTIONS,
        WordPressCacheSettings::OPTION_PATH,
        WordPressCacheSettings::OPTION_PROFILE,
        CompatibilitySettings::PREFIX . 'valid_seconds',
        CompatibilitySettings::PREFIX . 'inactive_seconds',
        CompatibilitySettings::PREFIX . 'max_size_mb',
        CompatibilitySettings::PREFIX . 'keys_zone_mb',
    ];

    public function __construct(private WordPressCacheSettings $settings)
    {
    }

    public function added(string $option, mixed $value): void
    {
        // The first save creates every option, mostly with its default.
        $default = $option === WordPressCacheSettings::OPTION_PATH ? $this->settings->defaultPath() : (ConfigurationCatalog::defaults()[$option] ?? '');
        $this->updated($option, $default, $value);
    }

    public function updated(string $option, mixed $previous, mixed $value): void
    {
        if (!in_array($option, self::SERVER_OPTIONS, true) || !function_exists('add_settings_error') || !is_scalar($value) || (string) $value === (is_scalar($previous) ? (string) $previous : '')) {
            return;
        }
        if (in_array($option, self::PATTERN_OPTIONS, true)) {
            $this->reportIgnoredPatterns((string) $value);
        }
        if (in_array('server-update', array_column(get_settings_errors('sympress_nginx_cache'), 'code'), true)) {
            return;
        }
        add_settings_error('sympress_nginx_cache', 'server-update', __('Settings saved. The Nginx config has changed: it takes effect after the new config is installed on the server and Nginx is reloaded.', WordPressCacheSettings::TEXT_DOMAIN), 'warning');
    }

    private function reportIgnoredPatterns(string $patterns): void
    {
        $ignored = array_filter(array_map(trim(...), explode("\n", $patterns)), static fn (string $pattern): bool => $pattern !== '' && preg_match(NginxConfigGenerator::UNSAFE_PATTERN, $pattern) === 1);
        if ($ignored === []) {
            return;
        }
        add_settings_error('sympress_nginx_cache', 'ignored-patterns', sprintf(__('These entries are saved but ignored, because spaces, quotes, semicolons, "#" and braces are not allowed (use \s for a space): %s', WordPressCacheSettings::TEXT_DOMAIN), implode(' | ', array_map(esc_html(...), $ignored))));
    }
}
