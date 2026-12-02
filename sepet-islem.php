<?php
require_once __DIR__ . '/config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /sepet');
    exit;
}

$action    = $_POST['action'] ?? '';
$productId = (int)($_POST['product_id'] ?? 0);
$variantId = (int)($_POST['variant_id'] ?? 0);
$quantity  = max(1, (int)($_POST['quantity'] ?? 1));
$redirect  = safe_redirect_path($_POST['redirect'] ?? '/sepet', '/sepet');

// Eski anahtarları (yalnızca ürün kimliği) varyant bazlı anahtarlara çevir ve sepeti yükle
cart_items($db);
$cart = cart_raw($db);

// Güncelle/kaldır için sepet anahtarını bul (varyant verilmediyse ürünün tek satırı)
$findKey = function (int $pid, int $vid) use (&$cart): ?string {
    if ($vid > 0) {
        $k = cart_key($pid, $vid);
        return isset($cart[$k]) ? $k : null;
    }
    foreach (array_keys($cart) as $k) {
        if (cart_parse_key($k)[0] === $pid) {
            return (string)$k;
        }
    }
    return null;
};

if ($action === 'add' && $productId > 0) {
    $stmt = $db->prepare("SELECT id, name FROM products WHERE id = ? LIMIT 1");
    $stmt->execute([$productId]);
    $product = $stmt->fetch();

    $variant = null;
    if ($product) {
        $variants = product_variants($db, $productId);
        if ($variantId > 0) {
            foreach ($variants as $v) {
                if ((int)$v['id'] === $variantId) { $variant = $v; break; }
            }
        } else {
            $variant = pick_default_variant($variants, true);
        }
    }

    if (!$product || !$variant || (int)$variant['stock'] <= 0) {
        $_SESSION['cart_error'] = 'Bu ürün şu anda stokta bulunmuyor.';
    } else {
        $key        = cart_key($productId, (int)$variant['id']);
        $currentQty = (int)($cart[$key] ?? 0);
        $newQty     = $currentQty + $quantity;
        $label      = $product['name'] . ' (' . $variant['volume'] . ')';

        if ($newQty > (int)$variant['stock']) {
            $newQty = (int)$variant['stock'];
            $_SESSION['cart_error'] = $label . ' için stok sınırına ulaşıldı. Sepetteki adet mevcut stok kadar (' . $variant['stock'] . ') ayarlandı.';
        } else {
            $_SESSION['cart_success'] = $label . ' sepetinize eklendi.';
        }

        $cart[$key] = $newQty;
    }
}

if ($action === 'update' && $productId > 0 && isset($_POST['quantity'])) {
    $newQty = (int)($_POST['quantity'] ?? 0);
    $key    = $findKey($productId, $variantId);

    if ($key !== null) {
        if ($newQty <= 0) {
            unset($cart[$key]);
            $_SESSION['cart_success'] = 'Ürün sepetten çıkarıldı.';
        } else {
            $stmt = $db->prepare("SELECT stock FROM product_variants WHERE id = ? AND product_id = ? LIMIT 1");
            $stmt->execute([cart_parse_key($key)[1], $productId]);
            $stock = (int)$stmt->fetchColumn();

            if ($stock <= 0) {
                unset($cart[$key]);
                $_SESSION['cart_error'] = 'Ürün tükendiği için sepetten çıkarıldı.';
            } elseif ($newQty > $stock) {
                $cart[$key] = $stock;
                $_SESSION['cart_error'] = 'En fazla mevcut stok adedi (' . $stock . ') kadar ekleyebilirsiniz.';
            } else {
                $cart[$key] = $newQty;
                $_SESSION['cart_success'] = 'Sepet güncellendi.';
            }
        }
    }
}

if ($action === 'remove' && $productId > 0) {
    $key = $findKey($productId, $variantId);
    if ($key !== null) {
        unset($cart[$key]);
    }
    $_SESSION['cart_success'] = 'Ürün sepetten çıkarıldı.';
}

if ($action === 'clear') {
    $cart = [];
    $_SESSION['cart_success'] = 'Sepetiniz temizlendi.';
}

cart_write($db, $cart);

if (wants_json()) {
    header('Content-Type: application/json; charset=utf-8');
    $toasts = toast_collect();
    echo json_encode([
        'success' => !in_array('error', array_column($toasts, 'type'), true),
        'message' => $toasts[0]['message'] ?? '',
        'cart'    => cart_count($db),
        'toasts'  => $toasts,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Location: ' . $redirect);
exit;
