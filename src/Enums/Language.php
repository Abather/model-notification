<?php

namespace Abather\ModelNotification\Enums;

enum Language: string
{
    case Ar = 'ar';
    case En = 'en';
    case Fr = 'fr';
    case Es = 'es';
    case De = 'de';
    case It = 'it';
    case Pt = 'pt';
    case Nl = 'nl';
    case Ru = 'ru';
    case Tr = 'tr';
    case Ur = 'ur';
    case Fa = 'fa';
    case Id = 'id';
    case Ms = 'ms';
    case Zh = 'zh';
    case Hi = 'hi';

    /**
     * All language values as plain strings.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Native language name, handy for select fields.
     */
    public function label(): string
    {
        return match ($this) {
            self::Ar => 'العربية',
            self::En => 'English',
            self::Fr => 'Français',
            self::Es => 'Español',
            self::De => 'Deutsch',
            self::It => 'Italiano',
            self::Pt => 'Português',
            self::Nl => 'Nederlands',
            self::Ru => 'Русский',
            self::Tr => 'Türkçe',
            self::Ur => 'اردو',
            self::Fa => 'فارسی',
            self::Id => 'Indonesia',
            self::Ms => 'Melayu',
            self::Zh => '中文',
            self::Hi => 'हिन्दी',
        };
    }

    /**
     * Options keyed by language value, ready for Filament or HTML selects.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
