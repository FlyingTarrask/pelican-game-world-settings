<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\I18n;

final class Locale
{
    public static function normalize(?string $locale): string
    {
        $locale = str_replace('_', '-', trim((string) $locale));

        if ($locale === '') {
            return 'en';
        }

        $lower = strtolower($locale);

        if ($lower === 'pt-br' || $lower === 'pt') {
            return 'pt-BR';
        }

        if (str_starts_with($lower, 'en')) {
            return 'en';
        }

        return 'en';
    }
}
