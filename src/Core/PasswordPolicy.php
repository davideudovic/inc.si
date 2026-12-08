<?php
declare(strict_types=1);

namespace App\Core;

/** One password rule set for every place a password is set (My account, Users). */
final class PasswordPolicy
{
    public const MIN = 12;
    public const MAX_BYTES = 72; // bcrypt ignores everything after 72 bytes

    private const COMMON = [
        'password', 'geslo', 'incrementum', 'qwerty', 'qwertz', 'letmein', 'welcome', 'admin', 'administrator',
        'test123', 'testtest', 'changeme', 'iloveyou', 'monkey', 'dragon', 'football', 'sunshine', 'princess',
        '123456789012', '1234567890', '0987654321', 'abcdefghijkl', 'aaaaaaaaaaaa', 'kriptovalute', 'bitcoin',
    ];

    public static function help(): string
    {
        return 'At least ' . self::MIN . ' characters. A short sentence is easy to remember and hard to guess, e.g. "Kava ob 7 je najboljša".';
    }

    /** Error message, or null when the password is acceptable. */
    public static function check(string $password, string $email = '', string $name = ''): ?string
    {
        if (mb_strlen($password) < self::MIN) {
            return 'The password must be at least ' . self::MIN . ' characters long.';
        }
        if (strlen($password) > self::MAX_BYTES) {
            return 'The password is too long (max. ' . self::MAX_BYTES . ' bytes; accented letters count double).';
        }
        $lower = mb_strtolower($password);
        $plain = preg_replace('/[^a-z0-9]/', '', $lower) ?? '';
        foreach (self::COMMON as $w) {
            if ($lower === $w || $plain === $w || ($plain !== '' && str_starts_with($plain, $w) && strlen($plain) - strlen($w) <= 4)) {
                return 'This password is too common. Choose something less predictable.';
            }
        }
        if (count(array_unique(mb_str_split($password))) < 5) {
            return 'The password repeats too few different characters.';
        }
        $local = mb_strtolower(strstr($email, '@', true) ?: '');
        if (mb_strlen($local) >= 4 && str_contains($lower, $local)) {
            return 'The password must not contain your email address.';
        }
        foreach (preg_split('/\s+/', mb_strtolower(trim($name))) ?: [] as $part) {
            if (mb_strlen($part) >= 4 && str_contains($lower, $part)) {
                return 'The password must not contain your name.';
            }
        }
        return null;
    }
}
