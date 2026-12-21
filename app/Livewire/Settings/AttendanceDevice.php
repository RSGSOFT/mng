<?php

namespace App\Livewire\Settings;

use App\Models\Setting;
use App\Services\Hikvision\HikvisionConnection;
use App\Services\Hikvision\HikvisionException;
use App\Services\Hikvision\HikvisionGateway;
use App\Services\Hikvision\HikvisionSettings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Settings > Attendance terminal (administrators). The address of the Hikvision terminal on the
 * local network, the device login and its password (write-only: an empty field keeps the saved
 * one; the saved password never reaches the browser), with a "Check" that tests the typed values
 * and shows what the device says about itself. The app only reads from the device.
 */
#[Layout('layouts.app')]
class AttendanceDevice extends Component
{
    public string $address = '';

    public string $login = '';

    /** Only what the administrator has just typed; never filled from storage. */
    public string $password = '';

    public bool $acceptOwnCertificate = true;

    /** Result of the last "Check": null (not checked), "ok" or "failed". */
    #[Locked]
    public ?string $checkState = null;

    #[Locked]
    public string $checkMessage = '';

    /**
     * What the device answered at the last successful check.
     *
     * @var array{name: string, model: string, serial_number: string, firmware: string, device_time: ?string, is_terminal: bool, clock_is_off: bool, clock_is_manual: bool}|null
     */
    #[Locked]
    public ?array $device = null;

    public function mount(HikvisionSettings $settings): void
    {
        $this->authorize('manage', Setting::class);

        $this->address = (string) $settings->address();
        $this->login = (string) $settings->login();
        $this->acceptOwnCertificate = $settings->acceptsOwnCertificate();
    }

    /** Test the values typed now (an empty password field means the saved password). */
    public function check(HikvisionSettings $settings, HikvisionGateway $gateway): void
    {
        $this->authorize('manage', Setting::class);
        $this->validateConnection($settings);

        try {
            $connection = $settings->connectionFor($this->address, $this->login, $this->password, $this->acceptOwnCertificate)
                ?? throw new HikvisionException('not_configured');
            $status = $gateway->status($connection);

            $this->checkState = 'ok';
            $this->checkMessage = __('hikvision.check.ok');
            $this->device = [
                'name' => $status->name,
                'model' => $status->model,
                'serial_number' => $status->serialNumber,
                'firmware' => $status->firmware,
                'device_time' => $status->deviceTime?->format('d.m.Y H:i:s'),
                'is_terminal' => $status->isAttendanceTerminal(),
                'clock_is_off' => $status->clockIsOff(),
                'clock_is_manual' => $status->clockIsManual(),
            ];
        } catch (HikvisionException $exception) {
            $this->checkState = 'failed';
            $this->checkMessage = $exception->getMessage();
            $this->device = null;
        }
    }

    public function save(HikvisionSettings $settings): void
    {
        $this->authorize('manage', Setting::class);
        $this->validateConnection($settings);

        $settings->save($this->address, $this->login, $this->password, $this->acceptOwnCertificate, auth()->user());

        $this->address = (string) $settings->address();
        $this->login = (string) $settings->login();
        $this->password = '';
        session()->flash('status', __('hikvision.flash.saved'));
    }

    public function render(HikvisionSettings $settings): View
    {
        return view('livewire.settings.attendance-device', [
            'configured' => $settings->isConfigured(),
            'passwordSaved' => $settings->hasPassword(),
        ])->title(__('hikvision.title'));
    }

    private function validateConnection(HikvisionSettings $settings): void
    {
        $this->address = HikvisionConnection::normalizeAddress($this->address);
        $this->login = trim($this->login);

        $this->validate([
            'address' => ['required', 'string', 'max:255', 'regex:/^https?:\/\/[^\s\/?#@]+$/i'],
            'login' => ['required', 'string', 'max:64', 'not_regex:/:/'],
            'password' => [$settings->hasPassword() ? 'nullable' : 'required', 'string', 'max:255'],
            'acceptOwnCertificate' => ['boolean'],
        ], ['address.regex' => __('hikvision.errors.bad_address'), 'login.not_regex' => __('hikvision.errors.bad_login')], [
            'address' => __('hikvision.fields.address'),
            'login' => __('hikvision.fields.login'),
            'password' => __('hikvision.fields.password'),
        ]);
    }
}
