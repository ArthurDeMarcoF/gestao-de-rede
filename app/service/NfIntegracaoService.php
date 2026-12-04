<?php

/**
 * Consumo da API de notas fiscais do Portal, iniciado pelo Gestão de Rede.
 * Configuração por ambiente: NF_PORTAL_BASE_URL, NF_PORTAL_TOKEN,
 * NF_PORTAL_CONNECT_TIMEOUT, NF_PORTAL_TRANSFER_TIMEOUT, NF_PORTAL_MAX_BYTES
 * e NF_NOTAS_STORAGE_DIR. Execute com uma sessão autorizada a receber notas.
 * Defaults: 10 segundos para conexão, 120 para a requisição e 12 MiB por PDF.
 */
final class NfIntegracaoService
{
    private const ENDPOINT = '/api/v1/notas-fiscais';
    private const RESERVA_SEGUNDOS = 600;
    private const LIMITE_JSON = 1048576;
    private const UUID = '/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/';
    private const FALHAS_PORTAL = [
        'TRANSFERENCIA' => 'TRANSFERENCIA',
        'TAMANHO_DIVERGENTE' => 'TRANSFERENCIA',
        'HASH_DIVERGENTE' => 'HASH_DIVERGENTE',
        'ARMAZENAMENTO' => 'ARMAZENAMENTO',
        'PDF_INVALIDO' => 'OUTRO',
        'COMPETENCIA_ENCERRADA' => 'OUTRO',
        'OBRIGACAO_DISPENSADA' => 'OUTRO',
        'OBRIGACAO_DIVERGENTE' => 'OUTRO',
    ];

    private $url;
    private $token;
    private $timeoutConexao;
    private $timeoutTransferencia;
    private $limiteBytes;
    private $diretorio;
    private $processados = [];
    private $locais = [];
    private $resumo = [
        'paginas' => 0, 'recebidas' => 0, 'confirmadas' => 0, 'falhas' => 0,
        'interrupcao' => null, 'retentar_apos_segundos' => null,
    ];

