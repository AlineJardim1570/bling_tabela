<?php
declare(strict_types=1);

require_once __DIR__ . '/../bling/BlingClient.php';

$cfg = require __DIR__ . '/../bling/config.php';
$code = $argv[1] ?? '194';
echo "Codigo: {$code}\n";

try {
    $client = new BlingClient($cfg);
    $res = $client->getProductByCode($code);
    echo "\n=== GET /produtos?codigo={$code} ===\n";
    echo json_encode($res, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE), "\n";

   
    $row = $client->findProductByCode($code);
    echo "\n=== findProductByCode({$code}) ROW ===\n";
    echo json_encode($row, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE), "\n";

    if (is_array($row) && isset($row['id'])) {
        $pid = (int)$row['id'];
        $saldos = $client->getProductSaldosByProductId($pid);
        echo "\n=== GET /produtos/saldos?produtoId={$pid} ===\n";
        echo json_encode($saldos, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE), "\n";
    }

} catch (Throwable $e) {
    fwrite(STDERR, "Erro: " . $e->getMessage() . "\n");
    exit(1);
}


