<x-layouts.guest :judul="auth()->user()->must_change_password ? 'Wajib Ganti Password' : 'Ganti Password'">
    <div class="flex min-h-screen items-center justify-center bg-surface-sunken px-5 py-12 sm:px-8">
        <main class="w-full max-w-lg">
            <div class="mb-6 flex items-center justify-center gap-3">
                <x-brand-mark :settings="$appSettings" size="xl" :alt="'Logo '.$appSettings->site_name" />
                <span class="font-display text-2xl font-extrabold tracking-tight text-ink">{{ $appSettings->site_name }}</span>
            </div>

            <div class="card border border-outline bg-page p-6 sm:p-8 shadow-lift space-y-6">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-brand-deep">Keamanan akun</p>
                    <h1 class="mt-1.5 font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-ink">{{ auth()->user()->must_change_password ? 'Buat password pribadi' : 'Ganti password' }}</h1>
                    <p class="mt-2 text-sm leading-relaxed text-ink-muted">
                        {{ auth()->user()->must_change_password
                            ? 'Akun ini masih memakai password sementara. Buat password baru sebelum melanjutkan.'
                            : 'Masukkan password saat ini, lalu buat password baru untuk mengakhiri sesi lain pada akun ini.' }}
                    </p>
                </div>

                <div class="rounded-xl border border-outline bg-surface p-4 text-sm text-ink-muted">
                    <p class="font-medium text-ink">
                        Masuk sebagai: <strong class="text-brand-deep">{{ auth()->user()->nama }}</strong> (<span class="font-mono">{{ auth()->user()->username }}</span>)
                    </p>
                </div>

                @if ($errors->any())
                    <x-alert jenis="error">
                        <ul class="space-y-1">
                            @foreach ($errors->all() as $pesan)
                                <li>{{ $pesan }}</li>
                            @endforeach
                        </ul>
                    </x-alert>
                @endif

                <form method="POST" action="{{ route('password.change.update') }}" class="space-y-5">
                    @csrf

                    @unless (auth()->user()->must_change_password)
                        <div>
                            <label for="current_password" class="label">Password saat ini</label>
                            <input
                                id="current_password"
                                name="current_password"
                                type="password"
                                required
                                autocomplete="current-password"
                                class="input mt-1 w-full"
                            >
                        </div>
                    @endunless

                    <div x-data="{ tampil: false }">
                        <label for="password" class="label">Password Baru</label>
                        <div class="relative mt-1">
                            <input
                                id="password"
                                name="password"
                                type="password"
                                :type="tampil ? 'text' : 'password'"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                class="input pr-12 w-full"
                                placeholder="Minimal 8 karakter"
                            >
                            <button
                                type="button"
                                @click="tampil = !tampil"
                                class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-ink-subtle hover:text-ink transition-colors"
                                aria-label="Lihat password baru"
                                :aria-label="tampil ? 'Sembunyikan password baru' : 'Lihat password baru'"
                                aria-controls="password"
                                aria-pressed="false"
                                :aria-pressed="tampil"
                            >
                                <x-icon name="eye" :size="18" x-show="!tampil" />
                                <x-icon name="eye-off" :size="18" x-show="tampil" x-cloak />
                            </button>
                        </div>
                    </div>

                    <div x-data="{ tampil: false }">
                        <label for="password_confirmation" class="label">Konfirmasi Password Baru</label>
                        <div class="relative mt-1">
                            <input
                                id="password_confirmation"
                                name="password_confirmation"
                                type="password"
                                :type="tampil ? 'text' : 'password'"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                class="input pr-12 w-full"
                                placeholder="Ulangi password baru"
                            >
                            <button
                                type="button"
                                @click="tampil = !tampil"
                                class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-ink-subtle hover:text-ink transition-colors"
                                aria-label="Lihat konfirmasi password baru"
                                :aria-label="tampil ? 'Sembunyikan konfirmasi password baru' : 'Lihat konfirmasi password baru'"
                                aria-controls="password_confirmation"
                                aria-pressed="false"
                                :aria-pressed="tampil"
                            >
                                <x-icon name="eye" :size="18" x-show="!tampil" />
                                <x-icon name="eye-off" :size="18" x-show="tampil" x-cloak />
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-full font-extrabold">
                        Simpan password baru
                    </button>
                </form>

                <div class="pt-4 text-center border-t border-outline">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="inline-flex min-h-11 items-center text-sm font-semibold text-ink-muted hover:text-ink hover:underline">
                            Bukan akun Anda? Keluar
                        </button>
                    </form>
                </div>
            </div>
        </main>
    </div>
</x-layouts.guest>
