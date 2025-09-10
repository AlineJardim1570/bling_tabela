<?php
declare(strict_types=1);

require_once __DIR__ . '/../bling/BlingClient.php';

$cfg = require __DIR__ . '/../bling/config.php';
$base = dirname(__DIR__);
$ordersDir = $cfg['orders_dir'];
$logsDir = $cfg['logs_dir'];
@mkdir($logsDir, 0775, true);
$logFile = $logsDir . '/accel_detail_from_pages.log';

function logacc(string $msg): void {
    global $logFile;
    $line = sprintf("[%s] %s\n", date('Y-m-d H:i:s'), $msg);
    file_put_contents($logFile, $line, FILE_APPEND);
    echo $line;
}

$targetCodes = $cfg['product_codes_filter'] ?? ['194','101683','98796','102722'];
$statusBuckets = $cfg['status_buckets']['vendas'] ?? [];

try {
    $client = new BlingClient($cfg);
} catch (Throwable $e) {
    logacc('ERRO: ' . $e->getMessage());
    exit(1);
}

$pagesBase = $cfg['pages_dir'] ?? ($ordersDir . '/pages');
@mkdir($pagesBase, 0775, true);
$pages = glob($pagesBase . '/orders_page_*.json') ?: [];
sort($pages);
foreach ($pages as $pageFile) {
    $list = json_decode((string)file_get_contents($pageFile), true);
    if (!is_array($list)) continue;
    foreach ($list as $summary) {
        $id = (int)($summary['id'] ?? 0);
        $sitId = (int)($summary['situacao']['id'] ?? 0);
        if ($id <= 0 || $sitId <= 0) { continue; }
        if (!isset($statusBuckets[$sitId])) { continue; }
        $bucket = $statusBuckets[$sitId] ?? ('situacao_' . $sitId);
        $bucketDir = $ordersDir . '/vendas/' . $bucket;
        @mkdir($bucketDir, 0775, true);
        $detailFile = sprintf('%s/pedido_%d.json', $bucketDir, $id);
        if (file_exists($detailFile)) { continue; }

        
        $hasTarget = false;
        if (isset($summary['itens']) && is_array($summary['itens'])) {
            foreach ($summary['itens'] as $it) {
                $code = (string)($it['codigo'] ?? ($it['sku'] ?? ($it['codigoProduto'] ?? '')));
                if ($code !== '' && in_array($code, $targetCodes, true)) { $hasTarget = true; break; }
            }
        } else {
      
            $hasTarget = true;
        }
        if (!$hasTarget) { continue; }

       
        try {
            $detail = $client->getOrderById($id);
            file_put_contents($detailFile, json_encode($detail, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
            logacc("Detalhado pedido {$id} ({$bucket}).");
            usleep(333000);
        } catch (Throwable $e) {
            logacc("Falha detalhe {$id}: " . $e->getMessage());
        }
    }
}

logacc('Concluído acelerador.');


