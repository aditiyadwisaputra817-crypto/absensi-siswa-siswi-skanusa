<?php
require 'koneksi.php';

$tanggal = $_GET['tanggal'] ?? date('Y-m-d');
$kelasTerpilih = $_GET['kelas'] ?? '';

// 1. Ambil daftar wali kelas untuk dropdown & nomor WA tujuan
$waliRes = supabaseRequest('wali_kelas?select=*&order=kelas.asc');
$daftarWali = $waliRes['status'] ? $waliRes['data'] : [];

if (empty($kelasTerpilih) && !empty($daftarWali)) {
    $kelasTerpilih = $daftarWali[0]['kelas'];
}

// Cari data wali kelas yang dipilih
$infoWali = null;
foreach ($daftarWali as $w) {
    if ($w['kelas'] === $kelasTerpilih) {
        $infoWali = $w;
        break;
    }
}

// 2. Ambil semua siswa di kelas tersebut
$kelasUrl = urlencode($kelasTerpilih);
$siswaRes = supabaseRequest("siswa?kelas=eq.$kelasUrl&select=id,nis,nama&order=nama.asc");
$daftarSiswa = $siswaRes['status'] ? $siswaRes['data'] : [];

// 3. Ambil data presensi pada tanggal tersebut
$presensiRes = supabaseRequest("presensi?tanggal=eq.$tanggal&select=siswa_id,status,waktu_masuk");
$presensiMap = [];
if ($presensiRes['status']) {
    foreach ($presensiRes['data'] as $p) {
        $presensiMap[$p['siswa_id']] = $p;
    }
}

// 4. Olah rekapitulasi
$hadir = 0;
$sakit = [];
$izin = [];
$alpa = [];

foreach ($daftarSiswa as $s) {
    $id = $s['id'];
    if (isset($presensiMap[$id])) {
        $st = strtolower($presensiMap[$id]['status'] ?? 'hadir');
        if ($st === 'hadir' || $st === 'terlambat') {
            $hadir++;
        } elseif ($st === 'sakit') {
            $sakit[] = $s['nama'];
        } elseif ($st === 'izin') {
            $izin[] = $s['nama'];
        } else {
            $alpa[] = $s['nama'];
        }
    } else {
        // Belum ada catatan presensi pada tanggal tersebut
        $alpa[] = $s['nama'];
    }
}

// Format tanggal Indonesia
$tglIndo = date('d-m-Y', strtotime($tanggal));
$namaWali = $infoWali['nama_walikelas'] ?? 'Bapak/Ibu Wali Kelas';

// Susun format pesan WhatsApp
$pesanWA  = "*LAPORAN PRESENSI HARIAN*\n";
$pesanWA .= "SMK NU 1 KEDUNGPRING\n";
$pesanWA .= "-----------------------------------\n";
$pesanWA .= "Kelas : *$kelasTerpilih*\n";
$pesanWA .= "Tanggal : *$tglIndo*\n";
$pesanWA .= "Wali Kelas : $namaWali\n\n";
$pesanWA .= "*Ringkasan Kehadiran:*\n";
$pesanWA .= "✅ Hadir : $hadir siswa\n";
$pesanWA .= "🤒 Sakit : " . count($sakit) . " siswa\n";
$pesanWA .= "📩 Izin : " . count($izin) . " siswa\n";
$pesanWA .= "❌ Tanpa Keterangan : " . count($alpa) . " siswa\n";
$pesanWA .= "Total Siswa : " . count($daftarSiswa) . " siswa\n";

if (!empty($sakit)) {
    $pesanWA .= "\n*Siswa Sakit:*\n- " . implode("\n- ", $sakit) . "\n";
}
if (!empty($izin)) {
    $pesanWA .= "\n*Siswa Izin:*\n- " . implode("\n- ", $izin) . "\n";
}
if (!empty($alpa)) {
    $pesanWA .= "\n*Belum Hadir / Alpa:*\n- " . implode("\n- ", $alpa) . "\n";
}
$pesanWA .= "\n_Dikirim otomatis via Sistem Absensi Skanusa_";

// Bersihkan nomor WA wali kelas (ubah 08xx jadi 628xx)
$noWaTujuan = preg_replace('/[^0-9]/', '', $infoWali['no_wa'] ?? '');
if (substr($noWaTujuan, 0, 1) === '0') {
    $noWaTujuan = '62' . substr($noWaTujuan, 1);
}
$linkWA = "https://wa.me/$noWaTujuan?text=" . urlencode($pesanWA);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap WhatsApp - Absensi Skanusa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-4" style="max-width: 700px;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="fw-bold mb-0">Rekap Siap Kirim WhatsApp</h4>
        <a href="index.php" class="btn btn-outline-secondary btn-sm">&larr; Kembali</a>
    </div>

    <!-- Filter Kelas & Tanggal -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" class="row g-2">
                <div class="col-md-5">
                    <label class="form-label small text-muted">Pilih Kelas</label>
                    <select name="kelas" class="form-select">
                        <?php foreach ($daftarWali as $w): ?>
                            <option value="<?= htmlspecialchars($w['kelas']) ?>" <?= $w['kelas'] === $kelasTerpilih ? 'selected' : '' ?>>
                                <?= htmlspecialchars($w['kelas']) ?> (<?= htmlspecialchars($w['nama_walikelas']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small text-muted">Tanggal</label>
                    <input type="date" name="tanggal" class="form-control" value="<?= htmlspecialchars($tanggal) ?>">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-success w-100">Tampilkan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Preview Pesan WA -->
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <label class="form-label fw-semibold">Pratinjau Teks WhatsApp:</label>
            <textarea id="teksWA" class="form-control font-monospace mb-3" rows="15"><?= htmlspecialchars($pesanWA) ?></textarea>
            
            <div class="d-flex flex-wrap gap-2">
                <?php if (!empty($noWaTujuan)): ?>
                    <a href="<?= $linkWA ?>" target="_blank" class="btn btn-success">
                        Kirim Langsung ke WA Wali Kelas (<?= htmlspecialchars($noWaTujuan) ?>)
                    </a>
                <?php else: ?>
                    <button class="btn btn-secondary" disabled>No. WA Wali Kelas Belum Diisi</button>
                <?php endif; ?>
                
                <button type="button" class="btn btn-outline-primary" onclick="salinTeks()">
                    Salin Teks (Untuk Grup)
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function salinTeks() {
    const teks = document.getElementById('teksWA');
    teks.select();
    navigator.clipboard.writeText(teks.value);
    alert('Rekapan berhasil disalin! Tinggal tempel (Paste) di grup WhatsApp.');
}
</script>
</body>
</html>