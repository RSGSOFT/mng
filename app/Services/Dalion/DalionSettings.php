<?php

namespace App\Services\Dalion;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use SensitiveParameter;
use Throwable;

/**
 * The 1C connection and the company-wide 1C references, kept as `settings` rows under "dalion.".
 * A saved value wins over the .env default (config/dalion.php). The service password is stored
 * encrypted and is only ever handed to the OData client: never to the browser, never to a log.
 * Each reference is stored as the 1C GUID plus the name it had when chosen, so the settings page
 * can show the choice while 1C does not answer.
 */
class DalionSettings
{
    public const URL = 'dalion.odata_url';

    public const LOGIN = 'dalion.service_login';

    public const PASSWORD = 'dalion.service_password';

    /** Company-wide references the administrator chooses from 1C lists. */
    public const REFERENCES = ['price_category_sell', 'price_category_purchase', 'warehouse_main', 'firm', 'currency'];

    /** Without these the app cannot sell; the purchase price category is optional. */
    public const REQUIRED_REFERENCES = ['price_category_sell', 'warehouse_main', 'firm', 'currency'];

    public function url(): ?string
    {
        $url = DalionConnection::normalizeUrl((string) ($this->stored(self::URL) ?? config('dalion.odata_url')));

        return $url !== '' ? $url : null;
    }

    public function login(): ?string
    {
        $login = trim((string) ($this->stored(self::LOGIN) ?? config('dalion.service_login')));

        return $login !== '' ? $login : null;
    }

    public function hasPassword(): bool
    {
        return $this->password() !== null;
    }

    /** True when the address in effect is the .env default (nothing saved in settings yet). */
    public function urlFromEnv(): bool
    {
        return $this->stored(self::URL) === null && $this->url() !== null;
    }

    /**
     * The connection the app uses when it does not act for a signed-in person; null until the
     * address, the service login and its password are all present.
     */
    public function connection(): ?DalionConnection
    {
        $url = $this->url();
        $login = $this->login();
        $password = $this->password();

        return $url !== null && $login !== null && $password !== null ? DalionConnection::fromCredentials($url, $login, $password) : null;
    }

    /**
     * A connection for values that are not saved yet (the "Check" button). An empty password means
     * "the saved one"; null when there is none.
     */
    public function connectionFor(string $url, string $login, #[SensitiveParameter] ?string $password = null): ?DalionConnection
    {
        $password = $password === null || $password === '' ? $this->password() : $password;

        return $password !== null ? DalionConnection::fromCredentials($url, trim($login), $password) : null;
    }

    public function isConfigured(): bool
    {
        return $this->connection() !== null;
    }

    /** Configured, and the sell price category, main warehouse, firm and currency are chosen. */
    public function isComplete(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        foreach (self::REQUIRED_REFERENCES as $name) {
            if ($this->reference($name) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * An empty password keeps the saved one.
     */
    public function saveConnection(string $url, string $login, #[SensitiveParameter] ?string $password = null, ?User $user = null): void
    {
        $values = [self::URL => DalionConnection::normalizeUrl($url), self::LOGIN => trim($login)];

        if ($password !== null && $password !== '') {
            $values[self::PASSWORD] = Crypt::encryptString($password);
        }

        Setting::putMany($values, $user);
    }

    /**
     * One chosen 1C reference, or null when nothing is chosen.
     *
     * @return array{id: string, name: string}|null
     */
    public function reference(string $name): ?array
    {
        $id = $this->stored('dalion.'.$name);

        return $id === null ? null : ['id' => $id, 'name' => (string) $this->stored('dalion.'.$name.'_name')];
    }

    /**
     * @return array<string, array{id: string, name: string}|null>
     */
    public function references(): array
    {
        $references = [];

        foreach (self::REFERENCES as $name) {
            $references[$name] = $this->reference($name);
        }

        return $references;
    }

    /**
     * Store the chosen references; null clears one. Names outside REFERENCES are ignored.
     *
     * @param  array<string, array{id: string, name: string}|null>  $choices
     */
    public function saveReferences(array $choices, ?User $user = null): void
    {
        $values = [];

        foreach (self::REFERENCES as $name) {
            if (! array_key_exists($name, $choices)) {
                continue;
            }

            $values['dalion.'.$name] = $choices[$name] === null ? null : mb_strtolower($choices[$name]['id']);
            $values['dalion.'.$name.'_name'] = $choices[$name] === null ? null : $choices[$name]['name'];
        }

        Setting::putMany($values, $user);
    }

    private function password(): ?string
    {
        $stored = $this->stored(self::PASSWORD);

        if ($stored === null) {
            $fromEnv = (string) config('dalion.service_password');

            return $fromEnv !== '' ? $fromEnv : null;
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

        return $value === null || trim($value) === '' ? null : $value;
    }
}
