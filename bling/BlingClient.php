<?php
declare(strict_types=1);

require_once __DIR__ . '/TokenStore.php';

final class BlingClient {
    private array $cfg;
    private TokenStore $tokenStore;

    public function __construct(array $config) {
        $this->cfg = $config;
        if (($this->cfg['auth_mode'] ?? 'OAUTH2') !== 'OAUTH2') {
            throw new RuntimeException('Este cliente está configurado apenas para OAUTH2.');
        }
        $this->tokenStore = new TokenStore($this->cfg['storage_dir']);
    }

    private function getAuthHeader(): string {
        $accessToken = $this->tokenStore->getAccessToken();
        if (!$accessToken || $this->tokenStore->isExpired()) {
            $this->refreshToken();
            $accessToken = $this->tokenStore->getAccessToken();
        }
        if (!$accessToken) {
            throw new RuntimeException('Sem access_token. Abra /public/oauth/start.php para autorizar o app.');
        }
        return 'Authorization: Bearer ' . $accessToken;
    }

    private function basicAuthHeader(): string {
        $cid = $this->cfg['client_id'];
        $sec = $this->cfg['client_secret'];
        if (!$cid || !$sec) {
            throw new RuntimeException('client_id/client_secret ausentes em bling/config.php');
        }
        $b64 = base64_encode($cid . ':' . $sec);
        return 'Authorization: Basic ' . $b64;
    }

