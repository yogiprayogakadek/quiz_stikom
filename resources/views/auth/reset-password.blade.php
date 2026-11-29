@php($loginOrganization = $organization ?? null)

<x-layouts.guest judul="Reset Password">
    <div class="flex min-h-screen items-center justify-center bg-surface-sunken px-5 py-12 sm:px-8">
        <main class="w-full max-w-md" x-data="{ tampilBaru: false, tampilUlang: false }">
            <div class="mb-6 flex items-center justify-center gap-3">
                <x-brand-mark :settings="$appSettings" size="xl" :alt="'Logo '.$appSettings->site_name" />
                <span class="font-display text-2xl font-extrabold tracking-tight text-ink">{{ $loginOrganization?->name ?? $appSettings->site_name }}</span>
            </div>

            <div class="card border border-outline bg-page p-6 sm:p-8 shadow-lift space-y-6">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-brand-deep">Keamanan akun</p>
                    <h1 class="mt-1.5 font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-ink">Buat password baru</h1>
                    <p class="mt-2 text-sm leading-relaxed text-ink-muted">
                        Tautan ini hanya berlaku sekali. Setelah password disimpan, semua sesi lama pada akun ini akan berakhir.
                    </p>
                </div>

                @if (filled($email))
                    <div class="rounded-xl border border-outline bg-surface p-3.5 text-sm text-ink-muted">
                        <p class="font-medium text-ink">
                            Akun: <strong class="text-brand-deep">{{ $email }}</strong>
                        </p>
                    </div>
                @endif

                @if ($errors->any())
                    <x-alert jenis="error">
                        <ul class="space-y-1">
                            @foreach ($errors->all() as $pesan)
                                <li>{{ $pesan }}</li>
                            @endforeach
                        </ul>
                    </x-alert>
                @endif

                <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <input type="hidden" name="email" value="{{ $email }}">

                    <div>
                        <label for="password" class="label">Password baru</label>
                        <div class="relative mt-1">
                            <input
                                id="password"
                                name="password"
                                type="password"
                                :type="tampilBaru ? 'text' : 'password'"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Minimal 8 karakter"
                                class="input pr-12 w-full"
                                @error('password') aria-invalid="true" aria-describedby="reset_password_error" @enderror
                            >
                            <button
                                type="button"
                                @click="tampilBaru = !tampilBaru"
                                class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-ink-subtle hover:text-ink transition-colors"
                                aria-label="Lihat password baru"
                                :aria-label="tampilBaru ? 'Sembunyikan password baru' : 'Lihat password baru'"
                                aria-controls="password"
                                aria-pressed="false"
                                :aria-pressed="tampilBaru"
                            >
                                <x-icon name="eye" :size="18" x-show="!tampilBaru" />
                                <x-icon name="eye-off" :size="18" x-show="tampilBaru" x-cloak />
                            </button>
                        </div>
                        @error('password') <p id="reset_password_error" class="field-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="password_confirmation" class="label">Ulangi password baru</label>
                        <div class="relative mt-1">
                            <input
                                id="password_confirmation"
                                name="password_confirmation"
                                type="password"
                                :type="tampilUlang ? 'text' : 'password'"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Ulangi password baru"
                                class="input pr-12 w-full"
                            >
                            <button
                                type="button"
                                @click="tampilUlang = !tampilUlang"
                                class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-ink-subtle hover:text-ink transition-colors"
                                aria-label="Lihat konfirmasi password"
                                :aria-label="tampilUlang ? 'Sembunyikan konfirmasi password' : 'Lihat konfirmasi password'"
                                aria-controls="password_confirmation"
                                aria-pressed="false"
                                :aria-pressed="tampilUlang"
                            >
                                <x-icon name="eye" :size="18" x-show="!tampilUlang" />
                                <x-icon name="eye-off" :size="18" x-show="tampilUlang" x-cloak />
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-full font-extrabold">
                        Simpan password baru
                    </button>
                </form>

                <div class="border-t border-outline pt-4 text-center">
                    <a href="{{ $loginOrganization ? route('organizations.login', $loginOrganization) : route('home') }}" class="inline-flex min-h-11 items-center text-sm font-bold text-brand-deep underline-offset-2 hover:underline">
                        Kembali ke login
                    </a>
                </div>
            </div>
        </main>
    </div>
</x-layouts.guest>
