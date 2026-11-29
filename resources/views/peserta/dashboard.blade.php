<x-layouts.peserta :canvas="true" :tour-baru="$tourBaru" :judul="'Halo, '.auth()->user()->nama" keterangan="Pilih sesi yang sedang dibuka admin, lalu kerjakan soal sampai selesai.">
    <script>
        window.dashboardPeserta = (config) => ({
            sesiList: config.initialSesi || [],
            csrfToken: config.csrfToken || '',
            notifPesan: '',
            audioCtx: null,
            cari: '',
            rulesSession: null,
            rulesAction: '',
            rulesUrl: '',
            rulesAccepted: false,
            polling: null,
            eventSesiTertunda: null,

            get filteredSesiList() {
                if (!this.cari.trim()) return this.sesiList;
                const q = this.cari.toLowerCase();
                return this.sesiList.filter(s =>
                    (s.nama && s.nama.toLowerCase().includes(q)) ||
                    (s.quiz_judul && s.quiz_judul.toLowerCase().includes(q)) ||
                    (s.kelas_nama && s.kelas_nama.toLowerCase().includes(q))
                );
            },

            init() {
                this.pasangEcho();
                this.polling = window.mulaiPolling(() => {
                    const eventData = this.eventSesiTertunda;
                    this.eventSesiTertunda = null;
                    return this.muat(eventData);
                }, { interval: 5000 });
                this.polling.start();

                const unlockAudio = () => {
                    this.initAudio();
                    window.removeEventListener('click', unlockAudio);
                    window.removeEventListener('keydown', unlockAudio);
                };
                window.addEventListener('click', unlockAudio, { passive: true });
                window.addEventListener('keydown', unlockAudio, { passive: true });
            },

            initAudio() {
                if (!this.audioCtx) {
                    const AudioCtxClass = window.AudioContext || window.webkitAudioContext;
                    if (AudioCtxClass) {
                        this.audioCtx = new AudioCtxClass();
                    }
                }
                if (this.audioCtx && this.audioCtx.state === 'suspended') {
                    this.audioCtx.resume();
                }
            },

            bukaAturan(sesi, action, url) {
                this.rulesSession = sesi;
                this.rulesAction = action;
                this.rulesUrl = url;
                this.rulesAccepted = false;
                this.$nextTick(() => this.$refs.rulesDialog.showModal());
            },

            tutupAturan() {
                this.$refs.rulesDialog.close();
                this.rulesAccepted = false;
            },

            lanjutDariAturan() {
                if (!this.rulesAccepted || !this.rulesUrl) return;
                if (this.rulesAction === 'start') {
                    this.$refs.rulesStartForm.submit();
                    return;
                }
                window.location.assign(this.rulesUrl);
            },

            aturanWaktu(sesi) {
                const rules = sesi?.rules ?? {};
                if (rules.timing_mode === 'scheduled') {
                    return 'Jadwal server: ' + rules.scheduled_start + ' sampai ' + rules.scheduled_end + ' (' + rules.timezone + ').';
                }
                if (sesi?.mode === 'serempak') return 'Waktu soal dikendalikan admin untuk seluruh peserta.';
                return rules.duration_minutes
                    ? 'Durasi pengerjaan ' + rules.duration_minutes + ' menit sejak Anda mulai.'
                    : 'Durasi mengikuti total waktu soal dan dimulai saat Anda menekan mulai.';
            },

            aturanPelanggaran(sesi) {
                const rules = sesi?.rules ?? {};
                const batas = rules.max_violations;
                const awal = batas
                    ? 'Sanksi diterapkan setiap ' + batas + ' pelanggaran.'
                    : 'Satu pelanggaran yang dihitung dapat memicu sanksi.';
                const sanksi = rules.violation_action === 'reduce_time'
                    ? ' Waktu dikurangi ' + rules.penalty_seconds + ' detik.'
                    : ' Pekerjaan dikumpulkan dan akun dikeluarkan.';
                return awal + ' Anda memiliki ' + rules.warning_seconds + ' detik untuk kembali ke ujian.' + sanksi;
            },

            aturanClipboard(sesi) {
                const policy = sesi?.rules?.clipboard_policy ?? 'monitor';
                if (policy === 'allow') return 'Copy soal dan paste jawaban diizinkan tanpa pencatatan.';
                if (policy === 'block') return 'Copy soal dan paste jawaban diblokir serta dihitung sebagai pelanggaran.';
                return 'Copy soal diblokir. Paste jawaban diizinkan. Keduanya dicatat tanpa menambah pelanggaran.';
            },

            aturanAlat(sesi) {
                const tools = sesi?.rules?.exam_tools ?? [];
                if (tools.length === 0) return 'Tidak ada alat bantu yang diizinkan pada sesi ini.';
                return tools.map((tool) => tool.rule_summary).join(' ');
            },

            aturanPengawasan(sesi) {
                const rules = sesi?.rules ?? {};
                const butir = [];
                if (rules.navigasi_sekuensial) {
                    butir.push('Soal dikerjakan berurutan satu arah dan tidak dapat kembali ke soal sebelumnya.');
                } else {
                    butir.push('Anda dapat berpindah antar-nomor soal selama waktu pengerjaan masih tersedia.');
                }
                if (rules.timer_per_soal) {
                    butir.push('Setiap soal memiliki batas waktu mandiri.');
                }
                if (rules.screen_proctoring === 'desktop_only') {
                    butir.push('Wajib mengizinkan berbagi seluruh layar monitor 1 kali di awal ujian (khusus laptop/PC).');
                } else if (rules.screen_proctoring === 'optional_mobile') {
                    butir.push('Pengguna laptop wajib mengizinkan berbagi layar 1 kali di awal ujian.');
                }
                if (rules.webcam_proctoring) {
                    butir.push('Izin kamera diminta 1 kali di awal ujian untuk snapshot pengawasan berkala.');
                }
                return butir.join(' ');
            },

            bunyikanChime() {
                try {
                    this.initAudio();
                    if (!this.audioCtx) return;
                    const now = this.audioCtx.currentTime;
                    const osc = this.audioCtx.createOscillator();
                    const gain = this.audioCtx.createGain();
                    osc.type = 'sine';
                    osc.frequency.setValueAtTime(523.25, now); // C5
                    osc.frequency.setValueAtTime(659.25, now + 0.12); // E5
                    osc.frequency.setValueAtTime(783.99, now + 0.24); // G5
                    gain.gain.setValueAtTime(0.2, now);
                    gain.gain.exponentialRampToValueAtTime(0.01, now + 0.5);
                    osc.connect(gain);
                    gain.connect(this.audioCtx.destination);
                    osc.start(now);
                    osc.stop(now + 0.5);
                } catch (e) {
                    console.warn(e);
                }
            },

            pasangEcho() {
                const echo = window.buatEcho();
                if (!echo) return;

                echo.channel('quiz-sessions')
                    .listen('.SesiStatusUpdated', (data) => {
                        this.eventSesiTertunda = data;
                        this.polling?.now();
                    });
            },

            async muat(eventData = null) {
                try {
                    const res = await window.kuisFetch(config.stateUrl);
                    if (res.ok && res.data) {
                        const listLama = this.sesiList;
                        const listBaru = res.data.sesi_tersedia;

                        // Deteksi sesi baru yang dibuka di lobby
                        if (listBaru.length > listLama.length && listLama.length === 0) {
                            this.notifPesan = 'Sesi baru telah dibuka oleh admin! Silakan klik Gabung sesi.';
                            this.bunyikanChime();
                        } else if (eventData && eventData.status === 'berjalan') {
                            this.notifPesan = 'Sesi "' + eventData.nama + '" sudah dimulai! Silakan mulai mengerjakan.';
                            this.bunyikanChime();
                        } else {
                            // Cek jika ada sesi yang statusnya berubah dari lobby ke berjalan
                            for (const sesiBaru of listBaru) {
                                const sesiLama = listLama.find(s => s.id === sesiBaru.id);
                                if (sesiLama && sesiLama.status === 'lobby' && sesiBaru.status === 'berjalan') {
                                    this.notifPesan = 'Sesi "' + sesiBaru.nama + '" sudah dimulai! Silakan mulai mengerjakan.';
                                    this.bunyikanChime();
                                    break;
                                }
                            }
                        }

                        this.sesiList = listBaru;
                        return true;
                    }
                    return false;
                } catch (e) {
                    console.warn('Gagal memuat status sesi:', e);
                    return false;
                }
            }
        });
    </script>

    <div
        x-data="dashboardPeserta({
            stateUrl: '{{ route('peserta.dashboard.state') }}',
            initialSesi: {{ json_encode($sesiList) }},
            csrfToken: '{{ csrf_token() }}'
        })"
        class="grid grid-cols-1 xl:grid-cols-12 gap-7 items-start w-full"
    >
        {{-- CENTER FEED COLUMN (8 Columns on xl) --}}
        <div class="xl:col-span-8 space-y-7 min-w-0">
            @if ($tampilkanFeedback && $attemptFeedback)
                @include('peserta._feedback', ['attempt' => $attemptFeedback])
            @endif

            {{-- Top Bar: Search, Quick Filter & Hamburger Toggle --}}
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3.5">
                <div class="flex items-center gap-3 flex-1 min-w-0">
                    {{-- Hamburger button desktop --}}
                    <button
                        type="button"
                        @click="toggleSidebar()"
                        data-tour="menu-utama"
                        class="hidden lg:inline-flex items-center justify-center h-11 w-11 rounded-2xl bg-white border border-slate-200/90 text-slate-600 hover:text-slate-900 hover:bg-slate-50 shadow-xs transition shrink-0"
                        :title="sidebarCollapsed ? 'Perbesar Menu' : 'Perkecil Menu'"
                        :aria-label="sidebarCollapsed ? 'Perbesar Menu' : 'Perkecil Menu'"
                    >
                        <x-icon name="menu" :size="20" />
                    </button>

                    {{-- Hamburger button mobile --}}
                    <button
                        type="button"
                        @click="mobileNav = true"
                        data-tour="menu-utama"
                        class="lg:hidden inline-flex items-center justify-center h-11 w-11 rounded-2xl bg-white border border-slate-200/90 text-slate-600 hover:text-slate-900 hover:bg-slate-50 shadow-xs transition shrink-0"
                        aria-label="Buka menu"
                    >
                        <x-icon name="menu" :size="20" />
                    </button>

                    <div class="relative flex-1 min-w-0" data-tour="cari">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-4 pointer-events-none text-slate-400">
                            <x-icon name="search" :size="18" />
                        </span>
                        <input
                            type="text"
                            x-model="cari"
                            placeholder="Cari kuis, materi ujian, atau kelas..."
                            class="w-full pl-11 pr-10 py-2.5 sm:py-3 rounded-2xl bg-white border border-slate-200/90 text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 shadow-xs transition"
                        >
                        {{-- Tombol Bersihkan / Reset --}}
                        <button
                            type="button"
                            x-show="cari"
                            @click="cari = ''"
                            class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 hover:text-slate-600 transition"
                            title="Bersihkan pencarian"
                        >
                            <span class="text-lg font-bold leading-none">&times;</span>
                        </button>
                    </div>
                </div>

                <div class="flex items-center gap-2 self-end sm:self-auto shrink-0">
                    <span class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-2xl bg-white border border-slate-200/90 text-xs font-bold text-slate-700 shadow-xs">
                        <span class="h-2 w-2 rounded-full bg-blue-600"></span>
                        <span x-text="sesiList.length">0</span> Sesi Buka
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-2xl bg-white border border-slate-200/90 text-xs font-bold text-slate-700 shadow-xs">
                        <x-icon name="kelas" :size="14" class="text-blue-600" />
                        {{ $kelasSaya->count() }} Kelas
                    </span>
                </div>
            </div>

            {{-- Real-time Alert Notification Banner --}}
            <div
                x-show="notifPesan"
                x-cloak
                x-transition
                class="rounded-2xl border border-blue-200 bg-blue-50/90 p-4 shadow-xs flex items-center justify-between gap-3"
                role="status"
            >
                <div class="flex items-center gap-3">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-blue-600 text-white shadow-2xs">
                        <x-icon name="check" :size="16" />
                    </span>
                    <p class="text-sm font-bold text-blue-950" x-text="notifPesan"></p>
                </div>
                <button type="button" @click="notifPesan = ''" class="text-xs font-extrabold text-blue-700 hover:text-blue-900 px-3 py-1 rounded-lg hover:bg-blue-100/60 transition">
                    Tutup
                </button>
            </div>

            {{-- PRIORITAS #1: UJIAN SEDANG BERJALAN --}}
            @if ($attemptBerjalan ?? null)
                @php
                    $sesiJalan = $attemptBerjalan->quizSession;
                    $lanjutUrl = $sesiJalan->mode === 'acak'
                        ? route('peserta.attempt.show', $attemptBerjalan)
                        : route('peserta.session.play', $sesiJalan);
                @endphp
                <section aria-labelledby="attempt-aktif-heading" class="rounded-2xl border-2 border-brand bg-brand-soft/45 p-5 sm:p-6 shadow-xs">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="min-w-0">
                            <span class="inline-flex items-center gap-1.5 rounded-lg bg-brand-deep px-2.5 py-1 text-xs font-extrabold text-white">
                                <x-icon name="play" :size="13" />
                                Pengerjaan Sedang Berjalan
                            </span>
                            <h2 id="attempt-aktif-heading" class="mt-2 font-display text-xl sm:text-2xl font-extrabold text-slate-900 truncate">
                                {{ $sesiJalan->nama }}
                            </h2>
                            <p class="mt-0.5 text-sm text-slate-700">
                                {{ $sesiJalan->quiz?->judul ?? 'Kuis' }}
                                @if ($sesiJalan->kelas)
                                    · {{ $sesiJalan->kelas->nama }}
                                @endif
                            </p>
                        </div>
                        <a href="{{ $lanjutUrl }}" class="btn btn-primary shrink-0">
                            <span>Lanjutkan Ujian</span>
                            <x-icon name="play" :size="16" />
                        </a>
                    </div>
                </section>
            @endif

            {{-- WORKSPACE PORTAL HEADER --}}
            <section class="rounded-2xl border border-slate-200/90 bg-white p-5 sm:p-6 shadow-xs" data-tour="hero" aria-labelledby="peserta-header-heading">
                <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-slate-500">
                            <span class="font-bold text-brand-deep">{{ $appSettings->organization_name ?: $appSettings->site_name }}</span>
                            <span aria-hidden="true">·</span>
                            <span class="font-mono">{{ '@'.auth()->user()->username }}</span>
                        </div>
                        <h1 id="peserta-header-heading" class="mt-1.5 font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900">
                            Halo, {{ auth()->user()->nama }}
                        </h1>
                        <p class="mt-1 text-sm text-slate-600">
                            Pilih sesi yang sedang dibuka pengelola, periksa aturan pengerjaan, lalu selesaikan soal tepat waktu.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                        <a
                            href="#sesi-tersedia"
                            class="inline-flex min-h-11 items-center gap-2 px-4 py-2.5 rounded-xl bg-brand-deep hover:bg-brand-deeper text-white text-xs font-bold shadow-xs transition"
                        >
                            <x-icon name="play" :size="15" />
                            <span>Sesi Dibuka</span>
                        </a>
                        <a
                            href="{{ route('peserta.kelas.index') }}"
                            class="inline-flex min-h-11 items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 transition"
                        >
                            <x-icon name="kelas" :size="15" />
                            <span>{{ $appSettings->allow_pin_enrollment ? 'Gabung Kelas (PIN)' : 'Daftar Kelas' }}</span>
                        </a>
                        <button
                            type="button"
                            @click="window.mulaiTourPeserta?.()"
                            class="inline-flex min-h-11 items-center gap-2 px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition"
                        >
                            <x-icon name="book" :size="15" />
                            <span>Panduan</span>
                        </button>
                    </div>
                </div>

                <dl class="mt-5 grid grid-cols-3 gap-3 border-t border-slate-100 pt-4">
                    <div class="rounded-xl bg-slate-50/80 p-3 border border-slate-200/70">
                        <dt class="text-xs font-bold text-slate-500">Sesi Dibuka</dt>
                        <dd class="mt-1 font-display text-xl sm:text-2xl font-extrabold tabular-nums text-slate-900" x-text="sesiList.length">{{ count($sesiList) }}</dd>
                    </div>
                    <div class="rounded-xl bg-slate-50/80 p-3 border border-slate-200/70">
                        <dt class="text-xs font-bold text-slate-500">Kelas Diikuti</dt>
                        <dd class="mt-1 font-display text-xl sm:text-2xl font-extrabold tabular-nums text-slate-900">{{ $kelasSaya->count() }}</dd>
                    </div>
                    <div class="rounded-xl bg-slate-50/80 p-3 border border-slate-200/70">
                        <dt class="text-xs font-bold text-slate-500">Ujian Selesai</dt>
                        <dd class="mt-1 font-display text-xl sm:text-2xl font-extrabold tabular-nums text-slate-900">{{ $stats['selesai'] }}</dd>
                    </div>
                </dl>
            </section>

            {{-- CONTINUE LEARNING / SESI DIBUKA --}}
            <section id="sesi-tersedia" aria-labelledby="sesi-tersedia-heading">
                <div class="flex items-center justify-between gap-3 mb-4">
                    <h2 id="sesi-tersedia-heading" class="font-display text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                        Sesi yang dibuka
                    </h2>
                    <span class="text-xs font-bold px-3 py-1 rounded-full bg-blue-50 text-blue-700 border border-blue-200/60">
                        <span x-text="sesiList.length">0</span> Sesi Aktif
                    </span>
                </div>

                {{-- Tampilan Kosong (Jika belum ada sesi) --}}
                @if ($errors->any())
                    <div role="alert" class="mb-4 rounded-2xl border border-rose-300 bg-rose-50 p-4 text-sm font-bold text-rose-900">
                        {{ $errors->first() }}
                    </div>
                @endif

                <template x-if="sesiList.length === 0">
                    <div class="rounded-2xl bg-white border border-slate-200/80 p-8 text-center shadow-xs">
                        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-50 text-blue-600 mb-3">
                            <x-icon name="clock" :size="28" />
                        </div>
                        <h3 class="text-lg font-bold text-slate-900">Belum ada sesi yang dibuka</h3>
                        <p class="mt-1 text-sm text-slate-500 max-w-md mx-auto">
                            Tunggu admin membuka lobby. Sesi kuis akan otomatis tampil di layar ini secara langsung tanpa perlu merefresh halaman.
                        </p>
                    </div>
                </template>

                {{-- Horizontal Session Cards (Real-time Live) --}}
                <div x-show="sesiList.length > 0" class="space-y-4">
                    <template x-if="filteredSesiList.length === 0">
                        <div class="rounded-2xl bg-white border border-dashed border-slate-200 p-8 text-center text-slate-500 shadow-xs text-sm">
                            Tidak ada sesi yang cocok dengan kata kunci "<span class="font-bold text-slate-800" x-text="cari"></span>".
                        </div>
                    </template>

                    <template x-for="sesi in filteredSesiList" :key="sesi.id">
                        <article class="group rounded-2xl bg-white border border-slate-200/80 p-5 sm:p-6 shadow-xs hover:border-slate-300 transition-all flex flex-col md:flex-row md:items-center justify-between gap-5">
                            <div class="flex items-start gap-4 min-w-0">
                                {{-- Thumbnail Box --}}
                                <div
                                    class="flex h-14 w-14 sm:h-16 sm:w-16 shrink-0 items-center justify-center rounded-2xl p-3 shadow-xs"
                                    :class="sesi.mode === 'serempak' ? 'bg-indigo-50 text-indigo-600 ring-1 ring-indigo-200/60' : 'bg-blue-50 text-blue-600 ring-1 ring-blue-200/60'"
                                >
                                    <template x-if="sesi.mode === 'serempak'">
                                        <x-icon name="zap" :size="28" />
                                    </template>
                                    <template x-if="sesi.mode !== 'serempak'">
                                        <x-icon name="book" :size="28" />
                                    </template>
                                </div>

                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2 mb-1.5">
                                        <span
                                            class="px-2.5 py-0.5 rounded-lg text-xs font-extrabold uppercase tracking-wide"
                                            :class="sesi.mode === 'serempak' ? 'bg-indigo-100 text-indigo-800' : 'bg-blue-100 text-blue-800'"
                                            x-text="sesi.mode === 'serempak' ? 'Mode Serempak' : 'Mode Acak'"
                                        ></span>
                                        <span
                                            class="px-2.5 py-0.5 rounded-lg text-xs font-bold"
                                            :class="sesi.status === 'berjalan' ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-amber-50 text-amber-700 border border-amber-200'"
                                            x-text="sesi.status === 'berjalan' ? 'Sedang Berjalan' : 'Lobby Menunggu'"
                                        ></span>
                                        <template x-if="sesi.kelas_nama">
                                            <span class="px-2.5 py-0.5 rounded-lg text-xs font-medium bg-slate-100 text-slate-700" x-text="sesi.kelas_nama"></span>
                                        </template>
                                        <template x-if="sesi.rules?.navigasi_sekuensial">
                                            <span class="px-2 py-0.5 rounded-lg text-[11px] font-semibold bg-slate-100 text-slate-700">Soal Berurutan</span>
                                        </template>
                                        <template x-if="sesi.rules?.timer_per_soal">
                                            <span class="px-2 py-0.5 rounded-lg text-[11px] font-semibold bg-slate-100 text-slate-700">Timer/Soal</span>
                                        </template>
                                        <template x-if="sesi.rules?.screen_proctoring && sesi.rules.screen_proctoring !== 'off' && sesi.rules?.webcam_proctoring">
                                            <span class="px-2 py-0.5 rounded-lg text-[11px] font-semibold bg-amber-50 text-amber-800">Layar &amp; Webcam</span>
                                        </template>
                                        <template x-if="sesi.rules?.screen_proctoring && sesi.rules.screen_proctoring !== 'off' && !sesi.rules?.webcam_proctoring">
                                            <span class="px-2 py-0.5 rounded-lg text-[11px] font-semibold bg-amber-50 text-amber-800">Snapshot Layar</span>
                                        </template>
                                        <template x-if="(!sesi.rules?.screen_proctoring || sesi.rules.screen_proctoring === 'off') && sesi.rules?.webcam_proctoring">
                                            <span class="px-2 py-0.5 rounded-lg text-[11px] font-semibold bg-amber-50 text-amber-800">Snapshot Webcam</span>
                                        </template>
                                    </div>

                                    <h3 class="text-lg sm:text-xl font-extrabold text-slate-900 truncate" x-text="sesi.nama"></h3>
                                    <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                                        <span x-text="sesi.quiz_judul"></span> · <span x-text="sesi.jumlah_soal"></span> soal ·
                                        <span x-text="sesi.max_peserta !== null ? (sesi.attempts_count + '/' + sesi.max_peserta + ' peserta') : (sesi.attempts_count + ' peserta')"></span>
                                    </p>
                                </div>
                            </div>

                            {{-- Actions --}}
                            <div class="flex items-center gap-3 self-end md:self-center shrink-0">
                                {{-- Belum Bergabung --}}
                                <template x-if="!sesi.attempt">
                                    <div>
                                        <template x-if="sesi.mode === 'serempak' && sesi.status === 'berjalan'">
                                            <span class="text-xs font-bold text-slate-500 bg-slate-100 px-3 py-2 rounded-xl">Sesi Ditutup</span>
                                        </template>
                                        <template x-if="!(sesi.mode === 'serempak' && sesi.status === 'berjalan') && sesi.penuh">
                                            <span class="text-xs font-bold text-rose-600 bg-rose-50 px-3 py-2 rounded-xl">Kuota Penuh</span>
                                        </template>
                                        <template x-if="!(sesi.mode === 'serempak' && sesi.status === 'berjalan') && !sesi.penuh">
                                            <form method="POST" :action="sesi.urls.join" class="flex flex-wrap items-center gap-2">
                                                <input type="hidden" name="_token" :value="csrfToken">
                                                <template x-if="sesi.butuh_kode_akses">
                                                    <div>
                                                        <label :for="'pin-sesi-' + sesi.id" class="mb-1 block text-xs font-bold text-slate-700">PIN sesi</label>
                                                        <input
                                                            :id="'pin-sesi-' + sesi.id"
                                                            type="text"
                                                            name="kode_akses"
                                                            required
                                                            maxlength="16"
                                                            placeholder="Contoh: 482910"
                                                            class="min-h-11 w-32 rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono text-sm uppercase text-slate-900 focus:border-blue-700"
                                                        >
                                                    </div>
                                                </template>
                                                <button
                                                    type="submit"
                                                    class="inline-flex min-h-11 items-center gap-2 self-end rounded-xl bg-blue-700 px-5 py-2.5 text-sm font-bold text-white shadow-xs transition hover:bg-blue-800 active:scale-[0.98]"
                                                >
                                                    <span>Gabung sesi</span>
                                                    <x-icon name="play" :size="16" />
                                                </button>
                                            </form>
                                        </template>
                                    </div>
                                </template>

                                {{-- Sudah Bergabung --}}
                                <template x-if="sesi.attempt">
                                    <div class="flex items-center gap-2">
                                        <template x-if="sesi.mode === 'acak' && sesi.attempt.status === 'menunggu'">
                                            <button type="button" x-on:click="bukaAturan(sesi, 'start', sesi.urls.start)" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold shadow-xs transition">
                                                <span>Mulai Ujian</span>
                                                <x-icon name="play" :size="16" />
                                            </button>
                                        </template>
                                        <template x-if="sesi.mode === 'acak' && sesi.attempt.status === 'berjalan'">
                                            <button type="button" x-on:click="bukaAturan(sesi, 'continue', sesi.urls.show)" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold shadow-xs transition">
                                                <span>Lanjut Soal</span>
                                                <x-icon name="play" :size="16" />
                                            </button>
                                        </template>
                                        <template x-if="sesi.mode === 'serempak' && sesi.attempt.status !== 'selesai'">
                                            <button type="button" x-on:click="bukaAturan(sesi, 'room', sesi.urls.play)" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-sm font-bold shadow-xs transition">
                                                <span>Ruang Serempak</span>
                                                <x-icon name="play" :size="16" />
                                            </button>
                                        </template>
                                        <template x-if="sesi.attempt.status === 'selesai'">
                                            <a :href="sesi.urls.result" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-sm font-bold transition">
                                                <span>Lihat Skor</span>
                                                <x-icon name="chart" :size="16" />
                                            </a>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </article>
                    </template>
                </div>
            </section>

            {{-- HASIL & PEMBAHASAN TERBARU --}}
            <section aria-labelledby="hasil-terbaru-heading">
                <div class="flex items-center justify-between gap-3 mb-4">
                    <h2 id="hasil-terbaru-heading" class="font-display text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                        Hasil &amp; Riwayat Terbaru
                    </h2>
                    <a href="{{ route('peserta.history.index') }}" class="text-xs sm:text-sm font-bold text-brand-deep hover:underline">
                        Semua riwayat
                    </a>
                </div>

                @if (($hasilTerbaru ?? collect())->isEmpty())
                    <div class="rounded-2xl border border-dashed border-slate-200 bg-white p-6 text-center text-sm text-slate-500">
                        Belum ada ujian yang diselesaikan. Nilai dan pembahasan sesi yang telah Anda ikuti akan tampil di sini.
                    </div>
                @else
                    <div class="divide-y divide-slate-100 rounded-2xl border border-slate-200/80 bg-white shadow-xs overflow-hidden">
                        @foreach ($hasilTerbaru as $riwayat)
                            @php
                                $sesiRiwayat = $riwayat->quizSession;
                                $urlHasil = $sesiRiwayat->mode === 'acak'
                                    ? route('peserta.attempt.result', $riwayat)
                                    : route('peserta.session.result', $sesiRiwayat);
                                $nilaiTampil = $sesiRiwayat->nilai_ditampilkan && $riwayat->nilai !== null;
                            @endphp
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 sm:px-5 hover:bg-slate-50/70 transition">
                                <div class="min-w-0">
                                    <p class="font-bold text-sm text-slate-900 truncate">{{ $sesiRiwayat->nama }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500 truncate">
                                        {{ $sesiRiwayat->quiz?->judul ?? 'Kuis' }}
                                        @if ($sesiRiwayat->kelas)
                                            · {{ $sesiRiwayat->kelas->nama }}
                                        @endif
                                    </p>
                                </div>
                                <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0">
                                    @if ($nilaiTampil)
                                        <span class="rounded-lg bg-brand-soft px-2.5 py-1 text-xs font-extrabold tabular-nums text-brand-deep">
                                            Nilai {{ (int) $riwayat->nilai }}
                                        </span>
                                    @else
                                        <span class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                                            Menunggu rilis nilai
                                        </span>
                                    @endif
                                    <a href="{{ $urlHasil }}" class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-800 hover:border-brand hover:text-brand-deep transition">
                                        <span>Lihat Hasil</span>
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- KELAS SAYA SECTION --}}
            <section aria-labelledby="kelas-saya-heading">
                <div class="flex items-center justify-between gap-3 mb-4">
                    <h2 id="kelas-saya-heading" class="font-display text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                        Kelas saya
                    </h2>
                    <a href="{{ route('peserta.kelas.index') }}" class="text-xs sm:text-sm font-extrabold text-blue-600 hover:text-blue-800 hover:underline">
                        Semua kelas &rarr;
                    </a>
                </div>

                @if ($kelasSaya->isEmpty())
                    <div class="rounded-2xl bg-white border border-slate-200/80 p-6 text-center shadow-xs">
                        <p class="text-sm text-slate-600">
                            Belum ada kelas yang diikuti. Buka <a href="{{ route('peserta.kelas.index') }}" class="font-bold text-blue-600 underline">daftar kelas</a> dan masukkan PIN dari admin.
                        </p>
                    </div>
                @else
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ($kelasSaya as $kelas)
                            <article
                                x-show="!cari || '{{ strtolower(addslashes($kelas->nama . ' ' . $kelas->kode)) }}'.includes(cari.toLowerCase().trim())"
                                class="group flex flex-col justify-between overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-xs transition-all hover:border-slate-300"
                            >
                                <x-class-cover :kelas="$kelas" :show-title="true" />
                                <div class="p-5">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="flex items-center gap-3">
                                        <div>
                                            <p class="text-xs text-slate-500 mt-0.5">
                                                {{ $kelas->quizzes_count }} kuis · {{ $kelas->sessions_count }} sesi
                                            </p>
                                        </div>
                                    </div>
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-xl text-xs font-bold bg-slate-100 text-slate-700">
                                        Aktif
                                    </span>
                                </div>
                                <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between">
                                    <span class="text-xs font-medium text-slate-400">PIN Terhubung</span>
                                    <a
                                        href="{{ route('peserta.kelas.show', $kelas) }}"
                                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-extrabold transition"
                                    >
                                        <span>Masuk kelas</span>
                                        <span>&rarr;</span>
                                    </a>
                                </div>
                                </div>
                            </article>
                        @endforeach

                        <div
                            x-show="cari && !{{ json_encode($kelasSaya->pluck('nama')->merge($kelasSaya->pluck('kode'))->map(fn($v) => strtolower($v))->all()) }}.some(k => k.includes(cari.toLowerCase().trim()))"
                            class="rounded-2xl bg-white border border-dashed border-slate-200 p-6 text-center text-xs text-slate-500 sm:col-span-2"
                        >
                            Tidak ada kelas saya yang cocok dengan kata kunci "<span class="font-bold text-slate-700" x-text="cari"></span>".
                        </div>
                    </div>
                @endif
            </section>
        </div>

        {{-- RIGHT COLUMN WIDGETS (4 Columns on xl, Sticky on Desktop) --}}
        <div class="xl:col-span-4 space-y-6 xl:sticky xl:top-8">
            {{-- RINGKASAN NILAI PESERTA --}}
            <div class="rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold text-slate-500">Akumulasi Skor Terbaik</p>
                        <p class="mt-1 font-display text-2xl font-extrabold tabular-nums text-slate-900">{{ number_format($stats['total_skor'], 0, ',', '.') }}</p>
                    </div>
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-brand-soft text-brand-deep">
                        <x-icon name="trophy" :size="22" />
                    </span>
                </div>
                <p class="mt-2 text-xs text-slate-500 leading-relaxed">
                    Dihitung dari skor tertinggi pada setiap kuis yang nilainya telah dipublikasikan pengelola.
                </p>
            </div>

            {{-- LEADERBOARD / PERINGKAT KELAS --}}
            <div id="peringkat-kelas" class="rounded-2xl bg-white border border-slate-200/80 p-6 shadow-xs" data-tour="leaderboard">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-display text-base font-extrabold text-slate-900">Peringkat Kelas</h3>
                    <span class="text-xs font-bold text-brand-deep bg-brand-soft px-2.5 py-1 rounded-full">Top Nilai</span>
                </div>

                <form method="GET" action="{{ route('peserta.dashboard') }}#peringkat-kelas" class="mb-4">
                    <label for="filter-kelas-peringkat" class="label">Kelas</label>
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <select id="filter-kelas-peringkat" name="kelas" class="input min-h-11 w-full sm:flex-1">
                            <option value="">Semua kelas saya</option>
                            @foreach ($kelasSaya as $kelas)
                                <option value="{{ $kelas->id }}" @selected((int) $kelasFilter === (int) $kelas->id)>{{ $kelas->nama }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-secondary min-h-11 w-full sm:w-auto">Terapkan</button>
                    </div>
                </form>

                @if ($leaderboard->isEmpty())
                    <div class="py-4 text-center">
                        <p class="text-xs text-slate-500">Belum ada nilai kuis tercatat untuk filter ini.</p>
                        @if ($kelasFilter !== null)
                            <a href="{{ route('peserta.dashboard') }}#peringkat-kelas" class="mt-2 inline-block text-xs font-extrabold text-brand-deep hover:underline">
                                Tampilkan semua kelas saya
                            </a>
                        @endif
                    </div>
                @else
                    <div class="space-y-3">
                        @foreach ($leaderboard as $idx => $pesertaTop)
                            @php
                                $isMe = $pesertaTop->id === auth()->id();
                            @endphp
                            <div class="flex items-center justify-between gap-3 p-2.5 rounded-2xl transition {{ $isMe ? 'bg-brand-soft/60 border border-brand/30' : 'hover:bg-slate-50' }}">
                                <div class="flex items-center gap-3 min-w-0">
                                    @if ($idx === 0)
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-amber-400 text-xs font-extrabold text-amber-950">1</span>
                                    @elseif ($idx === 1)
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-300 text-xs font-extrabold text-slate-900">2</span>
                                    @elseif ($idx === 2)
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-amber-700 text-xs font-extrabold text-white">3</span>
                                    @else
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-extrabold text-slate-800">{{ $idx + 1 }}</span>
                                    @endif

                                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-slate-200 text-slate-700 text-xs font-bold font-display">
                                        {{ strtoupper(substr($pesertaTop->nama, 0, 1)) }}
                                    </div>

                                    <div class="min-w-0">
                                        <p class="text-xs font-bold text-slate-800 truncate">
                                            {{ $pesertaTop->nama }}
                                            @if ($idx === 0)
                                                <x-icon name="crown" :size="14" class="text-amber-500 inline ml-0.5" />
                                            @endif
                                            @if ($isMe)
                                                <span class="text-[10px] font-extrabold text-brand-deep bg-white px-1.5 py-0.5 rounded ml-1 border border-brand/30">Anda</span>
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <span class="text-xs font-extrabold text-slate-900 tabular-nums">
                                    {{ (int) ($pesertaTop->attempts_sum_skor_total ?? 0) }} nilai
                                </span>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-3 text-xs text-slate-500">Nilai terbaik per kuis. Kuis percobaan tidak dihitung.</p>
                @endif
            </div>

            {{-- PINTASAN KELAS & RIWAYAT --}}
            <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-xs">
                <h3 class="font-display text-base font-extrabold text-slate-900">Akses Cepat Peserta</h3>
                <p class="mt-1 text-xs text-slate-600 leading-relaxed">
                    {{ $appSettings->allow_pin_enrollment
                        ? 'Punya PIN kelas baru dari pengajar? Masuk ke halaman Kelas Saya untuk bergabung.'
                        : 'Periksa daftar kelas yang ditugaskan kepada Anda atau tinjau kembali pembahasan kuis sebelumnya.' }}
                </p>
                <div class="mt-4 grid grid-cols-2 gap-2.5">
                    <a href="{{ route('peserta.kelas.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-deep px-3 py-2 text-xs font-bold text-white hover:bg-brand-deeper transition">
                        Kelas Saya
                    </a>
                    <a href="{{ route('peserta.history.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-100 transition">
                        Riwayat Kuis
                    </a>
                </div>
            </div>
        </div>

        <dialog
            x-ref="rulesDialog"
            class="m-auto max-h-[calc(100dvh-2rem)] w-[min(94vw,42rem)] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/60"
            aria-labelledby="judul-aturan-ujian"
            x-on:close="rulesAccepted = false"
        >
            <div class="p-5 sm:p-7">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h2 id="judul-aturan-ujian" class="font-display text-2xl font-extrabold text-slate-950">Periksa aturan ujian</h2>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">
                            Baca aturan <span class="font-bold text-slate-900" x-text="rulesSession?.nama"></span> sebelum masuk.
                        </p>
                    </div>
                    <button type="button" class="btn btn-ghost min-h-11 px-3" x-on:click="tutupAturan()" aria-label="Tutup aturan ujian">Tutup</button>
                </div>

                <dl class="mt-6 divide-y divide-slate-200 border-y border-slate-200">
                    <div class="py-4 sm:grid sm:grid-cols-[9rem_1fr] sm:gap-4">
                        <dt class="text-sm font-bold text-slate-900">Mode dan waktu</dt>
                        <dd class="mt-1 text-sm leading-relaxed text-slate-600 sm:mt-0" x-text="aturanWaktu(rulesSession)"></dd>
                    </div>
                    <div class="py-4 sm:grid sm:grid-cols-[9rem_1fr] sm:gap-4">
                        <dt class="text-sm font-bold text-slate-900">Navigasi &amp; pengawasan</dt>
                        <dd class="mt-1 text-sm leading-relaxed text-slate-600 sm:mt-0" x-text="aturanPengawasan(rulesSession)"></dd>
                    </div>
                    <div class="py-4 sm:grid sm:grid-cols-[9rem_1fr] sm:gap-4">
                        <dt class="text-sm font-bold text-slate-900">Pelanggaran</dt>
                        <dd class="mt-1 text-sm leading-relaxed text-slate-600 sm:mt-0" x-text="aturanPelanggaran(rulesSession)"></dd>
                    </div>
                    <div class="py-4 sm:grid sm:grid-cols-[9rem_1fr] sm:gap-4">
                        <dt class="text-sm font-bold text-slate-900">Copy dan paste</dt>
                        <dd class="mt-1 text-sm leading-relaxed text-slate-600 sm:mt-0" x-text="aturanClipboard(rulesSession)"></dd>
                    </div>
                    <div class="py-4 sm:grid sm:grid-cols-[9rem_1fr] sm:gap-4">
                        <dt class="text-sm font-bold text-slate-900">Alat bantu</dt>
                        <dd class="mt-1 text-sm leading-relaxed text-slate-600 sm:mt-0" x-text="aturanAlat(rulesSession)"></dd>
                    </div>
                    <div class="py-4 sm:grid sm:grid-cols-[9rem_1fr] sm:gap-4">
                        <dt class="text-sm font-bold text-slate-900">Saat mengerjakan</dt>
                        <dd class="mt-1 text-sm leading-relaxed text-slate-600 sm:mt-0">Gunakan layar penuh. Jawaban disimpan otomatis dan ditahan di perangkat saat koneksi terputus.</dd>
                    </div>
                </dl>

                <label class="mt-5 flex items-start gap-3 rounded-xl bg-blue-50 p-4 text-blue-950">
                    <input type="checkbox" x-model="rulesAccepted" class="mt-0.5 h-5 w-5 shrink-0" required>
                    <span class="text-sm font-bold leading-relaxed">Saya sudah membaca aturan sesi dan siap mengikuti ujian.</span>
                </label>

                <form x-ref="rulesStartForm" method="POST" x-bind:action="rulesUrl" class="hidden">
                    <input type="hidden" name="_token" x-bind:value="csrfToken">
                </form>

                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" class="btn btn-secondary" x-on:click="tutupAturan()">Batal</button>
                    <button type="button" class="btn btn-primary" x-bind:disabled="!rulesAccepted" x-on:click="lanjutDariAturan()">
                        <span x-text="rulesAction === 'start' ? 'Mulai ujian' : 'Masuk ke ujian'"></span>
                    </button>
                </div>
            </div>
        </dialog>
    </div>
</x-layouts.peserta>
