<?php

namespace App\Http\Requests;

use App\Support\SettingFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * System Settings > Branding (L19, plan D28): the logo file only (SettingFieldRules::logoRules). Errors in this form's own
 * bag (settingsBrand). Nothing else is read: the stored name is made by the server (UploadedFile::hashName(), 40 random
 * characters and the extension guessed from the content), never the client's file name or type.
 */
class UploadLogoRequest extends FormRequest
{
    protected $errorBag = 'settingsBrand';

    protected $redirectRoute = 'settings.edit';

    /** The route allows the Administrator only (role:ADMIN, before anything else). */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return SettingFieldRules::logoRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return SettingFieldRules::logoMessages();
    }

    /** The validated logo file. */
    public function logoFile(): UploadedFile
    {
        return $this->file('logo_file');
    }
}
