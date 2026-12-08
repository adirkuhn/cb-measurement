<?php
/**
 * Command line bridge for tools/ads_conversion_upload.py (runs on the host, which
 * holds the Google credentials; WordPress never sees them).
 *
 *   php bin/server-conversions.php due
 *       → stdout JSON {"events":[Data Manager API Event…]} (transactionId = order ID)
 *   php bin/server-conversions.php mark {orderId} {result}
 *       → stores the upload result so the order is never sent twice
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require dirname(__DIR__, 4) . '/wp-load.php';

use CbMeasurement\WooCommerce\OrderConversions;

$command = $argv[1] ?? '';
if ($command === 'due') {
    $now = new DateTimeImmutable('now', wp_timezone());
    $events = array_values(array_map(
        static fn($conversion) => $conversion->toDataManagerEvent(),
        OrderConversions::due($now)
    ));
    echo json_encode(['events' => $events], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
    exit(0);
}
if ($command === 'mark' && ctype_digit($argv[2] ?? '') && preg_match('/^[\w .:,()\/-]{1,200}$/', $argv[3] ?? '') === 1) {
    OrderConversions::markHandled((int) $argv[2], $argv[3]);
    exit(0);
}

fwrite(STDERR, "usage: server-conversions.php due | mark {orderId} {result}\n");
exit(2);
