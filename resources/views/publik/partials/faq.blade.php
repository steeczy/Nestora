<section id="faq" class="public-section public-faq">
    <div class="container">
        <div class="public-faq-card rounded-4 p-4 p-lg-5">
            <div class="row g-4 g-lg-5">
                <div class="col-lg-4">
                    <span class="public-section-label">FAQ</span>
                    <h2 class="public-section-title mt-2 mb-3">Pertanyaan yang sering diajukan.</h2>
                    <p class="public-body-text mb-0">Jawaban berikut mengacu pada alur sistem Nestora yang telah ditetapkan.</p>
                </div>
                <div class="col-lg-8">
                    <div class="accordion accordion-flush" id="publicFaqAccordion">
                        @php
                            $faqs = [
                                [
                                    'Periode sewa apa yang tersedia?',
                                    'Nestora mendukung periode sewa harian, mingguan, dan bulanan. Setiap kamar dapat menawarkan sebagian atau seluruh periode sewa, sesuai data yang tercatat.'
                                ],
                                [
                                    'Apakah calon penghuni harus login untuk melihat kamar?',
                                    'Tidak. Halaman publik dapat diakses tanpa login untuk melihat informasi kamar yang tersedia.'
                                ],
                                [
                                    'Bagaimana proses pengajuan pemesanan?',
                                    'Calon penghuni memilih kamar, mengisi formulir pemesanan, lalu menunggu keputusan persetujuan dari pengelola.'
                                ],
                                [
                                    'Apa yang terjadi setelah pemesanan disetujui?',
                                    'Calon penghuni mengikuti proses aktivasi akun dan check-in sesuai alur sistem yang ditetapkan.'
                                ],
                            ];
                        @endphp

                        @foreach ($faqs as $index => $faq)
                            <div class="accordion-item border-0 border-bottom bg-transparent">
                                <h3 class="accordion-header">
                                    <button class="accordion-button {{ $index === 0 ? '' : 'collapsed' }} public-faq-button shadow-none bg-transparent" type="button" data-bs-toggle="collapse" data-bs-target="#faqCollapse{{ $index }}" aria-expanded="{{ $index === 0 ? 'true' : 'false' }}" aria-controls="faqCollapse{{ $index }}">
                                        {{ $faq[0] }}
                                    </button>
                                </h3>
                                <div id="faqCollapse{{ $index }}" class="accordion-collapse collapse {{ $index === 0 ? 'show' : '' }}" data-bs-parent="#publicFaqAccordion">
                                    <div class="accordion-body public-body-text pt-0 pb-4">
                                        {{ $faq[1] }}
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
