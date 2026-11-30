<?php namespace App\Support;

/**
 * Normalised identity extracted from a Socialite user.
 *
 * Socialite exposes mapped attributes on the object itself, not through a
 * `user` property. Older code in this application dereferenced `->user` for
 * vkontakte and google, which crashes with current Socialite versions. Raw
 * provider fields are accepted as a fallback so existing sessions keep working.
 */
final class SocialProfile
{
    /**
     * Verified social identities are stored as `provider:providerId` in the
     * same `users.user_id` column that password registrations write to.
     * Local registrations must never be able to contain that separator, or a
     * player can pre-register a victim's future social identity and take over
     * the account (and its balance) when the victim signs in.
     */
    public const LOCAL_USER_ID_PATTERN = '/^[^:]+$/u';

    public static function isValidLocalUserId(string $userId): bool
    {
        return preg_match(self::LOCAL_USER_ID_PATTERN, $userId) === 1;
    }

    public function __construct(
        public readonly string $provider,
        public readonly string $providerId,
        public readonly string $name,
        public readonly string $avatar,
    ) {
    }

    public static function fromSocialite(object $user, string $provider): self
    {
        $raw = isset($user->user) && is_object($user->user) ? $user->user : null;

        $providerId = self::firstNonEmpty([
            $user->id ?? null,
            $raw->id ?? null,
        ]);

        $name = trim(self::firstNonEmpty([
            $user->name ?? null,
            $user->nickname ?? null,
            isset($raw->first_name, $raw->last_name)
                ? trim($raw->first_name.' '.$raw->last_name)
                : null,
            $raw->displayName ?? null,
            $raw->name ?? null,
        ], ''));

        $avatar = self::firstNonEmpty([
            $user->avatar ?? null,
            $raw->photo_max ?? null,
            $raw->photo_200 ?? null,
            $raw->picture ?? null,
            isset($raw->image) && is_object($raw->image) ? ($raw->image->url ?? null) : null,
        ], '');

        return new self(
            strtolower($provider),
            $providerId !== '' ? $providerId : 'unknown',
            $name !== '' ? $name : 'Player',
            $avatar,
        );
    }

    /**
     * Provider-scoped value for the legacy `users.user_id` column.
     *
     * Provider ids are only unique inside their own provider. Namespacing them
     * stops a vkontakte id from resolving to a facebook/google account (and the
     * reverse), which would otherwise hand one player control of another.
     */
    public function identity(): string
    {
        return $this->provider.':'.$this->providerId;
    }

    /**
     * Legacy rows stored the bare provider id; keep accepting them for existing
     * accounts so upgrading does not duplicate or lock out players. Callers
     * MUST only match the bare id against passwordless (social-created) rows,
     * otherwise a password registration with the same string becomes a social
     * login for the attacker.
     *
     * @return string[]
     */
    public function lookupIds(): array
    {
        return array_values(array_unique([$this->identity(), $this->providerId]));
    }

    private static function firstNonEmpty(array $values, string $default = ''): string
    {
        foreach ($values as $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (is_scalar($value)) {
                return (string) $value;
            }
        }

        return $default;
    }
}
