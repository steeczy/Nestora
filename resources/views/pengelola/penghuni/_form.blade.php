@php
    $isEdit = $penghuni !== null;
@endphp

<form method="POST" action="{{ $action }}" novalidate>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="row g-3">
        <div class="col-12">
            <label for="name" class="label-mono form-label">Nama Lengkap <span class="text-danger">*</span></label>
            <input type="text"
                   id="name"
                   name="name"
                   maxlength="255"
                   value="{{ old('name', $penghuni?->name) }}"
                   placeholder="Contoh: Budi Santoso"
                   class="form-control @error('name') is-invalid @enderror"
                   @if (! $isEdit) autofocus @endif
                   required>
            @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12 col-md-6">
            <label for="email" class="label-mono form-label">Email <span class="text-danger">*</span></label>
            <input type="email"
                   id="email"
                   name="email"
                   maxlength="255"
                   value="{{ old('email', $penghuni?->email) }}"
                   placeholder="Contoh: budi@example.com"
                   class="form-control @error('email') is-invalid @enderror"
                   required>
            @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            @if ($isEdit)
                <div class="form-text">Mengubah email tidak mengubah alamat email pada data pemesanan lama.</div>
            @endif
        </div>

        <div class="col-12 col-md-6">
            <label for="no_hp" class="label-mono form-label">Nomor HP <span class="text-danger">*</span></label>
            <input type="tel"
                   id="no_hp"
                   name="no_hp"
                   maxlength="20"
                   value="{{ old('no_hp', $penghuni?->no_hp) }}"
                   placeholder="Contoh: 081234567890"
                   class="form-control @error('no_hp') is-invalid @enderror"
                   required>
            @error('no_hp')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            <div class="form-text">Gunakan format nomor Indonesia diawali 08, 10–13 digit angka.</div>
        </div>

        <div class="col-12">
            <div class="border rounded-3 p-3 bg-light app-text-meta text-secondary">
                @if (! $isEdit)
                    Akun akan dibuat dengan status <strong>Menunggu Aktivasi</strong> dan role <strong>Penghuni</strong>.
                    Penghuni akan menerima email aktivasi untuk menetapkan kata sandi sendiri sebelum dapat masuk.
                @else
                    Perubahan profil hanya memengaruhi data akun penghuni saat ini dan tidak mengubah snapshot
                    identitas pada data pemesanan lama.
                @endif
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 border-top app-form-actions">
        <button type="submit" class="btn btn-nestora px-4">
            {{ $isEdit ? 'Simpan Perubahan' : 'Simpan' }}
        </button>
        <a href="{{ $isEdit ? route('pengelola.penghuni.show', $penghuni) : route('pengelola.penghuni.index') }}"
           class="btn btn-outline-nestora px-4">
            Batal
        </a>
    </div>
</form>
