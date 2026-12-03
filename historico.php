<?php
/**
 * Histórico de ações — auditoria de tudo que os perfis fazem no EpiSafe.
 *
 * Disponível para Administrador e Gestor. Cada registro guarda quem fez,
 * qual foi a ação, o módulo, o item afetado e a data/hora.
 */
require_once 'conexao.php';
require_once 'funcoes.php';
require_once __DIR__ . '/layout.php';

/** @var PDO $pdo */

exigir_perfil(['Administrador', 'Gestor']);

$filtros = [
    'q'        => trim((string)($_GET['q'] ?? '')),
    'modulo'   => trim((string)($_GET['modulo'] ?? '')),
    'acao'     => trim((string)($_GET['acao'] ?? '')),
    'perfil'   => trim((string)($_GET['perfil'] ?? '')),
    'data_ini' => trim((string)($_GET['data_ini'] ?? '')),
    'data_fim' => trim((string)($_GET['data_fim'] ?? '')),
];

$where  = [];
$params = [];

if ($filtros['q'] !== '') {
    $where[] = '(descricao LIKE ? OR usuario_nome LIKE ? OR usuario_email LIKE ? OR entidade LIKE ?)';
    $termo   = '%' . $filtros['q'] . '%';
    array_push($params, $termo, $termo, $termo, $termo);
}

if ($filtros['modulo'] !== '') {
    $where[] = 'modulo = ?';
    $params[] = $filtros['modulo'];
}

if ($filtros['acao'] !== '') {
    $where[] = 'acao = ?';
    $params[] = $filtros['acao'];
}

if ($filtros['perfil'] !== '') {
    $where[] = 'usuario_perfil = ?';
    $params[] = $filtros['perfil'];
}

if ($filtros['data_ini'] !== '') {
    $where[] = 'DATE(criado_em) >= ?';
    $params[] = $filtros['data_ini'];
}

if ($filtros['data_fim'] !== '') {
    $where[] = 'DATE(criado_em) <= ?';
    $params[] = $filtros['data_fim'];
}

$whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

$linhas = [];
$totalFiltrado = 0;
$modulos = [];
$acoes = [];

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM historico" . $whereSql);
    $stmt->execute($params);
    $totalFiltrado = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT *
          FROM historico
        " . $whereSql . "
         ORDER BY criado_em DESC, id DESC
         LIMIT 300
    ");
    $stmt->execute($params);
    $linhas = $stmt->fetchAll();

    $modulos = $pdo->query("SELECT DISTINCT modulo FROM historico ORDER BY modulo")->fetchAll(PDO::FETCH_COLUMN);
    $acoes   = $pdo->query("SELECT DISTINCT acao FROM historico ORDER BY acao")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    error_log('Falha ao consultar histórico: ' . $e->getMessage());
    flash('erro', 'Não foi possível carregar o histórico de ações.');
}

$resumo = [
    'total'      => 0,
    'hoje'       => 0,
    'pessoas'    => 0,
    'exclusoes'  => 0,
];

try {
    $resumo = $pdo->query("
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(DATE(criado_em) = CURDATE()), 0) AS hoje,
            COUNT(DISTINCT id_usuario) AS pessoas,
            COALESCE(SUM(acao = 'excluiu'), 0) AS exclusoes
          FROM historico
    ")->fetch() ?: $resumo;
} catch (Throwable $e) {
    error_log('Falha ao resumir histórico: ' . $e->getMessage());
}

$acoesTopo = '<a class="botao botao-sec" href="solicitacoes.php">'
    . icone('solicitacoes', 17) . ' Solicitações</a>';

cabecalho(
    'Histórico de ações',
    'Veja quem adicionou, atualizou ou excluiu registros em cada área do sistema',
    $acoesTopo
);
?>

<div class="stats-grid">
    <article class="stat-card blue">
        <div class="stat-top">
            <span class="stat-label">Ações registradas</span>
            <span class="stat-icon"><?= icone('historico', 19) ?></span>
        </div>
        <strong><?= (int)$resumo['total'] ?></strong>
        <small>Total no histórico</small>
    </article>

    <article class="stat-card green">
        <div class="stat-top">
            <span class="stat-label">Ações hoje</span>
            <span class="stat-icon"><?= icone('calendario', 19) ?></span>
        </div>
        <strong><?= (int)$resumo['hoje'] ?></strong>
        <small><?= h(date('d/m/Y')) ?></small>
    </article>

    <article class="stat-card yellow">
        <div class="stat-top">
            <span class="stat-label">Usuários com ações</span>
            <span class="stat-icon"><?= icone('usuarios', 19) ?></span>
        </div>
        <strong><?= (int)$resumo['pessoas'] ?></strong>
        <small>Pessoas identificadas</small>
    </article>

    <article class="stat-card <?= (int)$resumo['exclusoes'] > 0 ? 'red' : 'pale' ?>">
        <div class="stat-top">
            <span class="stat-label">Exclusões</span>
            <span class="stat-icon"><?= icone('excluir', 19) ?></span>
        </div>
        <strong><?= (int)$resumo['exclusoes'] ?></strong>
        <small>Registros removidos</small>
    </article>
