<?php
declare(strict_types=1);

$base = dirname(__DIR__);
$cpFile = $base . '/storage/checkpoints/orders_checkpoint.json';
$logFile= $base . '/storage/logs/fetch_orders.log';
$tokens = $base . '/storage/bling_oauth_tokens.json';

$cp = file_exists($cpFile) ? json_decode((string)file_get_contents($cpFile), true) : null;
$log = file_exists($logFile) ? @file_get_contents($logFile) : '';
$tk  = file_exists($tokens) ? json_decode((string)file_get_contents($tokens), true) : null;

?><!doctype html>
<html lang="pt-br">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,'Helvetica Neue',Arial,sans-serif;margin:0;padding:2rem;background:#f7f7f7;color:#222}
.container{max-width:900px;margin:auto;background:#fff;padding:2rem;border-radius:12px;box-shadow:0 2px 10px rgba(0,0,0,.06)}
h1{margin:0 0 1rem}
pre{background:#111;color:#eee;padding:1rem;border-radius:8px;overflow:auto;max-height:300px}
.grid{display:grid;gap:1rem;grid-template-columns:1fr 1fr}
.card{border:1px solid #eee;border-radius:10px;padding:1rem}
.small{color:#666;font-size:.9rem}
code{background:#f0f0f0;padding:.2rem .4rem;border-radius:6px}
a.button{display:inline-block;padding:.6rem 1rem;border-radius:8px;background:#bc0000;color:#fff;text-decoration:none}
.badge{display:inline-block;padding:.1rem .5rem;border-radius:999px;background:#f0f0f0}
</style>
</head>
<body>
<div class="container">
  <h1>SDAMed • Bling OAuth + Cron</h1>
  <p class="small">Autorize seu app no Bling e acompanhe o coletor.</p>

  <div class="card" style="margin-bottom:1rem">
    <h3>1) Autorização OAuth</h3>
    <?php if ($tk && !empty($tk['access_token'])): ?>
      <p>Status: <span class="badge">Tokens presentes</span></p>
    <?php else: ?>
      <p>Status: <span class="badge">Pendente</span></p>
      <p><a class="button" href="oauth/start.php">Conectar ao Bling</a></p>
    <?php endif; ?>
    <p class="small">Redirect configurado em <code>bling/config.php</code>.</p>
  </div>

  <div class="grid">
    <div class="card">
      <h3>Checkpoint</h3>
      <pre><?php echo htmlspecialchars(json_encode($cp, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)); ?></pre>
    </div>
    <div class="card">
      <h3>Últimos logs</h3>
      <pre><?php echo htmlspecialchars($log ?: '(sem logs ainda)'); ?></pre>
    </div>
  </div>

  <p style="margin-top:1rem">
    <a class="button" href="report_status_by_sku.php?sku=194">Relatório por SKU (ex.: 194)</a>
    <a class="button" style="margin-left:.5rem;background:#444" href="report_status_overview.php">Visão geral por situação</a>
    <a class="button" style="margin-left:.5rem;background:#0b8457" href="report_products_table.php">Tabela de produtos por situação</a>
  </p>
</div>
</body>
</html>
