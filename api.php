<?php
/*
 * API JSON dashboard kebun (wajib login, kebun harus milik user)
 *   GET  api.php?k=ID                                 -> {"ok":true,"state":{...}}
 *   POST api.php?k=ID  {"action":..., "data":{...}}   -> {"ok":true,"state":{...}}
 *        header X-CSRF-Token wajib untuk POST
 *
 * Action: plant.save, plant.patch, plant.start, plant.done, plant.undo, plant.delete,
 *         place.save, place.delete, note.save, note.delete
 */
require __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

class BadRequest extends Exception {}

function out(int $code, array $body): void
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

/** id kebun yang sedang dibuka */
function K(): int
{
    return $GLOBALS['KEBUN_ID'];
}

// ---- helper validasi ----
function str_in(array $d, string $k, int $max, bool $required = false, string $label = ''): string
{
    $v = trim((string)($d[$k] ?? ''));
    if ($required && $v === '') throw new BadRequest(($label ?: $k) . ' wajib diisi');
    return mb_substr($v, 0, $max);
}
function date_in(array $d, string $k): ?string
{
    $v = trim((string)($d[$k] ?? ''));
    if ($v === '') return null;
    $dt = DateTime::createFromFormat('!Y-m-d', $v);
    if (!$dt || $dt->format('Y-m-d') !== $v) throw new BadRequest("Tanggal tidak valid: $v");
    return $v;
}
function int_in(array $d, string $k, ?int $default, int $min = 0): ?int
{
    $v = $d[$k] ?? '';
    if ($v === '' || $v === null) return $default;
    if (!is_numeric($v)) throw new BadRequest("$k harus angka");
    return max($min, (int)$v);
}
/** Baris $id ada di tabel $table DAN milik kebun yang sedang dibuka */
function exists(string $table, int $id): bool
{
    $st = db()->prepare("SELECT 1 FROM $table WHERE id = ? AND kebun_id = ?");
    $st->execute([$id, K()]);
    return (bool)$st->fetch();
}
function place_in(array $d, string $k): ?int
{
    $v = (string)($d[$k] ?? '');
    if ($v === '') return null;
    if (!exists('tempat', (int)$v)) throw new BadRequest('Tempat tanam tidak ditemukan');
    return (int)$v;
}
/**
 * id pilihan global dari admin (kondisi / kategori / jenis_tanaman / jenis_panen / status_tanaman).
 * Kosong: $nullable ? null : pilihan pertama.
 */
function ref_in(array $d, string $k, string $table, string $label, bool $nullable = false): ?int
{
    $v = (string)($d[$k] ?? '');
    if ($v === '') {
        if ($nullable) return null;
        $id = db()->query("SELECT MIN(id) FROM $table")->fetchColumn();
        if (!$id) throw new BadRequest("Belum ada pilihan $label. Hubungi admin");
        return (int)$id;
    }
    $st = db()->prepare("SELECT 1 FROM $table WHERE id = ?");
    $st->execute([(int)$v]);
    if (!$st->fetch()) throw new BadRequest("$label tidak ditemukan (mungkin sudah dihapus admin)");
    return (int)$v;
}
function id_in(array $d): ?int
{
    $v = $d['id'] ?? null;
    return ($v === null || $v === '') ? null : (int)$v;
}
/** Hapus satu baris milik kebun ini */
function delete_row(string $table, ?int $id, string $label): void
{
    $st = db()->prepare("DELETE FROM $table WHERE id = ? AND kebun_id = ?");
    $st->execute([$id, K()]);
    if ($st->rowCount() === 0) throw new BadRequest("$label tidak ditemukan");
}
/** INSERT (tanpa id) atau UPDATE (dengan id) satu baris milik kebun ini */
function save_row(string $table, ?int $id, array $row, string $label): void
{
    $pdo = db();
    if ($id) {
        if (!exists($table, $id)) throw new BadRequest("$label tidak ditemukan");
        $set = implode(', ', array_map(fn($c) => "$c = :$c", array_keys($row)));
        $pdo->prepare("UPDATE $table SET $set WHERE id = :id AND kebun_id = :kebun_id")
            ->execute($row + ['id' => $id, 'kebun_id' => K()]);
    } else {
        $row = ['kebun_id' => K()] + $row;
        $cols = implode(', ', array_keys($row));
        $vals = ':' . implode(', :', array_keys($row));
        $pdo->prepare("INSERT INTO $table ($cols) VALUES ($vals)")->execute($row);
    }
}

