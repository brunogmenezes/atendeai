<?php
/**
 * EfiPixClient.php
 * Cliente nativo (PHP cURL + mTLS) para a API Pix v2 da Efí Bank (antiga Gerencianet).
 * Suporta Homologação e Produção sem dependências externas do Composer.
 */

class EfiPixClient
{
    private string $clientId;
    private string $clientSecret;
    private string $certificadoPath;
    private string $certificadoSenha;
    private string $chavePix;
    private string $ambiente;
    private string $baseUrl;
    private ?string $accessToken = null;
    private int $tokenExpiresAt = 0;

    public function __construct(array $config)
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('A extensão PHP cURL não está habilitada neste servidor.');
        }

        $this->ambiente         = strtolower(trim($config['ambiente'] ?? 'homologacao'));
        $this->clientId         = trim($config['client_id'] ?? '');
        $this->clientSecret     = trim($config['client_secret'] ?? '');
        $this->certificadoPath  = trim($config['certificado'] ?? '');
        $this->certificadoSenha = (string)($config['certificado_senha'] ?? '');
        $this->chavePix         = trim($config['chave_pix'] ?? '');

        $this->baseUrl = ($this->ambiente === 'producao')
            ? 'https://pix.api.efipay.com.br'
            : 'https://pix-h.api.efipay.com.br';
    }

    /**
     * Valida se todas as configurações obrigatórias para chamar a Efí existem.
     */
    public function validarConfiguracao(): void
    {
        if ($this->clientId === '' || $this->clientSecret === '') {
            throw new RuntimeException('Credenciais Efí (Client ID / Client Secret) não configuradas em config_efi.php.');
        }

        $resolvedCert = $this->resolverCaminhoCertificado();
        if ($resolvedCert === null) {
            throw new RuntimeException(
                'Certificado mTLS da Efí não encontrado em: ' . $this->certificadoPath .
                '. Baixe o certificado no painel da Efí (API > Meus Certificados) e salve na pasta certs/.'
            );
        }
        $this->certificadoPath = $resolvedCert;

        if ($this->chavePix === '') {
            throw new RuntimeException(
                'Chave Pix da Efí não configurada. Defina EFI_CHAVE_PIX no arquivo config_efi.php com uma chave Pix cadastrada na sua conta Efí.'
            );
        }
    }

    /**
     * Resolve o caminho do certificado tentando também a extensão alternativa (.pem <-> .p12).
     */
    public function resolverCaminhoCertificado(): ?string
    {
        if ($this->certificadoPath !== '' && file_exists($this->certificadoPath) && is_readable($this->certificadoPath)) {
            return $this->certificadoPath;
        }

        if ($this->certificadoPath !== '') {
            $ext = strtolower(pathinfo($this->certificadoPath, PATHINFO_EXTENSION));
            $base = substr($this->certificadoPath, 0, -strlen($ext));
            $altExt = ($ext === 'pem') ? 'p12' : (($ext === 'p12') ? 'pem' : '');
            if ($altExt !== '') {
                $altPath = $base . $altExt;
                if (file_exists($altPath) && is_readable($altPath)) {
                    return $altPath;
                }
            }
        }

        return null;
    }

    /**
     * Obtém (ou reutiliza) o Bearer access_token via OAuth2 mTLS da Efí.
     */
    public function autenticar(): string
    {
        if ($this->accessToken !== null && time() < ($this->tokenExpiresAt - 30)) {
            return $this->accessToken;
        }

        $resolvedCert = $this->resolverCaminhoCertificado();
        if ($resolvedCert === null) {
            throw new RuntimeException('Certificado mTLS da Efí não encontrado em: ' . $this->certificadoPath);
        }
        $this->certificadoPath = $resolvedCert;

        $authBasic = base64_encode($this->clientId . ':' . $this->clientSecret);
        $response = $this->request(
            'POST',
            '/oauth/token',
            ['grant_type' => 'client_credentials'],
            [
                'Authorization: Basic ' . $authBasic,
                'Content-Type: application/json',
            ]
        );

        if (empty($response['data']['access_token'])) {
            $msg = $this->extrairMensagemErro($response['data'], $response['http_code']);
            throw new RuntimeException('Falha na autenticação OAuth2 com a Efí Bank: ' . $msg);
        }

        $this->accessToken    = $response['data']['access_token'];
        $expiresIn            = (int)($response['data']['expires_in'] ?? 3600);
        $this->tokenExpiresAt = time() + $expiresIn;

        return $this->accessToken;
    }

    /**
     * Cria uma cobrança Pix imediata (POST /v2/cob) e busca a imagem do QR Code (GET /v2/loc/{id}/qrcode).
     */
    public function criarCobrancaPix(float $valor, string $descricao, int $expiracaoSegundos = 3600, ?array $devedor = null): array
    {
        $this->validarConfiguracao();
        $token = $this->autenticar();

        $valorFormatado = number_format($valor, 2, '.', '');
        $payload = [
            'calendario' => [
                'expiracao' => max(300, $expiracaoSegundos),
            ],
            'valor' => [
                'original' => $valorFormatado,
            ],
            'chave' => $this->chavePix,
            'solicitacaoPagador' => mb_substr(trim($descricao), 0, 140),
        ];

        // Inclui devedor apenas se CPF (11 dígitos) ou CNPJ (14 dígitos) for válido
        if (!empty($devedor) && !empty($devedor['nome'])) {
            $doc = preg_replace('/\D/', '', (string)($devedor['documento'] ?? ''));
            $nome = mb_substr(trim((string)$devedor['nome']), 0, 200);
            if (strlen($doc) === 11 && !preg_match('/^(\d)\1{10}$/', $doc)) {
                $payload['devedor'] = ['cpf' => $doc, 'nome' => $nome];
            } elseif (strlen($doc) === 14 && !preg_match('/^(\d)\1{13}$/', $doc)) {
                $payload['devedor'] = ['cnpj' => $doc, 'nome' => $nome];
            }
        }

        $cobResp = $this->request(
            'POST',
            '/v2/cob',
            $payload,
            [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ]
        );

        if ($cobResp['http_code'] < 200 || $cobResp['http_code'] >= 300 || empty($cobResp['data']['txid'])) {
            $msg = $this->extrairMensagemErro($cobResp['data'], $cobResp['http_code']);
            throw new RuntimeException('Erro ao criar cobrança Pix na Efí: ' . $msg);
        }

        $cobData = $cobResp['data'];
        $txid    = $cobData['txid'];
        $locId   = isset($cobData['loc']['id']) ? (string)$cobData['loc']['id'] : null;

        $pixCopiaCola     = $cobData['pixCopiaECola'] ?? '';
        $qrcodeBase64     = '';
        $linkVisualizacao = '';

        if ($locId !== null && $locId !== '') {
            $qrData           = $this->obterQrCode($locId);
            $pixCopiaCola     = $qrData['qrcode'] ?? $pixCopiaCola;
            $qrcodeBase64     = $qrData['imagemQrcode'] ?? '';
            $linkVisualizacao = $qrData['linkVisualizacao'] ?? '';
        }

        $criacaoStr = $cobData['calendario']['criacao'] ?? null;
        $expSec     = (int)($cobData['calendario']['expiracao'] ?? $expiracaoSegundos);
        $baseTs     = $criacaoStr ? strtotime($criacaoStr) : time();
        if ($baseTs === false) {
            $baseTs = time();
        }

        return [
            'txid'              => $txid,
            'loc_id'            => $locId,
            'status'            => $cobData['status'] ?? 'ATIVA',
            'pix_copia_cola'    => $pixCopiaCola,
            'qrcode_base64'     => $qrcodeBase64,
            'link_visualizacao' => $linkVisualizacao,
            'expira_em'         => date('Y-m-d H:i:s', $baseTs + $expSec),
            'raw'               => $cobData,
        ];
    }

    /**
     * Busca a imagem QR Code (base64) e código Pix Copia e Cola por Location ID.
     */
    public function obterQrCode(string $locId): array
    {
        $token = $this->autenticar();
        $resp = $this->request(
            'GET',
            '/v2/loc/' . rawurlencode($locId) . '/qrcode',
            null,
            [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ]
        );

        if ($resp['http_code'] < 200 || $resp['http_code'] >= 300) {
            $msg = $this->extrairMensagemErro($resp['data'], $resp['http_code']);
            throw new RuntimeException('Erro ao gerar QR Code Pix na Efí: ' . $msg);
        }

        return is_array($resp['data']) ? $resp['data'] : [];
    }

    /**
     * Consulta o status atualizado de uma cobrança Pix pelo txid (GET /v2/cob/{txid}).
     */
    public function consultarCobranca(string $txid): array
    {
        $token = $this->autenticar();
        $resp = $this->request(
            'GET',
            '/v2/cob/' . rawurlencode($txid),
            null,
            [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ]
        );

        if ($resp['http_code'] < 200 || $resp['http_code'] >= 300) {
            $msg = $this->extrairMensagemErro($resp['data'], $resp['http_code']);
            throw new RuntimeException('Erro ao consultar cobrança Pix na Efí: ' . $msg);
        }

        $data     = is_array($resp['data']) ? $resp['data'] : [];
        $status   = strtoupper((string)($data['status'] ?? ''));
        $pixLista = isset($data['pix']) && is_array($data['pix']) ? $data['pix'] : [];
        $primeiroPix = $pixLista[0] ?? null;

        $pago = ($status === 'CONCLUIDA') && !empty($primeiroPix);

        $pagoEm = null;
        if (!empty($primeiroPix['horario'])) {
            $ts = strtotime($primeiroPix['horario']);
            if ($ts !== false) {
                $pagoEm = date('Y-m-d H:i:s', $ts);
            }
        }

        return [
            'txid'       => $data['txid'] ?? $txid,
            'status_efi' => $status,
            'pago'       => $pago,
            'e2eid'      => $primeiroPix['endToEndId'] ?? null,
            'valor_pago' => isset($primeiroPix['valor']) ? (float)$primeiroPix['valor'] : null,
            'pago_em'    => $pagoEm ?? ($pago ? date('Y-m-d H:i:s') : null),
            'raw'        => $data,
        ];
    }

    /**
     * Registra/atualiza a URL do Webhook na Efí para a chave Pix configurada (PUT /v2/webhook/{chave}).
     */
    public function configurarWebhook(string $webhookUrl, bool $ignorarMtls = true): array
    {
        $this->validarConfiguracao();
        $token = $this->autenticar();

        $headers = [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ];
        if ($ignorarMtls) {
            $headers[] = 'x-skip-mtls-checking: true';
        }

        $resp = $this->request(
            'PUT',
            '/v2/webhook/' . rawurlencode($this->chavePix),
            ['webhookUrl' => $webhookUrl],
            $headers
        );

        if ($resp['http_code'] < 200 || $resp['http_code'] >= 300) {
            $msg = $this->extrairMensagemErro($resp['data'], $resp['http_code']);
            throw new RuntimeException('Erro ao configurar webhook na Efí: ' . $msg);
        }

        return is_array($resp['data']) ? $resp['data'] : ['ok' => true];
    }

    /**
     * Executa chamada HTTP via cURL com autenticação mTLS.
     */
    private function request(string $method, string $path, ?array $body, array $headers): array
    {
        $url = $this->baseUrl . $path;
        $ch  = curl_init($url);

        $ext      = strtolower(pathinfo($this->certificadoPath, PATHINFO_EXTENSION));
        $certType = ($ext === 'p12' || $ext === 'pfx') ? 'P12' : 'PEM';

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSLCERT        => $this->certificadoPath,
            CURLOPT_SSLCERTTYPE    => $certType,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => 30,
        ];

        if ($this->certificadoSenha !== '') {
            $options[CURLOPT_SSLCERTPASSWD] = $this->certificadoSenha;
        }

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        curl_setopt_array($ch, $options);

        $rawResponse = curl_exec($ch);
        $curlErrNo   = curl_errno($ch);
        $curlError   = curl_error($ch);
        $httpCode    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlErrNo !== 0) {
            $dica = '';
            if ($certType === 'P12' && (stripos($curlError, 'pkcs12') !== false || stripos($curlError, 'cert') !== false || stripos($curlError, 'ssl') !== false)) {
                $dica = ' Dica: servidores Linux com OpenSSL 3 exigem converter o .p12 para .pem usando: openssl pkcs12 -in seu_cert.p12 -out certs/efi_homologacao.pem -nodes -legacy';
            }
            throw new RuntimeException('Erro de conexão cURL/mTLS com a Efí Bank: ' . $curlError . $dica);
        }

        $decoded = json_decode((string)$rawResponse, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $decoded = ['raw' => $rawResponse];
        }

        return [
            'http_code' => $httpCode,
            'data'      => $decoded,
        ];
    }

    private function extrairMensagemErro($data, int $httpCode): string
    {
        if (is_array($data)) {
            $partes = [];
            if (!empty($data['mensagem'])) {
                $partes[] = $data['mensagem'];
            }
            if (!empty($data['title'])) {
                $partes[] = $data['title'];
            }
            if (!empty($data['detail'])) {
                $partes[] = $data['detail'];
            }
            if (!empty($data['error_description'])) {
                $partes[] = $data['error_description'];
            }
            if (!empty($data['violacoes']) && is_array($data['violacoes'])) {
                foreach ($data['violacoes'] as $v) {
                    if (!empty($v['razao'])) {
                        $campo = !empty($v['propriedade']) ? $v['propriedade'] . ': ' : '';
                        $partes[] = $campo . $v['razao'];
                    }
                }
            }
            if (!empty($partes)) {
                return implode(' | ', array_unique($partes)) . " (HTTP {$httpCode})";
            }
        }
        return "Erro inesperado na API Efí (HTTP {$httpCode}).";
    }
}
