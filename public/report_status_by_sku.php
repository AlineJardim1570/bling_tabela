<?php
declare(strict_types=1);

$cfg = require __DIR__ . '/../bling/config.php';
$base = dirname(__DIR__);
$ordersDir = $base . '/storage/orders';

$sku = isset($_GET['sku']) ? trim((string)$_GET['sku']) : '';
if ($sku === '') {
    http_response_code(400);
    echo 'Faltou o parâmetro sku';
    exit;
}

$bucketsMap = $cfg['status_buckets']['vendas'] ?? [];
$counts = [];


$baseVendasDir = $ordersDir . '/vendas';
$bucketDirs = glob($baseVendasDir . '/*', GLOB_ONLYDIR) ?: [];
foreach ($bucketDirs as $bucketDir) {
    $bucketName = basename($bucketDir);
    $detailFiles = glob($bucketDir . '/pedido_*.json') ?: [];
    foreach ($detailFiles as $df) {
        $doc = json_decode((string)file_get_contents($df), true);
        if (!is_array($doc) || !isset($doc['data'])) continue;
        $orderData = $doc['data'];
        $items = $orderData['itens'] ?? [];
        if (!is_array($items)) continue;
        foreach ($items as $item) {
            $code = $item['codigo'] ?? ($item['sku'] ?? ($item['codigoProduto'] ?? null));
            if ($sku !== '' && (string)$code !== $sku) {
                continue;
            }
            $qtd = (float)($item['quantidade'] ?? $item['quantity'] ?? 0);
            if (!isset($counts[$bucketName])) $counts[$bucketName] = 0.0;
            $counts[$bucketName] += $qtd;
        }
    }
}

$bucketOrder = array_values($bucketsMap);
uksort($counts, function($a,$b) use ($bucketOrder){
    $ia = array_search($a, $bucketOrder, true);
    $ib = array_search($b, $bucketOrder, true);
    $ia = $ia === false ? 999 : $ia;
    $ib = $ib === false ? 999 : $ib;
    return $ia <=> $ib;
});

?><!doctype html>
<html lang="pt-br">
<head>
<meta charset="utf-8">
<title>Relatório por SKU — <?php echo htmlspecialchars($sku); ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,'Helvetica Neue',Arial,sans-serif;margin:0;padding:2rem;background:#f7f7f7;color:#222}
.container{max-width:900px;margin:auto;background:#fff;padding:2rem;border-radius:12px;box-shadow:0 2px 10px rgba(0,0,0,.06)}
h1{margin:0 0 1rem}
table{width:100%;border-collapse:collapse}
th,td{padding:.7rem;border-bottom:1px solid #eee;text-align:left}
.badge{display:inline-block;padding:.2rem .5rem;border-radius:999px;background:#f0f0f0}
</style>
</head>
<body>
<div class="container">
  <h1>SKU: <?php echo htmlspecialchars($sku); ?></h1>
  <table>
    <thead><tr><th>Status (bucket)</th><th>Quantidade</th></tr></thead>
    <tbody>
      <?php foreach ($counts as $bucket => $qtd): ?>
        <tr>
          <td><span class="badge"><?php echo htmlspecialchars($bucket); ?></span></td>
          <td><?php echo number_format($qtd, 2, ',', '.'); ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$counts): ?>
        <tr><td colspan="2">Nenhum pedido com este SKU foi encontrado nos dados locais.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
  <p style="margin-top:1rem"><a href="./">Voltar</a></p>
</div>
</body>
</html>
