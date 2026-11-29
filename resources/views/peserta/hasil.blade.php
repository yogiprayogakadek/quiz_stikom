@php
    $mode = $session->mode;
    $persen = $mode === 'serempak'
        ? ($total_soal > 0 ? (int) round($attempt->skor_total / ($total_soal * 1000) * 100) : 0)
        : (int) $attempt->skor_total;
    $persenClamped = max(0, min(100, $persen));

    $essayBelum = $rincian->filter(fn ($baris) => $baris['tipe'] === 'essay'
        && filled($baris['jawaban_saya'])
        && $baris['dinilai_at'] === null)->count();
    $nilaiTertunda = $nilaiDitampilkan && $essayBelum > 0;
    $adaEssay = $rincian->contains(fn ($baris) => $baris['tipe'] === 'essay');
    $jumlahEssay = $rincian->where('tipe', 'essay')->count();
    $jumlahPerluTinjau = $rincian->filter(fn ($baris) => $baris['tipe'] !== 'essay' && ! ($baris['benar'] ?? false))->count();

    $durasiDetik = ($attempt->mulai_at && $attempt->selesai_at && $attempt->selesai_at >= $attempt->mulai_at)
        ? (int) round(($attempt->selesai_at - $attempt->mulai_at) / 1000)
        : null;
    if ($durasiDetik !== null) {
        $jam = intdiv($durasiDetik, 3600);
        $menit = intdiv($durasiDetik % 3600, 60);
        $detik = $durasiDetik % 60;
        $durasiLabel = $jam > 0
            ? $jam.'j '.$menit.'m'
            : ($menit > 0 ? $menit.'m '.$detik.'d' : $detik.' detik');
    } else {
        $durasiLabel = '-';
    }
@endphp

