<?php
declare(strict_types=1);
session_start();
require __DIR__ . '/config.php';
date_default_timezone_set('Asia/Jakarta');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(mixed $data, int $code = 200)
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function body(): array
{
    $raw = file_get_contents('php://input');
    $v = json_decode($raw ?: '{}', true);
    if (!is_array($v)) reply(['error' => 'Isi permintaan tidak valid.'], 400);
    return $v;
}
function adminOnly(): void
{
    if (empty($_SESSION['admin_id'])) reply(['error' => 'Silakan masuk sebagai admin.'], 401);
}
function sold(PDO $pdo, string $productId, ?string $exceptOrder = null): int
{
    $sql = 'SELECT COALESCE(SUM(i.qty),0) FROM order_items i JOIN orders o ON o.id=i.order_id WHERE i.product_id=? AND DATE(o.created_at)=CURDATE()';
    $params = [$productId];
    if ($exceptOrder !== null) { $sql .= ' AND i.order_id<>?'; $params[] = $exceptOrder; }
    $q = $pdo->prepare($sql); $q->execute($params);
    return (int)$q->fetchColumn();
}
function everUsed(PDO $pdo, string $productId): bool
{
    $q=$pdo->prepare('SELECT 1 FROM order_items WHERE product_id=? LIMIT 1');$q->execute([$productId]);return (bool)$q->fetchColumn();
}
function orderItems(PDO $pdo, string $id): array
{
    $q = $pdo->prepare('SELECT product_id AS productId,product_name AS name,unit_price AS price,qty FROM order_items WHERE order_id=? ORDER BY id');
    $q->execute([$id]);
    return array_map(static fn($i) => ['productId'=>$i['productId'],'name'=>$i['name'],'price'=>(int)$i['price'],'qty'=>(int)$i['qty']], $q->fetchAll());
}
try {
    $pdo = db();
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method !== 'GET') {
        $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) reply(['error'=>'Token keamanan sesi tidak valid. Muat ulang halaman.'], 403);
    }

    if ($method === 'GET' && $action === 'products') {
        $rows = $pdo->query('SELECT p.id,p.name,p.description,p.price,p.initial_stock AS initialStock,p.style,CASE WHEN p.initial_stock=0 THEN 0 ELSE p.initial_stock-MOD(COALESCE(SUM(CASE WHEN o.id IS NOT NULL THEN oi.qty ELSE 0 END),0),p.initial_stock) END AS availableStock FROM products p LEFT JOIN order_items oi ON oi.product_id=p.id LEFT JOIN orders o ON o.id=oi.order_id AND DATE(o.created_at)=CURDATE() GROUP BY p.id ORDER BY p.name')->fetchAll();
        foreach ($rows as &$r) { $r['price']=(int)$r['price'];$r['initialStock']=(int)$r['initialStock'];$r['availableStock']=(int)$r['availableStock']; }
        reply($rows);
    }
    if ($method === 'GET' && $action === 'me') reply(['admin'=>!empty($_SESSION['admin_id']),'username'=>$_SESSION['admin_username']??null]);
    if ($method === 'GET' && $action === 'export-csv') {
        adminOnly();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="rekapan-martabak-hihu-' . date('Y-m-d') . '.csv"');
        header('X-Content-Type-Options: nosniff');
        $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
        $orders=$pdo->query('SELECT id,customer_name,customer_phone,customer_address,total,status,created_at FROM orders ORDER BY created_at DESC')->fetchAll();
        fputcsv($out,['REKAP PESANAN MARTABAK TAHU HIHU'],';','"','\\');
        fputcsv($out,['Jumlah pesanan',count($orders)],';','"','\\');
        fputcsv($out,['Total pendapatan (Rp)',array_sum(array_map(static fn($o)=>(int)$o['total'],$orders))],';','"','\\');
        fputcsv($out,[],';','"','\\');
        fputcsv($out,['No. Pesanan','Tanggal','Nama','WhatsApp','Alamat','Rincian Pesanan','Total (Rp)','Status'],';','"','\\');
        $itemsQuery=$pdo->prepare('SELECT product_name,qty FROM order_items WHERE order_id=? ORDER BY id');
        foreach($orders as $o){$itemsQuery->execute([$o['id']]);$items=array_map(static fn($i)=>$i['product_name'].' x '.$i['qty'],$itemsQuery->fetchAll());fputcsv($out,[$o['id'],$o['created_at'],$o['customer_name'],$o['customer_phone'],$o['customer_address'],implode(', ',$items),(int)$o['total'],$o['status']],';','"','\\');}
        fclose($out);exit;
    }
    if ($method === 'GET' && $action === 'orders') {
        adminOnly();
        $rows=$pdo->query('SELECT id,customer_name AS name,customer_phone AS phone,customer_address AS address,total,status,created_at AS createdAt FROM orders ORDER BY created_at DESC')->fetchAll();
        foreach($rows as &$o){$o['total']=(int)$o['total'];$o['items']=orderItems($pdo,$o['id']);}
        reply($rows);
    }
    if ($method === 'GET' && $action === 'reviews') {
        $rows=$pdo->query('SELECT display_name AS name,rating,comment,created_at AS createdAt FROM reviews ORDER BY created_at DESC LIMIT 30')->fetchAll();
        foreach($rows as &$r)$r['rating']=(int)$r['rating'];
        $summary=$pdo->query('SELECT COUNT(*) AS count,COALESCE(AVG(rating),0) AS average FROM reviews')->fetch();
        reply(['reviews'=>$rows,'count'=>(int)$summary['count'],'average'=>(float)$summary['average']]);
    }
    if ($method !== 'POST') reply(['error'=>'Endpoint tidak ditemukan.'],404);
    $in=body();

    if ($action==='login') {
        $q=$pdo->prepare('SELECT id,username,password_hash FROM admin_users WHERE username=?');$q->execute([trim((string)($in['username']??''))]);$u=$q->fetch();
        if(!$u||!password_verify((string)($in['password']??''),$u['password_hash']))reply(['error'=>'Nama admin atau kata sandi salah.'],401);
        session_regenerate_id(true);$_SESSION['admin_id']=(int)$u['id'];$_SESSION['admin_username']=$u['username'];
        reply(['ok'=>true,'username'=>$u['username']]);
    }
    if ($action==='logout') { unset($_SESSION['admin_id'],$_SESSION['admin_username']);session_regenerate_id(true);reply(['ok'=>true]); }

    if ($action==='place-order') {
        $name=trim((string)($in['name']??''));$phone=trim((string)($in['phone']??''));$address=trim((string)($in['address']??''));$items=$in['items']??null;
        if(strlen($name)<1||strlen($name)>100||strlen($phone)<6||strlen($phone)>30||strlen($address)<1||strlen($address)>300||!is_array($items)||count($items)<1||count($items)>20)reply(['error'=>'Nama, nomor telepon, alamat, dan menu wajib diisi.'],422);
        $pdo->beginTransaction();
        try {
            $clean=[];$total=0;
            $group=[];foreach($items as $i){$id=(string)($i['productId']??'');$qty=filter_var($i['qty']??null,FILTER_VALIDATE_INT);if(!$id||!$qty||$qty<1||$qty>10)throw new RuntimeException('Jumlah porsi tidak valid.');$group[$id]=($group[$id]??0)+$qty;}
            ksort($group);
            foreach($group as $id=>$qty){
                $q=$pdo->prepare('SELECT id,name,price,initial_stock FROM products WHERE id=? FOR UPDATE');$q->execute([$id]);$p=$q->fetch();
                if(!$p)throw new RuntimeException('Menu tidak ditemukan.');
                $initial=(int)$p['initial_stock'];$soldToday=sold($pdo,$id);$available=$initial>0?$initial-($soldToday%$initial):0;
                if($qty>$available)throw new RuntimeException('Stok '.$p['name'].' tidak mencukupi.');
                $clean[]=['productId'=>$id,'name'=>$p['name'],'price'=>(int)$p['price'],'qty'=>$qty];$total+=(int)$p['price']*$qty;
            }
            $id='HIHU-'.strtoupper(bin2hex(random_bytes(5)));
            $q=$pdo->prepare('INSERT INTO orders(id,customer_name,customer_phone,customer_address,total) VALUES(?,?,?,?,?)');$q->execute([$id,$name,$phone,$address,$total]);
            $q=$pdo->prepare('INSERT INTO order_items(order_id,product_id,product_name,unit_price,qty) VALUES(?,?,?,?,?)');
            foreach($clean as $i)$q->execute([$id,$i['productId'],$i['name'],$i['price'],$i['qty']]);
            $pdo->commit();reply(['id'=>$id,'name'=>$name,'items'=>$clean,'total'=>$total,'status'=>'diterima','createdAt'=>date(DATE_ATOM)]);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    if ($action==='track') {
        $id=strtoupper(trim((string)($in['id']??'')));$q=$pdo->prepare('SELECT id,total,status,created_at AS createdAt,EXISTS(SELECT 1 FROM reviews r WHERE r.order_id=orders.id) AS reviewed FROM orders WHERE id=?');$q->execute([$id]);$o=$q->fetch();
        if(!$o)reply(['error'=>'Nomor pesanan tidak ditemukan.'],404);$o['total']=(int)$o['total'];$o['reviewed']=(bool)$o['reviewed'];$o['items']=orderItems($pdo,$id);reply($o);
    }
    if ($action==='submit-review') {
        $id=strtoupper(trim((string)($in['id']??'')));$phone=preg_replace('/\D/','',(string)($in['phone']??''));
        $rating=filter_var($in['rating']??null,FILTER_VALIDATE_INT);$comment=trim((string)($in['comment']??''));
        if(!$rating||$rating<1||$rating>5||strlen($comment)<3||strlen($comment)>500)reply(['error'=>'Pilih nilai 1–5 bintang dan tulis ulasan 3–500 karakter.'],422);
        $q=$pdo->prepare('SELECT customer_name,customer_phone,status FROM orders WHERE id=?');$q->execute([$id]);$order=$q->fetch();
        if(!$order||preg_replace('/\D/','',$order['customer_phone'])!==$phone)reply(['error'=>'Nomor pesanan atau nomor WhatsApp tidak cocok.'],403);
        if($order['status']!=='selesai')reply(['error'=>'Ulasan dapat dikirim setelah status pesanan Selesai.'],409);
        $q=$pdo->prepare('SELECT 1 FROM reviews WHERE order_id=?');$q->execute([$id]);if($q->fetchColumn())reply(['error'=>'Pesanan ini sudah memiliki ulasan.'],409);
        $name=trim(explode(' ',trim($order['customer_name']))[0]);if($name==='')$name='Pelanggan Hihu';
        $q=$pdo->prepare('INSERT INTO reviews(order_id,display_name,rating,comment) VALUES(?,?,?,?)');$q->execute([$id,$name,$rating,$comment]);reply(['ok'=>true]);
    }
    adminOnly();
    if($action==='status'){
        $s=(string)($in['status']??'');if(!in_array($s,['diterima','diproses','diantarkan','selesai'],true))reply(['error'=>'Status tidak valid.'],422);
        $q=$pdo->prepare('UPDATE orders SET status=? WHERE id=?');$q->execute([$s,$in['id']??'']);reply(['ok'=>true]);
    }
    if($action==='delete-order'){$q=$pdo->prepare('DELETE FROM orders WHERE id=?');$q->execute([$in['id']??'']);reply(['ok'=>true]);}
    if($action==='edit-order'){
        $id=(string)($in['id']??'');$name=trim((string)($in['name']??''));$phone=trim((string)($in['phone']??''));$address=trim((string)($in['address']??''));$items=$in['items']??[];
        if(!$name||strlen($name)>100||strlen($phone)<6||strlen($address)<1||strlen($address)>300||!is_array($items))reply(['error'=>'Data pesanan tidak valid.'],422);
        $pdo->beginTransaction();try{
            $q=$pdo->prepare('SELECT id,DATE(created_at)=CURDATE() AS is_today FROM orders WHERE id=? FOR UPDATE');$q->execute([$id]);$orderRow=$q->fetch();if(!$orderRow)throw new RuntimeException('Pesanan tidak ditemukan.');
            $group=[];foreach($items as $i){$pid=(string)($i['productId']??'');$qty=filter_var($i['qty']??null,FILTER_VALIDATE_INT);if(!$pid||!$qty||$qty<1||$qty>10)throw new RuntimeException('Jumlah item tidak valid.');$group[$pid]=($group[$pid]??0)+$qty;}if(!$group)throw new RuntimeException('Pesanan harus memiliki minimal satu menu.');ksort($group);
            $clean=[];$total=0;foreach($group as $pid=>$qty){$q=$pdo->prepare('SELECT id,name,price,initial_stock FROM products WHERE id=? FOR UPDATE');$q->execute([$pid]);$p=$q->fetch();if(!$p)throw new RuntimeException('Menu tidak ditemukan.');$initial=(int)$p['initial_stock'];if((int)$orderRow['is_today']===1){$soldToday=sold($pdo,$pid,$id);$available=$initial>0?$initial-($soldToday%$initial):0;if($qty>$available)throw new RuntimeException('Stok '.$p['name'].' tidak mencukupi.');}$clean[]=[$pid,$p['name'],(int)$p['price'],$qty];$total+=(int)$p['price']*$qty;}
            $q=$pdo->prepare('UPDATE orders SET customer_name=?,customer_phone=?,customer_address=?,total=? WHERE id=?');$q->execute([$name,$phone,$address,$total,$id]);$pdo->prepare('DELETE FROM order_items WHERE order_id=?')->execute([$id]);$q=$pdo->prepare('INSERT INTO order_items(order_id,product_id,product_name,unit_price,qty) VALUES(?,?,?,?,?)');foreach($clean as $i)$q->execute([$id,...$i]);$pdo->commit();reply(['ok'=>true]);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    if($action==='add-product'){
        $name=trim((string)($in['name']??''));$price=filter_var($in['price']??null,FILTER_VALIDATE_INT);if(!$name||strlen($name)>120||!$price||$price<1)reply(['error'=>'Nama atau harga menu tidak valid.'],422);
        $id='menu-'.bin2hex(random_bytes(8));$q=$pdo->prepare('INSERT INTO products(id,name,description,price,initial_stock,style) VALUES(?,?,?,?,10,?)');$q->execute([$id,$name,'Menu baru Martabak Tahu Hihu.',$price,'original']);reply(['ok'=>true]);
    }
    if($action==='update-product'){
        $id=(string)($in['id']??'');$q=$pdo->prepare('SELECT initial_stock FROM products WHERE id=?');$q->execute([$id]);$p=$q->fetch();if(!$p)reply(['error'=>'Menu tidak ditemukan.'],404);
        if(isset($in['price'])){$n=filter_var($in['price'],FILTER_VALIDATE_INT);if(!$n||$n<1)reply(['error'=>'Harga tidak valid.'],422);$pdo->prepare('UPDATE products SET price=? WHERE id=?')->execute([$n,$id]);}
        if(isset($in['initialStock'])){$n=filter_var($in['initialStock'],FILTER_VALIDATE_INT);$initial=(int)$p['initial_stock'];$used=$initial>0?sold($pdo,$id)%$initial:0;if($n===false||$n<$used)reply(['error'=>'Stok awal tidak boleh di bawah porsi yang terjual pada siklus ini.'],422);$pdo->prepare('UPDATE products SET initial_stock=? WHERE id=?')->execute([$n,$id]);}
        reply(['ok'=>true]);
    }
    if($action==='delete-product'){
        if(everUsed($pdo,(string)($in['id']??'')))reply(['error'=>'Menu sudah ada dalam riwayat pesanan.'],409);
        $q=$pdo->prepare('DELETE FROM products WHERE id=?');$q->execute([$in['id']??'']);reply(['ok'=>true]);
    }
    reply(['error'=>'Endpoint tidak ditemukan.'],404);
} catch (PDOException $e) {
    $message='MySQL menolak permintaan: '.$e->getMessage();
    if (str_starts_with((string)$e->getCode(),'08') || in_array((int)$e->getCode(),[1045,1049],true)) {
        $message='Koneksi database gagal. Periksa config.php, pastikan MySQL XAMPP berjalan, dan database martabak_hihu sudah diimpor.';
    }
    reply(['error'=>$message],500);
} catch (Throwable $e) {
    $message=$e->getMessage();
    reply(['error'=>$message],500);
}
