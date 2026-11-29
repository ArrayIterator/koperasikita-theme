<?php

declare(strict_types=1);

namespace KK;

/**
 * Cached theme-mod access.
 *
 * get_theme_mod() reads the whole theme_mods_{stylesheet} option and
 * unserializes it on every call, so a page that reads dozens of mods
 * pays that cost dozens of times. This class loads the mods array
 * once per request and serves every read from it.
 *
 * The Customizer preview is the exception: unsaved preview values
 * arrive through the theme_mod_{$name} filter, which only
 * get_theme_mod() applies, so get() and set() call the WordPress
 * functions directly while is_customize_preview() is true.
 */
final class ThemeMod
{
    /**
     * The cached mods array, or null while it has not been loaded.
     * Nullable (rather than an uninitialized array) because the
     * cache is dropped by assigning null again: PHP forbids
     * unsetting a static property, so null is the only way to mark
     * it unloaded and let mods() reload it on the next read.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $mods = null;

    /**
     * The whole mods array, loaded once per request.
     *
     * get_theme_mods() returns false when no mods are set yet; the
     * array return type stays honest by coercing that to [].
     *
     * @return array<string, mixed>
     */
    public static function mods(): array
    {
        return self::$mods ??= (is_array($loaded = get_theme_mods()) ? $loaded : []);
    }

    public static function get(string $name, mixed $default = false): mixed
    {
        if (is_customize_preview()) {
            return get_theme_mod($name, $default);
        }

        $mods = self::mods();

        return $mods[$name] ?? $default;
    }

    public static function set(string $name, mixed $value): void
    {
        if (is_customize_preview()) {
            set_theme_mod($name, $value);

            return;
        }

        // mods() returns by value, so the write-back is what keeps
        // the cached array in step: assigning straight onto the
        // return value is a fatal error in PHP, and without the
        // write-back the assignment would land on a throwaway copy
        // and the next get() would read the old value.
        $mods = self::mods();
        $mods[$name] = $value;
        self::$mods = $mods;

        set_theme_mod($name, $value);
    }

    /** Drop the cached array so the next read loads it fresh. */
    public static function flush(): void
    {
        self::$mods = null;
    }

    /**
     * Keep the cache honest when anything writes the mods option
     * without going through set(): a direct set_theme_mod() (or the
     * Customizer save) updates the option, and this hook drops the
     * cached array so the next read sees the new values.
     */
    public static function register(): void
    {
        add_action('updated_option', static function (string $option): void {
            if ($option === 'theme_mods_' . get_stylesheet()) {
                self::flush();
            }
        });
    }
}
