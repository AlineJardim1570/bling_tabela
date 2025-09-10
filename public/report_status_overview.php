<?php
declare(strict_types=1);

$cfg = require __DIR__ . '/../bling/config.php';
$base = dirname(__DIR__);
$ordersDir = $base . '/storage/orders';

$bucketsMap = $cfg['status_buckets']['vendas'] ?? [];
$overview = [];

$baseVendasDir = $ordersDir . '/vendas';
$bucketDirs = glob($baseVendasDir . '/*', GLOB_ONLYDIR) ?: [];
foreach ($bucketDirs as $bucketDir) {
    $bucketName = basename($bucketDir);
    $detailFiles = glob($bucketDir . '/pedido_*.json') ?: [];
    $numOrders = 0;
    $numItems  = 0;
    $sumQty    = 0.0;
    $sumTotal  = 0.0;

    foreach ($detailFiles as $df) {
        $doc = json_decode((string)file_get_contents($df), true);
        if (!is_array($doc) || !isset($doc['data'])) continue;
        $order = $doc['data'];
        $numOrders++;
        $sumTotal += (float)($order['total'] ?? 0);
        $items = $order['itens'] ?? [];
        if (is_array($items)) {
            foreach ($items as $item) {
                $numItems++;
                $sumQty += (float)($item['quantidade'] ?? 0);
            }
        }
    }

    $overview[$bucketName] = [
        'orders' => $numOrders,
        'items'  => $numItems,
        'qty'    => $sumQty,
        'total'  => $sumTotal,
    ];
}


$bucketOrder = array_values($bucketsMap);
uksort($overview, function($a,$b) use ($bucketOrder){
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
<title>Visão geral por situação</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,'Helvetica Neue',Arial,sans-serif;margin:0;padding:2rem;background:#f7f7f7;color:#222}
.container{max-width:1000px;margin:auto;background:#fff;padding:2rem;border-radius:12px;box-shadow:0 2px 10px rgba(0,0,0,.06)}
h1{margin:0 0 1rem}
table{width:100%;border-collapse:collapse}
th,td{padding:.7rem;border-bottom:1px solid #eee;text-align:left}
.badge{display:inline-block;padding:.2rem .5rem;border-radius:999px;background:#f0f0f0}
.small{color:#666}
</style>
</head>
<body>
<div class="container">
  <h1>Visão geral por situação</h1>
  <table>
    <thead>
      <tr>
        <th>Bucket</th>
        <th>Qtde Pedidos</th>
        <th>Qtde Itens</th>
        <th>Somatório Quantidades</th>
        <th>Somatório Total (R$)</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($overview as $bucket => $row): ?>
        <tr>
          <td><span class="badge"><?php echo htmlspecialchars($bucket); ?></span></td>
          <td><?php echo (int)$row['orders']; ?></td>
          <td><?php echo (int)$row['items']; ?></td>
          <td><?php echo number_format((float)$row['qty'], 2, ',', '.'); ?></td>
          <td><?php echo number_format((float)$row['total'], 2, ',', '.'); ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$overview): ?>
        <tr><td colspan="5">Nenhum dado detalhado encontrado em storage/orders/vendas.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
  <p style="margin-top:1rem"><a href="./">Voltar</a></p>
</div>
</body>
</html>


