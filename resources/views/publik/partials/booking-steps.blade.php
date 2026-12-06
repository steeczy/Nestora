<section class="public-section public-steps">
    <div class="container">
        <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4 mb-lg-5">
            <div>
                <span class="public-section-label">Cara Pemesanan</span>
                <h2 class="public-section-title mt-2 mb-0">Proses pemesanan yang mudah.</h2>
            </div>
        </div>

        <div class="row g-4">
            @php
                $steps = [
                    ['Pilih Kamar', 'Lihat kamar kosong dan pilih yang sesuai kebutuhanmu.'],
                    ['Ajukan Pemesanan', 'Isi formulir pemesanan dengan data yang benar.'],
                    ['Tunggu Persetujuan', 'Pengelola akan memeriksa pengajuan pemesananmu.'],
                    ['Aktivasi Akun', 'Setelah disetujui, ikuti proses aktivasi akun dan check-in.'],
                ];
            @endphp

            @foreach ($steps as $index => $step)
                <div class="col-12 col-md-6 col-lg-3">
                    <div class="public-step-card h-100 p-4 rounded-4 bg-white shadow-sm position-relative">
                        <span class="public-step-number position-absolute top-0 end-0 m-3">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                        <h3 class="h5 fw-semibold mb-2 mt-4">{{ $step[0] }}</h3>
                        <p class="public-body-small text-secondary mb-0">{{ $step[1] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>
