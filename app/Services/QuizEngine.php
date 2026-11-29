<?php

namespace App\Services;

use App\Events\DisplayUpdated;
use App\Events\SesiSelesai;
use App\Events\SesiStatusUpdated;
use App\Events\SessionMonitorUpdated;
use App\Events\SoalDibuka;
use App\Events\SoalDitutup;
use App\Jobs\AutoGradeEssayJob;
use App\Jobs\CloseQuestionJob;
use App\Jobs\CloseScheduledSessionJob;
use App\Jobs\NextQuestionJob;
use App\Jobs\ScanSessionPlagiarismJob;
use App\Jobs\StartScheduledSessionJob;
use App\Models\Answer;
use App\Models\Attempt;
use App\Models\AttemptEvent;
use App\Models\AttemptQuestion;
use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\SessionQuestion;
use App\Models\User;
use App\Support\OrganizationContext;
use App\Support\QuestionContent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class QuizEngine
{
    public function gabung(QuizSession $session, User $user, ?string $kodeAkses = null): Attempt
    {
        $this->reconcileScheduledSession($session);
        $session->refresh();

        $attempt = DB::transaction(function () use ($session, $user, $kodeAkses) {
            $session = QuizSession::lockForUpdate()->findOrFail($session->id);

            $attempt = Attempt::where('user_id', $user->id)
                ->where('quiz_session_id', $session->id)
                ->first();

            if ($attempt !== null && $attempt->sudahMengikuti()) {
                return $attempt;
            }

            if ($session->status === 'draft' || $session->status === 'selesai') {
                throw ValidationException::withMessages([
                    'gabung' => 'Sesi ini belum dibuka atau sudah selesai.',
                ]);
            }

            if (! $session->verifikasiKodeAkses($kodeAkses)) {
                throw ValidationException::withMessages([
                    'kode_akses' => 'PIN sesi tidak sesuai. Periksa kembali kode akses dari pengajar.',
                ]);
            }

            if ($session->sudahLewatBatasTelat()) {
                throw ValidationException::withMessages([
                    'gabung' => 'Batas waktu bergabung ('.$session->batas_telat_menit.' menit sejak sesi dibuka) sudah berakhir.',
                ]);
            }

            if ($session->kelas_id !== null
                && ! $session->kelas->peserta()->where('users.id', $user->id)->exists()) {
                throw ValidationException::withMessages([
                    'gabung' => 'Anda belum bergabung ke kelas '.$session->kelas->nama.'. Masukkan PIN kelas di dashboard.',
                ]);
            }

            if (! $session->isUserAllowed($user)) {
                throw ValidationException::withMessages([
                    'gabung' => 'Anda tidak terdaftar sebagai peserta yang diizinkan untuk sesi ini.',
                ]);
            }

            if ($session->mode === 'serempak'
                && $session->status !== 'lobby'
                && ! ($session->isTerjadwal() && $session->status === 'berjalan')) {
                throw ValidationException::withMessages([
                    'gabung' => 'Sesi Serempak sudah dimulai. Tunggu sesi berikutnya.',
                ]);
            }

            if ($attempt === null) {
                if ($session->isPenuh()) {
                    throw ValidationException::withMessages([
                        'gabung' => 'Kuota peserta sesi ini sudah penuh.',
                    ]);
                }

                $attempt = Attempt::create([
                    'user_id' => $user->id,
                    'quiz_session_id' => $session->id,
                    'status' => 'menunggu',
                ]);
            }

            $attempt->update(['bergabung_at' => now()]);

            if ($session->mode === 'serempak'
                && $session->isTerjadwal()
                && $session->status === 'berjalan'
                && $attempt->status === 'menunggu') {
                $questions = $session->sessionQuestions()->with('question')->get()->pluck('question')->filter()->values();

                if ($attempt->attemptQuestions()->doesntExist()) {
                    $this->buatAttemptQuestions($attempt, $questions, $session->acak_opsi);
                }

                $attempt->update([
                    'status' => 'berjalan',
                    'mulai_at' => now()->getTimestampMs(),
                    'batas_akhir_at' => $session->scheduledEndMs(),
                ]);
            }

            return $attempt;
        });

        $fresh = $session->fresh();
        try {
            $this->siarkanDisplay($fresh);
        } catch (\Throwable $e) {
            Log::warning('Broadcast display error: '.$e->getMessage());
        }
        SesiStatusUpdated::safeDispatch($fresh, ['action' => 'peserta_joined']);
        SessionMonitorUpdated::safeDispatch($session->id, ['action' => 'peserta_joined', 'user_id' => $user->id]);

        return $attempt;
    }

    public function mulaiAcak(Attempt $attempt, ?string $ip = null): Attempt
    {
        $attempt->loadMissing('quizSession');
        $this->reconcileScheduledSession($attempt->quizSession);

        return DB::transaction(function () use ($attempt, $ip) {
            $attempt = Attempt::lockForUpdate()->findOrFail($attempt->id);

            if ($attempt->status !== 'menunggu') {
                return $attempt;
            }

            $session = $attempt->quizSession;

            if ($session->mode !== 'acak') {
                throw ValidationException::withMessages([
                    'attempt' => 'Sesi ini bukan Mode Acak.',
                ]);
            }

            if ($session->status !== 'berjalan') {
                throw ValidationException::withMessages([
                    'attempt' => $session->status === 'selesai'
                        ? 'Sesi ini sudah selesai. Hubungi admin untuk sesi berikutnya.'
                        : 'Sesi belum dimulai oleh admin. Mohon tunggu hingga admin memulai sesi.',
                ]);
            }

            if ($attempt->mulai_at === null && $session->sudahLewatBatasTelat()) {
                throw ValidationException::withMessages([
                    'attempt' => 'Batas waktu mulai ujian ('.$session->batas_telat_menit.' menit) sudah berakhir. Hubungi pengajar.',
                ]);
            }

            $existingQuestions = $attempt->attemptQuestions()->with('question')->get();
            $questions = $existingQuestions->isNotEmpty()
                ? $existingQuestions->pluck('question')->filter()->values()
                : $this->pilihSoal($session);

            if ($questions->isEmpty()) {
                throw ValidationException::withMessages([
                    'attempt' => 'Kuis ini belum punya soal.',
                ]);
            }

            if ($existingQuestions->isEmpty()) {
                $this->buatAttemptQuestions($attempt, $questions, $session->acak_opsi);
            }

            $now = now()->getTimestampMs();
            $totalSeconds = $attempt->retry_duration_detik
                ?? $session->durasi_total_detik
                ?? (int) $questions->sum('durasi_detik');
            $deadline = $now + ((int) $totalSeconds * 1000);

            if ($session->isTerjadwal()) {
                $deadline = min($deadline, (int) $session->scheduledEndMs());
            }

            $attempt->update([
                'status' => 'berjalan',
                'posisi_terkunci_urutan' => max(1, (int) ($attempt->posisi_terkunci_urutan ?: 1)),
                'mulai_at' => $now,
                'batas_akhir_at' => $deadline,
                'retry_duration_detik' => null,
                'initial_ip' => $attempt->initial_ip ?: $ip,
            ]);

            if ($session->pakaiIsolasiSatuSoal()) {
                $firstAq = $attempt->attemptQuestions()
                    ->where('urutan', max(1, (int) $attempt->posisi_terkunci_urutan))
                    ->with('question')
                    ->first();

                if ($firstAq !== null && $firstAq->dibuka_at === null) {
                    $durasiMs = max(5, (int) ($firstAq->question?->durasi_detik ?: 60)) * 1000;
                    $firstAq->update([
                        'dibuka_at' => $now,
                        'berakhir_at' => $session->timer_per_soal ? min($deadline, $now + $durasiMs) : null,
                    ]);
                }
            }

            return $attempt->fresh();
        });
    }

    public function selesaikanAcak(Attempt $attempt): Attempt
    {
        $hasil = DB::transaction(function () use ($attempt) {
            $attempt = Attempt::lockForUpdate()->findOrFail($attempt->id);

            if ($attempt->status === 'selesai') {
                return $attempt;
            }

            if ($attempt->status !== 'berjalan') {
                return $attempt;
            }

            $this->hitungSkorAcak($attempt);

            $attempt->update([
                'status' => 'selesai',
                'selesai_at' => now()->getTimestampMs(),
            ]);

            return $attempt->fresh();
        });

        $hasil->loadMissing('quizSession');
        app(NilaiService::class)->terapkanUntukSesi($hasil->quizSession);
        $this->bukaPembahasanOtomatis($hasil->quizSession);
        $this->antrekanAutoGrade($hasil);

        return $hasil;
    }

    /**
     * Hitung poin Mode Acak dari bobot soal dan jawaban tersimpan.
     * PG otomatis, essay memakai skor yang sudah dinilai admin.
     */
    public function hitungSkorAcak(Attempt $attempt): Attempt
    {
        $attempt->loadMissing('attemptQuestions.question.options');

        $answers = $attempt->answers()->with('option')->get()->keyBy('question_id');
        $poin = 0;
        $maksimal = 0;
        $benar = 0;

        foreach ($attempt->attemptQuestions as $attemptQuestion) {
            $question = $attemptQuestion->question;

            if ($question === null) {
                continue;
            }

            $bobot = max(1, (int) $question->bobot);
            $maksimal += $bobot;
            $jawaban = $answers->get($question->id);

            if ($question->isEssay()) {
                $poin += max(0, min($bobot, (int) ($jawaban?->skor ?? 0)));

                continue;
            }

            $eval = $question->evaluasiOtomatis($jawaban);
            $poin += $eval['skor_acak'];
            if ($eval['benar_penuh']) {
                $benar++;
            }

            if ($jawaban !== null && $jawaban->skor !== $eval['skor_acak']) {
                $jawaban->update(['skor' => $eval['skor_acak']]);
            }
        }

        $attempt->update([
            'jumlah_benar' => $benar,
            'poin_total' => $poin,
            'poin_maksimal' => $maksimal,
            'skor_total' => $skor = $maksimal > 0 ? (int) round($poin / $maksimal * 100) : 0,
            'nilai' => max(0, min(100, $skor)),
        ]);

        return $attempt->fresh();
    }

    /**
     * Kumpulkan pekerjaan peserta atas perintah admin, tanpa menunggu
     * peserta menekan tombol Selesai. Skor dihitung dari jawaban tersimpan.
     */
    public function kumpulkanPaksa(Attempt $attempt): Attempt
    {
        $attempt->loadMissing('quizSession');

        if ($attempt->quizSession->mode === 'acak') {
            return $this->selesaikanAcak($attempt);
        }

        $hasil = DB::transaction(function () use ($attempt) {
            $attempt = Attempt::lockForUpdate()->findOrFail($attempt->id);

            if ($attempt->status === 'selesai') {
                return $attempt;
            }

            $this->hitungUlangSkorSerempak($attempt->id);

            $attempt->update([
                'status' => 'selesai',
                'selesai_at' => now()->getTimestampMs(),
            ]);

            return $attempt->fresh();
        });

        $hasil->loadMissing('quizSession');
        app(NilaiService::class)->terapkanUntukSesi($hasil->quizSession);
        $this->bukaPembahasanOtomatis($hasil->quizSession);

        return $hasil;
    }

    public function tutupAttemptKedaluwarsa(): int
    {
        $ids = Attempt::query()
            ->where('status', 'berjalan')
            ->where('batas_akhir_at', '<', now()->getTimestampMs())
            ->whereHas('quizSession', fn ($q) => $q->where('mode', 'acak'))
            ->pluck('id');

        foreach ($ids as $id) {
            $this->selesaikanAcak(Attempt::findOrFail($id));
        }

        return $ids->count();
    }

    public function scheduleSessionJobs(QuizSession $session): void
    {
        if (! $session->isTerjadwal() || $session->scheduled_start_at === null || $session->scheduled_end_at === null) {
            return;
        }

        StartScheduledSessionJob::dispatch($session->id)->delay($session->scheduled_start_at);
        CloseScheduledSessionJob::dispatch($session->id)->delay($session->scheduled_end_at);
    }

    public function reconcileScheduledSession(QuizSession $session): string
    {
        $session->refresh();

        if (! $session->isTerjadwal() || $session->scheduled_start_at === null || $session->scheduled_end_at === null) {
            return 'none';
        }

        $now = now();

        if ($now->greaterThanOrEqualTo($session->scheduled_end_at)) {
            if (in_array($session->status, ['lobby', 'berjalan'], true)) {
                $this->tutupSesi($session);

                return 'closed';
            }

            return 'none';
        }

        if ($session->status === 'lobby' && $now->greaterThanOrEqualTo($session->scheduled_start_at)) {
            try {
                $this->mulaiSesi($session);
            } catch (ValidationException $exception) {
                if ($session->fresh()->status === 'lobby') {
                    throw $exception;
                }

                return 'none';
            }

            return 'started';
        }

        return 'none';
    }

    public function reconcileScheduledSessions(): array
    {
        $hasil = ['started' => 0, 'closed' => 0];

        QuizSession::query()
            ->where('timing_mode', 'scheduled')
            ->whereIn('status', ['lobby', 'berjalan'])
            ->orderBy('id')
            ->each(function (QuizSession $session) use (&$hasil) {
                $action = $this->reconcileScheduledSession($session);

                if (isset($hasil[$action])) {
                    $hasil[$action]++;
                }
            });

        return $hasil;
    }

    public function reconcileSerempakSession(QuizSession $session, int $graceMs = 3000): string
    {
        $session->refresh();

        if ($session->mode !== 'serempak'
            || $session->status !== 'berjalan'
            || $session->soal_aktif_urutan === null
            || $session->soal_berakhir_at === null) {
            return 'none';
        }

        $nowMs = now()->getTimestampMs();
        $urutan = (int) $session->soal_aktif_urutan;
        $berakhirMs = (int) $session->soal_berakhir_at;

        if ($session->fase === 'soal_terbuka' && $nowMs >= ($berakhirMs + max(0, $graceMs))) {
            $this->tutupSoal($session, $urutan);

            return 'question_closed';
        }

        $jedaMs = max(1, (int) $session->jeda_detik) * 1000;
        if ($session->fase === 'jeda' && $nowMs >= ($berakhirMs + $jedaMs + max(0, $graceMs))) {
            $this->lanjutSoal($session, $urutan);

            return 'question_advanced';
        }

        return 'none';
    }

    public function reconcileSerempakSessions(int $graceMs = 3000): array
    {
        $hasil = ['question_closed' => 0, 'question_advanced' => 0];

        QuizSession::withoutGlobalScopes()
            ->where('mode', 'serempak')
            ->where('status', 'berjalan')
            ->whereNotNull('soal_aktif_urutan')
            ->whereNotNull('soal_berakhir_at')
            ->orderBy('id')
            ->each(function (QuizSession $session) use ($graceMs, &$hasil) {
                $action = $this->reconcileSerempakSession($session, $graceMs);

                if (isset($hasil[$action])) {
                    $hasil[$action]++;
                }
            });

        return $hasil;
    }

    public function mulaiSesi(QuizSession $session): void
    {
        if ($session->isTerjadwal()
            && $session->scheduled_start_at !== null
            && now()->lessThan($session->scheduled_start_at)) {
            throw ValidationException::withMessages([
                'sesi' => 'Sesi baru dapat dimulai pada jadwal server yang ditetapkan.',
            ]);
        }

        if ($session->isTerjadwal()
            && $session->scheduled_end_at !== null
            && now()->greaterThanOrEqualTo($session->scheduled_end_at)) {
            throw ValidationException::withMessages([
                'sesi' => 'Jadwal sesi sudah berakhir.',
            ]);
        }

        $dibuka = null;

        DB::transaction(function () use ($session, &$dibuka) {
            $session = QuizSession::lockForUpdate()->findOrFail($session->id);

            if ($session->status !== 'lobby') {
                throw ValidationException::withMessages([
                    'sesi' => 'Sesi hanya bisa dimulai dari lobby.',
                ]);
            }

            $questions = $this->pilihSoal($session);

            if ($questions->isEmpty()) {
                throw ValidationException::withMessages([
                    'sesi' => 'Kuis ini belum punya soal.',
                ]);
            }

            if ($session->mode === 'serempak' && $questions->contains(fn (Question $q) => $q->isEssay())) {
                throw ValidationException::withMessages([
                    'sesi' => 'Soal essay hanya didukung di Mode Acak.',
                ]);
            }

            $now = now()->getTimestampMs();
            $totalMs = (int) $questions->sum('durasi_detik') * 1000;
            $deadline = $session->isTerjadwal()
                ? (int) $session->scheduledEndMs()
                : $now + $totalMs;

            if ($session->mode === 'serempak') {
                foreach ($questions->values() as $index => $question) {
                    SessionQuestion::create([
                        'quiz_session_id' => $session->id,
                        'question_id' => $question->id,
                        'urutan' => $index + 1,
                    ]);
                }

                $attempts = Attempt::where('quiz_session_id', $session->id)
                    ->mengikuti()
                    ->get();

                foreach ($attempts as $attempt) {
                    $this->buatAttemptQuestions($attempt, $questions, $session->acak_opsi);

                    $attempt->update([
                        'status' => 'berjalan',
                        'mulai_at' => $now,
                        'batas_akhir_at' => $deadline,
                    ]);
                }
            }

            $session->update([
                'status' => 'berjalan',
                'fase' => null,
            ]);

            if ($session->mode === 'serempak') {
                $pertama = $session->sessionQuestions()->first();
                $dibuka = $this->bukaSoal($session, $pertama);
            }
        });

        if ($dibuka !== null) {
            $this->siarkanSoalDibuka($dibuka);
        }

        $fresh = $session->fresh();
        try {
            $this->siarkanDisplay($fresh);
        } catch (\Throwable $e) {
            Log::warning('Broadcast display error: '.$e->getMessage());
        }
        SesiStatusUpdated::safeDispatch($fresh);
    }

    public function tutupSoal(QuizSession $session, int $urutan): void
    {
        $hasil = null;

        DB::transaction(function () use ($session, $urutan, &$hasil) {
            $session = QuizSession::lockForUpdate()->findOrFail($session->id);

            if ($session->status !== 'berjalan' || $session->fase !== 'soal_terbuka' || $session->soal_aktif_urutan !== $urutan) {
                return;
            }

            $sessionQuestion = $session->sessionQuestions()
                ->where('urutan', $urutan)
                ->with('question.options')
                ->first();

            if ($sessionQuestion === null) {
                return;
            }

            $question = $sessionQuestion->question;
            $kunciTeks = $question->evaluasiOtomatis(null)['teks_kunci'];

            $answers = Answer::query()
                ->where('question_id', $question->id)
                ->whereHas('attempt', fn ($q) => $q->where('quiz_session_id', $session->id))
                ->with('option')
                ->get();

            $attemptIds = $answers->pluck('attempt_id')->unique();

            foreach ($answers as $answer) {
                $eval = $question->evaluasiOtomatis($answer);

                $skor = 0;
                if ($question->is_bonus) {
                    $skor = 1000;
                } elseif ($eval['rasio'] > 0) {
                    $durasiMs = max(1, $question->durasi_detik * 1000);
                    $rasioWaktu = min(1, max(0, (float) $answer->waktu_jawab_ms / $durasiMs));
                    $skorKecepatan = (int) round(1000 * (1 - $rasioWaktu / 2));
                    $skor = (int) round($skorKecepatan * $eval['rasio']);
                }

                $answer->update(['skor' => $skor]);
            }

            foreach ($attemptIds as $attemptId) {
                $this->hitungUlangSkorSerempak($attemptId);
            }

            $distribusi = $answers
                ->groupBy(fn (Answer $a) => $question->evaluasiOtomatis($a)['teks_jawaban'] ?? 'Tidak dijawab')
                ->map(fn (Collection $group, string $teks) => [
                    'teks' => $teks,
                    'jumlah' => $group->count(),
                ])
                ->values()
                ->all();

            $top5 = $this->leaderboard($session, 5);

            $session->update([
                'fase' => 'jeda',
                'soal_berakhir_at' => now()->getTimestampMs(),
            ]);

            $hasil = [
                'session_id' => $session->id,
                'urutan' => $urutan,
                'total' => $session->sessionQuestions()->count(),
                'jawaban_benar' => $kunciTeks,
                'pembahasan' => $session->pembahasanTampil() ? $question->pembahasan : null,
                'distribusi' => $distribusi,
                'top5' => $session->leaderboard_live ? $top5 : [],
                'jeda_detik' => $session->jeda_detik,
                'server_now' => now()->getTimestampMs(),
            ];
        });

        if ($hasil === null) {
            return;
        }

        SoalDitutup::dispatch($session->id, $hasil);

        $fresh = $session->fresh();
        $this->siarkanDisplay($fresh);

        NextQuestionJob::dispatch($fresh->id, $urutan)->delay(now()->addSeconds(max(1, $fresh->jeda_detik)));
    }

    public function lanjutSoal(QuizSession $session, int $urutan): void
    {
        $dibuka = null;

        DB::transaction(function () use ($session, $urutan, &$dibuka) {
            $session = QuizSession::lockForUpdate()->findOrFail($session->id);

            if ($session->status !== 'berjalan' || $session->fase !== 'jeda' || $session->soal_aktif_urutan !== $urutan) {
                return;
            }

            $berikut = $session->sessionQuestions()
                ->where('urutan', '>', $urutan)
                ->first();

            if ($berikut === null) {
                $this->tutupSesiTerkunci($session);

                return;
            }

            $dibuka = $this->bukaSoal($session, $berikut);
        });

        $fresh = $session->fresh();

        if ($dibuka !== null) {
            $this->siarkanSoalDibuka($dibuka);
        }

        if ($fresh->status === 'selesai') {
            app(NilaiService::class)->terapkanUntukSesi($fresh);
            $this->bukaPembahasanOtomatis($fresh);
            $this->antrekanPlagiarisme($fresh);
            $fresh = $session->fresh();
        }

        $this->siarkanDisplay($fresh);

        if ($fresh->status === 'selesai') {
            try {
                SesiSelesai::dispatch($fresh->id, ['server_now' => now()->getTimestampMs()]);
            } catch (\Throwable $e) {
                Log::warning('Broadcast sesi selesai error: '.$e->getMessage());
            }
            SesiStatusUpdated::safeDispatch($fresh);
        }
    }

    public function tutupSesi(QuizSession $session): void
    {
        $sekarang = $session->fresh();

        if ($sekarang->mode === 'serempak'
            && $sekarang->status === 'berjalan'
            && $sekarang->fase === 'soal_terbuka'
            && $sekarang->soal_aktif_urutan !== null) {
            $this->tutupSoal($sekarang, $sekarang->soal_aktif_urutan);
        }

        DB::transaction(function () use ($session) {
            $session = QuizSession::lockForUpdate()->findOrFail($session->id);

            $this->tutupSesiTerkunci($session);
        });

        $fresh = $session->fresh();
        app(NilaiService::class)->terapkanUntukSesi($fresh);
        $this->bukaPembahasanOtomatis($fresh);
        $this->antrekanPlagiarisme($fresh);
        $fresh = $session->fresh();

        try {
            $this->siarkanDisplay($fresh);
        } catch (\Throwable $e) {
            Log::warning('Broadcast display error: '.$e->getMessage());
        }
        try {
            SesiSelesai::dispatch($fresh->id, ['server_now' => now()->getTimestampMs()]);
        } catch (\Throwable $e) {
            Log::warning('Broadcast sesi selesai error: '.$e->getMessage());
        }
        SesiStatusUpdated::safeDispatch($fresh);
    }

    public function bukaPembahasanOtomatis(QuizSession $session): void
    {
        if ($session === null) {
            return;
        }

        $session = $session->fresh();

        if ($session->pembahasanMode() !== 'otomatis' || ! $session->semuaPesertaSelesai()) {
            return;
        }

        $session->update([
            'pembahasan_mode' => 'terbuka',
            'tampilkan_pembahasan' => true,
        ]);

        SesiStatusUpdated::safeDispatch($session, ['action' => 'pembahasan_updated']);
        $this->siarkanDisplay($session);
    }

    public function antrekanPlagiarisme(?QuizSession $session): void
    {
        if ($session === null) {
            return;
        }

        $hasEssay = Question::where('quiz_id', $session->quiz_id)->where('tipe', 'essay')->exists();

        if ($hasEssay) {
            ScanSessionPlagiarismJob::dispatch($session->id);
        }
    }

    private function tutupSesiTerkunci(QuizSession $session): void
    {
        if ($session->status === 'selesai') {
            return;
        }

        $attempts = Attempt::where('quiz_session_id', $session->id)->get();

        foreach ($attempts as $attempt) {
            if ($attempt->status === 'selesai') {
                continue;
            }

            // Attempt yang hanya disiapkan admin dan belum pernah dimulai
            // tetap berstatus Menunggu. Attempt yang sudah mulai tetap dikunci
            // meskipun data lamanya belum punya bergabung_at.
            if (! $attempt->sudahMengikuti()) {
                continue;
            }

            if ($session->mode === 'acak'
                && ($attempt->status === 'berjalan' || $attempt->mulai_at !== null)) {
                $this->hitungSelesaiAcakTerkunci($attempt);
            } elseif ($session->mode === 'serempak') {
                $this->hitungUlangSkorSerempak($attempt->id);
                $attempt->update([
                    'status' => 'selesai',
                    'selesai_at' => now()->getTimestampMs(),
                ]);
            } else {
                $attempt->update([
                    'status' => 'selesai',
                    'selesai_at' => now()->getTimestampMs(),
                ]);
            }
        }

        $session->update([
            'status' => 'selesai',
            'fase' => null,
            'ditutup_at' => now(),
        ]);
    }

    private function hitungSelesaiAcakTerkunci(Attempt $attempt): void
    {
        $this->hitungSkorAcak($attempt);

        $attempt->update([
            'status' => 'selesai',
            'selesai_at' => now()->getTimestampMs(),
        ]);

        $this->antrekanAutoGrade($attempt);
    }

    private function antrekanAutoGrade(Attempt $attempt): void
    {
        $attempt->loadMissing('quizSession.quiz');

        if ($attempt->quizSession?->mode !== 'acak'
            || ! $attempt->quizSession?->quiz?->auto_grade_essay) {
            return;
        }

        AutoGradeEssayJob::dispatch($attempt->id)->afterCommit();
    }

    private function bukaSoal(QuizSession $session, SessionQuestion $sessionQuestion): array
    {
        $durasiMs = max(1, $sessionQuestion->question->durasi_detik * 1000);
        $now = now()->getTimestampMs();
        $berakhir = $now + $durasiMs;

        if ($session->isTerjadwal()) {
            $berakhir = min($berakhir, (int) $session->scheduledEndMs());
            $durasiMs = max(1, $berakhir - $now);
        }

        $session->update([
            'fase' => 'soal_terbuka',
            'soal_aktif_urutan' => $sessionQuestion->urutan,
            'soal_mulai_at' => $now,
            'soal_berakhir_at' => $berakhir,
        ]);

        CloseQuestionJob::dispatch($session->id, $sessionQuestion->urutan)
            ->delay(now()->addMilliseconds($durasiMs));

        return [
            'session_id' => $session->id,
            'urutan' => $sessionQuestion->urutan,
            'total' => $session->sessionQuestions()->count(),
            'server_now' => $now,
            'ends_at' => $berakhir,
            'durasi_detik' => $sessionQuestion->question->durasi_detik,
        ];
    }

    private function siarkanSoalDibuka(array $payload): void
    {
        try {
            SoalDibuka::dispatch($payload['session_id'], $payload);
        } catch (\Throwable $e) {
            Log::warning('Broadcast soal dibuka error: '.$e->getMessage());
        }
    }

    public function hitungUlangSkorSerempak(int $attemptId): void
    {
        $attempt = Attempt::with('quizSession.sessionQuestions.question')->find($attemptId);

        if ($attempt === null) {
            return;
        }

        $sessionQuestions = $attempt->quizSession?->sessionQuestions ?? collect();
        $bonusIds = $sessionQuestions
            ->filter(fn (SessionQuestion $sq) => (bool) $sq->question?->is_bonus)
            ->pluck('question_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $answers = Answer::where('attempt_id', $attemptId)
            ->with(['question.options', 'option'])
            ->get();
        $answersNonBonus = $bonusIds === [] ? $answers : $answers->whereNotIn('question_id', $bonusIds);

        $benarNonBonus = $answersNonBonus
            ->filter(fn (Answer $ans) => $ans->question !== null && $ans->question->evaluasiOtomatis($ans)['benar_penuh'])
            ->count();

        $benar = $benarNonBonus + count($bonusIds);
        $totalSoal = max(1, $sessionQuestions->count() ?: 1);
        $skor = (int) $answersNonBonus->sum('skor') + (count($bonusIds) * 1000);

        $attempt->update([
            'jumlah_benar' => $benar,
            'skor_total' => $skor,
            'nilai' => max(0, min(100, (int) round($skor / ($totalSoal * 1000) * 100))),
        ]);
    }

    /**
     * @return Collection<int, Question>
     */
    public function pilihSoal(QuizSession $session): Collection
    {
        $quiz = $session->quiz;
        $acakSoal = $quiz->acak_soal ?? true;

        $semua = $quiz->questions()
            ->orderByRaw('CASE WHEN urutan_tetap IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('urutan_tetap')
            ->orderBy('id')
            ->get();

        if ($quiz->jumlah_soal_pg !== null || $quiz->jumlah_soal_essay !== null) {
            $objektif = $semua->filter(fn (Question $q) => ! $q->isEssay())->values();
            $essay = $semua->filter(fn (Question $q) => $q->isEssay())->values();

            if ($acakSoal) {
                $objektif = $objektif->shuffle();
                $essay = $essay->shuffle();
            }

            if ($quiz->jumlah_soal_pg !== null) {
                $objektif = $objektif->take($quiz->jumlah_soal_pg);
            }

            if ($quiz->jumlah_soal_essay !== null) {
                $essay = $essay->take($quiz->jumlah_soal_essay);
            }

            if ($quiz->kelompokkan_tipe_soal) {
                return $objektif->concat($essay)->values();
            }

            $gabung = $objektif->concat($essay)->values();

            return $acakSoal ? $gabung->shuffle()->values() : $gabung;
        }

        $questions = $acakSoal ? $semua->shuffle()->values() : $semua->values();

        if ($quiz->jumlah_soal !== null) {
            $questions = $questions->take($quiz->jumlah_soal)->values();
        }

        if ($quiz->kelompokkan_tipe_soal) {
            $objektif = $questions->filter(fn (Question $q) => ! $q->isEssay())->values();
            $essay = $questions->filter(fn (Question $q) => $q->isEssay())->values();

            return $objektif->concat($essay)->values();
        }

        return $questions->values();
    }

    /**
     * @param  Collection<int, Question>  $questions
     */
    private function buatAttemptQuestions(Attempt $attempt, Collection $questions, bool $acakOpsi): void
    {
        foreach ($questions->values() as $index => $question) {
            $optionIds = $question->options()->pluck('id')->all();

            if ($acakOpsi) {
                shuffle($optionIds);
            }

            AttemptQuestion::create([
                'attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'urutan' => $index + 1,
                'urutan_opsi_json' => $optionIds,
            ]);
        }
    }

    public function leaderboard(QuizSession $session, ?int $limit = 5): array
    {
        if ($session->quiz?->is_percobaan) {
            return [];
        }

        return $session->attempts()
            ->mengikuti()
            ->when($session->mode === 'acak', fn ($q) => $q->where('status', 'selesai'))
            ->when($session->mode === 'serempak', fn ($q) => $q->where('status', '!=', 'menunggu'))
            ->orderByDesc('nilai')
            ->orderBy('selesai_at')
            ->when($limit !== null, fn ($q) => $q->limit($limit))
            ->with('user')
            ->get()
            ->values()
            ->map(fn (Attempt $a, int $i) => [
                'posisi' => $i + 1,
                'nama' => $a->user->nama,
                'skor' => $a->skor_total,
                'nilai' => (int) $a->nilai,
            ])
            ->all();
    }

    public function siarkanDisplay(QuizSession $session): void
    {
        try {
            DisplayUpdated::dispatch($session->display_token, $this->displayState($session));
        } catch (\Throwable $e) {
            Log::warning('Broadcast display error: '.$e->getMessage());
        }
    }

    public function siarkanDisplayTerbatas(QuizSession $session): void
    {
        if (Cache::add('display-progress-'.$session->id, 1, 1)) {
            $this->siarkanDisplay($session);
        }
    }

    public function displayState(QuizSession $session): array
    {
        $session->loadMissing('quiz');
        $quiz = $session->quiz ?? Quiz::withoutGlobalScopes()->find($session->quiz_id);

        $nowMs = now()->getTimestampMs();
        $sedangDiLuar = $session->status === 'berjalan'
            ? $session->attempts()
                ->where('status', 'berjalan')
                ->whereNotNull('peringatan_mulai_at')
                ->with('user')
                ->orderBy('peringatan_mulai_at')
                ->limit(12)
                ->get()
                ->map(fn (Attempt $a) => [
                    'nama' => $a->user?->nama ?? 'Peserta',
                    'username' => $a->user?->username ?? '-',
                    'jumlah_pelanggaran' => max(1, (int) $a->jumlah_pelanggaran),
                    'sejak_detik' => max(0, (int) round(($nowMs - (int) $a->peringatan_mulai_at) / 1000)),
                ])
                ->values()
                ->all()
            : [];

        $base = [
            'nama' => $session->nama,
            'kuis' => $quiz?->judul ?? 'Kuis tidak tersedia',
            'mode' => $session->mode,
            'status' => $session->status,
            'kode_akses' => $session->kode_akses ?: null,
            'percobaan' => (bool) $quiz?->is_percobaan,
            'nilai_ditampilkan' => $session->nilaiTampil(),
            'bukti_layar_aktif' => $session->pakaiScreenProctoring(),
            'sedang_di_luar' => $sedangDiLuar,
            'server_now' => $nowMs,
            'total_peserta' => $session->attempts()->mengikuti()->count(),
            'peringatan' => $this->peringatanTerbaru($session),
        ];

        if ($session->status === 'lobby' || $session->status === 'draft') {
            return $base + [
                'peserta' => $session->attempts()->mengikuti()->with('user')->get()->pluck('user.nama')->all(),
            ];
        }

        if ($session->status === 'selesai') {
            return $base + $this->hasilAkhir($session);
        }

        if ($session->mode === 'serempak') {
            return $base + $this->statusSerempak($session);
        }

        $attempts = $session->attempts()->mengikuti()->get();
        $selesai = $attempts->where('status', 'selesai')->count();
        $terjawab = Answer::whereIn('attempt_id', $attempts->pluck('id'))->count();
        $leaderboard = $session->leaderboard_live ? $this->leaderboard($session, null) : [];

        return $base + [
            'fase' => null,
            'total' => $attempts->count(),
            'selesai' => $selesai,
            'rata_terjawab' => $attempts->count() > 0 ? round($terjawab / $attempts->count(), 1) : 0,
            'leaderboard_live' => (bool) $session->leaderboard_live,
            'top5' => array_slice($leaderboard, 0, 5),
            'leaderboard' => $leaderboard,
        ];
    }

    /**
     * Kejadian terbaru untuk notifikasi layar. Dipakai juga oleh polling
     * 3 detik, sehingga peringatan tetap tampil saat websocket terputus.
     *
     * @return array<int, array<string, mixed>>
     */
    private function peringatanTerbaru(QuizSession $session): array
    {
        return AttemptEvent::query()
            ->whereHas('attempt', fn ($q) => $q->where('quiz_session_id', $session->id))
            ->when(
                ($session->clipboard_policy ?? 'monitor') !== 'block',
                fn ($query) => $query->whereNotIn('tipe', ['copy_attempt', 'paste_attempt'])
            )
            ->where('created_at', '>=', now()->subMinutes(5))
            ->with(['attempt' => fn ($q) => $q->with('user')->withCount('events')])
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->reverse()
            ->values()
            ->map(function (AttemptEvent $kejadian) use ($session) {
                $label = AttemptEvent::label($kejadian->tipe);

                return [
                    'id' => $kejadian->id,
                    'nama' => $kejadian->attempt?->user?->nama ?? 'Peserta',
                    'username' => $kejadian->attempt?->user?->username ?? '-',
                    'tipe' => $kejadian->tipe,
                    'pesan' => $label['pesan'],
                    'level' => $label['level'],
                    'waktu' => $kejadian->created_at?->timezone(app(OrganizationContext::class)->timezone())->format('H:i:s'),
                    'jumlah_pelanggaran' => max(1, (int) ($kejadian->attempt?->jumlah_pelanggaran ?? 0)),
                    'bukti_layar_aktif' => $session->pakaiScreenProctoring(),
                ];
            })
            ->all();
    }

    private function statusSerempak(QuizSession $session): array
    {
        $totalSoal = $session->sessionQuestions()->count();
        $urutan = $session->soal_aktif_urutan;
        $sessionQuestion = $session->sessionQuestions()->where('urutan', $urutan)->with('question.options')->first();

        $skor = $session->attempts()->mengikuti()->count();

        $data = [
            'fase' => $session->fase,
            'urutan' => $urutan,
            'total_soal' => $totalSoal,
            'total' => $skor,
            'ends_at' => $session->soal_berakhir_at,
            'jeda_detik' => $session->jeda_detik,
            'leaderboard_live' => (bool) $session->leaderboard_live,
        ];

        if ($sessionQuestion !== null) {
            $question = $sessionQuestion->question;
            $answers = Answer::where('question_id', $question->id)
                ->whereHas('attempt', fn ($q) => $q->where('quiz_session_id', $session->id))
                ->with('option')
                ->get();

            $data['sudah_menjawab'] = $answers->count();

            if ($session->fase === 'jeda') {
                $data['distribusi'] = $answers
                    ->groupBy(fn (Answer $a) => $question->evaluasiOtomatis($a)['teks_jawaban'] ?? 'Tidak dijawab')
                    ->map(fn (Collection $group, string $teks) => ['teks' => $teks, 'jumlah' => $group->count()])
                    ->values()
                    ->all();
                $data['jawaban_benar'] = $question->evaluasiOtomatis(null)['teks_kunci'];
                $leaderboard = $session->leaderboard_live ? $this->leaderboard($session, null) : [];
                $data['top5'] = array_slice($leaderboard, 0, 5);
                $data['leaderboard'] = $leaderboard;
                $data['pembahasan'] = $session->pembahasanTampil() ? $question->pembahasan : null;
            }
        }

        return $data;
    }

    private function hasilAkhir(QuizSession $session): array
    {
        if (! $session->nilaiTampil()) {
            return [
                'leaderboard' => [],
                'histogram' => [],
                'soal_terendah' => [],
            ];
        }

        $attempts = $session->attempts()->mengikuti()->with('user')->get();
        $totalSoal = $session->mode === 'serempak'
            ? max(1, $session->sessionQuestions()->count())
            : max(1, (int) $attempts->max(fn (Attempt $a) => $a->attemptQuestions()->count()));

        $persen = function (Attempt $a) use ($session, $totalSoal): float {
            if ($session->mode === 'serempak') {
                return round($a->skor_total / ($totalSoal * 1000) * 100, 1);
            }

            return (float) $a->skor_total;
        };

        $histogram = array_fill(0, 11, 0);

        foreach ($attempts as $attempt) {
            $bucket = (int) min(10, floor($persen($attempt) / 10));
            $histogram[$bucket]++;
        }

        $soalIds = $session->mode === 'serempak'
            ? $session->sessionQuestions()->pluck('question_id')->all()
            : AttemptQuestion::query()
                ->whereHas('attempt', fn ($q) => $q->where('quiz_session_id', $session->id))
                ->distinct()
                ->pluck('question_id')
                ->all();

        $soalTerendah = Question::withTrashed()
            ->with('options')
            ->whereIn('id', $soalIds)
            ->where('tipe', 'pilihan_ganda')
            ->get()
            ->map(function (Question $question) use ($session) {
                $peserta = AttemptQuestion::query()
                    ->where('question_id', $question->id)
                    ->whereHas('attempt', fn ($q) => $q->where('quiz_session_id', $session->id))
                    ->count();

                $benar = Answer::query()
                    ->where('answers.question_id', $question->id)
                    ->whereHas('attempt', fn ($q) => $q->where('quiz_session_id', $session->id))
                    ->join('options', 'options.id', '=', 'answers.option_id')
                    ->where('options.is_correct', true)
                    ->count();

                $persen = $peserta > 0 ? round($benar / $peserta * 100, 1) : 0;

                return ['teks' => $question->teks, 'persen' => $persen];
            })
            ->sortBy('persen')
            ->take(5)
            ->values()
            ->all();

        $quiz = $session->quiz ?? Quiz::withoutGlobalScopes()->find($session->quiz_id);

        return [
            'leaderboard' => ($quiz?->is_percobaan ?? false) ? [] : $attempts
                ->sortBy([['skor_total', 'desc'], ['selesai_at', 'asc']])
                ->values()
                ->map(fn (Attempt $a, int $i) => [
                    'posisi' => $i + 1,
                    'nama' => $a->user->nama,
                    'skor' => $a->skor_total,
                    'persen' => $persen($a),
                ])
                ->all(),
            'histogram' => $histogram,
            'soal_terendah' => $soalTerendah,
        ];
    }

    public function soalAktifUntukAttempt(QuizSession $session, Attempt $attempt): ?array
    {
        $urutan = $session->soal_aktif_urutan;

        if ($urutan === null) {
            return null;
        }

        $attemptQuestion = $attempt->attemptQuestions()
            ->where('urutan', $urutan)
            ->with('question.options')
            ->first();

        if ($attemptQuestion === null) {
            return null;
        }

        $question = $attemptQuestion->question;
        $order = $attemptQuestion->urutan_opsi_json;

        $options = $question->tipe === 'isian_singkat'
            ? collect()
            : collect($order)
                ->map(fn ($id) => $question->options->firstWhere('id', (int) $id))
                ->filter()
                ->values();

        $answer = Answer::where('attempt_id', $attempt->id)
            ->where('question_id', $question->id)
            ->first();

        return [
            'id' => $question->id,
            'teks' => $question->teks,
            'content_html' => QuestionContent::renderBlocks($question->content_blocks_json ?? [], true),
            'tipe' => $question->tipe,
            'label_tipe' => $question->labelTipe(),
            'bobot' => $question->bobot,
            'durasi_detik' => $question->durasi_detik,
            'opsi' => $options->map(fn (Option $o) => ['id' => $o->id, 'teks' => $o->teks])->all(),
            'jawaban_option_id' => $answer?->option_id,
            'jawaban_option_ids' => array_values(array_map('intval', $answer?->selected_option_ids_json ?? [])),
            'jawaban_teks' => $answer?->jawaban_teks ?? '',
            'urutan' => $urutan,
            'total_soal' => $session->sessionQuestions()->count(),
        ];
    }
}
