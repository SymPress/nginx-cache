<?php

declare(strict_types=1);

namespace SymPress\NginxCache\Admin;

use SymPress\NginxCache\Settings\OptionSource;
use SymPress\NginxCache\Settings\WordPressCacheSettings;

final readonly class SecretField
{
    public static function render(string $option, string $label = '', string $description = ''): void
    {
        $stored = (new OptionSource())->value($option, '') !== '';
        ?>
        <div class="sympress-field">
            <label class="sympress-field__label" for="<?php echo esc_attr($option); ?>"><?php echo esc_html($label); ?></label>
            <input id="<?php echo esc_attr($option); ?>" name="<?php echo esc_attr($option); ?>" type="password" class="regular-text code sympress-input" value="" autocomplete="new-password" <?php FieldOwnership::attributes($option); ?> />
            <span class="sympress-field__description"><?php echo esc_html(trim($description . ' ' . ($stored ? __('A value is stored. Leave empty to keep it.', WordPressCacheSettings::TEXT_DOMAIN) : __('Nothing stored yet.', WordPressCacheSettings::TEXT_DOMAIN)))); ?></span>
            <?php if ($stored) : ?>
                <label><input type="checkbox" name="<?php echo esc_attr($option . '_clear'); ?>" value="1" <?php FieldOwnership::attributes($option); ?> /> <?php echo esc_html__('Delete the stored value', WordPressCacheSettings::TEXT_DOMAIN); ?></label>
            <?php endif; ?>
        </div>
        <?php
    }
}
