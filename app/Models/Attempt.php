<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;

class Attempt extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'user_id',
        'organization_id',
        'quiz_session_id',
        'status',
        'posisi_terkunci_urutan',
        'mulai_at',
        'batas_akhir_at',
        'retry_duration_detik',
        'selesai_at',
        'bergabung_at',
        'last_seen_at',
        'jumlah_benar',
        'skor_total',
        'nilai',
        'poin_total',
        'poin_maksimal',
        'jumlah_pelanggaran',
        'total_pengurangan_waktu_detik',
        'last_pelanggaran_action',
        'peringatan_mulai_at',
        'initial_ip',
        'ip_change_count',
        'screen_peek_until',
    ];

    protected function casts(): array
    {
        return [
            'posisi_terkunci_urutan' => 'integer',
            'mulai_at' => 'integer',
            'batas_akhir_at' => 'integer',
            'retry_duration_detik' => 'integer',
            'selesai_at' => 'integer',
            'bergabung_at' => 'datetime',
            'last_seen_at' => 'integer',
            'jumlah_benar' => 'integer',
            'skor_total' => 'integer',
            'nilai' => 'integer',
            'poin_total' => 'integer',
            'poin_maksimal' => 'integer',
            'jumlah_pelanggaran' => 'integer',
            'total_pengurangan_waktu_detik' => 'integer',
            'peringatan_mulai_at' => 'integer',
            'ip_change_count' => 'integer',
            'screen_peek_until' => 'integer',
        ];
    }

    /**
     * Admin bisa menyiapkan attempt lebih awal, tapi peserta baru dianggap ikut
     * setelah menekan Gabung sendiri.
     */
    public function sudahBergabung(): bool
    {
        return $this->bergabung_at !== null;
    }

    /**
     * Attempt yang benar-benar dikerjakan peserta. Data lama bisa saja sudah
     * mulai atau selesai tetapi belum punya bergabung_at.
     */
    public function sudahMengikuti(): bool
    {
        return $this->sudahBergabung()
            || $this->mulai_at !== null
            || in_array($this->status, ['berjalan', 'selesai'], true);
    }

    /**
     * Peserta yang sudah bergabung atau sudah mulai/selesai mengerjakan.
     * Tetap mengecualikan attempt yang hanya disiapkan admin.
     */
    public function scopeMengikuti(Builder $query): Builder
    {
        return $query->where(function (Builder $query) {
            $query->whereNotNull('bergabung_at')
                ->orWhereNotNull('mulai_at')
                ->orWhereIn('status', ['berjalan', 'selesai']);
        });
    }

    public function isOnline(int $jendelaMs = 30000): bool
    {
        return $this->last_seen_at !== null
            && $this->last_seen_at >= now()->getTimestampMs() - $jendelaMs;
    }

    public function recordMediaState(?bool $screenReady, ?bool $webcamReady): void
    {
        if ($screenReady === null && $webcamReady === null) {
            return;
        }

        $existing = $this->mediaState();
        Cache::put('attempt_media_state:'.$this->id, [
            'screen_ready' => $screenReady ?? $existing['screen_ready'],
            'webcam_ready' => $webcamReady ?? $existing['webcam_ready'],
            'updated_at' => now()->getTimestampMs(),
        ], now()->addSeconds(40));
    }

    /**
     * @return array{screen_ready: bool, webcam_ready: bool, updated_at: int|null}
     */
    public function mediaState(): array
    {
        $cached = Cache::get('attempt_media_state:'.$this->id);

        return [
            'screen_ready' => (bool) ($cached['screen_ready'] ?? false),
            'webcam_ready' => (bool) ($cached['webcam_ready'] ?? false),
            'updated_at' => isset($cached['updated_at']) ? (int) $cached['updated_at'] : null,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function quizSession(): BelongsTo
    {
        return $this->belongsTo(QuizSession::class);
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(ParticipantFeedback::class);
    }

    public function hasCompletedRealQuiz(): bool
    {
        return static::query()
            ->where('organization_id', $this->organization_id)
            ->where('user_id', $this->user_id)
            ->where('status', 'selesai')
            ->whereHas('quizSession.quiz', fn (Builder $query) => $query->where('is_percobaan', false))
            ->exists();
    }

    public function needsFeedbackPrompt(): bool
    {
        $this->loadMissing('quizSession.quiz');

        if ($this->status !== 'selesai' || $this->quizSession?->quiz?->is_percobaan) {
            return false;
        }

        if (! $this->hasCompletedRealQuiz()) {
            return false;
        }

        return ! ParticipantFeedback::query()
            ->where('user_id', $this->user_id)
            ->where('organization_id', $this->organization_id)
            ->where('status', ParticipantFeedback::STATUS_SUBMITTED)
            ->exists();
    }

    public function attemptQuestions(): HasMany
    {
        return $this->hasMany(AttemptQuestion::class)->orderBy('urutan');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(AttemptEvent::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(AttemptSnapshot::class)->orderByDesc('id');
    }

    public function catatPerubahanIp(?string $ip): void
    {
        if (! filled($ip)) {
            return;
        }

        if ($this->initial_ip === null) {
            $this->forceFill(['initial_ip' => $ip])->save();

            return;
        }

        if ($this->initial_ip !== $ip) {
            $this->forceFill([
                'initial_ip' => $ip,
                'ip_change_count' => (int) $this->ip_change_count + 1,
            ])->save();
        }
    }

    public function scopeBerjalan(Builder $query): Builder
    {
        return $query->where('status', 'berjalan');
    }

    public function isLewatBatas(?int $now = null): bool
    {
        if ($this->batas_akhir_at === null) {
            return false;
        }

        return ($now ?? now()->getTimestampMs()) > $this->batas_akhir_at;
    }

    public function waktuTersisaMs(?int $now = null): int
    {
        if ($this->batas_akhir_at === null) {
            return 0;
        }

        return max(0, $this->batas_akhir_at - ($now ?? now()->getTimestampMs()));
    }

    public function answeredQuestionIds(): array
    {
        return $this->answers()->pluck('question_id')->all();
    }
}
