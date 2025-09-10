<?php
declare(strict_types=1);
session_start();

$cfg = require __DIR__ . '/../../bling/config.php';

$clientId = $cfg['client_id'] ?? null;
$redirectUri = $cfg['redirect_uri'] ?? null;
if (!$clientId || !$redirectUri) {
    http_response_code(500);
    echo 'Configuração incompleta: defina client_id e redirect_uri em bling/config.php';
    exit;
}


$state = bin2hex(random_bytes(16));
$_SESSION['bling_oauth_state'] = $state;


$authUrl = 'https://www.bling.com.br/Api/v3/oauth/authorize?' . http_build_query([
    'response_type' => 'code',
    'client_id' => $clientId,
    'state' => $state,
]);

header('Location: ' . $authUrl);
exit;
