<?php
require 'config.php';
session_start();
if (isset($_SESSION['t']) && time() - $_SESSION['t'] > 1800) { session_unset(); }
$_SESSION['t'] = time();
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
if (!rows('SELECT 1 FROM users LIMIT 1'))
    q("INSERT INTO users(nama_lengkap,username,password_hash,role) VALUES('Pemilik','admin',?,'admin')", [password_hash('admin123', PASSWORD_DEFAULT)]);

$menu = ['dashboard'=>'Dashboard','pos'=>'Kasir','pelanggan'=>'Pelanggan','barang'=>'Barang','stok'=>'Stok','laporan'=>'Laporan','pengguna'=>'Pengguna'];
$u = $_SESSION['u'] ?? null;
if ($u && !rows('SELECT 1 FROM users WHERE id_user=? AND status_aktif=1', [$u['id_user']])) $u = null;
$page = $u ? ($_GET['p'] ?? 'dashboard') : 'login';
if ($u && $u['role'] !== 'admin' && in_array($page, ['barang','stok','laporan','pengguna'])) { http_response_code(403); exit('Akses ditolak'); }

$msg = $_SESSION['msg'] ?? ''; unset($_SESSION['msg']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f = $_POST;
    if (!hash_equals($_SESSION['csrf'], $f['csrf'] ?? '')) exit('Token tidak valid');
    $to = $page;
    try {
        switch ($f['aksi']) {
        case 'login':
            $r = rows('SELECT * FROM users WHERE username=? AND status_aktif=1', [$f['username']]);
            if (!$r || !password_verify($f['password'], $r[0]['password_hash'])) throw new Exception('Username atau password salah, atau akun nonaktif');
            session_regenerate_id(true); $_SESSION['u'] = $r[0]; $to = 'dashboard'; break;
        case 'logout': session_destroy(); header('Location: index.php'); exit;
        }
        if ($f['aksi'] !== 'login') {
            if (!$u) exit('Silakan login');
            $adminOnly = in_array($f['aksi'], ['kategori','barang','ubah','masuk','keluar','user','status']);
            if ($adminOnly && $u['role'] !== 'admin') exit('Akses ditolak');
            switch ($f['aksi']) {
            case 'kategori': if (trim($f['nama']) === '') throw new Exception('Nama kategori wajib diisi'); q('INSERT INTO categories(nama_kategori) VALUES(?)', [trim($f['nama'])]); break;
            case 'barang':
                if (trim($f['sku']) === '' || trim($f['nama']) === '' || $f['harga'] < 0 || $f['rop'] < 0) throw new Exception('Data barang tidak valid');
                q('INSERT INTO products(kode_sku,nama_barang,id_kategori,satuan,harga_jual,batas_min_rop) VALUES(?,?,?,?,?,?)', [$f['sku'],$f['nama'],$f['kategori'],$f['satuan'],$f['harga'],$f['rop']]); break;
            case 'ubah':
                if (!is_numeric($f['harga']) || !is_numeric($f['rop']) || $f['harga'] < 0 || $f['rop'] < 0) throw new Exception('Harga atau ROP tidak valid');
                q('UPDATE products SET harga_jual=?, batas_min_rop=? WHERE id_barang=?', [$f['harga'], (int)$f['rop'], $f['barang']]); break;
            case 'masuk':
                if ($f['qty'] < 1 || $f['beli'] < 0) throw new Exception('Jumlah atau harga tidak valid');
                $db->begin_transaction();
                q('INSERT INTO stock_batches(id_barang,tanggal_masuk,jumlah_masuk,sisa_stok_batch,harga_beli_satuan,pemasok) VALUES(?,?,?,?,?,?)', [$f['barang'],$f['tanggal'],(int)$f['qty'],(int)$f['qty'],$f['beli'],$f['pemasok']]);
                q('UPDATE products SET stok_total=stok_total+? WHERE id_barang=?', [(int)$f['qty'],$f['barang']]);
                $db->commit(); break;
            case 'keluar':
                if (trim($f['alasan']) === '') throw new Exception('Alasan penyesuaian wajib diisi');
                $db->begin_transaction();
                potongFifo($f['barang'], (int)$f['qty']);
                q('INSERT INTO adjustments(id_barang,tanggal,qty,alasan) VALUES(?,NOW(),?,?)', [$f['barang'],(int)$f['qty'],$f['alasan']]);
                $db->commit(); break;
            case 'jual':
                $items = array_filter(array_map('intval', $f['qty'] ?? []), fn($n) => $n > 0);
                $id = jual($u['id_user'], $f['pelanggan'], $items, (float)$f['bayar']);
                header("Location: index.php?p=struk&id=$id"); exit;
            case 'pelanggan': if (trim($f['kode']) === '' || trim($f['nama']) === '') throw new Exception('Kode dan nama pelanggan wajib diisi'); q('INSERT INTO customers(kode_pelanggan,nama_pelanggan,no_telepon,alamat) VALUES(?,?,?,?)', [$f['kode'],$f['nama'],$f['telp'],$f['alamat']]); break;
            case 'user':
                if (strlen($f['password']) < 6) throw new Exception('Password minimal 6 karakter');
                q('INSERT INTO users(nama_lengkap,username,password_hash,role) VALUES(?,?,?,?)', [$f['nama'],$f['username'],password_hash($f['password'], PASSWORD_DEFAULT),$f['role']]); break;
            case 'status':
                if ($f['id'] == $u['id_user']) throw new Exception('Tidak bisa menonaktifkan akun sendiri');
                q('UPDATE users SET status_aktif=1-status_aktif WHERE id_user=?', [$f['id']]); break;
            }
            $_SESSION['msg'] = 'Berhasil disimpan';
        }
    } catch (mysqli_sql_exception $x) { $db->rollback(); $_SESSION['msg'] = 'Gagal menyimpan (cek data ganda atau kosong)'; }
      catch (Exception $x) { $db->rollback(); $_SESSION['msg'] = $x->getMessage(); }
    header("Location: index.php?p=$to"); exit;
}
require 'views.php';
