<?php
// Akses data kebun

/** Kebun milik user, atau null kalau tidak ada / bukan miliknya */
function kebun_milik(int $kebunId, int $userId): ?array
{
    $st = db()->prepare('SELECT * FROM kebun WHERE id = ? AND user_id = ?');
    $st->execute([$kebunId, $userId]);
    return $st->fetch() ?: null;
}

/**
 * Kondisi SQL "tanaman selesai" (alias tabel: t = tanaman, s = status_tanaman, jp = jenis_panen).
 * Sama dengan selesai() di assets/app.js:
 *   status bertipe selesai, ATAU status aktif + sekali panen + tanggal panen sudah lewat + tidak ditandai tetap aktif.
 * Tanggal panen = tgl_panen, atau (tgl_pindah / tgl_semai + lama_semai) + lama_panen.
 * $param = nama parameter yang diisi tanggal hari ini (zona waktu PHP); harus unik per query.
 */
function sql_selesai(string $param = 'hari_ini'): string
{
    return "(s.tipe = 'selesai' OR (s.tipe = 'aktif' AND t.tetap_aktif = 0 AND jp.berulang = 0 AND
    IFNULL(COALESCE(t.tgl_panen, DATE_ADD(COALESCE(t.tgl_pindah, DATE_ADD(t.tgl_semai, INTERVAL t.lama_semai DAY)), INTERVAL t.lama_panen DAY)) < :$param, 0)))";
}
const SQL_JOIN_TANAMAN = "JOIN status_tanaman s ON s.id = t.status_id JOIN jenis_panen jp ON jp.id = t.jenis_panen_id";

/** Daftar kebun user beserta ringkasan isinya */
function daftar_kebun(int $userId): array
{
    $st = db()->prepare(
        "SELECT k.*,
           (SELECT COUNT(*) FROM tanaman t " . SQL_JOIN_TANAMAN . " WHERE t.kebun_id = k.id AND s.tipe <> 'rencana' AND NOT " . sql_selesai('h1') . ") AS n_aktif,
           (SELECT COUNT(*) FROM tanaman t " . SQL_JOIN_TANAMAN . " WHERE t.kebun_id = k.id AND " . sql_selesai('h2') . ") AS n_selesai,
           (SELECT COUNT(*) FROM tanaman t JOIN status_tanaman s ON s.id = t.status_id WHERE t.kebun_id = k.id AND s.tipe = 'rencana') AS n_rencana,
           (SELECT COUNT(*) FROM tempat  p WHERE p.kebun_id = k.id) AS n_tempat,
           (SELECT COUNT(*) FROM catatan c WHERE c.kebun_id = k.id) AS n_catatan
         FROM kebun k WHERE k.user_id = :u ORDER BY k.id"
    );
    $st->execute(['u' => $userId, 'h1' => date('Y-m-d'), 'h2' => date('Y-m-d')]);
    return $st->fetchAll();
}

/** Daftar pilihan global (kondisi, kategori, jenis_tanaman, jenis_panen, status_tanaman) yang dikelola admin */
function pilihan(string $table): array
{
    // status diurutkan: aktif, selesai, rencana (sama dengan urutan di form tanaman)
    $order = $table === 'status_tanaman' ? 'FIELD(tipe, "aktif", "selesai", "rencana"), id' : 'id';
    return db()->query("SELECT * FROM $table ORDER BY $order")->fetchAll();
}

/**
 * id pilihan berdasarkan nama. Kalau namanya sudah diganti/dihapus admin:
 * pakai pilihan pertama, atau buat baru kalau tabelnya kosong.
 */
function pilihan_id(string $table, string $nama, array $extra = []): ?int
{
    $pdo = db();
    $st = $pdo->prepare("SELECT id FROM $table WHERE nama = ?");
    $st->execute([$nama]);
    if ($id = $st->fetchColumn()) return (int)$id;
    if ($id = $pdo->query("SELECT MIN(id) FROM $table")->fetchColumn()) return (int)$id;
    $row = ['nama' => $nama] + $extra;
    $pdo->prepare("INSERT INTO $table (" . implode(', ', array_keys($row)) . ') VALUES (' . rtrim(str_repeat('?, ', count($row)), ', ') . ')')
        ->execute(array_values($row));
    return (int)$pdo->lastInsertId();
}

/** Status pertama dengan tipe 'aktif' / 'selesai' / 'rencana' (dibuat kalau belum ada) */
function status_id_tipe(string $tipe): int
{
    $pdo = db();
    $st = $pdo->prepare('SELECT MIN(id) FROM status_tanaman WHERE tipe = ?');
    $st->execute([$tipe]);
    if ($id = $st->fetchColumn()) return (int)$id;
    $nama = ['rencana' => 'Rencana tanam', 'selesai' => 'Tanaman selesai'][$tipe] ?? 'Sedang ditanam';
    $pdo->prepare('INSERT INTO status_tanaman (nama, tipe) VALUES (?, ?)')->execute([$nama, $tipe]);
    return (int)$pdo->lastInsertId();
}

