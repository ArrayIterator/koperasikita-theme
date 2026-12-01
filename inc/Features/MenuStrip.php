<?php

declare(strict_types=1);

namespace KoperasiKita\Features;

/**
 * Mobile menu strip: the Primary menu as one horizontally
 * scrollable row under the navbar, mobile only. The checkbox
 * turns it on; the mode picks whether it follows the navbar
 * (sticky, inside .kk-nav-wrap) or stands alone (outside the
 * wrap, scrolling away on its own).
 */
final class MenuStrip
{
    public const MODE_FOLLOW = 'follow';
    public const MODE_STANDALONE = 'standalone';

    public static function register(): void
    {
        // The strip renders from template-parts/header/menu-strip.php;
        // nothing to hook.
    }

    public static function isEnabled(): bool
    {
        return (bool) \KK\ThemeMod::get('kk_mobile_menu_strip', false);
    }

    public static function mode(): string
    {
        $mode = (string) \KK\ThemeMod::get('kk_mobile_menu_strip_mode', self::MODE_FOLLOW);

        return in_array($mode, [self::MODE_FOLLOW, self::MODE_STANDALONE], true) ? $mode : self::MODE_FOLLOW;
    }

    public static function followsNav(): bool
    {
        return self::isEnabled() && self::mode() === self::MODE_FOLLOW;
    }

    public static function isStandalone(): bool
    {
        return self::isEnabled() && self::mode() === self::MODE_STANDALONE;
    }
}
