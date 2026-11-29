<x-layouts.admin :canvas="true" judul="Dashboard" keterangan="Pusat kendali kuis, sesi ujian aktif, dan data peserta.">
    <script>
        window.adminDashboardSearch = (config) => ({
            cari: '',
            terbuka: false,
            memuat: false,
            hasil: { total: 0, sesi: [], kuis: [], peserta: [], kelas: [] },

            async cariData() {
                const q = this.cari.trim();
                if (q.length === 0) {
                    this.hasil = { total: 0, sesi: [], kuis: [], peserta: [], kelas: [] };
                    this.terbuka = false;
                    return;
                }
                this.memuat = true;
                this.terbuka = true;
                try {
                    const res = await fetch(`${config.searchUrl}?q=${encodeURIComponent(q)}`, {
                        headers: { 'Accept': 'application/json' }
                    });
                    if (res.ok) {
                        this.hasil = await res.json();
                    }
                } catch (e) {
                    console.warn('Gagal mencari:', e);
                } finally {
                    this.memuat = false;
                }
            },
            bukaDropdown() {
                if (this.cari.trim().length > 0) {
                    this.terbuka = true;
                }
            },
            tutupDropdown() {
                this.terbuka = false;
            },
            resetCari() {
                this.cari = '';
                this.hasil = { total: 0, sesi: [], kuis: [], peserta: [], kelas: [] };
                this.terbuka = false;
            }
        });

        window.adminPesertaOnline = (config) => ({
            pesertaList: config.initial || [],
            totalOnline: config.total || 0,
            aktivitasList: config.activities || [],
            notifikasiList: [],
            suaraAktif: true,
            audioCtx: null,
            statusKoneksi: 'connecting',
            sedangSinkron: false,
            gagalSinkron: false,
            serverOffset: Date.now() - (config.serverNow || Date.now()),
            terakhirSinkron: config.serverNow || Date.now(),

            get labelKoneksi() {
                if (this.statusKoneksi === 'connected') return 'Realtime tersambung';
                if (this.gagalSinkron) return 'Gagal menyinkronkan';
                return 'Sinkronisasi berkala';
            },

            get kelasKoneksi() {
                if (this.statusKoneksi === 'connected') return 'text-emerald-700';
                if (this.gagalSinkron) return 'text-rose-700';
                return 'text-amber-700';
            },

            get labelSinkron() {
                const waktu = new Date(this.terakhirSinkron);
                if (Number.isNaN(waktu.getTime())) return 'Belum tersinkron';

                return 'Terakhir sinkron ' + new Intl.DateTimeFormat('id-ID', {
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                }).format(waktu);
            },

            init() {
                this.pasangAudio();
                this.pasangReverb();
                // Polling ringan sebagai cadangan bila WebSocket belum terhubung.
                setInterval(() => {
                    if (! document.hidden) {
                        this.sinkronUlang();
                    }
                }, 3000);

                document.addEventListener('visibilitychange', () => {
                    if (! document.hidden) {
                        this.sinkronUlang();
                    }
                });
            },

            pasangAudio() {
                const initAudio = () => {
                    try {
                        const AudioCtxClass = window.AudioContext || window.webkitAudioContext;
                        if (AudioCtxClass && !this.audioCtx) {
                            this.audioCtx = new AudioCtxClass();
                        }
                        if (this.audioCtx && this.audioCtx.state === 'suspended') {
                            this.audioCtx.resume();
                        }
                    } catch (e) {}
                    window.removeEventListener('click', initAudio);
                };
                window.addEventListener('click', initAudio, { passive: true });
            },

            bunyikanChime() {
                if (!this.suaraAktif) return;
                try {
                    const AudioCtxClass = window.AudioContext || window.webkitAudioContext;
                    if (!this.audioCtx && AudioCtxClass) {
                        this.audioCtx = new AudioCtxClass();
                    }
                    if (!this.audioCtx) return;
                    if (this.audioCtx.state === 'suspended') {
                        this.audioCtx.resume();
                    }
                    const now = this.audioCtx.currentTime;
                    const osc = this.audioCtx.createOscillator();
                    const gain = this.audioCtx.createGain();

                    osc.type = 'sine';
                    osc.frequency.setValueAtTime(587.33, now);
                    osc.frequency.exponentialRampToValueAtTime(880, now + 0.15);

                    gain.gain.setValueAtTime(0.12, now);
                    gain.gain.exponentialRampToValueAtTime(0.001, now + 0.35);

                    osc.connect(gain);
                    gain.connect(this.audioCtx.destination);

                    osc.start(now);
                    osc.stop(now + 0.35);
                } catch (e) {}
            },

            pasangReverb(percobaan = 0) {
                if (typeof window.buatEcho !== 'function') {
                    if (percobaan < 40) {
                        setTimeout(() => this.pasangReverb(percobaan + 1), 250);
                    }
                    return;
                }
                try {
                    const echo = window.buatEcho();
                    if (! echo) {
                        this.statusKoneksi = 'polling';
                        return;
                    }

                    const connection = echo.connector?.pusher?.connection;
                    if (connection) {
                        this.statusKoneksi = connection.state;
                        connection.bind('state_change', ({ current }) => {
                            this.statusKoneksi = current;
                            if (current === 'connected') this.sinkronUlang();
                        });
                        connection.bind('error', () => {
                            this.statusKoneksi = 'polling';
                        });
                    }

                    echo.private('admin-dashboard.' + config.organizationId)
                        .listen('.PesertaStatusLogin', (data) => {
                            if (data.status === 'login') {
                                this.tambahPeserta(data);
                            } else if (data.status === 'logout') {
                                this.hapusPeserta(data);
                            }
                            this.tambahAktivitas(data);
                            this.sinkronUlang();
                        });
                } catch (e) {
                    this.statusKoneksi = 'polling';
                    console.warn('Reverb channel admin-dashboard error:', e);
                }
            },

            tambahAktivitas(data) {
                const id = data.activity_id || data.id;
                if (id && this.aktivitasList.some(item => item.id === id)) return;

                this.aktivitasList.unshift({
                    id: id || `event-${Date.now()}`,
                    user_id: data.user_id,
                    nama: data.nama || 'Peserta',
                    username: data.username || '',
                    status: data.status || 'login',
                    reason: data.reason || null,
                    waktu: data.waktu || new Date().toISOString(),
                });
                this.aktivitasList = this.aktivitasList.slice(0, 10);
            },

            waktuAktivitas(waktu) {
                const tanggal = new Date(waktu);
                if (Number.isNaN(tanggal.getTime())) return '';

                return new Intl.DateTimeFormat('id-ID', {
                    hour: '2-digit',
                    minute: '2-digit',
                    day: '2-digit',
                    month: 'short',
                }).format(tanggal);
            },

            aktivitasTerakhir(waktu) {
                const tanggal = new Date(waktu);
                if (Number.isNaN(tanggal.getTime())) return 'Aktivitas belum tersedia';

                const selisihDetik = Math.max(0, Math.floor(((Date.now() - this.serverOffset) - tanggal.getTime()) / 1000));
                if (selisihDetik < 10) return 'Aktif sekarang';
                if (selisihDetik < 60) return 'Aktif ' + selisihDetik + ' detik lalu';

                return 'Aktif ' + Math.floor(selisihDetik / 60) + ' menit lalu';
            },

            labelAktivitas(aktivitas) {
                if (aktivitas.status === 'login') return 'Masuk';
                if (aktivitas.reason === 'fullscreen_violation') return 'Keluar karena pelanggaran';
                if (aktivitas.reason === 'manual') return 'Keluar manual';
                return 'Keluar';
            },

            tambahNotifikasi(item) {
                const id = 'notif-' + Date.now() + '-' + Math.random().toString(36).substring(2, 7);
                const notif = {
                    id,
                    tipe: item.tipe || 'login',
                    nama: item.nama || 'Peserta',
                    username: item.username || '',
                    pesan: item.pesan || (item.tipe === 'logout' ? 'telah logout dari sistem' : 'telah login ke sistem'),
                    waktu: item.waktu || new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }),
                };
                this.notifikasiList.unshift(notif);

                setTimeout(() => {
                    this.hapusNotifikasi(id);
                }, 5000);
            },

            hapusNotifikasi(id) {
                this.notifikasiList = this.notifikasiList.filter(n => n.id !== id);
            },

            tambahPeserta(data) {
                this.pesertaList = this.pesertaList.filter(p => p.id !== data.user_id);
                const itemBaru = {
                    id: data.user_id,
                    nama: data.nama,
                    username: data.username,
                    inisial: (data.nama || 'P').charAt(0).toUpperCase(),
                    last_activity_at: data.waktu || new Date(Date.now() - this.serverOffset).toISOString(),
                    isNew: true,
                };
                this.pesertaList.unshift(itemBaru);
                this.bunyikanChime();
                this.tambahNotifikasi({
                    tipe: 'login',
                    nama: data.nama,
                    username: data.username,
                    pesan: 'baru saja login ke sistem'
                });

                setTimeout(() => {
                    itemBaru.isNew = false;
                }, 4000);
            },

            hapusPeserta(data) {
                const userId = typeof data === 'object' ? data.user_id : data;
                const user = this.pesertaList.find(p => p.id === userId);
                const nama = (typeof data === 'object' && data.nama) ? data.nama : (user ? user.nama : 'Peserta');
                const username = (typeof data === 'object' && data.username) ? data.username : (user ? user.username : '');

                this.pesertaList = this.pesertaList.filter(p => p.id !== userId);
                this.tambahNotifikasi({
                    tipe: 'logout',
                    nama: nama,
                    username: username,
                    pesan: 'telah logout dari sistem'
                });
            },

            async sinkronUlang() {
                if (this.sedangSinkron) return;
                this.sedangSinkron = true;
                try {
                    const res = await fetch(config.endpoint, {
                        headers: { 'Accept': 'application/json' }
                    });
                    if (res.ok) {
                        const json = await res.json();
                        this.gagalSinkron = false;
                        this.totalOnline = Number(json.total || 0);
                        if (json.server_now) {
                            this.serverOffset = Date.now() - json.server_now;
                            this.terakhirSinkron = json.server_now;
                        }
                        if (Array.isArray(json.peserta)) {
                            const currentIds = new Set(this.pesertaList.map(p => p.id));
                            const newlyLoggedIn = json.peserta.filter(p => !currentIds.has(p.id));

                            newlyLoggedIn.forEach(p => {
                                this.tambahNotifikasi({
                                    tipe: 'login',
                                    nama: p.nama,
                                    username: p.username,
                                    pesan: 'aktif terdeteksi di sistem'
                                });
                            });
                            if (newlyLoggedIn.length > 0) {
                                this.bunyikanChime();
                            }

                            const newIds = new Set([
                                ...this.pesertaList.filter(p => p.isNew).map(p => p.id),
                                ...newlyLoggedIn.map(p => p.id)
                            ]);

                            this.pesertaList = json.peserta.map(p => ({
                                ...p,
                                isNew: newIds.has(p.id)
                            }));
                        }
                        if (Array.isArray(json.activities)) {
                            const activityIds = new Set(this.aktivitasList.map(item => item.id));
                            json.activities
                                .filter(item => !activityIds.has(item.id))
                                .reverse()
                                .forEach(item => this.tambahAktivitas(item));
                            this.aktivitasList = json.activities;
                        }
                    } else {
                        this.gagalSinkron = true;
                    }
                } catch (e) {
                    this.gagalSinkron = true;
                } finally {
                    this.sedangSinkron = false;
                }
            }
        });
    </script>

    <div
        x-data="adminDashboardSearch({ searchUrl: '{{ route('admin.dashboard.search', [], false) }}' })"
        class="grid grid-cols-1 xl:grid-cols-12 gap-7 items-start w-full"
    >
        {{-- CENTER FEED COLUMN (8 Columns on xl) --}}
        <div class="xl:col-span-8 space-y-7 min-w-0">
            {{-- Top Bar: Search, Quick Actions & Hamburger Toggle --}}
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3.5">
                <div class="flex items-center gap-3 flex-1 min-w-0">
                    {{-- Hamburger button desktop --}}
                    <button
                        type="button"
                        @click="toggleSidebar()"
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
                        class="lg:hidden inline-flex items-center justify-center h-11 w-11 rounded-2xl bg-white border border-slate-200/90 text-slate-600 hover:text-slate-900 hover:bg-slate-50 shadow-xs transition shrink-0"
                        aria-label="Buka menu"
                    >
                        <x-icon name="menu" :size="20" />
                    </button>

                    <div class="relative flex-1 min-w-0" @click.outside="tutupDropdown()">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-4 pointer-events-none text-slate-400">
                            <x-icon name="search" :size="18" />
                        </span>
                        <input
                            type="text"
                            x-model="cari"
                            @input.debounce.250ms="cariData()"
                            @focus="bukaDropdown()"
                            @keydown.escape="tutupDropdown()"
                            placeholder="Cari kuis, peserta, atau sesi ujian..."
                            class="w-full pl-11 pr-10 py-2.5 sm:py-3 rounded-2xl bg-white border border-slate-200/90 text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 shadow-xs transition"
                        >
                        {{-- Tombol Bersihkan / Reset --}}
                        <button
                            type="button"
                            x-show="cari"
                            @click="resetCari()"
                            class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 hover:text-slate-600 transition"
                            title="Bersihkan pencarian"
                        >
                            <span class="text-lg font-bold leading-none">&times;</span>
                        </button>

                        {{-- Dropdown Hasil Live Search --}}
                        <div
                            x-show="terbuka && cari.trim().length > 0"
                            x-cloak
                            x-transition
                            class="absolute left-0 right-0 mt-2 z-50 rounded-2xl bg-white border border-slate-200/90 shadow-2xl overflow-hidden max-h-96 overflow-y-auto divide-y divide-slate-100"
                        >
                            {{-- State Memuat --}}
                            <div x-show="memuat" class="p-4 text-center text-xs font-semibold text-slate-500 flex items-center justify-center gap-2">
                                <span class="h-3.5 w-3.5 rounded-full border-2 border-blue-600 border-t-transparent animate-spin"></span>
                                <span>Mencari di seluruh sistem...</span>
                            </div>

                            {{-- State Tidak Ada Hasil --}}
                            <div x-show="!memuat && hasil.total === 0" class="p-6 text-center text-xs text-slate-500">
                                <p class="font-bold text-slate-800 text-sm mb-0.5">Tidak ada hasil ditemukan</p>
                                <p>Tidak ada kuis, peserta, atau sesi yang cocok dengan "<span class="font-semibold text-slate-700" x-text="cari"></span>".</p>
                            </div>

                            {{-- Kategori: Sesi Ujian --}}
                            <div x-show="!memuat && hasil.sesi && hasil.sesi.length > 0" class="p-3">
                                <div class="px-2 py-1 text-[11px] font-extrabold uppercase tracking-wider text-slate-400">
                                    Sesi Ujian (<span x-text="hasil.sesi.length"></span>)
                                </div>
                                <div class="space-y-1 mt-1">
                                    <template x-for="item in hasil.sesi" :key="'sesi-' + item.id">
                                        <a :href="item.url" class="flex items-center justify-between gap-3 p-2 rounded-xl hover:bg-slate-50 transition group">
                                            <div class="flex items-center gap-2.5 min-w-0">
                                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600 group-hover:bg-blue-600 group-hover:text-white transition">
                                                    <x-icon name="play" :size="14" />
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="text-xs font-bold text-slate-900 truncate" x-text="item.nama"></p>
                                                    <p class="text-[11px] text-slate-500 truncate" x-text="item.sub"></p>
                                                </div>
                                            </div>
                                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-md uppercase" :class="item.status === 'berjalan' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-700'" x-text="item.status"></span>
                                        </a>
                                    </template>
                                </div>
                            </div>

                            {{-- Kategori: Kuis --}}
                            <div x-show="!memuat && hasil.kuis && hasil.kuis.length > 0" class="p-3">
                                <div class="px-2 py-1 text-[11px] font-extrabold uppercase tracking-wider text-slate-400">
                                    Kuis Bank Soal (<span x-text="hasil.kuis.length"></span>)
                                </div>
                                <div class="space-y-1 mt-1">
                                    <template x-for="item in hasil.kuis" :key="'kuis-' + item.id">
                                        <a :href="item.url" class="flex items-center justify-between gap-3 p-2 rounded-xl hover:bg-slate-50 transition group">
                                            <div class="flex items-center gap-2.5 min-w-0">
                                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600 group-hover:bg-indigo-600 group-hover:text-white transition">
                                                    <x-icon name="book" :size="14" />
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="text-xs font-bold text-slate-900 truncate" x-text="item.judul"></p>
                                                    <p class="text-[11px] text-slate-500 truncate" x-text="item.sub"></p>
                                                </div>
                                            </div>
                                            <span class="text-xs font-bold text-blue-600 group-hover:translate-x-0.5 transition">&rarr;</span>
                                        </a>
                                    </template>
                                </div>
                            </div>

                            {{-- Kategori: Peserta --}}
                            <div x-show="!memuat && hasil.peserta && hasil.peserta.length > 0" class="p-3">
                                <div class="px-2 py-1 text-[11px] font-extrabold uppercase tracking-wider text-slate-400">
                                    Peserta (<span x-text="hasil.peserta.length"></span>)
                                </div>
                                <div class="space-y-1 mt-1">
                                    <template x-for="item in hasil.peserta" :key="'peserta-' + item.id">
                                        <a :href="item.url" class="flex items-center justify-between gap-3 p-2 rounded-xl hover:bg-slate-50 transition group">
                                            <div class="flex items-center gap-2.5 min-w-0">
                                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-purple-50 text-purple-600 group-hover:bg-purple-600 group-hover:text-white transition">
                                                    <x-icon name="users" :size="14" />
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="text-xs font-bold text-slate-900 truncate" x-text="item.nama"></p>
                                                    <p class="text-[11px] text-slate-500 font-mono truncate" x-text="item.sub"></p>
                                                </div>
                                            </div>
                                            <span class="text-[11px] font-bold text-slate-500">Lihat &rarr;</span>
                                        </a>
                                    </template>
                                </div>
                            </div>

                            {{-- Kategori: Kelas --}}
                            <div x-show="!memuat && hasil.kelas && hasil.kelas.length > 0" class="p-3">
                                <div class="px-2 py-1 text-[11px] font-extrabold uppercase tracking-wider text-slate-400">
                                    Kelas (<span x-text="hasil.kelas.length"></span>)
                                </div>
                                <div class="space-y-1 mt-1">
                                    <template x-for="item in hasil.kelas" :key="'kelas-' + item.id">
                                        <a :href="item.url" class="flex items-center justify-between gap-3 p-2 rounded-xl hover:bg-slate-50 transition group">
                                            <div class="flex items-center gap-2.5 min-w-0">
                                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-teal-600 group-hover:bg-teal-600 group-hover:text-white transition">
                                                    <x-icon name="kelas" :size="14" />
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="text-xs font-bold text-slate-900 truncate" x-text="item.nama"></p>
                                                    <p class="text-[11px] text-slate-500 truncate" x-text="item.sub"></p>
                                                </div>
                                            </div>
                                            <span class="text-[11px] font-bold text-slate-500">Buka &rarr;</span>
                                        </a>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-2 self-end sm:self-auto shrink-0">
                    <a
                        href="{{ route('admin.quizzes.create') }}"
                        class="inline-flex min-h-11 items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 border border-slate-200/90 text-xs font-bold text-slate-700 shadow-xs transition"
                    >
                        <x-icon name="plus" :size="14" />
                        <span>Kuis Baru</span>
                    </a>
                    <a
                        href="{{ route('admin.sessions.create') }}"
                        class="inline-flex min-h-11 items-center gap-1.5 px-4 py-2.5 rounded-xl bg-brand-deep hover:bg-brand-deeper text-white text-xs font-bold shadow-xs transition"
                    >
                        <x-icon name="play" :size="14" />
                        <span>Buka Sesi</span>
                    </a>
                </div>
            </div>

            {{-- WORKSPACE OPERATIONAL HEADER --}}
            <section class="rounded-2xl border border-slate-200/90 bg-white p-5 sm:p-6 shadow-xs" aria-labelledby="workspace-header-heading">
                <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-slate-500">
                            <span class="font-bold text-brand-deep">{{ $appSettings->organization_name ?: $appSettings->site_name }}</span>
                            <span aria-hidden="true">·</span>
                            <span>{{ now()->timezone($orgTimezone)->translatedFormat('d F Y') }}</span>
                            <span aria-hidden="true">·</span>
                            <span class="font-mono text-[11px]">{{ $orgTimezone }}</span>
                        </div>
                        <h1 id="workspace-header-heading" class="mt-1.5 font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900">
                            Halo, {{ auth()->user()->nama }}
                        </h1>
                        <p class="mt-1 text-sm text-slate-600">
                            Kelola kelas, pantau jalannya sesi ujian, dan tuntaskan penilaian peserta dari satu ruang kerja.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                        <a
                            href="{{ route('admin.classes.index') }}"
                            class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-100 transition"
                        >
                            <x-icon name="kelas" :size="16" />
                            <span>Kelola Kelas</span>
                        </a>
                        <a
                            href="{{ route('admin.quizzes.index') }}"
                            class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-100 transition"
                        >
                            <x-icon name="book" :size="16" />
                            <span>Bank Kuis</span>
                        </a>
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-2 sm:grid-cols-4 gap-3 border-t border-slate-100 pt-5">
                    <a href="{{ route('admin.participants.index') }}" class="group rounded-xl border border-slate-200/80 bg-slate-50/70 p-3.5 hover:border-brand hover:bg-white transition">
                        <div class="flex items-center justify-between text-slate-500 group-hover:text-brand-deep">
                            <span class="text-xs font-bold">Anggota Peserta</span>
                            <x-icon name="users" :size="16" />
                        </div>
                        <p class="mt-2 font-display text-2xl font-extrabold tabular-nums text-slate-900">{{ number_format($ringkasan['peserta'], 0, ',', '.') }}</p>
                    </a>

                    <a href="{{ route('admin.quizzes.index') }}" class="group rounded-xl border border-slate-200/80 bg-slate-50/70 p-3.5 hover:border-brand hover:bg-white transition">
                        <div class="flex items-center justify-between text-slate-500 group-hover:text-brand-deep">
                            <span class="text-xs font-bold">Kuis Tersedia</span>
                            <x-icon name="book" :size="16" />
                        </div>
                        <p class="mt-2 font-display text-2xl font-extrabold tabular-nums text-slate-900">{{ number_format($ringkasan['kuis'], 0, ',', '.') }}</p>
                    </a>

                    <a href="{{ route('admin.quizzes.index') }}" class="group rounded-xl border border-slate-200/80 bg-slate-50/70 p-3.5 hover:border-brand hover:bg-white transition">
                        <div class="flex items-center justify-between text-slate-500 group-hover:text-brand-deep">
                            <span class="text-xs font-bold">Butir Soal</span>
                            <x-icon name="pencil" :size="16" />
                        </div>
                        <p class="mt-2 font-display text-2xl font-extrabold tabular-nums text-slate-900">{{ number_format($ringkasan['soal'], 0, ',', '.') }}</p>
                    </a>

                    <a href="{{ route('admin.sessions.index') }}" class="group rounded-xl border p-3.5 transition {{ $ringkasan['sesi_aktif'] > 0 ? 'border-brand/40 bg-brand-soft/40 hover:bg-brand-soft/60' : 'border-slate-200/80 bg-slate-50/70 hover:border-brand hover:bg-white' }}">
                        <div class="flex items-center justify-between {{ $ringkasan['sesi_aktif'] > 0 ? 'text-brand-deep' : 'text-slate-500 group-hover:text-brand-deep' }}">
                            <span class="text-xs font-bold">Sesi Aktif</span>
                            <x-icon name="play" :size="16" />
                        </div>
                        <p class="mt-2 font-display text-2xl font-extrabold tabular-nums text-slate-900">{{ number_format($ringkasan['sesi_aktif'], 0, ',', '.') }}</p>
                    </a>
                </div>
            </section>

            {{-- ANTREAN TINDAK LANJUT PENGAJAR --}}
            <section aria-labelledby="tindak-lanjut-heading" class="rounded-2xl border p-5 shadow-xs {{ ($tindakLanjut['total'] ?? 0) > 0 ? 'border-amber-200 bg-amber-50/50' : 'border-slate-200/80 bg-white' }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-8 w-8 items-center justify-center rounded-xl {{ ($tindakLanjut['total'] ?? 0) > 0 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700' }}">
                            <x-icon :name="($tindakLanjut['total'] ?? 0) > 0 ? 'clock' : 'check'" :size="17" />
                        </span>
                        <div>
                            <h2 id="tindak-lanjut-heading" class="font-display text-base font-extrabold text-slate-900">Perlu Ditindaklanjuti</h2>
                            <p class="text-xs text-slate-600">
                                {{ ($tindakLanjut['total'] ?? 0) > 0 ? 'Tugas penilaian dan pengawasan yang menunggu keputusan pengelola.' : 'Seluruh penilaian essay dan publikasi sesi selesai sudah tertangani.' }}
                            </p>
                        </div>
                    </div>
                </div>

                @if (($tindakLanjut['total'] ?? 0) > 0)
                    <div class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <a href="{{ $tindakLanjut['essay_url'] }}" class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3.5 hover:border-brand transition">
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-slate-600">Essay Belum Dinilai</p>
                                <p class="mt-1 font-display text-xl font-extrabold tabular-nums {{ $tindakLanjut['essay_menunggu'] > 0 ? 'text-amber-800' : 'text-slate-400' }}">
                                    {{ $tindakLanjut['essay_menunggu'] }} <span class="font-sans text-xs font-semibold">jawaban</span>
                                </p>
                            </div>
                            <span class="text-xs font-bold text-brand-deep shrink-0">Nilai &rarr;</span>
                        </a>

                        <a href="{{ $tindakLanjut['nilai_url'] }}" class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3.5 hover:border-brand transition">
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-slate-600">Nilai Belum Dirilis</p>
                                <p class="mt-1 font-display text-xl font-extrabold tabular-nums {{ $tindakLanjut['nilai_belum_rilis'] > 0 ? 'text-brand-deep' : 'text-slate-400' }}">
                                    {{ $tindakLanjut['nilai_belum_rilis'] }} <span class="font-sans text-xs font-semibold">sesi</span>
                                </p>
                            </div>
                            <span class="text-xs font-bold text-brand-deep shrink-0">Buka &rarr;</span>
                        </a>

                        <a href="{{ $tindakLanjut['pelanggaran_url'] }}" class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3.5 hover:border-brand transition">
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-slate-600">Pelanggaran &ge; 3x</p>
                                <p class="mt-1 font-display text-xl font-extrabold tabular-nums {{ $tindakLanjut['pelanggaran_tinggi'] > 0 ? 'text-rose-700' : 'text-slate-400' }}">
                                    {{ $tindakLanjut['pelanggaran_tinggi'] }} <span class="font-sans text-xs font-semibold">peserta</span>
                                </p>
                            </div>
                            <span class="text-xs font-bold text-brand-deep shrink-0">Tinjau &rarr;</span>
                        </a>
                    </div>
                @endif
            </section>

            {{-- LIVE SESI MONITOR --}}
            <section aria-labelledby="sesi-aktif-heading">
                <div class="flex items-center justify-between gap-3 mb-4">
                    <h2 id="sesi-aktif-heading" class="font-display text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                        Sesi Ujian Aktif
                    </h2>
                    <a href="{{ route('admin.sessions.index') }}" class="text-xs sm:text-sm font-extrabold text-blue-600 hover:text-blue-800 hover:underline">
                        Semua Sesi &rarr;
                    </a>
                </div>

                @if ($sesiAktif->isEmpty())
                    <div class="rounded-2xl bg-white border border-slate-200/80 p-8 text-center shadow-xs">
                        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-50 text-blue-600 mb-3">
                            <x-icon name="play" :size="28" />
                        </div>
                        <h3 class="text-lg font-bold text-slate-900">Belum ada sesi yang aktif</h3>
                        <p class="mt-1 text-sm text-slate-500 max-w-md mx-auto">
                            Buka sesi baru untuk memulai ujian serempak atau acak untuk peserta kelas.
                        </p>
                        <div class="mt-5">
                            <a href="{{ route('admin.sessions.create') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 text-white text-sm font-bold shadow-xs hover:bg-blue-700 transition">
                                <x-icon name="plus" :size="16" />
                                <span>Buka Sesi Baru</span>
                            </a>
                        </div>
                    </div>
                @else
                    <div class="space-y-4">
                        @foreach ($sesiAktif as $sesi)
                            <article
                                x-show="!cari || '{{ strtolower(addslashes($sesi->nama . ' ' . ($sesi->quiz?->judul ?? '') . ' ' . ($sesi->kelas?->nama ?? ''))) }}'.includes(cari.toLowerCase().trim())"
                                class="group rounded-2xl bg-white border border-slate-200/80 p-5 sm:p-6 shadow-xs hover:border-slate-300 transition-all flex flex-col md:flex-row md:items-center justify-between gap-5"
                            >
                                <div class="flex items-start gap-4 min-w-0">
                                    <div class="flex h-14 w-14 sm:h-16 sm:w-16 shrink-0 items-center justify-center rounded-2xl bg-blue-50 text-blue-600 ring-1 ring-blue-200/60">
                                        <x-icon name="play" :size="28" />
                                    </div>

                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2 mb-1.5">
                                            <span class="px-2.5 py-0.5 rounded-lg text-xs font-extrabold uppercase {{ $sesi->mode === 'serempak' ? 'bg-indigo-100 text-indigo-800' : 'bg-blue-100 text-blue-800' }}">
                                                Mode {{ ucfirst($sesi->mode) }}
                                            </span>
                                            <span class="px-2.5 py-0.5 rounded-lg text-xs font-bold {{ $sesi->status === 'berjalan' ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                                                {{ $sesi->status === 'berjalan' ? 'Sedang Berjalan' : 'Lobby Terbuka' }}
                                            </span>
                                            @if ($sesi->kelas)
                                                <span class="px-2.5 py-0.5 rounded-lg text-xs font-medium bg-slate-100 text-slate-700">
                                                    {{ $sesi->kelas->nama }}
                                                </span>
                                            @endif
                                            @if (filled($sesi->kode_akses))
                                                <span class="px-2.5 py-0.5 rounded-lg text-xs font-mono font-bold bg-slate-100 text-slate-800">
                                                    PIN: {{ $sesi->kode_akses }}
                                                </span>
                                            @endif
                                        </div>

                                        <h3 class="text-lg sm:text-xl font-extrabold text-slate-900 truncate">{{ $sesi->nama }}</h3>
                                        <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                                            {{ $sesi->quiz?->judul ?? 'Kuis tidak tersedia' }} · {{ $sesi->attempts_count }} peserta bergabung
                                        </p>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-2.5 self-end md:self-center shrink-0">
                                    @if ($sesi->display_token)
                                        <a
                                            href="{{ route('display.show', $sesi->display_token) }}"
                                            target="_blank"
                                            rel="noopener"
                                            class="inline-flex min-h-11 items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 transition"
                                        >
                                            <span>Layar Proyektor</span>
                                        </a>
                                    @endif
                                    <a
                                        href="{{ route('admin.sessions.show', $sesi) }}"
                                        class="inline-flex min-h-11 items-center gap-2 px-5 py-2.5 rounded-xl bg-brand-deep hover:bg-brand-deeper text-white text-sm font-bold shadow-xs transition active:scale-[0.98]"
                                    >
                                        <span>Buka Monitor</span>
                                        <x-icon name="chart" :size="16" />
                                    </a>
                                </div>
                            </article>
                        @endforeach

                        <div
                            x-show="cari && !memuat && hasil.sesi && hasil.sesi.length === 0"
                            class="rounded-2xl bg-white border border-dashed border-slate-200 p-8 text-center text-slate-500 shadow-xs text-sm"
                        >
                            Tidak ada sesi ujian aktif yang cocok dengan kata kunci "<span class="font-bold text-slate-800" x-text="cari"></span>".
                        </div>
                    </div>
                @endif
            </section>

            {{-- SESI BARU SELESAI --}}
            <section aria-labelledby="sesi-terakhir-heading">
                <div class="flex items-center justify-between gap-3 mb-4">
                    <h2 id="sesi-terakhir-heading" class="font-display text-xl font-extrabold text-slate-900 tracking-tight">
                        Sesi Baru Selesai
                    </h2>
                    <a href="{{ route('admin.sessions.index') }}" class="text-xs sm:text-sm font-bold text-slate-600 hover:text-brand-deep hover:underline">
                        Arsip sesi
                    </a>
                </div>

                @if ($sesiTerakhir->isEmpty())
                    <div class="rounded-2xl border border-dashed border-slate-200 bg-white p-6 text-center text-sm text-slate-500">
                        Belum ada sesi yang diselesaikan. Laporan nilai dan opsi remidi akan muncul di sini setelah sesi ditutup.
                    </div>
                @else
                    <div class="divide-y divide-slate-100 rounded-2xl border border-slate-200/80 bg-white shadow-xs overflow-hidden">
                        @foreach ($sesiTerakhir as $sesiSelesai)
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 sm:px-5 hover:bg-slate-50/70 transition">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-bold text-sm text-slate-900 truncate">{{ $sesiSelesai->nama }}</p>
                                        <span class="rounded-md px-2 py-0.5 text-[11px] font-bold {{ $sesiSelesai->nilai_ditampilkan ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' }}">
                                            {{ $sesiSelesai->nilai_ditampilkan ? 'Nilai dirilis' : 'Nilai ditahan' }}
                                        </span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500 truncate">
                                        {{ $sesiSelesai->quiz?->judul ?? 'Kuis' }}
                                        @if ($sesiSelesai->kelas)
                                            · {{ $sesiSelesai->kelas->nama }}
                                        @endif
                                        · {{ $sesiSelesai->attempts_count }} peserta
                                        @if ($sesiSelesai->ditutup_at)
                                            · Ditutup {{ $sesiSelesai->ditutup_at->timezone($orgTimezone)->translatedFormat('d M H:i') }}
                                        @endif
                                    </p>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <a href="{{ route('admin.reports.session', $sesiSelesai) }}" class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-800 hover:border-brand hover:text-brand-deep transition">
                                        <x-icon name="chart" :size="14" />
                                        <span>Laporan</span>
                                    </a>
                                    <a href="{{ route('admin.sessions.remidi.create', $sesiSelesai) }}" class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-slate-100 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-200 transition">
                                        <span>Remidi</span>
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        {{-- RIGHT COLUMN WIDGETS (4 Columns on xl, Sticky on Desktop) --}}
        <div
            x-data="adminPesertaOnline(@js([
                'initial' => $pesertaOnline,
                'total' => $totalPesertaOnline,
                'activities' => $aktivitasLogin,
                'organizationId' => $organizationId,
                'serverNow' => $presenceServerNow,
                'endpoint' => route('admin.dashboard.peserta-online', [], false),
            ]))"
            class="xl:col-span-4 space-y-6 xl:sticky xl:top-8"
        >
            {{-- Top Stats Counters (Server Status & Login Hari Ini) --}}
            <div class="flex items-center justify-between gap-3">
                <div class="flex-1 rounded-2xl bg-white border border-slate-200/80 p-3.5 shadow-xs flex items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-blue-100 text-blue-600">
                        <x-icon name="wifi" :size="20" />
                    </span>
                    <div>
                        <p class="text-[11px] font-bold text-slate-500">Koneksi dashboard</p>
                        <p class="text-sm font-extrabold" :class="kelasKoneksi" x-text="labelKoneksi"></p>
                        <p class="mt-0.5 text-[10px] text-slate-500" x-text="labelSinkron"></p>
                    </div>
                </div>

                <div class="flex-1 rounded-2xl bg-white border border-slate-200/80 p-3.5 shadow-xs flex items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-indigo-100 text-indigo-600">
                        <x-icon name="users" :size="20" />
                    </span>
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Aktivitas</p>
                        <p class="text-base font-extrabold text-slate-900">{{ $loginHariIni }} Ujian</p>
                    </div>
                </div>
            </div>

            {{-- WIDGET: PESERTA LOGIN / ONLINE REALTIME --}}
            <div class="rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs">
                {{-- Floating Toast Alerts Container (Top Right Corner) --}}
                <div
                    class="fixed top-5 right-5 z-[9999] flex flex-col items-end space-y-2.5 pointer-events-none max-w-sm w-full sm:w-80"
                    aria-live="polite"
                >
                    <template x-for="notif in notifikasiList" :key="notif.id">
                        <div
                            x-show="true"
                            x-transition:enter="transition ease-out duration-300 transform"
                            x-transition:enter-start="opacity-0 translate-y-2 scale-95"
                            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                            x-transition:leave="transition ease-in duration-200 transform"
                            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                            x-transition:leave-end="opacity-0 translate-x-4 scale-95"
                            class="pointer-events-auto w-full rounded-2xl bg-white border p-3.5 shadow-xl flex items-start gap-3 transition-all"
                            :class="notif.tipe === 'login' ? 'border-emerald-200 shadow-emerald-500/10' : 'border-amber-200 shadow-amber-500/10'"
                            role="alert"
                        >
                            <div
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl font-bold"
                                :class="notif.tipe === 'login' ? 'bg-emerald-100 text-emerald-600' : 'bg-amber-100 text-amber-600'"
                            >
                                <template x-if="notif.tipe === 'login'">
                                    <x-icon name="user" :size="18" />
                                </template>
                                <template x-if="notif.tipe === 'logout'">
                                    <x-icon name="logout" :size="18" />
                                </template>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between gap-1">
                                    <p
                                        class="text-[11px] font-extrabold uppercase tracking-wider"
                                        :class="notif.tipe === 'login' ? 'text-emerald-700' : 'text-amber-700'"
                                        x-text="notif.tipe === 'login' ? 'Peserta Masuk' : 'Peserta Keluar'"
                                    ></p>
                                    <span class="text-[10px] text-slate-400 font-mono" x-text="notif.waktu"></span>
                                </div>
                                <p class="text-xs font-extrabold text-slate-900 truncate mt-0.5" x-text="notif.nama"></p>
                                <p class="text-[11px] text-slate-500 truncate" x-text="notif.username ? '@' + notif.username : notif.pesan"></p>
                            </div>
                            <button
                                type="button"
                                @click="hapusNotifikasi(notif.id)"
                                class="text-slate-400 hover:text-slate-600 p-1 rounded-lg transition shrink-0"
                                aria-label="Tutup"
                            >
                                <svg class="w-3.5 h-3.5" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </button>
                        </div>
                    </template>
                </div>

                <div class="flex items-center justify-between mb-3.5">
                    <div class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full bg-emerald-500" aria-hidden="true"></span>
                        <h3 class="font-display text-base font-extrabold text-slate-900">Sedang online</h3>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200/60">
                            <span x-text="totalOnline"></span>&nbsp;Online
                        </span>
                        <button
                            type="button"
                            @click="suaraAktif = !suaraAktif"
                            class="min-h-11 px-2 rounded-lg text-xs font-bold text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition"
                            :title="suaraAktif ? 'Mute notifikasi suara' : 'Aktifkan notifikasi suara'"
                            :aria-pressed="suaraAktif"
                        >
                            <span x-text="suaraAktif ? 'Suara aktif' : 'Suara mati'"></span>
                        </button>
                    </div>
                </div>

                <template x-if="pesertaList.length === 0">
                    <div class="py-6 text-center">
                        <div class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-slate-400 mb-2">
                            <x-icon name="users" :size="20" />
                        </div>
                        <p class="text-xs text-slate-500">Belum ada peserta yang aktif login.</p>
                    </div>
                </template>

                <div x-show="pesertaList.length > 0" class="space-y-2 max-h-56 overflow-y-auto pr-1">
                    <template x-for="p in pesertaList" :key="'online-' + p.id">
                        <div
                            class="flex items-center justify-between gap-3 p-2.5 rounded-xl border transition-all duration-300"
                            :class="p.isNew ? 'bg-emerald-50/80 border-emerald-300 shadow-xs scale-[1.01]' : 'bg-slate-50/60 border-slate-100 hover:bg-slate-50'"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="relative">
                                    <div
                                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl font-bold font-display text-xs text-emerald-700 bg-emerald-100 border border-emerald-200/60"
                                        x-text="p.inisial"
                                    ></div>
                                    <span class="absolute -bottom-0.5 -right-0.5 h-2 w-2 rounded-full bg-emerald-500 ring-2 ring-white"></span>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-bold text-slate-800 truncate" x-text="p.nama"></p>
                                    <p class="text-[10px] text-slate-500 font-mono truncate" x-text="'@' + p.username"></p>
                                    <p class="mt-0.5 text-[10px] font-semibold text-emerald-700" x-text="aktivitasTerakhir(p.last_activity_at)"></p>
                                </div>
                            </div>
                            <span
                                class="shrink-0 text-[10px] font-extrabold px-2 py-0.5 rounded-md"
                                :class="p.isNew ? 'bg-emerald-600 text-white animate-pulse' : 'bg-white text-emerald-700 border border-emerald-200/60'"
                                x-text="p.isNew ? 'Baru Masuk' : 'Aktif'"
                            ></span>
                        </div>
                    </template>
                </div>

                <div class="mt-5 border-t border-slate-200 pt-4">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="font-display text-base font-extrabold text-slate-900">Aktivitas terbaru</h3>
                        <span class="text-xs font-bold text-slate-500" x-text="aktivitasList.length + ' terakhir'"></span>
                    </div>

                    <template x-if="aktivitasList.length === 0">
                        <p class="py-5 text-center text-xs text-slate-500">Belum ada aktivitas login peserta.</p>
                    </template>

                    <ol x-show="aktivitasList.length > 0" class="mt-3 max-h-72 space-y-1 overflow-y-auto pr-1" aria-label="Aktivitas login dan logout peserta">
                        <template x-for="aktivitas in aktivitasList" :key="'activity-' + aktivitas.id">
                            <li class="flex items-center gap-3 rounded-xl px-2 py-2.5 hover:bg-slate-50">
                                <span
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                                    :class="aktivitas.status === 'login' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800'"
                                    aria-hidden="true"
                                >
                                    <template x-if="aktivitas.status === 'login'">
                                        <x-icon name="user" :size="17" />
                                    </template>
                                    <template x-if="aktivitas.status === 'logout'">
                                        <x-icon name="logout" :size="17" />
                                    </template>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-xs font-extrabold text-slate-900" x-text="aktivitas.nama"></p>
                                    <p class="truncate text-[11px] text-slate-500">
                                        <span x-text="aktivitas.username"></span>
                                        <span aria-hidden="true"> · </span>
                                        <span x-text="labelAktivitas(aktivitas)"></span>
                                    </p>
                                </div>
                                <time class="shrink-0 text-[10px] font-semibold text-slate-500" :datetime="aktivitas.waktu" x-text="waktuAktivitas(aktivitas.waktu)"></time>
                            </li>
                        </template>
                    </ol>

                    <p x-show="gagalSinkron" class="mt-3 rounded-xl bg-rose-50 px-3 py-2 text-xs font-bold text-rose-800" role="status">
                        Data terakhir tetap ditampilkan. Dashboard akan mencoba menyinkronkan lagi.
                    </p>
                </div>
            </div>

            {{-- WIDGET 1: PENGERJAAN 7 HARI TERAKHIR (DATA AKTUAL) --}}
            <div class="rounded-2xl bg-white border border-slate-200/80 p-6 shadow-xs">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <h3 class="font-display text-base font-extrabold text-slate-900">Pengerjaan 7 Hari Terakhir</h3>
                        <p class="text-xs text-slate-500 mt-0.5">{{ $loginHariIni }} pengerjaan dimulai hari ini</p>
                    </div>
                    <span class="text-xs font-bold text-slate-500">{{ now()->timezone($orgTimezone)->translatedFormat('d M') }}</span>
                </div>

                @php
                    $maks7Hari = max(1, collect($aktivitas7Hari ?? [])->max('jumlah') ?? 0);
                @endphp
                <div class="mt-4 grid grid-cols-7 gap-2 items-end pt-2" role="list" aria-label="Jumlah pengerjaan kuis tujuh hari terakhir">
                    @foreach (($aktivitas7Hari ?? []) as $hariItem)
                        @php
                            $tinggiBar = $hariItem['jumlah'] > 0
                                ? max(22, (int) round(($hariItem['jumlah'] / $maks7Hari) * 64))
                                : 8;
                        @endphp
                        <div class="flex flex-col items-center gap-1.5" role="listitem">
                            <span class="text-[10px] font-mono font-bold tabular-nums {{ $hariItem['jumlah'] > 0 ? 'text-slate-800' : 'text-slate-400' }}">
                                {{ $hariItem['jumlah'] }}
                            </span>
                            <div class="w-full flex items-end justify-center h-16 rounded-lg bg-slate-50 p-1">
                                <div
                                    class="w-full rounded-md transition-all {{ $hariItem['jumlah'] > 0 ? 'bg-brand-deep' : 'bg-slate-200' }}"
                                    style="height: {{ $tinggiBar }}px;"
                                ></div>
                            </div>
                            <span class="text-[10px] font-bold uppercase {{ $hariItem['hari_ini'] ? 'text-brand-deep' : 'text-slate-500' }}">
                                {{ $hariItem['label'] }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- WIDGET 2: NILAI TERTINGGI --}}
            <div id="nilai-tertinggi" class="rounded-2xl bg-white border border-slate-200/80 p-6 shadow-xs">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-display text-base font-extrabold text-slate-900">Nilai Tertinggi</h3>
                    <span class="text-xs font-bold text-blue-600 bg-blue-50 px-2.5 py-1 rounded-full">Selesai</span>
                </div>

                <form method="GET" action="{{ route('admin.dashboard') }}#nilai-tertinggi" class="mb-4 space-y-3">
                    <div>
                        <label for="filter-kelas-nilai" class="label">Kelas</label>
                        <select id="filter-kelas-nilai" name="kelas" class="input">
                            <option value="">Semua kelas</option>
                            @foreach ($opsiKelas as $opsi)
                                <option value="{{ $opsi->kelas_id }}" @selected((int) $filterKelasId === (int) $opsi->kelas_id)>{{ $opsi->kelas_nama }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="filter-kuis-nilai" class="label">Kuis</label>
                        <select id="filter-kuis-nilai" name="kuis" class="input">
                            <option value="">Semua kuis</option>
                            @foreach ($opsiKuis as $opsi)
                                <option value="{{ $opsi->kuis_id }}" @selected((int) $filterKuisId === (int) $opsi->kuis_id)>{{ $opsi->kuis_judul }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="submit" class="btn btn-secondary min-h-11">Terapkan</button>
                        @if ($filterKelasId !== null || $filterKuisId !== null)
                            <a href="{{ route('admin.dashboard') }}#nilai-tertinggi" class="btn btn-ghost min-h-11">Reset</a>
                        @endif
                    </div>
                </form>

                @if ($leaderboardTerbaru->isEmpty())
                    <div class="py-4 text-center">
                        <p class="text-xs text-slate-500">Belum ada nilai yang cocok dengan filter ini.</p>
                        @if ($filterKelasId !== null || $filterKuisId !== null)
                            <a href="{{ route('admin.dashboard') }}#nilai-tertinggi" class="mt-2 inline-block text-xs font-extrabold text-blue-600 hover:underline">
                                Tampilkan semua nilai
                            </a>
                        @endif
                    </div>
                @else
                    <div class="space-y-3">
                        @foreach ($leaderboardTerbaru as $idx => $baris)
                            <div class="flex items-center justify-between gap-3 p-2.5 rounded-2xl hover:bg-slate-50 transition">
                                <div class="flex items-center gap-3 min-w-0">
                                    @if ($idx === 0)
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-amber-400 text-xs font-extrabold text-amber-950">1</span>
                                    @else
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-200 text-xs font-extrabold text-slate-800">{{ $idx + 1 }}</span>
                                    @endif
                                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-slate-200 text-slate-700 text-xs font-bold font-display">
                                        {{ strtoupper(substr($baris->nama ?? 'P', 0, 1)) }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-xs font-bold text-slate-800 truncate">
                                            {{ $baris->nama ?? '-' }}
                                        </p>
                                        <p class="text-[10px] text-slate-400 truncate">
                                            {{ $baris->kuis_judul ?? '-' }}
                                            <span aria-hidden="true">·</span>
                                            {{ $baris->kelas_nama ?? 'Tanpa kelas' }}
                                        </p>
                                    </div>
                                </div>
                                <span class="text-xs font-extrabold text-blue-700 bg-blue-50 px-2.5 py-1 rounded-lg tabular-nums">
                                    Nilai {{ (int) $baris->nilai }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-3 text-xs text-slate-500">Nilai terbaik per peserta per kuis. Kuis percobaan tidak dihitung.</p>
                @endif
            </div>

            {{-- WIDGET 3: QUICK ACTIONS SHORTCUT CARD --}}
            <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#eff6ff] to-[#dbeafe] border border-blue-200/70 p-5 shadow-xs">
                <div class="flex items-start gap-3.5">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-blue-600 text-white shadow-xs">
                        <x-icon name="trophy" :size="22" />
                    </div>
                    <div>
                        <h4 class="text-sm font-extrabold text-blue-950">Aksi Cepat Admin</h4>
                        <p class="text-xs text-blue-800/80 mt-1 leading-relaxed">
                            Siapkan bank soal, atur kelas lokal, atau ekspor rekap nilai peserta.
                        </p>
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-blue-200/60 flex items-center justify-between gap-2">
                    <a href="{{ route('admin.quizzes.create') }}" class="flex-1 text-center py-2 px-3 rounded-xl bg-white/90 hover:bg-white text-blue-900 text-xs font-extrabold shadow-2xs transition">
                        + Tambah Kuis
                    </a>
                    <a href="{{ route('admin.classes.index') }}" class="flex-1 text-center py-2 px-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-extrabold shadow-2xs transition">
                        Kelola Kelas
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-layouts.admin>
