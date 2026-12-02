<?php
require_once __DIR__ . '/_bootstrap.php';
api_require_method(['GET', 'POST', 'PUT', 'DELETE']);
$user = require_auth($db);
$uid  = $user['id'];

if (api_method() === 'GET') {
    api_ok('Sepet getirildi.', api_cart_payload($db, $uid));
}

$in        = api_input();
$action    = (string)($in['action'] ?? $_GET['action'] ?? '');
if ($action === '') {
    $action = api_method() === 'PUT' ? 'update' : (api_method() === 'DELETE' ? (isset($in['product_id']) || isset($_GET['product_id']) ? 'remove' : 'clear') : '');
}
$productId = (int)($in['product_id'] ?? $_GET['product_id'] ?? 0);
$variantId = (int)($in['variant_id'] ?? $_GET['variant_id'] ?? 0);
$quantity  = (int)($in['quantity'] ?? $_GET['quantity'] ?? 1);

if (!in_array($action, ['add', 'update', 'remove', 'clear'], true)) {
    api_error('Geçersiz işlem. Kullanılabilir: add, update, remove, clear.', 422);
}

if ($action === 'clear') {
    $db->prepare("DELETE FROM cart_items WHERE user_id = ?")->execute([$uid]);
    api_ok('Sepet temizlendi.', api_cart_payload($db, $uid));
}

if ($productId <= 0) {
    api_error('product_id zorunludur.', 422);
}

$prod = $db->prepare("SELECT id, name FROM products WHERE id = ? LIMIT 1");
$prod->execute([$productId]);
$product = $prod->fetch();
if (!$product) {
    api_error('Parfüm bulunamadı.', 404);
}

$variant = null;
$variants = product_variants($db, $productId);
if ($variantId > 0) {
    foreach ($variants as $v) {
        if ((int)$v['id'] === $variantId) { $variant = $v; break; }
    }
    if (!$variant) {
        api_error('Seçilen hacim bu parfüme ait değil.', 422);
    }
} elseif ($action === 'add') {
    $variant = pick_default_variant($variants, true);
}

try {
    $db->beginTransaction();

    if ($action === 'add') {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Adet en az 1 olmalıdır.');
        }
        if (!$variant) {
            throw new RuntimeException('Bu ürün şu anda stokta bulunmuyor.');
        }
        $lock = $db->prepare("SELECT stock FROM product_variants WHERE id = ? FOR UPDATE");
        $lock->execute([(int)$variant['id']]);
        $stock = (int)$lock->fetchColumn();
        if ($stock <= 0) {
            throw new RuntimeException('Bu ürün şu anda stokta bulunmuyor.');
        }
        $cur = $db->prepare("SELECT quantity FROM cart_items WHERE user_id = ? AND product_id = ? AND variant_id = ? FOR UPDATE");
        $cur->execute([$uid, $productId, (int)$variant['id']]);
        $existing = (int)$cur->fetchColumn();
        $newQty = min($existing + $quantity, $stock);
        $db->prepare("
            INSERT INTO cart_items (user_id, product_id, variant_id, quantity) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)
        ")->execute([$uid, $productId, (int)$variant['id'], $newQty]);
        $message = ($existing + $quantity > $stock)
            ? 'Stok sınırına ulaşıldı. Sepetteki adet mevcut stok kadar (' . $stock . ') ayarlandı.'
            : $product['name'] . ' (' . $variant['volume'] . ') sepete eklendi.';
        $status = 201;
    } else {
        if (!$variant) {
            $line = $db->prepare("SELECT variant_id FROM cart_items WHERE user_id = ? AND product_id = ? ORDER BY id ASC LIMIT 1");
            $line->execute([$uid, $productId]);
            $vid = (int)$line->fetchColumn();
            foreach ($variants as $v) {
                if ((int)$v['id'] === $vid) { $variant = $v; break; }
            }
        }
        $cur = $db->prepare("SELECT id, quantity FROM cart_items WHERE user_id = ? AND product_id = ? AND variant_id = ? FOR UPDATE");
        $cur->execute([$uid, $productId, $variant ? (int)$variant['id'] : 0]);
        $row = $cur->fetch();
        if (!$row) {
            throw new OutOfBoundsException('Bu ürün sepetinizde bulunmuyor.');
        }
        $status = 200;
        if ($action === 'remove' || $quantity <= 0) {
            $db->prepare("DELETE FROM cart_items WHERE id = ?")->execute([(int)$row['id']]);
            $message = 'Ürün sepetten çıkarıldı.';
        } else {
            $lock = $db->prepare("SELECT stock FROM product_variants WHERE id = ? FOR UPDATE");
            $lock->execute([(int)$variant['id']]);
            $stock = (int)$lock->fetchColumn();
            if ($stock <= 0) {
                $db->prepare("DELETE FROM cart_items WHERE id = ?")->execute([(int)$row['id']]);
                $message = 'Ürün tükendiği için sepetten çıkarıldı.';
            } else {
                $newQty = min($quantity, $stock);
                $db->prepare("UPDATE cart_items SET quantity = ? WHERE id = ?")->execute([$newQty, (int)$row['id']]);
                $message = $quantity > $stock ? 'En fazla mevcut stok adedi (' . $stock . ') kadar ekleyebilirsiniz.' : 'Sepet güncellendi.';
            }
        }
    }
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if ($e instanceof OutOfBoundsException) {
        api_error($e->getMessage(), 404);
    }
    if ($e instanceof InvalidArgumentException || $e instanceof RuntimeException) {
        api_error($e->getMessage(), 422);
    }
    throw $e;
}

api_ok($message, api_cart_payload($db, $uid), $status);