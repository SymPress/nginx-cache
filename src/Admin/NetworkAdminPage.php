<?php

declare(strict_types=1);

namespace SymPress\NginxCache\Admin;

use SymPress\NginxCache\Config\MultisiteMapGenerator;
use SymPress\NginxCache\Purge\CacheManager;
use SymPress\NginxCache\Purge\PurgeHistoryRepository;
use SymPress\NginxCache\Purge\PurgeQueueProcessor;
use SymPress\NginxCache\Purge\PurgeSideEffectProcessor;
use SymPress\NginxCache\Security\Capabilities;
use SymPress\NginxCache\Settings\ConfigurationCatalog;
use SymPress\NginxCache\Settings\NetworkConfiguration;
use SymPress\NginxCache\Settings\NetworkSettings;
use SymPress\NginxCache\Settings\WordPressCacheSettings;
use SymPress\NginxCache\Value\PurgeRequest;
use SymPress\NginxCache\Value\PurgeScope;

final readonly class NetworkAdminPage
{
    public const string ACTION = 'sympress_nginx_cache_network';

    public function __construct(private NetworkSettings $network, private NetworkConfiguration $configuration, private CacheManager $cache, private PurgeQueueProcessor $queue, private PurgeSideEffectProcessor $effects, private PurgeHistoryRepository $history, private MultisiteMapGenerator $maps)
    {
    }

    public function menu(): void
    {
        $hook = add_submenu_page('settings.php', __('Nginx Cache', WordPressCacheSettings::TEXT_DOMAIN), __('Nginx Cache', WordPressCacheSettings::TEXT_DOMAIN), Capabilities::PURGE_NETWORK, 'sympress-nginx-cache', $this->render(...));
        if (!is_string($hook)) {
            return;
        }

        add_action('load-' . $hook, (new CacheMetricsPanel())->enqueueStyles(...));
    }

    public function handle(): void
    {
        check_admin_referer(self::ACTION);
        if (!current_user_can(Capabilities::PURGE_NETWORK)) {
            wp_die(esc_html__('Network cache permission is required.', WordPressCacheSettings::TEXT_DOMAIN));
        }
        $operation = isset($_REQUEST['operation']) && is_string($_REQUEST['operation']) ? sanitize_key(wp_unslash($_REQUEST['operation'])) : '';
        $tab = 'sites';
        if ($operation === 'settings') {
            $this->configuration->register();
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each allowlisted value uses the registered schema sanitizer below; credentials must preserve literal characters.
            $values = isset($_POST['values']) && is_array($_POST['values']) ? wp_unslash($_POST['values']) : [];
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every policy is compared to the exact network literal before use.
            $policies = isset($_POST['policies']) && is_array($_POST['policies']) ? wp_unslash($_POST['policies']) : [];
            $clear = isset($_POST['clear']) && is_array($_POST['clear']) ? array_map(sanitize_key(...), wp_unslash($_POST['clear'])) : [];
            $sanitized = [];
            $errors = [];
            foreach (ConfigurationCatalog::defaults() as $option => $default) {
                if (ConfigurationCatalog::secret($option) && ($clear[$option] ?? '') === '1') {
                    $sanitized[$option] = '';
                    continue;
                }
                if (!array_key_exists($option, $values) || (ConfigurationCatalog::secret($option) && $values[$option] === '')) {
                    continue;
                }
                $known = count(get_settings_errors());
                try {
                    $value = $this->configuration->sanitize($option, $values[$option]);
                } catch (\InvalidArgumentException | \RuntimeException $exception) {
                    $errors[] = $exception->getMessage();
                    continue;
                }
                // A sanitizer that reports an error returns the site value, which must not become the network value.
                if (count(get_settings_errors()) !== $known) {
                    continue;
                }

                $sanitized[$option] = $value;
            }
            foreach ($sanitized as $option => $value) {
                $this->network->save($option, $value, ($policies[$option] ?? '') === 'network' ? 'network' : 'default');
            }
            foreach ($errors as $error) {
                add_settings_error('sympress_nginx_cache', 'network-value', sprintf(__('Not saved: %s', WordPressCacheSettings::TEXT_DOMAIN), $error));
            }
            $message = __('Network settings saved.', WordPressCacheSettings::TEXT_DOMAIN);
            $tab = 'settings';
        } elseif ($operation === 'network') {
            $domain = get_network()->domain ?? '';
            $confirmation = isset($_POST['confirmation']) && is_string($_POST['confirmation']) ? trim(sanitize_text_field(wp_unslash($_POST['confirmation']))) : '';
            if (!hash_equals($domain, $confirmation)) {
                wp_die(esc_html__('Enter the exact network domain to confirm this purge.', WordPressCacheSettings::TEXT_DOMAIN), '', ['back_link' => true]);
            }
            $result = $this->cache->purgeConfiguredPath(PurgeRequest::full('network-admin', 'admin-network', scope: PurgeScope::Network));
            if (!$result->successful) {
                wp_die(esc_html($result->message));
            }
            $message = sprintf(_n('Network cache purged. %s cache entry removed.', 'Network cache purged. %s cache entries removed.', $result->removedEntries, WordPressCacheSettings::TEXT_DOMAIN), number_format_i18n($result->removedEntries));
            $tab = 'network';
        } elseif (in_array($operation, ['purge_site', 'retry'], true)) {
            $id = isset($_REQUEST['site_id']) ? absint($_REQUEST['site_id']) : 0;
            $site = get_site($id);
            if ($site === null || (int) $site->site_id !== get_current_network_id()) {
                wp_die(esc_html__('Select a site in this network.', WordPressCacheSettings::TEXT_DOMAIN));
            }
            switch_to_blog($id);
            try {
                if ($operation === 'retry') {
                    $this->queue->retry();
                    $this->effects->retry();
                    $message = sprintf(__('Queue of %s will be retried.', WordPressCacheSettings::TEXT_DOMAIN), get_bloginfo('name'));
                } else {
                    $this->queue->enqueue(PurgeRequest::full('network-admin-site', 'admin-network'));
                    $message = sprintf(__('Purge of %s is queued and runs in the background.', WordPressCacheSettings::TEXT_DOMAIN), get_bloginfo('name'));
                }
            } finally {
                restore_current_blog();
            }
        } else {
            wp_die(esc_html__('Unknown network cache action.', WordPressCacheSettings::TEXT_DOMAIN));
        }
        add_settings_error('sympress_nginx_cache', 'network-updated', $message, 'success');
        set_transient('settings_errors', get_settings_errors(), 30);
        wp_safe_redirect(add_query_arg(['page' => 'sympress-nginx-cache', 'tab' => $tab, 'settings-updated' => 'true'], network_admin_url('settings.php')));
        exit;
    }

    public function render(): void
    {
        if (!current_user_can(Capabilities::PURGE_NETWORK)) {
            wp_die(esc_html__('Network cache permission is required.', WordPressCacheSettings::TEXT_DOMAIN));
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selection, allowlisted before use.
        $candidate = isset($_GET['tab']) && is_string($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
        $tab = in_array($candidate, ['settings', 'sites', 'network'], true) ? $candidate : 'settings';
        ?>
        <div class="wrap sympress-network">
            <h1><?php echo esc_html__('Nginx Cache · Network', WordPressCacheSettings::TEXT_DOMAIN); ?></h1>
            <?php settings_errors(); ?>
            <p><?php echo esc_html__('Manage shared configuration and site queues from one place.', WordPressCacheSettings::TEXT_DOMAIN); ?></p>
            <nav class="nav-tab-wrapper" aria-label="<?php echo esc_attr__('Network cache views', WordPressCacheSettings::TEXT_DOMAIN); ?>">
                <?php foreach (['settings' => __('Settings', WordPressCacheSettings::TEXT_DOMAIN), 'sites' => __('Sites', WordPressCacheSettings::TEXT_DOMAIN), 'network' => __('Purge and server map', WordPressCacheSettings::TEXT_DOMAIN)] as $key => $label) : ?>
                    <a class="nav-tab <?php echo $tab === $key ? 'nav-tab-active' : ''; ?>" <?php echo $tab === $key ? 'aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['page' => 'sympress-nginx-cache', 'tab' => $key], network_admin_url('settings.php'))); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if ($tab === 'settings') {
                $this->settings();
            } elseif ($tab === 'sites') {
                $this->sites();
            } else {
                $this->networkActions();
            } ?>
        </div>
        <?php
    }

    private function form(string $operation): void
    {
        echo '<form method="post" action="' . esc_url(add_query_arg('action', self::ACTION, network_admin_url('edit.php'))) . '">';
        wp_nonce_field(self::ACTION);
        echo '<input type="hidden" name="operation" value="' . esc_attr($operation) . '" />';
    }

    private function settings(): void
    {
        $this->form('settings');
        echo '<p>' . esc_html__('Choose for each setting whether sites may change it. Locked settings replace the value of every site; the site keeps its own value in case you unlock the setting later. Saving stores all values on this page.', WordPressCacheSettings::TEXT_DOMAIN) . '</p>';
        (new NetworkFields($this->network))->render();
        submit_button(__('Save network settings', WordPressCacheSettings::TEXT_DOMAIN));
        echo '</form>';
    }

    private function sites(): void
    {
        require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
        $table = new NetworkSitesTable($this->queue, $this->effects, $this->history);
        $table->prepare_items();
        echo '<form method="get"><input type="hidden" name="page" value="sympress-nginx-cache" /><input type="hidden" name="tab" value="sites" />';
        $table->search_box(__('Search sites', WordPressCacheSettings::TEXT_DOMAIN), 'cache-sites');
        $table->display();
        echo '</form>';
    }

    private function networkActions(): void
    {
        $domain = get_network()->domain ?? '';
        echo '<h2>' . esc_html__('Purge network cache', WordPressCacheSettings::TEXT_DOMAIN) . '</h2><p>' . esc_html__('This removes cache entries across the shared network. Confirm the domain to proceed.', WordPressCacheSettings::TEXT_DOMAIN) . '</p>';
        $this->form('network');
        echo '<p><label for="network-confirmation">' . esc_html(sprintf(__('Type %s to confirm', WordPressCacheSettings::TEXT_DOMAIN), $domain)) . '</label><br /><input id="network-confirmation" name="confirmation" type="text" required autocomplete="off" /></p>';
        submit_button(__('Purge entire network', WordPressCacheSettings::TEXT_DOMAIN));
        echo '</form><h2>' . esc_html__('Multisite Nginx map', WordPressCacheSettings::TEXT_DOMAIN) . '</h2>';
        try {
            echo '<textarea class="large-text code" readonly rows="12" aria-label="' . esc_attr__('Generated Multisite map', WordPressCacheSettings::TEXT_DOMAIN) . '">' . esc_textarea($this->maps->generate()) . '</textarea>';
        } catch (\RuntimeException) {
            echo '<p role="alert">' . esc_html__('Map generation failed. Check network size and site data.', WordPressCacheSettings::TEXT_DOMAIN) . '</p>';
        }
    }
}
