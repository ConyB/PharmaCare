<?php

return [

    /*
    | The PRIVATE disk the pharmacy logo is stored on (L19, plan D28 decision 2), at logos/<organization id>/<random>.<ext>.
    | Locally this is the `local` disk (storage/app/private, never served directly). On Laravel Cloud attach a PRIVATE
    | Object Storage bucket, give it a disk name in config/filesystems.php and set BRANDING_DISK to that name (L21).
    | The logo is never given a storage URL: the app serves it through its own route (branding.logo), which checks the
    | organization and the current file name. A public disk is refused (App\Support\Brand::logoDisk()).
    */
    'disk' => env('BRANDING_DISK', 'local'),

];