/** Jenis panen pertama yang sekali / berulang (dibuat kalau belum ada) */
function jenis_panen_id(bool $berulang): int
{
    $pdo = db();
    $st = $pdo->prepare('SELECT MIN(id) FROM jenis_panen WHERE berulang = ?');
    $st->execute([(int)$berulang]);
    if ($id = $st->fetchColumn()) return (int)$id;
    if (!$berulang && ($id = $pdo->query('SELECT MIN(id) FROM jenis_panen')->fetchColumn())) return (int)$id;
    $pdo->prepare('INSERT INTO jenis_panen (nama, berulang) VALUES (?, ?)')
        ->execute([$berulang ? 'Panen berulang' : 'Sekali panen', (int)$berulang]);
    return (int)$pdo->lastInsertId();
}

/**
 * Buat kebun baru. $contoh = true: diisi data contoh (sama dengan Kebun G5.html).
 */
function buat_kebun(int $userId, string $nama, string $ikon, string $deskripsi, bool $contoh): int
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO kebun (user_id, nama, ikon, deskripsi) VALUES (?, ?, ?, ?)')
            ->execute([$userId, $nama, $ikon, $deskripsi]);
        $k = (int)$pdo->lastInsertId();
        if ($contoh) isi_data_contoh($k);
        $pdo->commit();
        return $k;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function isi_data_contoh(int $k): void
{
    $pdo = db();
    $kondisiOk = pilihan_id('kondisi', 'OK', ['warna' => '#2a9086']);
    $jenis = [
        'Sayuran daun' => pilihan_id('jenis_tanaman', 'Sayuran daun'),
        'Herba'        => pilihan_id('jenis_tanaman', 'Herba'),
    ];
    $kategori = [];
    foreach (['Hama', 'Pestisida & pengendalian', 'Nutrisi, pH & EC'] as $n) $kategori[$n] = pilihan_id('kategori', $n);

    $tempat = [];
    $st = $pdo->prepare('INSERT INTO tempat (kebun_id, nama, ikon) VALUES (?, ?, ?)');
    foreach ([['tower', 'Tower', '🗼'], ['kandilla', 'Rak Kandilla', '🌿'], ['growlight', 'Rak growlight', '💡'], ['outdoor', 'Outdoor', '☀️']] as [$key, $nama, $ikon]) {
        $st->execute([$k, $nama, $ikon]);
        $tempat[$key] = (int)$pdo->lastInsertId();
    }

    $hari = fn(int $n) => date('Y-m-d', strtotime("+$n days"));
    // [nama, jenis, tempat, jumlah, pindah ke, status, tanggal panen, panen berulang]
    $tanaman = [
        ['Pakcoy', 'Sayuran daun', 'tower', 9, null, 'aktif', $hari(23)],
        ['Pakcoy', 'Sayuran daun', 'tower', 9, null, 'aktif', $hari(17)],
        ['Bayam merah', 'Sayuran daun', 'tower', 9, null, 'aktif', null],
        ['Kemangi', 'Herba', 'tower', 9, null, 'aktif', null, true],
        ['Kailan', 'Sayuran daun', 'tower', 6, null, 'aktif', null],
        ['Pakcoy', 'Sayuran daun', 'kandilla', null, null, 'aktif', null],
        ['Selada', 'Sayuran daun', 'kandilla', null, null, 'aktif', null],
        ['Bayam baby', 'Sayuran daun', 'kandilla', null, 'outdoor', 'aktif', null],
        ['Kangkung baby', 'Sayuran daun', 'kandilla', null, 'outdoor', 'aktif', null, true],
        ['Seledri', 'Herba', 'kandilla', null, 'outdoor', 'aktif', null, true],
        ['Kailan', 'Sayuran daun', 'growlight', null, null, 'aktif', null],
        ['Caisim', 'Sayuran daun', 'growlight', null, null, 'aktif', null],
        ['Sawi pagoda', 'Sayuran daun', 'growlight', null, null, 'aktif', null],
        ['Kailan', 'Sayuran daun', 'growlight', 9, null, 'rencana', null],
        ['Bayam merah', 'Sayuran daun', 'tower', 9, null, 'rencana', null],
        ['Kemangi', 'Herba', 'tower', 9, null, 'rencana', null],
        ['Seledri', 'Herba', 'outdoor', 9, null, 'rencana', null],
        ['Caisim', 'Sayuran daun', 'growlight', 9, null, 'rencana', null],
    ];
    $statusId = ['aktif' => status_id_tipe('aktif'), 'rencana' => status_id_tipe('rencana')];
    $panenId = [false => jenis_panen_id(false), true => jenis_panen_id(true)];
    $st = $pdo->prepare('INSERT INTO tanaman (kebun_id, nama, jenis_id, tempat_id, jumlah, pindah_ke, status_id, jenis_panen_id, tgl_panen, kondisi_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($tanaman as $r) {
        [$nama, $j, $tmp, $jml, $pk, $status, $panen] = $r;
        $st->execute([$k, $nama, $jenis[$j], $tempat[$tmp], $jml, $pk ? $tempat[$pk] : null, $statusId[$status], $panenId[!empty($r[7])], $panen, $kondisiOk]);
    }

    $st = $pdo->prepare('INSERT INTO catatan (kebun_id, judul, kategori_id, isi) VALUES (?, ?, ?, ?)');
    $st->execute([$k, 'Kutu daun (aphids)', $kategori['Hama'], 'Biasanya muncul di pucuk dan bawah daun muda. Cek tiap pagi.']);
    $st->execute([$k, 'Pengendalian hama ramah hidroponik', $kategori['Pestisida & pengendalian'], 'Semprot larutan sabun cuci piring ringan atau minyak nimba (neem oil) sore hari. Hindari pestisida kimia keras karena bisa terserap sistem air.']);
    $st->execute([$k, 'Target pH & EC sayuran daun', $kategori['Nutrisi, pH & EC'], 'pH 5,5 sampai 6,5. EC sekitar 1,2 sampai 2,0 mS/cm. Ganti nutrisi tiap 1-2 minggu.']);
}

