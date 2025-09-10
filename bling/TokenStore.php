<?php
declare(strict_types=1);

final class TokenStore {
    private string $file;

    public function __construct(string $storageDir) {
        $this->file = rtrim($storageDir, '/\\') . '/bling_oauth_tokens.json';
        if (!is_dir(dirname($this->file))) {
            @mkdir(dirname($this->file), 0775, true);
        }
        if (!file_exists($this->file)) {
            file_put_contents($this->file, json_encode([
                'access_token'  => null,
                'expires_at'    => 0,
                'refresh_token' => null,
                'scope'         => null,
                'token_type'    => 'Bearer',
            ], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
        }
    }

    public function getAccessToken(): ?string {
        $data = json_decode((string)@file_get_contents($this->file), true) ?: [];
        return $data['access_token'] ?? null;
    }

    public function getRefreshToken(): ?string {
        $data = json_decode((string)@file_get_contents($this->file), true) ?: [];
        return $data['refresh_token'] ?? null;
    }

    public function isExpired(): bool {
        $data = json_decode((string)@file_get_contents($this->file), true) ?: [];
        $exp = (int)($data['expires_at'] ?? 0);
        return time() >= $exp - 30; // margem de 30s
    }

    public function saveTokens(string $accessToken, int $expiresIn, ?string $refreshToken = null, ?string $scope = null, ?string $tokenType = 'Bearer'): void {
        $data = json_decode((string)@file_get_contents($this->file), true) ?: [];
        $data['access_token'] = $accessToken;
        $data['expires_at'] = time() + $expiresIn;
        if (!empty($refreshToken)) {
            $data['refresh_token'] = $refreshToken;
        }
        if ($scope !== null) $data['scope'] = $scope;
        if ($tokenType !== null) $data['token_type'] = $tokenType;
        file_put_contents($this->file, json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
    }
}
