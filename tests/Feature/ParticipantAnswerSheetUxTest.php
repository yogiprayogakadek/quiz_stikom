<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Kelas;
use App\Models\Organization;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\User;
use App\Services\EssayGrader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ParticipantAnswerSheetUxTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Organization, 1: User, 2: User, 3: Kelas}
     */
    private function buatTenant(string $kode): array
    {
        $org = Organization::create([
            'name' => 'Kampus '.$kode,
            'slug' => 'kampus-'.$kode,
            'code' => strtoupper($kode),
            'is_active' => true,
        ]);

        $admin = User::create([
            'nama' => 'Dosen '.$kode,
            'username' => 'dosen_'.$kode,
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'current_session_token' => 'tok-admin-'.$kode,
        ]);
        $org->users()->attach($admin->id, ['role' => 'instructor', 'status' => 'active']);

        $peserta = User::create([
            'nama' => 'Peserta '.$kode,
            'username' => 'peserta_'.$kode,
            'password' => Hash::make('password123'),
            'role' => 'peserta',
            'current_session_token' => 'tok-peserta-'.$kode,
        ]);
        $org->users()->attach($peserta->id, ['role' => 'participant', 'status' => 'active']);

        $kelas = Kelas::create([
            'organization_id' => $org->id,
            'nama' => 'Kelas '.$kode,
            'kode_kelas' => 'KLS'.strtoupper($kode),
            'pin' => '123456',
            'created_by' => $admin->id,
        ]);
        $kelas->peserta()->attach($peserta->id);

        return [$org, $admin, $peserta, $kelas];
    }

    public function test_halaman_hasil_mode_serempak_tampil_tanpa_error_feedback_dan_soal_utuh(): void
    {
        [$org, $admin, $peserta, $kelas] = $this->buatTenant('srmpk');

        $quiz = Quiz::create([
            'organization_id' => $org->id,
            'kelas_id' => $kelas->id,
            'judul' => 'Evaluasi Jaringan Serempak',
            'created_by' => $admin->id,
        ]);

        $teksPanjang = 'Sebuah router tepi kampus menerima paket dari tiga VLAN berbeda menuju server pusat. '
            .'Administrator ingin membatasi trafik broadcast sekaligus mengizinkan komunikasi antar-subnet resmi '
            .'tanpa mengorbankan redundansi gateway pada jam ujian padat (TAIL_UNIK_SEREMPAK_240).';

        $question = Question::create([
            'organization_id' => $org->id,
            'quiz_id' => $quiz->id,
            'teks' => $teksPanjang,
            'tipe' => 'pilihan_ganda',
            'durasi_detik' => 45,
            'bobot' => 100,
            'pembahasan' => 'Gunakan sub-interface router atau switch layer 3 dengan VRRP/HSRP.',
        ]);
        $opsiBenar = $question->options()->create(['teks' => 'Switch Layer 3 dengan VRRP', 'is_correct' => true]);
        $question->options()->create(['teks' => 'Hub bersama tanpa VLAN', 'is_correct' => false]);

        $session = QuizSession::create([
            'organization_id' => $org->id,
            'kelas_id' => $kelas->id,
            'quiz_id' => $quiz->id,
            'nama' => 'Sesi Serempak Pagi',
            'mode' => 'serempak',
            'jenis' => 'ujian',
            'status' => 'selesai',
            'pembahasan_mode' => 'terbuka',
            'nilai_ditampilkan' => true,
            'display_token' => 'tokensrmpkux01',
            'created_by' => $admin->id,
        ]);

        $mulaiMs = now()->subMinutes(18)->getTimestampMs();
        $selesaiMs = now()->subMinutes(3)->getTimestampMs();

        $attempt = Attempt::create([
            'organization_id' => $org->id,
            'quiz_session_id' => $session->id,
            'user_id' => $peserta->id,
            'status' => 'selesai',
            'skor_total' => 920,
            'poin_total' => 920,
            'poin_maksimal' => 1000,
            'jumlah_benar' => 1,
            'mulai_at' => $mulaiMs,
            'selesai_at' => $selesaiMs,
        ]);

        $attempt->attemptQuestions()->create([
            'question_id' => $question->id,
            'urutan' => 1,
            'urutan_opsi_json' => $question->options()->pluck('id')->all(),
        ]);

        $attempt->answers()->create([
            'question_id' => $question->id,
            'option_id' => $opsiBenar->id,
            'skor' => 920,
            'waktu_jawab_ms' => 4200,
            'answered_at' => now(),
        ]);

        $response = $this->actingAs($peserta)
            ->withSession(['auth_token' => $peserta->current_session_token, 'organization_id' => $org->id])
            ->get(route('peserta.session.result', $session));

        $response->assertOk()
            ->assertSee('data-final-score', false)
            ->assertSee('TAIL_UNIK_SEREMPAK_240')
            ->assertSee('Bagaimana pengalaman ujianmu?')
            ->assertDontSee('dari 3 bintang');
    }

    public function test_halaman_hasil_mode_acak_menampilkan_kartu_pembahasan_utuh_dan_tanpa_bintang_gim(): void
    {
        [$org, $admin, $peserta, $kelas] = $this->buatTenant('acakres');

        $quiz = Quiz::create([
            'organization_id' => $org->id,
            'kelas_id' => $kelas->id,
            'judul' => 'Ujian Tengah Semester Basis Data',
            'created_by' => $admin->id,
        ]);

        $teksStudiKasus = 'Pada sistem reservasi klinik, dua petugas pendaftaran dapat menekan tombol simpan pada jadwal dokter '
            .'yang sama secara bersamaan sehingga terjadi bentrok nomor antrean ganda apabila transaksi tidak dikunci dengan benar '
            .'pada level isolasi database relasional (TAIL_UNIK_ACAK_STUDI_KASUS_260).';

        $q1 = Question::create([
            'organization_id' => $org->id,
            'quiz_id' => $quiz->id,
            'teks' => $teksStudiKasus,
            'tipe' => 'pilihan_majemuk',
            'durasi_detik' => 60,
            'bobot' => 50,
            'answer_config_json' => ['scoring_mode' => 'partial'],
            'pembahasan' => 'SELECT FOR UPDATE dan constraint unik mencegah duplikasi slot jadwal.',
        ]);
        $q1A = $q1->options()->create(['teks' => 'Gunakan SELECT ... FOR UPDATE', 'is_correct' => true]);
        $q1B = $q1->options()->create(['teks' => 'Pasang UNIQUE index pada kolom dokter_id dan slot_waktu', 'is_correct' => true]);
        $q1->options()->create(['teks' => 'Matikan transaksi sepenuhnya', 'is_correct' => false]);

        $q2 = Question::create([
            'organization_id' => $org->id,
            'quiz_id' => $quiz->id,
            'teks' => 'Jelaskan perbedaan utama antara indeks clustered dan non-clustered pada tabel transaksi besar.',
            'tipe' => 'essay',
            'durasi_detik' => 120,
            'bobot' => 50,
            'kunci_essay' => 'Clustered mengurutkan fisik baris data, non-clustered menyimpan pointer ke baris.',
        ]);

        $session = QuizSession::create([
            'organization_id' => $org->id,
            'kelas_id' => $kelas->id,
            'quiz_id' => $quiz->id,
            'nama' => 'UTS Basis Data Reguler',
            'mode' => 'acak',
            'jenis' => 'ujian',
            'status' => 'selesai',
            'pembahasan_mode' => 'terbuka',
            'nilai_ditampilkan' => true,
            'durasi_menit' => 60,
            'display_token' => 'tokenacakux02',
            'created_by' => $admin->id,
        ]);

        $attempt = Attempt::create([
            'organization_id' => $org->id,
            'quiz_session_id' => $session->id,
            'user_id' => $peserta->id,
            'status' => 'selesai',
            'skor_total' => 65,
            'poin_total' => 65,
            'poin_maksimal' => 100,
            'jumlah_benar' => 0,
            'mulai_at' => now()->subMinutes(42)->getTimestampMs(),
            'selesai_at' => now()->subMinutes(5)->getTimestampMs(),
        ]);

        $attempt->attemptQuestions()->create([
            'question_id' => $q1->id,
            'urutan' => 1,
            'urutan_opsi_json' => $q1->options()->pluck('id')->all(),
        ]);
        $attempt->attemptQuestions()->create([
            'question_id' => $q2->id,
            'urutan' => 2,
            'urutan_opsi_json' => [],
        ]);

        $attempt->answers()->create([
            'question_id' => $q1->id,
            'option_id' => $q1A->id,
            'selected_option_ids_json' => [$q1A->id],
            'skor' => 25,
            'answered_at' => now(),
        ]);

        $essayAnswer = $attempt->answers()->create([
            'question_id' => $q2->id,
            'jawaban_teks' => 'Clustered menyusun urutan fisik tabel sedangkan non-clustered terpisah.',
            'skor' => 0,
            'answered_at' => now(),
        ]);

        app(EssayGrader::class)->applyFinal($essayAnswer, 40, $admin->id, catatan: 'Penjelasan sudah tepat, tambahkan contoh query.');

        $response = $this->actingAs($peserta)
            ->withSession(['auth_token' => $peserta->current_session_token, 'organization_id' => $org->id])
            ->get(route('peserta.attempt.result', $attempt));

        $response->assertOk()
            ->assertSee('data-final-score', false)
            ->assertSee('data-lembar-pembahasan', false)
            ->assertSee('TAIL_UNIK_ACAK_STUDI_KASUS_260')
            ->assertSee('Pilihan majemuk')
            ->assertSee('Penjelasan sudah tepat, tambahkan contoh query.')
            ->assertDontSee('dari 3 bintang');
    }

    public function test_lembar_pengerjaan_memakai_workspace_dua_kolom_checkbox_majemuk_dan_sticky_shell(): void
    {
        [$org, $admin, $peserta, $kelas] = $this->buatTenant('liveux');

        $quiz = Quiz::create([
            'organization_id' => $org->id,
            'kelas_id' => $kelas->id,
            'judul' => 'Kuis Praktikum Sistem Operasi',
            'acak_soal' => false,
            'acak_opsi' => false,
            'created_by' => $admin->id,
        ]);

        $q1 = Question::create([
            'organization_id' => $org->id,
            'quiz_id' => $quiz->id,
            'teks' => 'Pilih dua algoritma penjadwalan proses yang bersifat preemptive.',
            'tipe' => 'pilihan_majemuk',
            'durasi_detik' => 45,
            'bobot' => 50,
            'answer_config_json' => ['scoring_mode' => 'all_or_nothing'],
        ]);
        $q1->options()->create(['teks' => 'Round Robin', 'is_correct' => true]);
        $q1->options()->create(['teks' => 'FCFS', 'is_correct' => false]);
        $q1->options()->create(['teks' => 'SRTF', 'is_correct' => true]);

        $sessionAcak = QuizSession::create([
            'organization_id' => $org->id,
            'kelas_id' => $kelas->id,
            'quiz_id' => $quiz->id,
            'nama' => 'Sesi Acak Praktikum',
            'mode' => 'acak',
            'status' => 'berjalan',
            'durasi_menit' => 30,
            'display_token' => 'tokenliveux01',
            'created_by' => $admin->id,
        ]);

        $attemptAcak = Attempt::create([
            'organization_id' => $org->id,
            'quiz_session_id' => $sessionAcak->id,
            'user_id' => $peserta->id,
            'status' => 'berjalan',
            'mulai_at' => now()->subMinute()->getTimestampMs(),
            'batas_akhir_at' => now()->addMinutes(29)->getTimestampMs(),
        ]);
        $attemptAcak->attemptQuestions()->create([
            'question_id' => $q1->id,
            'urutan' => 1,
            'urutan_opsi_json' => $q1->options()->pluck('id')->all(),
        ]);

        $resAcak = $this->actingAs($peserta)
            ->withSession(['auth_token' => $peserta->current_session_token, 'organization_id' => $org->id])
            ->get(route('peserta.attempt.show', $attemptAcak));

        $resAcak->assertOk()
            ->assertSee('data-exam-workspace', false)
            ->assertSee('id="navigasi-soal"', false)
            ->assertSee('dialogPetaSoal', false)
            ->assertSee('tile-mark-multi', false)
            ->assertSee('tile-with-action', false)
            ->assertSee('<main id="utama" class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 xl:p-10">', false);

        $sessionSerempak = QuizSession::create([
            'organization_id' => $org->id,
            'kelas_id' => $kelas->id,
            'quiz_id' => $quiz->id,
            'nama' => 'Sesi Serempak Praktikum',
            'mode' => 'serempak',
            'status' => 'berjalan',
            'fase' => 'soal_terbuka',
            'soal_aktif_urutan' => 1,
            'soal_dibuka_at' => now()->getTimestampMs(),
            'soal_berakhir_at' => now()->addSeconds(40)->getTimestampMs(),
            'display_token' => 'tokenliveux02',
            'created_by' => $admin->id,
        ]);

        $attemptSerempak = Attempt::create([
            'organization_id' => $org->id,
            'quiz_session_id' => $sessionSerempak->id,
            'user_id' => $peserta->id,
            'status' => 'berjalan',
            'mulai_at' => now()->getTimestampMs(),
        ]);
        $attemptSerempak->attemptQuestions()->create([
            'question_id' => $q1->id,
            'urutan' => 1,
            'urutan_opsi_json' => $q1->options()->pluck('id')->all(),
        ]);

        $resSerempak = $this->actingAs($peserta)
            ->withSession(['auth_token' => $peserta->current_session_token, 'organization_id' => $org->id])
            ->get(route('peserta.session.play', $sessionSerempak));

        $resSerempak->assertOk()
            ->assertSee('tile-mark-multi', false);
    }

    public function test_laporan_attempt_admin_menampilkan_soal_utuh_tanpa_potongan_dan_tanpa_emoji_dekoratif(): void
    {
        [$org, $admin, $peserta, $kelas] = $this->buatTenant('admrep');

        $quiz = Quiz::create([
            'organization_id' => $org->id,
            'kelas_id' => $kelas->id,
            'judul' => 'Ujian Keamanan Aplikasi',
            'created_by' => $admin->id,
        ]);

        $qEssay = Question::create([
            'organization_id' => $org->id,
            'quiz_id' => $quiz->id,
            'teks' => 'Analisis celah keamanan pada endpoint autentikasi yang menerima parameter redirect_uri tanpa validasi '
                .'daftar domain tepercaya sehingga penyerang dapat mencuri kode otorisasi pengguna (TAIL_UNIK_ADMIN_REPORT_220).',
            'tipe' => 'essay',
            'durasi_detik' => 90,
            'bobot' => 50,
        ]);

        $qPg = Question::create([
            'organization_id' => $org->id,
            'quiz_id' => $quiz->id,
            'teks' => 'Sebuah aplikasi web menyimpan sesi pengguna di cookie browser tanpa atribut HttpOnly maupun Secure '
                .'pada koneksi HTTPS publik sehingga rentan terhadap pencurian sesi melalui skrip lintas situs (TAIL_UNIK_PG_ADMIN_REPORT_210).',
            'tipe' => 'pilihan_ganda',
            'durasi_detik' => 45,
            'bobot' => 50,
        ]);
        $qPgBenar = $qPg->options()->create(['teks' => 'Aktifkan HttpOnly, Secure, dan SameSite=Lax', 'is_correct' => true]);
        $qPg->options()->create(['teks' => 'Simpan token di URL query string', 'is_correct' => false]);

        $session = QuizSession::create([
            'organization_id' => $org->id,
            'kelas_id' => $kelas->id,
            'quiz_id' => $quiz->id,
            'nama' => 'Sesi Keamanan Aplikasi',
            'mode' => 'acak',
            'status' => 'selesai',
            'durasi_menit' => 45,
            'display_token' => 'tokenadmrep01',
            'created_by' => $admin->id,
        ]);

        $attempt = Attempt::create([
            'organization_id' => $org->id,
            'quiz_session_id' => $session->id,
            'user_id' => $peserta->id,
            'status' => 'selesai',
            'skor_total' => 80,
            'poin_total' => 80,
            'poin_maksimal' => 100,
            'mulai_at' => now()->subMinutes(20)->getTimestampMs(),
            'selesai_at' => now()->subMinutes(2)->getTimestampMs(),
        ]);
        $attempt->attemptQuestions()->create([
            'question_id' => $qEssay->id,
            'urutan' => 1,
            'urutan_opsi_json' => [],
        ]);
        $attempt->attemptQuestions()->create([
            'question_id' => $qPg->id,
            'urutan' => 2,
            'urutan_opsi_json' => $qPg->options()->pluck('id')->all(),
        ]);

        $attempt->answers()->create([
            'question_id' => $qPg->id,
            'option_id' => $qPgBenar->id,
            'skor' => 50,
            'answered_at' => now(),
        ]);

        $attempt->answers()->create([
            'question_id' => $qEssay->id,
            'jawaban_teks' => 'Validasi ketat redirect_uri dengan pencocokan eksak.',
            'skor' => 80,
            'dinilai_at' => now(),
            'similarity_score' => 84,
            'similarity_data' => [['student_name' => 'Budi']],
            'ai_generated_score' => 72,
            'ai_generated_at' => now(),
            'answered_at' => now(),
        ]);

        $res = $this->actingAs($admin)
            ->withSession(['auth_token' => $admin->current_session_token, 'organization_id' => $org->id])
            ->get(route('admin.reports.attempt', $attempt));

        $res->assertOk()
            ->assertSee('TAIL_UNIK_ADMIN_REPORT_220')
            ->assertSee('TAIL_UNIK_PG_ADMIN_REPORT_210')
            ->assertDontSee('⚠️')
            ->assertDontSee('🤖');
    }
}