try {
    $u = current_user();
    if (!$u) out(401, ['ok' => false, 'error' => 'Sesi login berakhir, silakan masuk lagi', 'login' => true]);

    $kebun = kebun_milik((int)($_GET['k'] ?? 0), (int)$u['id']);
    if (!$kebun) out(404, ['ok' => false, 'error' => 'Kebun tidak ditemukan']);
    $GLOBALS['KEBUN_ID'] = (int)$kebun['id'];

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        out(200, ['ok' => true, 'state' => get_state(K())]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        out(405, ['ok' => false, 'error' => 'Metode tidak didukung']);
    }
    if (!csrf_ok($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        out(403, ['ok' => false, 'error' => 'Sesi kedaluwarsa, muat ulang halaman']);
    }

    $req = json_decode(file_get_contents('php://input'), true);
    if (!is_array($req)) throw new BadRequest('Body harus JSON');
    $action = (string)($req['action'] ?? '');
    $d = is_array($req['data'] ?? null) ? $req['data'] : [];

    $pdo = db();
    $pdo->beginTransaction();

    switch ($action) {
        // ---------- tanaman ----------
        case 'plant.save':
            save_row('tanaman', id_in($d), [
                'nama'            => str_in($d, 'nama', 100, true, 'Nama tanaman'),
                'jenis_id'        => ref_in($d, 'jenis', 'jenis_tanaman', 'Jenis tanaman', true),
                'tempat_id'       => place_in($d, 'tempatId'),
                'jumlah'          => int_in($d, 'jumlah', null),
                'pindah_ke'       => place_in($d, 'pindahKe'),
                'status_id'       => ($d['st'] ?? '') === '' ? status_id_tipe('aktif') : ref_in($d, 'st', 'status_tanaman', 'Status'),
                'jenis_panen_id'  => ($d['jp'] ?? '') === '' ? jenis_panen_id(false) : ref_in($d, 'jp', 'jenis_panen', 'Jenis panen'),
                // 1 = tetap aktif walau tanggal panen lewat (dipilih "Sedang ditanam" untuk tanaman yang tadinya selesai)
                'tetap_aktif'     => empty($d['tetap']) ? 0 : 1,
                'tgl_semai'       => date_in($d, 'semai'),
                'lama_semai'      => int_in($d, 'ls', 10, 0),
                'lama_panen'      => int_in($d, 'lp', 30, 1),
                'tgl_pindah'      => date_in($d, 'pm'),
                'tgl_panen'       => date_in($d, 'panenM'),
                'kondisi_id'      => ref_in($d, 'k', 'kondisi', 'Kondisi'),
                'catatan_kondisi' => str_in($d, 'kn', 255),
            ], 'Tanaman');
            break;

        case 'plant.patch': // ubah kondisi / catatan kondisi langsung dari tabel
            $f = (string)($d['f'] ?? '');
            if ($f === 'k') $row = ['kondisi_id' => ref_in($d, 'v', 'kondisi', 'Kondisi')];
            elseif ($f === 'kn') $row = ['catatan_kondisi' => str_in($d, 'v', 255)];
            else throw new BadRequest('Kolom tidak boleh diubah');
            save_row('tanaman', id_in($d) ?: -1, $row, 'Tanaman');
            break;

        case 'plant.start': // rencana -> mulai tanam (status pertama bertipe aktif)
            $id = id_in($d);
            if (!$id || !exists('tanaman', $id)) throw new BadRequest('Tanaman tidak ditemukan');
            $pdo->prepare("UPDATE tanaman SET status_id = ?, tetap_aktif = 0, tgl_semai = COALESCE(tgl_semai, ?) WHERE id = ? AND kebun_id = ?")
                ->execute([status_id_tipe('aktif'), date_in($d, 'today') ?? date('Y-m-d'), $id, K()]);
            break;

        case 'plant.done': // tombol "Selesai": pindah ke status pertama bertipe selesai
            $id = id_in($d);
            if (!$id || !exists('tanaman', $id)) throw new BadRequest('Tanaman tidak ditemukan');
            $pdo->prepare('UPDATE tanaman SET status_id = ?, tetap_aktif = 0 WHERE id = ? AND kebun_id = ?')
                ->execute([status_id_tipe('selesai'), $id, K()]);
            break;

        case 'plant.undo': // tombol "Aktifkan lagi": kembali aktif & tidak otomatis selesai lagi
            $id = id_in($d);
            if (!$id || !exists('tanaman', $id)) throw new BadRequest('Tanaman tidak ditemukan');
            $pdo->prepare("UPDATE tanaman t JOIN status_tanaman s ON s.id = t.status_id
                SET t.status_id = IF(s.tipe = 'aktif', t.status_id, ?), t.tetap_aktif = 1 WHERE t.id = ? AND t.kebun_id = ?")
                ->execute([status_id_tipe('aktif'), $id, K()]);
            break;

        case 'plant.delete':
            delete_row('tanaman', id_in($d), 'Tanaman');
            break;

        // ---------- tempat ----------
        case 'place.save':
            save_row('tempat', id_in($d), [
                'nama'       => str_in($d, 'nama', 100, true, 'Nama tempat'),
                'ikon'       => str_in($d, 'ikon', 16),
                'keterangan' => str_in($d, 'ket', 255),
            ], 'Tempat');
            break;

        case 'place.delete': // tanaman di tempat ini otomatis jadi tanpa tempat (ON DELETE SET NULL)
            delete_row('tempat', id_in($d), 'Tempat');
            break;

        // ---------- catatan ----------
        case 'note.save':
            save_row('catatan', id_in($d), [
                'judul'       => str_in($d, 'j', 150, true, 'Judul'),
                'kategori_id' => ref_in($d, 'k', 'kategori', 'Kategori'),
                'isi'         => str_in($d, 'i', 65000),
            ], 'Catatan');
            break;

        case 'note.delete':
            delete_row('catatan', id_in($d), 'Catatan');
            break;

        default:
            throw new BadRequest('Action tidak dikenal');
    }

    $pdo->commit();
    out(200, ['ok' => true, 'state' => get_state(K())]);
} catch (BadRequest $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    out(400, ['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('[km-hidroponics] ' . $e);
    out(500, ['ok' => false, 'error' => 'Kesalahan server / database']);
}
