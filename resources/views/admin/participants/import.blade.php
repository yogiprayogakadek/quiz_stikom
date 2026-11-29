<x-layouts.admin judul="Impor peserta" keterangan="Tambahkan banyak akun sekaligus dari file CSV dan masukkan langsung ke kelas bila diperlukan.">
    <x-slot:aksi>
        <a href="{{ route('admin.participants.template') }}" class="btn btn-secondary">
            <x-icon name="download" :size="20" />
            Unduh contoh CSV
        </a>
        <a href="{{ route('admin.participants.index') }}" class="btn btn-ghost">
            <x-icon name="arrow-left" :size="20" />
            Kembali
        </a>
    </x-slot:aksi>

    <div class="grid gap-6 lg:grid-cols-[1fr_1.1fr]">
        <section class="card">
            <h2 class="text-2xl">Unggah file</h2>
            <p class="mt-2 text-base text-ink-muted">
                File CSV wajib memuat kolom <span class="font-mono text-base text-ink">nama</span> dan <span class="font-mono text-base text-ink">username</span>. Kolom <span class="font-mono text-base text-ink">email</span> dan <span class="font-mono text-base text-ink">password</span> bersifat opsional (password kosong dibuat otomatis 8 karakter).
            </p>
            <p class="mt-2 text-sm text-ink-muted">
                Username yang sudah terdaftar dengan nama yang sama akan ditautkan ke workspace ini tanpa mengubah password maupun email lama.
            </p>

            <x-import-progress>
                <form method="POST" action="{{ route('admin.participants.import.store') }}" enctype="multipart/form-data" class="mt-5 space-y-4" @submit="handleSubmit($event)">
                    @csrf
                    <div>
                        <label for="file" class="label">File CSV</label>
                        <input id="file" name="file" type="file" accept=".csv,text/csv" class="input py-2" required @change="handleFileSelect($event)" @error('file') aria-invalid="true" aria-describedby="file_error" @enderror>
                        <p class="help mt-1">Mendukung pemisah koma (<code>,</code>) maupun titik-koma (<code>;</code>) dari Microsoft Excel.</p>
                        @error('file') <p id="file_error" class="field-error">{{ $message }}</p> @enderror
                    </div>

                    @if (($kelasList ?? collect())->isNotEmpty())
                        <div>
                            <label for="kelas_id" class="label">Masukkan langsung ke kelas <span class="font-normal text-ink-subtle">(opsional)</span></label>
                            <select id="kelas_id" name="kelas_id" class="input" @error('kelas_id') aria-invalid="true" aria-describedby="kelas_id_error" @enderror>
                                <option value="">Jangan masukkan ke kelas dulu</option>
                                @foreach ($kelasList as $kelasItem)
                                    <option value="{{ $kelasItem->id }}" @selected((int) old('kelas_id') === (int) $kelasItem->id)>
                                        {{ $kelasItem->nama }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="help mt-1">Jika dipilih, seluruh baris yang berhasil diimpor langsung terdaftar sebagai anggota kelas tersebut.</p>
                            @error('kelas_id') <p id="kelas_id_error" class="field-error">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    <button type="submit" class="btn btn-primary" :disabled="uploading">
                        <x-icon name="upload" :size="20" />
                        <span x-text="uploading ? 'Mengimpor...' : 'Impor sekarang'">Impor sekarang</span>
                    </button>
                </form>
            </x-import-progress>

            <div class="mt-6 rounded-2xl bg-surface p-4 text-base text-ink-muted">
                <p class="font-bold text-ink">Yang terjadi saat impor</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    <li>Baris rusak dilewati dan dilaporkan beserta nomor barisnya.</li>
                    <li>Username duplikat di dalam file dilewati otomatis.</li>
                    <li>Ringkasan hasil tampil sekali setelah impor selesai.</li>
                    <li>File kredensial berisi password buatan sistem dapat diunduh di halaman ringkasan.</li>
                </ul>
            </div>
        </section>

        <section class="card">
            <h2 class="text-2xl">Contoh isi file</h2>
            <p class="mt-2 text-base text-ink-muted">Baris pertama wajib berisi nama kolom. Contoh di bawah hanya format, bukan data nyata.</p>

            <div class="mt-4 overflow-x-auto rounded-2xl border border-outline">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">nama</th>
                            <th scope="col">username</th>
                            <th scope="col">email</th>
                            <th scope="col">password</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Contoh Satu</td>
                            <td class="font-mono">contoh1</td>
                            <td class="font-mono">satu@contoh.com</td>
                            <td class="text-ink-muted">(kosong, dibuat otomatis)</td>
                        </tr>
                        <tr>
                            <td>Contoh Dua</td>
                            <td class="font-mono">contoh2</td>
                            <td class="text-ink-muted">(opsional)</td>
                            <td class="font-mono">rahasia123</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p class="mt-4 text-base text-ink-muted">
                Bila menyimpan dari Microsoft Excel, pilih format <strong>CSV UTF-8</strong>. Pemisah koma maupun titik-koma dikenali otomatis.
            </p>
        </section>
    </div>
</x-layouts.admin>