<x-layouts.peserta :judul="'Hasil '.$session->nama" :keterangan="$session->quiz->judul">
    <x-slot:aksi>
        <a href="{{ route('peserta.dashboard') }}" class="btn btn-secondary min-h-11">
            <x-icon name="home" :size="20" />
            <span>Kembali ke dashboard</span>
        </a>
    </x-slot:aksi>

    <div class="grid gap-5 lg:grid-cols-[1.15fr_0.85fr]">
        <section class="card flex flex-col justify-between" aria-labelledby="skor-akhir">
            <div>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="pill pill-brand">{{ $mode === 'serempak' ? 'Mode Serempak' : 'Mode Acak' }}</span>
                    <span class="pill pill-neutral font-mono text-xs">Terkunci</span>
                </div>
                <h2 id="skor-akhir" class="sr-only">Status nilai</h2>

                @if (! $nilaiDitampilkan)
                    <div class="mt-6 rounded-2xl border border-outline bg-surface px-5 py-6 text-center" data-score-hidden>
                        <x-icon name="eye-off" :size="32" class="mx-auto text-ink-muted" />
                        <p class="mt-3 text-xl font-bold text-ink">Nilai belum dipublikasikan</p>
                        <p class="mt-1 text-base text-ink-muted">Pekerjaanmu sudah tersimpan di server. Pengajar akan menampilkan nilai setelah pemeriksaan selesai.</p>
                    </div>
                @elseif ($nilaiTertunda)
                    <div class="mt-6 rounded-2xl border border-sun-deep/30 bg-sun-soft px-5 py-6 text-center" data-score-pending>
                        <x-icon name="clock" :size="32" class="mx-auto text-sun-deep" />
                        <p class="mt-3 text-xl font-bold text-ink">Menunggu penilaian essay</p>
                        <p class="mt-1 text-base text-ink-muted">{{ $essayBelum }} jawaban sedang diperiksa pengajar. Nilai akhir tampil otomatis setelah seluruh soal dinilai.</p>
                    </div>
                @else
                    <div class="mt-6" data-final-score>
                        <div class="flex flex-wrap items-baseline gap-3">
                            <p class="display-number text-[64px] text-ink sm:text-[80px]">{{ $attempt->skor_total }}</p>
                            <div>
                                <p class="text-base font-bold text-ink">{{ $mode === 'serempak' ? 'poin total' : 'nilai dari 100' }}</p>
                                @if ($mode === 'serempak')
                                    <p class="text-sm text-ink-muted">Setara {{ $persen }}% dari batas maksimum {{ $total_soal * 1000 }} poin.</p>
                                @elseif ($attempt->poin_maksimal > 0)
                                    <p class="text-sm text-ink-muted">Perolehan {{ $attempt->poin_total }} dari {{ $attempt->poin_maksimal }} poin bobot.</p>
                                @endif
                            </div>
                        </div>

                        <div class="mt-4 space-y-1.5">
                            <div class="flex items-center justify-between text-xs font-bold text-ink-muted">
                                <span>Proporsi capaian skor</span>
                                <span class="font-mono text-ink">{{ $persenClamped }}%</span>
                            </div>
                            <div class="exam-progress" role="progressbar" aria-label="Proporsi capaian skor" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $persenClamped }}">
                                <span style="width: {{ $persenClamped }}%"></span>
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            <div class="mt-6">
                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @if ($nilaiDitampilkan)
                        <div class="rounded-2xl border border-leaf/40 bg-leaf-soft p-3.5">
                            <dt class="text-xs font-bold text-leaf-deep">{{ $adaEssay ? 'Objektif benar' : 'Jawaban benar' }}</dt>
                            <dd class="mt-1 font-mono text-2xl font-bold text-ink">{{ $attempt->jumlah_benar }}</dd>
                        </div>
                    @endif
                    <div class="rounded-2xl border border-outline bg-surface p-3.5">
                        <dt class="text-xs font-bold text-ink-muted">Total soal</dt>
                        <dd class="mt-1 font-mono text-2xl font-bold text-ink">{{ $total_soal }}</dd>
                    </div>
                    <div class="rounded-2xl border border-outline bg-surface p-3.5 {{ $nilaiDitampilkan ? 'col-span-2 sm:col-span-1' : '' }}">
                        <dt class="text-xs font-bold text-ink-muted">Durasi kerja</dt>
                        <dd class="mt-1 font-mono text-2xl font-bold text-ink">{{ $durasiLabel }}</dd>
                    </div>
                </dl>
                <p class="mt-4 text-sm text-ink-muted">Attempt ini sudah dikunci. Sesi yang sama tidak dapat dikerjakan ulang.</p>
            </div>
        </section>

        <section class="card flex flex-col justify-between" aria-labelledby="catatan-hasil">
            <div>
                <h2 id="catatan-hasil" class="text-xl font-bold text-ink">Ringkasan pengerjaan</h2>

                @if (! $nilaiDitampilkan)
                    <p class="mt-2.5 text-base text-ink-muted">
                        Nilai masih disembunyikan oleh pengajar. Status publikasi diperbarui otomatis selama halaman ini tetap terbuka.
                    </p>
                @elseif (! $tampilkan)
                    <p class="mt-2.5 text-base text-ink-muted">
                        Pengajar menonaktifkan rincian kunci dan pembahasan pada sesi ini. Rekap nilai tetap tersimpan di riwayat akunmu.
                    </p>
                @else
                    <p class="mt-2.5 text-base text-ink-muted">
                        Lembar pembahasan terbuka di bawah. Tinjau perbandingan jawabanmu dengan kunci pengajar pada setiap nomor soal.
                    </p>
                @endif

                @if ($essayBelum > 0)
                    <div class="mt-4 rounded-2xl border border-sun-deep/30 bg-sun-soft px-4 py-3">
                        <p class="font-bold text-ink">{{ $essayBelum }} jawaban essay menunggu penilaian.</p>
                        <p class="mt-1 text-sm text-ink-muted">Halaman ini akan diperbarui otomatis setelah penilaian selesai.</p>
                    </div>
                @endif
            </div>

            <dl class="mt-5 space-y-2.5 border-t border-outline pt-4 text-sm">
                <div class="flex items-center justify-between gap-3 border-b border-outline pb-2">
                    <dt class="text-ink-muted">Waktu mulai</dt>
                    <dd class="font-mono font-bold text-ink">{{ $attempt->mulai_at ? \Illuminate\Support\Carbon::createFromTimestampMs($attempt->mulai_at, $orgTimezone)->format('H:i') : '-' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 border-b border-outline pb-2">
                    <dt class="text-ink-muted">Waktu selesai</dt>
                    <dd class="font-mono font-bold text-ink">{{ $attempt->selesai_at ? \Illuminate\Support\Carbon::createFromTimestampMs($attempt->selesai_at, $orgTimezone)->format('H:i') : '-' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-ink-muted">Status simpan</dt>
                    <dd class="font-mono font-bold text-leaf-deep">Tersimpan di server</dd>
                </div>
            </dl>
        </section>
    </div>

    @if ($tampilkanFeedback ?? false)
        @include('peserta._feedback', ['attempt' => $attempt, 'inline' => true])
    @endif

    @if ($nilaiDitampilkan && $nilaiAkhir && ! $nilaiTertunda)
        <section class="mt-6 card border-leaf" aria-labelledby="nilai-akhir-heading">
            <p class="pill pill-leaf">Nilai akhir</p>
            <h2 id="nilai-akhir-heading" class="mt-3 text-2xl">Nilai akhir setelah remidi</h2>
            <p class="display-number mt-4 text-5xl text-ink">{{ $nilaiAkhir->nilai_akhir }}</p>
            <p class="mt-2 text-base text-ink-muted">
                Diambil dari nilai {{ $nilaiAkhir->sumber === 'remidi' ? 'remidi' : 'awal' }}.
                Nilai awal {{ $nilaiAkhir->nilai_awal }}@if ($nilaiAkhir->nilai_remidi !== null), nilai remidi {{ $nilaiAkhir->nilai_remidi }}@endif.
            </p>
        </section>
    @elseif ($nilaiDitampilkan && ! $nilaiTertunda && $session->isRemidi() && $attempt->status === 'selesai')
        <section class="mt-6 card" aria-labelledby="nilai-akhir-heading">
            <h2 id="nilai-akhir-heading" class="text-2xl">Nilai remidi tersimpan</h2>
            <p class="mt-2 text-base text-ink-muted">Nilai akhir menunggu admin memilih nilai terbaik antara nilai awal dan nilai remidi.</p>
        </section>
    @endif

    @if ($catatanTampil)
        <section class="mt-6 card" aria-labelledby="catatan-pengajar">
            <h2 id="catatan-pengajar" class="text-2xl">Catatan pengajar</h2>
            <p class="mt-1 text-base text-ink-muted">Ditulis per soal setelah seluruh jawaban essay dinilai.</p>
            <ul class="mt-4 space-y-3">
                @foreach ($catatanPengajar as $baris)
                    <li class="rounded-xl border border-outline bg-page p-4">
                        <p class="text-sm font-bold text-ink">Soal {{ $baris['urutan'] }} · Nilai {{ $baris['skor'] }} / {{ $baris['bobot'] }}</p>
                        <p class="mt-1 whitespace-pre-line text-base text-ink">{{ $baris['catatan'] }}</p>
                    </li>
                @endforeach
            </ul>
            <p class="mt-4 text-sm text-ink-muted">Catatan ini bukan kunci jawaban. Kunci dan pembahasan tetap mengikuti pengaturan sesi.</p>
        </section>
    @endif

    @if ($tampilkan)
        <section
            class="mt-6 space-y-4"
            aria-labelledby="rincian-hasil"
            data-lembar-pembahasan
            x-data="{ filterHasil: 'semua' }"
        >
            <div class="card flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="rincian-hasil" class="text-2xl font-bold text-ink">Lembar pembahasan jawaban</h2>
                    <p class="mt-1 text-sm text-ink-muted">Naskah soal lengkap beserta perbandingan jawaban Anda dan kunci pengajar.</p>
                </div>

                @if ($nilaiDitampilkan)
                    <div class="flex flex-wrap items-center gap-2" role="toolbar" aria-label="Filter lembar pembahasan">
                        <button
                            type="button"
                            class="btn min-h-11 px-3.5 text-sm"
                            :class="filterHasil === 'semua' ? 'btn-primary' : 'btn-secondary'"
                            :aria-pressed="filterHasil === 'semua' ? 'true' : 'false'"
                            @click="filterHasil = 'semua'"
                        >
                            <span>Semua soal ({{ $rincian->count() }})</span>
                        </button>
                        <button
                            type="button"
                            class="btn min-h-11 px-3.5 text-sm"
                            :class="filterHasil === 'tinjau' ? 'btn-primary' : 'btn-secondary'"
                            :aria-pressed="filterHasil === 'tinjau' ? 'true' : 'false'"
                            @click="filterHasil = 'tinjau'"
                        >
                            <span>Perlu ditinjau ({{ $jumlahPerluTinjau }})</span>
                        </button>
                        @if ($adaEssay)
                            <button
                                type="button"
                                class="btn min-h-11 px-3.5 text-sm"
                                :class="filterHasil === 'essay' ? 'btn-primary' : 'btn-secondary'"
                                :aria-pressed="filterHasil === 'essay' ? 'true' : 'false'"
                                @click="filterHasil = 'essay'"
                            >
                                <span>Essay ({{ $jumlahEssay }})</span>
                            </button>
                        @endif
                    </div>
                @endif
            </div>

            @if ($nilaiDitampilkan && $jumlahPerluTinjau === 0)
                <div x-show="filterHasil === 'tinjau'" x-cloak class="card text-center">
                    <p class="font-bold text-ink">Tidak ada soal objektif yang salah atau kosong.</p>
                    <p class="mt-1 text-sm text-ink-muted">Pilih filter Semua soal untuk membaca ulang seluruh naskah dan pembahasan.</p>
                </div>
            @endif

            <div class="space-y-4">
                @foreach ($rincian as $baris)
                    @php
                        $isEssayItem = $baris['tipe'] === 'essay';
                        $perluTinjau = ! $isEssayItem && ! ($baris['benar'] ?? false);
                        $labelTipe = $baris['label_tipe'] ?? ($isEssayItem ? 'Essay' : 'Pilihan ganda');
                    @endphp
                    <article
                        class="card space-y-4"
                        @if ($nilaiDitampilkan)
                            x-show="filterHasil === 'semua' || (filterHasil === 'tinjau' && {{ $perluTinjau ? 'true' : 'false' }}) || (filterHasil === 'essay' && {{ $isEssayItem ? 'true' : 'false' }})"
                        @endif
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-outline pb-3.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex min-h-9 items-center rounded-xl border border-outline bg-surface px-3 font-mono text-sm font-bold text-ink">
                                    Soal #{{ $baris['urutan'] }}
                                </span>
                                <span class="pill pill-brand text-xs">{{ $labelTipe }}</span>
                                <span class="text-xs font-bold text-ink-muted">Bobot {{ $baris['bobot'] }}</span>
                            </div>

                            @if ($nilaiDitampilkan)
                                <div class="flex flex-wrap items-center gap-2.5">
                                    @if ($isEssayItem)
                                        @if ($baris['dinilai_at'])
                                            <span class="pill pill-leaf">
                                                <x-icon name="check" :size="14" />
                                                <span>Dinilai</span>
                                            </span>
                                        @elseif (filled($baris['jawaban_saya']))
                                            <span class="pill pill-sun">Menunggu penilaian</span>
                                        @else
                                            <span class="pill pill-neutral">Tidak dijawab</span>
                                        @endif
                                    @elseif ($baris['benar'])
                                        <span class="pill pill-leaf">
                                            <x-icon name="check" :size="14" />
                                            <span>Benar</span>
                                        </span>
                                    @elseif ($baris['parsial'] ?? false)
                                        <span class="pill pill-sun">Sebagian</span>
                                    @else
                                        <span class="pill pill-coral">
                                            <x-icon name="x" :size="14" />
                                            <span>Salah</span>
                                        </span>
                                    @endif

                                    <span class="rounded-xl border border-outline bg-page px-3 py-1 font-mono text-sm font-bold text-ink">
                                        @if ($isEssayItem && ! $baris['dinilai_at'] && filled($baris['jawaban_saya']))
                                            <span class="font-sans text-xs font-semibold text-ink-muted" data-essay-score-pending>Menunggu penilaian</span>
                                        @elseif ($isEssayItem && ! filled($baris['jawaban_saya']))
                                            <span class="font-sans text-xs font-semibold text-ink-muted">Tidak dijawab</span>
                                        @elseif ($mode === 'acak')
                                            {{ $baris['skor'] }} / {{ $baris['bobot'] }} poin
                                        @else
                                            {{ $baris['skor'] }} poin
                                        @endif
                                    </span>
                                </div>
                            @endif
                        </div>

                        <div class="space-y-3">
                            <p class="max-w-[75ch] whitespace-pre-line text-lg font-bold leading-relaxed text-ink">{{ $baris['teks'] }}</p>
                            @if (! empty($baris['content_html']))
                                <div class="space-y-3">{!! $baris['content_html'] !!}</div>
                            @endif
                        </div>

                        @if ($isEssayItem && ! empty($baris['sub_soal']))
                            <div class="space-y-3 rounded-2xl border border-outline bg-surface p-4">
                                <p class="text-xs font-bold uppercase tracking-wider text-ink-muted">Jawaban per bagian</p>
                                <div class="space-y-4">
                                    @foreach ($baris['sub_soal'] as $bagian)
                                        <div class="{{ ! $loop->first ? 'border-t border-outline pt-3.5' : '' }}">
                                            <p class="text-sm font-bold text-ink">{{ $baris['urutan'] }}{{ $bagian['code'] }}</p>
                                            <p class="mt-0.5 whitespace-pre-line text-sm text-ink-muted">{{ $bagian['teks'] }}</p>
                                            {!! $bagian['content_html'] ?? '' !!}
                                            @if ($bagian['is_leaf'])
                                                <div class="mt-2 rounded-xl border border-outline bg-page p-3">
                                                    @if (isset($baris['jawaban_data'][$bagian['key']]) || filled($baris['jawaban_parts'][$bagian['key']] ?? null))
                                                        {!! \App\Support\QuestionContent::renderAnswer($bagian['answer_format'], $bagian['answer_config'], $baris['jawaban_data'][$bagian['key']] ?? null, $baris['jawaban_parts'][$bagian['key']] ?? null) !!}
                                                    @else
                                                        <p class="text-sm text-ink-muted">Tidak dijawab</p>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            @if (filled($baris['jawaban_benar']))
                                <div class="rounded-2xl border border-leaf/40 bg-leaf-soft/70 p-4">
                                    <p class="text-xs font-bold text-leaf-deep">Acuan / kunci jawaban</p>
                                    <p class="mt-1.5 whitespace-pre-line text-base text-ink">{{ $baris['jawaban_benar'] }}</p>
                                </div>
                            @endif
                        @else
                            <div class="grid gap-3 md:grid-cols-2">
                                <div class="rounded-2xl border border-outline bg-surface p-4">
                                    <p class="text-xs font-bold text-ink-muted">Jawaban Anda</p>
                                    <div class="mt-1.5 text-base text-ink">
                                        @if ($isEssayItem)
                                            @if (filled($baris['jawaban_saya']))
                                                {!! \App\Support\QuestionContent::renderAnswer($baris['answer_format'], $baris['answer_config'], $baris['jawaban_data']['__main'] ?? null, $baris['jawaban_saya']) !!}
                                            @else
                                                <p class="text-ink-muted">Tidak dijawab</p>
                                            @endif
                                        @elseif (filled($baris['jawaban_saya']))
                                            <p class="font-semibold text-ink">{{ $baris['jawaban_saya'] }}</p>
                                        @else
                                            <p class="text-ink-muted">Tidak dijawab</p>
                                        @endif
                                    </div>
                                </div>

                                <div class="rounded-2xl border border-leaf/40 bg-leaf-soft/70 p-4">
                                    <p class="text-xs font-bold text-leaf-deep">{{ $isEssayItem ? 'Acuan / kunci essay' : 'Kunci jawaban benar' }}</p>
                                    <p class="mt-1.5 whitespace-pre-line text-base font-semibold text-ink">{{ filled($baris['jawaban_benar']) ? $baris['jawaban_benar'] : '-' }}</p>
                                </div>
                            </div>
                        @endif

                        @if (filled($baris['pembahasan']))
                            <div class="rounded-2xl border border-brand/30 bg-brand-soft/40 p-4">
                                <p class="text-xs font-bold text-brand-deep">Pembahasan</p>
                                <p class="mt-1 whitespace-pre-line text-base text-ink">{{ $baris['pembahasan'] }}</p>
                            </div>
                        @endif

                        @if ($catatanTampil && filled($baris['catatan_pengajar'] ?? null))
                            <div class="rounded-2xl border border-outline bg-page p-4">
                                <p class="text-xs font-bold text-ink-muted">Catatan pengajar pada soal ini</p>
                                <p class="mt-1 whitespace-pre-line text-base text-ink">{{ $baris['catatan_pengajar'] }}</p>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (typeof window.buatEcho !== 'function') return;
            const echo = window.buatEcho();
            if (!echo) return;

            echo.channel('quiz-sessions')
                .listen('.SesiStatusUpdated', (data) => {
                    if (data.session_id === {{ $session->id }} && ['pembahasan_updated', 'nilai_visibility_updated'].includes(data.action)) {
                        window.location.reload();
                    }
                });

            @if ($adaEssay)
                const userChannel = 'session-user.' + {{ $session->id }} + '.' + {{ auth()->id() }};
                echo.channel(userChannel)
                    .listen('.EssayDinilai', () => {
                        window.location.reload();
                    });
            @endif
        });
    </script>
</x-layouts.peserta>
