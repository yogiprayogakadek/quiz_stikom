<x-layouts.guest judul="Maintenance">
    <main class="flex min-h-screen items-center justify-center bg-surface-sunken px-5 py-12">
        <section class="card w-full max-w-xl border border-outline bg-page p-7 sm:p-10 text-center shadow-lift" aria-labelledby="maintenance-title">
            <div class="mx-auto flex justify-center">
                <x-brand-mark :settings="$appSettings" size="xl" :alt="'Logo '.$appSettings->site_name" />
            </div>
            <p class="mt-4 text-xs font-bold uppercase tracking-wider text-sun-deep">Pemeliharaan Layanan</p>
            <h1 id="maintenance-title" class="mt-2 font-display text-2xl sm:text-3xl font-extrabold tracking-tight text-ink">
                Sistem sedang dalam pemeliharaan
            </h1>
            <p class="mx-auto mt-3 max-w-prose text-base leading-relaxed text-ink-muted">
                {{ $maintenance->maintenance_message }}
            </p>
            <div class="mt-6 border-t border-outline pt-4 text-sm text-ink-subtle">
                Tidak perlu menyegarkan halaman berulang kali. Silakan coba kembali beberapa saat lagi.
            </div>
        </section>
    </main>
</x-layouts.guest>
