<?php
declare(strict_types=1);
session_start();

$cfg = require __DIR__ . '/../../bling/config.php';
require_once __DIR__ . '/../../bling/TokenStore.php';

// Valida state
$expectedState = $_SESSION['bling_oauth_state'] ?? null;
$state = $_GET['state'] ?? null;
$code  = $_GET['code'] ?? null;
$error = $_GET['error'] ?? null;
$desc  = $_GET['error_description'] ?? null;

if ($error) {
    http_response_code(400);
    echo 'Erro retornado pelo Bling: ' . htmlspecialchars($error) . ' — ' . htmlspecialchars((string)$desc);
    exit;
}

if (!$expectedState || !$state || !hash_equals($expectedState, $state)) {
    http_response_code(400);
    echo 'State inválido ou ausente.';
    exit;
}
if (!$code) {
    http_response_code(400);
    echo 'Authorization code ausente.';
    exit;
}

// Troca code por tokens
$cid = $cfg['client_id'] ?? '';
$sec = $cfg['client_secret'] ?? '';
if (!$cid || !$sec) {
    http_response_code(500);
    echo 'client_id/client_secret ausentes na configuração.';
    exit;
}

$url = 'https://api.bling.com.br/Api/v3/oauth/token';
$post = http_build_query([
    'grant_type' => 'authorization_code',
    'code' => $code,
]);
$basic = base64_encode($cid . ':' . $sec);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $post,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json',
        'Authorization: Basic ' . $basic,
    ],
    CURLOPT_TIMEOUT => 25,
]);
$resp = curl_exec($ch);
$err  = curl_error($ch);
$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($err || $http >= 400) {
    http_response_code(500);
    echo 'Falha ao obter tokens: ' . htmlspecialchars($err ?: $resp);
    exit;
}

$data = json_decode($resp, true);
if (!is_array($data) || empty($data['access_token']) || empty($data['expires_in'])) {
    http_response_code(500);
    echo 'Resposta inesperada do token endpoint: ' . htmlspecialchars($resp);
    exit;
}

// Persiste tokens
$store = new TokenStore($cfg['storage_dir']);
$store->saveTokens(
    $data['access_token'],
    (int)$data['expires_in'],
    $data['refresh_token'] ?? null,
    $data['scope'] ?? null,
    $data['token_type'] ?? 'Bearer'
);

// Feedback simples ao usuário
?><!doctype html>
<html lang="pt-br">
<head>
<meta charset="utf-8">
<title>OAuth — OK</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,'Helvetica Neue',Arial,sans-serif;margin:0;padding:2rem;background:#f7f7f7;color:#222}
.container{max-width:760px;margin:auto;background:#fff;padding:2rem;border-radius:12px;box-shadow:0 2px 10px rgba(0,0,0,.06)}
h1{margin:0 0 1rem}
code{background:#f0f0f0;padding:.2rem .4rem;border-radius:6px}
a.button{display:inline-block;margin-top:1rem;padding:.6rem 1rem;border-radius:8px;background:#bc0000;color:#fff;text-decoration:none}
</style>
</head>
<body>
<div class="container">
  <h1>Autorização concluída ✅</h1>
  <p><a class="button" href="../index.php">Ir para status</a></p>
</div>
</body>
</html>
