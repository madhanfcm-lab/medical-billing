<?php

namespace App\Enums;

enum InvestigationCategory: string
{
    case Laboratory = 'laboratory';
    case Imaging = 'imaging';
    case Ecg = 'ecg';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Laboratory => __('Laboratory / blood test'),
            self::Imaging => __('Imaging'),
            self::Ecg => __('ECG / cardiac test'),
            self::Other => __('Other diagnostic test'),
        };
    }

    /** The kind of document a result file is filed as. */
    public function documentCategory(): DocumentCategory
    {
        return match ($this) {
            self::Laboratory, self::Ecg => DocumentCategory::LabReport,
            self::Imaging => DocumentCategory::Imaging,
            self::Other => DocumentCategory::Other,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