    public function refreshToken(): void {
        $rt = $this->tokenStore->getRefreshToken();
        if (!$rt) {
            throw new RuntimeException('refresh_token ausente. Acesse /public/oauth/start.php e autorize novamente.');
        }

        $url = 'https://api.bling.com.br/Api/v3/oauth/token';
        $post = http_build_query([
            'grant_type' => 'refresh_token',
            'refresh_token' => $rt,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $post,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: application/json',
                $this->basicAuthHeader(),
            ],
            CURLOPT_TIMEOUT => 25,
        ]);
        $resp = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err || $code >= 400) {
            throw new RuntimeException('Erro ao atualizar token: ' . ($err ?: $resp));
        }

        $data = json_decode($resp, true);
        if (!is_array($data) || !isset($data['access_token'], $data['expires_in'])) {
            throw new RuntimeException('Resposta inválida no refresh token: ' . $resp);
        }
        $this->tokenStore->saveTokens(
            $data['access_token'],
            (int)$data['expires_in'],
            $data['refresh_token'] ?? null,
            $data['scope'] ?? null,
            $data['token_type'] ?? 'Bearer'
        );
    }

    
    public function getOrders(array $params): array {
        $page = (int)($params['page'] ?? 1);
        $size = (int)($params['size'] ?? 50);
        $orderBy = $this->cfg['order_by'] ?? 'updatedAt';
        $orderDir = strtoupper((string)($this->cfg['order_dir'] ?? 'DESC'));

        // Envia sinônimos para maior compatibilidade com a API
        $baseQuery = [
            'page' => $page,
            'pagina' => $page,
            'size' => $size,
            'limit' => $size,
            'orderBy' => $orderBy,
            'orderDirection' => $orderDir,
            'sort' => $orderBy . ':' . $orderDir,
        ];
        if (!empty($params['updatedAfter'])) {
            $baseQuery['updatedAfter'] = $params['updatedAfter'];
        }

        $queryString = http_build_query($baseQuery);
        $situacaoIds = $params['situacaoIds'] ?? null;
        if (is_array($situacaoIds) && count($situacaoIds) > 0) {
            $pieces = [];
            foreach ($situacaoIds as $sid) {
                $sid = (int)$sid;
                if ($sid > 0) { $pieces[] = 'situacaoId=' . $sid; }
            }
            if (count($pieces) > 0) {
                $queryString .= '&' . implode('&', $pieces);
            }
        }

    
        $codes = $params['productCodes'] ?? [];
        if (is_array($codes) && count($codes) > 0) {
            foreach ($codes as $code) {
                $code = trim((string)$code);
                if ($code !== '') {
                    $queryString .= '&produtoCodigo=' . rawurlencode($code);
                }
            }
        }

        $url = rtrim($this->cfg['base_url'], '/') . '/pedidos/vendas?' . $queryString;
        return $this->requestJson('GET', $url);
    }

    
    public function getOrderById(int $orderId): array {
        if ($orderId <= 0) {
            throw new InvalidArgumentException('orderId inválido');
        }
        $url = rtrim($this->cfg['base_url'], '/') . '/pedidos/vendas/' . $orderId;
        return $this->requestJson('GET', $url);
    }

    
    public function getProductByCode(string $code): array {
        $code = trim($code);
        if ($code === '') {
            throw new InvalidArgumentException('code vazio');
        }
        // v3: produtos por código
        $url = rtrim($this->cfg['base_url'], '/') . '/produtos?codigo=' . rawurlencode($code);
        $resp = $this->requestJson('GET', $url);
        if (!is_array($resp)) return [];
        return $resp;
    }

   
    public function findProductByCode(string $code): ?array {
        $code = trim($code);
        if ($code === '') { return null; }

     
        $res = $this->getProductByCode($code);
        $row = null;
        if (isset($res['data'][0]) && is_array($res['data'][0])) {
            $row = $res['data'][0];
        } elseif (isset($res['data']) && is_array($res['data'])) {
            $row = $res['data'];
        }
        if (is_array($row) && !empty($row)) {
            return $row;
        }

        
        $url2 = rtrim($this->cfg['base_url'], '/') . '/produtos?codigoProduto=' . rawurlencode($code);
        $res2 = $this->requestJson('GET', $url2);
        if (isset($res2['data'][0]) && is_array($res2['data'][0])) {
            return $res2['data'][0];
        } elseif (isset($res2['data']) && is_array($res2['data'])) {
            return $res2['data'];
        }

        
        if (ctype_digit($code)) {
            $url3 = rtrim($this->cfg['base_url'], '/') . '/produtos/' . $code;
            $res3 = $this->requestJson('GET', $url3);
            if (isset($res3['data']) && is_array($res3['data'])) {
                return $res3['data'];
            }
        }

        return null;
    }

    
    public function getProductById(int $productId): ?array {
        if ($productId <= 0) { return null; }
        $url = rtrim($this->cfg['base_url'], '/') . '/produtos/' . $productId;
        $res = $this->requestJson('GET', $url);
        if (isset($res['data']) && is_array($res['data'])) {
            return $res['data'];
        }
        return null;
    }

   
    public function getProductIdByCode(string $code): ?int {
        $res = $this->getProductByCode($code);
        if (!isset($res['data'][0]['id'])) {
            return null;
        }
        return (int)$res['data'][0]['id'];
    }

    
    public function getProductSaldosByProductId(int $productId, ?int $depositoId = null): array {
        if ($productId <= 0) {
            throw new InvalidArgumentException('productId inválido');
        }
        $query = ['produtoId' => $productId];
        if ($depositoId && $depositoId > 0) {
            $query['depositoId'] = $depositoId;
        }
        $url = rtrim($this->cfg['base_url'], '/') . '/produtos/saldos?' . http_build_query($query);
        $resp = $this->requestJson('GET', $url);
        if (!is_array($resp)) return [];
        return $resp;
    }

    private function requestJson(string $method, string $url, ?array $payload = null): array {
        $attempt = 0;
        $maxAttempts = 2;

        while (true) {
            $attempt++;
            $headers = [
                'Accept: application/json',
                $this->getAuthHeader(),
            ];
            if ($payload !== null) {
                $headers[] = 'Content-Type: application/json';
            }

            $ch = curl_init($url);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_CUSTOMREQUEST => $method,
            ];
            if ($payload !== null) {
                $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE);
            }
            curl_setopt_array($ch, $opts);
            $resp = curl_exec($ch);
            $err = curl_error($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($err) {
                if ($attempt >= $maxAttempts) {
                    throw new RuntimeException("Erro cURL: {$err}");
                }
            } else if ($code === 401 && $attempt === 1) {
               
                $this->refreshToken();
                continue;
            } else if ($code >= 200 && $code < 300 && $resp) {
                $data = json_decode($resp, true);
                if (!is_array($data)) {
                    throw new RuntimeException('JSON inválido na resposta');
                }
                return $data;
            } else {
                throw new RuntimeException("HTTP {$code} — {$resp}");
            }
        }
    }
}
