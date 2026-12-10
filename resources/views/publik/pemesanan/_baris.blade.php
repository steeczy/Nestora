@php
    $i = $i ?? 0;
    $baris = $baris ?? [];
    $adaError = $adaError ?? false;
    $idKamarTerpilih = (string) ($baris['id_kamar'] ?? '');
    $jenisTerpilih = (string) ($baris['jenis_sewa'] ?? '');
    $prefix = "details.{$i}";
@endphp

<div class="baris-kamar border rounded-3 p-3 mb-3 {{ $adaError ? 'border-danger' : '' }}" data-indeks="{{ $i }}">
    <div class="d-flex align-items-center justify-content-between mb-2">
        <span class="label-mono">Kamar {{ is_int($i) ? $i + 1 : '' }}</span>
        @if ($i !== 0)
            <button type="button" class="btn btn-sm btn-outline-danger hapus-baris">Hapus</button>
        @endif
    </div>

    <div class="row g-3">
        <div class="col-md-6">
            <label for="kamar-{{ $i }}" class="label-mono d-block mb-1">Kamar <span class="text-danger">*</span></label>
            <select id="kamar-{{ $i }}" name="details[{{ $i }}][id_kamar]"
                    class="form-select pilih-kamar @error("{$prefix}.id_kamar") is-invalid @enderror" required>
                <option value="" disabled {{ $idKamarTerpilih === '' ? 'selected' : '' }}>Pilih kamar</option>
                @foreach ($kamarPilihan as $opsiKamar)
                    <option value="{{ $opsiKamar->getKey() }}" {{ $idKamarTerpilih === (string) $opsiKamar->getKey() ? 'selected' : '' }}>
                        Kamar {{ $opsiKamar->no_kamar }} — {{ $opsiKamar->tipe }} ({{ $opsiKamar->kapasitas }} orang)
                    </option>
                @endforeach
            </select>
            @error("{$prefix}.id_kamar")
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-6">
            <label for="jenis-{{ $i }}" class="label-mono d-block mb-1">Jenis sewa <span class="text-danger">*</span></label>
            <select id="jenis-{{ $i }}" name="details[{{ $i }}][jenis_sewa]"
                    class="form-select pilih-jenis-sewa @error("{$prefix}.jenis_sewa") is-invalid @enderror"
                    data-terpilih="{{ $jenisTerpilih }}" required>
                @php
                    $tarifKamar = $tarifPerKamar[$idKamarTerpilih] ?? [];
                @endphp
                <option value="" disabled {{ $jenisTerpilih === '' ? 'selected' : '' }}>Pilih jenis sewa</option>
                @foreach ($tarifKamar as $nilai => $tarif)
                    <option value="{{ $nilai }}" {{ $jenisTerpilih === $nilai ? 'selected' : '' }}>
                        {{ $tarif['label'] }} — {{ $tarif['harga'] }}
                    </option>
                @endforeach
            </select>
            @error("{$prefix}.jenis_sewa")
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            <div class="form-text info-tarif"></div>
        </div>

        <div class="col-md-6">
            <label for="checkin-{{ $i }}" class="label-mono d-block mb-1">Tanggal check-in <span class="text-danger">*</span></label>
            <input id="checkin-{{ $i }}" name="details[{{ $i }}][tgl_checkin]" type="date"
                   value="{{ $baris['tgl_checkin'] ?? '' }}"
                   class="form-control @error("{$prefix}.tgl_checkin") is-invalid @enderror" required>
            @error("{$prefix}.tgl_checkin")
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-6">
            <label for="checkout-{{ $i }}" class="label-mono d-block mb-1">Tanggal check-out <span class="text-danger">*</span></label>
            <input id="checkout-{{ $i }}" name="details[{{ $i }}][tgl_checkout]" type="date"
                   value="{{ $baris['tgl_checkout'] ?? '' }}"
                   class="form-control @error("{$prefix}.tgl_checkout") is-invalid @enderror" required>
            @error("{$prefix}.tgl_checkout")
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </div>
</div>
