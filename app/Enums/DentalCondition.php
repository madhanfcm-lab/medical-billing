<?php

namespace App\Enums;

/** What is recorded on a tooth. The newest non-voided finding of a tooth is its current condition on the chart. */
enum DentalCondition: string
{
    case Healthy = 'healthy';
    case Caries = 'caries';
    case Filling = 'filling';
    case Crown = 'crown';
    case RootCanal = 'root_canal';
    case Implant = 'implant';
    case Bridge = 'bridge';
    case Sealant = 'sealant';
    case Fractured = 'fractured';
    case Impacted = 'impacted';
    case Missing = 'missing';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Healthy => __('Healthy'),
            self::Caries => __('Caries (decay)'),
            self::Filling => __('Existing filling'),
            self::Crown => __('Existing crown'),
            self::RootCanal => __('Root canal treated'),
            self::Implant => __('Implant'),
            self::Bridge => __('Bridge'),
            self::Sealant => __('Sealant'),
            self::Fractured => __('Fractured'),
            self::Impacted => __('Impacted'),
            self::Missing => __('Missing / extracted'),
            self::Other => __('Other finding'),
        };
    }

    /** Fill colour of the tooth on the chart. */
    public function color(): string
    {
        return match ($this) {
            self::Healthy => '#ffffff',
            self::Caries => '#f4a3a3',
            self::Filling => '#9ec5fe',
            self::Crown => '#f7d774',
            self::RootCanal => '#c8a2e8',
            self::Implant => '#9fd8cf',
            self::Bridge => '#ffc999',
            self::Sealant => '#b7e4c7',
            self::Fractured => '#e57373',
            self::Impacted => '#d3b8a0',
            self::Missing => '#e5e7eb',
            self::Other => '#cfd8dc',
        };
    }

    /** A tooth that is not (or no longer) in the mouth. */
    public function isAbsent(): bool
    {
        return $this === self::Missing;
    }

    /** A restoration or prosthesis that already exists. */
    public function isRestoration(): bool
    {
        return in_array($this, [self::Filling, self::Crown, self::RootCanal, self::Implant, self::Bridge, self::Sealant], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
