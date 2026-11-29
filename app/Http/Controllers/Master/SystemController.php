<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SystemController extends Controller
{
    public function updateBranding(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'site_name' => ['required', 'string', 'max:80'],
            'site_tagline' => ['required', 'string', 'max:160'],
            'primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/', function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_string($value) || ! preg_match('/^#([0-9A-Fa-f]{6})$/', $value, $matches)) {
                    return;
                }
                $rgb = array_map(fn ($hex) => hexdec($hex) / 255, str_split($matches[1], 2));
                $linear = array_map(fn ($channel) => $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4, $rgb);
                $luminance = 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
                if (1.05 / ($luminance + 0.05) < 4.5) {
                    $fail('Pilih warna utama yang lebih gelap agar teks putih tetap mudah dibaca.');
                }
            }],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        $settings = AppSetting::current();
        $settings->id ??= 1;
        $logoPath = $settings->logo_path;

        if ($request->boolean('remove_logo') && $logoPath) {
            Storage::disk('public')->delete($logoPath);
            $logoPath = null;
        }

        if ($request->hasFile('logo')) {
            if ($logoPath) {
                Storage::disk('public')->delete($logoPath);
            }
            $logoPath = $request->file('logo')->store('branding/platform', 'public');
        }

        $settings->forceFill([
            'site_name' => trim($data['site_name']),
            'site_tagline' => trim($data['site_tagline']),
            'primary_color' => strtolower($data['primary_color']),
            'logo_path' => $logoPath,
        ])->save();

        return back()->with('sukses', 'Identitas platform diperbarui.');
    }

    public function updateMaintenance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'maintenance_enabled' => ['required', 'boolean'],
            'maintenance_message' => ['nullable', 'string', 'max:500'],
        ]);

        $settings = AppSetting::current();
        $settings->id ??= 1;
        $enabled = $request->boolean('maintenance_enabled');
        $settings->forceFill([
            'maintenance_enabled' => $enabled,
            'maintenance_message' => filled($data['maintenance_message'] ?? null)
                ? trim($data['maintenance_message'])
                : 'Sistem sedang menjalani pemeliharaan. Silakan coba kembali beberapa saat lagi.',
            'maintenance_started_at' => $enabled ? ($settings->maintenance_started_at ?? now()) : null,
        ])->save();

        return back()->with(
            'sukses',
            $enabled ? 'Mode maintenance diaktifkan.' : 'Sistem dibuka kembali untuk pengguna.',
        );
    }
}
