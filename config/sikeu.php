<?php

return [

    // Kode rekening => jenis belanja yang boleh dipakai. Rekening di luar daftar menerima jenis apa pun.
    'jenis_per_rekening' => [
        '510201010024' => ['atk'],
        '510201010025' => ['kertas'],
        '510201010026' => ['cetak'],
        '510201010029' => ['tinta'],
        '510201010052' => ['mamin'],
        '510202010003' => ['narasumber'],
        '510202010004' => ['honor_tim'],
        '510202010016' => ['tenaga_kasar'],
        '510202010029' => ['tenaga_ahli'],
        '510202010055' => ['jasa_video'],
        '510202010063' => ['lisensi'],
        '510202010064' => ['pengiriman'],
        '510202010090' => ['gaji_pppk'],
        '510202020021' => ['iuran_pppk'],
        '510202020029' => ['iuran_pppk'],
        '510202020037' => ['iuran_pppk'],
        '510202150002' => ['lisensi'],
        '510203020405' => ['pemeliharaan'],
        '510203020409' => ['pemeliharaan'],
        '510204010001' => ['perjadin'],
    ],
    // Batas mendaftarkan kegiatan mendesak: hari kerja (Senin-Jumat) sesudah tanggal selesai.
    'batas_mendesak' => 3,
    // Ukuran maksimal satu unggahan dokumen SPJ.
    'maks_kb' => 300,
];