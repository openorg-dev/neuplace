<?php

namespace App\Helpers;

class SubjectCleaner
{
    /**
     * Reply/forward prefixes, repeated ("Re: Fwd: ...") in English, Turkish and German clients.
     */
    private const PREFIX_PATTERN = '/^(?:(?:Re|Fwd|Fw|Ynt|İlt|AW|WG):\s*)+/iu';

    /**
     * One decorative emoji "cluster" piece: a pictograph (except ©, ®, ™, which belong to
     * product names), variation selector, zero-width joiner, keycap, skin tone, regional
     * indicator (flags) or tag character.
     */
    private const EMOJI_PIECE = '(?:(?![\x{00A9}\x{00AE}\x{2122}])\p{Extended_Pictographic}|[\x{FE0F}\x{FE0E}\x{200D}\x{20E3}\x{1F3FB}-\x{1F3FF}\x{1F1E6}-\x{1F1FF}\x{E0020}-\x{E007F}])';

    /**
     * Clean an update subject for display: strip reply/forward prefixes and the
     * decorative emoji newsletters put at the start or end ("🌦️ Headline", "Deals 🔥").
     *
     * Emoji inside the sentence are kept — there they often carry meaning. A subject
     * made only of emoji is returned unchanged rather than emptied.
     */
    public static function clean(?string $subject): ?string
    {
        if ($subject === null) {
            return null;
        }

        $original = trim($subject);
        $cleaned = $original;

        // Prefixes and emoji can interleave ("Re: 🔥 ...", "🔥 Fwd: ..."): repeat until stable.
        do {
            $previous = $cleaned;
            $cleaned = preg_replace(self::PREFIX_PATTERN, '', $cleaned) ?? $cleaned;
            $cleaned = preg_replace('/^(?:'.self::EMOJI_PIECE.'|\s)+/u', '', $cleaned) ?? $cleaned;
            $cleaned = preg_replace('/(?:'.self::EMOJI_PIECE.'|\s)+$/u', '', $cleaned) ?? $cleaned;
        } while ($cleaned !== $previous);

        return $cleaned === '' ? $original : $cleaned;
    }
}
