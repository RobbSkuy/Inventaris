<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli('localhost', 'root', '', 'inventaris_umkm');
$db->set_charset('utf8mb4');
date_default_timezone_set('Asia/Jakarta');

function q($sql, $p = []) { global $db; $s = $db->prepare($sql); $s->execute($p); return $s->get_result(); }
function rows($sql, $p = []) { return q($sql, $p)->fetch_all(MYSQLI_ASSOC); }
function e($v) { return htmlspecialchars((string)$v); }
function rp($v) { return 'Rp' . number_format((float)$v, 0, ',', '.'); }

// Potong stok dari batch tertua (FIFO). Wajib dipanggil di dalam transaksi.
function potongFifo($id, $qty) {
    if ($qty < 1) throw new Exception('Jumlah harus lebih dari 0');
    $pakai = []; $sisa = $qty;
    foreach (rows('SELECT * FROM stock_batches WHERE id_barang=? AND sisa_stok_batch>0 ORDER BY tanggal_masuk,id_batch FOR UPDATE', [$id]) as $b) {
        $n = min($sisa, $b['sisa_stok_batch']);
        q('UPDATE stock_batches SET sisa_stok_batch=sisa_stok_batch-? WHERE id_batch=?', [$n, $b['id_batch']]);
        $pakai[] = [$b['id_batch'], $n, $b['harga_beli_satuan']];
        if (($sisa -= $n) == 0) break;
    }
    if ($sisa > 0) throw new Exception('Stok tidak cukup');
    q('UPDATE products SET stok_total=stok_total-? WHERE id_barang=?', [$qty, $id]);
    return $pakai;
}

function jual($user, $pelanggan, $items, $bayar) {
    global $db; $db->begin_transaction();
    try {
        $no = 'INV-' . date('Ymd-His') . '-' . random_int(10, 99);
        q('INSERT INTO sales(no_faktur,tanggal,id_user,id_pelanggan,total_bayar,uang_dibayar) VALUES(?,NOW(),?,?,0,?)', [$no, $user, $pelanggan ?: null, $bayar]);
        $id = $db->insert_id; $total = 0;
        foreach ($items as $idBarang => $qty) {
            $p = rows('SELECT harga_jual FROM products WHERE id_barang=?', [$idBarang])[0];
            foreach (potongFifo($idBarang, $qty) as [$batch, $n, $hpp]) {
                q('INSERT INTO sale_details(id_transaksi,id_batch,qty,harga_jual,hpp_satuan) VALUES(?,?,?,?,?)', [$id, $batch, $n, $p['harga_jual'], $hpp]);
                $total += $n * $p['harga_jual'];
            }
        }
        if (!$items) throw new Exception('Keranjang kosong');
        if ($bayar < $total) throw new Exception('Uang dibayar kurang');
        q('UPDATE sales SET total_bayar=? WHERE id_transaksi=?', [$total, $id]);
        $db->commit(); return $id;
    } catch (Throwable $x) { $db->rollback(); throw $x; }
}
