<?php

function varensaMailEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function varensaBuildEmailLayout(string $eyebrow, string $title, string $bodyHtml, string $ctaText = '', string $ctaUrl = ''): string
{
    $siteName = function_exists('setting') ? setting('site_name', 'VARENSA') : 'VARENSA';
    $year     = date('Y');
    $ctaBlock = '';

    if ($ctaText !== '' && $ctaUrl !== '') {
        $ctaBlock = '
            <tr>
                <td class="mail-pad" style="font-family: Arial, Helvetica, sans-serif; padding: 6px 40px 36px; text-align: center;">
                    <table role="presentation" cellspacing="0" cellpadding="0" align="center" style="margin: 0 auto;">
                        <tr>
                            <td bgcolor="#E0B84C" style="font-family: Arial, Helvetica, sans-serif; background-color: #E0B84C; border-radius: 4px;">
                                <a href="' . varensaMailEscape($ctaUrl) . '" style="display: inline-block; background-color: #E0B84C; color: #111318; text-decoration: none; font-family: Arial, Helvetica, sans-serif; font-size: 12px; font-weight: 700; letter-spacing: 1.8px; text-transform: uppercase; padding: 15px 32px; border-radius: 4px;">
                                    ' . varensaMailEscape($ctaText) . '
                                </a>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>';
    }

    return '<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="dark">
<meta name="supported-color-schemes" content="dark">
+
+</head>
</head>
<body bgcolor="#111318" style="margin:0; padding:0; background-color:#111318; font-family: Arial, Helvetica, sans-serif; color:#B8BFC9;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#111318" class="mail-outer" style="background-color:#111318; padding: 36px 16px; font-family: Arial, Helvetica, sans-serif;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#191C24" style="max-width:600px; background-color:#191C24; border:1px solid #2E323B; border-top:3px solid #E0B84C; border-radius: 6px; font-family: Arial, Helvetica, sans-serif;">
                    <tr>
                        <td class="mail-pad" style="font-family: Arial, Helvetica, sans-serif; padding: 32px 40px 24px; text-align:center; border-bottom:1px solid #2E323B;">
                            <div style="font-family: Georgia, serif; font-size: 26px; letter-spacing: 7px; color: #E0B84C;">' . varensaMailEscape($siteName) . '</div>
                        </td>
                    </tr>
                    <tr>
                        <td class="mail-pad" style="font-family: Arial, Helvetica, sans-serif; padding: 36px 40px 14px;">
                            <div style="font-size: 11px; letter-spacing: 2.4px; color: #E0B84C; text-transform: uppercase; margin-bottom: 10px;">' . varensaMailEscape($eyebrow) . '</div>
                            <h1 class="mail-h1" style="margin: 0 0 18px; font-family: Georgia, serif; font-size: 26px; font-weight: normal; line-height: 1.25; color: #F7F7F9;">' . varensaMailEscape($title) . '</h1>
                            ' . $bodyHtml . '
                        </td>
                    </tr>
                    ' . $ctaBlock . '
                    <tr>
                        <td bgcolor="#0E1014" class="mail-pad" style="font-family: Arial, Helvetica, sans-serif; padding: 22px 40px; background-color:#0E1014; border-top:1px solid #2E323B; text-align:center; font-size: 11.5px; color: #8B93A1; line-height: 1.7; border-radius: 0 0 6px 6px;">
                            Bu e-posta ' . varensaMailEscape($siteName) . ' sipariş bildirim sistemi tarafından otomatik gönderilmiştir.<br>
                            &copy; ' . $year . ' ' . varensaMailEscape($siteName) . '. Tüm hakları saklıdır.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>';
}
function varensaSmtpRead($socket): string
{
    $response = '';
    while ($line = fgets($socket, 515)) {
        $response .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    return $response;
}

function varensaSmtpCmd($socket, string $cmd, array $expectedCodes): bool
{
    fwrite($socket, $cmd . "\r\n");
    $resp = varensaSmtpRead($socket);
    $code = (int)substr($resp, 0, 3);
    return in_array($code, $expectedCodes, true);
}

function varensaMailSanitizeHeader(string $value): string
{
    // SMTP Header Injection (CRLF) saldırılarını engeller
    return trim(preg_replace('/[\r\n]+/', ' ', $value));
}

function varensaSendMail(string $toEmail, string $toName, string $subject, string $htmlBody, string $logPrefix = 'mail'): bool
{
    $cfgPath = dirname(__DIR__) . '/config/mail.php';
    if (!is_file($cfgPath)) {
        return false;
    }

    $cfg = require $cfgPath;
    $toEmail = varensaMailSanitizeHeader($toEmail);
    $toName  = varensaMailSanitizeHeader($toName);
    $subject = varensaMailSanitizeHeader($subject);

    if (empty($cfg['enabled']) || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    if (($cfg['mode'] ?? 'demo') !== 'smtp' || empty($cfg['password'])) {
        try {
            $storageDir = dirname(__DIR__) . '/storage';
            $logDir     = $storageDir . '/mail-logs';

            if (!is_dir($logDir)) {
                @mkdir($logDir, 0750, true);
            }

            // Klasör yoksa veya yazılamıyorsa işlemi güvenle sonlandır
            if (!is_dir($logDir) || !is_writable($logDir)) {
                return false;
            }

            $maxFiles     = 25;
            $existingLogs = glob($logDir . '/*.html') ?: [];
            if (count($existingLogs) >= $maxFiles) {
                usort($existingLogs, static function (string $a, string $b): int {
                    return (@filemtime($a) ?: 0) <=> (@filemtime($b) ?: 0);
                });
                $deleteCount = count($existingLogs) - ($maxFiles - 1);
                for ($i = 0; $i < $deleteCount; $i++) {
                    if (is_file($existingLogs[$i])) {
                        @unlink($existingLogs[$i]);
                    }
                }
            }

            $safePrefix = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', $logPrefix) ?: 'mail', 0, 40);
            $uniquePart = bin2hex(random_bytes(4));
            $fileName   = date('Ymd_His') . '_' . $safePrefix . '_' . $uniquePart . '.html';
            $targetPath = $logDir . '/' . basename($fileName);

            $cspGuard = '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src data: https:;">';
            $metaBar  = '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8">' . $cspGuard . '</head><body style="margin:0;background:#111318;">'
                      . '<div style="background:#191C24;color:#B8BFC9;padding:12px 20px;font-family:monospace;font-size:12px;border-bottom:1px solid #E0B84C;">'
                      . '<strong>[DEMO MAIL ÖNİZLEME]</strong> &nbsp;|&nbsp; '
                      . '<strong>Alıcı:</strong> ' . varensaMailEscape($toName . ' <' . $toEmail . '>') . ' &nbsp;|&nbsp; '
                      . '<strong>Konu:</strong> ' . varensaMailEscape($subject) . ' &nbsp;|&nbsp; '
                      . '<strong>Tarih:</strong> ' . date('d.m.Y H:i:s')
                      . '</div>'
                      . $htmlBody
                      . '</body></html>';

            // 4) Eşzamanlı yazma çakışmasını önlemek için LOCK_EX kullan
            $written = @file_put_contents($targetPath, $metaBar, LOCK_EX);
            if ($written !== false) {
                @chmod($targetPath, 0640);
                return true;
            }
            return false;
        } catch (Throwable $e) {
            return false;
        }
    }

    try {
        $host    = (string)$cfg['host'];
        $port    = (int)$cfg['port'];
        $enc     = strtolower((string)($cfg['encryption'] ?? 'tls'));
        $timeout = (int)($cfg['timeout'] ?? 10);

        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
        if (!$socket) {
            return false;
        }

        stream_set_timeout($socket, $timeout);
        if ((int)substr(varensaSmtpRead($socket), 0, 3) !== 220) {
            fclose($socket);
            return false;
        }

        $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
        if (!varensaSmtpCmd($socket, "EHLO {$ehloHost}", [250])) {
            fclose($socket);
            return false;
        }

        if ($enc === 'tls') {
            if (!varensaSmtpCmd($socket, 'STARTTLS', [220])) {
                fclose($socket);
                return false;
            }
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($socket);
                return false;
            }
            if (!varensaSmtpCmd($socket, "EHLO {$ehloHost}", [250])) {
                fclose($socket);
                return false;
            }
        }

        if (
            !varensaSmtpCmd($socket, 'AUTH LOGIN', [334]) ||
            !varensaSmtpCmd($socket, base64_encode((string)$cfg['username']), [334]) ||
            !varensaSmtpCmd($socket, base64_encode((string)$cfg['password']), [235])
        ) {
            fclose($socket);
            return false;
        }

        $fromEmail = varensaMailSanitizeHeader((string)$cfg['from_email']);
        $fromName  = varensaMailSanitizeHeader((string)$cfg['from_name']);

        if (
            !varensaSmtpCmd($socket, "MAIL FROM:<{$fromEmail}>", [250]) ||
            !varensaSmtpCmd($socket, "RCPT TO:<{$toEmail}>", [250, 251]) ||
            !varensaSmtpCmd($socket, 'DATA', [354])
        ) {
            fclose($socket);
            return false;
        }

        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $encodedFrom    = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $encodedTo      = '=?UTF-8?B?' . base64_encode($toName) . '?=';

        $headers  = "Date: " . date('r') . "\r\n";
        $headers .= "From: {$encodedFrom} <{$fromEmail}>\r\n";
        $headers .= "To: {$encodedTo} <{$toEmail}>\r\n";
        $headers .= "Subject: {$encodedSubject}\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "Content-Transfer-Encoding: base64\r\n\r\n";

        $payload = $headers . chunk_split(base64_encode($htmlBody)) . "\r\n.";
        $sent = varensaSmtpCmd($socket, $payload, [250]);

        varensaSmtpCmd($socket, 'QUIT', [221]);
        fclose($socket);

        return $sent;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Sipariş Onay E-Postası Gönderir
 */
function sendOrderConfirmationMail(array $order, array $items): bool
{
    $scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host    = $_SERVER['HTTP_HOST'] ?? 'varensa.test';
    $baseUrl = $scheme . '://' . $host;

    $rowsHtml = '';
    foreach ($items as $item) {
        $rowsHtml .= '
            <tr>
                <td style="font-family: Arial, Helvetica, sans-serif; padding: 14px 0; border-bottom: 1px solid #2E323B; font-size: 14px; color: #F7F7F9; line-height: 1.5;">
                    <span style="font-size: 10.5px; letter-spacing: 1.4px; text-transform: uppercase; color: #E0B84C;">' . varensaMailEscape((string)$item['brand_name']) . '</span><br>
                    <strong style="font-weight: 600;">' . varensaMailEscape((string)$item['product_name']) . '</strong>
                    <span style="display: inline-block; margin-left: 6px; padding: 1px 9px; border: 1px solid #695A34; background-color: #292827; border-radius: 999px; font-size: 11px; font-weight: 600; letter-spacing: 0.4px; color: #E0B84C; white-space: nowrap;">' . varensaMailEscape((string)$item['volume']) . '</span>
                    <div style="font-size: 12px; color: #8B93A1; margin-top: 3px;">' . (int)$item['quantity'] . ' adet</div>
                </td>
                <td align="right" valign="top" style="font-family: Arial, Helvetica, sans-serif; padding: 14px 0; border-bottom: 1px solid #2E323B; font-size: 14px; font-weight: 600; color: #F7F7F9; white-space: nowrap;">
                    ' . number_format((float)$item['line_total'], 2, ',', '.') . ' ₺
                </td>
            </tr>';
    }

    $discountRow = '';
    if (!empty($order['discount_amount']) && (float)$order['discount_amount'] > 0) {
        $discountRow = '
            <tr>
                <td style="font-family: Arial, Helvetica, sans-serif; padding: 10px 0; font-size: 13px; color: #2EC486;">Kupon İndirimi (' . varensaMailEscape((string)($order['coupon_code'] ?? '')) . ')</td>
                <td align="right" style="font-family: Arial, Helvetica, sans-serif; padding: 10px 0; font-size: 13px; color: #2EC486;">-' . number_format((float)$order['discount_amount'], 2, ',', '.') . ' ₺</td>
            </tr>';
    }

    $body = '
        <p style="margin: 0 0 22px; font-size: 15px; color: #B8BFC9; line-height: 1.7;">
            Merhaba <strong style="color: #F7F7F9;">' . varensaMailEscape((string)$order['customer_name']) . '</strong>, siparişiniz başarıyla alındı ve hazırlık sırasına eklendi.
        </p>

        <div style="background-color:#111318; border:1px solid #2E323B; border-radius:6px; padding:18px 20px; margin-bottom:24px;">
            <div style="font-size:11px; color:#8B93A1; text-transform:uppercase; letter-spacing:1.6px;">Sipariş Numarası</div>
            <div style="font-size:20px; color:#E0B84C; font-weight:bold; letter-spacing:1.5px; margin-top:6px;">' . varensaMailEscape((string)$order['order_code']) . '</div>
            <div style="font-size:13px; color:#B8BFC9; margin-top:10px;">Ödeme Yöntemi: <strong style="color:#F7F7F9;">' . varensaMailEscape((string)$order['payment_method']) . '</strong></div>
        </div>

        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-bottom:18px;">
            ' . $rowsHtml . '
            ' . $discountRow . '
            <tr>
                <td style="font-family: Arial, Helvetica, sans-serif; padding: 18px 0 6px; font-size: 15px; color: #F7F7F9; font-weight: bold;">Toplam Tutar</td>
                <td align="right" style="font-family: Arial, Helvetica, sans-serif; padding: 18px 0 6px; font-size: 19px; color: #E0B84C; font-weight: bold;">' . number_format((float)$order['total_amount'], 2, ',', '.') . ' ₺</td>
            </tr>
        </table>

        <div style="background-color:#111318; border:1px solid #2E323B; border-left:3px solid #E0B84C; border-radius:6px; padding:16px 18px; font-size:13.5px; color:#B8BFC9; line-height:1.7;">
            <strong style="color:#F7F7F9;">Teslimat Adresi:</strong><br>
            ' . varensaMailEscape((string)$order['address']) . '<br>
            ' . varensaMailEscape((string)$order['district']) . ' / ' . varensaMailEscape((string)$order['city']) . '
        </div>';

    $html = varensaBuildEmailLayout(
        'SİPARİŞ ONAYI',
        'Siparişiniz Alındı',
        $body,
        'Faturayı Görüntüle',
        $baseUrl . '/fatura?kod=' . urlencode((string)$order['order_code'])
    );

    return varensaSendMail(
        (string)$order['customer_email'],
        (string)$order['customer_name'],
        'Siparişiniz Alındı - ' . $order['order_code'],
        $html,
        'siparis_' . $order['order_code']
    );
}

function sendShippingNotificationMail(array $order): bool
{
    $orderCode = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($order['order_code'] ?? ''));
    if ($orderCode === '') {
        return false;
    }

    $lockDir  = dirname(__DIR__) . '/storage/mail-locks';
    if (!is_dir($lockDir)) {
        @mkdir($lockDir, 0750, true);
    }
    $lockFile = $lockDir . '/ship_' . $orderCode . '.lock';
    if (is_file($lockFile)) {
        return false;
    }

    $scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host    = $_SERVER['HTTP_HOST'] ?? 'varensa.test';
    $baseUrl = $scheme . '://' . $host;

    $trackingNo = trim((string)($order['tracking_number'] ?? ''));
    $trackingBlock = $trackingNo !== ''
        ? '<div style="margin-top:12px; font-size:14px; color:#B8BFC9;">Kargo Takip No: <strong style="color:#E0B84C; letter-spacing:0.8px;">' . varensaMailEscape($trackingNo) . '</strong></div>'
        : '';

    $body = '
        <p style="margin: 0 0 22px; font-size: 15px; color: #B8BFC9; line-height: 1.7;">
            Merhaba <strong style="color: #F7F7F9;">' . varensaMailEscape((string)$order['customer_name']) . '</strong>, siparişiniz özenle paketlenerek anlaşmalı kargo firmasına teslim edildi.
        </p>
        <div style="background-color:#111318; border:1px solid #2E323B; border-radius:6px; padding:18px 20px; margin-bottom:20px;">
            <div style="font-size:11px; color:#8B93A1; text-transform:uppercase; letter-spacing:1.6px;">Sipariş Numarası</div>
            <div style="font-size:20px; color:#E0B84C; font-weight:bold; letter-spacing:1.5px; margin-top:6px;">' . varensaMailEscape($orderCode) . '</div>
            ' . $trackingBlock . '
        </div>
        <p style="margin: 0 0 6px; font-size: 13.5px; color: #8B93A1; line-height: 1.7;">
            Siparişinizin güncel durumunu üye panelinizden dilediğiniz zaman takip edebilirsiniz.
        </p>';

    $html = varensaBuildEmailLayout(
        'KARGO BİLDİRİMİ',
        'Siparişiniz Kargoya Verildi',
        $body,
        'Siparişimi Takip Et',
        $baseUrl . '/siparislerim'
    );

    $sent = varensaSendMail(
        (string)$order['customer_email'],
        (string)$order['customer_name'],
        'Siparişiniz Kargoya Verildi - ' . $orderCode,
        $html,
        'kargo_' . $orderCode
    );

    if ($sent && is_dir($lockDir)) {
        @file_put_contents($lockFile, date('c'), LOCK_EX);
    }

    return $sent;
}