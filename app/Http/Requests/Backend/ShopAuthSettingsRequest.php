<?php

namespace App\Http\Requests\Backend;

use App\Support\ShopAuthSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ShopAuthSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('Master') === true;
    }

    public function rules(): array
    {
        $rules = [];
        foreach (ShopAuthSettings::PROVIDERS as $provider) {
            $rules[$provider.'_enabled'] = ['required', 'boolean'];
            $rules[$provider.'_client_id'] = ['nullable', 'string', 'max:255'];
            $rules[$provider.'_client_secret'] = ['nullable', 'string', 'max:1024'];
            $rules[$provider.'_redirect_uri'] = [
                'nullable', Rule::in([url('/auth/'.$provider.'/callback'), config('services.'.$provider.'.redirect')]),
            ];
        }
        foreach (['registration_open', 'maintenance_enabled', 'mobile_social_enabled', 'scanner_enabled', 'push_enabled'] as $flag) {
            $rules[$flag] = ['required', 'boolean'];
        }
        foreach (['google_sha1_debug', 'google_sha1_release'] as $key) {
            $rules[$key] = ['nullable', 'regex:/^(?:[A-Fa-f0-9]{2}:){19}[A-Fa-f0-9]{2}$/D'];
        }
        foreach (['facebook_key_hash_debug', 'facebook_key_hash_release'] as $key) {
            $rules[$key] = ['nullable', 'regex:/^[A-Za-z0-9+\/]{27}=$/D'];
        }

        return $rules + [
            'mobile_callback_uri' => ['required', Rule::in([ShopAuthSettings::CALLBACK])],
            'mobile_redirect_allowlist' => ['present', 'array', 'max:1'],
            'mobile_redirect_allowlist.*' => [Rule::in([ShopAuthSettings::CALLBACK])],
            'mobile_auth_mode' => ['required', Rule::in(['web_oauth'])],
            'mobile_token_minutes' => ['required', 'integer', 'between:5,43200'],
            'min_app_version' => ['required', 'regex:/^[0-9]{1,6}\.[0-9]{1,6}\.[0-9]{1,6}$/D'],
            'latest_app_version' => ['required', 'regex:/^[0-9]{1,6}\.[0-9]{1,6}\.[0-9]{1,6}$/D'],
            'apk_update_url' => ['nullable', 'url:https', 'max:2048'],
            'maintenance_message' => ['nullable', 'string', 'max:500'],
            'request_timeout_seconds' => ['required', 'integer', 'between:5,120'],
            'request_retries' => ['required', 'integer', 'between:0,3'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (version_compare($this->string('latest_app_version')->toString(), $this->string('min_app_version')->toString(), '<')) {
                $validator->errors()->add('latest_app_version', 'La versión recomendada debe ser igual o superior a la mínima.');
            }
            if ($this->boolean('mobile_social_enabled') && ! in_array(ShopAuthSettings::CALLBACK, $this->input('mobile_redirect_allowlist'), true)) {
                $validator->errors()->add('mobile_redirect_allowlist', 'Autoriza el retorno del APK antes de habilitar el login social.');
            }
        }];
    }
}
