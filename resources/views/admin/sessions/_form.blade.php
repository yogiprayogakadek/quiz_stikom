@php
    $terkunci = $session !== null && ! $session->isDraft();
    $modeAwal = old('mode', $session?->mode ?? 'acak');
    $acakOpsi = (bool) old('acak_opsi', $session?->acak_opsi ?? true);
    $pembahasanMode = old(
        'pembahasan_mode',
        $session?->pembahasan_mode ?? ($session?->tampilkan_pembahasan ? 'terbuka' : 'tersembunyi')
    );
    $leaderboard = (bool) old('leaderboard_live', $session?->leaderboard_live ?? true);
    $maxPelanggaran = old('max_pelanggaran', $session?->max_pelanggaran);
    $durasiPeringatan = old('durasi_peringatan', $session?->durasi_peringatan ?? 30);
    $pelanggaranAction = old('pelanggaran_action', $session?->pelanggaran_action ?? 'submit');
    $clipboardPolicy = old('clipboard_policy', $session?->clipboard_policy ?? 'monitor');
    $timingMode = old('timing_mode', $session?->timing_mode ?? 'duration');
    $scheduledStart = old('scheduled_start_at', $session?->scheduled_start_at?->timezone($orgTimezone)->format('Y-m-d\TH:i'));
    $scheduledEnd = old('scheduled_end_at', $session?->scheduled_end_at?->timezone($orgTimezone)->format('Y-m-d\TH:i'));
    $kodeAksesAwal = old('kode_akses', $session?->kode_akses ?? '');
    $batasTelatAwal = old('batas_telat_menit', $session?->batas_telat_menit ?? '');
    $navigasiSekuensial = (bool) old('navigasi_sekuensial', $session?->navigasi_sekuensial ?? false);
    $timerPerSoal = (bool) old('timer_per_soal', $session?->timer_per_soal ?? false);
    $pisahKonteksSoal = (bool) old('pisah_konteks_soal', $session?->pisah_konteks_soal ?? false);
    $watermarkLayar = (bool) old('watermark_layar', $session?->watermark_layar ?? false);
    $webcamProctoring = (bool) old('webcam_proctoring', $session?->webcam_proctoring ?? false);
    $screenProctoring = old('screen_proctoring', $session?->screen_proctoring ?? 'off');
    $punyaLayarAwal = in_array($screenProctoring, ['optional_mobile', 'desktop_only'], true);
    $mediaModeAwal = $punyaLayarAwal && $webcamProctoring
        ? 'both'
        : ($punyaLayarAwal ? 'screen' : ($webcamProctoring ? 'webcam' : 'off'));
    $screenDevicePolicyAwal = $punyaLayarAwal ? $screenProctoring : 'desktop_only';
    $quizTerpilih = (string) old('quiz_id', $session?->quiz_id ?? request('quiz_id', ''));
    $quizzes->loadCount(['questions as essay_questions_count' => fn ($query) => $query->where('tipe', 'essay')]);
    $alatAwal = old('exam_tools', $session?->examTools() ?? optional($quizzes->firstWhere('id', (int) $quizTerpilih))->examTools() ?? []);
    $konfigurasiAlatKuis = $quizzes->mapWithKeys(fn ($kuis) => [(string) $kuis->id => [
        'is_trial' => (bool) $kuis->is_percobaan,
        'has_essay' => (int) ($kuis->essay_questions_count ?? 0) > 0,
        'tools' => $kuis->examTools(),
    ]])->all();
@endphp

