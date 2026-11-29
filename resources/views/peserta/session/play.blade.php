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
            screenProctoring: config.screenProctoring || 'off',
            webcamProctoring: Boolean(config.webcamProctoring),
            screenStream: null,
            webcamStream: null,
            screenSiap: (config.screenProctoring || 'off') === 'off',
            webcamSiap: !config.webcamProctoring,
            sedangMemintaIzin: false,
            pesanGerbang: '',
            exitCaptureTimers: [],
            peekTimer: null,
            peekUntil: 0,
            screenInterval: null,
            webcamInterval: null,
            lastAutoSnapshotAt: { screen: 0, webcam: 0 },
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
            get butuhLayarPengawas() {
                if (this.screenProctoring === 'off') return false;
                const isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent || '');
                if (isMobile && this.screenProctoring === 'optional_mobile') return false;
                return this.screenProctoring === 'desktop_only' || Boolean(navigator.mediaDevices?.getDisplayMedia);
            },
            get butuhMediaPengawas() {
                return Boolean(this.butuhLayarPengawas || this.webcamProctoring);
            },
            get mediaPengawasSiap() {
                return Boolean(this.screenSiap && this.webcamSiap);
            },
            get streamLayarHidup() {
                const track = this.screenStream?.getVideoTracks?.()?.[0];
                return Boolean(track && track.readyState === 'live');
            },
            get streamWebcamHidup() {
                const track = this.webcamStream?.getVideoTracks?.()?.[0];
                return Boolean(track && track.readyState === 'live');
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
                    const sep = config.stateUrl.includes('?') ? '&' : '?';
                    const urlState = config.stateUrl + sep
                        + 'screen_ready=' + (this.streamLayarHidup ? '1' : '0')
                        + '&webcam_ready=' + (this.streamWebcamHidup ? '1' : '0');
                    hasil = await window.kuisFetch(urlState);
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
                if (hasil.data.screen_peek_active && hasil.data.screen_peek_until) {
                    this.aktifkanPeekLayar(hasil.data.screen_peek_until, hasil.data.server_now);
                } else if (this.peekTimer) {
                    this.hentikanPeekLayar();
                }
                this.offset = Date.now() - hasil.data.server_now;
                if (hasil.data.selesai) {
                    this.berhenti = true;
                    this.hentikanStreamMedia();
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
            async siapkanMediaPengawas() {
                if (this.sedangMemintaIzin) return false;
                this.sedangMemintaIzin = true;
                this.pesanGerbang = '';
                try {
                    const isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent || '');
                    if (this.screenProctoring !== 'off') {
                        if (isMobile && this.screenProctoring === 'optional_mobile') {
                            this.screenSiap = true;
                        } else if (!navigator.mediaDevices?.getDisplayMedia) {
                            if (this.screenProctoring === 'desktop_only') {
                                this.pesanGerbang = 'Sesi ini mewajibkan browser laptop/PC yang mendukung berbagi seluruh layar.';
                                return false;
                            }
                            this.screenSiap = true;
                        } else if (!this.streamLayarHidup) {
                            try {
                                const stream = await navigator.mediaDevices.getDisplayMedia({
                                    video: {
                                        displaySurface: 'monitor',
                                        frameRate: { ideal: 2, max: 5 }
                                    },
                                    audio: false,
                                    surfaceSwitching: 'exclude',
                                    selfBrowserSurface: 'include',
                                    systemAudio: 'exclude'
                                });
                                const track = stream.getVideoTracks()[0];
                                const surface = track?.getSettings?.()?.displaySurface;
                                if (this.screenProctoring === 'desktop_only' && surface && surface !== 'monitor') {
                                    stream.getTracks().forEach((t) => t.stop());
                                    this.pesanGerbang = 'Pilih tab Seluruh Layar (Entire Screen), bukan satu jendela atau satu tab.';
                                    return false;
                                }
                                track?.addEventListener('ended', () => {
                                    if (this.screenInterval) {
                                        clearInterval(this.screenInterval);
                                        this.screenInterval = null;
                                    }
                                    this.screenStream = null;
                                    this.screenSiap = false;
                                    const sesiAktif = this.state && this.state.status === 'berjalan';
                                    if (!this.berhenti) {
                                        this.pesanGerbang = 'Berbagi layar terhenti. Aktifkan kembali berbagi seluruh layar untuk melanjutkan ujian.';
                                        if (sesiAktif) {
                                            this.kirimKejadian('blur_window');
                                            this.mulaiToleransi();
                                        }
                                    }
                                });
                                this.screenStream = stream;
                                this.screenSiap = true;
                                this.mulaiJadwalLayar();
                            } catch (e) {
                                this.pesanGerbang = 'Izin berbagi seluruh layar diperlukan 1 kali di awal sebelum memulai ujian ini.';
                                return false;
                            }
                        } else {
                            this.screenSiap = true;
                        }
                    }
                    if (this.webcamProctoring && !this.streamWebcamHidup) {
                        if (navigator.mediaDevices?.getUserMedia) {
                            try {
                                this.webcamStream = await navigator.mediaDevices.getUserMedia({
                                    video: { width: { ideal: 320 }, height: { ideal: 240 }, facingMode: 'user' },
                                    audio: false
                                });
                                const camTrack = this.webcamStream.getVideoTracks()[0];
                                camTrack?.addEventListener('ended', () => {
                                    if (this.webcamInterval) {
                                        clearInterval(this.webcamInterval);
                                        this.webcamInterval = null;
                                    }
                                    this.webcamStream = null;
                                    this.webcamSiap = false;
                                });
                                this.webcamSiap = true;
                                this.mulaiJadwalWebcam();
                            } catch (e) {
                                this.pesanGerbang = 'Izin kamera diperlukan 1 kali di awal untuk sesi ujian ini.';
                                return false;
                            }
                        } else {
                            this.webcamSiap = true;
                        }
                    } else if (this.webcamProctoring) {
                        this.webcamSiap = true;
                    }
                    this.muat();
                    return true;
                } finally {
                    this.sedangMemintaIzin = false;
                }
            },
            hentikanStreamMedia() {
                this.bersihkanJadwalSnapshotKeluar();
                this.hentikanPeekLayar();
                if (this.screenInterval) {
                    clearInterval(this.screenInterval);
                    this.screenInterval = null;
                }
                if (this.webcamInterval) {
                    clearInterval(this.webcamInterval);
                    this.webcamInterval = null;
                }
                this.screenStream?.getTracks().forEach((t) => t.stop());
                this.webcamStream?.getTracks().forEach((t) => t.stop());
            },
            async kirimSnapshotStream(stream, source, trigger, paksa = false) {
                if (!stream || this.berhenti || !config.snapshotUrl) return;
                if (this.state && this.state.attempt_status && this.state.attempt_status !== 'berjalan') return;
                const now = Date.now();
                const terakhir = this.lastAutoSnapshotAt[source] ?? 0;
                if (!paksa && (now - terakhir) < 7500) return;
                const track = stream.getVideoTracks()[0];
                if (!track || track.readyState !== 'live') return;
                this.lastAutoSnapshotAt[source] = now;

                try {
                    const video = document.createElement('video');
                    video.muted = true;
                    video.playsInline = true;
                    video.srcObject = stream;
                    await video.play();

                    const targetW = source === 'screen' ? 960 : 320;
                    const ratio = (video.videoHeight && video.videoWidth) ? (video.videoHeight / video.videoWidth) : 0.5625;
                    const targetH = Math.max(120, Math.round(targetW * ratio));
                    const canvas = document.createElement('canvas');
                    canvas.width = targetW;
                    canvas.height = targetH;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(video, 0, 0, targetW, targetH);
                    video.pause();
                    video.srcObject = null;

                    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/webp', 0.52));
                    if (!blob) return;

                    const formData = new FormData();
                    formData.append('image', blob, source + '.webp');
                    formData.append('capture_source', source);
                    formData.append('trigger_type', trigger);
                    if (this.state?.soal?.urutan) {
                        formData.append('question_urutan', String(this.state.soal.urutan));
                    }

                    await fetch(config.snapshotUrl, {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                        },
                        body: formData
                    });
                } catch (e) {}
            },
            jadwalkanSnapshotKeluar(trigger) {
                this.bersihkanJadwalSnapshotKeluar();
                if (this.streamLayarHidup) {
                    [1500, 11500, 21500, 31500].forEach((delayMs) => {
                        this.exitCaptureTimers.push(setTimeout(() => {
                            if (this.peringatanKeluar || document.hidden) {
                                this.kirimSnapshotStream(this.screenStream, 'screen', trigger, true);
                            }
                        }, delayMs));
                    });
                }
                if (this.streamWebcamHidup) {
                    this.exitCaptureTimers.push(setTimeout(() => {
                        this.kirimSnapshotStream(this.webcamStream, 'webcam', trigger, false);
                    }, 2000));
                }
            },
            bersihkanJadwalSnapshotKeluar() {
                this.exitCaptureTimers.forEach((id) => clearTimeout(id));
                this.exitCaptureTimers = [];
            },
            hentikanPeekLayar() {
                this.peekUntil = 0;
                if (this.peekTimer) {
                    clearInterval(this.peekTimer);
                    this.peekTimer = null;
                }
            },
            aktifkanPeekLayar(untilMs, serverNowMs) {
                const sisaMs = Number(untilMs || 0) - Number(serverNowMs || Date.now());
                if (sisaMs <= 0) {
                    this.hentikanPeekLayar();
                    return;
                }
                this.peekUntil = Date.now() + Math.min(65000, sisaMs);
                if (this.peekTimer) clearInterval(this.peekTimer);
                if (this.streamLayarHidup) {
                    this.kirimSnapshotStream(this.screenStream, 'screen', 'admin_peek', true);
                }
                if (this.streamWebcamHidup) {
                    this.kirimSnapshotStream(this.webcamStream, 'webcam', 'admin_peek', true);
                }
                let tick = 0;
                this.peekTimer = setInterval(() => {
                    tick++;
                    if (Date.now() > this.peekUntil || this.berhenti) {
                        this.hentikanPeekLayar();
                        return;
                    }
                    if (this.streamLayarHidup) {
                        this.kirimSnapshotStream(this.screenStream, 'screen', 'admin_peek', true);
                    }
                    if (this.streamWebcamHidup && (!this.streamLayarHidup || tick % 2 === 0)) {
                        this.kirimSnapshotStream(this.webcamStream, 'webcam', 'admin_peek', true);
                    }
                }, 4000);
            },
            mulaiJadwalLayar() {
                if (this.screenInterval || !this.screenStream) return;
                setTimeout(() => {
                    if (this.streamLayarHidup) {
                        this.kirimSnapshotStream(this.screenStream, 'screen', 'initial', true);
                    }
                }, 4500);
                this.screenInterval = setInterval(() => {
                    if (!this.berhenti && this.streamLayarHidup) {
                        this.kirimSnapshotStream(this.screenStream, 'screen', 'periodic', false);
                    }
                }, 120000);
            },
            mulaiJadwalWebcam() {
                if (this.webcamInterval || !this.webcamStream) return;
                setTimeout(() => {
                    if (this.streamWebcamHidup) {
                        this.kirimSnapshotStream(this.webcamStream, 'webcam', 'initial', true);
                    }
                }, 4000);
                this.webcamInterval = setInterval(() => {
                    if (!this.berhenti && this.streamWebcamHidup) {
                        this.kirimSnapshotStream(this.webcamStream, 'webcam', 'periodic', false);
                    }
                }, 90000);
            },
            async masukLayarPenuh() {
                this.pesanGerbang = '';
                if (!this.mediaPengawasSiap) {
                    const mediaOk = await this.siapkanMediaPengawas();
                    if (!mediaOk) return;
                    if (this.isFullscreen) {
                        this.sudahMulai = true;
                        this.layarPenuhAktif = true;
                        this.batalkanToleransi();
                        return;
                    }
                    if (navigator.userActivation && !navigator.userActivation.isActive) {
                        return;
                    }
                }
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
                    if (this.mediaPengawasSiap) {
                        this.batalkanToleransi();
                    }
                } catch (e) {
                    this.pesanGerbang = 'Klik tombol satu kali lagi untuk mengunci tampilan layar penuh.';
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
                    if (this.peringatanKeluar && this.mediaPengawasSiap) {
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
                this.bersihkanJadwalSnapshotKeluar();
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
                    })
                    .listen('.PesertaDimintaLayar', (data) => {
                        this.aktifkanPeekLayar(data.screen_peek_until, data.server_now);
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
                        this.jadwalkanSnapshotKeluar('blur_window');
                    }
                });

                document.addEventListener('visibilitychange', () => {
                    if (document.hidden) {
                        this.kirimKejadian('tab_hidden');
                        const sesiAktif = this.state && this.state.status === 'berjalan';
                        if (this.sudahMulai && sesiAktif && !this.berhenti && !this.memprosesPelanggaran) {
                            this.mulaiToleransi();
                            this.jadwalkanSnapshotKeluar('tab_hidden');
                        }
                    } else {
                        this.bersihkanJadwalSnapshotKeluar();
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

                if (this.isFullscreen && this.mediaPengawasSiap) {
                    this.sudahMulai = true;
                    this.layarPenuhAktif = true;
                }
            }
        });
    </script>

    <div
        id="area-serempak"
        x-data="kuisSerempak({
            sessionId: {{ $session->id }},
            stateUrl: '{{ $stateUrl }}',
            answerUrl: '{{ $answerUrl }}',
            resultUrl: '{{ $resultUrl }}',
            snapshotUrl: '{{ route('peserta.attempt.snapshot', $attempt) }}',
            dashboardUrl: '{{ route('peserta.dashboard') }}',
            tutupUrlPesan: '{{ route('peserta.pesan.tutup', ['message' => '__ID__']) }}',
            channel: '{{ $channel }}',
            durasiPeringatan: {{ $session->durasiPeringatan() }},
            clipboardPolicy: @js($session->clipboard_policy ?? 'monitor'),
            screenProctoring: @js($session->screen_proctoring ?? 'off'),
            webcamProctoring: @js((bool) $session->webcam_proctoring),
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

        {{-- Gate Modal: Izin Pengawas 1x di Awal & Masuk Layar Penuh --}}
        <div
            x-show="!sudahMulai || ((!mediaPengawasSiap || !layarPenuhAktif) && !peringatanKeluar && !memprosesPelanggaran)"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center bg-ink/80 p-4 backdrop-blur-sm"
        >
            <div class="card w-full max-w-lg border-2 border-brand bg-page p-6 text-center shadow-2xl sm:p-8 space-y-5">
                <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-brand-soft text-brand-deep">
                    <x-icon name="maximize" :size="32" />
                </div>
                <h2 class="text-2xl font-bold text-ink sm:text-3xl" x-text="butuhMediaPengawas ? 'Persiapan Pengawasan & Layar Penuh' : 'Mode Layar Penuh Wajib'">Mode Layar Penuh Wajib</h2>
                <p class="text-base leading-relaxed text-ink-muted">
                    <span x-show="!butuhMediaPengawas">
                        Untuk menjaga kejujuran ujian, kuis ini wajib dikerjakan dalam mode <strong>Layar Penuh</strong>.
                    </span>
                    <span x-show="butuhMediaPengawas" x-cloak>
                        Izin media pengawas <strong>hanya diminta 1 kali di awal sesi ini</strong>. Selama Anda tidak menutup berbagi layar atau memuat ulang halaman, sesi berjalan tanpa popup izin lagi.
                    </span>
                </p>

                <template x-if="butuhMediaPengawas">
                    <ul class="space-y-2 rounded-2xl border border-outline bg-surface p-4 text-left text-sm">
                        <template x-if="webcamProctoring">
                            <li class="flex items-center justify-between gap-2">
                                <span class="font-semibold text-ink">1. Izin Kamera Pengawas</span>
                                <span class="pill text-xs font-bold" :class="webcamSiap ? 'pill-leaf' : 'pill-sun'" x-text="webcamSiap ? 'Siap' : 'Diminta 1x di awal'"></span>
                            </li>
                        </template>
                        <template x-if="butuhLayarPengawas">
                            <li class="flex items-center justify-between gap-2">
                                <div>
                                    <span class="block font-semibold text-ink" x-text="webcamProctoring ? '2. Izin Berbagi Seluruh Layar' : '1. Izin Berbagi Seluruh Layar'"></span>
                                    <span class="block text-xs text-ink-muted">Pilih tab Entire Screen / Seluruh Layar lalu tekan Share.</span>
                                </div>
                                <span class="pill text-xs font-bold shrink-0" :class="screenSiap ? 'pill-leaf' : 'pill-sun'" x-text="screenSiap ? 'Siap' : 'Diminta 1x di awal'"></span>
                            </li>
                        </template>
                        <li class="flex items-center justify-between gap-2 border-t border-outline pt-2">
                            <span class="font-semibold text-ink">Mode Layar Penuh</span>
                            <span class="pill text-xs font-bold" :class="layarPenuhAktif ? 'pill-leaf' : 'pill-neutral'" x-text="layarPenuhAktif ? 'Aktif' : 'Langkah akhir'"></span>
                        </li>
                    </ul>
                </template>

                <p x-show="pesanGerbang" x-cloak class="rounded-xl border border-coral bg-coral-soft px-4 py-2.5 text-sm font-semibold text-coral-deep" x-text="pesanGerbang"></p>

                <button
                    type="button"
                    class="btn btn-primary btn-anak w-full py-3 text-lg font-bold shadow-md"
                    x-bind:disabled="sedangMemintaIzin"
                    x-on:click="masukLayarPenuh()"
                >
                    <span x-text="sedangMemintaIzin ? 'Menunggu izin browser...' : (butuhMediaPengawas && !mediaPengawasSiap ? 'Izinkan Akses Pengawas (1x di Awal)' : (butuhMediaPengawas ? 'Izin Siap · Masuk Layar Penuh & Mulai' : 'Aktifkan Layar Penuh & Mulai'))">Aktifkan Layar Penuh &amp; Mulai</span>
                </button>
            </div>
        </div>

        {{-- Warning Modal: Peringatan Keluar Layar Penuh / Stop Sharing (Countdown Toleransi) --}}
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
                        <h2 id="judul-peringatan-serempak" class="mt-2 text-2xl font-bold text-ink sm:text-3xl" x-text="!mediaPengawasSiap ? 'Berbagi Layar / Kamera Terhenti!' : 'Anda Keluar Dari Layar Penuh!'">Anda Keluar Dari Layar Penuh!</h2>
                    </div>
                    <p class="text-base leading-relaxed text-ink-muted" x-text="!mediaPengawasSiap ? 'Sistem mendeteksi berbagi layar atau kamera pengawas dimatikan. Aktifkan kembali sekarang agar ujian dapat dilanjutkan.' : 'Sistem mendeteksi Anda keluar dari mode layar penuh atau berpindah jendela/tab. Kembali ke ujian sekarang untuk melanjutkan.'">
                        Sistem mendeteksi Anda keluar dari mode layar penuh atau berpindah jendela/tab. Kembali ke ujian sekarang untuk melanjutkan.
                    </p>
                    <p x-show="pesanGerbang" x-cloak class="rounded-xl border border-coral bg-coral-soft px-4 py-2 text-sm font-semibold text-coral-deep" x-text="pesanGerbang"></p>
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
                        x-bind:disabled="sedangMemintaIzin"
                        x-on:click="masukLayarPenuh()"
                    >
                        <span x-text="sedangMemintaIzin ? 'Menunggu izin browser...' : (!mediaPengawasSiap ? 'Aktifkan Kembali Pengawas & Lanjut' : 'Kembali ke Ujian')">Kembali ke Ujian</span>
                    </button>
                    <p class="mt-2 text-sm text-ink-muted">Tombol ini tetap tersedia. Aktifkan kembali layar penuh untuk menutup peringatan.</p>
                </div>
            </div>
        </div>
    </div>
</x-layouts.peserta>
