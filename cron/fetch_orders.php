<?php
declare(strict_types=1);

$startTime = microtime(true);

require_once __DIR__ . '/../bling/BlingClient.php';

$cfg = require __DIR__ . '/../bling/config.php';

$locksDir = $cfg['locks_dir'];
$logsDir  = $cfg['logs_dir'];
$ordersDir= $cfg['orders_dir'];
$pagesDir = $cfg['pages_dir'] ?? ($ordersDir . '/pages');
$checkpointsDir = $cfg['checkpoints_dir'];

@mkdir($locksDir, 0775, true);
@mkdir($logsDir, 0775, true);
@mkdir($ordersDir, 0775, true);
@mkdir($pagesDir, 0775, true);
@mkdir($checkpointsDir, 0775, true);

$lockFile = $locksDir . '/fetch_orders.lock';
$logFile  = $logsDir . '/fetch_orders.log';
$cpFile   = $checkpointsDir . '/orders_checkpoint.json';

// LOCK: evita concorrência
$lock = @fopen($lockFile, 'c+');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}

function logmsg(string $msg): void {
    global $logFile;
    $line = sprintf("[%s] %s\n", date('Y-m-d H:i:s'), $msg);
    file_put_contents($logFile, $line, FILE_APPEND);
    echo $line;
}

$checkpoint = [
    'last_page' => 0,
    'updated_after' => null,
    'total_saved' => 0,
];
if (file_exists($cpFile)) {
    $prev = json_decode((string)file_get_contents($cpFile), true);
    if (is_array($prev)) {
        $checkpoint = array_merge($checkpoint, $prev);
    }
}

$updatedAfter = $cfg['updated_after'] ?? null;
if (empty($cfg['full_scan'])) {
    if (!$updatedAfter && !empty($checkpoint['updated_after'])) {
        $updatedAfter = $checkpoint['updated_after'];
    }
} else {
    $updatedAfter = null;
}

try {
    $client = new BlingClient($cfg);
} catch (Throwable $e) {
    logmsg('ERRO: ' . $e->getMessage());
    logmsg('Dica: abra /public/oauth/start.php para autorizar e gerar tokens.');
    if ($lock) { flock($lock, LOCK_UN); fclose($lock); @unlink($lockFile); }
    exit(1);
}

$page     = max(1, (int)$checkpoint['last_page'] + 1);
$size     = (int)$cfg['page_size'];
$pagesRun = 0;
$maxPages = (int)$cfg['max_pages_per_run'];
$maxRuntime = (int)$cfg['max_runtime_seconds'];
$maxTotalPages = (int)($cfg['max_total_pages'] ?? 0);
$prevPageHash = null;

logmsg("Iniciando fetch (page_size={$size}, max_pages_per_run={$maxPages}, updatedAfter=" . ($updatedAfter ?: 'NULL') . ").");

