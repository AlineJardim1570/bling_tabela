<?php
declare(strict_types=1);

require_once __DIR__ . '/../bling/BlingClient.php';

$cfg = require __DIR__ . '/../bling/config.php';
$base = dirname(__DIR__);
$ordersDir = $base . '/storage/orders';


$codesParam = isset($_GET['codes']) ? (string)$_GET['codes'] : '';
$autoParam  = isset($_GET['auto']) ? (string)$_GET['auto'] : '';
$codes = $codesParam !== '' ? array_filter(array_map('trim', explode(',', $codesParam))) : ['194','101683','98796','102722'];

$buckets = $cfg['status_buckets']['vendas'] ?? [];
$bucketOrder = array_values($buckets);


$countsByCode = [];
foreach ($codes as $code) {
    $countsByCode[$code] = array_fill_keys($bucketOrder, 0.0);
    $countsByCode[$code]['Total'] = 0.0;
}


$baseVendasDir = $ordersDir . '/vendas';
foreach ($bucketOrder as $bucketName) {
    $bucketDir = $baseVendasDir . '/' . $bucketName;
    $detailFiles = glob($bucketDir . '/pedido_*.json') ?: [];
    foreach ($detailFiles as $df) {
        $doc = json_decode((string)file_get_contents($df), true);
        if (!is_array($doc) || !isset($doc['data'])) continue;
        $order = $doc['data'];
        $items = $order['itens'] ?? [];
        if (!is_array($items)) continue;
        foreach ($items as $item) {
            $itemCode = (string)($item['codigo'] ?? '') ;
            if ($itemCode === '') continue;
            if (!in_array($itemCode, $codes, true)) continue;
            $qtd = (float)($item['quantidade'] ?? 0);
            $countsByCode[$itemCode][$bucketName] += $qtd;
            $countsByCode[$itemCode]['Total'] += $qtd;
        }
    }
}


$client = new BlingClient($cfg);
$productInfo = [];
foreach ($codes as $code) {
    try {
        $row = $client->findProductByCode($code);
        $nome = '';
        $estoque = null;

        if (is_array($row)) {
            
            $nomeCands = [
                isset($row['descricao']) ? (string)$row['descricao'] : '',
                isset($row['nome']) ? (string)$row['nome'] : '',
                isset($row['descricaoCurta']) ? (string)$row['descricaoCurta'] : '',
                isset($row['titulo']) ? (string)$row['titulo'] : '',
            ];
            foreach ($nomeCands as $cand) {
                if (trim($cand) !== '') { $nome = $cand; break; }
            }

            
            if (isset($row['estoqueAtual'])) {
                $estoque = (float)$row['estoqueAtual'];
            } elseif (isset($row['estoque']['saldoVirtualTotal'])) {
                $estoque = (float)$row['estoque']['saldoVirtualTotal'];
            } elseif (isset($row['estoque']['saldoAtual'])) {
                $estoque = (float)$row['estoque']['saldoAtual'];
            }

            
            if ($estoque === null && isset($row['depositos']) && is_array($row['depositos'])) {
                $sum = 0.0; $found = false;
                foreach ($row['depositos'] as $dep) {
                    if (isset($dep['estoque'])) { $sum += (float)$dep['estoque']; $found = true; continue; }
                    if (isset($dep['saldoAtual'])) { $sum += (float)$dep['saldoAtual']; $found = true; continue; }
                    if (isset($dep['saldo'])) { $sum += (float)$dep['saldo']; $found = true; continue; }
                }
                if ($found) { $estoque = $sum; }
            }

            
            if ($estoque === null) {
                $pid = isset($row['id']) ? (int)$row['id'] : $client->getProductIdByCode($code);
                if ($pid) {
                    try {
                        $saldos = $client->getProductSaldosByProductId($pid);
                        if (isset($saldos['data']) && is_array($saldos['data'])) {
                            $sum = 0.0;
                            foreach ($saldos['data'] as $linha) {
                                if (isset($linha['saldo']['disponivel'])) { $sum += (float)$linha['saldo']['disponivel']; continue; }
                                if (isset($linha['saldo']['atual'])) { $sum += (float)$linha['saldo']['atual']; continue; }
                                if (isset($linha['quantidade'])) { $sum += (float)$linha['quantidade']; continue; }
                            }
                            $estoque = $sum;
                        }
                    } catch (Throwable $e) {
                       
                    }
                }
            }
        }
        $productInfo[$code] = [
            'descricao' => $nome,
            'estoque' => $estoque,
        ];
    } catch (Throwable $e) {
        $productInfo[$code] = [
            'descricao' => '',
            'estoque' => null,
        ];
    }
}

?><!doctype html>
<html lang="pt-br">
<head>
<meta charset="utf-8">
<title>Tabela de Produtos por Situação</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,'Helvetica Neue',Arial,sans-serif;margin:0;padding:2rem;background:#f7f7f7;color:#222}
.container{max-width:1200px;margin:auto;background:#fff;padding:2rem;border-radius:12px;box-shadow:0 2px 10px rgba(0,0,0,.06)}
h1{margin:0 0 1rem}
table{width:100%;border-collapse:collapse}
th,td{padding:.7rem;border-bottom:1px solid #eee;text-align:left}
.small{color:#666}
.badge{display:inline-block;padding:.2rem .5rem;border-radius:999px;background:#f0f0f0}
</style>
</head>
<body>
<div class="container">
  <h1>Tabela de Produtos por Situação</h1>
  <?php if ($autoParam==='1'): ?>
  <script>setInterval(function(){ location.reload(); }, 15000);</script>
  <?php endif; ?>
  <table>
    <thead>
      <tr>
        <th>Código</th>
        <th>Descrição</th>
        <th>Estoque</th>
        <?php foreach ($bucketOrder as $b): ?>
          <th><?php echo htmlspecialchars($b); ?></th>
        <?php endforeach; ?>
        <th>Total</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($codes as $code):
        $info = $productInfo[$code] ?? ['descricao'=>'','estoque'=>null];
      ?>
        <tr>
          <td><span class="badge"><?php echo htmlspecialchars($code); ?></span></td>
          <td><?php echo htmlspecialchars($info['descricao'] ?? ''); ?></td>
          <td><?php echo $info['estoque'] === null ? '-' : number_format((float)$info['estoque'], 2, ',', '.'); ?></td>
          <?php foreach ($bucketOrder as $b): ?>
            <td><?php echo number_format((float)$countsByCode[$code][$b], 2, ',', '.'); ?></td>
          <?php endforeach; ?>
          <td><?php echo number_format((float)$countsByCode[$code]['Total'], 2, ',', '.'); ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <p style="margin-top:1rem"><a href="./">Voltar</a></p>
</div>
</body>
</html>