/** Hapus kebun beserta seluruh isinya */
function hapus_kebun(int $kebunId, int $userId): bool
{
    $pdo = db();
    if (!kebun_milik($kebunId, $userId)) return false;
    $pdo->beginTransaction();
    try {
        // tanaman & catatan dulu karena merujuk kondisi/kategori (RESTRICT)
        $pdo->prepare('DELETE FROM tanaman WHERE kebun_id = ?')->execute([$kebunId]);
        $pdo->prepare('DELETE FROM catatan WHERE kebun_id = ?')->execute([$kebunId]);
        $pdo->prepare('DELETE FROM kebun WHERE id = ?')->execute([$kebunId]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Seluruh isi satu kebun dalam format yang dipakai halaman dashboard */
function get_state(int $kebunId): array
{
    $pdo = db();
    $s = fn($v) => $v === null ? '' : (string)$v;
    $q = function (string $table) use ($pdo, $kebunId) {
        $st = $pdo->prepare("SELECT * FROM $table WHERE kebun_id = ? ORDER BY id");
        $st->execute([$kebunId]);
        return $st->fetchAll();
    };

    // pilihan global dari admin
    $kondisi = array_map(fn($r) => [
        'id'    => (string)$r['id'],
        'nama'  => $r['nama'],
        'warna' => $r['warna'],
        'perlu' => (bool)$r['perlu_perhatian'],
    ], pilihan('kondisi'));
    $idNama = fn($r) => ['id' => (string)$r['id'], 'nama' => $r['nama']];
    $kategori = array_map($idNama, pilihan('kategori'));
    $jenis    = array_map($idNama, pilihan('jenis_tanaman'));
    $panen    = array_map(fn($r) => $idNama($r) + ['berulang' => (bool)$r['berulang']], pilihan('jenis_panen'));
    $statusRows = pilihan('status_tanaman');
    $status = array_map(fn($r) => $idNama($r) + ['tipe' => $r['tipe']], $statusRows);
    $tipe = array_column($statusRows, 'tipe', 'id');

    $places = array_map(fn($r) => [
        'id'   => (string)$r['id'],
        'nama' => $r['nama'],
        'ikon' => $r['ikon'],
        'ket'  => $r['keterangan'],
    ], $q('tempat'));

    $plants = array_map(fn($r) => [
        'id'       => (string)$r['id'],
        'nama'     => $r['nama'],
        'jenis'    => $s($r['jenis_id']),
        'tempatId' => $s($r['tempat_id']),
        'jumlah'   => $r['jumlah'] === null ? '' : (int)$r['jumlah'],
        'pindahKe' => $s($r['pindah_ke']),
        'status'   => $tipe[$r['status_id']] ?? 'aktif', // tipe: aktif / selesai / rencana
        'st'       => (string)$r['status_id'],            // id status pilihan admin
        'jp'       => (string)$r['jenis_panen_id'],       // id jenis panen pilihan admin
        'tetap'    => (bool)$r['tetap_aktif'],             // true = tidak otomatis selesai
        'semai'    => $s($r['tgl_semai']),
        'ls'       => (int)$r['lama_semai'],
        'lp'       => (int)$r['lama_panen'],
        'pm'       => $s($r['tgl_pindah']),
        'panenM'   => $s($r['tgl_panen']),
        'k'        => (string)$r['kondisi_id'],
        'kn'       => $r['catatan_kondisi'],
    ], $q('tanaman'));

    $notes = array_map(fn($r) => [
        'id' => (string)$r['id'],
        'j'  => $r['judul'],
        'k'  => (string)$r['kategori_id'],
        'i'  => $r['isi'],
    ], $q('catatan'));

    return compact('plants', 'places', 'notes', 'kondisi', 'kategori', 'jenis', 'panen', 'status');
}
