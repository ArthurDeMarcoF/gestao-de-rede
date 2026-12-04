<?php

use Mad\Rest\Request;
use Mad\Rest\Response;
use Mad\Rest\JSONResponse;



class ApiNfcooperadosController extends ApiResourceController
{
    protected $model = 'NfCooperados';
    protected $database = 'databaserede';
    protected $primaryKey = 'id';
    protected $perPage = 15;

    protected $sortable = [];

    protected $searchable = [];

    protected $showFields = ['id' => '{id}','nf_competencias_id' => '{nf_competencias_id}','nf_cooperados_status_id' => '{nf_cooperados_status_id}','data_entrega' => '{data_entrega}','data_conclusao' => '{data_conclusao}','observacao' => '{observacao}','data_criacao' => '{data_criacao}','data_alteracao' => '{data_alteracao}','cooperados_id' => '{cooperados_id}','system_users_id' => '{system_users_id}'];
    
    protected $indexFields = ['id' => '{id}','nf_competencias_id' => '{nf_competencias_id}','nf_cooperados_status_id' => '{nf_cooperados_status_id}','data_entrega' => '{data_entrega}','data_conclusao' => '{data_conclusao}','observacao' => '{observacao}','data_criacao' => '{data_criacao}','data_alteracao' => '{data_alteracao}','cooperados_id' => '{cooperados_id}','system_users_id' => '{system_users_id}'];

    protected $requiredFields = [];

    protected $detailModel = '';

    protected $detailForeignKey = '';

    protected $detailProperty = '';

    protected $requiredDetailFields = [];

    protected $detailIndexFields = [];
    
    public function __construct()
    {
        parent::__construct();

                



                
    }

    public function beforeStoreDetail($master, $detail, $detailData) 
    {
        
                

    }
    
    public function afterStoreDetail($master, $detail, $detailData) 
    {
        
                

    }
    
    public function afterStoreDetails($master, $storedDetails) 
    {
        
                
    }

    public function beforeStore($object, $masterData) 
    {
        
                
        
    }
    
    public function afterStore($object, $masterData) 
    {
        
                
        
    }

    private const LIMITE_PADRAO = 25;
    private const LIMITE_MINIMO = 1;
    private const LIMITE_MAXIMO = 100;
    private const VARIAVEL_USUARIO = 'NF_INTEGRACAO_USUARIO';

    /**
     * POST /api/nf_cooperados/sincronizar (BasicAuthMiddleware), executado pelo n8n.
     *
     * Sincroniza as notas fiscais com o Portal do Cooperado em nome do usuário
     * técnico indicado em NF_INTEGRACAO_USUARIO, com as permissões reais da
     * conexão permission, em uma sessão isolada descartada ao final. A
     * concorrência e as regras ficam em NfIntegracaoService.
     *
     * Parâmetro opcional "limite" (1 a 100, padrão 25), na query string ou no corpo JSON.
     */
    public function sincronizar(Request $request)
    {
        $limite = self::limite($request->get('limite'));
        if ($limite === null)
        {
            return self::erro('O parâmetro limite deve ser um número inteiro entre 1 e 100.', 422);
        }

        $contexto = self::isolarSessao();
        try
        {
            self::autenticarUsuarioTecnico();
            $resultado = NfIntegracaoService::sincronizar($limite);
            [$codigo, $mensagem] = self::situacao($resultado);
            if (!empty($resultado['retentar_apos_segundos']))
            {
                header('Retry-After: ' . (int) $resultado['retentar_apos_segundos']);
            }
            return new JSONResponse([
                'success' => $codigo < 400,
                'message' => $mensagem,
                'data' => ['limite' => $limite, 'resultado' => $resultado],
            ], $codigo);
        }
        catch (Throwable $erro)
        {
            return self::respostaErro($erro);
        }
        finally
        {
            self::restaurarSessao($contexto);
        }
    }

    private static function limite($valor): ?int
    {
        if ($valor === null || $valor === '')
        {
            return self::LIMITE_PADRAO;
        }
        if (!is_int($valor) && !(is_string($valor) && preg_match('/\A\d{1,3}\z/', trim($valor))))
        {
            return null;
        }
        $limite = (int) $valor;
        return $limite >= self::LIMITE_MINIMO && $limite <= self::LIMITE_MAXIMO ? $limite : null;
    }

