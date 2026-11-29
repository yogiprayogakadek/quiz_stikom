<?php

namespace App\Http\Controllers\Admin;

use App\Events\PesertaDikeluarkan;
use App\Events\PesertaDimintaLayar;
use App\Events\PesertaDipaksaKumpul;
use App\Events\PesertaWaktuDitambah;
use App\Events\SesiStatusUpdated;
use App\Events\SessionMonitorUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSessionRequest;
use App\Http\Requests\UpdateSessionRequest;
use App\Models\Answer;
use App\Models\Attempt;
use App\Models\AttemptEvent;
use App\Models\AttemptSnapshot;
use App\Models\AuditLog;
use App\Models\Kelas;
use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\User;
use App\Services\AttemptResetService;
use App\Services\QuestionMediaService;
use App\Services\QuizEngine;
use App\Support\ExamTools;
use App\Support\OrganizationContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SessionController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = in_array($status, ['draft', 'lobby', 'berjalan', 'selesai'], true) ? $status : null;
        $kelasFilter = (int) $request->query('kelas', 0);
        $jenis = $request->query('jenis');
        $jenis = in_array($jenis, ['real', 'simulasi'], true) ? $jenis : null;

        $sessions = QuizSession::with('quiz', 'remidi', 'kelas')
            ->whereHas('quiz')
            ->withCount('attempts')
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->when($kelasFilter > 0, fn ($q) => $q->where('kelas_id', $kelasFilter))
            ->when($jenis !== null, fn ($q) => $q->whereHas(
                'quiz',
                fn ($quiz) => $quiz->where('is_percobaan', $jenis === 'simulasi')
            ))
            ->orderByRaw("CASE status WHEN 'berjalan' THEN 0 WHEN 'lobby' THEN 1 WHEN 'draft' THEN 2 ELSE 3 END")
            ->orderByDesc('updated_at')
            ->get();

        $kelasList = Kelas::orderBy('nama')->get();

        return view('admin.sessions.index', compact('sessions', 'status', 'jenis', 'kelasList', 'kelasFilter'));
    }

    public function create(): View
    {
        $quizzes = Quiz::withCount('questions')->orderBy('judul')->get();
        $kelas = Kelas::orderBy('nama')->get();

        return view('admin.sessions.create', compact('quizzes', 'kelas'));
    }

    public function store(StoreSessionRequest $request, QuizEngine $engine): RedirectResponse
    {
        $data = $request->validated();
        $quiz = Quiz::query()->findOrFail($data['quiz_id']);
        $examTools = $request->boolean('exam_tools_present')
            ? ExamTools::forQuiz($data['exam_tools'] ?? [], (bool) $quiz->is_percobaan)
            : $quiz->examTools();
        $pembahasanMode = $data['pembahasan_mode']
            ?? ($request->boolean('tampilkan_pembahasan') ? 'terbuka' : 'tersembunyi');

        $session = QuizSession::create([
            'quiz_id' => $data['quiz_id'],
            'kelas_id' => $data['kelas_id'] ?? null,
            'nama' => $data['nama'],
            'kode_akses' => filled($data['kode_akses'] ?? null) ? strtoupper(trim((string) $data['kode_akses'])) : null,
            'mode' => $data['mode'],
            'acak_opsi' => $request->boolean('acak_opsi'),
            'navigasi_sekuensial' => $data['mode'] === 'acak' && $request->boolean('navigasi_sekuensial'),
            'timer_per_soal' => $data['mode'] === 'acak' && $request->boolean('timer_per_soal'),
            'pisah_konteks_soal' => $data['mode'] === 'acak' && $request->boolean('pisah_konteks_soal'),
            'watermark_layar' => $request->boolean('watermark_layar'),
            'tampilkan_pembahasan' => $pembahasanMode === 'terbuka',
            'pembahasan_mode' => $pembahasanMode,
            'leaderboard_live' => $request->boolean('leaderboard_live'),
            'max_peserta' => $data['max_peserta'] ?? null,
            'max_pelanggaran' => $data['max_pelanggaran'] ?? null,
            'durasi_peringatan' => $data['durasi_peringatan'] ?? 30,
            'pelanggaran_action' => $data['pelanggaran_action'] ?? 'submit',
            'pelanggaran_penalty_seconds' => ($data['pelanggaran_action'] ?? 'submit') === 'reduce_time'
                ? $data['pelanggaran_penalty_seconds']
                : null,
            'clipboard_policy' => $data['clipboard_policy'] ?? 'monitor',
            'webcam_proctoring' => $request->boolean('webcam_proctoring'),
            'screen_proctoring' => $data['screen_proctoring'] ?? 'off',
            'exam_tools_json' => $examTools,
            'jeda_detik' => $data['jeda_detik'],
            'durasi_total_detik' => $this->durasiTotalDetik($data),
            'batas_telat_menit' => $data['batas_telat_menit'] ?? null,
            ...$this->timingData($data),
            'status' => 'draft',
            'display_token' => Str::random(48),
            'created_by' => $request->user()->id,
        ]);

        if ($session->kelas_id !== null) {
            $session->allowedParticipants()->sync($session->kelas->peserta()->pluck('users.id')->all());
        }

        $engine->scheduleSessionJobs($session);

        return redirect()->route('admin.sessions.show', $session)->with('sukses', 'Sesi dibuat. Buka lobby saat peserta siap bergabung.');
    }

    public function show(QuizSession $session): View
    {
        $session->load('quiz.sourceQuiz', 'kelas', 'remidi');

        $data = $this->dataMonitor($session);

        $allParticipants = $session->kelas_id !== null
            ? $session->kelas->peserta()->orderBy('nama')->get()
            : User::where('role', 'peserta')->inCurrentOrganization()->orderBy('nama')->get();

        $allowedParticipantIds = $session->allowedParticipants()->pluck('users.id')->all();

        $trialParticipants = $session->status === 'draft' && ! $session->quiz->is_percobaan
            ? User::where('role', 'peserta')->inCurrentOrganization()->orderBy('nama')->get()
            : collect();

        // Jika belum ada filter peserta khusus yang disimpan, tandai semua peserta terdaftar secara default
        if (empty($allowedParticipantIds)) {
            $allowedParticipantIds = $allParticipants->pluck('id')->all();
        }

        return view('admin.sessions.show', $data + compact(
            'session',
            'allParticipants',
            'allowedParticipantIds',
            'trialParticipants'
        ));
    }

    public function trial(Request $request, QuizSession $session, QuestionMediaService $mediaService): RedirectResponse
    {
        $eligibleIds = User::query()
            ->where('role', 'peserta')
            ->inCurrentOrganization()
            ->pluck('id');

        $data = $request->validate([
            'trial_participant_ids' => ['required', 'array', 'min:1', 'max:10000'],
            'trial_participant_ids.*' => ['integer', 'distinct', Rule::in($eligibleIds->all())],
        ], [
            'trial_participant_ids.required' => 'Pilih minimal satu peserta penguji.',
            'trial_participant_ids.min' => 'Pilih minimal satu peserta penguji.',
            'trial_participant_ids.*.in' => 'Peserta penguji harus aktif di workspace ini.',
            'trial_participant_ids.*.distinct' => 'Peserta penguji tidak boleh dipilih lebih dari sekali.',
        ]);

        if ($session->status !== 'draft') {
            throw ValidationException::withMessages(['trial' => 'Simulasi hanya dapat dibuat dari sesi yang masih draft.']);
        }

        $session->loadMissing('quiz');
        if ($session->quiz->is_percobaan) {
            throw ValidationException::withMessages(['trial' => 'Simulasi tidak dapat dibuat dari kuis percobaan.']);
        }

        $participantIds = collect($data['trial_participant_ids'])->map(fn ($id) => (int) $id)->all();
        if ($session->max_peserta !== null && count($participantIds) > $session->max_peserta) {
            throw ValidationException::withMessages([
                'trial_participant_ids' => "Maksimal {$session->max_peserta} peserta sesuai batas sesi.",
            ]);
        }

        $storedPaths = [];
        try {
            $trialSession = DB::transaction(function () use ($request, $session, $participantIds, $mediaService, &$storedPaths) {
                $sourceSession = QuizSession::query()
                    ->with(['quiz.questions' => fn ($query) => $query->with(['options', 'media'])->orderBy('id')])
                    ->lockForUpdate()
                    ->findOrFail($session->id);

                if ($sourceSession->status !== 'draft' || $sourceSession->quiz->is_percobaan) {
                    throw ValidationException::withMessages(['trial' => 'Sesi sumber berubah dan tidak lagi dapat dibuatkan simulasi.']);
                }

                $sourceQuiz = $sourceSession->quiz;
                $trialQuiz = $sourceQuiz->replicate(['id', 'created_at', 'updated_at']);
                $trialQuiz->fill([
                    'source_quiz_id' => $sourceQuiz->id,
                    'judul' => Str::limit($sourceQuiz->judul.' — Simulasi', 255, ''),
                    'is_percobaan' => true,
                    'exam_tools_json' => ExamTools::forNewTrial($sourceQuiz->exam_tools_json),
                    'created_by' => $request->user()->id,
                ]);
                $trialQuiz->save();

                foreach ($sourceQuiz->questions as $question) {
                    $trialQuestion = $question->replicate(['id', 'quiz_id', 'created_at', 'updated_at', 'deleted_at']);
                    $trialQuestion->quiz_id = $trialQuiz->id;
                    $trialQuestion->save();

                    $contentBlocks = $mediaService->cloneBlocks(
                        $question,
                        $trialQuestion,
                        $question->content_blocks_json ?? [],
                        $storedPaths,
                    );
                    $subQuestions = collect($question->sub_soal_json ?? [])->map(function (array $part) use ($question, $trialQuestion, $mediaService, &$storedPaths) {
                        $blocks = $mediaService->cloneBlocks(
                            $question,
                            $trialQuestion,
                            $part['content_blocks'] ?? [],
                            $storedPaths,
                        );
                        if ($blocks !== [] || array_key_exists('content_blocks', $part)) {
                            $part['content_blocks'] = $blocks;
                        }

                        return $part;
                    })->all();
                    $trialQuestion->update([
                        'content_blocks_json' => $contentBlocks,
                        'sub_soal_json' => $subQuestions,
                    ]);

                    foreach ($question->options as $option) {
                        $trialOption = $option->replicate(['id', 'question_id']);
                        $trialOption->question_id = $trialQuestion->id;
                        $trialOption->save();
                    }
                }

                $trialSession = QuizSession::create([
                    'quiz_id' => $trialQuiz->id,
                    'kelas_id' => null,
                    'nama' => Str::limit($sourceSession->nama.' - Simulasi', 160, ''),
                    'mode' => $sourceSession->mode,
                    'jenis' => 'utama',
                    'acak_opsi' => $sourceSession->acak_opsi,
                    'navigasi_sekuensial' => (bool) $sourceSession->navigasi_sekuensial,
                    'timer_per_soal' => (bool) $sourceSession->timer_per_soal,
                    'pisah_konteks_soal' => (bool) $sourceSession->pisah_konteks_soal,
                    'watermark_layar' => (bool) $sourceSession->watermark_layar,
                    'webcam_proctoring' => (bool) $sourceSession->webcam_proctoring,
                    'screen_proctoring' => $sourceSession->screen_proctoring ?? 'off',
                    'batas_telat_menit' => $sourceSession->batas_telat_menit,
                    'tampilkan_pembahasan' => $sourceSession->tampilkan_pembahasan,
                    'pembahasan_mode' => $sourceSession->pembahasan_mode,
                    'leaderboard_live' => $sourceSession->leaderboard_live,
                    'max_peserta' => $sourceSession->max_peserta,
                    'max_pelanggaran' => $sourceSession->max_pelanggaran,
                    'durasi_peringatan' => $sourceSession->durasi_peringatan,
                    'pelanggaran_action' => $sourceSession->pelanggaran_action,
                    'pelanggaran_penalty_seconds' => $sourceSession->pelanggaran_penalty_seconds,
                    'clipboard_policy' => $sourceSession->clipboard_policy,
                    'exam_tools_json' => ExamTools::forNewTrial($sourceSession->exam_tools_json),
                    'jeda_detik' => $sourceSession->jeda_detik,
                    'durasi_total_detik' => $sourceSession->durasi_total_detik,
                    'timing_mode' => $sourceSession->timing_mode,
                    'scheduled_start_at' => $sourceSession->scheduled_start_at,
                    'scheduled_end_at' => $sourceSession->scheduled_end_at,
                    'status' => 'draft',
                    'display_token' => Str::random(48),
                    'created_by' => $request->user()->id,
                ]);

                $trialSession->allowedParticipants()->sync($participantIds);

                return $trialSession;
            });
        } catch (\Throwable $exception) {
            $mediaService->cleanupPaths($storedPaths);
            throw $exception;
        }

        return redirect()
            ->route('admin.sessions.show', $trialSession)
            ->with('sukses', 'Simulasi dibuat. Periksa pengaturan, lalu buka lobby saat peserta penguji siap.');
    }

    /**
     * Pratinjau baca-saja: menampilkan isi sesi dan contoh tampilan peserta
     * tanpa membuat attempt, membuka soal, atau mengirim broadcast.
     */
    public function preview(QuizSession $session): View
    {
        $session->load('quiz', 'kelas');

        $dariSesi = $session->sessionQuestions()->exists();

        $soal = $dariSesi
            ? $session->sessionQuestions()->with('question.options')->get()->pluck('question')->filter()->values()
            : $session->quiz->questions()->with('options')->orderBy('id')->get();

        return view('admin.sessions.preview', [
            'session' => $session,
            'soal' => $soal,
            'dariSesi' => $dariSesi,
            'totalKuis' => $session->quiz->questions()->count(),
        ]);
    }

    /**
     * Potongan halaman yang dipakai polling halaman admin supaya daftar
     * peserta dan statusnya ikut berubah saat peserta bergabung atau menjawab.
     */
    public function monitor(QuizSession $session): JsonResponse
    {
        $session->load('quiz');

        $data = $this->dataMonitor($session) + ['session' => $session];

        return response()->json([
            'status' => view('admin.sessions._status', $data)->render(),
            'pembahasan' => view('admin.sessions._pembahasan', $data)->render(),
            'peserta' => view('admin.sessions._peserta', $data)->render(),
            'proctoring' => view('admin.sessions._proctoring', $data)->render(),
            'proctoring_count' => $data['kejadianTerbaru']->count(),
            'online_count' => $data['onlineCount'],
        ]);
    }

    /**
     * @return array{attempts: Collection<int, Attempt>, soalAktif: mixed, sudahMenjawab: int, totalPeserta: int}
     */
    private function dataMonitor(QuizSession $session): array
    {
        $attempts = $session->attempts()
            ->with('user')
            ->orderByDesc('skor_total')
            ->orderBy('created_at')
            ->get();

        $soalAktif = $session->soalAktif();

        if ($soalAktif !== null) {
            $soalAktif->load('question');
        }

        $sudahMenjawab = $session->soal_aktif_urutan !== null && $soalAktif !== null
            ? Answer::query()
                ->whereHas('attempt', fn ($q) => $q->where('quiz_session_id', $session->id))
                ->where('question_id', $soalAktif->question_id)
                ->count()
            : 0;

        $kejadianTerbaru = AttemptEvent::query()
            ->whereHas('attempt', fn ($q) => $q->where('quiz_session_id', $session->id))
            ->with('attempt.user')
            ->latest('id')
            ->limit(25)
            ->get();

        $snapshotTerbaru = AttemptSnapshot::query()
            ->whereHas('attempt', fn ($q) => $q->where('quiz_session_id', $session->id))
            ->with('attempt.user')
            ->latest('id')
            ->limit(12)
            ->get();

        return [
            'attempts' => $attempts,
            'soalAktif' => $soalAktif,
            'sudahMenjawab' => $sudahMenjawab,
            'totalPeserta' => $attempts->filter(fn (Attempt $attempt) => $attempt->sudahMengikuti())->count(),
            'pembahasanSelesai' => $attempts
                ->filter(fn (Attempt $attempt) => $attempt->sudahMengikuti() && $attempt->status === 'selesai')
                ->count(),
            'onlineCount' => $attempts->filter(fn (Attempt $attempt) => $attempt->isOnline())->count(),
            'kejadianTerbaru' => $kejadianTerbaru,
            'snapshotTerbaru' => $snapshotTerbaru,
        ];
    }

    public function edit(QuizSession $session): View
    {
        $quizzes = Quiz::withCount('questions')->orderBy('judul')->get();
        $kelas = Kelas::orderBy('nama')->get();

        return view('admin.sessions.edit', compact('session', 'quizzes', 'kelas'));
    }

    public function update(UpdateSessionRequest $request, QuizSession $session, QuizEngine $engine): RedirectResponse
    {
        $data = $request->validated();
        $kelasLama = $session->kelas_id;
        $quiz = Quiz::query()->findOrFail($data['quiz_id']);
        $examTools = $request->boolean('exam_tools_present')
            ? ExamTools::forQuiz($data['exam_tools'] ?? [], (bool) $quiz->is_percobaan)
            : $session->examTools();

        if ($session->status !== 'draft') {
            if ((int) $data['quiz_id'] !== $session->quiz_id
                || $data['mode'] !== $session->mode
                || (int) ($data['kelas_id'] ?? 0) !== (int) $kelasLama
                || $examTools !== $session->examTools()) {
                throw ValidationException::withMessages([
                    'mode' => 'Mode, kuis, kelas, dan alat bantu terkunci karena sesi sudah keluar dari status draft.',
                ]);
            }
        }

        $pembahasanMode = $data['pembahasan_mode']
            ?? ($request->boolean('tampilkan_pembahasan') ? 'terbuka' : 'tersembunyi');

        $session->update([
            'quiz_id' => $data['quiz_id'],
            'kelas_id' => $data['kelas_id'] ?? null,
            'nama' => $data['nama'],
            'kode_akses' => filled($data['kode_akses'] ?? null) ? strtoupper(trim((string) $data['kode_akses'])) : null,
            'mode' => $data['mode'],
            'acak_opsi' => $request->boolean('acak_opsi'),
            'navigasi_sekuensial' => $data['mode'] === 'acak' && $request->boolean('navigasi_sekuensial'),
            'timer_per_soal' => $data['mode'] === 'acak' && $request->boolean('timer_per_soal'),
            'pisah_konteks_soal' => $data['mode'] === 'acak' && $request->boolean('pisah_konteks_soal'),
            'watermark_layar' => $request->boolean('watermark_layar'),
            'tampilkan_pembahasan' => $pembahasanMode === 'terbuka',
            'pembahasan_mode' => $pembahasanMode,
            'leaderboard_live' => $request->boolean('leaderboard_live'),
            'max_peserta' => $data['max_peserta'] ?? null,
            'max_pelanggaran' => $data['max_pelanggaran'] ?? null,
            'durasi_peringatan' => $data['durasi_peringatan'] ?? 30,
            'pelanggaran_action' => $data['pelanggaran_action'] ?? 'submit',
            'pelanggaran_penalty_seconds' => ($data['pelanggaran_action'] ?? 'submit') === 'reduce_time'
                ? $data['pelanggaran_penalty_seconds']
                : null,
            'clipboard_policy' => $data['clipboard_policy'] ?? 'monitor',
            'webcam_proctoring' => $request->boolean('webcam_proctoring'),
            'screen_proctoring' => $data['screen_proctoring'] ?? 'off',
            'exam_tools_json' => $examTools,
            'jeda_detik' => $data['jeda_detik'],
            'durasi_total_detik' => $this->durasiTotalDetik($data),
            'batas_telat_menit' => $data['batas_telat_menit'] ?? null,
            ...$this->timingData($data),
        ]);

        if ((int) $session->kelas_id !== (int) $kelasLama) {
            $session->allowedParticipants()->sync(
                $session->kelas_id === null ? [] : $session->kelas->peserta()->pluck('users.id')->all()
            );
        }

        $engine->scheduleSessionJobs($session->fresh());

        return redirect()->route('admin.sessions.show', $session)->with('sukses', 'Pengaturan sesi diperbarui.');
    }

    public function pembahasan(Request $request, QuizSession $session, QuizEngine $engine): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:tersembunyi,otomatis,terbuka'],
        ]);

        $session->update([
            'pembahasan_mode' => $data['mode'],
            'tampilkan_pembahasan' => $data['mode'] === 'terbuka',
        ]);

        $fresh = $session->fresh();
        $engine->siarkanDisplay($fresh);
        SesiStatusUpdated::safeDispatch($fresh, ['action' => 'pembahasan_updated']);

        $label = match ($data['mode']) {
            'terbuka' => 'Pembahasan dibuka sekarang.',
            'otomatis' => 'Pembahasan akan dibuka setelah semua peserta selesai.',
            default => 'Pembahasan disembunyikan.',
        };

        return back()->with('sukses', $label);
    }

    public function nilai(Request $request, QuizSession $session, QuizEngine $engine): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:ditampilkan,disembunyikan'],
        ]);

        $ditampilkan = $data['status'] === 'ditampilkan';
        $berubah = false;
        $fresh = DB::transaction(function () use ($session, $ditampilkan, &$berubah) {
            $locked = QuizSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($locked->status !== 'selesai') {
                throw ValidationException::withMessages([
                    'nilai' => 'Nilai hanya dapat diatur setelah sesi selesai.',
                ]);
            }

            if ($ditampilkan && ! $locked->nilaiSiapDipublikasikan()) {
                throw ValidationException::withMessages([
                    'nilai' => 'Selesaikan seluruh attempt dan penilaian essay sebelum menampilkan nilai.',
                ]);
            }

            if ($locked->nilaiTampil() === $ditampilkan) {
                return $locked;
            }

            $sebelumnya = $locked->nilaiTampil();
            $locked->update(['nilai_ditampilkan' => $ditampilkan]);
            $berubah = true;

            AuditLog::record('session_score_visibility_changed', 'quiz_session', $locked->id, [
                'from' => $sebelumnya,
                'to' => $ditampilkan,
                'session_name' => $locked->nama,
            ]);

            return $locked->fresh();
        });

        if ($berubah) {
            $engine->siarkanDisplay($fresh);
            SesiStatusUpdated::safeDispatch($fresh, ['action' => 'nilai_visibility_updated']);
        }

        return back()->with('sukses', $ditampilkan
            ? 'Nilai telah ditampilkan kepada peserta.'
            : 'Nilai telah disembunyikan dari peserta.');
    }

    public function destroy(QuizSession $session): RedirectResponse
    {
        if (! $session->quiz->is_percobaan) {
            throw ValidationException::withMessages([
                'hapus' => 'Hanya sesi simulasi yang dapat dihapus. Sesi ujian nyata harus dipertahankan.',
            ]);
        }

        if (! in_array($session->status, ['draft', 'selesai'], true)) {
            throw ValidationException::withMessages([
                'hapus' => 'Simulasi harus berstatus draft atau selesai sebelum dapat dihapus.',
            ]);
        }

        $sessionCopy = clone $session;
        $trialQuiz = $session->quiz()
            ->where('is_percobaan', true)
            ->whereNotNull('source_quiz_id')
            ->first();

        DB::transaction(function () use ($session, $trialQuiz) {
            $session->delete();

            if ($trialQuiz !== null && ! $trialQuiz->sessions()->exists()) {
                $trialQuiz->delete();
            }
        });
        SesiStatusUpdated::safeDispatch($sessionCopy, ['action' => 'deleted']);

        return redirect()->route('admin.sessions.index')->with('sukses', 'Sesi dihapus.');
    }

    public function openLobby(QuizSession $session, QuizEngine $engine): RedirectResponse
    {
        if ($session->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Lobby hanya bisa dibuka dari status draft.']);
        }

        if ($session->isTerjadwal()
            && $session->scheduled_end_at !== null
            && now()->greaterThanOrEqualTo($session->scheduled_end_at)) {
            throw ValidationException::withMessages(['status' => 'Jadwal selesai sudah terlewat. Ubah jadwal sebelum membuka lobby.']);
        }

        $session->update([
            'status' => 'lobby',
            'dibuka_at' => now(),
            'display_token' => $session->display_token ?: Str::random(48),
        ]);

        $fresh = $session->fresh();
        try {
            $engine->siarkanDisplay($fresh);
        } catch (\Throwable $e) {
            Log::warning('Broadcast display error: '.$e->getMessage());
        }
        SesiStatusUpdated::safeDispatch($fresh);
        $engine->scheduleSessionJobs($fresh);

        return back()->with('sukses', 'Lobby dibuka. Mode dan kuis sekarang terkunci.');
    }

    public function start(Request $request, QuizSession $session, QuizEngine $engine): RedirectResponse
    {
        if ($session->status !== 'lobby') {
            throw ValidationException::withMessages(['status' => 'Sesi hanya bisa dimulai dari lobby.']);
        }

        if ($request->has('peserta_ids')) {
            $validated = $request->validate([
                'peserta_ids' => ['required', 'array', 'min:1'],
                'peserta_ids.*' => ['integer', 'exists:users,id'],
            ], [
                'peserta_ids.required' => 'Pilih minimal satu peserta yang hadir.',
                'peserta_ids.min' => 'Pilih minimal satu peserta yang hadir.',
            ]);

            $selectedIds = collect($validated['peserta_ids'])->map(fn ($id) => (int) $id)->all();
            $session->allowedParticipants()->sync($selectedIds);

            // Hapus attempt peserta yang tidak terpilih (status menunggu)
            $session->attempts()
                ->where('status', 'menunggu')
                ->whereNotIn('user_id', $selectedIds)
                ->delete();

            // Buat attempt untuk peserta terpilih jika belum ada
            foreach ($selectedIds as $uid) {
                Attempt::firstOrCreate(
                    ['quiz_session_id' => $session->id, 'user_id' => $uid],
                    ['status' => 'menunggu']
                );
            }
        }

        $engine->mulaiSesi($session);

        return back()->with('sukses', $session->mode === 'serempak'
            ? 'Sesi Serempak dimulai. Soal pertama sudah dibuka.'
            : 'Sesi Acak dimulai. Peserta bisa menekan Mulai mengerjakan.');
    }

    public function updateParticipants(Request $request, QuizSession $session, QuizEngine $engine): RedirectResponse
    {
        if (! in_array($session->status, ['draft', 'lobby'], true)) {
            throw ValidationException::withMessages(['status' => 'Daftar peserta hanya bisa diubah sebelum sesi berjalan.']);
        }

        $validated = $request->validate([
            'peserta_ids' => ['required', 'array', 'min:1'],
            'peserta_ids.*' => ['integer', 'exists:users,id'],
        ], [
            'peserta_ids.required' => 'Pilih minimal satu peserta yang hadir.',
            'peserta_ids.min' => 'Pilih minimal satu peserta yang hadir.',
        ]);

        $selectedIds = collect($validated['peserta_ids'])->map(fn ($id) => (int) $id)->all();
        $session->allowedParticipants()->sync($selectedIds);

        // Hapus attempt peserta yang tidak terpilih (status menunggu)
        $session->attempts()
            ->where('status', 'menunggu')
            ->whereNotIn('user_id', $selectedIds)
            ->delete();

        // Buat attempt untuk peserta terpilih jika belum ada
        foreach ($selectedIds as $uid) {
            Attempt::firstOrCreate(
                ['quiz_session_id' => $session->id, 'user_id' => $uid],
                ['status' => 'menunggu']
            );
        }

        $fresh = $session->fresh();
        try {
            $engine->siarkanDisplay($fresh);
        } catch (\Throwable $e) {
            Log::warning('Broadcast display error: '.$e->getMessage());
        }
        SesiStatusUpdated::safeDispatch($fresh, ['action' => 'peserta_updated']);

        return back()->with('sukses', 'Daftar peserta hadir berhasil disimpan ('.count($selectedIds).' peserta dipilih).');
    }

    /**
     * Kumpulkan pekerjaan seorang peserta saat sesi masih berjalan.
     */
    public function forceFinish(Request $request, QuizSession $session, Attempt $attempt, QuizEngine $engine): RedirectResponse
    {
        $this->pastikanAttemptMilikSesi($session, $attempt);

        if ($session->status !== 'berjalan' || $attempt->status !== 'berjalan') {
            throw ValidationException::withMessages([
                'peserta' => 'Hanya pekerjaan yang sedang berjalan yang bisa dikumpulkan.',
            ]);
        }

        $attempt->loadMissing('user');
        $nama = $attempt->user?->nama ?? 'Peserta';
        $username = $attempt->user?->username;

        $engine->kumpulkanPaksa($attempt);

        Log::notice('Admin mengumpulkan pekerjaan peserta secara paksa.', [
            'admin_id' => $request->user()->id,
            'admin_username' => $request->user()->username,
            'attempt_id' => $attempt->id,
            'peserta' => $nama,
            'peserta_username' => $username,
            'quiz_session_id' => $session->id,
        ]);

        $fresh = $session->fresh();
        $engine->siarkanDisplay($fresh);
        SesiStatusUpdated::safeDispatch($fresh, ['action' => 'attempt_dikumpulkan']);
        SessionMonitorUpdated::safeDispatch($session->id, ['action' => 'force_finish']);
        PesertaDipaksaKumpul::safeDispatch($session->id, $attempt->user_id, $attempt->id);

        return back()->with('sukses', 'Pekerjaan '.$nama.' dikumpulkan. Nilai dihitung dari jawaban yang tersimpan.');
    }

    /**
     * Keluarkan peserta dari sesi: cabut izin ikut serta dan hapus attempt-nya.
     */
    public function kick(Request $request, QuizSession $session, Attempt $attempt, QuizEngine $engine): RedirectResponse
    {
        $this->pastikanAttemptMilikSesi($session, $attempt);

        if (! in_array($session->status, ['lobby', 'berjalan'], true)) {
            throw ValidationException::withMessages([
                'peserta' => 'Peserta hanya bisa dikeluarkan saat lobby atau sesi berjalan.',
            ]);
        }

        $attempt->loadMissing('user');
        $nama = $attempt->user?->nama ?? 'Peserta';
        $username = $attempt->user?->username;
        $userId = $attempt->user_id;

        DB::transaction(function () use ($session, $attempt, $userId) {
            // Sesi tanpa daftar peserta berarti terbuka untuk semua. Kunci daftarnya
            // dulu supaya peserta yang dikeluarkan tidak bisa langsung bergabung lagi.
            $diizinkan = $session->allowedParticipants()->pluck('users.id')->all();

            if ($diizinkan === []) {
                $diizinkan = User::where('role', 'peserta')->inCurrentOrganization()->pluck('id')->all();
            }

            $session->allowedParticipants()->sync(array_values(array_diff($diizinkan, [$userId])));
            $attempt->delete();
        });

        Log::notice('Admin mengeluarkan peserta dari sesi.', [
            'admin_id' => $request->user()->id,
            'admin_username' => $request->user()->username,
            'peserta' => $nama,
            'peserta_username' => $username,
            'quiz_session_id' => $session->id,
        ]);

        $fresh = $session->fresh();
        $engine->siarkanDisplay($fresh);
        SesiStatusUpdated::safeDispatch($fresh, ['action' => 'peserta_dikeluarkan']);
        SessionMonitorUpdated::safeDispatch($session->id, ['action' => 'kick', 'user_id' => $userId]);
        PesertaDikeluarkan::safeDispatch($session->id, $userId);

        return back()->with('sukses', $nama.' dikeluarkan dari sesi ini dan tidak bisa bergabung lagi.');
    }

    public function peekScreen(Request $request, QuizSession $session, Attempt $attempt): JsonResponse|RedirectResponse
    {
        $this->pastikanAttemptMilikSesi($session, $attempt);

        if ($request->boolean('stop')) {
            $attempt->forceFill(['screen_peek_until' => null])->save();
            PesertaDimintaLayar::safeDispatch($session->id, $attempt->user_id, $attempt->id, 0);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'active' => false,
                    'screen_peek_until' => null,
                ]);
            }

            return back()->with('sukses', 'Mode pantau langsung dihentikan.');
        }

        if ($session->status !== 'berjalan' || $attempt->status !== 'berjalan') {
            throw ValidationException::withMessages([
                'peserta' => 'Pantau live hanya tersedia untuk peserta yang sedang mengerjakan ujian.',
            ]);
        }

        $untilMs = now()->addSeconds(60)->getTimestampMs();
        $attempt->forceFill(['screen_peek_until' => $untilMs])->save();

        AuditLog::record('attempt_screen_peek_requested', 'attempt', $attempt->id, [
            'quiz_session_id' => $session->id,
            'participant_id' => $attempt->user_id,
            'until_ms' => $untilMs,
        ], $session->organization_id);

        PesertaDimintaLayar::safeDispatch($session->id, $attempt->user_id, $attempt->id, $untilMs);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'active' => true,
                'screen_peek_until' => $untilMs,
            ]);
        }

        $nama = $attempt->user?->nama ?? 'peserta';

        return back()->with('sukses', "Mode pantau langsung diaktifkan 60 detik untuk {$nama} tanpa mengganggu layar ujian.");
    }

    public function attemptSnapshots(QuizSession $session, Attempt $attempt): JsonResponse
    {
        $this->pastikanAttemptMilikSesi($session, $attempt);
        $attempt->loadMissing('user', 'quizSession.organization');

        $tz = $attempt->quizSession?->organization?->timezone ?: config('app.timezone', 'Asia/Makassar');
        $nowMs = now()->getTimestampMs();
        $peekUntil = (int) ($attempt->screen_peek_until ?? 0);
        $media = $attempt->mediaState();

        $daftar = AttemptSnapshot::query()
            ->where('attempt_id', $attempt->id)
            ->latest('id')
            ->limit(16)
            ->get()
            ->map(fn (AttemptSnapshot $snap) => [
                'id' => $snap->id,
                'url' => $snap->url(),
                'capture_source' => $snap->capture_source,
                'trigger_type' => $snap->trigger_type,
                'question_urutan' => $snap->question_urutan,
                'time' => $snap->captured_at?->timezone($tz)->format('H:i:s') ?? '-',
                'ago_seconds' => $snap->captured_at ? max(0, (int) $snap->captured_at->diffInSeconds(now())) : null,
            ])
            ->values();

        return response()->json([
            'ok' => true,
            'participant_name' => $attempt->user?->nama ?? 'Peserta',
            'participant_username' => $attempt->user?->username ?? '-',
            'attempt_status' => $attempt->status,
            'online' => $attempt->isOnline(),
            'screen_ready' => $media['screen_ready'],
            'webcam_ready' => $media['webcam_ready'],
            'expect_screen' => $session->pakaiScreenProctoring(),
            'expect_webcam' => (bool) $session->webcam_proctoring,
            'screen_policy' => $session->screen_proctoring ?? 'off',
            'screen_peek_active' => $peekUntil > $nowMs,
            'remaining_seconds' => $peekUntil > $nowMs ? (int) ceil(($peekUntil - $nowMs) / 1000) : 0,
            'latest_screen' => $daftar->firstWhere('capture_source', 'screen'),
            'latest_webcam' => $daftar->firstWhere('capture_source', 'webcam'),
            'snapshots' => $daftar,
        ]);
    }

    /**
     * Tambah waktu ujian untuk peserta tertentu (mode acak).
     */
    public function addTime(Request $request, QuizSession $session, Attempt $attempt): RedirectResponse
    {
        $this->pastikanAttemptMilikSesi($session, $attempt);

        if ($session->mode !== 'acak' || $session->isTerjadwal() || $session->status !== 'berjalan' || $attempt->status !== 'berjalan') {
            throw ValidationException::withMessages([
                'peserta' => 'Penambahan waktu hanya tersedia untuk sesi Mode Acak berbasis durasi yang sedang berjalan.',
            ]);
        }

        $data = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:180'],
        ]);

        $this->tambahWaktu($session, [$attempt->id], (int) $data['minutes']);

        return back()->with('sukses', "Waktu ujian berhasil ditambah {$data['minutes']} menit.");
    }

    public function addTimeBulk(Request $request, QuizSession $session): RedirectResponse
    {
        if ($session->mode !== 'acak' || $session->isTerjadwal() || $session->status !== 'berjalan') {
            throw ValidationException::withMessages([
                'peserta' => 'Penambahan waktu hanya tersedia untuk sesi Mode Acak berbasis durasi yang sedang berjalan.',
            ]);
        }

        $data = $request->validate([
            'attempt_ids' => ['required', 'array', 'min:1'],
            'attempt_ids.*' => ['integer'],
            'minutes' => ['required', 'integer', 'min:1', 'max:180'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['attempt_ids'])));
        $jumlahBerjalan = $session->attempts()
            ->whereIn('id', $ids)
            ->where('status', 'berjalan')
            ->count();

        if ($jumlahBerjalan !== count($ids)) {
            throw ValidationException::withMessages([
                'attempt_ids' => 'Pilih peserta yang masih mengerjakan ujian di sesi ini.',
            ]);
        }

        $this->tambahWaktu($session, $ids, (int) $data['minutes']);

        return back()->with('sukses', "Waktu ujian {$jumlahBerjalan} peserta berhasil ditambah {$data['minutes']} menit.");
    }

    /**
     * @param  array<int, int>  $attemptIds
     */
    private function tambahWaktu(QuizSession $session, array $attemptIds, int $minutes): void
    {
        $nowMs = now()->getTimestampMs();

        $attempts = DB::transaction(function () use ($session, $attemptIds, $minutes, $nowMs) {
            $attempts = $session->attempts()
                ->whereIn('id', $attemptIds)
                ->where('status', 'berjalan')
                ->with('user')
                ->lockForUpdate()
                ->get();

            if ($attempts->count() !== count($attemptIds)) {
                throw ValidationException::withMessages([
                    'peserta' => 'Sebagian peserta sudah tidak mengerjakan ujian. Muat ulang lalu coba lagi.',
                ]);
            }

            foreach ($attempts as $attempt) {
                $basis = ($attempt->batas_akhir_at && $attempt->batas_akhir_at > $nowMs)
                    ? (int) $attempt->batas_akhir_at
                    : $nowMs;

                $attempt->batas_akhir_at = $basis + ($minutes * 60 * 1000);
                $attempt->save();
            }

            return $attempts;
        });

        foreach ($attempts as $attempt) {
            PesertaWaktuDitambah::safeDispatch(
                $session->id,
                $attempt->user_id,
                $attempt->id,
                (int) $attempt->batas_akhir_at,
                $minutes,
                $nowMs,
            );
        }

        SessionMonitorUpdated::safeDispatch($session->id, [
            'action' => 'add_time',
            'user_ids' => $attempts->pluck('user_id')->all(),
            'attempt_ids' => $attempts->pluck('id')->all(),
            'minutes' => $minutes,
        ]);
    }

    /**
     * Reset attempt peserta agar bisa masuk atau mengulang dari awal tanpa dikeluarkan dari sesi.
     */
    public function resetAttempt(
        Request $request,
        QuizSession $session,
        Attempt $attempt,
        AttemptResetService $resetter,
    ): RedirectResponse {
        $this->pastikanAttemptMilikSesi($session, $attempt);
        $request->mergeIfMissing(['reset_mode' => 'fresh']);

        $attempt->loadMissing('user');
        $nama = $attempt->user?->nama ?? 'Peserta';
        $userId = $attempt->user_id;

        $data = $request->validate([
            'reset_mode' => ['required', 'in:fresh,resume'],
            'konfirmasi' => ['nullable', 'required_if:reset_mode,fresh', 'in:HAPUS'],
            'retry_duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600', 'required_if:reset_mode,resume'],
        ], [
            'reset_mode.required' => 'Pilih cara peserta mengulang.',
            'reset_mode.in' => 'Pilihan pengulangan tidak valid.',
            'konfirmasi.required_if' => 'Konfirmasikan bahwa seluruh pekerjaan akan dihapus.',
            'konfirmasi.in' => 'Konfirmasi penghapusan tidak valid.',
            'retry_duration_minutes.required_if' => 'Isi durasi ulang untuk melanjutkan jawaban terakhir.',
            'retry_duration_minutes.min' => 'Durasi ulang minimal 1 menit.',
            'retry_duration_minutes.max' => 'Durasi ulang maksimal 600 menit.',
        ]);

        $resetter->reset($attempt, $data['reset_mode'], $data['retry_duration_minutes'] ?? null);

        Log::notice('Admin mereset attempt peserta via ruang kendali.', [
            'admin_id' => $request->user()->id,
            'admin_username' => $request->user()->username,
            'peserta' => $nama,
            'user_id' => $userId,
            'quiz_session_id' => $session->id,
            'reset_mode' => $data['reset_mode'],
            'retry_duration_minutes' => $data['retry_duration_minutes'] ?? null,
        ]);

        SessionMonitorUpdated::safeDispatch($session->id, [
            'action' => 'reset_attempt',
            'user_id' => $userId,
        ]);
        SesiStatusUpdated::safeDispatch($session->fresh(), ['action' => 'nilai_visibility_updated']);
        PesertaDikeluarkan::safeDispatch($session->id, $userId);

        $message = $data['reset_mode'] === 'resume'
            ? "Attempt {$nama} dibuka ulang dengan jawaban terakhir."
            : "Attempt {$nama} dihapus. Peserta dapat mengulang dari awal.";

        return back()->with('sukses', $message);
    }

    private function pastikanAttemptMilikSesi(QuizSession $session, Attempt $attempt): void
    {
        abort_unless((int) $attempt->quiz_session_id === (int) $session->id, 404);
    }

    /**
     * Mode Acak memakai satu timer global. Sesi essay tanpa isian admin
     * memakai 100 menit; sesi PG tanpa isian tetap memakai jumlah durasi soal.
     */
    private function durasiTotalDetik(array $data): ?int
    {
        if (($data['mode'] ?? null) !== 'acak' || ($data['timing_mode'] ?? 'duration') === 'scheduled') {
            return null;
        }

        $menit = $data['durasi_total_menit'] ?? null;

        if ($menit === null) {
            $punyaEssay = Quiz::query()
                ->whereKey($data['quiz_id'])
                ->whereHas('questions', fn ($query) => $query->where('tipe', 'essay'))
                ->exists();

            if ($punyaEssay) {
                $menit = 100;
            }
        }

        return $menit !== null ? (int) $menit * 60 : null;
    }

    private function timingData(array $data): array
    {
        if (($data['timing_mode'] ?? 'duration') !== 'scheduled') {
            return [
                'timing_mode' => 'duration',
                'scheduled_start_at' => null,
                'scheduled_end_at' => null,
            ];
        }

        $timezone = app(OrganizationContext::class)->timezone();

        return [
            'timing_mode' => 'scheduled',
            'scheduled_start_at' => Carbon::parse($data['scheduled_start_at'], $timezone)->utc(),
            'scheduled_end_at' => Carbon::parse($data['scheduled_end_at'], $timezone)->utc(),
        ];
    }

    public function close(QuizSession $session, QuizEngine $engine): RedirectResponse
    {
        if (! in_array($session->status, ['lobby', 'berjalan'], true)) {
            throw ValidationException::withMessages(['status' => 'Sesi ini sudah ditutup.']);
        }

        $engine->tutupSesi($session);
        SesiStatusUpdated::safeDispatch($session->fresh());

        return back()->with('sukses', 'Sesi ditutup. Semua attempt dikunci dan nilai dihitung.');
    }

    public function skip(QuizSession $session, QuizEngine $engine): RedirectResponse
    {
        if ($session->mode !== 'serempak' || $session->fase !== 'soal_terbuka' || $session->soal_aktif_urutan === null) {
            throw ValidationException::withMessages(['soal' => 'Tidak ada soal Serempak yang sedang terbuka.']);
        }

        $engine->tutupSoal($session, $session->soal_aktif_urutan);

        return back()->with('sukses', 'Soal ditutup lebih awal. Jeda dimulai.');
    }
}
