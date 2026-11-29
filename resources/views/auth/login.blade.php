@props(['judul' => null, 'masterLogin' => false])

@php
    $judul ??= $masterLogin ? 'Masuk master' : 'Masuk';
    $loginOrganization = $organization ?? null;
    $splitLayout = $appSettings->login_layout !== 'centered' && ! $masterLogin;
    $typeLabels = [
        'education' => 'Pendidikan',
        'company' => 'Perusahaan',
        'community' => 'Komunitas',
        'personal' => 'Personal',
    ];
    $orgTypeLabel = $loginOrganization ? ($typeLabels[$loginOrganization->type] ?? 'Organisasi') : 'Workspace';
@endphp

<x-layouts.guest :judul="$judul">
    <div class="min-h-screen w-full grid grid-cols-1 lg:grid-cols-12 bg-surface font-sans">
        @if ($splitLayout)
        <aside
            aria-label="Identitas workspace"
            class="relative hidden flex-col justify-between overflow-hidden border-r border-outline bg-surface-sunken p-10 xl:p-14 lg:col-span-6 lg:flex"
            style="background-image: radial-gradient(42rem 28rem at 0% 0%, color-mix(in srgb, var(--color-brand) 12%, transparent), transparent 70%);"
        >
            <div class="relative z-10 flex items-center justify-between gap-4">
                <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-3 text-ink no-underline group">
                    <x-brand-mark :settings="$appSettings" size="xl" :alt="'Logo '.$appSettings->site_name" />
                    <div class="min-w-0">
                        <p class="truncate font-display text-lg font-extrabold text-ink leading-tight group-hover:text-brand-deep transition-colors">{{ $appSettings->site_name }}</p>
                        <p class="truncate text-xs text-ink-muted">{{ $appSettings->site_tagline }}</p>
                    </div>
                </a>

                <div class="inline-flex items-center gap-2 rounded-full bg-page px-3.5 py-1.5 border border-outline">
                    <span @class(['h-2 w-2 rounded-full', 'bg-sun-deep' => $appSettings->maintenance_enabled, 'bg-leaf' => ! $appSettings->maintenance_enabled])></span>
                    <span class="text-xs font-bold text-ink-muted">{{ $appSettings->maintenance_enabled ? 'Maintenance aktif' : 'Tidak dalam maintenance' }}</span>
                </div>
            </div>

            <div class="relative z-10 my-auto py-8">
                <div class="mx-auto w-full max-w-lg rounded-2xl border border-outline bg-page p-6 xl:p-7 shadow-lift">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-outline pb-4">
                        <span class="inline-flex items-center gap-1.5 rounded-lg bg-brand-soft px-2.5 py-1 text-xs font-bold text-brand-deep">
                            <x-icon name="briefcase" :size="14" />
                            {{ $orgTypeLabel }}
                        </span>
                        @if ($loginOrganization)
                            <span class="font-mono text-xs font-semibold text-ink-subtle">/o/{{ $loginOrganization->slug }}</span>
                        @endif
                    </div>

                    <div class="mt-4">
                        <p class="text-xs font-bold uppercase tracking-wider text-ink-subtle">Workspace aktif</p>
                        <h2 class="mt-1 font-display text-2xl font-extrabold tracking-tight text-ink">
                            {{ $loginOrganization?->name ?? $appSettings->site_name }}
                        </h2>
                        @if ($loginOrganization?->timezone)
                            <p class="mt-1 text-xs font-medium text-ink-muted">
                                Zona waktu sesi: <span class="font-mono font-semibold text-ink">{{ $loginOrganization->timezone }}</span>
                            </p>
                        @endif
                    </div>

                    <div class="mt-5 rounded-xl border border-outline bg-surface p-4">
                        <svg
                            viewBox="0 0 420 96"
                            fill="none"
                            class="w-full h-auto"
                            role="img"
                            aria-label="Skema alur ruang ujian terisolasi pada workspace organisasi"
                        >
                            <rect x="6" y="14" width="114" height="68" rx="12" fill="#FFFFFF" stroke="#CBD5E1" stroke-width="1.5" />
                            <rect x="18" y="26" width="38" height="8" rx="4" fill="var(--color-brand)" />
                            <rect x="18" y="42" width="84" height="6" rx="3" fill="#94A3B8" />
                            <rect x="18" y="54" width="62" height="6" rx="3" fill="#CBD5E1" />
                            <text x="18" y="73" fill="#475569" font-size="9" font-family="monospace" font-weight="700">01 KELAS &amp; PIN</text>

                            <path d="M124 48H148" stroke="var(--color-brand)" stroke-width="2" stroke-linecap="round" stroke-dasharray="3 3" />
                            <path d="M144 43L150 48L144 53" stroke="var(--color-brand)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />

                            <rect x="153" y="8" width="114" height="80" rx="12" fill="var(--color-brand-soft)" stroke="var(--color-brand)" stroke-width="1.75" />
                            <circle cx="171" cy="25" r="5" fill="var(--color-brand-deep)" />
                            <rect x="182" y="21" width="66" height="8" rx="4" fill="var(--color-brand-deep)" />
                            <rect x="167" y="39" width="86" height="7" rx="3.5" fill="#FFFFFF" />
                            <rect x="167" y="51" width="70" height="7" rx="3.5" fill="#FFFFFF" />
                            <text x="167" y="75" fill="var(--color-brand-deep)" font-size="9" font-family="monospace" font-weight="700">02 SESI UJIAN</text>

                            <path d="M271 48H295" stroke="var(--color-brand)" stroke-width="2" stroke-linecap="round" stroke-dasharray="3 3" />
                            <path d="M291 43L297 48L291 53" stroke="var(--color-brand)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />

                            <rect x="300" y="14" width="114" height="68" rx="12" fill="#FFFFFF" stroke="#CBD5E1" stroke-width="1.5" />
                            <rect x="312" y="26" width="48" height="8" rx="4" fill="#15803D" />
                            <rect x="312" y="42" width="84" height="6" rx="3" fill="#94A3B8" />
                            <rect x="312" y="54" width="56" height="6" rx="3" fill="#CBD5E1" />
                            <text x="312" y="73" fill="#475569" font-size="9" font-family="monospace" font-weight="700">03 NILAI &amp; ARSIP</text>
                        </svg>
                    </div>

                    <dl class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="flex items-start gap-2.5">
                            <span class="mt-0.5 flex h-7 w-7 flex-none items-center justify-center rounded-lg bg-surface-sunken text-brand-deep">
                                <x-icon name="shield-check" :size="16" />
                            </span>
                            <div>
                                <dt class="text-xs font-bold text-ink">Ruang Ujian Terkendali</dt>
                                <dd class="mt-0.5 text-xs text-ink-muted leading-relaxed">Mendukung layar proyektor kelas maupun sesi mandiri dengan PIN dan pengawasan.</dd>
                            </div>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <span class="mt-0.5 flex h-7 w-7 flex-none items-center justify-center rounded-lg bg-surface-sunken text-brand-deep">
                                <x-icon name="wifi" :size="16" />
                            </span>
                            <div>
                                <dt class="text-xs font-bold text-ink">Simpan Jawaban Berkala</dt>
                                <dd class="mt-0.5 text-xs text-ink-muted leading-relaxed">Jawaban tersimpan otomatis dan disinkronkan kembali bila sinyal sempat terputus.</dd>
                            </div>
                        </div>
                    </dl>
                </div>
            </div>

            <div class="relative z-10 flex flex-wrap items-center justify-between gap-3 border-t border-outline pt-4 text-xs text-ink-muted">
                <span>Data peserta, soal, dan nilai terisolasi di dalam workspace ini.</span>
                <a href="{{ route('home') }}#cari" class="inline-flex min-h-11 items-center gap-1.5 font-bold text-brand-deep underline-offset-2 hover:underline">
                    Ganti organisasi
                    <x-icon name="arrow-left" :size="14" class="rotate-180" />
                </a>
            </div>
        </aside>
        @endif

        <main @class([
            'flex min-h-screen w-full flex-col justify-center p-6 sm:p-12 lg:p-14 xl:p-18',
            'bg-surface lg:col-span-6' => $splitLayout,
            'bg-surface-sunken lg:col-span-12' => ! $splitLayout,
        ])>
            <div
                x-data="{ showPassword: false, submitting: false }"
                class="w-full max-w-md mx-auto my-auto flex flex-col justify-center"
            >
                <div @class([
                    'items-center justify-between gap-3 mb-6',
                    'flex lg:hidden' => $splitLayout,
                    'flex' => ! $splitLayout,
                ])>
                    <a href="{{ route('home') }}" class="inline-flex min-h-11 min-w-0 items-center gap-3 text-ink no-underline">
                        <x-brand-mark :settings="$appSettings" size="xl" :alt="'Logo '.$appSettings->site_name" />
                        <div class="min-w-0">
                            <span class="block truncate font-display text-xl font-extrabold tracking-tight text-ink">
                                {{ $loginOrganization?->name ?? $appSettings->site_name }}
                            </span>
                            @if ($loginOrganization)
                                <span class="block truncate font-mono text-xs text-ink-subtle">/o/{{ $loginOrganization->slug }}</span>
                            @elseif ($masterLogin)
                                <span class="block truncate text-xs font-semibold text-ink-muted">Konsol Master Platform</span>
                            @endif
                        </div>
                    </a>

                    @if (! $masterLogin)
                        <a href="{{ route('home') }}#cari" class="inline-flex min-h-11 shrink-0 items-center text-xs font-bold text-brand-deep underline-offset-2 hover:underline">
                            Ganti organisasi
                        </a>
                    @endif
                </div>

                <div class="card p-6 sm:p-8 bg-page border border-outline shadow-lift">
                    <div>
                        <h1 class="font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-ink">
                            {{ $masterLogin ? 'Akses master platform' : $appSettings->login_title }}
                        </h1>
                        <p class="mt-2 text-sm text-ink-muted">
                            {{ $masterLogin ? 'Kelola seluruh organisasi, identitas platform, dan status layanan dengan akun master.' : $appSettings->login_description }}
                        </p>

                        @if ($loginOrganization && $splitLayout)
                            <div class="mt-3 inline-flex max-w-full items-center gap-2 rounded-lg bg-surface-sunken px-3 py-1.5 text-xs text-ink-muted border border-outline">
                                <span class="font-bold text-ink truncate">{{ $loginOrganization->name }}</span>
                                <span aria-hidden="true">·</span>
                                <span class="font-mono text-ink-subtle shrink-0">/o/{{ $loginOrganization->slug }}</span>
                            </div>
                        @endif

                        @if (! $splitLayout)
                            <div class="mt-4 inline-flex items-center gap-2 rounded-full bg-surface-sunken px-3.5 py-1.5 border border-outline">
                                <span @class(['h-2 w-2 rounded-full', 'bg-sun-deep' => $appSettings->maintenance_enabled, 'bg-leaf' => ! $appSettings->maintenance_enabled])></span>
                                <span class="text-xs font-bold text-ink-muted">{{ $appSettings->maintenance_enabled ? 'Maintenance aktif' : 'Tidak dalam maintenance' }}</span>
                            </div>
                        @endif
                    </div>

                    @if (session('sukses'))
                        <div class="mt-5 flex items-start gap-3 rounded-xl bg-leaf-soft border border-leaf-deep/20 p-3.5 text-sm text-leaf-deep" role="alert">
                            <x-icon name="check" :size="18" class="flex-none mt-0.5" />
                            <div>{{ session('sukses') }}</div>
                        </div>
                    @endif

                    @if (session('peringatan'))
                        <div class="mt-5 flex items-start gap-3 rounded-xl bg-sun-soft border border-sun-deep/20 p-3.5 text-sm text-sun-deep" role="alert">
                            <x-icon name="alert" :size="18" class="flex-none mt-0.5" />
                            <div>{{ session('peringatan') }}</div>
                        </div>
                    @endif

                    @if ($errors->any())
                        <div class="mt-5 rounded-xl bg-coral-soft border border-coral-deep/20 p-3.5 text-sm text-coral-deep" role="alert">
                            <div class="flex items-center gap-2 font-bold">
                                <x-icon name="alert" :size="18" class="flex-none" />
                                <span>Gagal masuk</span>
                            </div>
                            <ul class="mt-1.5 list-inside list-disc space-y-1 text-xs">
                                @foreach ($errors->all() as $pesan)
                                    <li>{{ $pesan }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form
                        method="POST"
                        action="{{ $masterLogin ? route('master.login.store') : route('organizations.login.store', $organization) }}"
                        class="mt-6 space-y-4"
                        @submit="submitting = true"
                    >
                        @csrf

                        <div>
                            <label for="username" class="block text-xs font-bold uppercase tracking-wider text-ink-muted">
                                Username
                            </label>
                            <div class="relative mt-1.5">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-ink-subtle">
                                    <x-icon name="user" :size="18" />
                                </span>
                                <input
                                    id="username"
                                    name="username"
                                    type="text"
                                    inputmode="text"
                                    autocomplete="username"
                                    required
                                    autofocus
                                    value="{{ old('username') }}"
                                    placeholder="{{ $masterLogin ? 'Username master' : 'Username atau ID anggota' }}"
                                    aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}"
                                    @if ($errors->has('username')) aria-describedby="username-error" @endif
                                    class="block min-h-12 w-full rounded-xl border border-outline bg-page py-2.5 pl-10 pr-4 text-base text-ink placeholder:text-ink-subtle focus:border-brand focus:outline-none focus:ring-3 focus:ring-brand-soft transition @error('username') border-coral-deep @enderror"
                                >
                            </div>
                            @error('username')
                                <p id="username-error" class="mt-1 text-xs font-semibold text-coral-deep">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="password" class="block text-xs font-bold uppercase tracking-wider text-ink-muted">
                                Password
                            </label>
                            <div class="relative mt-1.5">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-ink-subtle">
                                    <x-icon name="lock" :size="18" />
                                </span>
                                <input
                                    id="password"
                                    name="password"
                                    type="password"
                                    :type="showPassword ? 'text' : 'password'"
                                    autocomplete="current-password"
                                    required
                                    placeholder="Kata sandi"
                                    aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                                    @if ($errors->has('password')) aria-describedby="password-error" @endif
                                    class="block min-h-12 w-full rounded-xl border border-outline bg-page py-2.5 pl-10 pr-12 text-base text-ink placeholder:text-ink-subtle focus:border-brand focus:outline-none focus:ring-3 focus:ring-brand-soft transition @error('password') border-coral-deep @enderror"
                                >
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-ink-subtle hover:text-ink transition-colors"
                                    aria-label="Lihat password"
                                    :aria-label="showPassword ? 'Sembunyikan password' : 'Lihat password'"
                                    aria-controls="password"
                                    aria-pressed="false"
                                    :aria-pressed="showPassword"
                                >
                                    <x-icon name="eye" :size="18" x-show="!showPassword" />
                                    <x-icon name="eye-off" :size="18" x-show="showPassword" x-cloak />
                                </button>
                            </div>
                            @error('password')
                                <p id="password-error" class="mt-1 text-xs font-semibold text-coral-deep">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex items-center justify-between gap-3 pt-1">
                            <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-xs font-medium text-ink-muted select-none">
                                <input
                                    type="checkbox"
                                    name="remember"
                                    value="1"
                                    @checked(old('remember'))
                                    class="h-4 w-4 rounded border-outline text-brand focus:ring-brand-soft"
                                >
                                <span>Ingat saya di perangkat ini</span>
                            </label>
                            <a href="{{ route('password.request') }}" class="inline-flex min-h-11 items-center text-xs font-semibold text-brand-deep underline-offset-2 hover:underline">
                                Lupa password?
                            </a>
                        </div>

                        <button
                            type="submit"
                            :disabled="submitting"
                            class="btn btn-primary w-full mt-3 font-extrabold"
                        >
                            <span x-show="!submitting">{{ $masterLogin ? 'Masuk sebagai master' : 'Masuk ke workspace' }}</span>
                            <span x-show="submitting" x-cloak class="flex items-center gap-2">
                                <svg class="h-5 w-5 animate-spin motion-reduce:hidden" viewBox="0 0 24 24" fill="none">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                </svg>
                                <span>Memverifikasi...</span>
                            </span>
                        </button>
                    </form>

                    <div class="mt-6 border-t border-outline/70 pt-4 text-center">
                        @if (! $masterLogin)
                            <p class="mb-2 text-xs text-ink-subtle">
                                Bukan organisasi Anda?
                                <a href="{{ route('home') }}#cari" class="font-bold text-brand-deep underline-offset-2 hover:underline">Cari workspace lain</a>
                                ·
                                <a href="{{ route('register.organization') }}" class="font-bold text-brand-deep underline-offset-2 hover:underline">Daftarkan organisasi</a>
                            </p>
                        @endif
                        <p class="text-xs text-ink-subtle">
                            @if ($masterLogin)
                                Bukan master? <a href="{{ route('home') }}" class="font-bold text-brand-deep underline-offset-2 hover:underline">Kembali ke halaman utama</a>.
                            @else
                                Kendala akun? Hubungi pengelola workspace.
                            @endif
                        </p>
                        <p class="mt-3 text-xs text-ink-subtle">
                            <a href="{{ $loginOrganization ? route('organizations.terms', $loginOrganization) : route('terms.show') }}" class="underline-offset-2 hover:underline">Syarat</a>
                            ·
                            <a href="{{ $loginOrganization ? route('organizations.privacy', $loginOrganization) : route('privacy.show') }}" class="underline-offset-2 hover:underline">Privasi</a>
                        </p>
                    </div>
                </div>
            </div>
        </main>
    </div>
</x-layouts.guest>
