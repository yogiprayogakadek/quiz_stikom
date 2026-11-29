<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\Organization;
use App\Models\OrganizationSetting;
use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinalMultiOrgPolishTest extends TestCase
{
    use RefreshDatabase;

    public function test_berita_acara_memakai_identitas_organisasi_tanpa_logo_stikom_atau_google_fonts(): void
    {
        [$organization, $admin] = $this->buatWorkspace('mitra-digital', 'PT Mitra Digital', 'admin_mitra');

        $quiz = Quiz::create([
            'organization_id' => $organization->id,
            'judul' => 'Evaluasi Kepatuhan Keamanan Data',
            'created_by' => $admin->id,
        ]);

        $session = QuizSession::create([
            'organization_id' => $organization->id,
            'quiz_id' => $quiz->id,
            'nama' => 'Sesi Evaluasi Kuartal IV',
            'mode' => 'acak',
            'status' => 'selesai',
            'display_token' => 'token-ba-mitra',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->withSession(['auth_token' => $admin->current_session_token, 'organization_id' => $organization->id])
            ->get(route('admin.reports.berita-acara', $session))
            ->assertOk()
            ->assertSee('PT MITRA DIGITAL')
            ->assertSee('BERITA ACARA PELAKSANAAN UJIAN')
            ->assertSee('Pengelola / Penguji Sesi')
            ->assertDontSee('logo.png')
            ->assertDontSee('fonts.googleapis.com')
            ->assertDontSee('Dosen Penguji');

        Storage::fake('public');
        Storage::disk('public')->put('branding/mitra.png', 'fake-png');
        OrganizationSetting::create([
            'organization_id' => $organization->id,
            'logo_path' => 'branding/mitra.png',
        ]);
        app()->forgetInstance('app.settings');

        $this->actingAs($admin)
            ->withSession(['auth_token' => $admin->current_session_token, 'organization_id' => $organization->id])
            ->get(route('admin.reports.berita-acara', $session))
            ->assertOk()
            ->assertSee('branding/mitra.png', false);
    }

    public function test_layar_proyektor_menerapkan_branding_organisasi_pemilik_sesi_dan_pin_sesi(): void
    {
        [$orgA] = $this->buatWorkspace('kampus-lain', 'Kampus Lain', 'admin_lain');
        [$orgB, $adminB] = $this->buatWorkspace('politeknik-vokasi', 'Politeknik Vokasi', 'admin_vokasi');

        OrganizationSetting::create([
            'organization_id' => $orgB->id,
            'site_name' => 'Ujian Vokasi',
            'primary_color' => '#166534',
        ]);

        $quiz = Quiz::create([
            'organization_id' => $orgB->id,
            'judul' => 'Ujian Praktik Elektronika',
            'created_by' => $adminB->id,
        ]);

        $session = QuizSession::create([
            'organization_id' => $orgB->id,
            'quiz_id' => $quiz->id,
            'nama' => 'Sesi Lab Elektronika',
            'kode_akses' => 'LAB789',
            'mode' => 'serempak',
            'status' => 'lobby',
            'display_token' => 'tokendisplayvokasi123',
            'created_by' => $adminB->id,
        ]);

        $this->withSession(['organization_id' => $orgA->id])
            ->get(route('display.show', 'tokendisplayvokasi123'))
            ->assertOk()
            ->assertSee('Ujian Vokasi')
            ->assertSee('#166534', false)
            ->assertSee('PIN Sesi Ujian', false)
            ->assertDontSee('Kampus Lain');

        $this->getJson(route('display.state', 'tokendisplayvokasi123'))
            ->assertOk()
            ->assertJsonPath('nama', 'Sesi Lab Elektronika')
            ->assertJsonPath('kode_akses', 'LAB789');

        $orgB->update(['is_active' => false]);

        $this->get(route('display.show', 'tokendisplayvokasi123'))
            ->assertNotFound();
    }

    public function test_halaman_lupa_password_mempertahankan_tautan_kembali_ke_login_organisasi(): void
    {
        [$organization] = $this->buatWorkspace('lembaga-bahasa', 'Lembaga Bahasa Nusantara', 'admin_bahasa');

        $this->get(route('organizations.login', $organization))->assertOk();

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Lembaga Bahasa Nusantara')
            ->assertSee(route('organizations.login', $organization), false)
            ->assertDontSee('logo.png');
    }

    public function test_impor_peserta_csv_mendukung_pemisah_titik_koma_email_opsional_dan_langsung_masuk_kelas(): void
    {
        [$organization, $admin] = $this->buatWorkspace('pelatihan-industri', 'Pelatihan Industri', 'admin_industri');

        $kelas = Kelas::create([
            'organization_id' => $organization->id,
            'nama' => 'Batch 04 Otomasi',
            'pin' => 'B04OTO',
            'created_by' => $admin->id,
        ]);

        $csvSemicolon = "nama;username;email;password\n"
            ."Dewi Lestari;dewi_04;dewi04@example.test;\n"
            ."Hendra Wijaya;hendra_04;;aman12345\n";

        $file = UploadedFile::fake()->createWithContent('peserta-excel.csv', $csvSemicolon);

        $this->actingAs($admin)
            ->withSession(['auth_token' => $admin->current_session_token, 'organization_id' => $organization->id])
            ->post(route('admin.participants.import.store'), [
                'file' => $file,
                'kelas_id' => $kelas->id,
            ])
            ->assertRedirect(route('admin.participants.import.result'));

        $hasil = session('impor_hasil');
        $this->assertSame(2, $hasil['ringkasan']['berhasil']);
        $this->assertSame(0, $hasil['ringkasan']['gagal']);

        $dewi = User::where('username', 'dewi_04')->firstOrFail();
        $hendra = User::where('username', 'hendra_04')->firstOrFail();

        $this->assertSame('dewi04@example.test', $dewi->email);
        $this->assertNotNull($dewi->email_verified_at);
        $this->assertNull($hendra->email);

        $this->assertTrue($kelas->peserta()->whereKey($dewi->id)->exists());
        $this->assertTrue($kelas->peserta()->whereKey($hendra->id)->exists());
    }

    /**
     * @return array{0: Organization, 1: User}
     */
    private function buatWorkspace(string $slug, string $name, string $username): array
    {
        $organization = Organization::create([
            'name' => $name,
            'slug' => $slug,
            'type' => 'company',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $admin = User::create([
            'nama' => str($username)->replace('_', ' ')->title()->toString(),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'current_session_token' => $username.'-token',
        ]);
        $admin->forceFill(['email_verified_at' => now()])->save();

        $organization->users()->syncWithoutDetaching([
            $admin->id => ['role' => 'owner', 'status' => 'active'],
        ]);

        return [$organization, $admin];
    }
}
