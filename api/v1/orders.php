<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../includes/order-service.php';
api_require_method(['GET', 'POST']);
$user = require_auth($db);
$uid  = $user['id'];

function orders_payload(PDO $db, int $uid, ?string $code = null): array {
    $sql = "SELECT * FROM orders WHERE user_id = ?" . ($code !== null ? " AND order_code = ?" : "") . " ORDER BY id DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($code !== null ? [$uid, $code] : [$uid]);
    $orders = $stmt->fetchAll();
    $items = [];
    if ($orders) {
        $ids = array_map(fn($o) => (int)$o['id'], $orders);
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $it  = $db->prepare("
            SELECT oi.*, p.slug, p.image
            FROM order_items oi
            LEFT JOIN products p ON p.id = oi.product_id
            WHERE oi.order_id IN ($ph) ORDER BY oi.id ASC
        ");
        $it->execute($ids);
        foreach ($it->fetchAll() as $row) {
            $items[(int)$row['order_id']][] = [
                'product_id'   => (int)$row['product_id'],
                'variant_id'   => $row['variant_id'] !== null ? (int)$row['variant_id'] : null,
                'slug'         => $row['slug'],
                'brand'        => $row['brand_name'],
                'name'         => $row['product_name'],
                'image'        => api_image_url($row['image'] ?? null),
                'volume'       => $row['volume'],
                'volume_ml'    => volume_ml($row['volume']),
                'unit_price'   => api_money($row['unit_price']),
                'quantity'     => (int)$row['quantity'],
                'line_total'   => api_money($row['line_total']),
            ];
        }
    }
    return array_map(fn($o) => [
        'id'             => (int)$o['id'],
        'order_code'     => $o['order_code'],
        'status'         => $o['status'],
        'payment_method' => $o['payment_method'],
        'total_amount'   => api_money($o['total_amount']),
        'discount_amount'=> api_money($o['discount_amount']),
        'shipping_amount'=> api_money($o['shipping_amount'] ?? 0),
        'coupon_code'    => $o['coupon_code'],
        'currency'       => 'TRY',
        'tracking_code'  => $o['tracking_code'],
        'delivery'       => [
            'customer_name' => $o['customer_name'],
            'phone'         => $o['customer_phone'],
            'email'         => $o['customer_email'],
            'city'          => $o['city'],
            'district'      => $o['district'],
            'address'       => $o['address'],
            'note'          => $o['order_note'],
        ],
        'items'          => $items[(int)$o['id']] ?? [],
        'created_at'     => $o['created_at'],
    ], $orders);
}

if (api_method() === 'GET') {
    $code = trim((string)($_GET['code'] ?? ''));
    $list = orders_payload($db, $uid, $code !== '' ? $code : null);
    if ($code !== '') {
        if (!$list) {
            api_error('Sipariş bulunamadı.', 404);
        }
        api_ok('Sipariş getirildi.', $list[0]);
    }
    api_ok('Siparişler getirildi.', ['items' => $list, 'count' => count($list)]);
}

$in = api_input();
[$errors, $form] = order_validate_delivery($in, $user);
if ($errors) {
    api_error('Lütfen teslimat bilgilerini kontrol edin.', 422, ['errors' => $errors]);
}

$cartItems = cart_build($db, cart_db_fetch($db, $uid))['items'];
if (empty($cartItems)) {
    api_error('Sepetiniz boş veya ürünler stokta yok.', 422);
}

try {
    $res = order_create($db, $uid, $cartItems, $form, isset($in['coupon_code']) ? (string)$in['coupon_code'] : null);
} catch (InvalidArgumentException | RuntimeException $e) {
    api_error($e->getMessage(), 422);
}

$order = orders_payload($db, $uid, $res['order_code'])[0] ?? null;
api_ok('Siparişiniz alındı.', $order, 201);