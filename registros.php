<?php
/**
 * Histórico de ações e solicitações de reposição do EpiSafe.
 *
 * Este arquivo é incluído por auth.php, portanto as funções ficam disponíveis
 * em todas as páginas do sistema. As tabelas são criadas automaticamente na
 * primeira execução (CREATE TABLE IF NOT EXISTS), sem exigir importação manual.
 */

require_once __DIR__ . '/conexao.php';

/**
 * Garante a existência das tabelas novas. Seguro para executar em toda página.
 */
function registros_garantir_tabelas(): void
{
    global $pdo;

    static $feito = false;

    if ($feito || !($pdo instanceof PDO)) {
        return;
    }

    $feito = true;

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS historico (
                id             INT AUTO_INCREMENT PRIMARY KEY,
                id_usuario     INT DEFAULT NULL,
                usuario_nome   VARCHAR(100) NOT NULL,
                usuario_email  VARCHAR(100) DEFAULT NULL,
                usuario_perfil VARCHAR(30) NOT NULL DEFAULT 'Sistema',
                acao           VARCHAR(30) NOT NULL,
                modulo         VARCHAR(50) NOT NULL,
                entidade       VARCHAR(150) DEFAULT NULL,
                entidade_id    INT DEFAULT NULL,
                descricao      TEXT NOT NULL,
                ip             VARCHAR(45) DEFAULT NULL,
                criado_em      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_historico_data (criado_em),
                KEY idx_historico_usuario (id_usuario),
                KEY idx_historico_modulo (modulo),
                KEY idx_historico_acao (acao),
                CONSTRAINT fk_historico_usuario FOREIGN KEY (id_usuario)
                    REFERENCES usuarios (id) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS solicitacoes_reposicao (
                id                    INT AUTO_INCREMENT PRIMARY KEY,
                id_epi                INT NOT NULL,
                id_solicitante        INT DEFAULT NULL,
                solicitante_nome      VARCHAR(100) NOT NULL,
                solicitante_email     VARCHAR(100) DEFAULT NULL,
                solicitante_perfil    VARCHAR(30) NOT NULL DEFAULT 'Almoxarifado',
                quantidade_solicitada INT NOT NULL DEFAULT 1,
                quantidade_estoque    INT NOT NULL DEFAULT 0,
                quantidade_minima     INT NOT NULL DEFAULT 5,
                prioridade            VARCHAR(20) NOT NULL DEFAULT 'Média',
                observacao            TEXT DEFAULT NULL,
                status                VARCHAR(20) NOT NULL DEFAULT 'Aberta',
                resposta              TEXT DEFAULT NULL,
                atendido_por          INT DEFAULT NULL,
                atendido_por_nome     VARCHAR(100) DEFAULT NULL,
                atendido_em           DATETIME DEFAULT NULL,
                criado_em             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                atualizado_em         DATETIME DEFAULT NULL,
                KEY idx_solic_data (criado_em),
                KEY idx_solic_status (status),
                KEY idx_solic_epi (id_epi),
                CONSTRAINT fk_solic_epi FOREIGN KEY (id_epi)
                    REFERENCES epis (id) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT fk_solic_solicitante FOREIGN KEY (id_solicitante)
                    REFERENCES usuarios (id) ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT fk_solic_atendido FOREIGN KEY (atendido_por)
                    REFERENCES usuarios (id) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Mantém compatibilidade com solicitações criadas antes da troca do
        // rótulo "Pendente" para "Aberta".
        $pdo->exec("
            UPDATE solicitacoes_reposicao
               SET status = 'Aberta'
             WHERE status = 'Pendente'
        ");
    } catch (Throwable $e) {
        error_log('Falha ao preparar tabelas de histórico/solicitações: ' . $e->getMessage());
    }
}

registros_garantir_tabelas();

/* =========================================================================
 * Histórico de ações
 * ====================================================================== */

/**
 * Registra uma ação no histórico com os dados de quem a executou.
 *
 * @param string      $acao       Criou, Atualizou, Excluiu, Entrada, Saída...
 * @param string      $modulo     EPIs, Estoque, Entregas, Usuários...
 * @param string      $descricao  Texto legível sobre o que aconteceu.
 * @param string|null $entidade   Nome do item afetado (EPI, usuário, funcionário...).
 * @param int|null    $entidadeId ID do item afetado, quando existir.
 */
function historico_registrar(
    string $acao,
    string $modulo,
    string $descricao,
    ?string $entidade = null,
    ?int $entidadeId = null
): bool {
    global $pdo;

    if (!($pdo instanceof PDO)) {
        return false;
    }

    registros_garantir_tabelas();

    $usuario = function_exists('usuario_atual') ? usuario_atual() : [];
    $nome    = trim((string)($usuario['nome'] ?? ''));
    $perfil  = trim((string)($usuario['perfil'] ?? ''));
    $email   = trim((string)($usuario['email'] ?? ''));
    $id      = (int)($usuario['id'] ?? 0);

    $nome   = $nome !== '' ? $nome : 'Sistema';
    $perfil = $perfil !== '' ? $perfil : 'Sistema';

    $ip = function_exists('ip_do_usuario')
        ? ip_do_usuario()
        : substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);

    $entidade = $entidade !== null ? mb_substr($entidade, 0, 150) : null;

    try {
        $stmt = $pdo->prepare("
            INSERT INTO historico
                (id_usuario, usuario_nome, usuario_email, usuario_perfil,
                 acao, modulo, entidade, entidade_id, descricao, ip)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $id > 0 ? $id : null,
            $nome,
            $email !== '' ? $email : null,
            $perfil,
            mb_substr($acao, 0, 30),
            mb_substr($modulo, 0, 50),
            $entidade,
            $entidadeId !== null && $entidadeId > 0 ? $entidadeId : null,
            $descricao,
            $ip !== '' ? $ip : null,
        ]);

        return true;
    } catch (Throwable $e) {
        error_log('Falha ao registrar histórico: ' . $e->getMessage());

        return false;
    }
}

