<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrganizationSetting extends Model
{
    protected $fillable = [
        'organization_id',
        'site_name',
        'site_tagline',
        'organization_name',
        'primary_color',
        'logo_path',
        'login_title',
        'login_description',
        'login_layout',
        'locale',
        'terms_content',
        'privacy_content',
        'allow_pin_enrollment',
        'ai_provider',
        'ai_base_url',
        'ai_api_key',
        'ai_default_model',
        'ai_timeout',
        'opencode_base_url',
        'opencode_username',
        'opencode_password',
        'opencode_model',
        'opencode_variant',
        'opencode_timeout',
        'class_cover_mode',
        'image_base_url',
        'image_api_key',
        'image_model',
    ];

    protected function casts(): array
    {
        return [
            'ai_api_key' => 'encrypted',
            'image_api_key' => 'encrypted',
            'opencode_password' => 'encrypted',
            'ai_timeout' => 'integer',
            'opencode_timeout' => 'integer',
            'allow_pin_enrollment' => 'boolean',
        ];
    }

    public static function effective(int $organizationId): self
    {
        $platform = AppSetting::current();
        $organization = Organization::query()->find($organizationId);
        $setting = static::query()->where('organization_id', $organizationId)->first()
            ?? new static(['organization_id' => $organizationId]);

        if ($organization !== null) {
            if ($setting->getAttribute('site_name') === null) {
                $setting->setAttribute('site_name', $organization->name);
            }
            if ($setting->getAttribute('organization_name') === null) {
                $setting->setAttribute('organization_name', $organization->name);
            }
            if ($setting->getAttribute('login_title') === null) {
                $setting->setAttribute('login_title', 'Masuk ke '.$organization->name);
            }
        }

        foreach (AppSetting::fields() as $field) {
            if ($field === 'logo_path') {
                continue;
            }
            if ($setting->getAttribute($field) === null) {
                $setting->setAttribute($field, $platform->getAttribute($field));
            }
        }

        return $setting;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function hasCustomLogo(): bool
    {
        return filled($this->logo_path);
    }

    public function logoUrl(): string
    {
        return $this->hasCustomLogo() ? asset('storage/'.$this->logo_path) : asset('favicon.svg');
    }

    public function faviconUrl(): string
    {
        return $this->logoUrl();
    }
}
