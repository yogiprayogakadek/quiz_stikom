<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class AppSetting extends Model
{
    public const DEFAULT_SITE_NAME = 'RuangKuis';

    public const DEFAULT_SITE_TAGLINE = 'Platform kuis dan ujian terawasi untuk berbagai organisasi';

    public static function fields(): array
    {
        return [
            'site_name',
            'site_tagline',
            'organization_name',
            'primary_color',
            'logo_path',
            'login_title',
            'login_description',
            'login_layout',
            'locale',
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
    }

    protected $fillable = [
        'site_name',
        'site_tagline',
        'organization_name',
        'primary_color',
        'logo_path',
        'login_title',
        'login_description',
        'login_layout',
        'locale',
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
        'maintenance_enabled',
        'maintenance_message',
        'maintenance_started_at',
        'mail_host',
        'mail_port',
        'mail_encryption',
        'mail_username',
        'mail_password',
        'mail_from_address',
        'mail_from_name',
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
            'maintenance_enabled' => 'boolean',
            'maintenance_started_at' => 'datetime',
            'mail_password' => 'encrypted',
            'mail_port' => 'integer',
        ];
    }

    public static function current(): self
    {
        $current = Schema::hasTable('app_settings') ? static::query()->find(1) : null;
        $configuredName = trim((string) config('app.name', ''));
        $defaultSiteName = ($configuredName !== '' && ! in_array($configuredName, ['Laravel', 'STIKOM Quiz'], true))
            ? $configuredName
            : self::DEFAULT_SITE_NAME;

        return $current ?? new static([
            'site_name' => $defaultSiteName,
            'site_tagline' => self::DEFAULT_SITE_TAGLINE,
            'primary_color' => '#0369a1',
            'login_title' => 'Masuk ke ruang kuis',
            'login_description' => 'Gunakan akun yang diberikan oleh pengelola workspace.',
            'login_layout' => 'split',
            'locale' => config('app.locale', 'id'),
            'allow_pin_enrollment' => true,
            'ai_provider' => 'openai',
            'ai_base_url' => config('services.ai.base_url'),
            'ai_default_model' => config('services.ai.default_model'),
            'ai_timeout' => config('services.ai.timeout', 60),
            'opencode_base_url' => config('services.opencode.base_url'),
            'opencode_username' => config('services.opencode.username', 'opencode'),
            'opencode_model' => config('services.opencode.model'),
            'opencode_timeout' => config('services.opencode.timeout', 120),
            'class_cover_mode' => 'local',
            'maintenance_enabled' => false,
            'maintenance_message' => 'Sistem sedang menjalani pemeliharaan. Silakan coba kembali beberapa saat lagi.',
        ]);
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