<div
    x-data="{
        mode: @js($modeAwal),
        timingMode: @js($timingMode),
        pelanggaranAction: @js($pelanggaranAction),
        clipboardPolicy: @js($clipboardPolicy),
        maxPelanggaran: @js($maxPelanggaran ?? ''),
        durasiPeringatan: @js($durasiPeringatan),
        kodeAkses: @js($kodeAksesAwal),
        batasTelatMenit: @js($batasTelatAwal),
        navigasiSekuensial: @js($navigasiSekuensial),
        timerPerSoal: @js($timerPerSoal),
        pisahKonteksSoal: @js($pisahKonteksSoal),
        watermarkLayar: @js($watermarkLayar),
        mediaMode: @js($mediaModeAwal),
        screenDevicePolicy: @js($screenDevicePolicyAwal),
        selectedQuiz: @js($quizTerpilih),
        quizTools: @js($konfigurasiAlatKuis),
        tools: @js(array_values((array) $alatAwal)),
        pilihKuis(value) {
            this.selectedQuiz = String(value || '');
            this.tools = [...(this.quizTools[this.selectedQuiz]?.tools ?? [])];
            if (this.quizTools[this.selectedQuiz]?.has_essay && this.mode === 'serempak') {
                this.mode = 'acak';
            }
        },
        acakPin() {
            const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            let pin = '';
            for (let i = 0; i < 6; i++) {
                pin += chars[Math.floor(Math.random() * chars.length)];
            }
            this.kodeAkses = pin;
        },
        terapkanPreset(jenis) {
            if (jenis === 'latihan') {
                this.navigasiSekuensial = false;
                this.timerPerSoal = false;
                this.pisahKonteksSoal = false;
                this.watermarkLayar = false;
                this.mediaMode = 'off';
                this.clipboardPolicy = 'monitor';
                this.maxPelanggaran = 5;
                this.durasiPeringatan = 30;
            } else if (jenis === 'kelas') {
                if (!this.kodeAkses) this.acakPin();
                this.batasTelatMenit = 15;
                this.navigasiSekuensial = false;
                this.timerPerSoal = false;
                this.pisahKonteksSoal = false;
                this.watermarkLayar = true;
                this.mediaMode = 'screen';
                this.screenDevicePolicy = 'desktop_only';
                this.clipboardPolicy = 'block';
                this.maxPelanggaran = 3;
                this.durasiPeringatan = 20;
            } else if (jenis === 'rumah') {
                this.mode = 'acak';
                this.navigasiSekuensial = true;
                this.timerPerSoal = true;
                this.pisahKonteksSoal = true;
                this.watermarkLayar = true;
                this.mediaMode = 'both';
                this.screenDevicePolicy = 'optional_mobile';
                this.clipboardPolicy = 'block';
                this.maxPelanggaran = 3;
                this.durasiPeringatan = 15;
            }
        }
    }"
    x-on:searchable-select-change="if ($event.detail.name === 'quiz_id') pilihKuis($event.detail.value)"
    class="space-y-6"