    /**
     * Carrega na sessão isolada o usuário técnico e suas permissões reais e
     * exige a permissão de recebimento de notas.
     */
    private static function autenticarUsuarioTecnico(): void
    {
        $login = trim((string) getenv(self::VARIAVEL_USUARIO));
        if ($login === '')
        {
            throw new InvalidArgumentException('Configure ' . self::VARIAVEL_USUARIO . ' com o login do usuário técnico da integração.');
        }

        TTransaction::open('permission');
        try
        {
            $usuario = SystemUsers::newFromLogin($login);
            if (!$usuario || $usuario->active !== 'Y')
            {
                throw new DomainException('O usuário técnico da integração não existe ou está inativo.', 403);
            }
            ApplicationAuthenticationService::loadSessionVars($usuario, false);
            TTransaction::close();
        }
        catch (Throwable $erro)
        {
            TTransaction::rollback();
            throw $erro;
        }

        if (!NfNotasService::usuarioAutorizado(NfNotasService::PERMISSAO_RECEBER))
        {
            throw new DomainException('O usuário técnico da integração não possui a permissão ' . NfNotasService::PERMISSAO_RECEBER . '.', 403);
        }
    }

    /**
     * Desvincula a requisição de qualquer sessão PHP: as credenciais do usuário
     * técnico ficam só em memória e nunca alcançam a sessão de outro usuário.
     */
    private static function isolarSessao(): array
    {
        $contexto = [
            'ativa' => session_status() === PHP_SESSION_ACTIVE,
            'dados' => $_SESSION ?? null,
            'cookies' => ini_get('session.use_cookies'),
        ];
        if ($contexto['ativa'])
        {
            session_write_close();
        }
        // Uma sessão aberta durante a execução não reutiliza o cookie do cliente.
        ini_set('session.use_cookies', '0');
        $_SESSION = [];
        return $contexto;
    }

    private static function restaurarSessao(array $contexto): void
    {
        if (session_status() === PHP_SESSION_ACTIVE)
        {
            // Sessão criada durante a execução: contém apenas o contexto técnico.
            $_SESSION = [];
            session_destroy();
        }
        $_SESSION = [];
        ini_set('session.use_cookies', (string) $contexto['cookies']);
        if ($contexto['ativa'])
        {
            session_start();
        }
        elseif ($contexto['dados'] !== null)
        {
            $_SESSION = $contexto['dados'];
        }
        else
        {
            unset($_SESSION);
        }
    }

    /**
     * Código HTTP e mensagem conforme o resumo devolvido pelo serviço.
     */
    private static function situacao(array $resultado): array
    {
        switch ($resultado['interrupcao'] ?? null)
        {
            case null:
                return $resultado['falhas'] > 0
                    ? [200, 'Sincronização concluída com falhas em notas individuais.']
                    : [200, 'Sincronização concluída.'];
            case 'EXECUCAO_CONCORRENTE':
                return [409, 'Já existe uma sincronização em andamento.'];
            case 'BANCO_LOCAL':
            case 'ARMAZENAMENTO':
                return [500, 'Sincronização interrompida por falha local.'];
            default:
                return !empty($resultado['retentar_apos_segundos'])
                    ? [503, 'O Portal limitou as requisições. Tente novamente após o intervalo indicado.']
                    : [502, 'Sincronização interrompida por falha na comunicação com o Portal.'];
        }
    }

    private static function respostaErro(Throwable $erro): JSONResponse
    {
        if ($erro instanceof DomainException)
        {
            // Autorização do usuário técnico ou regra do serviço.
            return self::erro($erro->getMessage(), 403);
        }
        if ($erro instanceof InvalidArgumentException)
        {
            // Configuração ausente ou inválida; as mensagens não contêm valores sensíveis.
            error_log('[ApiNfcooperadosController] configuração: ' . $erro->getMessage());
            return self::erro($erro->getMessage(), 500);
        }
        error_log('[ApiNfcooperadosController] ' . get_class($erro) . ': ' . $erro->getMessage()
            . ' em ' . $erro->getFile() . ':' . $erro->getLine() . "
" . $erro->getTraceAsString());
        return self::erro('Não foi possível executar a sincronização. Consulte o log do servidor.', 500);
    }

    private static function erro(string $mensagem, int $codigo): JSONResponse
    {
        return (new Response())->json(['success' => false, 'message' => $mensagem], $codigo);
    }
}
