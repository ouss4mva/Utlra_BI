<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Type d'appareil déduit du User-Agent, côté serveur uniquement (jamais lu depuis un formulaire).
 * Règle simple : tablette, sinon mobile, sinon ordinateur.
 */
final class DeviceDetector
{
    private const TABLET = '/ipad|tablet|playbook|silk|kindle|nexus (7|9|10)|sm-t\d|android(?!.*mobile)/i';
    private const MOBILE = '/mobi|iphone|ipod|android.*mobile|blackberry|bb10|opera mini|iemobile|windows phone|webos/i';

    /** @return 'tablet'|'mobile'|'desktop' */
    public static function detect(string $userAgent): string
    {
        if ($userAgent !== '' && preg_match(self::TABLET, $userAgent)) {
            return 'tablet';
        }
        if ($userAgent !== '' && preg_match(self::MOBILE, $userAgent)) {
            return 'mobile';
        }
        return 'desktop';
    }
}
