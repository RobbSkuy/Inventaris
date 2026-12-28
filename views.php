<?php
function form($aksi, $isi, $tombol = 'Simpan') {
    echo '<form method="post"><input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'"><input type="hidden" name="aksi" value="'.$aksi.'">'.$isi.'<button>'.$tombol.'</button></form>';
}
function in($n, $l, $t = 'text') { return "<label>$l<input name=\"$n\" type=\"$t\" required".($t=='number'?' min="0"':'').'></label>'; }
function sel($n, $l, $opsi) { $h = "<label>$l<select name=\"$n\">"; foreach ($opsi as $k => $v) $h .= '<option value="'.e($k).'">'.e($v).'</option>'; return $h.'</select></label>'; }
function cari() {
    return '<input type="search" class="np" placeholder="Cari SKU atau nama" onkeydown="if(event.key===\'Enter\')event.preventDefault()" oninput="for(const r of document.querySelectorAll(\'main tr\'))if(r.querySelector(\'td\'))r.hidden=!r.textContent.toLowerCase().includes(this.value.toLowerCase())">';
}
function tabel($head, $data) {
    echo '<div class="s"><table><tr>'; foreach ($head as $h) echo "<th>$h</th>"; echo '</tr>';
    foreach ($data as $r) { echo '<tr>'; foreach ($r as $c) echo '<td>'.e($c).'</td>'; echo '</tr>'; }
    echo '</table></div>';
}
$dari = $_GET['dari'] ?? date('Y-m-01'); $sampai = $_GET['sampai'] ?? date('Y-m-d');
if ($page === 'laporan') {
    $lap = rows('SELECT s.no_faktur,s.tanggal,s.total_bayar omzet,SUM(d.qty*d.hpp_satuan) hpp,s.total_bayar-SUM(d.qty*d.hpp_satuan) laba FROM sales s JOIN sale_details d USING(id_transaksi) WHERE DATE(s.tanggal) BETWEEN ? AND ? GROUP BY s.id_transaksi ORDER BY s.tanggal', [$dari,$sampai]);
    if (isset($_GET['csv'])) {
        header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename=laporan.csv');
        $o = fopen('php://output','w'); fputcsv($o, ['Faktur','Tanggal','Omzet','HPP','Laba'], ',', '"', '');
        foreach ($lap as $r) fputcsv($o, $r, ',', '"', ''); exit;
    }
}
?><!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Inventaris UMKM</title>
<style>body{font:15px Arial;margin:0;background:#f5f6f8}nav{background:#1f3a5f;padding:12px;display:flex;gap:14px;flex-wrap:wrap}nav a{color:#fff}nav form{margin:0 0 0 auto;padding:0;background:none}main{max-width:900px;margin:auto;padding:16px}form{background:#fff;padding:12px;margin-bottom:16px;display:flex;gap:10px;flex-wrap:wrap;align-items:end}label{display:flex;flex-direction:column;font-size:13px}table{width:100%;border-collapse:collapse;background:#fff}td,th{border:1px solid #ddd;padding:6px;text-align:left}.s{overflow-x:auto}.m{background:#fff3cd;padding:8px}@media print{nav,.np{display:none}}</style>
<?php
if ($u) { echo '<nav>'; foreach ($menu as $k => $v) if ($u['role']=='admin' || !in_array($k,['barang','stok','laporan','pengguna'])) echo "<a href=\"?p=$k\">$v</a>"; form('logout','','Logout'); echo '</nav>'; }
echo '<main>'; if ($msg) echo '<p class="m">'.e($msg).'</p>';
$barang = $u ? array_column(rows('SELECT id_barang,nama_barang FROM products ORDER BY nama_barang'),'nama_barang','id_barang') : [];
switch ($page) {
case 'login': echo '<h2>Login</h2>'; form('login', in('username','Username').in('password','Password','password'), 'Masuk'); break;
case 'dashboard':
    $h = rows('SELECT COUNT(*) n,COALESCE(SUM(total_bayar),0) t FROM sales WHERE DATE(tanggal)=CURDATE()')[0];
    echo '<h2>Dashboard</h2><p>Omzet hari ini: <b>'.rp($h['t']).'</b> | Transaksi: <b>'.$h['n'].'</b> | Jenis barang: <b>'.count($barang).'</b></p><h3>Stok perlu dipesan (ROP)</h3>';
    tabel(['SKU','Barang','Stok','Batas ROP'], rows('SELECT kode_sku,nama_barang,stok_total,batas_min_rop FROM products WHERE stok_total<=batas_min_rop')); break;
case 'barang':
    echo '<h2>Barang &amp; Kategori</h2>'; form('kategori', in('nama','Kategori baru'));
    form('barang', in('sku','SKU').in('nama','Nama').sel('kategori','Kategori',array_column(rows('SELECT * FROM categories'),'nama_kategori','id_kategori')).in('satuan','Satuan').in('harga','Harga jual','number').in('rop','Batas ROP','number'));
    echo '<h3>Ubah Harga dan Batas ROP</h3>'; form('ubah', sel('barang','Barang',$barang).in('harga','Harga baru','number').in('rop','Batas ROP baru','number'));
    echo cari();
    tabel(['SKU','Nama','Satuan','Harga','Stok','ROP'], rows('SELECT kode_sku,nama_barang,satuan,harga_jual,stok_total,batas_min_rop FROM products')); break;
case 'stok':
    echo '<h2>Stok Masuk</h2>'; form('masuk', sel('barang','Barang',$barang).in('tanggal','Tanggal','date').in('qty','Jumlah','number').in('beli','Harga beli','number').in('pemasok','Pemasok'));
    echo '<h3>Penyesuaian Stok Keluar</h3>'; form('keluar', sel('barang','Barang',$barang).in('qty','Jumlah','number').in('alasan','Alasan'));
    tabel(['Barang','Tgl masuk','Masuk','Sisa','Harga beli'], rows('SELECT p.nama_barang,b.tanggal_masuk,b.jumlah_masuk,b.sisa_stok_batch,b.harga_beli_satuan FROM stock_batches b JOIN products p USING(id_barang) ORDER BY b.tanggal_masuk')); break;
case 'pos':
    echo '<h2>Kasir</h2>'; $isi = cari().'<div class="s" style="width:100%"><table><tr><th>Barang</th><th>Harga</th><th>Stok</th><th>Qty</th></tr>';
    foreach (rows('SELECT * FROM products WHERE stok_total>0 ORDER BY nama_barang') as $p) $isi .= '<tr><td>'.e($p['kode_sku'].' - '.$p['nama_barang']).'</td><td>'.rp($p['harga_jual']).'</td><td>'.$p['stok_total'].'</td><td><input type="number" min="0" max="'.$p['stok_total'].'" name="qty['.$p['id_barang'].']"></td></tr>';
    $isi .= '</table></div>'.sel('pelanggan','Pelanggan',['0'=>'Pelanggan Umum'] + array_column(rows('SELECT * FROM customers'),'nama_pelanggan','id_pelanggan')).in('bayar','Uang dibayar','number');
    form('jual', $isi, 'Bayar'); break;
case 'struk':
    $s = rows('SELECT * FROM sales WHERE id_transaksi=?', [$_GET['id'] ?? 0]);
    if (!$s) break; $s = $s[0];
    echo '<h2>Struk '.e($s['no_faktur']).'</h2><p>'.e($s['tanggal']).'</p>';
    tabel(['Barang','Qty','Harga','Subtotal'], rows('SELECT p.nama_barang,SUM(d.qty),d.harga_jual,SUM(d.qty*d.harga_jual) FROM sale_details d JOIN stock_batches b USING(id_batch) JOIN products p USING(id_barang) WHERE d.id_transaksi=? GROUP BY p.id_barang,d.harga_jual', [$s['id_transaksi']]));
    echo '<p>Total: <b>'.rp($s['total_bayar']).'</b><br>Dibayar: '.rp($s['uang_dibayar']).'<br>Kembali: '.rp($s['uang_dibayar']-$s['total_bayar']).'</p><button class="np" onclick="print()">Cetak</button>'; break;
case 'pelanggan':
    echo '<h2>Pelanggan</h2>'; form('pelanggan', in('kode','Kode').in('nama','Nama').in('telp','Telepon').in('alamat','Alamat'));
    tabel(['Kode','Nama','Telepon','Alamat'], rows('SELECT kode_pelanggan,nama_pelanggan,no_telepon,alamat FROM customers')); break;
case 'laporan':
    echo '<h2>Laporan Penjualan</h2><form><input type="hidden" name="p" value="laporan"><input type="date" name="dari" value="'.e($dari).'"><input type="date" name="sampai" value="'.e($sampai).'"><button>Tampilkan</button><button name="csv" value="1">Unduh CSV</button></form>';
    tabel(['Faktur','Tanggal','Omzet','HPP','Laba kotor'], $lap);
    echo '<p>Total omzet: '.rp(array_sum(array_column($lap,'omzet'))).' | Laba kotor: '.rp(array_sum(array_column($lap,'laba'))).'</p>'; break;
case 'pengguna':
    echo '<h2>Pengguna</h2>'; form('user', in('nama','Nama').in('username','Username').in('password','Password','password').sel('role','Peran',['kasir'=>'Kasir','admin'=>'Admin']));
    foreach (rows('SELECT * FROM users') as $x) form('status', '<input type="hidden" name="id" value="'.$x['id_user'].'"><span>'.e($x['username'].' ('.$x['role'].') - '.($x['status_aktif']?'aktif':'nonaktif')).'</span>', 'Ubah status');
    break;
}
