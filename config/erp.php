<?php

/*
| Pemetaan akun untuk jurnal otomatis. Kode akun bisa diubah di sini
| bila Daftar Akun diganti, tanpa mengubah kode program.
*/
return [
    'company' => [
        'name' => 'Omah Visual Kamera',
        'tagline' => 'Persewaan Alat Multimedia & Visual',
        'address' => 'Jl. Terusan Kesatrian No. 22, Bunul, Malang',
    ],

    // Denda keterlambatan otomatis: jam terlambat x (harga 24 jam / 24) per unit
    'late_fee' => [
        'grace_minutes' => 30,  // toleransi keterlambatan tanpa denda
        'round_to' => 1000,     // dibulatkan ke atas ke kelipatan ini
    ],

    // Akun beban yang hanya diisi otomatis oleh sistem (tidak muncul di form Pengeluaran)
    'auto_expense_accounts' => ['51000', '56000', '57000', '61000', '67000', '67100'],

    // Area GA: akun beban default saat realisasi pengajuan / biaya kendaraan (bisa diganti di form)
    'ga' => [
        'request_expense' => [
            'maintenance' => '68000', // Beban Air, Kebersihan & Keamanan (perawatan gedung/fasilitas)
            'cctv' => '68000',
            'kendaraan' => '64000',   // Beban Transportasi
            'pengadaan' => '63000',   // Beban ATK & Administrasi (barang habis pakai)
            'lainnya' => '69900',
        ],
        'vehicle_expense' => '64000',
        'cctv_check_reminder_days' => 7, // pengingat bila CCTV belum dicek selama N hari
    ],

    'accounts' => [
        'cash' => '11100',               // Kas Tunai
        'receivable' => '11400',         // Piutang Usaha
        'employee_advance' => '11420',   // Piutang Karyawan (Kasbon)
        'customer_deposit' => '21200',
        'salary_payable' => '21300',     // Hutang Gaji   // Uang Muka / DP Pelanggan
        'investor_payable' => '21400',   // Hutang Bagi Hasil Investor
        'opening_equity' => '31000',     // Modal Disetor (penyeimbang saldo awal)
        'retained_earnings' => '32000',  // Laba Ditahan
        'current_earnings' => '33000',   // Laba (Rugi) Tahun Berjalan
        'rental_revenue' => '41000',     // Pendapatan Sewa
        'rental_discount' => '41100',    // Diskon Sewa
        'penalty_revenue' => '42000',    // Pendapatan Denda
        'other_income' => '43000',       // Pendapatan Lain-lain (DP hangus, dll)
        'maintenance_expense' => '53000',// Beban Maintenance
        'investor_expense' => '56000',   // Beban Bagi Hasil Investor
        'loss_expense' => '57000',
        'salary_expense' => '61000',     // Beban Gaji Karyawan       // Beban Kehilangan / Penghapusan Aset
    ],

    // ===== Marketing & CRM =====
    'marketing' => [
        // Batas segmentasi RFM (R = hari sejak sewa terakhir, F = jumlah sewa)
        'rfm' => [
            'active_days' => 60,     // dianggap masih aktif / baru
            'loyal_days' => 90,
            'risk_days' => 180,      // lewat dari ini = tidak aktif
            'vip_rentals' => 8,
            'loyal_rentals' => 4,
        ],
        'ad_account' => '54000',        // biaya iklan berbayar
        'marketing_account' => '55000', // hampers, endorse, konten, event, dll
        // Template pesan WhatsApp ({nama} diganti nama customer)
        'wa_templates' => [
            'ulang_tahun' => 'Halo kak {nama}, selamat ulang tahun dari Omah Visual! 🎉 Semoga sehat & sukses selalu. Ada hadiah diskon spesial buat kakak bulan ini, langsung chat kami ya.',
            'winback' => 'Halo kak {nama}, sudah lama nih nggak sewa di Omah Visual. Kami kangen! Ada promo khusus buat kakak, mau info lengkapnya?',
            'review' => 'Halo kak {nama}, terima kasih sudah sewa di Omah Visual. Gimana pengalaman pakai alatnya? Boleh minta review/testimoni singkatnya ya kak 🙏',
            'konfirmasi' => 'Halo kak {nama}, mengingatkan jadwal pengambilan alat di Omah Visual besok. Jangan lupa bawa jaminan ya kak.',
            'tagihan' => 'Halo kak {nama}, mengingatkan masih ada sisa pembayaran sewa di Omah Visual. Terima kasih kak 🙏',
            'hampers' => 'Halo kak {nama}, sebagai terima kasih karena sudah setia sewa di Omah Visual, kami ada hampers spesial untuk kakak! Boleh konfirmasi alamat pengirimannya kak?',
            'umum' => 'Halo kak {nama}, ',
        ],
    ],
];
