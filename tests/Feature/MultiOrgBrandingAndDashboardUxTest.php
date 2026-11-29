<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Attempt;
use App\Models\Kelas;
use App\Models\Option;
use App\Models\Organization;
use App\Models\OrganizationSetting;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MultiOrgBrandingAndDashboardUxTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_dan_pendaftaran_memakai_identitas_netral_tanpa_stikom(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('RuangKuis')
            ->assertSee('Empat tipe soal dan bank soal lintas kuis')
            ->assertDontSee('STIKOM')
            ->assertDontSee('logo.png');

        $this->get(route('register.organization'))
            ->assertOk()
            ->assertSee('PRESS 01 / RUANGKUIS')
            ->assertDontSee('STIKOM')
            ->assertDontSee('logo.png');
    }

    public function test_organisasi_baru_otomatis_menampilkan_namanya_sendiri_dan_kop_pdf_bersih_tanpa_logo_stikom(): void
    {
        [$organization, $owner] = $this->buatWorkspace('politeknik-nusantara', 'Politeknik Nusantara', 'owner_poltek', 'owner');

        $effective = OrganizationSetting::effective($organization->id);
        $this->assertSame('Politeknik Nusantara', $effective->site_name);
        $this->assertSame('Politeknik Nusantara', $effective->organization_name);
        $this->assertFalse($effective->hasCustomLogo());

        $this->get(route('organizations.login', $organization))
            ->assertOk()
            ->assertSee('Politeknik Nusantara')
            ->assertSee('Masuk ke Politeknik Nusantara')
            ->assertSee('/o/politeknik-nusantara')
            ->assertDontSee('STIKOM')
            ->assertDontSee('logo.png');

        $quiz = Quiz::create([
            'organization_id' => $organization->id,
            'judul' => 'Ujian Jaringan Komputer',
            'created_by' => $owner->id,
        ]);

        $soal = Question::create([
            'quiz_id' => $quiz->id,
            'organization_id' => $organization->id,
            'teks' => 'Port standar HTTPS adalah?',
            'tipe' => 'pilihan_ganda',
            'bobot' => 10,
            'durasi_detik' => 60,
        ]);
        Option::create(['question_id' => $soal->id, 'teks' => '443', 'is_correct' => true]);
        Option::create(['question_id' => $soal->id, 'teks' => '80', 'is_correct' => false]);

        $this->actingAs($owner)
            ->withSession(['auth_token' => $owner->current_session_token, 'organization_id' => $organization->id])
            ->get(route('admin.quizzes.questions.pdf.preview', $quiz))
            ->assertOk()
            ->assertSee('POLITEKNIK NUSANTARA')
            ->assertDontSee('class="kop-logo"', false);
    }

    public function test_master_dapat_mengubah_identitas_platform_tanpa_membocorkan_logo_ke_tenant(): void
    {
        Storage::fake('public');

        $master = User::create([
            'nama' => 'Master Utama',
            'username' => 'master_brand',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_platform_admin' => true,
            'current_session_token' => 'master-brand-token',
        ]);

        [$tenant, $adminTenant] = $this->buatWorkspace('akademi-mandiri', 'Akademi Mandiri', 'admin_mandiri', 'admin');

        $this->actingAs($adminTenant)
            ->withSession(['auth_token' => $adminTenant->current_session_token, 'organization_id' => $tenant->id])
            ->put(route('master.branding.update'), [
                'site_name' => 'Hack Brand',
                'site_tagline' => 'Tidak boleh',
                'primary_color' => '#0369a1',
            ])
            ->assertForbidden();

        $this->actingAs($master)
            ->withSession(['auth_token' => 'master-brand-token'])
            ->put(route('master.branding.update'), [
                'site_name' => 'PortalUjian Nasional',
                'site_tagline' => 'Layanan evaluasi terpadu',
                'primary_color' => '#fef08a',
            ])
            ->assertSessionHasErrors('primary_color');

        $this->actingAs($master)
            ->withSession(['auth_token' => 'master-brand-token'])
            ->put(route('master.branding.update'), [
                'site_name' => 'PortalUjian Nasional',
                'site_tagline' => 'Layanan evaluasi terpadu lintas lembaga',
                'primary_color' => '#0f766e',
                'logo' => UploadedFile::fake()->image('platform-logo.png', 80, 80),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        auth()->logout();
        session()->flush();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('PortalUjian Nasional')
            ->assertSee('Layanan evaluasi terpadu lintas lembaga');

        $tenantEffective = OrganizationSetting::effective($tenant->id);
        $this->assertSame('Akademi Mandiri', $tenantEffective->site_name);
        $this->assertNull($tenantEffective->logo_path);
    }

    public function test_dashboard_admin_menampilkan_menu_masukan_label_peran_antrean_tindak_lanjut_dan_sesi_terakhir(): void
    {
        [$organization, $owner] = $this->buatWorkspace('kampus-triage', 'Kampus Triage', 'owner_triage', 'owner');
        $peserta = $this->buatPeserta($organization, 'Peserta Triage', 'peserta_triage');

        $kelas = Kelas::create([
            'organization_id' => $organization->id,
            'nama' => 'Kelas Sistem Basis Data',
            'pin' => 'SBD01',
            'created_by' => $owner->id,
        ]);

        $quiz = Quiz::create([
            'organization_id' => $organization->id,
            'kelas_id' => $kelas->id,
            'judul' => 'UAS Sistem Basis Data',
            'created_by' => $owner->id,
            'is_percobaan' => false,
        ]);

        $essay = Question::create([
            'quiz_id' => $quiz->id,
            'organization_id' => $organization->id,
            'teks' => 'Jelaskan normalisasi bentuk ketiga (3NF).',
            'tipe' => 'essay',
            'bobot' => 100,
            'durasi_detik' => 300,
        ]);

        $sesiSelesai = QuizSession::create([
            'organization_id' => $organization->id,
            'quiz_id' => $quiz->id,
            'kelas_id' => $kelas->id,
            'nama' => 'Sesi UAS Pagi',
            'mode' => 'acak',
            'status' => 'selesai',
            'nilai_ditampilkan' => false,
            'display_token' => 'token-triage-sbd',
            'ditutup_at' => now()->subMinutes(10),
            'created_by' => $owner->id,
        ]);

        $attempt = Attempt::create([
            'organization_id' => $organization->id,
            'user_id' => $peserta->id,
            'quiz_session_id' => $sesiSelesai->id,
            'status' => 'selesai',
            'bergabung_at' => now()->subMinutes(40),
            'selesai_at' => now()->subMinutes(12)->getTimestampMs(),
            'jumlah_pelanggaran' => 4,
            'nilai' => 0,
        ]);

        Answer::create([
            'attempt_id' => $attempt->id,
            'question_id' => $essay->id,
            'jawaban_teks' => 'Setiap atribut non-kunci bergantung penuh pada primary key.',
            'answered_at' => now()->subMinutes(15),
            'dinilai_at' => null,
        ]);

        $this->actingAs($owner)
            ->withSession(['auth_token' => $owner->current_session_token, 'organization_id' => $organization->id])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Owner Workspace')
            ->assertSee(route('admin.feedback.index'), false)
            ->assertSee('Perlu Ditindaklanjuti')
            ->assertSee('Essay Belum Dinilai')
            ->assertSee('Nilai Belum Dirilis')
            ->assertSee('Sesi Baru Selesai')
            ->assertSee('Sesi UAS Pagi')
            ->assertSee(route('admin.reports.session', $sesiSelesai), false)
            ->assertSee(route('admin.reports.attempt', $attempt), false)
            ->assertDontSee('login-illustration.png');
    }

    public function test_dashboard_peserta_menampilkan_attempt_berjalan_hasil_terbaru_dan_bebas_klaim_sertifikat_palsu(): void
    {
        [$organization, $admin] = $this->buatWorkspace('sekolah-peserta', 'Sekolah Peserta', 'admin_sekolah', 'admin');
        $peserta = $this->buatPeserta($organization, 'Rina Peserta', 'rina_peserta');

        $kelas = Kelas::create([
            'organization_id' => $organization->id,
            'nama' => 'XII IPA 1',
            'pin' => 'IPA12',
            'created_by' => $admin->id,
        ]);
        $kelas->peserta()->attach($peserta->id);

        $quizAktif = Quiz::create([
            'organization_id' => $organization->id,
            'kelas_id' => $kelas->id,
            'judul' => 'Kuis Fisika Gelombang',
            'created_by' => $admin->id,
        ]);

        $sesiAktif = QuizSession::create([
            'organization_id' => $organization->id,
            'quiz_id' => $quizAktif->id,
            'kelas_id' => $kelas->id,
            'nama' => 'Sesi Fisika Harian',
            'mode' => 'acak',
            'status' => 'berjalan',
            'navigasi_sekuensial' => true,
            'timer_per_soal' => true,
            'screen_proctoring' => 'required',
            'display_token' => 'token-fisika-aktif',
            'dibuka_at' => now()->subMinutes(5),
            'created_by' => $admin->id,
        ]);

        $attemptAktif = Attempt::create([
            'organization_id' => $organization->id,
            'user_id' => $peserta->id,
            'quiz_session_id' => $sesiAktif->id,
            'status' => 'berjalan',
            'bergabung_at' => now()->subMinutes(4),
            'mulai_at' => now()->subMinutes(4)->getTimestampMs(),
        ]);

        $quizSelesai = Quiz::create([
            'organization_id' => $organization->id,
            'kelas_id' => $kelas->id,
            'judul' => 'Kuis Kimia Larutan',
            'created_by' => $admin->id,
        ]);

        $sesiSelesai = QuizSession::create([
            'organization_id' => $organization->id,
            'quiz_id' => $quizSelesai->id,
            'kelas_id' => $kelas->id,
            'nama' => 'Sesi Kimia Pekan Lalu',
            'mode' => 'acak',
            'status' => 'selesai',
            'nilai_ditampilkan' => true,
            'display_token' => 'token-kimia-selesai',
            'ditutup_at' => now()->subDay(),
            'created_by' => $admin->id,
        ]);

        $attemptSelesai = Attempt::create([
            'organization_id' => $organization->id,
            'user_id' => $peserta->id,
            'quiz_session_id' => $sesiSelesai->id,
            'status' => 'selesai',
            'bergabung_at' => now()->subDay(),
            'selesai_at' => now()->subDay()->getTimestampMs(),
            'nilai' => 88,
            'skor_total' => 88,
        ]);

        $this->actingAs($peserta)
            ->withSession(['auth_token' => $peserta->current_session_token, 'organization_id' => $organization->id])
            ->get(route('peserta.dashboard'))
            ->assertOk()
            ->assertSee('Pengerjaan Sedang Berjalan')
            ->assertSee('Lanjutkan Ujian')
            ->assertSee(route('peserta.attempt.show', $attemptAktif), false)
            ->assertSee('Hasil &amp; Riwayat Terbaru', false)
            ->assertSee('Sesi Kimia Pekan Lalu')
            ->assertSee('Nilai 88')
            ->assertSee(route('peserta.attempt.result', $attemptSelesai), false)
            ->assertSee('aturanPengawasan', false)
            ->assertDontSee('sertifikat kelasmu')
            ->assertDontSee('Streak Hari')
            ->assertDontSee('Kategori & Fitur Kuis')
            ->assertDontSee('login-illustration.png');
    }

    /**
     * @return array{0: Organization, 1: User}
     */
    private function buatWorkspace(string $slug, string $name, string $username, string $pivotRole): array
    {
        $organization = Organization::create([
            'name' => $name,
            'slug' => $slug,
            'type' => 'education',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $user = User::create([
            'nama' => str($username)->replace('_', ' ')->title()->toString(),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'current_session_token' => $username.'-token',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $organization->users()->syncWithoutDetaching([
            $user->id => ['role' => $pivotRole, 'status' => 'active'],
        ]);

        return [$organization, $user];
    }

    private function buatPeserta(Organization $organization, string $nama, string $username): User
    {
        $peserta = User::create([
            'nama' => $nama,
            'username' => $username,
            'password' => Hash::make('password123'),
            'role' => 'peserta',
            'current_session_token' => $username.'-token',
        ]);

        $organization->users()->syncWithoutDetaching([
            $peserta->id => ['role' => 'participant', 'status' => 'active'],
        ]);

        return $peserta;
    }
}
