<?php

namespace App\Services\Dalion;

use SensitiveParameter;

/**
 * Where and as whom the app calls 1C: the OData address and the HTTP Basic token of one 1C user
 * (the service login, or later a signed-in person's stored token). The token is only base64 and is
 * as sensitive as the password: never log it and never send it to the browser.
 */
final readonly class DalionConnection
{
    private function __construct(public string $url, #[SensitiveParameter] private string $token) {}

    /**
     * The login and password are joined as UTF-8 bytes, so Cyrillic 1C logins work.
     */
    public static function fromCredentials(string $url, string $login, #[SensitiveParameter] string $password): self
    {
        return new self(self::normalizeUrl($url), base64_encode($login.':'.$password));
    }

    /**
     * @param  string  $token  base64 of "login:password", as stored for a person
     */
    public static function fromToken(string $url, #[SensitiveParameter] string $token): self
    {
        return new self(self::normalizeUrl($url), $token);
    }

    public static function normalizeUrl(string $url): string
    {
        return rtrim(trim($url), '/');
    }

    public function authorizationHeader(): string
    {
        return 'Basic '.$this->token;
    }

    /**
     * Keeps the token out of dumps and debug output.
     *
     * @return array{url: string}
     */
    public function __debugInfo(): array
    {
        return ['url' => $this->url];
    }
}