/** Rótulo amigável de uma ação do histórico. */
function historico_rotulo_acao(?string $acao): string
{
    return match (mb_strtolower(trim((string)$acao))) {
        'criou'     => 'Adicionou',
        'atualizou' => 'Atualizou',
        'excluiu'   => 'Excluiu',
        'entrada'   => 'Entrada',
        'saida', 'saída' => 'Saída',
        'entregou'  => 'Entregou',
        'devolveu'  => 'Devolveu',
        'solicitou' => 'Solicitou',
        'analisou'  => 'Em análise',
        'atendeu'   => 'Atendeu',
        'recusou'   => 'Recusou',
        'cancelou'  => 'Cancelou',
        'reabriu'   => 'Reabriu',
        'senha'     => 'Alterou senha',
        'entrou'    => 'Entrou',
        'saiu'      => 'Saiu',
        default     => (string)$acao,
    };
}

/** Classe CSS do "status" conforme a ação. */
function historico_classe_acao(?string $acao): string
{
    return match (mb_strtolower(trim((string)$acao))) {
        'criou', 'entrada', 'entrou', 'atendeu' => 'status-ok',
        'excluiu', 'recusou', 'cancelou'        => 'status-alerta',
        'atualizou', 'solicitou', 'analisou',
        'reabriu', 'senha', 'entregou'          => 'status-info',
        'saida', 'saída', 'devolveu', 'saiu'    => 'status-aviso',
        default                                 => 'status-neutro',
    };
}

/* =========================================================================
 * Solicitações de reposição
 * ====================================================================== */

function prioridades_solicitacao(): array
{
    return ['Baixa', 'Média', 'Alta', 'Urgente'];
}

function status_solicitacao(): array
{
    return ['Aberta', 'Em análise', 'Atendida', 'Recusada', 'Cancelada'];
}

function solicitacao_rotulo_status(?string $status): string
{
    $status = trim((string)$status);

    if ($status === '' || $status === 'Pendente') {
        return 'Aberta';
    }

    return $status;
}

function solicitacao_classe_status(?string $status): string
{
    return match (mb_strtolower(trim((string)$status))) {
        'atendida'   => 'status-ok',
        'recusada', 'cancelada' => 'status-alerta',
        'em análise' => 'status-info',
        default      => 'status-aviso',
    };
}

function solicitacao_classe_prioridade(?string $prioridade): string
{
    return match (mb_strtolower(trim((string)$prioridade))) {
        'urgente' => 'status-alerta',
        'alta'    => 'status-aviso',
        'baixa'   => 'status-neutro',
        default   => 'status-info',
    };
}

/** Total de solicitações aguardando o gestor (Aberta + Em análise). */
function solicitacoes_pendentes_total(): int
{
    global $pdo;

    if (!($pdo instanceof PDO)) {
        return 0;
    }

    registros_garantir_tabelas();

    try {
        $stmt = $pdo->query("
            SELECT COUNT(*)
              FROM solicitacoes_reposicao
             WHERE status IN ('Aberta', 'Em análise')
        ");

        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('Falha ao contar solicitações pendentes: ' . $e->getMessage());

        return 0;
    }
}

/** Indica se já existe solicitação aberta para o EPI. */
function solicitacao_epi_pendente(int $epiId): bool
{
    global $pdo;

    if ($epiId <= 0 || !($pdo instanceof PDO)) {
        return false;
    }

    registros_garantir_tabelas();

    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
              FROM solicitacoes_reposicao
             WHERE id_epi = ?
               AND status IN ('Aberta', 'Em análise')
        ");
        $stmt->execute([$epiId]);

        return (int)$stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        error_log('Falha ao verificar solicitação pendente: ' . $e->getMessage());

        return false;
    }
}

