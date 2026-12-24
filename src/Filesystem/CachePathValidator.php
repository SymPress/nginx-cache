<?php

declare(strict_types=1);

namespace SymPress\NginxCache\Filesystem;

use SymPress\NginxCache\Settings\WordPressCacheSettings;
use SymPress\NginxCache\Value\PathValidation;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

final readonly class CachePathValidator
{
    public const string SENTINEL_FILE = '.sympress-nginx-cache-root';

    public function __construct(
        private Filesystem $filesystem,
    ) {
    }

    public function validate(string $path, bool $createMissing = false, bool $destructiveOperation = false): PathValidation
    {
        $path = $this->normalizePath($path);
        $errors = [];
        $warnings = [];

        if ($path === '') {
            return new PathValidation($path, [__('Cache path is not configured.', WordPressCacheSettings::TEXT_DOMAIN)]);
        }

        if (!$this->filesystem->isAbsolutePath($path)) {
            $errors[] = __('Cache path must be absolute.', WordPressCacheSettings::TEXT_DOMAIN);
        }

        if ($this->isProtectedPath($path)) {
            $errors[] = __('Cache path points to a protected project or system directory.', WordPressCacheSettings::TEXT_DOMAIN);
        }

        if ($errors !== []) {
            return new PathValidation($path, $errors);
        }

        if (!is_dir($path) && $createMissing) {
            try {
                $this->filesystem->mkdir($path, 0775);

                if ($destructiveOperation) {
                    $this->filesystem->touch(sprintf('%s/%s', $path, self::SENTINEL_FILE));
                }
            } catch (IOExceptionInterface $exception) {
                $errors[] = sprintf(__('Cache directory could not be created: %s', WordPressCacheSettings::TEXT_DOMAIN), $exception->getMessage());
            }
        }

        if (!file_exists($path)) {
            $errors[] = __('Cache directory does not exist.', WordPressCacheSettings::TEXT_DOMAIN);
        } elseif (is_link($path)) {
            $errors[] = __('Cache path must not be a symbolic link.', WordPressCacheSettings::TEXT_DOMAIN);
        } elseif (!is_dir($path)) {
            $errors[] = __('Cache path is not a directory.', WordPressCacheSettings::TEXT_DOMAIN);
        } elseif (!is_readable($path)) {
            $errors[] = __('Cache directory is not readable.', WordPressCacheSettings::TEXT_DOMAIN);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Purging requires the local process to write the validated private cache root.
        } elseif (!is_writable($path)) {
            $errors[] = __('Cache directory is not writable.', WordPressCacheSettings::TEXT_DOMAIN);
        }

        if ($errors !== [] || !is_dir($path)) {
            return new PathValidation($path, $errors, $warnings);
        }

        if ($destructiveOperation && !$this->isTrustedPurgeRoot($path)) {
            $errors[] = sprintf(
                __('Cache directory is not marked as a managed Nginx cache root. Add %s or use a common Nginx cache file layout before purging.', WordPressCacheSettings::TEXT_DOMAIN),
                self::SENTINEL_FILE,
            );

            return new PathValidation($path, $errors, $warnings);
        }

        $shapeWarning = $this->shapeWarning($path);

        if ($shapeWarning !== null) {
            $warnings[] = $shapeWarning;
        }

        return new PathValidation($path, [], $warnings);
    }

    private function shapeWarning(string $path): ?string
    {
        if ($this->hasSentinel($path)) {
            return null;
        }

        try {
            $finder = (new Finder())
                ->files()
                ->ignoreDotFiles(false)
                ->ignoreVCS(false)
                ->depth('<= 3')
                ->in($path);

            $checked = 0;

            foreach ($finder as $file) {
                ++$checked;
                $name = $file->getFilename();

                if (str_contains($name, '.')) {
                    continue;
                }

                if (strlen($name) === 32 && ctype_xdigit($name)) {
                    if ($checked >= 64) {
                        return null;
                    }
                    continue;
                }

                return __('Some files do not look like common Nginx cache entries.', WordPressCacheSettings::TEXT_DOMAIN);
            }

            return $checked === 0 ? null : null;
        } catch (\Throwable $exception) {
            return sprintf(__('Cache directory could not be inspected: %s', WordPressCacheSettings::TEXT_DOMAIN), $exception->getMessage());
        }
    }

    private function isProtectedPath(string $path): bool
    {
        $path = $this->canonicalPath($path);

        if ($path === '/' || preg_match('#^[A-Z]:/?$#i', $path) === 1) {
            return true;
        }

        foreach ($this->protectedDirectories() as $protectedDirectory) {
            $protectedDirectory = $this->canonicalPath($protectedDirectory);

            if (
                $protectedDirectory !== ''
                && ($path === $protectedDirectory || str_starts_with($path . '/', $protectedDirectory . '/'))
            ) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function protectedDirectories(): array
    {
        $directories = ['/', '/etc', '/bin', '/sbin', '/usr', '/var/www', '/var/www/html', '/home', '/Users'];

        foreach (['ABSPATH', 'WP_CONTENT_DIR', 'WP_PLUGIN_DIR', 'WPMU_PLUGIN_DIR'] as $constant) {
            if (!defined($constant)) {
                continue;
            }

            $directories[] = (string) constant($constant);
        }

        if (function_exists('get_theme_root')) {
            $directories[] = (string) get_theme_root();
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Server filesystem path adds a deletion-deny boundary; transforming it could remove that protection.
        if (isset($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve the exact server filesystem deletion-deny boundary; this value is never rendered.
            $directories[] = $_SERVER['DOCUMENT_ROOT'];
        }

        $cwd = getcwd();

        if (is_string($cwd)) {
            $directories[] = $cwd;
        }

        return array_values(array_unique(array_filter($directories, static fn (string $directory): bool => $directory !== '')));
    }

    private function isTrustedPurgeRoot(string $path): bool
    {
        return $this->hasSentinel($path)
            || $this->containsOnlyInternalFiles($path)
            || $this->hasCommonNginxCacheShape($path);
    }

    private function hasSentinel(string $path): bool
    {
        return is_file(sprintf('%s/%s', rtrim($path, '/'), self::SENTINEL_FILE));
    }

    private function containsOnlyInternalFiles(string $path): bool
    {
        try {
            $iterator = new \FilesystemIterator($path, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME);

            foreach ($iterator as $entry) {
                if (!is_string($entry)) {
                    return false;
                }

                if (!in_array(basename($entry), [self::SENTINEL_FILE, '.sympress-nginx-cache.lock'], true)) {
                    return false;
                }
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function hasCommonNginxCacheShape(string $path): bool
    {
        try {
            $finder = (new Finder())
                ->ignoreDotFiles(false)
                ->ignoreVCS(false)
                ->in($path);

            $checked = 0;
            $cacheEntries = 0;
            $cacheFiles = 0;
            $emptyLevels = true;

            foreach ($finder as $file) {
                if (++$checked > 200) {
                    break;
                }

                $name = $file->getFilename();

                if ($file->isLink()) {
                    return false;
                }

                if (in_array($name, ['.sympress-nginx-cache.lock', self::SENTINEL_FILE], true)) {
                    continue;
                }

                if ($file->isDir()) {
                    // Nginx retains its hexadecimal levels after expiring the last entry.
                    if (preg_match('/^[a-f0-9]{1,3}$/iD', $name) !== 1 || substr_count($file->getRelativePathname(), '/') > 2) {
                        $emptyLevels = false;
                    }
                    ++$cacheEntries;

                    continue;
                }

                if ($file->isFile() && strlen($name) === 32 && ctype_xdigit($name)) {
                    ++$cacheEntries;
                    ++$cacheFiles;

                    continue;
                }

                return false;
            }

            return $cacheFiles > 0 || ($cacheEntries > 0 && $emptyLevels);
        } catch (\Throwable) {
            return false;
        }
    }

    private function normalizePath(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path));

        if ($path === '/') {
            return '/';
        }

        return rtrim($path, '/');
    }

    private function canonicalPath(string $path): string
    {
        $realPath = realpath($path);

        if (is_string($realPath)) {
            $path = $realPath;
        }

        return $this->normalizePath($path);
    }
}
