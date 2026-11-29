@php($loginOrganization = $organization ?? null)

<x-layouts.guest judul="Lupa Password">
    <div class="flex min-h-screen items-center justify-center bg-surface-sunken px-5 py-12 sm:px-8">
        <main class="w-full max-w-md">
            <div class="mb-6 flex items-center justify-center gap-3">
                <x-brand-mark :settings="$appSettings" size="xl" :alt="'Logo '.$appSettings->site_name" />
                <span class="font-display text-2xl font-extrabold tracking-tight text-ink">{{ $loginOrganization?->name ?? $appSettings->site_name }}</span>
            </div>

            <div class="card border border-outline bg-page p-6 sm:p-8 shadow-lift space-y-6">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-brand-deep">Pemulihan akun</p>
                    <h1 class="mt-1.5 font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-ink">Lupa password?</h1>
                    <p class="mt-2 text-sm leading-relaxed text-ink-muted">
                        Masukkan email yang terdaftar pada akun Anda. Tautan untuk membuat password baru akan dikirim ke alamat tersebut.
                    </p>
                </div>

                @if (session('sukses'))
                    <x-alert jenis="success">{{ session('sukses') }}</x-alert>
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

                <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
                    @csrf

                    <div>
                        <label for="email" class="label">Email</label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value="{{ old('email') }}"
                            required
                            autofocus
                            maxlength="255"
                            autocomplete="email"
                            placeholder="nama@contoh.com"
                            class="input mt-1 w-full"
                            @error('email') aria-invalid="true" aria-describedby="forgot_email_error" @enderror
                        >
                        @error('email') <p id="forgot_email_error" class="field-error">{{ $message }}</p> @enderror
                    </div>

                    <button type="submit" class="btn btn-primary w-full font-extrabold">
                        Kirim tautan reset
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
