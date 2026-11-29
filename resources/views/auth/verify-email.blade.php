<x-layouts.guest judul="Verifikasi Email">
    <div class="flex min-h-screen items-center justify-center bg-surface-sunken px-5 py-12 sm:px-8">
        <main class="w-full max-w-lg">
            <div class="mb-6 flex items-center justify-center gap-3">
                <x-brand-mark :settings="$appSettings" size="xl" :alt="'Logo '.$appSettings->site_name" />
                <span class="font-display text-2xl font-extrabold tracking-tight text-ink">{{ $appSettings->site_name }}</span>
            </div>

            <div class="card border border-outline bg-page p-6 sm:p-8 shadow-lift space-y-6">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-brand-deep">Verifikasi email</p>
                    <h1 class="mt-1.5 font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-ink">Periksa kotak masuk</h1>
                    <p class="mt-2 text-sm leading-relaxed text-ink-muted">
                        Tautan verifikasi sudah dikirim ke <strong class="text-ink">{{ auth()->user()->email }}</strong>.
                        Buka tautan tersebut untuk mengaktifkan akun Anda.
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

                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button type="submit" class="btn btn-primary w-full font-extrabold">
                        Kirim ulang tautan verifikasi
                    </button>
                </form>

                <p class="text-sm leading-relaxed text-ink-muted">
                    Tidak menerima email? Periksa folder spam. Jika alamat email keliru, minta pengelola memperbarui data akun Anda.
                </p>

                <div class="border-t border-outline pt-4 text-center">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="inline-flex min-h-11 items-center text-sm font-semibold text-ink-muted hover:text-ink hover:underline">
                            Keluar dari akun
                        </button>
                    </form>
                </div>
            </div>
        </main>
    </div>
</x-layouts.guest>