try {
    while (true) {
        if ($maxTotalPages > 0 && $page > $maxTotalPages) {
            logmsg("Limite total de páginas atingido (max_total_pages={$maxTotalPages}).");
            break;
        }
        if ($maxPages > 0 && $pagesRun >= $maxPages) {
            logmsg("Limite de páginas por execução atingido ({$maxPages}).");
            break;
        }
        $elapsed = microtime(true) - $startTime;
        if ($maxRuntime > 0 && $elapsed >= $maxRuntime) {
            logmsg("Limite de tempo atingido ({$maxRuntime}s).");
            break;
        }

        // Filtra somente as situações desejadas
        $situacaoFilter = array_keys($cfg['status_buckets']['vendas'] ?? []);

        $reqParams = [
            'page' => $page,
            'size' => $size,
            'updatedAfter' => $updatedAfter,
            'situacaoIds' => $situacaoFilter,
        ];
        if (!empty($cfg['enable_list_filter_by_product'])) {
            $reqParams['productCodes'] = $cfg['product_codes_filter'] ?? [];
        }
        $resp = null;
        $listAttempt = 0;
        while (true) {
            $listAttempt++;
            try {
                $resp = $client->getOrders($reqParams);
                break;
            } catch (Throwable $e) {
                $msg = $e->getMessage();
                if (strpos($msg, '429') !== false || stripos($msg, 'TOO_MANY_REQUESTS') !== false) {
                    $sleepMicros = (int)min(2000000, 300000 * $listAttempt);
                    usleep($sleepMicros);
                    if ($listAttempt < 6) { // até ~2s de espera
                        continue;
                    }
                }
                throw $e;
            }
        }

        $data = $resp['data'] ?? [];
        if (!is_array($data) || count($data) === 0) {
            logmsg("Sem dados na página {$page}. Encerrando.");
            break;
        }

        // Diagnóstico de duplicidade de página
        $pageHash = md5(json_encode($data));
        if ($prevPageHash !== null && $pageHash === $prevPageHash) {
            logmsg("ATENÇÃO: Conteúdo idêntico ao da página anterior (p={$page}).");
        }
        $prevPageHash = $pageHash;

        if (!empty($cfg['save_summary_pages'])) {
            $filename = sprintf("%s/orders_page_%06d.json", $pagesDir, $page);
            file_put_contents($filename, json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
            logmsg("SHA1 p{$page}: " . sha1(json_encode($data)));
            // Se algum arquivo foi salvo no diretório raiz por engano (run antigo), mova para pages
            foreach (glob($ordersDir . '/orders_page_*.json') ?: [] as $legacy) {
                @rename($legacy, $pagesDir . '/' . basename($legacy));
            }
        }
        $checkpoint['total_saved'] += count($data);
        $checkpoint['last_page'] = $page;

        $maxUpdated = $updatedAfter;
        foreach ($data as $order) {
            $updatedAt = $order['updatedAt'] ?? ($order['data'] ?? null);
            if ($updatedAt && (!$maxUpdated || $updatedAt > $maxUpdated)) {
                $maxUpdated = $updatedAt;
            }
        }
        if ($maxUpdated) {
            $checkpoint['updated_after'] = $maxUpdated;
        }

       
        $statusBuckets = $cfg['status_buckets']['vendas'] ?? [];
        foreach ($data as $summary) {
            $id = (int)($summary['id'] ?? 0);
            $sitId = (int)($summary['situacao']['id'] ?? 0);
            if ($id <= 0 || $sitId <= 0) { continue; }

           
            if (!isset($statusBuckets[$sitId])) { continue; }

            $bucket = $statusBuckets[$sitId] ?? ('situacao_' . $sitId);
            $bucketDir = $ordersDir . '/vendas/' . $bucket;
            @mkdir($bucketDir, 0775, true);

            
            $detailFile = sprintf("%s/pedido_%d.json", $bucketDir, $id);
            if (file_exists($detailFile)) {
                continue;
            }

            
            $attempt = 0;
            $detail = null;
            while (true) {
                $attempt++;
                try {
                    $detail = $client->getOrderById($id);
                    break;
                } catch (Throwable $e) {
                    $msg = $e->getMessage();
                    if (strpos($msg, '429') !== false || stripos($msg, 'TOO_MANY_REQUESTS') !== false) {
                        
                        usleep((int)min(1500000, 250000 * $attempt));
                        if ($attempt < 4) { continue; }
                    }
                    logmsg("Falha ao detalhar pedido {$id}: " . $msg);
                    break;
                }
            }
            if ($detail === null) { continue; }

            file_put_contents($detailFile, json_encode($detail, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));

           
            usleep(333000);
        }

        file_put_contents($cpFile, json_encode($checkpoint, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));

        if (!empty($cfg['save_summary_pages'])) {
            logmsg("Página {$page} salva em " . $filename . ". Registros acumulados: {$checkpoint['total_saved']}. updated_after=" . ($checkpoint['updated_after'] ?? 'NULL'));
        } else {
            logmsg("Página {$page} processada. Registros acumulados: {$checkpoint['total_saved']}. updated_after=" . ($checkpoint['updated_after'] ?? 'NULL'));
        }

        $page++;
        $pagesRun++;
    }

    logmsg("Concluído. last_page={$checkpoint['last_page']} total_saved={$checkpoint['total_saved']} updated_after=" . ($checkpoint['updated_after'] ?? 'NULL'));

} catch (Throwable $e) {
    logmsg("ERRO: " . $e->getMessage());
} finally {
    if ($lock) {
        flock($lock, LOCK_UN);
        fclose($lock);
        @unlink($lockFile);
    }
}
