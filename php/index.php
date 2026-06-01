<?php
include 'koneksi.php';

$thresholdLulus = 19.0;

// ======================
// SIMPAN MANUAL
// ======================
if (isset($_POST['simpan'])) {
    $nama = $_POST['nama'];
    $c1 = $_POST['c1'];
    $c2 = $_POST['c2'];
    $c3 = $_POST['c3'];
    $c4 = $_POST['c4'];
    $c5 = $_POST['c5'];

    $conn->query("INSERT INTO siswa(nama,c1,c2,c3,c4,c5)
    VALUES('$nama','$c1','$c2','$c3','$c4','$c5')");

    header("Location: index.php");
    exit;
}

// ======================
// HAPUS DATA
// ======================
if (isset($_GET['hapus'])) {
    $id = $_GET['hapus'];
    $conn->query("DELETE FROM siswa WHERE id='$id'");

    header("Location: index.php");
    exit;
}

// ======================
// UPLOAD CSV
// ======================
if (isset($_POST['upload'])) {
    $file = $_FILES['file']['tmp_name'];

    if (($handle = fopen($file, "r")) !== FALSE) {
        while (($dataCSV = fgetcsv($handle, 1000, ";")) !== FALSE) {

            if (count($dataCSV) < 6) {
                continue;
            }

            // Skip header kalau tidak sengaja ada header
            if (strtolower(trim($dataCSV[0])) == "nama") {
                continue;
            }

            $nama = $dataCSV[0];
            $c1 = str_replace(",", ".", $dataCSV[1]);
            $c2 = str_replace(",", ".", $dataCSV[2]);
            $c3 = str_replace(",", ".", $dataCSV[3]);
            $c4 = str_replace(",", ".", $dataCSV[4]);
            $c5 = str_replace(",", ".", $dataCSV[5]);

            $conn->query("INSERT INTO siswa(nama,c1,c2,c3,c4,c5)
            VALUES('$nama','$c1','$c2','$c3','$c4','$c5')");
        }

        fclose($handle);
    }

    header("Location: index.php");
    exit;
}

// ======================
// TOTAL DATA
// ======================
$total = $conn->query("SELECT COUNT(*) as total FROM siswa");
$totalData = $total->fetch_assoc();

// ======================
// BOBOT SAW
// ======================
$bobot = [
    'c1' => 5,
    'c2' => 4,
    'c3' => 3,
    'c4' => 3,
    'c5' => 5
];

// ======================
// MAX UNTUK NORMALISASI BENEFIT
// ======================
$max = [];

foreach ($bobot as $k => $v) {
    $q = $conn->query("SELECT MAX($k) as maxnilai FROM siswa");
    $d = $q->fetch_assoc();

    $max[$k] = $d['maxnilai'] ?? 1;

    if ($max[$k] == 0 || $max[$k] == null) {
        $max[$k] = 1;
    }
}

// ======================
// HITUNG SAW + ML
// ======================
$hasil = [];

$qhasil = $conn->query("SELECT * FROM siswa");

while ($row = $qhasil->fetch_assoc()) {

    // Normalisasi SAW benefit
    $r1 = (float)$row['c1'] / $max['c1'];
    $r2 = (float)$row['c2'] / $max['c2'];
    $r3 = (float)$row['c3'] / $max['c3'];
    $r4 = (float)$row['c4'] / $max['c4'];
    $r5 = (float)$row['c5'] / $max['c5'];

    // Score SAW skala 0-20
    // Karena total bobot = 20
    $scoreSAW =
        ($r1 * $bobot['c1']) +
        ($r2 * $bobot['c2']) +
        ($r3 * $bobot['c3']) +
        ($r4 * $bobot['c4']) +
        ($r5 * $bobot['c5']);

    // Keputusan SAW
    if ($scoreSAW >= $thresholdLulus) {
        $statusSAW = "LULUS";
    } else {
        $statusSAW = "REMEDIAL";
    }

    // Kirim data ke FastAPI
    $dataAPI = [
        "C1" => (float)$row['c1'],
        "C2" => (float)$row['c2'],
        "C3" => (float)$row['c3'],
        "C4" => (float)$row['c4'],
        "C5" => (float)$row['c5'],
        "SAW" => (float)$scoreSAW
    ];

    $options = [
        "http" => [
            "header"  => "Content-type: application/json",
            "method"  => "POST",
            "content" => json_encode($dataAPI)
        ]
    ];

    $context = stream_context_create($options);

    $result = @file_get_contents(
        "http://127.0.0.1:8000/predict",
        false,
        $context
    );

    $response = json_decode($result, true);

    if ($response && isset($response['ml_score'])) {
        $scoreML = (float)$response['ml_score'];
        $statusML = $response['status'];
    } else {
        $scoreML = null;
        $statusML = "API MATI";
    }

    // Rekomendasi akhir mengikuti hasil ML
    // Karena ML dipakai sebagai peningkatan presisi
    if ($statusML == "API MATI") {
        $finalStatus = "API MATI";
    } elseif ($scoreML >= $thresholdLulus) {
        $finalStatus = "LULUS";
    } else {
        $finalStatus = "REMEDIAL";
    }

    $hasil[] = [
        'id' => $row['id'],
        'nama' => $row['nama'],
        'c1' => $row['c1'],
        'c2' => $row['c2'],
        'c3' => $row['c3'],
        'c4' => $row['c4'],
        'c5' => $row['c5'],
        'r1' => $r1,
        'r2' => $r2,
        'r3' => $r3,
        'r4' => $r4,
        'r5' => $r5,
        'scoreSAW' => $scoreSAW,
        'statusSAW' => $statusSAW,
        'scoreML' => $scoreML,
        'statusML' => $statusML,
        'finalStatus' => $finalStatus
    ];
}

// Urutkan berdasarkan score SAW tertinggi
usort($hasil, function ($a, $b) {
    return $b['scoreSAW'] <=> $a['scoreSAW'];
});
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SPK Kelulusan Siswa</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial;
        }

        body {
            background: #0f172a;
            color: white;
            padding: 20px;
        }

        .container {
            width: 95%;
            margin: auto;
        }

        h1 {
            margin-bottom: 10px;
        }

        .subtitle {
            color: #94a3b8;
            margin-bottom: 25px;
        }

        .dashboard {
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .card {
            background: #1e293b;
            padding: 20px;
            border-radius: 12px;
        }

        .card h3 {
            font-size: 14px;
            color: #94a3b8;
            margin-bottom: 10px;
        }

        .card p {
            font-size: 20px;
            font-weight: bold;
            color: #22c55e;
        }

        .content {
            display: flex;
            gap: 20px;
            align-items: flex-start;
        }

        .left {
            width: 35%;
        }

        .right {
            width: 65%;
        }

        .box {
            background: #1e293b;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            overflow-x: auto;
        }

        .box h2 {
            margin-bottom: 15px;
            font-size: 18px;
        }

        input {
            width: 100%;
            padding: 12px;
            margin-bottom: 12px;
            border: none;
            border-radius: 8px;
            background: #0f172a;
            color: white;
        }

        button {
            width: 100%;
            padding: 12px;
            border: none;
            border-radius: 8px;
            background: #22c55e;
            color: white;
            font-weight: bold;
            cursor: pointer;
            margin-top: 5px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 700px;
        }

        th {
            background: #0f172a;
        }

        th,
        td {
            padding: 12px;
            border: 1px solid #334155;
            text-align: center;
        }

        tr:nth-child(even) {
            background: #263548;
        }

        a {
            color: #ef4444;
            text-decoration: none;
            font-weight: bold;
        }

        .info {
            margin-top: 10px;
            color: #cbd5e1;
            font-size: 14px;
            line-height: 1.8;
        }

        .formula {
            background: #0f172a;
            padding: 15px;
            border-radius: 8px;
            line-height: 1.8;
            color: #cbd5e1;
        }

        .lulus {
            color: #22c55e;
            font-weight: bold;
        }

        .remedial {
            color: #ef4444;
            font-weight: bold;
        }

        .api-mati {
            color: #facc15;
            font-weight: bold;
        }

        @media(max-width:1000px) {
            .dashboard {
                grid-template-columns: repeat(2, 1fr);
            }

            .content {
                flex-direction: column;
            }

            .left,
            .right {
                width: 100%;
            }
        }
    </style>
</head>

<body>

    <div class="container">

        <h1>Sistem Pendukung Keputusan Siswa Lulus / Remedial</h1>
        <p class="subtitle">
            Perhitungan SAW dan prediksi nilai rekomendasi menggunakan Machine Learning Decision Tree Regressor
        </p>

        <div class="dashboard">
            <div class="card">
                <h3>Total Data Siswa</h3>
                <p><?= $totalData['total']; ?></p>
            </div>

            <div class="card">
                <h3>C1 - Presensi</h3>
                <p>Bobot 5</p>
            </div>

            <div class="card">
                <h3>C2 - Rata-rata Tugas</h3>
                <p>Bobot 4</p>
            </div>

            <div class="card">
                <h3>C3 - Nilai Kuis</h3>
                <p>Bobot 3</p>
            </div>

            <div class="card">
                <h3>C4 - Nilai Project</h3>
                <p>Bobot 3</p>
            </div>

            <div class="card">
                <h3>C5 - Nilai UAS</h3>
                <p>Bobot 5</p>
            </div>
        </div>

        <div class="content">

            <div class="left">

                <div class="box">
                    <h2>Input Manual Data Siswa</h2>

                    <form method="POST">
                        <input type="text" name="nama" placeholder="Nama Siswa" required>
                        <input type="number" name="c1" placeholder="Presensi (contoh: 100)" required>
                        <input type="number" step="0.01" name="c2" placeholder="Rata-rata Tugas (contoh: 84.67)" required>
                        <input type="number" name="c3" placeholder="Nilai Kuis" required>
                        <input type="number" name="c4" placeholder="Nilai Project" required>
                        <input type="number" name="c5" placeholder="Nilai UAS" required>

                        <button type="submit" name="simpan">Simpan Data</button>
                    </form>
                </div>

                <div class="box">
                    <h2>Upload CSV</h2>

                    <form method="POST" enctype="multipart/form-data">
                        <input type="file" name="file" required>
                        <button type="submit" name="upload">Upload CSV</button>
                    </form>

                    <div class="info">
                        <b>Petunjuk Upload CSV:</b>
                        <ul style="margin-top:10px; padding-left:20px;">
                            <li>File CSV tanpa header/judul kolom</li>
                            <li>Setiap baris berisi data 1 siswa</li>
                            <li>Presensi diisi angka tanpa simbol %</li>
                            <li>Gunakan titik (.) untuk desimal</li>
                            <li>Gunakan titik koma (;) sebagai pemisah</li>
                        </ul>

                        <div style="margin-top:15px;background:#0f172a;padding:12px;border-radius:8px;">
                            <b>Format:</b><br>
                            Nama;Presensi;Rata-rata Tugas;Kuis;Project;UAS
                            <br><br>
                            <b>Contoh:</b><br>
                            Budi;100;84.67;85;88;92<br>
                            Siti;90;80.50;78;85;88
                        </div>
                    </div>
                </div>

                <div class="box">
                    <h2>Penjelasan Rumus</h2>

                    <div class="formula">
                        <b>Normalisasi Benefit:</b><br>
                        R<sub>ij</sub> = X<sub>ij</sub> / Max(X<sub>j</sub>)
                        <br><br>

                        <b>Score SAW:</b><br>
                        SAW = (R1 × 5) + (R2 × 4) + (R3 × 3) + (R4 × 3) + (R5 × 5)
                        <br><br>

                        <b>Aturan Lulus:</b><br>
                        LULUS jika score ≥ <?= $thresholdLulus; ?>, selain itu REMEDIAL.
                        <br><br>

                        <b>Integrasi ML:</b><br>
                        Model Decision Tree Regressor memprediksi nilai Vi/score rekomendasi dari C1-C5.
                        Rekomendasi akhir mengikuti score ML.
                    </div>
                </div>

            </div>

            <div class="right">

                <div class="box">
                    <h2>Hasil Score Perhitungan SAW</h2>

                    <table>
                        <tr>
                            <th>Nama</th>
                            <th>R1</th>
                            <th>R2</th>
                            <th>R3</th>
                            <th>R4</th>
                            <th>R5</th>
                            <th>Score SAW</th>
                            <th>Keputusan SAW</th>
                        </tr>

                        <?php foreach ($hasil as $h) { ?>
                            <tr>
                                <td><?= $h['nama']; ?></td>
                                <td><?= number_format($h['r1'], 4); ?></td>
                                <td><?= number_format($h['r2'], 4); ?></td>
                                <td><?= number_format($h['r3'], 4); ?></td>
                                <td><?= number_format($h['r4'], 4); ?></td>
                                <td><?= number_format($h['r5'], 4); ?></td>
                                <td><b><?= number_format($h['scoreSAW'], 3); ?></b></td>
                                <td>
                                    <?php if ($h['statusSAW'] == "LULUS") { ?>
                                        <span class="lulus">LULUS</span>
                                    <?php } else { ?>
                                        <span class="remedial">REMEDIAL</span>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </table>
                </div>

                <div class="box">
                    <h2>Hasil Integrasi SAW + ML Decision Tree</h2>

                    <table>
                        <tr>
                            <th>Nama</th>
                            <th>Score SAW</th>
                            <th>Score ML</th>
                            <th>Selisih</th>
                            <th>Rekomendasi Akhir</th>
                        </tr>

                        <?php foreach ($hasil as $h) { ?>
                            <tr>
                                <td><?= $h['nama']; ?></td>
                                <td><?= number_format($h['scoreSAW'], 3); ?></td>

                                <td>
                                    <?php if ($h['scoreML'] === null) { ?>
                                        <span class="api-mati">API MATI</span>
                                    <?php } else { ?>
                                        <b><?= number_format($h['scoreML'], 3); ?></b>
                                    <?php } ?>
                                </td>

                                <td>
                                    <?php if ($h['scoreML'] === null) { ?>
                                        -
                                    <?php } else { ?>
                                        <?= number_format(abs($h['scoreSAW'] - $h['scoreML']), 3); ?>
                                    <?php } ?>
                                </td>

                                <td>
                                    <?php if ($h['finalStatus'] == "LULUS") { ?>
                                        <span class="lulus">LULUS</span>
                                    <?php } elseif ($h['finalStatus'] == "API MATI") { ?>
                                        <span class="api-mati">API MATI</span>
                                    <?php } else { ?>
                                        <span class="remedial">REMEDIAL</span>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </table>
                </div>

                <div class="box">
                    <h2>Master Data Siswa</h2>

                    <table>
                        <tr>
                            <th>Nama</th>
                            <th>C1</th>
                            <th>C2</th>
                            <th>C3</th>
                            <th>C4</th>
                            <th>C5</th>
                            <th>Aksi</th>
                        </tr>

                        <?php foreach ($hasil as $d) { ?>
                            <tr>
                                <td><?= $d['nama']; ?></td>
                                <td><?= $d['c1']; ?></td>
                                <td><?= $d['c2']; ?></td>
                                <td><?= $d['c3']; ?></td>
                                <td><?= $d['c4']; ?></td>
                                <td><?= $d['c5']; ?></td>
                                <td>
                                    <a href="?hapus=<?= $d['id']; ?>">Hapus</a>
                                </td>
                            </tr>
                        <?php } ?>
                    </table>
                </div>

            </div>

        </div>

    </div>

</body>

</html>