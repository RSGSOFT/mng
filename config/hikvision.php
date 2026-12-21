<?php

/*
|--------------------------------------------------------------------------
| Attendance terminal (Hikvision face recognition terminal, ISAPI)
|--------------------------------------------------------------------------
|
| The address, the login and the password of the device are typed by the administrator in
| Settings > Attendance terminal and kept in the settings table ("hikvision.address", ...); the
| password is stored encrypted and is never written into a file. Only the waiting times live here.
|
*/

return [

    /* Seconds: one request, and opening the connection. The device is on the local network. */
    'timeout' => (int) env('HIKVISION_TIMEOUT', 10),
    'connect_timeout' => (int) env('HIKVISION_CONNECT_TIMEOUT', 4),

    /* The device clock may differ from the server clock by this many seconds before a warning. */
    'clock_tolerance' => (int) env('HIKVISION_CLOCK_TOLERANCE', 120),

];
