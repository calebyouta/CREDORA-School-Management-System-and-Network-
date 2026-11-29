<?php
// Sends one test SMS or WhatsApp message with the provider set in config/config.php.
// Usage (from C:\Xaamp\htdocs\eduvora):
//   C:\Xaamp\php\php.exe alerts_test.php sms 677123456
//   C:\Xaamp\php\php.exe alerts_test.php whatsapp 677123456
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/app/bootstrap.php';

[$channel, $phone] = [$argv[1] ?? '', $argv[2] ?? ''];
if (!in_array($channel, ['sms', 'whatsapp'], true) || $phone === '') {
    echo "Usage: php alerts_test.php sms|whatsapp <phone number>\n";
    exit(1);
}
$driver = config($channel . '.driver', 'log');
echo "Channel: $channel   Provider: $driver   To: " . (phone_e164($phone) ?: 'invalid number') . "\n";
if ($driver === 'log') echo "Provider is 'log': the message is only written to storage/logs/$channel.log, nothing is sent.\n";

$text = 'CREDORA test message ' . date('H:i') . '. If you received this, alerts are working.';
[$ok, $ref, $err] = $channel === 'sms' ? sms_deliver($phone, $text) : whatsapp_deliver($phone, $text);
echo $ok ? "Sent. Provider reference: $ref\n" : "FAILED: $err\n";
exit($ok ? 0 : 1);
