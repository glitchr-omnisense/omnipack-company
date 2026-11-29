<?php

namespace Base\Company;

/**
 * A SIREN, the nine digits INSEE gives a French company: read as people
 * write it ("552 032 534", "552.032.534"), kept as its digits, checked by
 * its Luhn key - La Poste's 356 000 000, which predates the key, aside.
 */
final class Siren
{
    private const LA_POSTE = '356000000';

    /** Its nine digits, separators taken out; null when there are not nine of them. */
    public static function normalize(?string $siren): ?string
    {
        $digits = preg_replace('/[\s.\-\x{00A0}\x{202F}]+/u', '', (string) $siren);

        return 1 === preg_match('/^\d{9}$/', $digits) ? $digits : null;
    }

    public static function isValid(?string $siren): bool
    {
        $siren = self::normalize($siren);
        if (null === $siren) {
            return false;
        }
        if (self::LA_POSTE === $siren) {
            return true;
        }
        $sum = 0;
        foreach (str_split(strrev($siren)) as $i => $digit) {
            $value = (int) $digit * (1 === $i % 2 ? 2 : 1);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return 0 === $sum % 10;
    }

    /**
     * Its French intra-EU VAT number: FR, the key ((12 + 3 × (SIREN mod 97)) mod 97, two digits), the SIREN
     * ("732829320" → "FR44732829320"); null for what is not a SIREN.
     */
    public static function toVatNumber(?string $siren): ?string
    {
        $siren = self::normalize($siren);

        return null === $siren ? null : sprintf('FR%02d%s', (12 + 3 * ((int) $siren % 97)) % 97, $siren);
    }

    /** "552032534" → "552 032 534", as it is printed. */
    public static function format(?string $siren): ?string
    {
        $siren = self::normalize($siren);

        return null === $siren ? null : implode(' ', str_split($siren, 3));
    }
}
