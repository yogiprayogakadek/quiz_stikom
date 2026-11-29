<x-layouts.admin :judul="$session->nama" :keterangan="$session->quiz->judul.' · '.($session->mode === 'serempak' ? 'Mode Serempak' : 'Mode Acak')">
    <x-slot:aksi>
        @if ($session->status === 'draft')
            <form method="POST" action="{{ route('admin.sessions.lobby', $session) }}">
                @csrf
                <button type="submit" class="btn btn-primary">
                    <x-icon name="users" :size="20" />
                    Buka lobby
                </button>
            </form>
            @if (! $session->quiz->is_percobaan)
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('trial-dialog').showModal()">
                    Buat simulasi
                </button>
            @endif
        @endif

        @if ($session->status === 'lobby')
            <button
                type="button"
                class="btn btn-primary"
                onclick="const f = document.getElementById('form-peserta-sesi'); if (f) { f.action = '{{ route('admin.sessions.start', $session) }}'; f.requestSubmit(); } else { document.getElementById('form-start-fallback').submit(); }"
            >
                <x-icon name="play" :size="20" />
                Mulai sesi
            </button>
            <form id="form-start-fallback" method="POST" action="{{ route('admin.sessions.start', $session) }}" class="hidden">
                @csrf
            </form>
        @endif

        @if ($session->status === 'berjalan' && $session->mode === 'serempak' && $session->fase === 'soal_terbuka')
            <form method="POST" action="{{ route('admin.sessions.skip', $session) }}" onsubmit="return confirm('Tutup soal ini sekarang dan lanjut ke jeda?')">
                @csrf
                <button type="submit" class="btn btn-secondary">Tutup soal sekarang</button>
            </form>
        @endif

        @if (in_array($session->status, ['lobby', 'berjalan'], true))
            <form method="POST" action="{{ route('admin.sessions.close', $session) }}" onsubmit="return confirm('Tutup sesi ini? Semua attempt dikunci dan nilai dihitung dari jawaban tersimpan.')">
                @csrf
                <button type="submit" class="btn btn-soft-danger">Tutup sesi</button>
            </form>
        @endif

        <a href="{{ route('admin.sessions.preview', $session) }}" class="btn btn-secondary">
            <x-icon name="eye" :size="20" />
            Pratinjau
        </a>

        <a href="{{ route('admin.sessions.edit', $session) }}" class="btn btn-secondary">Pengaturan</a>

        @if ($session->status === 'selesai')
            <a href="{{ route('admin.reports.session', $session) }}" class="btn btn-primary">Buka laporan</a>
            @if ($session->jenis === 'utama' && ! $session->quiz->is_percobaan)
                @php $remidi = $session->remidi->first(); @endphp
                @if ($remidi)
                    <a href="{{ route('admin.sessions.remidi.laporan', $remidi) }}" class="btn btn-secondary">Laporan remidi</a>
                @else
                    <a href="{{ route('admin.sessions.remidi.create', $session) }}" class="btn btn-secondary">Buat remidi</a>
                @endif
            @endif
        @endif
        @if ($session->jenis === 'remidi')
            <a href="{{ route('admin.sessions.remidi.laporan', $session) }}" class="btn btn-secondary">Laporan remidi</a>
        @endif

        @if ($session->quiz->is_percobaan && in_array($session->status, ['draft', 'selesai'], true))
            <form
                method="POST"
                action="{{ route('admin.sessions.destroy', $session) }}"
                onsubmit="return confirm('Hapus simulasi ini? Attempt, jawaban, dan hasil simulasi akan dihapus permanen. Ujian asli tetap aman.')"
                data-progress-message="Menghapus simulasi..."
            >
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-soft-danger">Hapus simulasi</button>
            </form>
        @endif
    </x-slot:aksi>

    <section class="mb-6 rounded-2xl border border-outline bg-page p-4" aria-labelledby="alat-bantu-sesi">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 id="alat-bantu-sesi" class="text-base font-bold text-ink">Alat bantu &amp; proteksi sesi</h2>
                <div class="mt-2 flex flex-wrap gap-2">
                    @forelse (\App\Support\ExamTools::details($session->examTools()) as $alat)
                        <span class="pill pill-brand">{{ $alat['label'] }}</span>
                    @empty
                        <span class="text-sm text-ink-muted">Tanpa kalkulator.</span>
                    @endforelse
                    @if ($session->batas_telat_menit)
                        <span class="pill pill-neutral">Batas telat {{ $session->batas_telat_menit }} menit</span>
                    @endif
                    @if ($session->navigasi_sekuensial)
                        <span class="pill pill-leaf">1 Soal Aktif Sekuensial</span>
                    @endif
                    @if ($session->timer_per_soal)
                        <span class="pill pill-leaf">Timer per Soal</span>
                    @endif
                    @if ($session->pisah_konteks_soal)
                        <span class="pill pill-neutral">Pisah Tab Stimulus</span>
                    @endif
                    @if ($labelMedia = $session->labelMediaProctoring())
                        <span class="pill pill-sun">{{ $labelMedia }}</span>
                    @endif
                </div>
            </div>

            @if ($session->butuhKodeAkses())
                <div class="rounded-xl border border-brand bg-brand-soft px-4 py-2.5">
                    <p class="text-xs font-bold text-brand-deep">PIN Masuk Sesi</p>
                    <p class="mt-0.5 font-mono text-2xl font-extrabold tracking-wider text-ink">{{ $session->kode_akses }}</p>
                </div>
            @endif
        </div>
        @if ($session->status === 'draft')
            <p class="mt-2 text-sm text-ink-muted">Pilihan masih dapat diubah melalui Pengaturan sebelum lobby dibuka.</p>
        @endif
    </section>

    @if ($session->status === 'draft' && ! $session->quiz->is_percobaan)
        <div
            x-data="{
                peserta: @js($trialParticipants->map(fn ($participant) => [
                    'id' => $participant->id,
                    'nama' => $participant->nama,
                    'username' => $participant->username,
                ])->values()),
                terpilih: @js(array_map('intval', old('trial_participant_ids', []))),
                cari: '',
                get hasil() {
                    const kata = this.cari.trim().toLowerCase();
                    return kata === ''
                        ? this.peserta
                        : this.peserta.filter(item => item.nama.toLowerCase().includes(kata) || item.username.toLowerCase().includes(kata));
                }
            }"
            x-init="if (@js($errors->has('trial_participant_ids') || $errors->has('trial_participant_ids.*') || $errors->has('trial'))) $nextTick(() => $refs.dialog.showModal())"
        >
            <dialog
                id="trial-dialog"
                x-ref="dialog"
                class="m-auto w-[calc(100%_-_2rem)] max-w-2xl rounded-3xl border border-outline bg-surface p-0 text-ink shadow-2xl backdrop:bg-slate-950/50"
                aria-labelledby="trial-dialog-title"
            >
                <form method="POST" action="{{ route('admin.sessions.trial', $session) }}" class="p-5 sm:p-6" data-progress-message="Membuat simulasi ujian...">
                    @csrf
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <span class="pill pill-brand">Simulasi terpisah</span>
                            <h2 id="trial-dialog-title" class="mt-3 text-2xl">Pilih peserta penguji</h2>
                            <p class="mt-2 text-sm text-ink-muted">
                                Sistem menyalin kuis dan pengaturan sesi ini. Hanya peserta terpilih yang dapat mengakses simulasi.
                            </p>
                        </div>
                        <button type="button" class="btn btn-ghost min-h-11 min-w-11 !p-2" aria-label="Tutup dialog" x-on:click="$refs.dialog.close()">
                            <x-icon name="x" :size="20" />
                        </button>
                    </div>

                    <div class="mt-5 rounded-2xl border border-sun-deep/30 bg-sun-soft p-4 text-sm text-ink">
                        Pilih orang yang tepercaya. Peserta penguji akan melihat isi soal sebelum ujian nyata berlangsung.
                    </div>

                    @error('trial')
                        <p class="field-error mt-4" role="alert">{{ $message }}</p>
                    @enderror
                    @error('trial_participant_ids')
                        <p class="field-error mt-4" role="alert">{{ $message }}</p>
                    @enderror
                    @error('trial_participant_ids.*')
                        <p class="field-error mt-4" role="alert">{{ $message }}</p>
                    @enderror

                    <div class="mt-5">
                        <label for="trial-participant-search" class="label">Cari peserta</label>
                        <input
                            id="trial-participant-search"
                            type="search"
                            class="input"
                            placeholder="Nama atau username"
                            autocomplete="off"
                            autofocus
                            x-model="cari"
                        >
                    </div>

                    <fieldset class="mt-4">
                        <legend class="text-sm font-bold text-ink">
                            <span x-text="terpilih.length"></span> peserta dipilih
                        </legend>
                        <div class="mt-2 grid max-h-72 gap-2 overflow-y-auto rounded-2xl border border-outline bg-page p-2 sm:grid-cols-2">
                            <template x-for="item in hasil" :key="item.id">
                                <label class="flex min-h-14 cursor-pointer items-center gap-3 rounded-xl border p-3 transition" :class="terpilih.includes(item.id) ? 'border-brand bg-brand-soft' : 'border-outline bg-surface hover:border-outline-strong'">
                                    <input type="checkbox" name="trial_participant_ids[]" x-model="terpilih" :value="item.id" class="h-5 w-5 shrink-0 rounded border-outline text-brand focus:ring-brand">
                                    <span class="min-w-0">
                                        <span class="block truncate text-sm font-bold" x-text="item.nama"></span>
                                        <span class="block truncate text-xs text-ink-muted" x-text="item.username"></span>
                                    </span>
                                </label>
                            </template>
                            <p x-show="hasil.length === 0" class="py-6 text-center text-sm text-ink-muted sm:col-span-2">Tidak ada peserta yang cocok.</p>
                        </div>
                    </fieldset>

                    <div class="mt-5 flex flex-col-reverse gap-3 border-t border-outline pt-5 sm:flex-row sm:justify-end">
                        <button type="button" class="btn btn-secondary" x-on:click="$refs.dialog.close()">Batal</button>
                        <button type="submit" class="btn btn-primary" x-bind:disabled="terpilih.length === 0">Buat simulasi</button>
                    </div>
                </form>
            </dialog>
        </div>
    @endif

    @if ($session->quiz->is_percobaan)
        <div class="mb-5 flex flex-col gap-3 rounded-2xl border border-brand/30 bg-brand-soft px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <span class="pill pill-brand">Simulasi</span>
                <p class="mt-2 text-sm font-semibold text-ink-muted">Hasil sesi ini tidak masuk leaderboard atau total skor peserta.</p>
            </div>
            @if ($session->quiz->sourceQuiz)
                <a href="{{ route('admin.quizzes.edit', $session->quiz->sourceQuiz) }}" class="btn btn-secondary">Buka kuis asli</a>
            @endif
        </div>
    @endif

    <section class="card" aria-labelledby="alur-sesi">
        <h2 id="alur-sesi" class="text-2xl">Alur sesi</h2>
        <ol class="mt-4 grid gap-3 sm:grid-cols-4">
            @php
                $tahap = [
                    'draft' => 'Draft',
                    'lobby' => 'Lobby',
                    'berjalan' => 'Berjalan',
                    'selesai' => 'Selesai',
                ];
                $urutan = array_keys($tahap);
                $posisi = array_search($session->status, $urutan, true);
            @endphp
            @foreach ($tahap as $kunci => $label)
                @php
                    $indeks = array_search($kunci, $urutan, true);
                    $selesai = $indeks < $posisi;
                    $aktif = $kunci === $session->status;
                @endphp
                <li class="rounded-2xl border p-3 {{ $aktif ? 'border-brand bg-brand-soft' : ($selesai ? 'border-leaf bg-leaf-soft' : 'border-outline bg-page') }}">
                    <p class="flex items-center gap-2 text-base font-bold {{ $aktif ? 'text-brand-deep' : ($selesai ? 'text-leaf-deep' : 'text-ink-muted') }}">
                        @if ($selesai)
                            <x-icon name="check" :size="18" />
                        @elseif ($aktif)
                            <span class="inline-block h-2.5 w-2.5 rounded-full bg-brand"></span>
                        @else
                            <span class="inline-block h-2.5 w-2.5 rounded-full border-2 border-outline-strong"></span>
                        @endif
                        {{ $label }}
                    </p>
                </li>
            @endforeach
        </ol>

        @if ($session->status === 'draft')
            <p class="mt-4 text-base text-ink-muted">Buka lobby agar peserta bisa bergabung. Setelah lobby dibuka, kuis dan mode terkunci.</p>
        @elseif ($session->status === 'lobby')
            <p class="mt-4 text-base text-ink-muted">Peserta yang bergabung: {{ $totalPeserta }}. Mulai sesi saat kelas siap.</p>
        @endif
    </section>

    <div class="mt-6 grid gap-5 lg:grid-cols-[1.3fr_1fr]">
        <section
            class="card"
            aria-labelledby="layar-proyektor"
            x-data="{
                url: '{{ $session->displayUrl() }}',
                salin(tombol) { window.salinTeks(this.url, tombol); }
            }"
        >
            <h2 id="layar-proyektor" class="text-2xl">Layar proyektor</h2>
            <p class="mt-2 text-base text-ink-muted">Buka di PC proyektor tanpa login. Halaman ini hanya menampilkan progres dan hasil.</p>

            <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                <label for="url-display" class="sr-only">URL layar proyektor</label>
                <input id="url-display" type="text" readonly x-bind:value="url" class="input flex-1 font-mono text-sm">
                <button type="button" class="btn btn-secondary" x-on:click="salin($refs.tombol)" x-ref="tombol">Salin URL</button>
                <a href="{{ $session->displayUrl() }}" target="_blank" rel="noopener" class="btn btn-primary">Buka display</a>
            </div>

            <p class="mt-3 text-sm text-ink-subtle">
                Token layar: <span class="font-mono">{{ \Illuminate\Support\Str::limit($session->display_token, 18) }}</span>
            </p>
        </section>

        <section class="card" id="monitor-status" aria-labelledby="status-langsung">
            @include('admin.sessions._status')
        </section>
    </div>

    <div class="mt-6" id="monitor-pembahasan">
        @include('admin.sessions._pembahasan')
    </div>

    @if (in_array($session->status, ['draft', 'lobby'], true))
        <section
            class="mt-6 card"
            aria-labelledby="pilih-peserta"
            x-data="{
                semua: {{ json_encode($allParticipants->map(fn($p) => [
                    'id' => $p->id,
                    'nama' => $p->nama,
                    'username' => $p->username,
                    'di_lobby' => $attempts->whereNotNull('bergabung_at')->contains('user_id', $p->id)
                ])) }},
                terpilih: {{ json_encode($allowedParticipantIds) }},
                cari: '',
                get filtered() {
                    if (!this.cari.trim()) return this.semua;
                    const q = this.cari.toLowerCase();
                    return this.semua.filter(p => p.nama.toLowerCase().includes(q) || p.username.toLowerCase().includes(q));
                },
                toggleSemua() {
                    if (this.terpilih.length === this.semua.length) {
                        this.terpilih = [];
                    } else {
                        this.terpilih = this.semua.map(p => p.id);
                    }
                },
                isSemuaTerpilih() {
                    return this.semua.length > 0 && this.terpilih.length === this.semua.length;
                }
            }"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="pilih-peserta" class="text-2xl font-bold text-ink">Pilih Peserta yang Hadir &amp; Ikut Kuis</h2>
                    <p class="mt-1 text-base text-ink-muted">
                        Pilih peserta yang hadir di kelas. Hanya peserta yang dicentang yang dapat mengakses dan mengerjakan kuis ini.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="pill pill-brand text-sm font-semibold">
                        <span x-text="terpilih.length"></span> dari <span x-text="semua.length"></span> peserta dipilih
                    </span>
                </div>
            </div>

            <form id="form-peserta-sesi" method="POST" action="{{ route('admin.sessions.start', $session) }}" class="mt-5 space-y-4">
                @csrf

                <!-- Toolbar: Tombol Pilih Semua & Pencarian -->
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 bg-surface p-3 rounded-2xl border border-outline">
                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            class="btn btn-secondary text-sm font-bold py-2 px-3 flex items-center gap-2"
                            @click="toggleSemua()"
                        >
                            <span class="flex h-4 w-4 items-center justify-center rounded border border-ink-muted" :class="isSemuaTerpilih() ? 'bg-brand text-white border-brand' : ''">
                                <svg x-show="isSemuaTerpilih()" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" />
                                </svg>
                            </span>
                            <span x-text="isSemuaTerpilih() ? 'Batalkan Pilih Semua' : 'Pilih Semua Peserta'"></span>
                        </button>
                        <span class="text-xs text-ink-muted hidden sm:inline" x-text="'(' + terpilih.length + ' dipilih)'"></span>
                    </div>

                    <div class="relative w-full sm:w-72">
                        <input
                            type="text"
                            x-model="cari"
                            placeholder="Cari nama atau username..."
                            class="input text-sm py-2 pl-9 w-full"
                        >
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-ink-muted">
                            <x-icon name="search" :size="16" />
                        </div>
                    </div>
                </div>

                <!-- List Peserta Grid -->
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 max-h-96 overflow-y-auto p-1 border border-outline rounded-2xl bg-page">
                    <template x-for="p in filtered" :key="p.id">
                        <label
                            class="flex items-center gap-3 p-3 rounded-xl border transition cursor-pointer select-none"
                            :class="terpilih.includes(p.id) ? 'border-brand bg-brand-soft/40' : 'border-outline hover:bg-surface'"
                        >
                            <input
                                type="checkbox"
                                name="peserta_ids[]"
                                :value="p.id"
                                x-model="terpilih"
                                class="h-5 w-5 rounded border-outline text-brand focus:ring-brand flex-shrink-0 cursor-pointer"
                            >
                            <div class="min-w-0 flex-1">
                                <p class="font-bold text-sm text-ink truncate" x-text="p.nama"></p>
                                <p class="text-xs text-ink-muted truncate" x-text="p.username"></p>
                            </div>
                            <template x-if="p.di_lobby">
                                <span class="pill pill-leaf text-xs font-bold whitespace-nowrap">Di Lobby</span>
                            </template>
                        </label>
                    </template>
                </div>

                <template x-if="filtered.length === 0">
                    <p class="text-center py-6 text-ink-muted text-sm">Tidak ada peserta yang cocok dengan pencarian.</p>
                </template>

                <!-- Bottom Actions -->
                <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-outline">
                    <p class="text-xs text-ink-muted">
                        Peserta yang tidak dicentang tidak akan dapat mengakses sesi kuis ini.
                    </p>

                    <div class="flex items-center gap-3">
                        <button
                            type="submit"
                            formaction="{{ route('admin.sessions.participants.update', $session) }}"
                            class="btn btn-secondary font-bold"
                        >
                            Simpan Daftar Hadir
                        </button>

                        @if ($session->status === 'lobby')
                            <button
                                type="submit"
                                class="btn btn-primary font-bold flex items-center gap-2"
                                :disabled="terpilih.length === 0"
                                onclick="return confirm('Mulai sesi sekarang? {{ $session->mode === 'serempak' ? 'Soal pertama langsung dibuka untuk peserta terpilih.' : 'Peserta terpilih bisa mulai mengerjakan.' }}')"
                            >
                                <x-icon name="play" :size="18" />
                                <span>Mulai Sesi (<span x-text="terpilih.length"></span> Peserta)</span>
                            </button>
                        @endif
                    </div>
                </div>
            </form>
        </section>
    @endif

    <section class="mt-6 card" id="monitor-peserta" aria-labelledby="peserta-sesi">
        @include('admin.sessions._peserta')
    </section>

    {{-- Live Proctoring Stream Widget --}}
    <section class="mt-6 card shadow-xs border border-slate-200/90 bg-white" id="monitor-proctoring" aria-labelledby="proctoring-heading">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-100">
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                    <x-icon name="alert" :size="20" />
                </span>
                <div>
                    <h2 id="proctoring-heading" class="text-lg font-bold text-slate-900 leading-tight">Live Proctoring Stream</h2>
                    <p class="text-xs text-slate-500">Pantauan pelanggaran peserta (tab switch, exit fullscreen, copy teks) secara real-time</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                    <span id="online-count">{{ $onlineCount }}</span> Online
                </span>
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200">
                    <span class="h-2 w-2 rounded-full bg-rose-500 animate-pulse"></span>
                    <span id="proctoring-count">{{ $kejadianTerbaru->count() }}</span> Pelanggaran
                </span>
            </div>
        </div>

        <div id="proctoring-stream-list" class="mt-4 space-y-2.5 max-h-72 overflow-y-auto pr-1">
            @include('admin.sessions._proctoring')
        </div>
    </section>

    @if ($session->mode === 'serempak' && $soalAktif !== null)
        <section class="mt-6 card" aria-labelledby="soal-aktif">
            <h2 id="soal-aktif" class="text-2xl">Soal aktif</h2>
            <p class="mt-3 whitespace-pre-line text-lg text-ink">{{ $soalAktif->question->teks }}</p>
            {!! \App\Support\QuestionContent::renderBlocks($soalAktif->question->content_blocks_json ?? []) !!}
            <p class="mt-2 text-base text-ink-muted">Durasi {{ $soalAktif->question->durasi_detik }} detik. Jawaban benar tidak ditampilkan di sini agar layar admin tetap aman saat dibagikan.</p>
        </section>
    @endif

    <dialog
        id="live-peek-dialog"
        class="m-auto w-[min(calc(100vw-1.5rem),60rem)] max-h-[92dvh] overflow-y-auto rounded-3xl border border-outline bg-page p-0 text-ink shadow-2xl backdrop:bg-slate-950/60"
        aria-labelledby="live-peek-title"
    >
        <div class="p-5 sm:p-6 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-outline pb-4">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="pill pill-brand text-xs">Pantau Langsung Senyap</span>
                        <span id="live-peek-online" class="pill pill-neutral text-xs">Memeriksa...</span>
                        <span id="live-peek-timer" class="pill pill-leaf font-mono text-xs hidden">Aktif</span>
                    </div>
                    <h2 id="live-peek-title" class="mt-2 text-xl sm:text-2xl font-bold text-ink truncate">Peserta</h2>
                    <p class="mt-0.5 text-xs text-ink-muted">Mengambil tangkapan terbaru dari izin 1 kali di awal ujian tanpa memunculkan popup di layar peserta.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        id="live-peek-extend"
                        class="btn btn-secondary min-h-11 px-3 text-sm"
                    >
                        <span>Perpanjang 60d</span>
                    </button>
                    <button
                        type="button"
                        id="live-peek-close"
                        class="btn btn-ghost min-h-11 min-w-11 px-3"
                        aria-label="Tutup jendela pantau"
                    >
                        <x-icon name="x" :size="20" />
                    </button>
                </div>
            </div>

            <div id="live-peek-alert" class="hidden rounded-xl border border-sun-deep/30 bg-sun-soft px-4 py-2.5 text-sm text-ink"></div>

            <div id="live-peek-grid" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_16rem]">
                <div id="live-peek-screen-panel" class="space-y-2">
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <span class="font-bold text-ink">Tampilan Layar Peserta</span>
                        <span id="live-peek-screen-meta" class="font-mono text-ink-muted">Menunggu frame...</span>
                    </div>
                    <div class="relative aspect-video w-full overflow-hidden rounded-2xl border border-outline bg-slate-950 flex items-center justify-center">
                        <img
                            id="live-peek-screen-img"
                            src=""
                            alt="Tangkapan layar peserta"
                            width="960"
                            height="540"
                            class="hidden h-full w-full object-contain"
                        >
                        <p id="live-peek-screen-empty" class="px-6 text-center text-sm text-slate-300">
                            Menunggu tangkapan layar terbaru dari perangkat peserta (sekitar 2 sampai 4 detik)...
                        </p>
                    </div>
                </div>

                <div id="live-peek-webcam-panel" class="space-y-2">
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <span class="font-bold text-ink">Kamera Pengawas</span>
                        <span id="live-peek-webcam-meta" class="font-mono text-ink-muted">Menunggu...</span>
                    </div>
                    <div class="relative aspect-video lg:aspect-[4/3] w-full overflow-hidden rounded-2xl border border-outline bg-slate-950 flex items-center justify-center">
                        <img
                            id="live-peek-webcam-img"
                            src=""
                            alt="Tangkapan kamera peserta"
                            width="320"
                            height="240"
                            class="hidden h-full w-full object-cover"
                        >
                        <p id="live-peek-webcam-empty" class="px-4 text-center text-xs text-slate-300">
                            Menunggu foto kamera terbaru...
                        </p>
                    </div>
                </div>
            </div>

            <div class="border-t border-outline pt-4">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <p class="text-xs font-bold text-ink-muted">Riwayat tangkapan attempt peserta ini (klik untuk ukuran penuh)</p>
                </div>
                <div id="live-peek-strip" class="grid grid-cols-3 gap-2 sm:grid-cols-6"></div>
            </div>
        </div>
    </dialog>

    @if (in_array($session->status, ['lobby', 'berjalan'], true))
        <script>
            (() => {
                const url = @json(route('admin.sessions.monitor', $session));
                const sessionId = {{ $session->id }};
                const bagian = {
                    status: document.getElementById('monitor-status'),
                    pembahasan: document.getElementById('monitor-pembahasan'),
                    peserta: document.getElementById('monitor-peserta'),
                    proctoring: document.getElementById('proctoring-stream-list'),
                };
                const proctoringCount = document.getElementById('proctoring-count');
                const onlineCount = document.getElementById('online-count');
                let terakhir = null;
                let polling = null;

                const perbarui = async () => {
                    if (document.hidden) return true;

                    try {
                        const res = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                        if (!res.ok || res.redirected) return false;

                        const data = await res.json();
                        const kunci = data.status + data.pembahasan + data.peserta + data.proctoring;
                        if (kunci === terakhir) return true;

                        terakhir = kunci;
                        if (bagian.status) bagian.status.innerHTML = data.status;
                        if (bagian.pembahasan) bagian.pembahasan.innerHTML = data.pembahasan;
                        if (bagian.peserta) {
                            const menitLama = document.getElementById('minutes')?.value;
                            const pilihan = new Set(
                                Array.from(document.querySelectorAll('input[name="attempt_ids[]"]:checked')).map((el) => el.value)
                            );

                            bagian.peserta.innerHTML = data.peserta;

                            if (menitLama !== undefined) {
                                const inputMenit = document.getElementById('minutes');
                                if (inputMenit) inputMenit.value = menitLama;
                            }

                            pilihan.forEach((id) => {
                                const input = document.querySelector(`input[name="attempt_ids[]"][value="${id}"]`);
                                if (input) input.checked = true;
                            });
                        }
                        if (bagian.proctoring) bagian.proctoring.innerHTML = data.proctoring;
                        if (proctoringCount) proctoringCount.textContent = data.proctoring_count;
                        if (onlineCount) onlineCount.textContent = data.online_count;
                        return true;
                    } catch (e) {
                        return false;
                    }
                };

                // Real-time WebSocket via Reverb
                const mainkanChime = () => {
                    try {
                        const ctx = new (window.AudioContext || window.webkitAudioContext)();
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'triangle';
                        osc.frequency.setValueAtTime(520, ctx.currentTime);
                        osc.frequency.exponentialRampToValueAtTime(780, ctx.currentTime + 0.15);
                        gain.gain.setValueAtTime(0.25, ctx.currentTime);
                        gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.25);
                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start();
                        osc.stop(ctx.currentTime + 0.25);
                    } catch (e) {}
                };

                const tambahKejadian = (data) => {
                    mainkanChime();
                    const countEl = document.getElementById('proctoring-count');
                    if (countEl) {
                        countEl.textContent = parseInt(countEl.textContent || '0', 10) + 1;
                    }
                    const emptyEl = document.getElementById('proctoring-empty');
                    if (emptyEl) emptyEl.remove();

                    const listEl = document.getElementById('proctoring-stream-list');
                    if (listEl) {
                        const item = document.createElement('div');
                        const isDanger = data.level === 'danger';
                        item.className = 'flex items-start justify-between gap-3 p-3 rounded-xl border border-rose-300 bg-rose-50 text-xs transition duration-300 animate-pulse';
                        item.innerHTML = `
                            <div class="flex items-start gap-2.5 min-w-0">
                                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-lg ${isDanger ? 'bg-rose-200 text-rose-800' : 'bg-amber-200 text-amber-800'} font-bold">
                                    !
                                </span>
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-900">${data.nama || 'Peserta'} <span class="font-mono text-slate-500 font-normal">(${data.username || '-'})</span></p>
                                    <p class="text-slate-600 mt-0.5">${data.pesan || 'Pelanggaran terdeteksi'}</p>
                                </div>
                            </div>
                            <span class="font-mono text-[11px] text-slate-400 shrink-0">${data.waktu || 'Baru saja'}</span>
                        `;
                        listEl.prepend(item);
                        setTimeout(() => item.classList.remove('animate-pulse'), 3000);
                    }
                };

                const pasangEcho = () => {
                    if (typeof window.buatEcho !== 'function') return;
                    const echo = window.buatEcho();
                    if (!echo) return;

                    echo.channel('session-monitor.' + sessionId)
                        .listen('.SessionMonitorUpdated', (payload) => {
                            polling?.now();
                            if (peekState.attemptId && (!payload?.attempt_id || Number(payload.attempt_id) === Number(peekState.attemptId))) {
                                muatFramePantau();
                            }
                        });

                    echo.channel('quiz-sessions')
                        .listen('.SesiStatusUpdated', (data) => {
                            if (data.session_id === sessionId) {
                                polling?.now();
                            }
                        });

                    @if ($session->display_token)
                        echo.channel('display.' + @json($session->display_token))
                            .listen('.PesertaPeringatan', (data) => {
                                tambahKejadian(data);
                                polling?.now();
                            });
                    @endif
                };

                const mulaiPolling = () => {
                    if (typeof window.mulaiPolling !== 'function') return;
                    polling = window.mulaiPolling(perbarui, { interval: 5000 });
                    polling.start();
                };

                const peekDialog = document.getElementById('live-peek-dialog');
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const peekState = {
                    attemptId: null,
                    peekUrl: '',
                    snapshotsUrl: '',
                    intervalId: null,
                };

                const renderDataPantau = (data) => {
                    const onlineBadge = document.getElementById('live-peek-online');
                    const timerBadge = document.getElementById('live-peek-timer');
                    const alertBox = document.getElementById('live-peek-alert');
                    const grid = document.getElementById('live-peek-grid');
                    const screenPanel = document.getElementById('live-peek-screen-panel');
                    const webcamPanel = document.getElementById('live-peek-webcam-panel');
                    const screenImg = document.getElementById('live-peek-screen-img');
                    const screenEmpty = document.getElementById('live-peek-screen-empty');
                    const screenMeta = document.getElementById('live-peek-screen-meta');
                    const webcamImg = document.getElementById('live-peek-webcam-img');
                    const webcamEmpty = document.getElementById('live-peek-webcam-empty');
                    const webcamMeta = document.getElementById('live-peek-webcam-meta');
                    const strip = document.getElementById('live-peek-strip');

                    if (onlineBadge) {
                        onlineBadge.textContent = data.online ? 'Peserta Online' : 'Peserta Offline';
                        onlineBadge.className = 'pill text-xs ' + (data.online ? 'pill-leaf' : 'pill-neutral');
                    }

                    if (timerBadge) {
                        if (data.screen_peek_active && data.remaining_seconds > 0) {
                            timerBadge.classList.remove('hidden');
                            timerBadge.textContent = 'Live · ' + data.remaining_seconds + 'd';
                        } else {
                            timerBadge.classList.add('hidden');
                        }
                    }

                    if (alertBox) {
                        if (!data.online) {
                            alertBox.classList.remove('hidden');
                            alertBox.textContent = 'Koneksi peserta sedang tidak aktif. Menampilkan tangkapan terakhir yang tersimpan di server.';
                        } else if (data.expect_screen && !data.screen_ready && data.screen_policy === 'optional_mobile') {
                            alertBox.classList.remove('hidden');
                            alertBox.textContent = 'Peserta belum mengirim stream layar (kemungkinan mengerjakan melalui ponsel pada mode opsional HP).';
                        } else if ((data.expect_screen && !data.screen_ready) || (data.expect_webcam && !data.webcam_ready)) {
                            alertBox.classList.remove('hidden');
                            alertBox.textContent = 'Menunggu peserta menyelesaikan gerbang izin awal ujian.';
                        } else {
                            alertBox.classList.add('hidden');
                        }
                    }

                    if (screenPanel && webcamPanel && grid) {
                        screenPanel.classList.toggle('hidden', !data.expect_screen);
                        webcamPanel.classList.toggle('hidden', !data.expect_webcam);
                        grid.className = (data.expect_screen && data.expect_webcam)
                            ? 'grid gap-4 lg:grid-cols-[minmax(0,1fr)_16rem]'
                            : 'grid gap-4 grid-cols-1';
                    }

                    if (data.latest_screen && screenImg && screenEmpty && screenMeta) {
                        screenImg.src = data.latest_screen.url;
                        screenImg.classList.remove('hidden');
                        screenEmpty.classList.add('hidden');
                        screenMeta.textContent = (data.latest_screen.question_urutan ? 'Soal #' + data.latest_screen.question_urutan + ' · ' : '') + data.latest_screen.time;
                    } else if (screenImg && screenEmpty && screenMeta) {
                        screenImg.classList.add('hidden');
                        screenEmpty.classList.remove('hidden');
                        screenMeta.textContent = data.screen_ready ? 'Mengambil frame...' : 'Stream belum aktif';
                    }

                    if (data.latest_webcam && webcamImg && webcamEmpty && webcamMeta) {
                        webcamImg.src = data.latest_webcam.url;
                        webcamImg.classList.remove('hidden');
                        webcamEmpty.classList.add('hidden');
                        webcamMeta.textContent = data.latest_webcam.time;
                    } else if (webcamImg && webcamEmpty && webcamMeta) {
                        webcamImg.classList.add('hidden');
                        webcamEmpty.classList.remove('hidden');
                        webcamMeta.textContent = data.webcam_ready ? 'Mengambil foto...' : 'Kamera belum aktif';
                    }

                    if (strip) {
                        const items = Array.isArray(data.snapshots) ? data.snapshots.slice(0, 6) : [];
                        if (items.length === 0) {
                            strip.innerHTML = '<p class="col-span-full text-xs text-ink-muted">Belum ada riwayat tangkapan untuk peserta ini.</p>';
                        } else {
                            strip.innerHTML = items.map((item) => `
                                <a href="${item.url}" target="_blank" rel="noopener" class="block overflow-hidden rounded-xl border border-outline bg-surface transition hover:border-brand">
                                    <img src="${item.url}" alt="Bukti ${item.capture_source}" width="160" height="90" loading="lazy" class="aspect-video w-full object-cover bg-slate-900">
                                    <div class="p-1.5 text-[11px] font-mono text-ink-muted truncate">
                                        ${item.capture_source === 'screen' ? 'Layar' : 'Kamera'} · ${item.time}
                                    </div>
                                </a>
                            `).join('');
                        }
                    }
                };

                const muatFramePantau = async () => {
                    if (!peekState.snapshotsUrl) return;
                    try {
                        const res = await fetch(peekState.snapshotsUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                        if (!res.ok) return;
                        const data = await res.json();
                        if (data?.ok) renderDataPantau(data);
                    } catch (e) {}
                };

                const kirimSinyalPantau = async (stop = false) => {
                    if (!peekState.peekUrl) return;
                    try {
                        await fetch(peekState.peekUrl, {
                            method: 'POST',
                            headers: {
                                Accept: 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                            body: JSON.stringify(stop ? { stop: true } : {}),
                        });
                    } catch (e) {}
                };

                const bukaModalPantau = async (btn) => {
                    if (!peekDialog) return;
                    if (peekState.intervalId) clearInterval(peekState.intervalId);

                    peekState.attemptId = btn.dataset.peekAttempt;
                    peekState.peekUrl = btn.dataset.peekUrl;
                    peekState.snapshotsUrl = btn.dataset.snapshotsUrl;

                    const titleEl = document.getElementById('live-peek-title');
                    if (titleEl) {
                        titleEl.textContent = (btn.dataset.peekNama || 'Peserta') + ' (' + (btn.dataset.peekUsername || '-') + ')';
                    }

                    if (!peekDialog.open) {
                        peekDialog.showModal();
                    }

                    await kirimSinyalPantau(false);
                    await muatFramePantau();
                    peekState.intervalId = setInterval(muatFramePantau, 3000);
                };

                document.addEventListener('click', (e) => {
                    const trigger = e.target instanceof Element ? e.target.closest('[data-peek-trigger]') : null;
                    if (trigger) {
                        e.preventDefault();
                        bukaModalPantau(trigger);
                    }
                });

                document.getElementById('live-peek-extend')?.addEventListener('click', async () => {
                    await kirimSinyalPantau(false);
                    await muatFramePantau();
                });

                document.getElementById('live-peek-close')?.addEventListener('click', () => {
                    peekDialog?.close();
                });

                peekDialog?.addEventListener('close', () => {
                    if (peekState.intervalId) {
                        clearInterval(peekState.intervalId);
                        peekState.intervalId = null;
                    }
                    if (peekState.peekUrl) {
                        kirimSinyalPantau(true);
                    }
                    peekState.attemptId = null;
                    peekState.peekUrl = '';
                    peekState.snapshotsUrl = '';
                });

                // buatEcho didefinisikan di app.js (module) yang dieksekusi setelah parsing,
                // jadi pasang listener setelah DOM siap.
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', pasangEcho);
                    document.addEventListener('DOMContentLoaded', mulaiPolling);
                } else {
                    pasangEcho();
                    mulaiPolling();
                }
            })();
        </script>
    @endif
</x-layouts.admin>
