<?php

/*
| The attendance terminal (Hikvision face recognition terminal): Settings > Attendance terminal and
| the messages of App\Services\Hikvision\HikvisionException.
*/

return [

    'title' => 'Attendance terminal',
    'intro' => 'The address of the Hikvision terminal on the local network, the device login and its password.',
    'read_only_note' => 'The app only reads from the terminal. It changes nothing on the device: no people, no faces, no settings.',

    'status' => [
        'configured' => 'Configured',
        'not_configured' => 'Not configured',
    ],

    'sections' => [
        'connection' => 'Connection',
    ],

    'fields' => [
        'address' => 'Terminal IP address',
        'login' => 'Device login',
        'password' => 'Device password',
        'accept_own_certificate' => 'Accept the device\'s own certificate',
    ],

    'help' => [
        'address' => 'For example 192.168.1.135. The address is shown in the terminal\'s own menu, in the network section.',
        'login' => 'Usually admin: the account created when the terminal was activated.',
        'accept_own_certificate' => 'The terminal answers over HTTPS only and signs the connection with a certificate it made itself. Clear this only if a real certificate is installed on the terminal.',
    ],

    'password' => [
        'saved' => 'Saved',
        'keep_hint' => 'Leave the field empty to keep the saved password.',
        'not_saved' => 'Not saved',
    ],

    'actions' => [
        'check' => 'Test connection',
        'checking' => 'Testing…',
    ],

    'check' => [
        'ok' => 'The terminal answers.',
    ],

    'device' => [
        'model' => 'Model',
        'name' => 'Name',
        'serial_number' => 'Serial number',
        'firmware' => 'Firmware',
        'device_time' => 'Device clock',
    ],

    'warnings' => [
        'not_terminal' => 'The device at this address is not an attendance terminal but another Hikvision device (:model). Check the IP address.',
        'clock_is_off' => 'The terminal clock differs from the server clock. Arrival and leaving times will be recorded wrongly: correct the time in the terminal settings.',
        'clock_is_manual' => 'The terminal time is set by hand and will drift. Turn on automatic time synchronisation (NTP) on the terminal.',
    ],

    'flash' => [
        'saved' => 'The terminal connection is saved.',
    ],

    'errors' => [
        'unauthorized' => 'The terminal did not accept the login or password. Check them. After five wrong attempts the terminal locks sign-in for 30 minutes.',
        'forbidden' => 'This terminal user has no right to read. Use the device administrator account.',
        'use_https' => 'The terminal at ":address" answers over HTTPS only. Type the address without http:// or with https://.',
        'certificate' => 'The certificate of the terminal at ":address" was not accepted. Turn on "Accept the device\'s own certificate" or install a real certificate on the terminal.',
        'not_hikvision' => 'The device at ":address" is not a Hikvision device. Check the IP address.',
        'unreachable' => 'The terminal does not answer at ":address". Check that it is switched on, connected to the network and that the address is right.',
        'failed' => 'The terminal answered with error :status. Try again; if it repeats, restart the terminal.',
        'not_configured' => 'The terminal connection is not set up. Enter the address, login and password in Settings → Attendance terminal.',
        'bad_address' => 'Enter the terminal IP address, for example 192.168.1.135.',
        'bad_login' => 'The device login cannot contain a colon.',
    ],

];
