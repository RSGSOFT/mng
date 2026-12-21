<?php

namespace App\Services\Hikvision;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use SensitiveParameter;
use Throwable;

/**
 * The connection to the attendance terminal, kept as `settings` rows under "hikvision.". There is
 * one device. The device password is stored encrypted and is only ever handed to the client: never
 * to the browser, never to a log, never to a file.
 */
class HikvisionSettings
{
    public const ADDRESS = 'hikvision.address';

    public const LOGIN = 'hikvision.login';

    public const PASSWORD = 'hikvision.password';

    public const ACCEPT_OWN_CERTIFICATE = 'hikvision.accept_own_certificate';

    public function address(): ?string
    {
        $address = HikvisionConnection::normalizeAddress((string) $this->stored(self::ADDRESS));

        return $address !== '' ? $address : null;
    }

    public function login(): ?string
    {
        return $this->stored(self::LOGIN);
    }

    public function hasPassword(): bool
    {
        return $this->password() !== null;
    }

    /** On until the administrator switches it off: the terminal ships with a self-made certificate. */
    public function acceptsOwnCertificate(): bool
    {
        return ($this->stored(self::ACCEPT_OWN_CERTIFICATE) ?? '1') === '1';
    }

    /** Null until the address, the login and the password are all saved. */
    public function connection(): ?HikvisionConnection
    {
        $address = $this->address();
        $login = $this->login();
        $password = $this->password();

        return $address !== null && $login !== null && $password !== null
            ? new HikvisionConnection($address, $login, $password, $this->acceptsOwnCertificate())
            : null;
    }

    /**
     * A connection for values that are not saved yet (the "Check" button). An empty password means
     * "the saved one"; null when there is none.
     */
    public function connectionFor(string $address, string $login, #[SensitiveParameter] ?string $password, bool $acceptOwnCertificate): ?HikvisionConnection
    {
        $password = $password === null || $password === '' ? $this->password() : $password;

        return $password !== null
            ? new HikvisionConnection(HikvisionConnection::normalizeAddress($address), trim($login), $password, $acceptOwnCertificate)
            : null;
    }

    public function isConfigured(): bool
    {
        return $this->connection() !== null;
    }

    /**
     * An empty password keeps the saved one.
     */
    public function save(string $address, string $login, #[SensitiveParameter] ?string $password, bool $acceptOwnCertificate, ?User $user = null): void
    {
        $values = [
            self::ADDRESS => HikvisionConnection::normalizeAddress($address),
            self::LOGIN => trim($login),
            self::ACCEPT_OWN_CERTIFICATE => $acceptOwnCertificate ? '1' : '0',
        ];

        if ($password !== null && $password !== '') {
            $values[self::PASSWORD] = Crypt::encryptString($password);
        }

        Setting::putMany($values, $user);
    }

    private function password(): ?string
    {
        $stored = $this->stored(self::PASSWORD);

        if ($stored === null) {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (Throwable) {
            return null;
        }
    }

    /** A saved setting; an empty value counts as not saved. */
    private function stored(string $key): ?string
    {
        $value = Setting::get($key);

        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