    private function __construct()
    {
        $url = rtrim((string) getenv('NF_PORTAL_BASE_URL'), '/');
        $partes = parse_url($url);
        if (!$partes || strtolower($partes['scheme'] ?? '') !== 'https' || empty($partes['host'])
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url)
            || array_intersect_key($partes, array_flip(['user', 'pass', 'query', 'fragment'])))
        {
            throw new InvalidArgumentException('Configure NF_PORTAL_BASE_URL com a URL HTTPS do Portal.');
        }
        $token = (string) getenv('NF_PORTAL_TOKEN');
        if (strlen($token) < 32 || !preg_match('#\A[A-Za-z0-9._~+/-]+=*\z#', $token))
        {
            throw new InvalidArgumentException('Configure NF_PORTAL_TOKEN com a credencial dedicada de notas fiscais.');
        }
        $this->url = $url;
        $this->token = $token;
        $this->timeoutConexao = self::inteiroAmbiente('NF_PORTAL_CONNECT_TIMEOUT', 10);
        $this->timeoutTransferencia = self::inteiroAmbiente('NF_PORTAL_TRANSFER_TIMEOUT', 120);
        $this->limiteBytes = self::inteiroAmbiente('NF_PORTAL_MAX_BYTES', 12 * 1024 * 1024);
        $this->diretorio = NfNotasService::diretorioIntegracaoPortal();
    }

    public static function sincronizar(int $limite = 25): array
    {
        if (!NfNotasService::usuarioAutorizado(NfNotasService::PERMISSAO_RECEBER))
        {
            throw new DomainException('Usuário sem autorização para integrar notas fiscais.');
        }
        if (TTransaction::getDatabase() === 'databaserede')
        {
            throw new LogicException('Execute a integração fora de uma transação de databaserede.');
        }
        if ($limite < 1 || $limite > 100)
        {
            throw new InvalidArgumentException('O limite da página deve estar entre 1 e 100.');
        }
        $integracao = new self;
        return $integracao->executar($limite);
    }

    private function executar(int $limite): array
    {
        $caminho = $this->diretorio . DIRECTORY_SEPARATOR . 'sincronizacao.lock';
        $bloqueio = is_link($caminho) ? false : @fopen($caminho, 'c+b');
        if ($bloqueio === false)
        {
            throw new RuntimeException('Não foi possível abrir o controle privado da integração.');
        }
        try
        {
            if (!flock($bloqueio, LOCK_EX | LOCK_NB))
            {
                $this->resumo['interrupcao'] = 'EXECUCAO_CONCORRENTE';
                return $this->resumo;
            }
            try
            {
                $this->recuperarConfirmacoes($limite);
            }
            catch (Throwable $erro)
            {
                $this->registrarErro(null, $erro, 'BANCO_LOCAL');
                $this->resumo['interrupcao'] = 'BANCO_LOCAL';
            }
            if (!$this->resumo['interrupcao'])
            {
                $this->recuperarReservas();
            }
            if (!$this->resumo['interrupcao'])
            {
                $this->listarEProcessar($limite);
            }
            return $this->resumo;
        }
        finally
        {
            fclose($bloqueio);
        }
    }

    private function recuperarConfirmacoes(int $limite): void
    {
        $depoisDe = 0;
        do
        {
            $linhas = NfNotasService::listarConfirmacoesPortalPendentes($depoisDe, $limite);
            foreach ($linhas as $linha)
            {
                $depoisDe = (int) $linha['id'];
                $uuid = strtolower($linha['uuid_portal']);
                if (!preg_match(self::UUID, $uuid))
                {
                    $this->registrar(null, 'UUID_LOCAL_INVALIDO');
                    continue;
                }
                try
                {
                    $nota = NfNotasService::consultarRecebimentoPortal($uuid);
                    if ($nota && $nota['data_confirmacao_portal'] === null)
                    {
                        $contexto = $this->lerContexto($uuid) ?? $this->novaReserva();
                        if (isset($contexto['item']))
                        {
                            $this->conferirMetadados($nota, $this->validarItem($contexto['item']));
                        }
                        $this->confirmar($nota, $contexto['reserva']);
                    }
                    $this->processados[$uuid] = true;
                }
                catch (Throwable $erro)
                {
                    // Um 409 precisa da listagem como evidência de que a nota voltou a ficar disponível.
                    if ($erro->getCode() !== 409)
                    {
                        $this->processados[$uuid] = true;
                    }
                    $this->registrarErro($uuid, $erro, 'CONFIRMACAO_LOCAL');
                }
                $this->locais[$uuid] = true;
                if ($this->resumo['interrupcao'])
                {
                    return;
                }
            }
        }
        while (count($linhas) === $limite);
    }

    private function recuperarReservas(): void
    {
        foreach (new DirectoryIterator($this->diretorio) as $entrada)
        {
            $nome = $entrada->getFilename();
            if (preg_match(self::UUID, substr($nome, 0, 36)) && preg_match('/\A-[0-9a-f]{16}\.part\z/', substr($nome, 36))
                && !$entrada->isLink() && $entrada->isFile()
                && $entrada->getMTime() < time() - self::RESERVA_SEGUNDOS)
            {
                @unlink($entrada->getPathname());
                continue;
            }
            $uuid = substr($nome, 0, -5);
            if (substr($nome, -5) !== '.json' || !preg_match(self::UUID, $uuid)
                || isset($this->locais[$uuid]) || isset($this->processados[$uuid]))
            {
                continue;
            }
            try
            {
                $nota = NfNotasService::consultarRecebimentoPortal($uuid);
                if ($nota && $nota['data_confirmacao_portal'] !== null)
                {
                    $this->removerContexto($uuid);
                    continue;
                }
                $contexto = $this->lerContexto($uuid);
                if (!$contexto || !isset($contexto['item']) || !empty($contexto['falha'])
                    || time() >= $contexto['inicio'] + self::RESERVA_SEGUNDOS)
                {
                    continue;
                }
                $item = $this->validarItem($contexto['item']);
                if ($uuid !== $item['uuid'])
                {
                    throw new UnexpectedValueException('RESERVA_LOCAL_INVALIDA');
                }
                $this->processar($item, $contexto);
            }
            catch (Throwable $erro)
            {
                $this->registrarErro($uuid, $erro, 'RECUPERACAO_RESERVA');
            }
            if ($this->resumo['interrupcao'])
            {
                return;
            }
        }
    }

    private function listarEProcessar(int $limite): void
    {
        $cursor = null;
        do
        {
            try
            {
                $consulta = ['limite' => $limite];
                if ($cursor !== null)
                {
                    $consulta['cursor'] = $cursor;
                }
                $pagina = $this->json($this->requisitar('pendentes?' . http_build_query($consulta)), 'LISTAGEM');
                $proximo = $pagina['proximo_cursor'] ?? null;
                if (!isset($pagina['data']) || !is_array($pagina['data']) || count($pagina['data']) > $limite
                    || !array_key_exists('proximo_cursor', $pagina)
                    || ($proximo !== null && (!is_string($proximo) || !preg_match(self::UUID, $proximo)
                        || !$pagina['data'] || ($cursor !== null && strcmp($proximo, $cursor) <= 0))))
                {
                    throw new UnexpectedValueException('PAGINACAO_INVALIDA');
                }
                $this->resumo['paginas']++;
            }
            catch (Throwable $erro)
            {
                $this->registrarErro(null, $erro, 'LISTAGEM');
                $this->resumo['interrupcao'] = $this->resumo['interrupcao'] ?: 'LISTAGEM';
                return;
            }

            foreach ($pagina['data'] as $dados)
            {
                try
                {
                    $item = $this->validarItem($dados);
                    if (!isset($this->processados[$item['uuid']]))
                    {
                        // A listagem exclui reservas ativas. Uma nota que reaparece permite nova chave.
                        $this->processar($item);
                    }
                }
                catch (Throwable $erro)
                {
                    $uuid = is_array($dados) && is_string($dados['uuid'] ?? null) ? strtolower($dados['uuid']) : null;
                    $this->registrarErro($uuid, $erro, 'ITEM_INVALIDO');
                }
                if ($this->resumo['interrupcao'])
                {
                    return;
                }
            }
            $cursor = $proximo;
        }
        while ($cursor !== null);
    }

    private function processar(array $item, ?array $contexto = null): void
    {
        $uuid = $item['uuid'];
        $this->processados[$uuid] = true;
        $arquivo = null;
        $ativa = false;
        $persistida = false;
        $reutilizando = $contexto !== null;
        $etapa = 'CONSULTA_LOCAL';
        try
        {
            $nota = NfNotasService::consultarRecebimentoPortal($uuid);
            $persistida = $nota !== null;
            if ($persistida)
            {
                $this->conferirMetadados($nota, $item);
                if ($nota['data_confirmacao_portal'] !== null)
                {
                    $this->removerContexto($uuid);
                    return;
                }
            }
            else
            {
                $destino = NfNotasService::localizarObrigacaoPortal($item['crm'], $item['competencia']);
            }
            if ($item['tamanho_bytes'] > $this->limiteBytes)
            {
                throw new UnexpectedValueException('LIMITE_ARQUIVO');
            }

            $etapa = 'ARMAZENAMENTO';
            $contexto = $contexto ?? $this->novaReserva();
            $contexto['item'] = $item;
            $contexto['inicio'] = time();
            $this->gravarContexto($uuid, $contexto);
            $arquivo = $this->temporarioPrivado($uuid);
            $etapa = 'TRANSFERENCIA';
            $resposta = $this->requisitar($uuid . '/arquivo', $contexto['reserva'], null, $arquivo, $item['tamanho_bytes']);
            $ativa = $resposta['status'] === 200;
            $this->conferirTransferencia($resposta, $arquivo, $item);

            if (!$persistida)
            {
                $etapa = 'REGISTRO_LOCAL';
                $recebida = NfNotasService::registrarRecebimento($destino['obrigacao_id'], [
                    'uuid_portal' => $uuid,
                    'protocolo_portal' => $item['protocolo'],
                    'numero_nf' => $item['numero_nf'],
                    'data_envio' => self::dataPortal($item['data_envio'])->format('Y-m-d H:i:s'),
                    'hash_sha256' => $item['hash_sha256'],
                    'tamanho_bytes' => $item['tamanho_bytes'],
                ], $arquivo, null, $destino);
                $persistida = true;
                $this->resumo['recebidas'] += (int) !$recebida['ja_recebida'];
            }

            // Reconfere o PDF definitivo imediatamente antes do ACK, inclusive em reenvios.
            $etapa = 'CONFIRMACAO_LOCAL';
            $nota = NfNotasService::consultarRecebimentoPortal($uuid);
            if (!$nota)
            {
                throw new UnexpectedValueException('REGISTRO_LOCAL_AUSENTE');
            }
            if ($nota['data_confirmacao_portal'] !== null)
            {
                $this->removerContexto($uuid);
                return;
            }
            $this->confirmar($nota, $contexto['reserva']);
        }
        catch (Throwable $erro)
        {
            $codigo = $this->registrarErro($uuid, $erro, $etapa);
            if ($reutilizando && $codigo === 'RESERVA_409')
            {
                unset($this->processados[$uuid]);
            }
            // Quando o resultado do commit é incerto, a próxima execução consulta o UUID antes de agir.
            if (!$persistida && $ativa && time() < $contexto['inicio'] + self::RESERVA_SEGUNDOS
                && isset(self::FALHAS_PORTAL[$codigo]) && !$this->resumo['interrupcao'])
            {
                $this->notificarFalha($uuid, $contexto, self::FALHAS_PORTAL[$codigo]);
            }
        }
        finally
        {
            if (is_resource($arquivo))
            {
                $meta = stream_get_meta_data($arquivo);
                fclose($arquivo);
                @unlink($meta['uri']);
            }
        }
    }

    private function confirmar(array $nota, string $reserva): void
    {
        $uuid = $nota['uuid_portal'];
        $json = $this->json($this->requisitar($uuid . '/confirmar', $reserva, [
            'protocolo_interno' => 'GR-NF-' . $uuid,
            'hash_sha256' => $nota['hash_sha256'],
        ]), 'CONFIRMACAO');
        if (($json['uuid'] ?? null) !== $uuid || ($json['status'] ?? null) !== 'INTEGRADA'
            || !is_string($json['data_integracao'] ?? null))
        {
            throw new UnexpectedValueException('CONFIRMACAO_INVALIDA');
        }
        NfNotasService::registrarConfirmacaoPortal($nota['id'], $nota['hash_sha256'], self::dataPortal($json['data_integracao']));
        $this->resumo['confirmadas']++;
        $this->removerContexto($uuid);
    }

    private function notificarFalha(string $uuid, array $contexto, string $codigo): void
    {
        try
        {
            $contexto['falha'] = true;
            $this->gravarContexto($uuid, $contexto);
            $json = $this->json($this->requisitar($uuid . '/falha', $contexto['reserva'], ['codigo' => $codigo]), 'NOTIFICACAO');
            if (($json['uuid'] ?? null) !== $uuid || ($json['status'] ?? null) !== 'ERRO_INTEGRACAO')
            {
                throw new UnexpectedValueException('NOTIFICACAO_INVALIDA');
            }
            $this->removerContexto($uuid);
        }
        catch (Throwable $erro)
        {
            $this->registrarErro($uuid, $erro, 'NOTIFICACAO');
        }
    }

    private function conferirMetadados(array $nota, array $item): void
    {
        if ($nota['hash_sha256'] !== $item['hash_sha256'] || $nota['tamanho_bytes'] !== $item['tamanho_bytes']
            || $nota['protocolo_portal'] !== $item['protocolo'] || $nota['numero_nf'] !== $item['numero_nf']
            || $nota['competencia'] !== $item['competencia'] || trim((string) $nota['cooperado_crm']) !== $item['crm']
            || $nota['data_envio'] !== self::dataPortal($item['data_envio'])->format('Y-m-d H:i:s'))
        {
            throw new UnexpectedValueException('RECEBIMENTO_DIVERGENTE');
        }
    }

    private function conferirTransferencia(array $resposta, $arquivo, array $item): void
    {
        $this->exigirHttp200($resposta, 'RESERVA');
        $cabecalhos = $resposta['cabecalhos'];
        if (strtolower(trim(explode(';', $cabecalhos['content-type'] ?? '')[0])) !== 'application/pdf')
        {
            throw new UnexpectedValueException('PDF_INVALIDO');
        }
        if ($resposta['bytes'] !== $item['tamanho_bytes']
            || (isset($cabecalhos['content-length']) && $cabecalhos['content-length'] !== (string) $item['tamanho_bytes']))
        {
            throw new UnexpectedValueException('TAMANHO_DIVERGENTE');
        }
        if (!hash_equals('"' . $item['hash_sha256'] . '"', strtolower($cabecalhos['etag'] ?? ''))
            || !hash_equals($item['hash_sha256'], $resposta['hash']))
        {
            throw new UnexpectedValueException('HASH_DIVERGENTE');
        }
        if (!fflush($arquivo))
        {
            throw new UnexpectedValueException('ARMAZENAMENTO');
        }
        NfNotasService::validarPdfPortal($arquivo);
    }

    private function requisitar(string $recurso, ?string $reserva = null, ?array $payload = null, $arquivo = null, ?int $esperado = null): array
    {
        $http = curl_init($this->url . self::ENDPOINT . '/' . $recurso);
        $headers = ['Authorization: Bearer ' . $this->token, $arquivo ? 'Accept: application/pdf' : 'Accept: application/json'];
        if ($reserva !== null)
        {
            $headers[] = 'X-Reserva-Integracao: ' . $reserva;
        }
        if ($payload !== null)
        {
            $headers[] = 'Content-Type: application/json';
        }

        $status = $bytes = 0;
        $cabecalhos = [];
        $corpo = '';
        $falha = null;
        $hash = hash_init('sha256');
        $opcoes = [
            CURLOPT_CONNECTTIMEOUT => $this->timeoutConexao,
            CURLOPT_TIMEOUT => $this->timeoutTransferencia,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $linha) use (&$status, &$cabecalhos): int {
                if (preg_match('~^HTTP/\S+ ([0-9]{3})~', $linha, $partes))
                {
                    $status = (int) $partes[1];
                    $cabecalhos = [];
                }
                elseif (strpos($linha, ':') !== false)
                {
                    [$nome, $valor] = explode(':', $linha, 2);
                    $cabecalhos[strtolower(trim($nome))] = trim($valor);
                }
                return strlen($linha);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $bloco) use ($arquivo, $esperado, $hash, &$status, &$bytes, &$corpo, &$falha): int {
                $tamanho = strlen($bloco);
                if ($arquivo && $status === 200)
                {
                    $bytes += $tamanho;
                    if ($bytes > $esperado)
                    {
                        $falha = 'TAMANHO_DIVERGENTE';
                        return 0;
                    }
                    if (@fwrite($arquivo, $bloco) !== $tamanho)
                    {
                        $falha = 'ARMAZENAMENTO';
                        return 0;
                    }
                    hash_update($hash, $bloco);
                }
                elseif (!$arquivo && $status === 200)
                {
                    if (strlen($corpo) + $tamanho > self::LIMITE_JSON)
                    {
                        $falha = 'RESPOSTA_EXCESSIVA';
                        return 0;
                    }
                    $corpo .= $bloco;
                }
                return $tamanho;
            },
        ];
        if (defined('CURLOPT_PROTOCOLS_STR'))
        {
            $opcoes[CURLOPT_PROTOCOLS_STR] = 'https';
        }
        else
        {
            $opcoes[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        curl_setopt_array($http, $opcoes);
        if ($payload !== null)
        {
            curl_setopt($http, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
        }
        try
        {
            $sucesso = curl_exec($http) !== false;
            $status = (int) curl_getinfo($http, CURLINFO_RESPONSE_CODE);
            return [
                'status' => $status, 'cabecalhos' => $cabecalhos, 'corpo' => $corpo, 'bytes' => $bytes,
                'hash' => hash_final($hash), 'falha' => $falha ?? ($sucesso ? null : 'TRANSFERENCIA'),
            ];
        }
        finally
        {
            curl_close($http);
        }
    }

    private function json(array $resposta, string $operacao): array
    {
        $this->exigirHttp200($resposta, $operacao);
        $dados = json_decode($resposta['corpo'], true, 16);
        if (!is_array($dados) || json_last_error() !== JSON_ERROR_NONE)
        {
            throw new UnexpectedValueException('RESPOSTA_JSON_INVALIDA');
        }
        return $dados;
    }

    private function exigirHttp200(array $resposta, string $operacao): void
    {
        $status = $resposta['status'];
        if ($status === 200 && !$resposta['falha'])
        {
            return;
        }
        if ($status === 0)
        {
            throw new UnexpectedValueException($operacao === 'RESERVA' ? 'TRANSFERENCIA' : 'API_INDISPONIVEL');
        }
        if ($status === 200)
        {
            throw new UnexpectedValueException($resposta['falha'] ?? 'TRANSFERENCIA');
        }
        if ($status === 429)
        {
            $segundos = filter_var($resposta['cabecalhos']['retry-after'] ?? null, FILTER_VALIDATE_INT);
            $this->resumo['retentar_apos_segundos'] = $segundos > 0 ? $segundos : 60;
        }
        $codigo = [
            401 => 'AUTENTICACAO_PORTAL', 403 => 'ACESSO_PORTAL', 404 => 'NOTA_OU_PDF_INDISPONIVEL',
            409 => $operacao . '_409', 422 => $operacao . '_422', 429 => 'LIMITE_API',
        ][$status] ?? 'API_INDISPONIVEL';
        throw new UnexpectedValueException($codigo, $status);
    }

    private function validarItem($dados): array
    {
        if (!is_array($dados))
        {
            throw new UnexpectedValueException('ITEM_INVALIDO');
        }
        $item = [];
        foreach (['uuid' => 36, 'protocolo' => 50, 'crm' => 20, 'competencia' => 10, 'numero_nf' => 60, 'hash_sha256' => 64, 'data_envio' => 32] as $campo => $limite)
        {
            $valor = $dados[$campo] ?? null;
            if (!is_string($valor) || !mb_check_encoding($valor, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/', $valor)
                || trim($valor) === '' || mb_strlen($valor, 'UTF-8') > $limite)
            {
                throw new UnexpectedValueException('METADADOS_INVALIDOS');
            }
            $item[$campo] = trim($valor);
        }
        $item['uuid'] = strtolower($item['uuid']);
        $item['hash_sha256'] = strtolower($item['hash_sha256']);
        $item['tamanho_bytes'] = filter_var($dados['tamanho_bytes'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!preg_match(self::UUID, $item['uuid']) || !preg_match('/\A[0-9a-f]{64}\z/', $item['hash_sha256'])
            || !preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-01\z/', $item['competencia']) || !$item['tamanho_bytes'])
        {
            throw new UnexpectedValueException('METADADOS_INVALIDOS');
        }
        self::dataPortal($item['data_envio']);
        return $item;
    }

    private static function dataPortal(string $valor): DateTimeImmutable
    {
        $valor = preg_replace('/Z\z/', '+00:00', $valor);
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-](?:0\d|1[0-4]):[0-5]\d\z/', $valor))
        {
            throw new UnexpectedValueException('DATA_PORTAL_INVALIDA');
        }
        $data = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $valor);
        if (!$data || $data->format(DateTimeInterface::ATOM) !== $valor)
        {
            throw new UnexpectedValueException('DATA_PORTAL_INVALIDA');
        }
        return $data->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }

    private function novaReserva(): array
    {
        return ['reserva' => bin2hex(random_bytes(32)), 'inicio' => time()];
    }

    private function lerContexto(string $uuid): ?array
    {
        $caminho = $this->diretorio . DIRECTORY_SEPARATOR . $uuid . '.json';
        if (is_link($caminho))
        {
            throw new UnexpectedValueException('RESERVA_LOCAL_INVALIDA');
        }
        if (!file_exists($caminho))
        {
            return null;
        }
        $conteudo = @file_get_contents($caminho, false, null, 0, 8192);
        $contexto = $conteudo !== false ? json_decode($conteudo, true, 8) : null;
        if (!is_array($contexto) || !is_string($contexto['reserva'] ?? null)
            || !preg_match('/\A[0-9a-f]{64}\z/', $contexto['reserva']) || !is_int($contexto['inicio'] ?? null))
        {
            throw new UnexpectedValueException('RESERVA_LOCAL_INVALIDA');
        }
        return $contexto;
    }

    private function gravarContexto(string $uuid, array $contexto): void
    {
        $caminho = $this->diretorio . DIRECTORY_SEPARATOR . $uuid . '.json';
        $temporario = $this->temporarioPrivado($uuid);
        $meta = stream_get_meta_data($temporario);
        try
        {
            $dados = json_encode($contexto, JSON_THROW_ON_ERROR);
            if (@fwrite($temporario, $dados) !== strlen($dados) || !fflush($temporario)
                || (function_exists('fsync') && !@fsync($temporario)))
            {
                throw new UnexpectedValueException('ARMAZENAMENTO');
            }
            fclose($temporario);
            if (!@rename($meta['uri'], $caminho))
            {
                throw new UnexpectedValueException('ARMAZENAMENTO');
            }
        }
        finally
        {
            if (is_resource($temporario))
            {
                fclose($temporario);
            }
            if (is_file($meta['uri']))
            {
                @unlink($meta['uri']);
            }
        }
    }

    private function removerContexto(string $uuid): void
    {
        $caminho = $this->diretorio . DIRECTORY_SEPARATOR . $uuid . '.json';
        if (is_file($caminho) && !@unlink($caminho))
        {
            throw new UnexpectedValueException('ARMAZENAMENTO');
        }
    }

    private function temporarioPrivado(string $uuid)
    {
        $caminho = $this->diretorio . DIRECTORY_SEPARATOR . $uuid . '-' . bin2hex(random_bytes(8)) . '.part';
        $arquivo = @fopen($caminho, 'x+b');
        if ($arquivo === false)
        {
            throw new UnexpectedValueException('ARMAZENAMENTO');
        }
        if (DIRECTORY_SEPARATOR === '/' && !@chmod($caminho, 0600))
        {
            fclose($arquivo);
            @unlink($caminho);
            throw new UnexpectedValueException('ARMAZENAMENTO');
        }
        return $arquivo;
    }

    private function registrarErro(?string $uuid, Throwable $erro, string $padrao): string
    {
        $codigo = ($erro instanceof UnexpectedValueException || $erro instanceof DomainException)
            && preg_match('/\A[A-Z][A-Z0-9_]{1,60}\z/', $erro->getMessage()) ? $erro->getMessage() : $padrao;
        $status = (int) $erro->getCode();
        if ($status === NfNotasService::ERRO_ARMAZENAMENTO)
        {
            $codigo = 'ARMAZENAMENTO';
        }
        if (in_array($status, [401, 403, 429], true))
        {
            $this->resumo['interrupcao'] = $codigo;
        }
        $this->registrar($uuid, $codigo, $status >= 400 && $status <= 599 ? $status : null);
        return $codigo;
    }

    private function registrar(?string $uuid, string $codigo, ?int $http = null): void
    {
        $this->resumo['falhas']++;
        error_log('nf_integracao ' . json_encode([
            'uuid' => $uuid !== null && preg_match(self::UUID, $uuid) ? $uuid : null,
            'codigo' => $codigo,
            'http' => $http,
        ]));
    }

    private static function inteiroAmbiente(string $var, int $padrao): int
    {
        $valor = getenv($var);
        if ($valor === false || $valor === '')
        {
            return $padrao;
        }
        $numero = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($numero === false)
        {
            throw new InvalidArgumentException("{$var} deve ser um inteiro positivo.");
        }
        return $numero;
    }
}