</div>

<div class="content-card">
    <div class="card-heading">
        <div>
            <h2>Ações no sistema</h2>
            <p class="card-sub">Cada linha mostra a pessoa, o perfil, o que foi feito e quando.</p>
        </div>
        <span class="table-count"><?= $totalFiltrado ?> registro(s)</span>
    </div>

    <form method="GET" class="table-tools" aria-label="Filtros do histórico">
        <label class="search-box">
            <?= icone('busca', 17) ?>
            <input type="search" name="q" value="<?= h($filtros['q']) ?>"
                   placeholder="Buscar por pessoa, item ou descrição..."
                   aria-label="Buscar no histórico">
        </label>

        <select class="table-filter" name="modulo" aria-label="Filtrar por módulo">
            <option value="">Todos os módulos</option>
            <?php foreach ($modulos as $modulo): ?>
                <option value="<?= h($modulo) ?>" <?= $filtros['modulo'] === $modulo ? 'selected' : '' ?>>
                    <?= h($modulo) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select class="table-filter" name="acao" aria-label="Filtrar por ação">
            <option value="">Todas as ações</option>
            <?php foreach ($acoes as $acaoItem): ?>
                <option value="<?= h($acaoItem) ?>" <?= $filtros['acao'] === $acaoItem ? 'selected' : '' ?>>
                    <?= h(historico_rotulo_acao($acaoItem)) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select class="table-filter" name="perfil" aria-label="Filtrar por perfil">
            <option value="">Todos os perfis</option>
            <?php foreach (perfis_validos() as $perfilItem): ?>
                <option value="<?= h($perfilItem) ?>" <?= $filtros['perfil'] === $perfilItem ? 'selected' : '' ?>>
                    <?= h(rotulo_perfil($perfilItem)) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <input class="table-filter" type="date" name="data_ini"
               value="<?= h($filtros['data_ini']) ?>" aria-label="Data inicial">
        <input class="table-filter" type="date" name="data_fim"
               value="<?= h($filtros['data_fim']) ?>" aria-label="Data final">

        <button type="submit" class="botao botao-sec botao-sm"><?= icone('busca', 15) ?> Filtrar</button>
        <a class="botao botao-ghost botao-sm" href="historico.php">Limpar</a>
    </form>

    <div class="table-wrap">
        <table data-table>
            <thead>
                <tr>
                    <th data-sort="texto">Quando</th>
                    <th data-sort="texto">Quem fez</th>
                    <th data-sort="texto">Perfil</th>
                    <th data-sort="texto">Ação</th>
                    <th data-sort="texto">Módulo</th>
                    <th data-sort="texto">Descrição</th>
                    <th data-sort="texto">Item</th>
                    <th data-sort="texto">IP</th>
                </tr>
            </thead>

            <tbody>
                <?php if (!$linhas): ?>
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <span class="empty-icon"><?= icone('historico', 24) ?></span>
                                <strong>Nenhuma ação encontrada</strong>
                                <p>As ações aparecem aqui conforme os usuários usam o sistema.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($linhas as $registro): ?>
                        <?php
                        $perfilRegistro = (string)($registro['usuario_perfil'] ?? '');
                        $perfilValido   = in_array($perfilRegistro, perfis_validos(), true);
                        ?>
                        <tr>
                            <td>
                                <strong><?= h(data_br($registro['criado_em'], true)) ?></strong>
                            </td>
                            <td>
                                <div class="cell-user">
                                    <span class="avatar avatar-azul">
                                        <?= h(mb_strtoupper(mb_substr((string)$registro['usuario_nome'], 0, 1))) ?>
                                    </span>
                                    <span>
                                        <strong><?= h($registro['usuario_nome']) ?></strong>
                                        <small><?= h($registro['usuario_email'] ?: 'sem e-mail') ?></small>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <?php if ($perfilValido): ?>
                                    <span class="chip <?= classe_perfil($perfilRegistro) ?>">
                                        <?= h(rotulo_perfil($perfilRegistro)) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="status status-neutro"><?= h($perfilRegistro) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status <?= historico_classe_acao($registro['acao']) ?>">
                                    <?= h(historico_rotulo_acao($registro['acao'])) ?>
                                </span>
                            </td>
                            <td><?= h($registro['modulo']) ?></td>
                            <td><?= h($registro['descricao']) ?></td>
                            <td><?= h($registro['entidade'] ?: '—') ?></td>
                            <td class="cell-mono"><?= h($registro['ip'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <p class="ajuda" style="margin-top:12px">
        São exibidos os 300 registros mais recentes. Use os filtros para localizar uma ação específica.
    </p>
</div>

<?php rodape(); ?>
