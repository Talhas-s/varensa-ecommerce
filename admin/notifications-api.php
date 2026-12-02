<?php
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');

// Admin oturum kontrolü (admin/header.php ile uyumlu)
if (!isset($_SESSION['admin_id']) && !isset($_SESSION['is_admin'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Yetkisiz erişim']);
    exit;
}

$orders   = (int)$db->query("SELECT COUNT(*) FROM orders WHERE LOWER(COALESCE(status, '')) LIKE '%bekle%'")->fetchColumn();
$reviews  = (int)$db->query("SELECT COUNT(*) FROM reviews WHERE is_approved = 0")->fetchColumn();
$messages = (int)$db->query("SELECT COUNT(*) FROM contact_messages WHERE admin_reply IS NULL OR admin_reply = ''")->fetchColumn();

echo json_encode([
    'orders'   => $orders,
    'reviews'  => $reviews,
    'messages' => $messages,
]);