@php
    $isEdit = $kamar !== null;
    $statusSaatIni = $kamar?->status_kamar ?? \App\Enums\StatusKamar::Kosong;

    $formatInputAngka = static function (mixed $nilai): ?string {
        if ($nilai === null || $nilai === '') {
            return null;
        }

        $teks = (string) $nilai;

        return str_contains($teks, '.') ? rtrim(rtrim($teks, '0'), '.') : $teks;
    };
@endphp

<form method="POST" action="{{ $action }}" novalidate>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="row g-3">
        <div class="col-md-4">
            <label for="no_kamar" class="label-mono form-label">Nomor Kamar <span class="text-danger">*</span></label>
            <input type="text"
                   id="no_kamar"
                   name="no_kamar"
                   maxlength="20"
                   value="{{ old('no_kamar', $kamar?->no_kamar) }}"
                   placeholder="Contoh: 101, A-12"
                   class="form-control @error('no_kamar') is-invalid @enderror"
                   @if (! $isEdit) autofocus @endif
                   required>
            @error('no_kamar')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-5">
            <label for="tipe" class="label-mono form-label">Tipe Kamar <span class="text-danger">*</span></label>
            <input type="text"
                   id="tipe"
                   name="tipe"
                   maxlength="50"
                   value="{{ old('tipe', $kamar?->tipe) }}"
                   placeholder="Contoh: Standard AC, Ekonomi, Deluxe"
                   class="form-control @error('tipe') is-invalid @enderror"
                   required>
            @error('tipe')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-3">
            <label for="kapasitas" class="label-mono form-label">Kapasitas (Orang) <span class="text-danger">*</span></label>
            <input type="number"
                   id="kapasitas"
                   name="kapasitas"
                   min="1"
                   step="1"
                   value="{{ old('kapasitas', $kamar?->kapasitas) }}"
                   placeholder="Contoh: 1"
                   class="form-control @error('kapasitas') is-invalid @enderror"
                   required>
            @error('kapasitas')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12">
            <label for="fasilitas" class="label-mono form-label">Fasilitas</label>
            <textarea id="fasilitas"
                      name="fasilitas"
                      rows="3"
                      maxlength="1000"
                      placeholder="Contoh: kasur, lemari, meja belajar, AC"
                      class="form-control @error('fasilitas') is-invalid @enderror">{{ old('fasilitas', $kamar?->fasilitas) }}</textarea>
            <div class="form-text">Opsional. Tuliskan rincian fasilitas yang tersedia di kamar.</div>
            @error('fasilitas')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12 pt-2">
            <div class="label-mono mb-2">Tarif Sewa</div>
            <div class="alert alert-light border mb-3 py-2 px-3" style="font-size:.875rem">
                Isi tarif untuk periode yang ditawarkan. Kosongkan periode yang tidak tersedia.
                <strong>Minimal satu tarif wajib diisi.</strong>
            </div>

            <div class="row g-3">
                @foreach (\App\Models\Kamar::periodeTarif() as $kolom => $label)
                    <div class="col-md-4">
                        <label for="{{ $kolom }}" class="label-mono form-label">Tarif {{ $label }}</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-secondary">Rp</span>
                            <input type="number"
                                   id="{{ $kolom }}"
                                   name="{{ $kolom }}"
                                   step="0.01"
                                   min="0.01"
                                   value="{{ old($kolom, $formatInputAngka($kamar?->{$kolom})) }}"
                                   placeholder="Kosongkan bila tidak ditawarkan"
                                   class="form-control @error($kolom) is-invalid @enderror">
                            @error($kolom)
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="col-12 pt-2">
            <div class="border rounded-3 p-3 bg-light">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="label-mono">Status Kamar:</span>
                    <x-badge-status :status="$statusSaatIni" />
                    @if (! $isEdit)
                        <span class="text-secondary" style="font-size:.8125rem">
                            (ditetapkan otomatis; berubah melalui proses pemesanan)
                        </span>
                    @elseif ($statusSaatIni !== \App\Enums\StatusKamar::Kosong)
                        <span class="text-secondary" style="font-size:.8125rem">
                            Status kamar saat ini <strong>{{ $statusSaatIni->label() }}</strong>. Status hanya berubah melalui proses pemesanan, check-in, atau check-out.
                        </span>
                    @else
                        <span class="text-secondary" style="font-size:.8125rem">
                            Status tidak dapat diubah secara manual melalui form ini.
                        </span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 border-top app-form-actions">
        <button type="submit" class="btn btn-nestora px-4">
            {{ $isEdit ? 'Simpan Perubahan' : 'Simpan' }}
        </button>
        <a href="{{ route('pengelola.kamar.index') }}" class="btn btn-outline-nestora px-4">Batal</a>
    </div>
</form>
