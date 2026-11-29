<?php

namespace App\Http\Controllers;

use App\Models\Answer;
use App\Models\Attempt;
use App\Models\Kelas;
use App\Models\ParticipantLoginActivity;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\User;
use App\Support\ExamTools;
use App\Support\OrganizationContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function admin(Request $request): View
    {
        $ringkasan = [
            'peserta' => User::where('role', 'peserta')->inCurrentOrganization()->count(),
            'soal' => Question::whereHas('quiz')->count(),
            'kuis' => Quiz::count(),
            'sesi_aktif' => QuizSession::whereHas('quiz')->whereIn('status', ['lobby', 'berjalan'])->count(),
        ];

        $sesiAktif = QuizSession::with(['quiz', 'kelas'])
            ->whereHas('quiz')
            ->withCount('attempts')
            ->whereIn('status', ['lobby', 'berjalan'])
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get();

        $sesiTerakhir = QuizSession::with(['quiz', 'kelas'])
            ->whereHas('quiz')
            ->withCount('attempts')
            ->where('status', 'selesai')
            ->orderByDesc('ditutup_at')
            ->limit(5)
            ->get();

        $organizationId = app(OrganizationContext::class)->id();
        $dasarNilai = $this->bestScoresQuery($organizationId);
        $semuaNilai = (clone $dasarNilai)->get();

        $opsiKelas = $semuaNilai
            ->whereNotNull('kelas_id')
            ->unique('kelas_id')
            ->sortBy('kelas_nama')
            ->values();

        $opsiKuis = $semuaNilai
            ->unique('kuis_id')
            ->sortBy('kuis_judul')
            ->values();

        $filterKelasId = $request->integer('kelas') ?: null;
        if ($filterKelasId !== null && ! $opsiKelas->contains(fn ($opsi) => (int) $opsi->kelas_id === $filterKelasId)) {
            $filterKelasId = null;
        }

        $filterKuisId = $request->integer('kuis') ?: null;
        if ($filterKuisId !== null && ! $opsiKuis->contains(fn ($opsi) => (int) $opsi->kuis_id === $filterKuisId)) {
            $filterKuisId = null;
        }

        $leaderboardTerbaru = (clone $dasarNilai)
            ->when($filterKelasId !== null, fn ($query) => $this->batasiKelas($query, [$filterKelasId]))
            ->when($filterKuisId !== null, fn ($query) => $query->whereRaw(
                'COALESCE(kuis_awal.id, quizzes.id) = ?',
                [$filterKuisId]
            ))
            ->orderByRaw('MAX(attempts.nilai) DESC')
            ->orderByRaw('MAX(attempts.updated_at) DESC')
            ->limit(5)
            ->get();

        $loginHariIni = Attempt::whereHas('quizSession')
            ->where('created_at', '>=', now()->startOfDay())
            ->count();

        $essayBaseQuery = Answer::query()
            ->whereNull('dinilai_at')
            ->whereHas('question', fn ($query) => $query->where('tipe', 'essay'))
            ->whereHas('attempt', fn ($query) => $query->where('status', 'selesai')->whereHas('quizSession', fn ($sq) => $sq->whereHas('quiz')));

        $essayMenunggu = (clone $essayBaseQuery)->count();
        $essaySessionId = $essayMenunggu > 0
            ? Attempt::query()
                ->where('status', 'selesai')
                ->whereHas('quizSession', fn ($sq) => $sq->whereHas('quiz'))
                ->whereHas('answers', fn ($aq) => $aq->whereNull('dinilai_at')->whereHas('question', fn ($qq) => $qq->where('tipe', 'essay')))
                ->latest('updated_at')
                ->value('quiz_session_id')
            : null;

        $sesiBelumRilisQuery = QuizSession::query()
            ->whereHas('quiz', fn ($query) => $query->where('is_percobaan', false))
            ->where('status', 'selesai')
            ->where('nilai_ditampilkan', false)
            ->whereHas('attempts', fn ($query) => $query->where('status', 'selesai'));

        $nilaiBelumRilis = (clone $sesiBelumRilisQuery)->count();
        $nilaiSessionId = $nilaiBelumRilis > 0
            ? (clone $sesiBelumRilisQuery)->latest('ditutup_at')->value('id')
            : null;

        $pelanggaranQuery = Attempt::query()
            ->where('jumlah_pelanggaran', '>=', 3)
            ->whereHas('quizSession', fn ($sq) => $sq->whereHas('quiz'));

        $pelanggaranTinggi = (clone $pelanggaranQuery)->count();
        $pelanggaranAttemptId = $pelanggaranTinggi > 0
            ? (clone $pelanggaranQuery)->latest('updated_at')->value('id')
            : null;

        $tindakLanjut = [
            'essay_menunggu' => $essayMenunggu,
            'essay_url' => $essaySessionId ? route('admin.reports.session', $essaySessionId) : route('admin.sessions.index'),
            'nilai_belum_rilis' => $nilaiBelumRilis,
            'nilai_url' => $nilaiSessionId ? route('admin.reports.session', $nilaiSessionId) : route('admin.sessions.index'),
            'pelanggaran_tinggi' => $pelanggaranTinggi,
            'pelanggaran_url' => $pelanggaranAttemptId ? route('admin.reports.attempt', $pelanggaranAttemptId) : route('admin.sessions.index'),
            'total' => $essayMenunggu + $nilaiBelumRilis + $pelanggaranTinggi,
        ];

        $timezone = app(OrganizationContext::class)->timezone();
        $awalMinggu = now()->timezone($timezone)->subDays(6)->startOfDay();
        $attemptMingguan = Attempt::query()
            ->whereHas('quizSession', fn ($sq) => $sq->whereHas('quiz'))
            ->where('created_at', '>=', $awalMinggu->copy()->utc())
            ->get(['created_at'])
            ->groupBy(fn (Attempt $attempt) => $attempt->created_at->timezone($timezone)->format('Y-m-d'))
            ->map->count();

        $aktivitas7Hari = collect(range(6, 0))->map(function (int $mundur) use ($timezone, $attemptMingguan) {
            $hari = now()->timezone($timezone)->subDays($mundur);
            $key = $hari->format('Y-m-d');

            return [
                'tanggal' => $key,
                'label' => $hari->translatedFormat('D'),
                'jumlah' => (int) ($attemptMingguan[$key] ?? 0),
                'hari_ini' => $mundur === 0,
            ];
        })->all();

        $presence = $this->getPesertaOnline();
        $pesertaOnline = $presence['peserta'];
        $totalPesertaOnline = $presence['total'];
        $presenceServerNow = now()->getTimestampMs();
        $aktivitasLogin = $this->getAktivitasLogin();

        return view('admin.dashboard', compact(
            'ringkasan',
            'sesiAktif',
            'sesiTerakhir',
            'tindakLanjut',
            'aktivitas7Hari',
            'leaderboardTerbaru',
            'loginHariIni',
            'pesertaOnline',
            'totalPesertaOnline',
            'presenceServerNow',
            'organizationId',
            'aktivitasLogin',
            'opsiKelas',
            'opsiKuis',
            'filterKelasId',
            'filterKuisId'
        ));
    }

    public function pesertaOnline(): JsonResponse
    {
        $presence = $this->getPesertaOnline();

        return response()->json([
            'total' => $presence['total'],
            'peserta' => $presence['peserta'],
            'activities' => $this->getAktivitasLogin(),
            'server_now' => now()->getTimestampMs(),
        ]);
    }

    private function getPesertaOnline(): array
    {
        $organizationId = app(OrganizationContext::class)->id();
        abort_unless($organizationId !== null, 403);

        $query = DB::table('organization_memberships')
            ->join('users', 'organization_memberships.user_id', '=', 'users.id')
            ->where('organization_memberships.organization_id', $organizationId)
            ->where('organization_memberships.role', 'participant')
            ->where('organization_memberships.status', 'active')
            ->where('users.role', 'peserta')
            ->whereNull('users.deleted_at')
            ->where('organization_memberships.last_seen_at', '>=', now()->subMinutes(2));

        return [
            'total' => (clone $query)->count(),
            'peserta' => $query
                ->select('users.id', 'users.nama', 'users.username', 'organization_memberships.last_seen_at')
                ->orderByDesc('organization_memberships.last_seen_at')
                ->limit(20)
                ->get()
                ->map(fn ($user) => [
                    'id' => (int) $user->id,
                    'nama' => $user->nama,
                    'username' => $user->username,
                    'inisial' => strtoupper(mb_substr($user->nama, 0, 1)),
                    'last_activity_at' => Carbon::parse($user->last_seen_at)->toISOString(),
                    'status' => 'online',
                ])
                ->all(),
        ];
    }

    private function getAktivitasLogin(): array
    {
        return ParticipantLoginActivity::query()
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (ParticipantLoginActivity $activity) => [
                'id' => $activity->id,
                'user_id' => $activity->user_id,
                'nama' => $activity->nama,
                'username' => $activity->username,
                'status' => $activity->status,
                'reason' => $activity->reason,
                'waktu' => $activity->created_at->toISOString(),
            ])
            ->all();
    }

    public function adminSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 1) {
            return response()->json([
                'total' => 0,
                'sesi' => [],
                'kuis' => [],
                'peserta' => [],
                'kelas' => [],
            ]);
        }

        $sesi = QuizSession::with(['quiz', 'kelas'])
            ->whereHas('quiz')
            ->where(function ($query) use ($q) {
                $query->where('nama', 'like', "%{$q}%")
                    ->orWhereHas('quiz', fn ($quizQuery) => $quizQuery->where('judul', 'like', "%{$q}%"))
                    ->orWhereHas('kelas', fn ($kelasQuery) => $kelasQuery->where('nama', 'like', "%{$q}%"));
            })
            ->latest('updated_at')
            ->limit(5)
            ->get()
            ->map(fn (QuizSession $s) => [
                'id' => $s->id,
                'nama' => $s->nama,
                'sub' => ($s->quiz?->judul ?? 'Kuis tidak tersedia').($s->kelas ? ' · '.$s->kelas->nama : ''),
                'status' => $s->status,
                'mode' => $s->mode,
                'url' => route('admin.sessions.show', $s),
            ]);

        $kuis = Quiz::with('kelas')
            ->withCount('questions')
            ->where(function ($query) use ($q) {
                $query->where('judul', 'like', "%{$q}%")
                    ->orWhereHas('kelas', fn ($kelasQuery) => $kelasQuery->where('nama', 'like', "%{$q}%"));
            })
            ->latest('updated_at')
            ->limit(5)
            ->get()
            ->map(fn (Quiz $k) => [
                'id' => $k->id,
                'judul' => $k->judul,
                'sub' => ($k->kelas ? $k->kelas->nama.' · ' : '').$k->questions_count.' soal',
                'url' => route('admin.quizzes.questions.index', $k),
            ]);

        $peserta = User::where(function ($query) use ($q) {
            $query->where('nama', 'like', "%{$q}%")
                ->orWhere('username', 'like', "%{$q}%");
        })->inCurrentOrganization()
            ->orderByRaw("CASE WHEN role = 'peserta' THEN 0 ELSE 1 END")
            ->orderBy('nama')
            ->limit(6)
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'nama' => $u->nama,
                'sub' => $u->isPeserta() ? ('Username: '.$u->username) : ('Pengelola ('.$u->username.')'),
                'role' => $u->role,
                'url' => $u->isPeserta()
                    ? route('admin.participants.index', ['q' => $u->username])
                    : route('admin.dashboard'),
            ]);

        $kelas = Kelas::where(function ($query) use ($q) {
            $query->where('nama', 'like', "%{$q}%")
                ->orWhere('pin', 'like', "%{$q}%");
        })
            ->orderBy('nama')
            ->limit(4)
            ->get()
            ->map(fn (Kelas $c) => [
                'id' => $c->id,
                'nama' => $c->nama,
                'sub' => 'PIN: '.$c->pin,
                'url' => route('admin.classes.index'),
            ]);

        $total = $sesi->count() + $kuis->count() + $peserta->count() + $kelas->count();

        return response()->json(compact('total', 'sesi', 'kuis', 'peserta', 'kelas'));
    }

    public function peserta(Request $request): View
    {
        $user = $request->user();

        $kelasSaya = $user->kelas()->withCount(['quizzes', 'sessions'])->orderBy('nama')->get();

        $sesiTersedia = QuizSession::with(['kelas', 'quiz' => fn ($q) => $q->withCount('questions')])
            ->whereHas('quiz')
            ->withCount('attempts')
            ->whereIn('status', ['lobby', 'berjalan'])
            ->untukPeserta($user)
            ->where(function ($query) use ($user) {
                $query->whereDoesntHave('allowedParticipants')
                    ->orWhereHas('allowedParticipants', fn ($q) => $q->where('users.id', $user->id));
            })
            ->orderByRaw("CASE status WHEN 'berjalan' THEN 0 ELSE 1 END")
            ->orderByDesc('dibuka_at')
            ->get();

        $attempts = Attempt::with(['quizSession.quiz', 'quizSession.kelas'])
            ->where('user_id', $user->id)
            ->mengikuti()
            ->orderByDesc('updated_at')
            ->get();

        $sesiList = $this->formatSesi($sesiTersedia, $attempts);

        $organizationId = app(OrganizationContext::class)->id();
        $kelasIds = $kelasSaya->pluck('id')->all();

        $nilaiTerbaik = $this->batasiKelas($this->bestScoresQuery($organizationId, true), $kelasIds)->get();

        $filterKelasId = (int) $request->query('kelas', 0);
        $kelasFilter = $filterKelasId > 0 ? $kelasSaya->firstWhere('id', $filterKelasId) : null;
        $kelasFilter = $kelasFilter?->id;

        $nilaiPeringkat = $kelasFilter === null
            ? $nilaiTerbaik
            : $this->batasiKelas($this->bestScoresQuery($organizationId), [$kelasFilter])->get();

        $totalPerPeserta = $this->totalNilaiPerPeserta($nilaiTerbaik);
        $totalPeringkat = $this->totalNilaiPerPeserta($nilaiPeringkat);

        $leaderboard = User::where('role', 'peserta')
            ->inCurrentOrganization()
            ->whereIn('id', $totalPeringkat->keys())
            ->get()
            ->each(fn (User $peserta) => $peserta->attempts_sum_skor_total = $totalPeringkat->get($peserta->id, 0))
            ->sortByDesc('attempts_sum_skor_total')
            ->take(5)
            ->values();

        $stats = [
            'selesai' => $attempts->where('status', 'selesai')->count(),
            'total_skor' => (int) $totalPerPeserta->get($user->id, 0),
            'kelas_diikuti' => $kelasSaya->count(),
        ];

        $attemptBerjalan = $attempts->first(fn (Attempt $attempt) => $attempt->status === 'berjalan'
            && $attempt->quizSession !== null
            && $attempt->quizSession->status === 'berjalan'
            && $attempt->quizSession->quiz !== null);

        $hasilTerbaru = $attempts
            ->filter(fn (Attempt $attempt) => $attempt->status === 'selesai' && $attempt->quizSession?->quiz !== null)
            ->sortByDesc(fn (Attempt $attempt) => $attempt->selesai_at ?? $attempt->updated_at?->getTimestampMs() ?? 0)
            ->take(5)
            ->values();

        $tourBaru = $user->tour_completed_at === null;

        $attemptFeedback = $attempts
            ->filter(fn (Attempt $attempt) => $attempt->status === 'selesai'
                && $attempt->quizSession?->quiz !== null
                && ! $attempt->quizSession->quiz->is_percobaan)
            ->sortByDesc(fn (Attempt $attempt) => $attempt->selesai_at ?? 0)
            ->first();

        $tampilkanFeedback = ($attemptFeedback?->needsFeedbackPrompt() ?? false)
            && ! session('feedback_ditunda');

        return view('peserta.dashboard', compact(
            'sesiTersedia',
            'attempts',
            'attemptBerjalan',
            'hasilTerbaru',
            'sesiList',
            'kelasSaya',
            'leaderboard',
            'stats',
            'tourBaru',
            'kelasFilter',
            'attemptFeedback',
            'tampilkanFeedback',
        ));
    }

    public function selesaikanTour(Request $request): JsonResponse
    {
        $request->user()->forceFill(['tour_completed_at' => now()])->save();

        return response()->json(['ok' => true]);
    }

    public function pesertaState(Request $request): JsonResponse
    {
        $user = $request->user();

        $sesiTersedia = QuizSession::with(['kelas', 'quiz' => fn ($q) => $q->withCount('questions')])
            ->whereHas('quiz')
            ->withCount('attempts')
            ->whereIn('status', ['lobby', 'berjalan'])
            ->untukPeserta($user)
            ->where(function ($query) use ($user) {
                $query->whereDoesntHave('allowedParticipants')
                    ->orWhereHas('allowedParticipants', fn ($q) => $q->where('users.id', $user->id));
            })
            ->orderByRaw("CASE status WHEN 'berjalan' THEN 0 ELSE 1 END")
            ->orderByDesc('dibuka_at')
            ->get();

        $attempts = Attempt::with(['quizSession.quiz', 'quizSession.kelas'])
            ->where('user_id', $user->id)
            ->mengikuti()
            ->orderByDesc('updated_at')
            ->get();

        return response()->json([
            'sesi_tersedia' => $this->formatSesi($sesiTersedia, $attempts),
            'server_now' => now()->getTimestampMs(),
        ]);
    }

    private function bestScoresQuery(?int $organizationId, bool $hanyaDipublikasikan = false)
    {
        return DB::table('attempts')
            ->join('users', 'users.id', '=', 'attempts.user_id')
            ->join('quiz_sessions', 'quiz_sessions.id', '=', 'attempts.quiz_session_id')
            ->join('quizzes', 'quizzes.id', '=', 'quiz_sessions.quiz_id')
            ->leftJoin('quiz_sessions as sesi_awal', 'sesi_awal.id', '=', 'quiz_sessions.remidi_dari_session_id')
            ->leftJoin('quizzes as kuis_awal', 'kuis_awal.id', '=', 'sesi_awal.quiz_id')
            ->leftJoin('kelas as kelas_sesi', 'kelas_sesi.id', '=', 'quiz_sessions.kelas_id')
            ->leftJoin('kelas as kelas_kuis_awal', 'kelas_kuis_awal.id', '=', 'kuis_awal.kelas_id')
            ->leftJoin('kelas as kelas_kuis', 'kelas_kuis.id', '=', 'quizzes.kelas_id')
            ->where('attempts.status', 'selesai')
            ->whereNotNull('attempts.bergabung_at')
            ->whereNotNull('attempts.nilai')
            ->when($hanyaDipublikasikan, fn ($query) => $query->where('quiz_sessions.nilai_ditampilkan', true))
            ->whereRaw('COALESCE(kuis_awal.is_percobaan, quizzes.is_percobaan) = ?', [false])
            ->when($organizationId !== null, fn ($query) => $query->where('attempts.organization_id', $organizationId))
            ->groupBy(
                'attempts.user_id',
                'users.nama',
                'users.username',
                DB::raw('COALESCE(kuis_awal.id, quizzes.id)'),
                DB::raw('COALESCE(kuis_awal.judul, quizzes.judul)'),
                DB::raw('COALESCE(quiz_sessions.kelas_id, kuis_awal.kelas_id, quizzes.kelas_id)'),
                DB::raw('COALESCE(kelas_sesi.nama, kelas_kuis_awal.nama, kelas_kuis.nama)')
            )
            ->selectRaw('
                attempts.user_id,
                users.nama,
                users.username,
                COALESCE(kuis_awal.id, quizzes.id) as kuis_id,
                COALESCE(kuis_awal.judul, quizzes.judul) as kuis_judul,
                COALESCE(quiz_sessions.kelas_id, kuis_awal.kelas_id, quizzes.kelas_id) as kelas_id,
                COALESCE(kelas_sesi.nama, kelas_kuis_awal.nama, kelas_kuis.nama) as kelas_nama,
                MAX(attempts.nilai) as nilai,
                MAX(attempts.updated_at) as updated_at
            ');
    }

    private function batasiKelas($query, array $kelasIds)
    {
        if ($kelasIds === []) {
            return $query->whereRaw('1 = 0');
        }

        $placeholders = implode(', ', array_fill(0, count($kelasIds), '?'));

        return $query->whereRaw(
            'COALESCE(quiz_sessions.kelas_id, kuis_awal.kelas_id, quizzes.kelas_id) IN ('.$placeholders.')',
            array_values($kelasIds)
        );
    }

    private function totalNilaiPerPeserta($rows)
    {
        return $rows
            ->groupBy('user_id')
            ->map(fn ($userRows) => (int) $userRows
                ->groupBy('kuis_id')
                ->sum(fn ($quizRows) => (int) $quizRows->max('nilai')));
    }

    private function formatSesi($sesiTersedia, $attempts): array
    {
        $timezone = app(OrganizationContext::class)->timezone();

        return $sesiTersedia->map(function (QuizSession $sesi) use ($attempts, $timezone) {
            $attempt = $attempts->firstWhere('quiz_session_id', $sesi->id);
            $penuh = $sesi->max_peserta !== null && $sesi->attempts_count >= $sesi->max_peserta;
            $jumlahSoal = $sesi->quiz?->jumlah_soal ?? $sesi->quiz?->questions_count ?? 0;

            return [
                'id' => $sesi->id,
                'nama' => $sesi->nama,
                'kelas_nama' => $sesi->kelas?->nama,
                'mode' => $sesi->mode,
                'status' => $sesi->status,
                'quiz_judul' => $sesi->quiz?->judul ?? 'Kuis tidak tersedia',
                'jumlah_soal' => $jumlahSoal,
                'attempts_count' => $sesi->attempts_count,
                'max_peserta' => $sesi->max_peserta,
                'penuh' => $penuh,
                'butuh_kode_akses' => $sesi->butuhKodeAkses(),
                'rules' => [
                    'timing_mode' => $sesi->timing_mode ?? 'duration',
                    'duration_minutes' => $sesi->durasi_total_detik !== null
                        ? (int) ceil($sesi->durasi_total_detik / 60)
                        : null,
                    'scheduled_start' => $sesi->scheduled_start_at?->timezone($timezone)->format('d/m/Y H:i'),
                    'scheduled_end' => $sesi->scheduled_end_at?->timezone($timezone)->format('d/m/Y H:i'),
                    'batas_telat_menit' => $sesi->batas_telat_menit,
                    'timezone' => $timezone,
                    'max_violations' => $sesi->max_pelanggaran,
                    'warning_seconds' => $sesi->durasiPeringatan(),
                    'violation_action' => $sesi->pelanggaran_action ?? 'submit',
                    'penalty_seconds' => $sesi->pelanggaran_penalty_seconds,
                    'clipboard_policy' => $sesi->clipboard_policy ?? 'monitor',
                    'navigasi_sekuensial' => (bool) $sesi->navigasi_sekuensial,
                    'timer_per_soal' => (bool) $sesi->timer_per_soal,
                    'screen_proctoring' => $sesi->screen_proctoring ?? 'off',
                    'webcam_proctoring' => (bool) $sesi->webcam_proctoring,
                    'exam_tools' => ExamTools::details($sesi->examTools()),
                ],
                'attempt' => $attempt ? [
                    'id' => $attempt->id,
                    'status' => $attempt->status,
                ] : null,
                'urls' => [
                    'join' => route('peserta.session.join', $sesi),
                    'start' => route('peserta.attempt.start', $sesi),
                    'play' => route('peserta.session.play', $sesi),
                    'show' => $attempt ? route('peserta.attempt.show', $attempt) : null,
                    'result' => $attempt ? ($sesi->mode === 'acak' ? route('peserta.attempt.result', $attempt) : route('peserta.session.result', $sesi)) : null,
                ],
            ];
        })->values()->all();
    }
}
