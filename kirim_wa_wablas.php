<?php
require 'koneksi.php';

// KONFIGURASI WABLAS (Sesuaikan dengan menu Kunci API di Wablas)
define('WABLAS_DOMAIN', 'https://jkt.wablas.com'); // Sesuai badge "Server jkt" di dashboard
define('WABLAS_TOKEN', 'b8Ic5aStI8PHJOD1WsXfoMvaxp8HFoaeQ9KeLxkrDTTK3ViVsPQySSo'); // Jika pakai Secret Key, formatnya: TOKEN.SECRET_KEY

function kirimWablas($nomorTujuan, $pesan) {
    // Pastikan format nomor 628xxx
    $hp = preg_replace('/[^0-9]/', '', $nomorTujuan);
    if (substr($hp, 0, 1) === '0') {
        $hp = '62' . substr($hp, 1);
    }

    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL => WABLAS_DOMAIN . '/api/send-message',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => http_build_query([
            'phone' => $hp,
            'message' => $pesan,
        ]),
        CURLOPT_HTTPHEADER => [
            'Authorization: ' . WABLAS_TOKEN,
            'Content-Type: application/x-www-form-urlencoded'
        ],
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_SSL_VERIFYPEER => 0,
    ]);

    $response = curl_exec($curl);
    curl_close($curl);
    return json_decode($response, true);
}

$tanggal = $_POST['tanggal'] ?? $_GET['tanggal'] ?? date('Y-m-d');
$logKirim = [];

// Proses kirim otomatis saat tombol ditekan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kirim_semua'])) {
    $waliRes = supabaseRequest('wali_kelas?select=*&order=kelas.asc');
    $daftarWali = $waliRes['status'] ? $waliRes['data'] : [];

    // Ambil semua presensi pada tanggal dipilih
    $presensiRes = supabaseRequest("presensi?tanggal=eq.$tanggal&select=siswa_id,status");
    $presensiMap = [];
    if ($presensiRes['status']) {
        foreach ($presensiRes['data'] as $p) {
            $presensiMap[$p['siswa_id']] = strtolower($p['status'] ?? 'hadir');
        }
    }

    foreach ($daftarWali as $wali) {
        $kelas = $wali['kelas'];
        $noWa = $wali['no_wa'] ?? '';
        $namaWali = $wali['nama_walikelas'] ?? 'Bapak/Ibu Wali Kelas';

        if (empty($noWa)) {
            $logKirim[] = "❌ <strong>$kelas</strong>: Gagal (Nomor WA wali kelas kosong di database)";
            continue;
        }

        // Ambil siswa di kelas ini
        $kelasUrl = urlencode($kelas);
        $siswaRes = supabaseRequest("siswa?kelas=eq.$kelasUrl&select=id,nama&order=nama.asc");
        $siswaKelas = $siswaRes['status'] ? $siswaRes['data'] : [];

        $hadir = 0; $sakit = []; $izin = []; $alpa = [];
        foreach ($siswaKelas as $s) {
            $st = $presensiMap[$s['id']] ?? 'alpa';
            if ($st === 'hadir' || $st === 'terlambat') $hadir++;
            elseif ($st === 'sakit') $sakit[] = $s['nama'];
            elseif ($st === 'izin') $izin[] = $s['nama'];
            else $alpa[] = $s['nama'];
        }

        $tglIndo = date('d-m-Y', strtotime($tanggal));
        $pesan  = "*LAPORAN PRESENSI HARIAN*\n";
        $pesan .= "SMK NU 1 KEDUNGPRING\n";
        $pesan .= "-----------------------------------\n";
        $pesan .= "Kelas : *$kelas*\n";
        $pesan .= "Tanggal : *$tglIndo*\n";
        $pesan .= "Wali Kelas : $namaWali\n\n";
        $pesan .= "✅ Hadir : $hadir siswa\n";
        $pesan .= "🤒 Sakit : " . count($sakit) . " siswa\n";
        $pesan .= "📩 Izin : " . count($izin) . " siswa\n";
        $pesan .= "❌ Alpa/Belum Scan : " . count($alpa) . " siswa\n";

        if (!empty($sakit)) $pesan .= "\n*Sakit:*\n- " . implode("\n- ", $sakit) . "\n";
        if (!empty($izin))  $pesan .= "\n*Izin:*\n- " . implode("\n- ", $izin) . "\n";
        if (!empty($alpa))  $pesan .= "\n*Belum Hadir:*\n- " . implode("\n- ", $alpa) . "\n";

        $hasil = kirimWablas($noWa, $pesan);
        if (!empty($hasil['status']) && $hasil['status'] == true) {
            $logKirim[] = "✅ <strong>$kelas</strong> ($namaWali - $noWa): Terkirim!";
        } else {
            $errMsg = $hasil['message'] ?? 'Periksa Token/Status Perangkat Wablas';
            $logKirim[] = "⚠️ <strong>$kelas</strong> ($noWa): Gagal ($errMsg)";
        }

        sleep(2); // Jeda 2 detik antar kelas agar nomor WA aman dari blokir spam
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kirim WA Otomatis - Wablas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-4" style="max-width: 650px;">
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h4 class="fw-bold mb-3">Broadcast Rekap Presensi (Wablas Otomatis)</h4>
            <p class="text-muted small">Sistem akan membaca data presensi dari Supabase dan mengirim rekapan otomatis ke nomor WA masing-masing Wali Kelas.</p>

            <form method="POST" class="mb-3">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Pilih Tanggal Rekap:</label>
                    <input type="date" name="tanggal" class="form-control" value="<?= htmlspecialchars($tanggal) ?>" required>
                </div>
                <button type="submit" name="kirim_semua" class="btn btn-success w-100 fw-bold" onclick="return confirm('Kirim laporan WA ke semua Wali Kelas sekarang?')">
                    🚀 Kirim Otomatis ke Semua Wali Kelas
                </button>
            </form>

            <?php if (!empty($logKirim)): ?>
                <hr>
                <h6>Hasil Pengiriman:</h6>
                <ul class="list-group">
                    <?php foreach ($logKirim as $log): ?>
                        <li class="list-group-item small"><?= $log ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>