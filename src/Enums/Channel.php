<?php

namespace Abather\ModelNotification\Enums;

enum Channel: string
{
    case Email = 'email';
    case Sms = 'sms';
    case Push = 'push';
    case WhatsApp = 'whatsapp';
    case Telegram = 'telegram';
    case InApp = 'in_app';
    case Database = 'database';
    case Slack = 'slack';

    /**
     * All channel values as plain strings.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Human readable label, handy for select fields and variable pickers.
     */
    public function label(): string
    {
        return match ($this) {
            self::Email => 'Email',
            self::Sms => 'SMS',
            self::Push => 'Push',
            self::WhatsApp => 'WhatsApp',
            self::Telegram => 'Telegram',
            self::InApp => 'In-App',
            self::Database => 'Database',
            self::Slack => 'Slack',
        };
    }

    /**
     * Options keyed by channel value, ready for Filament or HTML selects.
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
