<?php

namespace App\Support;

final class AdminLocale
{
    public const ZH_CN = 'zh_CN';

    public const EN = 'en';

    public const DEFAULT = self::ZH_CN;

    public const SESSION_KEY = 'admin_locale';

    public const COOKIE_NAME = 'admin_locale';

    /**
     * @return list<string>
     */
    public static function supported(): array
    {
        return [
            self::ZH_CN,
            self::EN,
        ];
    }

    public static function isSupported(?string $locale): bool
    {
        return is_string($locale) && in_array($locale, self::supported(), true);
    }

    public static function normalize(?string $locale): string
    {
        return self::isSupported($locale) ? $locale : self::DEFAULT;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::ZH_CN => '简体中文',
            self::EN => 'English',
        ];
    }

    public static function shortLabel(string $locale): string
    {
        return match ($locale) {
            self::EN => 'EN',
            default => '中文',
        };
    }

    public static function carbonLocale(string $locale): string
    {
        return match ($locale) {
            self::EN => 'en',
            default => 'zh_CN',
        };
    }
}
