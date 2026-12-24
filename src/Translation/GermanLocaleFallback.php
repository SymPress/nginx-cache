<?php

declare(strict_types=1);

namespace SymPress\NginxCache\Translation;

use SymPress\NginxCache\Settings\WordPressCacheSettings;

/** Uses the German translation for formal, Austrian and Swiss German as well. */
final readonly class GermanLocaleFallback
{
    public function file(string $file, string $domain): string
    {
        if ($domain !== WordPressCacheSettings::TEXT_DOMAIN || is_readable($file)) {
            return $file;
        }

        return (string) preg_replace('/-de_[A-Za-z_]+\.mo$/D', '-de_DE.mo', $file);
    }
}