/**
 * Cria uma solicitação de reposição com os dados de quem solicitou.
 *
 * @return int ID criado (0 em caso de falha).
 */
function solicitacao_criar(
    int $epiId,
    int $quantidadeSolicitada,
    string $prioridade,
    string $observacao,
    int $quantidadeEstoque,
    int $quantidadeMinima
): int {
    global $pdo;

    if ($epiId <= 0 || !($pdo instanceof PDO)) {
        return 0;
    }

    registros_garantir_tabelas();

    $quantidadeSolicitada = max(1, $quantidadeSolicitada);
    $quantidadeEstoque    = max(0, $quantidadeEstoque);
    $quantidadeMinima     = max(0, $quantidadeMinima);

    $prioridade = in_array($prioridade, prioridades_solicitacao(), true)
        ? $prioridade
        : 'Média';

    $usuario = function_exists('usuario_atual') ? usuario_atual() : [];
    $nome    = trim((string)($usuario['nome'] ?? ''));
    $email   = trim((string)($usuario['email'] ?? ''));
    $perfil  = trim((string)($usuario['perfil'] ?? ''));
    $id      = (int)($usuario['id'] ?? 0);

    $nome   = $nome !== '' ? $nome : 'Usuário do sistema';
    $perfil = $perfil !== '' ? $perfil : 'Almoxarifado';

    try {
        $stmt = $pdo->prepare("
            INSERT INTO solicitacoes_reposicao
                (id_epi, id_solicitante, solicitante_nome, solicitante_email,
                 solicitante_perfil, quantidade_solicitada, quantidade_estoque,
                 quantidade_minima, prioridade, observacao, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Aberta')
        ");
        $stmt->execute([
            $epiId,
            $id > 0 ? $id : null,
            $nome,
            $email !== '' ? $email : null,
            $perfil,
            $quantidadeSolicitada,
            $quantidadeEstoque,
            $quantidadeMinima,
            $prioridade,
            $observacao !== '' ? $observacao : null,
        ]);

        return (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('Falha ao criar solicitação de reposição: ' . $e->getMessage());

        return 0;
    }
}

/** Busca uma solicitação com os dados do EPI. */
function solicitacao_obter(int $id): ?array
{
    global $pdo;

    if ($id <= 0 || !($pdo instanceof PDO)) {
        return null;
    }

    registros_garantir_tabelas();

    try {
        $stmt = $pdo->prepare("
            SELECT s.*, e.nome AS epi, e.numero_ca AS ca
              FROM solicitacoes_reposicao s
              INNER JOIN epis e ON e.id = s.id_epi
             WHERE s.id = ?
             LIMIT 1
        ");
        $stmt->execute([$id]);
        $linha = $stmt->fetch();

        return $linha ?: null;
    } catch (Throwable $e) {
        error_log('Falha ao buscar solicitação: ' . $e->getMessage());

        return null;
    }
}

/** Atualiza status/resposta de uma solicitação, registrando quem atendeu. */
function solicitacao_atualizar(int $id, string $status, string $resposta): bool
{
    global $pdo;

    if ($id <= 0 || !($pdo instanceof PDO)) {
        return false;
    }

    if (!in_array($status, status_solicitacao(), true)) {
        $status = 'Aberta';
    }

    registros_garantir_tabelas();

    $usuario = function_exists('usuario_atual') ? usuario_atual() : [];
    $nome    = trim((string)($usuario['nome'] ?? ''));
    $nome    = $nome !== '' ? $nome : 'Sistema';
    $idUser  = (int)($usuario['id'] ?? 0);

    $finalizada = in_array($status, ['Atendida', 'Recusada', 'Cancelada'], true);

    try {
        $stmt = $pdo->prepare("
            UPDATE solicitacoes_reposicao
               SET status = ?,
                   resposta = ?,
                   atendido_por = ?,
                   atendido_por_nome = ?,
                   atendido_em = ?,
                   atualizado_em = NOW()
             WHERE id = ?
        ");
        $stmt->execute([
            $status,
            $resposta !== '' ? $resposta : null,
            $finalizada && $idUser > 0 ? $idUser : null,
            $finalizada ? $nome : null,
            $finalizada ? date('Y-m-d H:i:s') : null,
            $id,
        ]);

        // rowCount() pode ser 0 quando o gestor salva sem mudar status/resposta.
        // A atualização em si foi concluída, então o retorno deve ser positivo.
        return true;
    } catch (Throwable $e) {
        error_log('Falha ao atualizar solicitação: ' . $e->getMessage());

        return false;
    }
}