>
    @if ($terkunci)
        <x-alert jenis="warning">
            Sesi sudah keluar dari status draft. Kuis, kelas, mode, dan alat bantu terkunci oleh server. Pengaturan lain masih bisa diubah.
        </x-alert>
    @endif

    <div>
        @if ($terkunci)
            <label for="quiz_id" class="label">Kuis</label>
            <input type="hidden" name="quiz_id" value="{{ $session->quiz_id }}">
            <select id="quiz_id" class="input" disabled>
                @foreach ($quizzes as $kuis)
                    <option value="{{ $kuis->id }}" @selected($kuis->id === $session->quiz_id)>{{ $kuis->judul }} ({{ $kuis->questions_count }} soal)</option>
                @endforeach
            </select>
        @else
            @php
                $opsiKuis = $quizzes->map(fn ($kuis) => [
                    'value' => (string) $kuis->id,
                    'label' => $kuis->judul.' ('.$kuis->questions_count.' soal)'.($kuis->questions_count === 0 ? ' - belum ada soal' : ''),
                    'search' => $kuis->judul.' '.$kuis->questions_count.' soal',
                    'disabled' => $kuis->questions_count === 0,
                ])->prepend([
                    'value' => '',
                    'label' => 'Pilih kuis',
                    'search' => '',
                ])->all();
            @endphp
            <x-searchable-select
                id="quiz_id"
                name="quiz_id"
                label="Kuis"
                search-placeholder="Cari kuis"
                placeholder="Pilih kuis"
                :options="$opsiKuis"
                :selected="old('quiz_id', $session?->quiz_id ?? request('quiz_id'))"
                required
            />
        @endif
        @error('quiz_id') <p class="field-error">{{ $message }}</p> @enderror
    </div>

    <div>
        @if ($terkunci)
            <label for="kelas_id" class="label">Kelas</label>
            <input type="hidden" name="kelas_id" value="{{ $session->kelas_id }}">
            <select id="kelas_id" class="input" disabled>
                <option>{{ $session->kelas?->nama ?? 'Terbuka untuk semua peserta' }}</option>
            </select>
        @else
            @php
                $opsiKelas = $kelas->map(fn ($k) => [
                    'value' => (string) $k->id,
                    'label' => $k->nama,
                ])->prepend([
                    'value' => '',
                    'label' => 'Terbuka untuk semua peserta',
                    'search' => '',
                ])->all();
            @endphp
            <x-searchable-select
                id="kelas_id"
                name="kelas_id"
                label="Kelas"
                search-placeholder="Cari kelas"
                placeholder="Terbuka untuk semua peserta"
                :options="$opsiKelas"
                :selected="old('kelas_id', $session?->kelas_id ?? request('kelas_id'))"
                help="Sesi kelas hanya tampil untuk anggota kelas itu."
            />
        @endif
        @error('kelas_id') <p class="field-error">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="nama" class="label">Nama sesi</label>
        <input id="nama" name="nama" type="text" value="{{ old('nama', $session?->nama) }}" class="input" required @error('nama') aria-invalid="true" @enderror>
        <p class="help mt-2">Nama ini tampil di dashboard peserta dan layar proyektor.</p>
        @error('nama') <p class="field-error">{{ $message }}</p> @enderror
    </div>

    <fieldset>
        <legend class="label">Mode sesi</legend>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="rounded-2xl border-2 border-outline bg-page p-4 has-[:checked]:border-brand has-[:checked]:bg-brand-soft">
                <span class="flex items-center gap-3">
                    <input type="radio" name="{{ $terkunci ? 'mode_terkunci' : 'mode' }}" value="acak" x-model="mode" class="h-5 w-5" @checked($modeAwal === 'acak') @disabled($terkunci)>
                    <span class="font-display text-lg font-bold text-ink">Acak</span>
                </span>
                <span class="mt-2 block text-base text-ink-muted">Setiap peserta mengerjakan sendiri. Soal, urutan, dan opsi diacak per peserta.</span>
            </label>

            <label class="rounded-2xl border-2 border-outline bg-page p-4 has-[:checked]:border-brand has-[:checked]:bg-brand-soft" x-bind:class="quizTools[selectedQuiz]?.has_essay && 'cursor-not-allowed opacity-60'">
                <span class="flex items-center gap-3">
                    <input type="radio" name="{{ $terkunci ? 'mode_terkunci' : 'mode' }}" value="serempak" x-model="mode" class="h-5 w-5" @checked($modeAwal === 'serempak') x-bind:disabled="{{ $terkunci ? 'true' : 'false' }} || Boolean(quizTools[selectedQuiz]?.has_essay)">
                    <span class="font-display text-lg font-bold text-ink">Serempak</span>
                </span>
                <span class="mt-2 block text-base text-ink-muted" x-text="quizTools[selectedQuiz]?.has_essay ? 'Kuis ini memuat soal essay, sehingga hanya dapat dijalankan pada Mode Acak.' : 'Server membuka soal satu per satu untuk seluruh kelas. Timer dan jeda berjalan otomatis.'"></span>
            </label>
        </div>
        @if ($terkunci)
            <input type="hidden" name="mode" value="{{ $session->mode }}">
        @endif
        @error('mode') <p class="field-error">{{ $message }}</p> @enderror
    </fieldset>

    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <label for="max_peserta" class="label">Kuota peserta (opsional)</label>
            <input id="max_peserta" name="max_peserta" type="number" min="1" value="{{ old('max_peserta', $session?->max_peserta) }}" class="input" @error('max_peserta') aria-invalid="true" @enderror>
            <p class="help mt-2">Kosongkan untuk tanpa batas.</p>
            @error('max_peserta') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div x-show="mode === 'serempak'" x-cloak>
            <label for="jeda_detik" class="label">Jeda antarsoal (detik)</label>
            <input id="jeda_detik" name="jeda_detik" type="number" min="1" max="60" value="{{ old('jeda_detik', $session?->jeda_detik ?? 5) }}" class="input" @error('jeda_detik') aria-invalid="true" @enderror>
            <p class="help mt-2">Dipakai untuk menampilkan jawaban benar dan leaderboard sebelum soal berikutnya.</p>
            @error('jeda_detik') <p class="field-error">{{ $message }}</p> @enderror
        </div>
    </div>

    <fieldset class="rounded-2xl border border-outline bg-page p-4">
        <legend class="label">Waktu ujian</legend>
        <div class="mt-3 grid gap-3 sm:grid-cols-2">
            <label class="rounded-xl border-2 border-outline p-4 has-[:checked]:border-brand has-[:checked]:bg-brand-soft">
                <span class="flex items-start gap-3">
                    <input type="radio" name="timing_mode" value="duration" x-model="timingMode" class="mt-1 h-5 w-5" @checked($timingMode === 'duration')>
                    <span>
                        <span class="block font-bold text-ink">Berdasarkan durasi</span>
                        <span class="mt-1 block text-sm text-ink-muted">Waktu setiap peserta dihitung saat mereka mulai.</span>
                    </span>
                </span>
            </label>
            <label class="rounded-xl border-2 border-outline p-4 has-[:checked]:border-brand has-[:checked]:bg-brand-soft">
                <span class="flex items-start gap-3">
                    <input type="radio" name="timing_mode" value="scheduled" x-model="timingMode" class="mt-1 h-5 w-5" @checked($timingMode === 'scheduled')>
                    <span>
                        <span class="block font-bold text-ink">Berdasarkan jadwal server</span>
                        <span class="mt-1 block text-sm text-ink-muted">Semua peserta berhenti pada jam selesai yang sama.</span>
                    </span>
                </span>
            </label>
        </div>
        @error('timing_mode') <p class="field-error mt-2">{{ $message }}</p> @enderror

        <div x-show="timingMode === 'duration' && mode === 'acak'" x-cloak class="mt-5">
            <label for="durasi_total_menit" class="label">Durasi total sesi (menit)</label>
            <input id="durasi_total_menit" name="durasi_total_menit" type="number" min="1" max="600"
                value="{{ old('durasi_total_menit', $session?->durasi_total_detik ? intdiv($session->durasi_total_detik, 60) : '') }}"
                class="input" placeholder="100" x-bind:disabled="timingMode !== 'duration' || mode !== 'acak'"
                @error('durasi_total_menit') aria-invalid="true" @enderror>
            <p class="help mt-2">Kosongkan untuk otomatis: kuis yang memuat soal essay memakai 100 menit, sedangkan kuis khusus pilihan ganda memakai jumlah durasi soal.</p>
            @error('durasi_total_menit') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div x-show="timingMode === 'scheduled'" x-cloak class="mt-5 grid gap-5 sm:grid-cols-2">
            <div>
                <label for="scheduled_start_at" class="label">Mulai pada</label>
                <input id="scheduled_start_at" name="scheduled_start_at" type="datetime-local" value="{{ $scheduledStart }}" class="input"
                    x-bind:disabled="timingMode !== 'scheduled'" x-bind:required="timingMode === 'scheduled'"
                    @error('scheduled_start_at') aria-invalid="true" @enderror>
                @error('scheduled_start_at') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="scheduled_end_at" class="label">Selesai pada</label>
                <input id="scheduled_end_at" name="scheduled_end_at" type="datetime-local" value="{{ $scheduledEnd }}" class="input"
                    x-bind:disabled="timingMode !== 'scheduled'" x-bind:required="timingMode === 'scheduled'"
                    @error('scheduled_end_at') aria-invalid="true" @enderror>
                @error('scheduled_end_at') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <p class="help sm:col-span-2">Zona waktu {{ $orgTimezone }}. Buka lobby sebelum jam mulai. Saat jam selesai, jawaban tersimpan dikumpulkan dan dikunci.</p>
        </div>
    </fieldset>

    <fieldset class="rounded-2xl border border-outline bg-page p-4">
        <legend class="label">Alat bantu peserta</legend>
        <input type="hidden" name="exam_tools_present" value="1">
        <p class="help mt-1">
            Ini adalah snapshot untuk sesi ini. Perubahan pada kuis tidak mengubah sesi yang sudah dibuat.
            @if ($terkunci) Pilihan terkunci setelah lobby dibuka. @endif
        </p>

        @if ($terkunci)
            @foreach ($session->examTools() as $alat)
                <input type="hidden" name="exam_tools[]" value="{{ $alat }}">
            @endforeach
        @endif

        <div class="mt-4 grid gap-3 sm:grid-cols-2">
            <label class="flex min-h-24 items-start gap-3 rounded-xl border border-outline p-4 has-[:checked]:border-brand has-[:checked]:bg-brand-soft {{ $terkunci ? 'cursor-not-allowed opacity-70' : '' }}">
                <input type="checkbox" name="{{ $terkunci ? 'exam_tools_locked[]' : 'exam_tools[]' }}" value="calculator" x-model="tools" class="mt-0.5 h-5 w-5 shrink-0" @disabled($terkunci)>
                <span>
                    <span class="block font-bold text-ink">Kalkulator standar</span>
                    <span class="mt-1 block text-sm leading-relaxed text-ink-muted">Operasi dasar, kurung, persen, akar kuadrat, dan pangkat dua.</span>
                </span>
            </label>

            <label class="flex min-h-24 items-start gap-3 rounded-xl border border-outline p-4 has-[:checked]:border-brand has-[:checked]:bg-brand-soft" x-bind:class="({{ $terkunci ? 'true' : 'false' }} || !quizTools[selectedQuiz]?.is_trial) && 'cursor-not-allowed opacity-60'">
                <input type="checkbox" name="{{ $terkunci ? 'exam_tools_locked[]' : 'exam_tools[]' }}" value="subnet_calculator" x-model="tools" x-bind:disabled="{{ $terkunci ? 'true' : 'false' }} || !quizTools[selectedQuiz]?.is_trial" class="mt-0.5 h-5 w-5 shrink-0">
                <span>
                    <span class="block font-bold text-ink">Kalkulator subnet IPv4</span>
                    <span class="mt-1 block text-sm leading-relaxed text-ink-muted" x-text="quizTools[selectedQuiz]?.is_trial ? 'Khusus simulasi; menghitung mask, rentang host, dan ukuran blok.' : 'Tidak tersedia pada ujian nyata.'"></span>
                </span>
            </label>
        </div>
        @error('exam_tools') <p class="field-error mt-2">{{ $message }}</p> @enderror
        @error('exam_tools.*') <p class="field-error mt-2">{{ $message }}</p> @enderror
    </fieldset>

    <fieldset class="rounded-2xl border border-outline bg-surface p-4">
        <legend class="label">Preset cepat keamanan sesi</legend>
        <p class="help mt-1">Pilih satu pola awal, lalu sesuaikan rincian di bawah bila diperlukan.</p>
        <div class="mt-3 grid gap-3 sm:grid-cols-3">
            <button type="button" @click="terapkanPreset('latihan')" class="min-h-14 rounded-xl border border-outline bg-page p-3 text-left transition hover:border-brand">
                <span class="block text-sm font-bold text-ink">Standar Latihan</span>
                <span class="mt-0.5 block text-xs text-ink-muted">Navigasi bebas, pantau clipboard, tanpa tangkap layar.</span>
            </button>
            <button type="button" @click="terapkanPreset('kelas')" class="min-h-14 rounded-xl border border-outline bg-page p-3 text-left transition hover:border-brand">
                <span class="block text-sm font-bold text-ink">Ujian Kelas / Lab</span>
                <span class="mt-0.5 block text-xs text-ink-muted">PIN papan tulis, batas telat 15 menit, tangkap layar saat keluar tab.</span>
            </button>
            <button type="button" @click="terapkanPreset('rumah')" class="min-h-14 rounded-xl border border-outline bg-page p-3 text-left transition hover:border-brand">
                <span class="block text-sm font-bold text-ink">Ujian Rumah Anti-Foto-AI</span>
                <span class="mt-0.5 block text-xs text-ink-muted">1 soal aktif terkunci, timer per soal, pisah tab stimulus, kamera &amp; layar.</span>
            </button>
        </div>
    </fieldset>

    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <label for="kode_akses" class="label">PIN masuk sesi (opsional)</label>
            <div class="flex gap-2">
                <input id="kode_akses" name="kode_akses" type="text" maxlength="16" x-model="kodeAkses" class="input font-mono uppercase" placeholder="Contoh: LAB402" @error('kode_akses') aria-invalid="true" @enderror>
                <button type="button" @click="acakPin()" class="btn btn-secondary min-h-11 shrink-0 px-3">Buat PIN</button>
            </div>
            <p class="help mt-2">Umumkan di kelas sesaat sebelum ujian agar peserta di luar ruangan tidak ikut bergabung.</p>
            @error('kode_akses') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="batas_telat_menit" class="label">Batas toleransi terlambat (menit, opsional)</label>
            <input id="batas_telat_menit" name="batas_telat_menit" type="number" min="1" max="300" x-model="batasTelatMenit" class="input" placeholder="Contoh: 15" @error('batas_telat_menit') aria-invalid="true" @enderror>
            <p class="help mt-2">Menolak peserta yang baru bergabung atau menekan mulai melewati batas menit sejak sesi berjalan.</p>
            @error('batas_telat_menit') <p class="field-error">{{ $message }}</p> @enderror
        </div>
    </div>

    <fieldset class="rounded-2xl border border-outline bg-page p-4">
        <legend class="label">Pengawasan &amp; Pertahanan Anti-Foto-AI</legend>
        <div class="mt-3 grid gap-5 sm:grid-cols-2">
            <div>
                <label for="max_pelanggaran" class="label">Batas pelanggaran (opsional)</label>
                <input id="max_pelanggaran" name="max_pelanggaran" type="number" min="1" max="100" x-model="maxPelanggaran" class="input" @error('max_pelanggaran') aria-invalid="true" @enderror>
                <p class="help mt-2">Jika dikosongkan, habisnya satu timer peringatan langsung mengumpulkan ujian.</p>
                @error('max_pelanggaran') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="durasi_peringatan" class="label">Durasi peringatan (detik)</label>
                <input id="durasi_peringatan" name="durasi_peringatan" type="number" min="5" max="300" x-model="durasiPeringatan" class="input" required @error('durasi_peringatan') aria-invalid="true" @enderror>
                <p class="help mt-2">Waktu untuk kembali ke ujian. Isi 5 sampai 300 detik.</p>
                @error('durasi_peringatan') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="mt-5">
            <label for="pelanggaran_action" class="label">Sanksi saat batas tercapai</label>
            <select id="pelanggaran_action" name="pelanggaran_action" x-model="pelanggaranAction" class="input">
                <option value="submit">Kumpulkan pekerjaan dan logout</option>
                <option value="reduce_time">Kurangi waktu ujian</option>
            </select>
            <p class="help mt-2" x-show="pelanggaranAction === 'submit'">Jawaban tersimpan dihitung, lalu akun peserta dikeluarkan dari sistem.</p>
            <p class="help mt-2" x-show="pelanggaranAction === 'reduce_time'">Sanksi diterapkan lagi setiap kali peserta mencapai kelipatan batas pelanggaran.</p>
            @error('pelanggaran_action') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div x-show="pelanggaranAction === 'reduce_time'" x-cloak class="mt-5 max-w-sm">
            <label for="pelanggaran_penalty_seconds" class="label">Pengurangan waktu (detik)</label>
            <input id="pelanggaran_penalty_seconds" name="pelanggaran_penalty_seconds" type="number" min="1" max="36000"
                value="{{ old('pelanggaran_penalty_seconds', $session?->pelanggaran_penalty_seconds ?? 60) }}" class="input"
                x-bind:disabled="pelanggaranAction !== 'reduce_time'" x-bind:required="pelanggaranAction === 'reduce_time'"
                @error('pelanggaran_penalty_seconds') aria-invalid="true" @enderror>
            @error('pelanggaran_penalty_seconds') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div class="mt-5">
            <label for="clipboard_policy" class="label">Copy dan paste saat ujian</label>
            <select id="clipboard_policy" name="clipboard_policy" x-model="clipboardPolicy" class="input max-w-md">
                <option value="allow">Izinkan tanpa pencatatan</option>
                <option value="monitor">Pantau tanpa menghukum</option>
                <option value="block">Blokir dan hitung sebagai pelanggaran</option>
            </select>
            <p class="help mt-2">Mode Pantau memblokir copy soal dan mencatat paste jawaban tanpa menambah pelanggaran.</p>
            @error('clipboard_policy') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div class="mt-5 rounded-2xl border border-outline bg-surface p-4">
            <input type="hidden" name="webcam_proctoring" :value="(mediaMode === 'webcam' || mediaMode === 'both') ? 1 : 0">
            <input type="hidden" name="screen_proctoring" :value="(mediaMode === 'screen' || mediaMode === 'both') ? screenDevicePolicy : 'off'">

            <p class="label">Mode snapshot &amp; pantau media pengawas (izin 1x di awal ujian)</p>
            <p class="help mt-1">Izin diminta satu kali di gerbang awal ujian. Selama ujian berjalan, pengajar dapat memantau secara live kapan saja tanpa memunculkan popup izin lagi ke peserta.</p>

            <div class="mt-3 grid gap-2.5 sm:grid-cols-2">
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border-2 p-3.5 transition" :class="mediaMode === 'off' ? 'border-brand bg-brand-soft/50' : 'border-outline bg-page hover:border-outline-strong'">
                    <input type="radio" value="off" x-model="mediaMode" class="mt-1 h-4 w-4 text-brand focus:ring-brand">
                    <span>
                        <span class="block text-sm font-bold text-ink">Nonaktif</span>
                        <span class="mt-0.5 block text-xs text-ink-muted">Tanpa snapshot kamera maupun berbagi layar. Hanya pengawasan layar penuh dan perpindahan tab.</span>
                    </span>
                </label>

                <label class="flex cursor-pointer items-start gap-3 rounded-xl border-2 p-3.5 transition" :class="mediaMode === 'webcam' ? 'border-brand bg-brand-soft/50' : 'border-outline bg-page hover:border-outline-strong'">
                    <input type="radio" value="webcam" x-model="mediaMode" class="mt-1 h-4 w-4 text-brand focus:ring-brand">
                    <span>
                        <span class="block text-sm font-bold text-ink">Hanya Snapshot Webcam</span>
                        <span class="mt-0.5 block text-xs text-ink-muted">Izin kamera 1x di awal. Mengambil foto wajah berkala, saat keluar tab, dan bisa dipantau live (mendukung HP &amp; laptop).</span>
                    </span>
                </label>

                <label class="flex cursor-pointer items-start gap-3 rounded-xl border-2 p-3.5 transition" :class="mediaMode === 'screen' ? 'border-brand bg-brand-soft/50' : 'border-outline bg-page hover:border-outline-strong'">
                    <input type="radio" value="screen" x-model="mediaMode" class="mt-1 h-4 w-4 text-brand focus:ring-brand">
                    <span>
                        <span class="block text-sm font-bold text-ink">Hanya Snapshot Layar</span>
                        <span class="mt-0.5 block text-xs text-ink-muted">Izin seluruh layar 1x di awal tanpa kamera (ideal untuk PC lab). Mengambil snapshot layar berkala, saat keluar tab, dan pantau layar live.</span>
                    </span>
                </label>

                <label class="flex cursor-pointer items-start gap-3 rounded-xl border-2 p-3.5 transition" :class="mediaMode === 'both' ? 'border-brand bg-brand-soft/50' : 'border-outline bg-page hover:border-outline-strong'">
                    <input type="radio" value="both" x-model="mediaMode" class="mt-1 h-4 w-4 text-brand focus:ring-brand">
                    <span>
                        <span class="block text-sm font-bold text-ink">Snapshot Webcam + Layar</span>
                        <span class="mt-0.5 block text-xs text-ink-muted">Izin kamera dan seluruh layar 1x di awal untuk pengawasan penuh jarak jauh beserta pantau live keduanya.</span>
                    </span>
                </label>
            </div>

            <div x-show="mediaMode === 'screen' || mediaMode === 'both'" x-cloak class="mt-4 border-t border-outline pt-3.5">
                <label for="screen_device_policy" class="label text-sm">Kebijakan perangkat untuk berbagi layar</label>
                <select id="screen_device_policy" x-model="screenDevicePolicy" class="input mt-1.5 max-w-lg">
                    <option value="desktop_only">Wajib laptop/PC (wajib berbagi seluruh layar monitor)</option>
                    <option value="optional_mobile">Laptop wajib berbagi layar, peserta HP tetap diizinkan masuk</option>
                </select>
                <p class="help mt-1.5">Jika peserta menekan Stop sharing di tengah ujian, lembar soal otomatis dikunci kembali sampai berbagi layar dinyalakan ulang.</p>
            </div>

            @error('screen_proctoring') <p class="field-error mt-2">{{ $message }}</p> @enderror
            @error('webcam_proctoring') <p class="field-error mt-2">{{ $message }}</p> @enderror
        </div>

        <div class="mt-5 grid gap-3 sm:grid-cols-2">
            <label x-show="mode === 'acak'" class="flex cursor-pointer items-start gap-3 rounded-xl border border-outline bg-surface p-3.5">
                <input type="checkbox" name="navigasi_sekuensial" value="1" x-model="navigasiSekuensial" class="mt-1 h-5 w-5">
                <span>
                    <span class="block text-sm font-bold text-ink">Isolasi 1 soal aktif (maju satu arah)</span>
                    <span class="mt-0.5 block text-xs text-ink-muted">Server hanya mengirim soal yang sedang dikerjakan dan mengunci soal sebelumnya.</span>
                </span>
            </label>

            <label x-show="mode === 'acak'" class="flex cursor-pointer items-start gap-3 rounded-xl border border-outline bg-surface p-3.5">
                <input type="checkbox" name="timer_per_soal" value="1" x-model="timerPerSoal" @change="if (timerPerSoal) navigasiSekuensial = true" class="mt-1 h-5 w-5">
                <span>
                    <span class="block text-sm font-bold text-ink">Timer server per butir soal</span>
                    <span class="mt-0.5 block text-xs text-ink-muted">Setiap butir terkunci otomatis saat durasi soalnya habis sehingga sulit difoto ke AI.</span>
                </span>
            </label>

            <label x-show="mode === 'acak'" class="flex cursor-pointer items-start gap-3 rounded-xl border border-outline bg-surface p-3.5">
                <input type="checkbox" name="pisah_konteks_soal" value="1" x-model="pisahKonteksSoal" class="mt-1 h-5 w-5">
                <span>
                    <span class="block text-sm font-bold text-ink">Pisahkan tab data kasus &amp; jawaban</span>
                    <span class="mt-0.5 block text-xs text-ink-muted">Gambar/tabel soal dan pilihan jawaban tidak tampil bersamaan dalam satu bidikan foto HP.</span>
                </span>
            </label>

            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-outline bg-surface p-3.5">
                <input type="checkbox" name="watermark_layar" value="1" x-model="watermarkLayar" class="mt-1 h-5 w-5">
                <span>
                    <span class="block text-sm font-bold text-ink">Watermark identitas &amp; blokir cetak</span>
                    <span class="mt-0.5 block text-xs text-ink-muted">Menampilkan nama serta username peserta secara halus di area soal.</span>
                </span>
            </label>
        </div>
    </fieldset>

    <div class="space-y-3">
        <label class="flex items-start gap-3 rounded-2xl border border-outline bg-page p-4">
            <input type="checkbox" name="acak_opsi" value="1" class="mt-1 h-5 w-5" @checked($acakOpsi)>
            <span>
                <span class="block text-base font-bold text-ink">Acak urutan opsi</span>
                <span class="block text-base text-ink-muted">Berlaku di kedua mode. Urutan opsi disimpan per peserta dan tidak berubah saat refresh.</span>
            </span>
        </label>

        <div class="rounded-2xl border border-outline bg-page p-4">
            <label for="pembahasan_mode" class="label">Pembahasan</label>
            <select id="pembahasan_mode" name="pembahasan_mode" class="input mt-2">
                <option value="tersembunyi" @selected($pembahasanMode === 'tersembunyi')>Sembunyikan</option>
                <option value="otomatis" @selected($pembahasanMode === 'otomatis')>Buka otomatis setelah semua peserta selesai</option>
                <option value="terbuka" @selected($pembahasanMode === 'terbuka')>Buka sekarang</option>
            </select>
            <p class="help mt-2">Bisa diubah dari ruang kendali saat sesi berjalan. Tidak pernah dikirim sebelum waktunya.</p>
            @error('pembahasan_mode') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <label class="flex items-start gap-3 rounded-2xl border border-outline bg-page p-4">
            <input type="checkbox" name="leaderboard_live" value="1" class="mt-1 h-5 w-5" @checked($leaderboard)>
            <span>
                <span class="block text-base font-bold text-ink">Tampilkan leaderboard live</span>
                <span class="block text-base text-ink-muted">Di layar proyektor, Mode Acak hanya menampilkan peserta yang sudah selesai.</span>
            </span>
        </label>
    </div>
</div>
