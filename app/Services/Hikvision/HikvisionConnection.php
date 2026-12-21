<?php

namespace App\Services\Hikvision;

use Illuminate\Http\Client\PendingRequest;
use SensitiveParameter;

/**
 * Where and as whom the app calls the attendance terminal: its address on the local network and the
 * device login (HTTP Digest). The password never leaves this object except into the request itself:
 * never log it and never send it to the browser.
 */
final readonly class HikvisionConnection
{
    public function __construct(
        public string $address,
        private string $login,
        #[SensitiveParameter] private string $password,
        public bool $acceptOwnCertificate = true,
    ) {}

    /**
     * "192.168.1.135" becomes "https://192.168.1.135": the terminal answers over HTTPS only.
     */
    public static function normalizeAddress(string $address): string
    {
        $address = rtrim(trim($address), '/');

        if ($address !== '' && preg_match('/^https?:\/\//i', $address) !== 1) {
            $address = 'https://'.$address;
        }

        return $address;
    }

    /**
     * Put the device login on a request. The terminal signs its HTTPS with a certificate it made
     * itself, so checking that certificate is switched off only when the administrator allowed it.
     */
    public function authorize(PendingRequest $request): PendingRequest
    {
        $request = $request->withDigestAuth($this->login, $this->password);

        return $this->acceptOwnCertificate ? $request->withoutVerifying() : $request;
    }

    /**
     * Keeps the password out of dumps and debug output.
     *
     * @return array{address: string}
     */
    public function __debugInfo(): array
    {
        return ['address' => $this->address];
    }
}
