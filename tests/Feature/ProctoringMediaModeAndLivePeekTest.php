<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\AttemptSnapshot;
use App\Models\Kelas;
use App\Models\Organization;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProctoringMediaModeAndLivePeekTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Organization, 1: User, 2: User, 3: Kelas, 4: Quiz}
     */
    private function buatDasar(string $kode): array
    {
        $org = Organization::create([
            'name' => 'Institusi '.$kode,
            'slug' => 'institusi-'.$kode,
            'code' => strtoupper($kode),
            'is_active' => true,
        ]);

        $admin = User::create([
            'nama' => 'Pengajar '.$kode,
            'username' => 'pengajar_'.$kode,
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'current_session_token' => 'tok-adm-'.$kode,
        ]);
        $org->users()->attach($admin->id, ['role' => 'owner', 'status' => 'active']);

        $peserta = User::create([
            'nama' => 'Mahasiswa '.$kode,
            'username' => 'mhs_'.$kode,
            'password' => Hash::make('password123'),
            'role' => 'peserta',
            'current_session_token' => 'tok-mhs-'.$kode,
        ]);
        $org->users()->attach($peserta->id, ['role' => 'participant', 'status' => 'active']);

        $kelas = Kelas::create([
            'organization_id' => $org->id,
            'nama' => 'Kelas '.$kode,
            'kode_kelas' => 'KLS'.strtoupper($kode),
            'pin' => strtoupper(substr(md5($kode), 0, 6)),
            'created_by' => $admin->id,
        ]);
        $kelas->peserta()->attach($peserta->id);

        $quiz = Quiz::create([
            'organization_id' => $org->id,
            'kelas_id' => $kelas->id,
            'judul' => 'Kuis Pengawasan '.$kode,
            'created_by' => $admin->id,
        ]);

        $q = Question::create([
            'organization_id' => $org->id,
            'quiz_id' => $quiz->id,
            'teks' => 'Apa fungsi utama protokol TLS pada koneksi web?',
            'tipe' => 'pilihan_ganda',
            'durasi_detik' => 45,
            'bobot' => 100,
        ]);
        $q->options()->create(['teks' => 'Enkripsi dan autentikasi kanal komunikasi', 'is_correct' => true]);
        $q->options()->create(['teks' => 'Kompresi gambar otomatis', 'is_correct' => false]);

        return [$org, $admin, $peserta, $kelas, $quiz];
    }

    public function test_pengaturan_sesi_menyimpan_empat_pilihan_mode_snapshot_dan_menyalinnya_ke_simulasi(): void
    {
        [$org, $admin, $peserta, $kelas, $quiz] = $this->buatDasar('cfg');

        $sessionState = ['auth_token' => $admin->current_session_token, 'organization_id' => $org->id];

        $this->actingAs($admin)
            ->withSession($sessionState)
            ->get(route('admin.sessions.create'))
            ->assertOk()
            ->assertSee('Hanya Snapshot Webcam')
            ->assertSee('Hanya Snapshot Layar')
            ->assertSee('Snapshot Webcam + Layar');

        // 1) Simpan Hanya Snapshot Webcam
        $this->actingAs($admin)
            ->withSession($sessionState)
            ->post(route('admin.sessions.store'), [
                'quiz_id' => $quiz->id,
                'kelas_id' => $kelas->id,
                'nama' => 'Sesi Hanya Webcam',
                'mode' => 'acak',
                'jeda_detik' => 5,
                'durasi_total_menit' => 30,
                'durasi_peringatan' => 25,
                'pelanggaran_action' => 'submit',
                'clipboard_policy' => 'monitor',
                'pembahasan_mode' => 'tersembunyi',
                'webcam_proctoring' => '1',
                'screen_proctoring' => 'off',
            ])
            ->assertRedirect();

        $sesi = QuizSession::where('nama', 'Sesi Hanya Webcam')->firstOrFail();
        $this->assertTrue($sesi->webcam_proctoring);
        $this->assertSame('off', $sesi->screen_proctoring);

        // 2) Ubah menjadi Hanya Snapshot Layar (desktop_only) + navigasi sekuensial
        $this->actingAs($admin)
            ->withSession($sessionState)
            ->put(route('admin.sessions.update', $sesi), [
                'quiz_id' => $quiz->id,
                'kelas_id' => $kelas->id,
                'nama' => 'Sesi Hanya Layar Lab',
                'mode' => 'acak',
                'jeda_detik' => 5,
                'durasi_total_menit' => 30,
                'durasi_peringatan' => 20,
                'pelanggaran_action' => 'submit',
                'clipboard_policy' => 'block',
                'pembahasan_mode' => 'tersembunyi',
                'navigasi_sekuensial' => '1',
                'watermark_layar' => '1',
                'webcam_proctoring' => '0',
                'screen_proctoring' => 'desktop_only',
            ])
            ->assertRedirect(route('admin.sessions.show', $sesi));

        $sesi->refresh();
        $this->assertFalse($sesi->webcam_proctoring);
        $this->assertSame('desktop_only', $sesi->screen_proctoring);

        $this->actingAs($admin)
            ->withSession($sessionState)
            ->get(route('admin.sessions.show', $sesi))
            ->assertOk()
            ->assertSee('Hanya Snapshot Layar');

        // 3) Buat simulasi dari sesi ini -> pastikan pengaturan media & anti-AI ikut tersalin tanpa em dash
        $this->actingAs($admin)
            ->withSession($sessionState)
            ->post(route('admin.sessions.trial', $sesi), [
                'trial_participant_ids' => [$peserta->id],
            ])
            ->assertRedirect();

        $trial = QuizSession::where('id', '!=', $sesi->id)->latest('id')->firstOrFail();
        $this->assertSame('desktop_only', $trial->screen_proctoring);
        $this->assertFalse($trial->webcam_proctoring);
        $this->assertTrue($trial->navigasi_sekuensial);
        $this->assertTrue($trial->watermark_layar);
        $this->assertStringNotContainsString('—', $trial->nama);
    }

    public function test_heartbeat_kesiapan_stream_pantau_live_dan_stop_awal_bekerja_di_acak_dan_serempak(): void
    {
        Storage::fake('local');

        [$orgA, $adminA, $pesertaA, $kelasA, $quizA] = $this->buatDasar('pka');
        [$orgB, $adminB] = $this->buatDasar('pkb');

        $sessionAcak = QuizSession::create([
            'organization_id' => $orgA->id,
            'kelas_id' => $kelasA->id,
            'quiz_id' => $quizA->id,
            'nama' => 'UAS Acak Pantau Live',
            'mode' => 'acak',
            'status' => 'berjalan',
            'durasi_total_detik' => 1800,
            'screen_proctoring' => 'desktop_only',
            'webcam_proctoring' => true,
            'display_token' => 'tokenpkacak001',
            'created_by' => $adminA->id,
        ]);

        $attemptAcak = Attempt::create([
            'organization_id' => $orgA->id,
            'quiz_session_id' => $sessionAcak->id,
            'user_id' => $pesertaA->id,
            'status' => 'berjalan',
            'bergabung_at' => now(),
            'mulai_at' => now()->getTimestampMs(),
            'batas_akhir_at' => now()->addMinutes(25)->getTimestampMs(),
            'last_seen_at' => now()->getTimestampMs(),
        ]);

        // Heartbeat peserta mengirim kesiapan stream dari izin awal
        $this->actingAs($pesertaA)
            ->withSession(['auth_token' => $pesertaA->current_session_token, 'organization_id' => $orgA->id])
            ->getJson(route('peserta.attempt.status', [$attemptAcak, 'screen_ready' => 1, 'webcam_ready' => 1]))
            ->assertOk()
            ->assertJsonPath('screen_peek_active', false);

        // Admin menyalakan Pantau Live via JSON
        $this->actingAs($adminA)
            ->withSession(['auth_token' => $adminA->current_session_token, 'organization_id' => $orgA->id])
            ->postJson(route('admin.sessions.attempts.peek-screen', [$sessionAcak, $attemptAcak]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('active', true);

        $this->actingAs($pesertaA)
            ->withSession(['auth_token' => $pesertaA->current_session_token, 'organization_id' => $orgA->id])
            ->getJson(route('peserta.attempt.status', $attemptAcak))
            ->assertOk()
            ->assertJsonPath('screen_peek_active', true);

        // Simpan 1 frame layar dan 1 frame kamera
        $screenPath = "attempt-snapshots/{$orgA->id}/{$attemptAcak->id}/live-screen.webp";
        $webcamPath = "attempt-snapshots/{$orgA->id}/{$attemptAcak->id}/live-cam.webp";
        Storage::disk('local')->put($screenPath, 'webp-screen');
        Storage::disk('local')->put($webcamPath, 'webp-cam');

        AttemptSnapshot::withoutGlobalScopes()->create([
            'organization_id' => $orgA->id,
            'attempt_id' => $attemptAcak->id,
            'question_urutan' => 1,
            'capture_source' => 'screen',
            'trigger_type' => 'admin_peek',
            'path' => $screenPath,
            'size_bytes' => 120,
            'captured_at' => now(),
        ]);
        AttemptSnapshot::withoutGlobalScopes()->create([
            'organization_id' => $orgA->id,
            'attempt_id' => $attemptAcak->id,
            'question_urutan' => 1,
            'capture_source' => 'webcam',
            'trigger_type' => 'admin_peek',
            'path' => $webcamPath,
            'size_bytes' => 80,
            'captured_at' => now(),
        ]);

        // Endpoint JSON Modal Pantau Live mengembalikan status siap + frame terbaru
        $this->actingAs($adminA)
            ->withSession(['auth_token' => $adminA->current_session_token, 'organization_id' => $orgA->id])
            ->getJson(route('admin.sessions.attempts.snapshots', [$sessionAcak, $attemptAcak]))
            ->assertOk()
            ->assertJsonPath('screen_ready', true)
            ->assertJsonPath('webcam_ready', true)
            ->assertJsonPath('screen_peek_active', true)
            ->assertJsonPath('latest_screen.capture_source', 'screen')
            ->assertJsonPath('latest_webcam.capture_source', 'webcam');

        // Admin organisasi lain ditolak 404
        $this->actingAs($adminB)
            ->withSession(['auth_token' => $adminB->current_session_token, 'organization_id' => $orgB->id])
            ->getJson(route('admin.sessions.attempts.snapshots', [$sessionAcak, $attemptAcak]))
            ->assertNotFound();

        // Admin menutup Modal Pantau Live (stop = true) -> sinyal langsung mati
        $this->actingAs($adminA)
            ->withSession(['auth_token' => $adminA->current_session_token, 'organization_id' => $orgA->id])
            ->postJson(route('admin.sessions.attempts.peek-screen', [$sessionAcak, $attemptAcak]), ['stop' => true])
            ->assertOk()
            ->assertJsonPath('active', false);

        $this->actingAs($pesertaA)
            ->withSession(['auth_token' => $pesertaA->current_session_token, 'organization_id' => $orgA->id])
            ->getJson(route('peserta.attempt.status', $attemptAcak))
            ->assertOk()
            ->assertJsonPath('screen_peek_active', false);

        // Pastikan Mode Serempak juga menerima screen_peek_active & mencatat kesiapan layar
        $sessionSerempak = QuizSession::create([
            'organization_id' => $orgA->id,
            'kelas_id' => $kelasA->id,
            'quiz_id' => $quizA->id,
            'nama' => 'Kuis Serempak Pantau Layar',
            'mode' => 'serempak',
            'status' => 'berjalan',
            'fase' => 'lobby',
            'screen_proctoring' => 'desktop_only',
            'webcam_proctoring' => false,
            'display_token' => 'tokenpksrmp002',
            'created_by' => $adminA->id,
        ]);

        $attemptSerempak = Attempt::create([
            'organization_id' => $orgA->id,
            'quiz_session_id' => $sessionSerempak->id,
            'user_id' => $pesertaA->id,
            'status' => 'berjalan',
            'bergabung_at' => now(),
            'mulai_at' => now()->getTimestampMs(),
            'last_seen_at' => now()->getTimestampMs(),
        ]);

        $this->actingAs($adminA)
            ->withSession(['auth_token' => $adminA->current_session_token, 'organization_id' => $orgA->id])
            ->postJson(route('admin.sessions.attempts.peek-screen', [$sessionSerempak, $attemptSerempak]))
            ->assertOk();

        $this->actingAs($pesertaA)
            ->withSession(['auth_token' => $pesertaA->current_session_token, 'organization_id' => $orgA->id])
            ->getJson(route('peserta.session.state', [$sessionSerempak, 'screen_ready' => 1, 'webcam_ready' => 0]))
            ->assertOk()
            ->assertJsonPath('screen_peek_active', true);

        $this->assertTrue($attemptSerempak->mediaState()['screen_ready']);
        $this->assertFalse($attemptSerempak->mediaState()['webcam_ready']);
    }

    public function test_gerbang_izin_awal_dan_modal_pantau_live_dirender_di_acak_serempak_dan_monitor(): void
    {
        [$org, $admin, $peserta, $kelas, $quiz] = $this->buatDasar('ui');
        $q = $quiz->questions()->firstOrFail();

        $sessionAcak = QuizSession::create([
            'organization_id' => $org->id,
            'kelas_id' => $kelas->id,
            'quiz_id' => $quiz->id,
            'nama' => 'Ujian Lab Hanya Layar',
            'mode' => 'acak',
            'status' => 'berjalan',
            'durasi_total_detik' => 1800,
            'screen_proctoring' => 'desktop_only',
            'webcam_proctoring' => false,
            'display_token' => 'tokenuipk001',
            'created_by' => $admin->id,
        ]);

        $attemptAcak = Attempt::create([
            'organization_id' => $org->id,
            'quiz_session_id' => $sessionAcak->id,
            'user_id' => $peserta->id,
            'status' => 'berjalan',
            'bergabung_at' => now(),
            'mulai_at' => now()->getTimestampMs(),
            'batas_akhir_at' => now()->addMinutes(25)->getTimestampMs(),
        ]);
        $attemptAcak->attemptQuestions()->create([
            'question_id' => $q->id,
            'urutan' => 1,
            'urutan_opsi_json' => $q->options()->pluck('id')->all(),
        ]);

        $this->actingAs($peserta)
            ->withSession(['auth_token' => $peserta->current_session_token, 'organization_id' => $org->id])
            ->get(route('peserta.attempt.show', $attemptAcak))
            ->assertOk()
            ->assertSee('mediaPengawasSiap', false)
            ->assertSee('mulaiJadwalLayar', false)
            ->assertSee("surfaceSwitching: 'exclude'", false);

        $sessionSerempak = QuizSession::create([
            'organization_id' => $org->id,
            'kelas_id' => $kelas->id,
            'quiz_id' => $quiz->id,
            'nama' => 'Serempak Hanya Layar',
            'mode' => 'serempak',
            'status' => 'berjalan',
            'fase' => 'soal_terbuka',
            'soal_aktif_urutan' => 1,
            'soal_mulai_at' => now()->getTimestampMs(),
            'soal_berakhir_at' => now()->addSeconds(40)->getTimestampMs(),
            'screen_proctoring' => 'desktop_only',
            'webcam_proctoring' => false,
            'display_token' => 'tokenuipk002',
            'created_by' => $admin->id,
        ]);

        $attemptSerempak = Attempt::create([
            'organization_id' => $org->id,
            'quiz_session_id' => $sessionSerempak->id,
            'user_id' => $peserta->id,
            'status' => 'berjalan',
            'bergabung_at' => now(),
            'mulai_at' => now()->getTimestampMs(),
        ]);
        $attemptSerempak->attemptQuestions()->create([
            'question_id' => $q->id,
            'urutan' => 1,
            'urutan_opsi_json' => $q->options()->pluck('id')->all(),
        ]);

        $this->actingAs($peserta)
            ->withSession(['auth_token' => $peserta->current_session_token, 'organization_id' => $org->id])
            ->get(route('peserta.session.play', $sessionSerempak))
            ->assertOk()
            ->assertSee('mediaPengawasSiap', false)
            ->assertSee('mulaiJadwalLayar', false)
            ->assertSee('aktifkanPeekLayar', false);

        $this->actingAs($admin)
            ->withSession(['auth_token' => $admin->current_session_token, 'organization_id' => $org->id])
            ->get(route('admin.sessions.show', $sessionAcak))
            ->assertOk()
            ->assertSee('id="live-peek-dialog"', false)
            ->assertSee('data-peek-trigger', false);
    }
}
