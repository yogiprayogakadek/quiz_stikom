<x-layouts.peserta :judul="$session->nama" :keterangan="'Mode Serempak · '.$session->quiz->judul" :fokus="true">
    <script>
        window.kuisSerempak = (config) => ({
            state: null,
            memuat: true,
            error: '',
            menyimpan: false,
            pesan: '',
            peringatan: '',
            jumlahKejadian: 0,
            sisa: 0,
            target: 0,
            offset: 0,
            berhenti: false,
            kejadianTerakhir: {},
            keluarSejak: 0,
            sudahMulai: false,
            layarPenuhAktif: false,
            peringatanKeluar: false,
            durasiPeringatan: config.durasiPeringatan ?? 30,
            sisaToleransi: config.durasiPeringatan ?? 30,
            timerToleransi: null,
            memprosesPelanggaran: false,
            pengumpulanPaksa: false,
            pesanPengumpulanPaksa: '',
            clipboardToast: '',
            clipboardToastBlocked: false,
            clipboardToastTimer: null,
            pesanMasuk: @js($pesanAwal ?? []),
            clipboardPolicy: config.clipboardPolicy,
            audioCtx: null,
            terakhirBipDetik: null,
            isOnline: navigator.onLine ?? true,
            storageKey: 'kuis_serempak_' + config.sessionId,
            antreanOffline: [],
            sedangSinkron: false,
            polling: null,
            get isFullscreen() {
                return Boolean(
                    document.fullscreenElement ||
                    document.webkitFullscreenElement ||
                    document.mozFullScreenElement ||
                    document.msFullscreenElement
                );
            },
            init() {
                this.polling = window.mulaiPolling(() => this.muat(), { interval: 5000 });
                this.polling.start();
                this.muatAntreanLokal();
                this.pasangDeteksiKoneksi();
                setInterval(() => this.hitung(), 250);
                this.pasangEcho();
                this.pasangPengawas();

                const bukaAudio = () => {
                    try {
                        const AudioCtxClass = window.AudioContext || window.webkitAudioContext;
                        if (AudioCtxClass && !this.audioCtx) {
                            this.audioCtx = new AudioCtxClass();
                        }
                        if (this.audioCtx && this.audioCtx.state === 'suspended') {
                            this.audioCtx.resume();
                        }
                    } catch (e) {}
                    window.removeEventListener('click', bukaAudio);
                    window.removeEventListener('keydown', bukaAudio);
                };
                window.addEventListener('click', bukaAudio, { passive: true });
                window.addEventListener('keydown', bukaAudio, { passive: true });
            },
            bunyikanAlert(frekuensi = 660, durasi = 0.12) {
                try {
                    const AudioCtxClass = window.AudioContext || window.webkitAudioContext;
                    if (!AudioCtxClass) return;
                    if (!this.audioCtx) this.audioCtx = new AudioCtxClass();
                    if (this.audioCtx.state === 'suspended') this.audioCtx.resume();

                    const now = this.audioCtx.currentTime;
                    const osc = this.audioCtx.createOscillator();
                    const gain = this.audioCtx.createGain();
                    osc.type = 'sine';
                    osc.frequency.setValueAtTime(frekuensi, now);
                    gain.gain.setValueAtTime(0.2, now);
                    gain.gain.exponentialRampToValueAtTime(0.001, now + durasi);
                    osc.connect(gain);
                    gain.connect(this.audioCtx.destination);
                    osc.start(now);
                    osc.stop(now + durasi);
                } catch (e) {}
            },
            async muat() {
                let hasil;
                try {
                    hasil = await window.kuisFetch(config.stateUrl);
                } catch (e) {
                    this.memuat = false;
                    this.error = 'Koneksi terputus. Mencoba memuat status kembali...';
                    return false;
                }
                this.memuat = false;
                if (!hasil.ok || !hasil.data) {
                    if (hasil.status === 404 || hasil.status === 403) {
                        this.berhenti = true;
                        this.batalkanToleransi();
                        window.location.href = config.dashboardUrl + '?dikeluarkan=1';
                        return;
                    }
                    this.error = 'Gagal memuat status sesi. Mencoba lagi sebentar.';
                    return false;
                }
                this.error = '';
                this.state = hasil.data;
                this.gabungPesan(hasil.data.pesan_pengajar ?? []);
                this.offset = Date.now() - hasil.data.server_now;
                if (hasil.data.selesai) {
                    this.berhenti = true;
                    this.batalkanToleransi();
                    if (hasil.data.forced_logout) {
                        this.tampilkanPengumpulanPaksa(hasil.data);
                    } else {
                        window.location.href = hasil.data.result_url || config.resultUrl;
                    }
                    return;
                }
                if (hasil.data.proctoring_action && hasil.data.proctoring_action !== 'none') {
                    this.batalkanToleransi();
                    this.pesan = hasil.data.proctoring_action === 'reduce_time'
                        ? 'Waktu ujian dikurangi karena pelanggaran.'
                        : 'Pelanggaran tercatat. Anda dapat melanjutkan ujian.';
                }
                this.target = hasil.data.fase === 'jeda'
                    ? (hasil.data.ends_at ?? 0) + ((hasil.data.jeda_detik ?? 0) * 1000)
                    : (hasil.data.ends_at ?? 0);

                if (this.state.soal && !this.state.soal.jawaban_option_id) {
                    try {
                        const savedOpsi = localStorage.getItem(this.storageKey + '_q_' + this.state.soal.id);
                        if (savedOpsi) {
                            this.state.soal.jawaban_option_id = parseInt(savedOpsi, 10);
                        }
                    } catch (e) {}
                }

                this.hitung();
                return true;
            },
            hitung() {
                if (!this.target) {
                    this.sisa = 0;
                    return;
                }
                this.sisa = Math.max(0, Math.round((this.target - (Date.now() - this.offset)) / 1000));

                // Audio alert hitungan mundur kritis (5, 4, 3, 2, 1) saat fase soal
                if (this.state?.fase === 'soal_terbuka' && this.sisa <= 5 && this.sisa > 0) {
                    if (this.terakhirBipDetik !== this.sisa) {
                        this.terakhirBipDetik = this.sisa;
                        this.bunyikanAlert(this.sisa <= 2 ? 880 : 660, 0.12);
                    }
                }
            },
            format(n) {
                const menit = Math.floor(n / 60);
                const detik = n % 60;
                return menit + ':' + String(detik).padStart(2, '0');
            },
            muatAntreanLokal() {
                try {
                    const raw = localStorage.getItem(this.storageKey + '_antrean');
                    if (raw) {
                        this.antreanOffline = JSON.parse(raw);
                    }
                } catch (e) {
                    this.antreanOffline = [];
                }
                if (navigator.onLine && this.antreanOffline.length > 0) {
                    setTimeout(() => this.prosesAntrean(), Math.random() * 2000);
                }
            },
            simpanAntreanKeStorage() {
                try {
                    if (this.antreanOffline.length === 0) {
                        localStorage.removeItem(this.storageKey + '_antrean');
                    } else {
                        localStorage.setItem(this.storageKey + '_antrean', JSON.stringify(this.antreanOffline));
                    }
                } catch (e) {}
            },
            pasangDeteksiKoneksi() {
                window.addEventListener('online', () => {
                    this.isOnline = true;
                    setTimeout(() => this.prosesAntrean(), Math.random() * 2000);
                });
                window.addEventListener('offline', () => {
                    this.isOnline = false;
                });
            },
            async prosesAntrean() {
                if (this.sedangSinkron || !navigator.onLine || this.antreanOffline.length === 0) {
                    return;
                }
                this.sedangSinkron = true;
                const sisa = [];
                for (const item of this.antreanOffline) {
                    try {
                        const body = { question_id: item.question_id };
                        if (item.option_ids) body.option_ids = item.option_ids;
                        else if (item.jawaban_teks !== undefined) body.jawaban_teks = item.jawaban_teks;
                        else body.option_id = item.option_id;
                        const res = await window.kuisFetch(config.answerUrl, {
                            method: 'POST',
                            body,
                            progress: false
                        });
                        if (!res.ok) {
                            sisa.push(item);
                        }
                    } catch (err) {
                        sisa.push(item);
                    }
                    await new Promise((resolve) => setTimeout(resolve, 750 + Math.random() * 500));
                }
                this.antreanOffline = sisa;
                this.simpanAntreanKeStorage();
                this.sedangSinkron = false;
            },
            opsiMultiSerempak(opsiId) {
                return (this.state?.soal?.jawaban_option_ids ?? []).includes(opsiId);
            },
            async toggleMultiSerempak(opsi) {
                if (!this.state?.soal || this.menyimpan || this.berhenti) return;
                const set = new Set(this.state.soal.jawaban_option_ids ?? []);
                if (set.has(opsi.id)) set.delete(opsi.id);
                else set.add(opsi.id);
                const ids = Array.from(set);
                this.state.soal.jawaban_option_ids = ids;
                if (ids.length === 0) return;

                this.menyimpan = true;
                this.pesan = '';
                const qId = this.state.soal.id;
                try {
                    const hasil = await window.kuisFetch(config.answerUrl, {
                        method: 'POST',
                        body: { question_id: qId, option_ids: ids },
                        progress: false
                    });
                    this.menyimpan = false;
                    if (hasil.ok) {
                        this.state.sudah_menjawab = hasil.data.sudah_menjawab;
                        return;
                    }
                    this.pesan = hasil.data?.message ?? 'Jawaban gagal dikirim.';
                } catch (e) {
                    this.menyimpan = false;
                    this.antreanOffline = this.antreanOffline.filter((i) => i.question_id !== qId);
                    this.antreanOffline.push({ question_id: qId, option_ids: ids });
                    this.simpanAntreanKeStorage();
                }
            },
            async jawabIsianSerempak() {
                if (!this.state?.soal || this.menyimpan || this.berhenti) return;
                const teks = String(this.state.soal.jawaban_teks ?? '').trim();
                if (!teks) {
                    this.pesan = 'Ketik jawaban singkat terlebih dahulu.';
                    return;
                }
                this.menyimpan = true;
                this.pesan = '';
                const qId = this.state.soal.id;
                try {
                    const hasil = await window.kuisFetch(config.answerUrl, {
                        method: 'POST',
                        body: { question_id: qId, jawaban_teks: teks },
                        progress: false
                    });
                    this.menyimpan = false;
                    if (hasil.ok) {
                        this.state.soal.jawaban_teks = hasil.data.jawaban_teks ?? teks;
                        this.state.soal.isian_tersimpan = true;
                        this.state.sudah_menjawab = hasil.data.sudah_menjawab;
                        return;
                    }
                    this.pesan = hasil.data?.message ?? 'Jawaban gagal dikirim.';
                } catch (e) {
                    this.menyimpan = false;
                    this.antreanOffline = this.antreanOffline.filter((i) => i.question_id !== qId);
                    this.antreanOffline.push({ question_id: qId, jawaban_teks: teks });
                    this.simpanAntreanKeStorage();
                }
            },
            async jawab(opsi) {
                if (!this.state?.soal || this.menyimpan || this.berhenti) {
                    return;
                }
                this.menyimpan = true;
                this.pesan = '';
                const qId = this.state.soal.id;
                this.state.soal.jawaban_option_id = opsi.id;
                try {
                    localStorage.setItem(this.storageKey + '_q_' + qId, String(opsi.id));
                } catch (e) {}

                if (!navigator.onLine) {
                    this.isOnline = false;
                    this.menyimpan = false;
                    this.antreanOffline = this.antreanOffline.filter(item => item.question_id !== qId);
                    this.antreanOffline.push({ question_id: qId, option_id: opsi.id });
                    this.simpanAntreanKeStorage();
                    this.pesan = 'Mode offline: Jawaban disimpan di perangkat Anda.';
                    return;
                }

                try {
                    const hasil = await window.kuisFetch(config.answerUrl, {
                        method: 'POST',
                        body: { question_id: qId, option_id: opsi.id },
                        progress: false
                    });
                    this.menyimpan = false;
                    if (hasil.ok) {
                        this.state.soal.jawaban_option_id = opsi.id;
                        this.state.sudah_menjawab = hasil.data.sudah_menjawab;
                        this.antreanOffline = this.antreanOffline.filter(item => item.question_id !== qId);
                        this.simpanAntreanKeStorage();
                        return;
                    }
                    this.pesan = hasil.data?.message ?? 'Jawaban gagal dikirim. Coba lagi.';
                } catch (e) {
                    this.menyimpan = false;
                    this.isOnline = false;
                    this.antreanOffline = this.antreanOffline.filter(item => item.question_id !== qId);
                    this.antreanOffline.push({ question_id: qId, option_id: opsi.id });
                    this.simpanAntreanKeStorage();
                    this.pesan = 'Koneksi terputus: Jawaban tersimpan di perangkat.';
                }
            },
            async masukLayarPenuh() {
                const el = document.documentElement;
                try {
                    if (el.requestFullscreen) {
                        await el.requestFullscreen();
                    } else if (el.webkitRequestFullscreen) {
                        await el.webkitRequestFullscreen();
                    } else if (el.mozRequestFullScreen) {
                        await el.mozRequestFullScreen();
                    } else if (el.msRequestFullscreen) {
                        await el.msRequestFullscreen();
                    }
                    this.sudahMulai = true;
                    this.layarPenuhAktif = true;
                    this.batalkanToleransi();
                } catch (e) {
                    this.pesan = 'Mode layar penuh tidak diizinkan oleh browser Anda.';
                }
            },
            cekStatusLayarPenuh() {
                const aktif = this.isFullscreen;
                this.layarPenuhAktif = aktif;

                if (!aktif) {
                    const sesiAktif = this.state && this.state.status === 'berjalan';
                    if (this.sudahMulai && sesiAktif && !this.berhenti && !this.memprosesPelanggaran) {
                        this.kirimKejadian('fullscreen_exit');
                        this.mulaiToleransi();
                    }
                } else {
                    if (this.peringatanKeluar) {
                        this.batalkanToleransi();
                    }
                }
            },
            mulaiToleransi() {
                if (this.timerToleransi || this.berhenti || this.memprosesPelanggaran) {
                    return;
                }
                this.peringatanKeluar = true;
                this.sisaToleransi = this.durasiPeringatan;
                if (! this.keluarSejak) {
                    this.keluarSejak = Date.now();
                }
                this.timerToleransi = setInterval(() => {
                    this.sisaToleransi--;
                    if (this.sisaToleransi <= 0) {
                        this.eksekusiPelanggaran();
                    }
                }, 1000);
            },
            batalkanToleransi() {
                if (this.keluarSejak) {
                    const detik = Math.round((Date.now() - this.keluarSejak) / 1000);
                    this.keluarSejak = 0;

                    if (detik > 0 && ! this.berhenti && ! this.memprosesPelanggaran) {
                        window.kuisFetch(config.eventUrl, {
                            method: 'POST',
                            body: { tipe: 'kembali', durasi_detik: detik },
                            progress: false
                        });
                    }
                }

                if (this.timerToleransi) {
                    clearInterval(this.timerToleransi);
                    this.timerToleransi = null;
                }

                this.peringatanKeluar = false;
                this.sisaToleransi = this.durasiPeringatan;
            },
            async eksekusiPelanggaran() {
                if (this.memprosesPelanggaran || this.berhenti) {
                    return;
                }

                this.memprosesPelanggaran = true;
                this.keluarSejak = 0;

                if (this.timerToleransi) {
                    clearInterval(this.timerToleransi);
                    this.timerToleransi = null;
                }

                await Promise.race([
                    this.prosesAntrean(),
                    new Promise((resolve) => setTimeout(resolve, 1500))
                ]);

                let hasil;
                try {
                    hasil = await window.kuisFetch(config.pelanggaranUrl, {
                        method: 'POST',
                        body: {},
                        progress: false
                    });
                } catch (e) {
                    this.memprosesPelanggaran = false;
                    this.pesan = 'Koneksi terputus. Tekan Kembali ke Ujian untuk melanjutkan.';
                    return;
                }

                this.memprosesPelanggaran = false;

                if (hasil.data?.final) {
                    this.berhenti = true;
                    this.tampilkanPengumpulanPaksa(hasil.data);
                    return;
                }

                this.sisaToleransi = 0;
                this.pesan = hasil.data?.message ?? 'Pelanggaran tercatat. Tekan Kembali ke Ujian untuk melanjutkan.';
            },
            tampilkanPengumpulanPaksa(data) {
                this.pengumpulanPaksa = true;
                this.pesanPengumpulanPaksa = data?.message ?? 'Pekerjaan dikumpulkan paksa. Anda akan keluar dari sistem.';
                setTimeout(() => {
                    window.location.href = data?.redirect_url || config.dashboardUrl;
                }, 3000);
            },
            tampilkanClipboardToast(pesan, blocked = false) {
                this.clipboardToast = pesan;
                this.clipboardToastBlocked = blocked;
                if (this.clipboardToastTimer) clearTimeout(this.clipboardToastTimer);
                this.clipboardToastTimer = setTimeout(() => {
                    this.clipboardToast = '';
                }, 4000);
            },
            gabungPesan(daftar) {
                if (!Array.isArray(daftar)) return;
                for (const pesan of daftar) {
                    if (!this.pesanMasuk.some((item) => item.id === pesan.id)) this.pesanMasuk.push(pesan);
                }
            },
            async tutupPesan(id) {
                this.pesanMasuk = this.pesanMasuk.filter((item) => item.id !== id);
                try {
                    await window.kuisFetch(config.tutupUrlPesan.replace('__ID__', id), { method: 'POST', progress: false });
                } catch (e) {}
            },
            pasangEcho() {
                const echo = window.buatEcho();
                if (!echo) {
                    return;
                }
                echo.private(config.channel)
                    .listen('.SoalDibuka', () => this.polling?.now())
                    .listen('.SoalDitutup', () => this.polling?.now())
                    .listen('.SesiSelesai', () => {
                        this.berhenti = true;
                        this.batalkanToleransi();
                        window.location.href = config.resultUrl;
                    });

                echo.channel('quiz-sessions')
                    .listen('.SesiStatusUpdated', (data) => {
                        if (data.session_id === {{ $session->id }} && data.action === 'pembahasan_updated') {
                            this.polling?.now();
                        }
                    });

                // Notifikasi instan untuk aksi personal admin
                const userChannel = 'session-user.' + {{ $session->id }} + '.' + {{ auth()->id() }};
                echo.channel(userChannel)
                    .listen('.PesertaDikeluarkan', (data) => {
                        this.berhenti = true;
                        this.batalkanToleransi();
                        alert(data.pesan || 'Kamu telah dikeluarkan dari sesi oleh pengajar.');
                        window.location.href = '{{ route("peserta.dashboard", ["dikeluarkan" => 1]) }}';
                    })
                    .listen('.PesertaDipaksaKumpul', (data) => {
                        this.berhenti = true;
                        this.batalkanToleransi();
                        alert(data.pesan || 'Pekerjaanmu telah dikumpulkan oleh pengajar.');
                        window.location.href = config.resultUrl;
                    })
                    .listen('.PesanPengajar', (data) => {
                        this.gabungPesan([data]);
                        this.bunyikanAlert(640, 0.15);
                    });
            },
            kirimKejadian(tipe) {
                if (this.berhenti) {
                    return;
                }
                const sekarang = Date.now();
                if (this.kejadianTerakhir[tipe] && sekarang - this.kejadianTerakhir[tipe] < 2000) {
                    return;
                }
                this.kejadianTerakhir[tipe] = sekarang;
                window.kuisFetch(config.eventUrl, {
                    method: 'POST',
                    body: { tipe },
                    progress: false
                }).then((hasil) => {
                    if (hasil.ok) {
                        this.jumlahKejadian = hasil.data.jumlah;
                        if (!['copy_attempt', 'paste_attempt'].includes(tipe)) {
                            this.peringatan = 'Aktivitas ini tercatat: ' + this.labelKejadian(tipe) + '. Tetap fokus pada soal.';
                        }
                    }
                });
            },
            labelKejadian(tipe) {
                return {
                    blur_window: 'jendela kuis ditinggalkan',
                    tab_hidden: 'tab kuis disembunyikan',
                    fullscreen_exit: 'keluar dari layar penuh',
                    fullscreen_exit_timeout: 'toleransi keluar layar penuh habis',
                    copy_attempt: 'upaya menyalin soal',
                    paste_attempt: 'paste teks ke jawaban'
                }[tipe] ?? tipe;
            },
            pasangPengawas() {
                const fsEvents = ['fullscreenchange', 'webkitfullscreenchange', 'mozfullscreenchange', 'MSFullscreenChange'];
                fsEvents.forEach((ev) => {
                    document.addEventListener(ev, () => this.cekStatusLayarPenuh());
                });

                window.addEventListener('blur', () => {
                    this.kirimKejadian('blur_window');
                    const sesiAktif = this.state && this.state.status === 'berjalan';
                    if (this.sudahMulai && sesiAktif && !this.berhenti && !this.memprosesPelanggaran) {
                        this.mulaiToleransi();
                    }
                });

                document.addEventListener('visibilitychange', () => {
                    if (document.hidden) {
                        this.kirimKejadian('tab_hidden');
                        const sesiAktif = this.state && this.state.status === 'berjalan';
                        if (this.sudahMulai && sesiAktif && !this.berhenti && !this.memprosesPelanggaran) {
                            this.mulaiToleransi();
                        }
                    }
                });

                window.addEventListener('beforeunload', (e) => {
                    if (!this.berhenti) {
                        e.preventDefault();
                        e.returnValue = '';
                    }
                });

                document.addEventListener('copy', (event) => {
                    const target = event.target instanceof Element ? event.target : null;
                    if (target?.closest('textarea, input, [contenteditable="true"]')) return;

                    const anchor = window.getSelection()?.anchorNode;
                    const element = anchor instanceof Element ? anchor : anchor?.parentElement;
                    if (!element?.closest('[data-protected-question]')) return;

                    if (config.clipboardPolicy === 'allow') {
                        this.tampilkanClipboardToast('Teks soal disalin. Sesi ini mengizinkan copy.');
                        return;
                    }

                    event.preventDefault();
                    const blocked = config.clipboardPolicy === 'block';
                    this.tampilkanClipboardToast(
                        blocked
                            ? 'Copy soal diblokir dan dihitung sebagai pelanggaran.'
                            : 'Copy soal diblokir dan dicatat tanpa menambah pelanggaran.',
                        blocked
                    );
                    this.kirimKejadian('copy_attempt');
                    if (blocked) this.mulaiToleransi();
                });

                if (this.isFullscreen) {
                    this.sudahMulai = true;
                    this.layarPenuhAktif = true;
                }
            }
        });
    </script>

    <div
        id="area-serempak"
        x-data="kuisSerempak({
            stateUrl: '{{ $stateUrl }}',
            answerUrl: '{{ $answerUrl }}',
            resultUrl: '{{ $resultUrl }}',
            dashboardUrl: '{{ route('peserta.dashboard') }}',
            tutupUrlPesan: '{{ route('peserta.pesan.tutup', ['message' => '__ID__']) }}',
            channel: '{{ $channel }}',
            durasiPeringatan: {{ $session->durasiPeringatan() }},
            clipboardPolicy: @js($session->clipboard_policy ?? 'monitor'),
            eventUrl: '{{ route('peserta.attempt.events', $attempt) }}',
            pelanggaranUrl: '{{ route('peserta.session.pelanggaran', $session) }}'
        })"
        class="space-y-5"
        x-bind:data-clipboard-policy="clipboardPolicy"
        x-on:kuis-code-copy-attempt.window="
            const blocked = $event.detail.policy === 'block';
            tampilkanClipboardToast(blocked ? 'Copy kode diblokir dan dihitung sebagai pelanggaran.' : 'Copy kode diblokir dan dicatat tanpa menambah pelanggaran.', blocked);
            kirimKejadian('copy_attempt');
            if (blocked) mulaiToleransi();
        "
    >
        @if ($session->examTools() !== [])
            <div class="mx-auto flex max-w-4xl justify-end">
                <x-exam-tools :tools="$session->examTools()" />
            </div>
        @endif

        <div x-show="error" x-cloak class="mx-auto max-w-4xl alert alert-error flex items-center justify-between gap-3" role="alert">
            <p x-text="error"></p>
            <button type="button" class="btn btn-secondary min-h-11" x-on:click="muat()">Coba lagi</button>
        </div>

        <div x-show="peringatan" x-cloak class="mx-auto max-w-4xl alert alert-warning flex items-start justify-between gap-3">
            <p x-text="peringatan"></p>
            <button type="button" class="font-bold underline" x-on:click="peringatan = ''">Tutup</button>
        </div>

        <div x-show="pesan" x-cloak class="mx-auto max-w-4xl alert alert-error" role="alert">
            <p x-text="pesan"></p>
        </div>

        <template x-if="memuat && !state">
            <div class="mx-auto max-w-4xl card text-center">
                <p class="text-lg text-ink-muted">Memuat status sesi...</p>
            </div>
        </template>

        <template x-if="state && state.status === 'lobby'">
            <section class="mx-auto max-w-4xl card text-center">
                <span class="pill pill-brand">Lobby</span>
                <h2 class="mt-4 text-3xl">Menunggu admin memulai</h2>
                <p class="mt-2 text-lg text-ink-muted">Anda sudah masuk. Soal pertama akan terbuka otomatis saat sesi dimulai.</p>
                <p class="display-number mt-5 text-6xl" x-text="state.total_peserta"></p>
                <p class="text-base text-ink-muted">peserta sudah bergabung</p>

                <template x-if="state.peserta && state.peserta.length">
                    <ul class="mx-auto mt-4 flex max-w-lg flex-wrap justify-center gap-2">
                        <template x-for="nama in state.peserta" :key="nama">
                            <li class="pill pill-neutral" x-text="nama"></li>
                        </template>
                    </ul>
                </template>
            </section>
        </template>

        <template x-if="state && state.status === 'berjalan' && state.fase === 'soal_terbuka' && state.soal">
            <section class="space-y-5">
                <div class="exam-bar -mx-4 px-4 py-3 sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8 xl:-mx-10 xl:px-10">
                    <div class="mx-auto flex max-w-4xl flex-col gap-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate text-xs font-bold text-ink-muted max-w-[15rem] sm:max-w-md">{{ $session->nama }} · {{ $session->quiz->judul }}</p>
                                <div class="flex items-baseline gap-2">
                                    <p class="text-sm font-bold text-ink-muted">Soal</p>
                                    <p class="font-display text-2xl font-bold text-ink">
                                        <span x-text="state.soal.urutan"></span><span class="text-ink-muted"> / </span><span x-text="state.soal.total_soal"></span>
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <span x-show="sisa <= 5 && sisa > 0" class="inline-flex h-2 w-2 rounded-full bg-rose-500 animate-pulse" aria-hidden="true"></span>
                                        <p class="text-xs font-bold text-ink-muted" x-text="sisa <= 5 && sisa > 0 ? 'Waktu Kritis' : 'Sisa waktu'">Sisa waktu</p>
                                    </div>
                                    <p
                                        class="timer text-2xl font-bold transition-all duration-200"
                                        x-bind:class="{
                                            'text-rose-600 animate-pulse scale-105 font-extrabold': sisa <= 5,
                                            'text-amber-600 font-bold': sisa > 5 && sisa <= 10,
                                            'text-ink': sisa > 10
                                        }"
                                        x-text="format(sisa)"
                                    >0:00</p>
                                </div>
                                <button
                                    type="button"
                                    class="btn btn-secondary min-h-11 min-w-11 px-3"
                                    x-on:click="masukLayarPenuh()"
                                    x-bind:disabled="isFullscreen"
                                    aria-label="Masuk layar penuh"
                                    title="Masuk layar penuh"
                                >
                                    <x-icon name="maximize" :size="20" />
                                </button>
                            </div>
                        </div>

                        <div class="exam-progress" role="progressbar" aria-label="Progres soal" aria-valuemin="0" aria-valuemax="100" x-bind:aria-valuenow="state.soal.total_soal ? Math.round(state.soal.urutan / state.soal.total_soal * 100) : 0">
                            <span x-bind:style="'width: ' + (state.soal.total_soal ? Math.round(state.soal.urutan / state.soal.total_soal * 100) : 0) + '%'"></span>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-ink-muted" x-text="state.sudah_menjawab + ' dari ' + state.total_peserta + ' peserta sudah menjawab'"></span>
                                <template x-if="!isOnline">
                                    <span class="pill pill-coral text-xs">Offline</span>
                                </template>
                                <template x-if="antreanOffline.length > 0">
                                    <span class="pill pill-sun text-xs" x-text="antreanOffline.length + ' di perangkat'"></span>
                                </template>
                            </div>
                            <span class="exam-status" aria-live="polite" x-text="sedangSinkron ? 'Menyinkronkan...' : (menyimpan ? 'Mengirim jawaban...' : (state.soal.jawaban_option_id || (state.soal.jawaban_option_ids && state.soal.jawaban_option_ids.length) || state.soal.isian_tersimpan ? 'Tersimpan' : ''))"></span>
                        </div>
                    </div>
                </div>

                <div class="mx-auto max-w-4xl card" data-protected-question>
                    <span class="pill pill-brand" x-text="state.soal.label_tipe || 'Pilihan ganda'"></span>

                    <h2 id="teks-soal-serempak" class="question-text mt-4 max-w-[72ch] whitespace-pre-line" x-text="state.soal.teks"></h2>
                    <div x-show="state.soal.content_html" x-html="state.soal.content_html" class="mt-4 space-y-4"></div>

                    <template x-if="state.soal.tipe === 'isian_singkat'">
                        <form class="mt-5 space-y-3" x-on:submit.prevent="jawabIsianSerempak()">
                            <div>
                                <label for="serempak-isian" class="label">Jawaban singkat Anda</label>
                                <div class="flex flex-col gap-3 sm:flex-row">
                                    <input
                                        id="serempak-isian"
                                        type="text"
                                        maxlength="500"
                                        autocomplete="off"
                                        class="input flex-1"
                                        x-model="state.soal.jawaban_teks"
                                        placeholder="Ketik jawaban singkat lalu tekan Kirim..."
                                        x-bind:disabled="menyimpan"
                                    >
                                    <button type="submit" class="btn btn-primary min-h-11" x-bind:disabled="menyimpan">
                                        <span x-text="menyimpan ? 'Mengirim...' : 'Kirim jawaban'"></span>
                                    </button>
                                </div>
                            </div>
                            <p x-show="state.soal.isian_tersimpan" class="text-sm font-semibold text-leaf-deep">Jawaban tersimpan. Anda masih dapat memperbaruinya sebelum waktu habis.</p>
                        </form>
                    </template>

                    <template x-if="state.soal.tipe === 'pilihan_majemuk'">
                        <div class="mt-5 space-y-3" role="group" aria-labelledby="teks-soal-serempak">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-base text-ink-muted">Pilih semua jawaban yang benar (kotak centang, bisa lebih dari satu).</p>
                                <span
                                    class="pill text-xs font-bold"
                                    x-bind:class="(state.soal.jawaban_option_ids?.length ?? 0) > 0 ? 'pill-brand' : 'pill-neutral'"
                                    x-text="(state.soal.jawaban_option_ids?.length ?? 0) + ' opsi dipilih'"
                                ></span>
                            </div>
                            <template x-for="(opsi, opsiIndex) in state.soal.opsi" :key="opsi.id">
                                <button
                                    type="button"
                                    role="checkbox"
                                    class="tile"
                                    x-bind:aria-checked="opsiMultiSerempak(opsi.id) ? 'true' : 'false'"
                                    x-bind:aria-pressed="opsiMultiSerempak(opsi.id) ? 'true' : 'false'"
                                    x-on:click="toggleMultiSerempak(opsi)"
                                    x-bind:disabled="menyimpan"
                                >
                                    <span class="tile-mark tile-mark-multi" x-text="String.fromCharCode(65 + opsiIndex)"></span>
                                    <span class="tile-text" x-text="opsi.teks"></span>
                                    <span class="tile-check" aria-hidden="true">
                                        <x-icon name="check" :size="20" />
                                    </span>
                                </button>
                            </template>
                        </div>
                    </template>

                    <template x-if="!state.soal.tipe || state.soal.tipe === 'pilihan_ganda'">
                        <div class="mt-5 space-y-3" role="group" aria-labelledby="teks-soal-serempak">
                            <p class="text-base text-ink-muted">Pilih satu jawaban paling tepat sebelum waktu soal habis.</p>
                            <template x-for="(opsi, opsiIndex) in state.soal.opsi" :key="opsi.id">
                                <button
                                    type="button"
                                    class="tile"
                                    x-bind:aria-pressed="state.soal.jawaban_option_id === opsi.id ? 'true' : 'false'"
                                    x-on:click="jawab(opsi)"
                                    x-bind:disabled="menyimpan"
                                >
                                    <span class="tile-mark" x-text="String.fromCharCode(65 + opsiIndex)"></span>
                                    <span class="tile-text" x-text="opsi.teks"></span>
                                    <span class="tile-check" aria-hidden="true">
                                        <x-icon name="check" :size="20" />
                                    </span>
                                </button>
                            </template>
                        </div>
                    </template>

                    <p class="mt-4 text-sm text-ink-muted">Jawaban masih dapat diubah selama waktu soal terbuka.</p>
                </div>
            </section>
        </template>

        <template x-if="state && state.status === 'berjalan' && state.fase === 'jeda'">
            <section class="mx-auto max-w-4xl card">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span class="pill pill-sun">Jeda</span>
                    <p class="text-base text-ink-muted">Soal berikutnya dalam <span class="timer text-lg text-ink" x-text="format(sisa)"></span> detik</p>
                </div>

                <h2 class="mt-4 text-2xl">Soal ditutup</h2>

                <template x-if="state.jeda">
                    <div class="mt-4 space-y-4">
                        <div class="flex flex-wrap items-center gap-3">
                            <span
                                class="pill"
                                x-bind:class="state.jeda.benar ? 'pill-leaf' : 'pill-coral'"
                                x-text="state.jeda.benar ? 'Jawaban Anda benar' : 'Jawaban Anda belum tepat'"
                            ></span>
                            <span class="pill pill-brand" x-text="'Poin soal: ' + state.jeda.skor_soal"></span>
                        </div>

                        <div class="rounded-2xl bg-leaf-soft p-4">
                            <p class="text-sm font-bold text-leaf-deep">Jawaban benar</p>
                            <p class="mt-1 text-lg font-bold text-ink" x-text="state.jeda.jawaban_benar || '-'"></p>
                        </div>

                        <div class="rounded-2xl bg-surface p-4">
                            <p class="text-sm font-bold text-ink-muted">Jawaban Anda</p>
                            <p class="mt-1 text-lg text-ink" x-text="state.jeda.jawaban_saya || 'Tidak dijawab'"></p>
                        </div>

                        <template x-if="state.jeda.pembahasan">
                            <div class="rounded-2xl border border-outline p-4">
                                <p class="text-sm font-bold text-ink-muted">Pembahasan</p>
                                <p class="mt-1 text-base text-ink" x-text="state.jeda.pembahasan"></p>
                            </div>
                        </template>
                    </div>
                </template>
            </section>
        </template>

        <template x-if="state && state.status === 'draft'">
            <div class="mx-auto max-w-4xl card text-center">
                <p class="text-lg text-ink-muted">Sesi belum dibuka oleh admin.</p>
            </div>
        </template>

        <form id="form-pelanggaran" method="POST" action="{{ route('peserta.session.pelanggaran', $session) }}" class="hidden">
            @csrf
        </form>

        <div class="fixed right-4 top-4 z-[85] flex w-[min(calc(100vw-2rem),24rem)] flex-col gap-3">
            <template x-for="pesan in pesanMasuk" :key="pesan.id">
                <div class="rounded-xl border-2 border-brand bg-page p-4 shadow-xl" role="status" aria-live="polite" x-cloak>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-ink-muted">Pesan pengajar <span x-text="pesan.waktu"></span></p>
                            <p class="mt-1 text-sm font-bold leading-relaxed text-ink" x-text="pesan.teks"></p>
                        </div>
                        <button type="button" class="btn btn-ghost min-h-11 px-3" x-on:click="tutupPesan(pesan.id)" x-bind:aria-label="'Tutup pesan: ' + pesan.teks">Tutup</button>
                    </div>
                </div>
            </template>

            <div
                x-show="clipboardToast"
                x-cloak
                class="rounded-xl border bg-page p-4 shadow-xl"
                x-bind:class="clipboardToastBlocked ? 'border-coral text-coral-deep' : 'border-brand text-ink'"
                role="status"
                aria-live="polite"
            >
                <div class="flex items-start justify-between gap-3">
                    <p class="text-sm font-bold leading-relaxed" x-text="clipboardToast"></p>
                    <button type="button" class="btn btn-ghost min-h-10 px-2" x-on:click="clipboardToast = ''" aria-label="Tutup notifikasi copy dan paste">Tutup</button>
                </div>
            </div>
        </div>

        <div x-show="pengumpulanPaksa" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center bg-ink/90 p-4"
            role="alertdialog" aria-modal="true" aria-labelledby="judul-pengumpulan-paksa-serempak">
            <div class="card w-full max-w-md border-2 border-coral bg-page p-6 text-center shadow-2xl sm:p-8">
                <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-coral-soft text-coral-deep">
                    <x-icon name="alert" :size="32" />
                </div>
                <h2 id="judul-pengumpulan-paksa-serempak" class="mt-5 text-2xl font-bold text-ink">Pekerjaan dikumpulkan paksa</h2>
                <p class="mt-3 text-base text-ink-muted" x-text="pesanPengumpulanPaksa"></p>
                <p class="mt-4 text-sm font-bold text-coral-deep" aria-live="assertive">Anda akan keluar dari sistem dalam beberapa detik.</p>
            </div>
        </div>

        {{-- Gate Modal: Masuk Layar Penuh --}}
        <div
            x-show="!sudahMulai || (!layarPenuhAktif && !peringatanKeluar && !memprosesPelanggaran)"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center bg-ink/80 p-4 backdrop-blur-sm"
        >
            <div class="card w-full max-w-lg border-2 border-brand bg-page p-6 text-center shadow-2xl sm:p-8 space-y-5">
                <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-brand-soft text-brand-deep">
                    <x-icon name="maximize" :size="32" />
                </div>
                <h2 class="text-2xl font-bold text-ink sm:text-3xl">Mode Layar Penuh Wajib</h2>
                <p class="text-base leading-relaxed text-ink-muted">
                    Untuk mencegah kecurangan, kuis ini wajib dikerjakan dalam mode <strong>Layar Penuh (Full Screen)</strong>.
                    Jika Anda keluar dari layar penuh atau berpindah tab/aplikasi saat kuis berjalan, sistem mencatat pelanggaran dan memberi waktu untuk kembali.
                    Saat timer peringatan habis, sistem menerapkan sanksi yang ditetapkan pengajar.
                </p>
                <button
                    type="button"
                    class="btn btn-primary btn-anak w-full py-3 text-lg font-bold shadow-md"
                    x-on:click="masukLayarPenuh()"
                >
                    Aktifkan Layar Penuh & Mulai
                </button>
            </div>
        </div>

        {{-- Warning Modal: Peringatan Keluar Layar Penuh (Countdown Toleransi) --}}
        <div
            x-show="peringatanKeluar"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center bg-ink/90 p-4 backdrop-blur-md"
            role="dialog"
            aria-modal="true"
            aria-labelledby="judul-peringatan-serempak"
        >
            <div class="card flex max-h-[92vh] w-full max-w-lg flex-col overflow-hidden border-4 border-coral-deep bg-page text-center shadow-2xl">
                <div class="space-y-5 overflow-y-auto p-6 sm:p-8">
                    <div class="mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-coral-soft text-coral-deep">
                        <x-icon name="alert" :size="40" />
                    </div>
                    <div>
                        <span class="pill pill-coral text-xs font-bold uppercase tracking-wider">Pelanggaran Terdeteksi</span>
                        <h2 id="judul-peringatan-serempak" class="mt-2 text-2xl font-bold text-ink sm:text-3xl">Anda Keluar Dari Layar Penuh!</h2>
                    </div>
                    <p class="text-base leading-relaxed text-ink-muted">
                        Sistem mendeteksi Anda keluar dari mode layar penuh atau berpindah jendela/tab. Kembali ke ujian sekarang untuk melanjutkan.
                    </p>
                    <div class="rounded-2xl border border-coral-deep/30 bg-coral-soft/60 p-4">
                        <p class="text-sm font-bold text-coral-deep" x-text="sisaToleransi > 0 ? 'Waktu untuk kembali' : 'Waktu kembali habis'">Waktu untuk kembali</p>
                        <p class="timer mt-1 text-5xl font-bold text-coral-deep" x-text="sisaToleransi + ' detik'">{{ $session->durasiPeringatan() }} detik</p>
                        <p class="mt-1 text-xs text-ink-muted">Pelanggaran sudah dicatat. Saat timer habis, sistem dapat mengurangi waktu atau mengumpulkan pekerjaan.</p>
                    </div>
                    <p x-show="memprosesPelanggaran" x-cloak class="text-sm font-bold text-coral-deep">Mencatat pelanggaran...</p>
                </div>

                <div class="border-t border-outline bg-page p-4 sm:p-5">
                    <button
                        type="button"
                        class="btn btn-primary btn-anak w-full py-3.5 text-lg font-bold shadow-lg"
                        x-on:click="masukLayarPenuh()"
                    >
                        Kembali ke Ujian
                    </button>
                    <p class="mt-2 text-sm text-ink-muted">Tombol ini tetap tersedia. Aktifkan layar penuh untuk menutup peringatan.</p>
                </div>
            </div>
        </div>
    </div>
</x-layouts.peserta>
