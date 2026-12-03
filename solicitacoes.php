<?php
/**
 * Solicitações de reposição de EPIs.
 *
 * O almoxarifado registra a necessidade quando o item está no mínimo ou zerado.
 * O gestor (e o administrador) acompanha, analisa e atualiza o status. Ao
 * atender, pode dar entrada no estoque automaticamente.
 */
require_once 'conexao.php';
require_once 'funcoes.php';
require_once __DIR__ . '/layout.php';

/** @var PDO $pdo */

exigir_login();

$perfil       = perfil_atual();
$podeGerir    = in_array($perfil, ['Administrador', 'Gestor'], true);
$podeCriar    = in_array($perfil, ['Administrador', 'Almoxarifado'], true);

/* =========================================================================
 * Ações
 * ====================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_proteger();

    $acao = (string)($_POST['acao'] ?? '');

    try {
        if ($acao === 'criar') {
            if (!$podeCriar) {
                throw new InvalidArgumentException('Seu perfil não pode abrir solicitações de reposição.');
            }

            $epiId      = (int)($_POST['epi_id'] ?? 0);
            $quantidade = (int)($_POST['quantidade'] ?? 0);
            $prioridade = (string)($_POST['prioridade'] ?? 'Média');
            $observacao = trim((string)($_POST['observacao'] ?? ''));

            if ($epiId <= 0) {
                throw new InvalidArgumentException('Selecione o EPI que precisa de reposição.');
            }
            if ($quantidade <= 0) {
                throw new InvalidArgumentException('Informe uma quantidade maior que zero.');
            }
            if (!in_array($prioridade, prioridades_solicitacao(), true)) {
                throw new InvalidArgumentException('Prioridade inválida.');
            }

            $stmt = $pdo->prepare("
                SELECT e.nome,
                       COALESCE(s.quantidade, 0)        AS quantidade,
                       COALESCE(s.quantidade_minima, 5) AS minimo
                  FROM epis e
                  LEFT JOIN estoque s ON s.id_epi = e.id
                 WHERE e.id = ?
                 LIMIT 1
            ");
            $stmt->execute([$epiId]);
            $epi = $stmt->fetch();

            if (!$epi) {
                throw new RuntimeException('EPI não encontrado.');
            }

            if (solicitacao_epi_pendente($epiId)) {
                throw new InvalidArgumentException(
                    'Já existe uma solicitação aberta para este EPI. Aguarde o atendimento do gestor.'
                );
            }

            $novoId = solicitacao_criar(
                $epiId,
                $quantidade,
                $prioridade,
                $observacao,
                (int)$epi['quantidade'],
                (int)$epi['minimo']
            );

            if ($novoId <= 0) {
                throw new RuntimeException('Não foi possível criar a solicitação.');
            }

            historico_registrar(
                'solicitou',
                'Solicitações',
                'Solicitou reposição de ' . $quantidade . ' unidade(s) de "' . $epi['nome']
                    . '" com prioridade ' . $prioridade . '.',
                (string)$epi['nome'],
                $epiId
            );

            flash('sucesso', 'Solicitação enviada e aguardando análise do gestor. Prioridade: ' . $prioridade . '.');
            redirecionar('solicitacoes.php');
        }

        if ($acao === 'atualizar') {
            if (!$podeGerir) {
                throw new InvalidArgumentException('Apenas gestores e administradores podem analisar solicitações.');
            }

            $id       = (int)($_POST['id'] ?? 0);
            $status   = (string)($_POST['status'] ?? 'Aberta');
            $resposta = trim((string)($_POST['resposta'] ?? ''));

            if (!in_array($status, status_solicitacao(), true)) {
                throw new InvalidArgumentException('Status inválido.');
            }

            $solicitacao = solicitacao_obter($id);

            if (!$solicitacao) {
                throw new RuntimeException('Solicitação não encontrada.');
            }

            if (in_array($solicitacao['status'], ['Atendida', 'Recusada', 'Cancelada'], true)) {
                throw new InvalidArgumentException('Esta solicitação já foi encerrada e não pode ser alterada.');
            }

            $pdo->beginTransaction();

            if (!solicitacao_atualizar($id, $status, $resposta)) {
                throw new RuntimeException('Não foi possível atualizar a solicitação.');
            }

            $entradaEstoque = 0;

            // A conclusão como "Atendida" atualiza automaticamente o estoque
            // do almoxarifado; recusar ou cancelar não movimenta o estoque.
            if ($status === 'Atendida') {
                $entradaEstoque = max(1, (int)$solicitacao['quantidade_solicitada']);
                $epiId          = (int)$solicitacao['id_epi'];

                $estoque = $pdo->prepare("SELECT id FROM estoque WHERE id_epi = ? FOR UPDATE");
                $estoque->execute([$epiId]);

                if ($estoque->fetchColumn()) {
                    $pdo->prepare("UPDATE estoque SET quantidade = quantidade + ? WHERE id_epi = ?")
                        ->execute([$entradaEstoque, $epiId]);
                } else {
                    $pdo->prepare("
                        INSERT INTO estoque (id_epi, quantidade, quantidade_minima)
                        VALUES (?, ?, ?)
                    ")->execute([
                        $epiId,
                        $entradaEstoque,
                        max(5, (int)$solicitacao['quantidade_minima']),
                    ]);
                }

                $pdo->prepare("
                    INSERT INTO movimentacoes (id_epi, tipo, quantidade, observacao)
                    VALUES (?, 'Entrada', ?, ?)
                ")->execute([
                    $epiId,
                    $entradaEstoque,
                    'Entrada automática por conclusão da solicitação #' . $id,
                ]);
            }

            $pdo->commit();

            $rotuloStatus = solicitacao_rotulo_status($status);

            historico_registrar(
                'atualizou',
                'Solicitações',
                'Atualizou a solicitação #' . $id . ' de "' . $solicitacao['epi']
                    . '" para ' . $rotuloStatus . '.'
                    . ($resposta !== '' ? ' Resposta: ' . $resposta : '')
                    . ($entradaEstoque > 0
                        ? ' Entrada automática de ' . $entradaEstoque . ' unidade(s) no estoque.'
                        : ''),
                (string)$solicitacao['epi'],
                (int)$solicitacao['id_epi']
            );

            flash(
                'sucesso',
                'Solicitação #' . $id . ' atualizada para ' . $rotuloStatus . '.'
                . ($entradaEstoque > 0
                    ? ' Entrada de ' . $entradaEstoque . ' unidade(s) no estoque.'
                    : '')
            );
            redirecionar('solicitacoes.php');
        }

        if ($acao === 'cancelar') {
            $id = (int)($_POST['id'] ?? 0);

            $solicitacao = solicitacao_obter($id);

            if (!$solicitacao) {
                throw new RuntimeException('Solicitação não encontrada.');
            }

            $finalizada = in_array($solicitacao['status'], ['Atendida', 'Recusada', 'Cancelada'], true);

            if ($finalizada) {
                throw new InvalidArgumentException('Esta solicitação já foi encerrada.');
            }

            $proprioSolicitante = (int)($solicitacao['id_solicitante'] ?? 0) === usuario_id();

            if (!$proprioSolicitante && !$podeGerir) {
                throw new InvalidArgumentException('Você só pode cancelar as suas próprias solicitações.');
            }

            if (!solicitacao_atualizar($id, 'Cancelada', 'Solicitação cancelada.')) {
                throw new RuntimeException('Não foi possível cancelar a solicitação.');
            }

            historico_registrar(
                'cancelou',
                'Solicitações',
                'Cancelou a solicitação #' . $id . ' de "' . $solicitacao['epi'] . '".',
                (string)$solicitacao['epi'],
                (int)$solicitacao['id_epi']
            );

            flash('sucesso', 'Solicitação #' . $id . ' cancelada.');
            redirecionar('solicitacoes.php');
        }

        throw new InvalidArgumentException('Ação não reconhecida.');
    } catch (InvalidArgumentException | RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('erro', $e->getMessage());
        redirecionar('solicitacoes.php');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Erro em solicitações: ' . $e->getMessage());
        flash('erro', 'Não foi possível concluir a operação. Tente novamente.');
        redirecionar('solicitacoes.php');
    }
}

/* =========================================================================
 * Consultas
 * ====================================================================== */
$filtros = [
    'q'          => trim((string)($_GET['q'] ?? '')),
    'status'     => trim((string)($_GET['status'] ?? '')),
    'prioridade' => trim((string)($_GET['prioridade'] ?? '')),
];

$where  = [];
$params = [];

if ($filtros['q'] !== '') {
    $where[] = '(e.nome LIKE ? OR s.solicitante_nome LIKE ? OR s.solicitante_email LIKE ?)';
    $termo   = '%' . $filtros['q'] . '%';
    array_push($params, $termo, $termo, $termo);
}

if ($filtros['status'] !== '') {
    $where[] = 's.status = ?';
    $params[] = $filtros['status'];
}

if ($filtros['prioridade'] !== '') {
    $where[] = 's.prioridade = ?';
    $params[] = $filtros['prioridade'];
}

$whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

$linhas = [];

try {
    $stmt = $pdo->prepare("
        SELECT s.*,
               e.nome AS epi,
               e.numero_ca AS ca,
               COALESCE(es.quantidade, 0) AS estoque_atual
          FROM solicitacoes_reposicao s
          INNER JOIN epis e ON e.id = s.id_epi
          LEFT JOIN estoque es ON es.id_epi = s.id_epi
        " . $whereSql . "
         ORDER BY
               CASE s.status
                   WHEN 'Aberta' THEN 1
                   WHEN 'Em análise' THEN 2
                   WHEN 'Atendida' THEN 3
                   WHEN 'Recusada' THEN 4
                   ELSE 5
               END,
               CASE s.prioridade
                   WHEN 'Urgente' THEN 1
                   WHEN 'Alta' THEN 2
                   WHEN 'Média' THEN 3
                   ELSE 4
               END,
               s.criado_em DESC
         LIMIT 300
    ");
    $stmt->execute($params);
    $linhas = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('Falha ao listar solicitações: ' . $e->getMessage());
    flash('erro', 'Não foi possível carregar as solicitações.');
}

$epis = [];

try {
    $epis = $pdo->query("
        SELECT e.id, e.nome, e.numero_ca AS ca,
               COALESCE(s.quantidade, 0)        AS quantidade,
               COALESCE(s.quantidade_minima, 5) AS minimo,
               (SELECT COUNT(*)
                  FROM solicitacoes_reposicao r
                 WHERE r.id_epi = e.id
                   AND r.status IN ('Aberta', 'Em análise')) AS abertas
          FROM epis e
          LEFT JOIN estoque s ON s.id_epi = e.id
         ORDER BY (COALESCE(s.quantidade, 0) <= COALESCE(s.quantidade_minima, 5)) DESC,
                  COALESCE(s.quantidade, 0) ASC,
                  e.nome
    ")->fetchAll();
} catch (Throwable $e) {
    error_log('Falha ao listar EPIs para solicitação: ' . $e->getMessage());
}

$resumo = [
    'abertas'   => 0,
    'urgentes'  => 0,
    'atendidas' => 0,
    'baixos'    => 0,
];

try {
    $resumo = $pdo->query("
        SELECT
            COALESCE(SUM(status IN ('Aberta', 'Em análise')), 0) AS abertas,
            COALESCE(SUM(status IN ('Aberta', 'Em análise') AND prioridade = 'Urgente'), 0) AS urgentes,
            COALESCE(SUM(status = 'Atendida'), 0) AS atendidas,
            (SELECT COUNT(*) FROM estoque WHERE quantidade <= quantidade_minima) AS baixos
          FROM solicitacoes_reposicao
    ")->fetch() ?: $resumo;
} catch (Throwable $e) {
    error_log('Falha ao resumir solicitações: ' . $e->getMessage());
}

$solicitacaoEdicao = null;

if ($podeGerir && isset($_GET['id'])) {
    $solicitacaoEdicao = solicitacao_obter((int)$_GET['id']);
}

$epiSelecionado = (int)($_GET['epi'] ?? 0);
$acoesTopo = '';

if ($podeGerir) {
    $acoesTopo .= '<a class="botao botao-sec" href="historico.php">'
        . icone('historico', 17) . ' Histórico</a>';
}

cabecalho(
    'Solicitações de reposição',
    $podeGerir
        ? 'Acompanhe os pedidos do almoxarifado e atualize o status de cada reposição'
        : 'Informe ao gestor quais EPIs precisam ser repostos no estoque',
    $acoesTopo
);
?>

<div class="stats-grid">
    <article class="stat-card <?= (int)$resumo['abertas'] > 0 ? 'orange' : 'pale' ?>">
        <div class="stat-top">
            <span class="stat-label">Solicitações abertas</span>
            <span class="stat-icon"><?= icone('solicitacoes', 19) ?></span>
        </div>
        <strong><?= (int)$resumo['abertas'] ?></strong>
        <small>Aguardando análise ou atendimento</small>
    </article>

    <article class="stat-card <?= (int)$resumo['urgentes'] > 0 ? 'red' : 'pale' ?>">
        <div class="stat-top">
            <span class="stat-label">Urgentes</span>
            <span class="stat-icon"><?= icone('alerta', 19) ?></span>
        </div>
        <strong><?= (int)$resumo['urgentes'] ?></strong>
        <small>Prioridade máxima em aberto</small>
    </article>

    <article class="stat-card <?= (int)$resumo['baixos'] > 0 ? 'yellow' : 'pale' ?>">
        <div class="stat-top">
            <span class="stat-label">Itens com estoque baixo</span>
            <span class="stat-icon"><?= icone('estoque', 19) ?></span>
        </div>
        <strong><?= (int)$resumo['baixos'] ?></strong>
        <small>No mínimo ou abaixo dele</small>
    </article>

    <article class="stat-card green">
        <div class="stat-top">
            <span class="stat-label">Atendidas</span>
            <span class="stat-icon"><?= icone('check', 19) ?></span>
        </div>
        <strong><?= (int)$resumo['atendidas'] ?></strong>
        <small>Reposições concluídas</small>
    </article>
</div>

<?php if ($solicitacaoEdicao): ?>
    <?php $aberta = in_array($solicitacaoEdicao['status'], ['Aberta', 'Em análise'], true); ?>
    <div class="content-card" id="analisar">
        <div class="card-heading">
            <div>
                <h2>Analisar solicitação #<?= (int)$solicitacaoEdicao['id'] ?></h2>
                <p class="card-sub">
                    <?= h($solicitacaoEdicao['epi']) ?>
                    · pedido por <?= h($solicitacaoEdicao['solicitante_nome']) ?>
                </p>
            </div>
            <a class="botao botao-sec botao-sm" href="solicitacoes.php">
                <?= icone('x', 15) ?> Fechar
            </a>
        </div>

        <div class="table-wrap" style="margin-bottom:16px">
            <table class="data-table">
                <tbody>
                    <tr>
                        <th>Solicitante</th>
                        <td>
                            <strong><?= h($solicitacaoEdicao['solicitante_nome']) ?></strong>
                            <small class="cell-muted">
                                <?= h($solicitacaoEdicao['solicitante_email'] ?: 'sem e-mail') ?>
                                · <?= h($solicitacaoEdicao['solicitante_perfil']) ?>
                            </small>
                        </td>
                    </tr>
                    <tr>
                        <th>Quantidade pedida</th>
                        <td><?= (int)$solicitacaoEdicao['quantidade_solicitada'] ?> unidade(s)</td>
                    </tr>
                    <tr>
                        <th>Estoque no pedido</th>
                        <td>
                            <?= (int)$solicitacaoEdicao['quantidade_estoque'] ?> unidade(s)
                            <small class="cell-muted">(mínimo <?= (int)$solicitacaoEdicao['quantidade_minima'] ?>)</small>
                        </td>
                    </tr>
                    <tr>
                        <th>Prioridade</th>
                        <td>
                            <span class="status <?= solicitacao_classe_prioridade($solicitacaoEdicao['prioridade']) ?>">
                                <?= h($solicitacaoEdicao['prioridade']) ?>
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <th>Observação do almoxarifado</th>
                        <td><?= h($solicitacaoEdicao['observacao'] ?: '—') ?></td>
                    </tr>
                    <tr>
                        <th>Aberta em</th>
                        <td><?= h(data_br($solicitacaoEdicao['criado_em'], true)) ?></td>
                    </tr>
                    <?php if (!empty($solicitacaoEdicao['atendido_por_nome'])): ?>
                        <tr>
                            <th>Encerrada por</th>
                            <td>
                                <?= h($solicitacaoEdicao['atendido_por_nome']) ?>
                                <small class="cell-muted">
                                    <?= h(data_br($solicitacaoEdicao['atendido_em'], true)) ?>
                                </small>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($aberta): ?>
            <form method="POST" class="form-grid">
                <?= csrf_campo() ?>
                <input type="hidden" name="acao" value="atualizar">
                <input type="hidden" name="id" value="<?= (int)$solicitacaoEdicao['id'] ?>">

                <div>
                    <label for="status">Status <span class="obrigatorio">*</span></label>
                    <select id="status" name="status" required>
                        <?php foreach (status_solicitacao() as $statusItem): ?>
                            <option value="<?= h($statusItem) ?>"
                                <?= $solicitacaoEdicao['status'] === $statusItem ? 'selected' : '' ?>>
                                <?= h($statusItem) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="campo-largo">
                    <label for="resposta">Resposta ao solicitante</label>
                    <textarea id="resposta" name="resposta" rows="3"
                              placeholder="Ex.: compra aprovada, previsão de entrega, motivo da recusa..."><?= h($solicitacaoEdicao['resposta'] ?? '') ?></textarea>
                </div>

                <div class="campo-largo">
                    <div class="alerta info" role="status">
                        <span class="alerta-icon"><?= icone('estoque', 18) ?></span>
                        <span>
                            Ao concluir como <strong>Atendida</strong>, o sistema dará entrada automática de
                            <strong><?= (int)$solicitacaoEdicao['quantidade_solicitada'] ?> unidade(s)</strong>
                            no estoque do almoxarifado.
                            <strong>Recusada</strong> e <strong>Cancelada</strong> não alteram o estoque.
                        </span>
                    </div>
                </div>

                <div class="campo-largo form-actions">
                    <button class="botao" type="submit"><?= icone('salvar', 17) ?> Salvar análise</button>
                    <a class="botao botao-ghost" href="solicitacoes.php">Cancelar</a>
                </div>
            </form>
        <?php else: ?>
            <div class="alerta info" role="status">
                <span class="alerta-icon"><?= icone('check', 18) ?></span>
                <span>
                    Solicitação encerrada como <strong><?= h($solicitacaoEdicao['status']) ?></strong>.
                    <?= h($solicitacaoEdicao['resposta'] ?: '') ?>
                </span>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($podeCriar): ?>
    <div class="content-card">
        <div class="card-heading">
            <div>
                <h2>Nova solicitação de reposição</h2>
                <p class="card-sub">
                    Informe o EPI e a quantidade necessária. O gestor recebe o pedido na tela de solicitações.
                </p>
            </div>
        </div>

        <?php if (!$epis): ?>
            <div class="empty-state compact">
                <span class="empty-icon"><?= icone('epis', 24) ?></span>
                <strong>Nenhum EPI cadastrado</strong>
                <p>Cadastre um EPI para poder solicitar reposição.</p>
                <a class="botao botao-sm" href="epis.php">Cadastrar EPI</a>
            </div>
        <?php else: ?>
            <form method="POST" class="form-grid">
                <?= csrf_campo() ?>
                <input type="hidden" name="acao" value="criar">

                <div class="campo-largo">
                    <label for="epi_id">EPI <span class="obrigatorio">*</span></label>
                    <select id="epi_id" name="epi_id" required data-solicitacao-epi>
                        <option value="">Selecione o EPI</option>
                        <?php foreach ($epis as $item): ?>
                            <?php
                            $qtdItem = (int)$item['quantidade'];
                            $minItem = (int)$item['minimo'];
                            $situacao = $qtdItem <= 0 ? 'sem estoque' : ($qtdItem <= $minItem ? 'estoque baixo' : 'normal');
                            ?>
                            <option value="<?= (int)$item['id'] ?>"
                                    data-estoque="<?= $qtdItem ?>"
                                    data-minimo="<?= $minItem ?>"
                                    data-abertas="<?= (int)$item['abertas'] ?>"
                                <?= $epiSelecionado === (int)$item['id'] ? 'selected' : '' ?>
                                <?= (int)$item['abertas'] > 0 ? 'disabled' : '' ?>>
                                <?= h($item['nome']) ?> — <?= $qtdItem ?> un. (mín. <?= $minItem ?>, <?= $situacao ?>)
                                <?= (int)$item['abertas'] > 0 ? ' — já existe solicitação aberta' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="ajuda">Itens com solicitação aberta aparecem desabilitados.</p>
                </div>

                <div>
                    <label for="quantidade">Quantidade <span class="obrigatorio">*</span></label>
                    <input id="quantidade" type="number" name="quantidade" min="1" value="1" required>
                    <p class="ajuda" id="quantidade-sugerida"></p>
                </div>

                <div>
                    <label for="prioridade">Prioridade <span class="obrigatorio">*</span></label>
                    <select id="prioridade" name="prioridade" required>
                        <?php foreach (prioridades_solicitacao() as $prioridadeItem): ?>
                            <option value="<?= h($prioridadeItem) ?>"
                                <?= $prioridadeItem === 'Média' ? 'selected' : '' ?>>
                                <?= h($prioridadeItem) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="campo-largo">
                    <label for="observacao">Observação</label>
                    <input id="observacao" name="observacao" maxlength="500"
                           placeholder="Ex.: uso intenso no setor, previsão de novas entregas...">
                </div>

                <div class="campo-largo form-actions">
                    <button class="botao" type="submit"><?= icone('solicitacoes', 17) ?> Enviar solicitação</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="content-card">
    <div class="card-heading">
        <div>
            <h2>Solicitações registradas</h2>
            <p class="card-sub">Pedidos abertos aparecem primeiro, com os mais urgentes no topo.</p>
        </div>
        <span class="table-count"><?= count($linhas) ?> registro(s)</span>
    </div>

    <form method="GET" class="table-tools" aria-label="Filtros das solicitações">
        <label class="search-box">
            <?= icone('busca', 17) ?>
            <input type="search" name="q" value="<?= h($filtros['q']) ?>"
                   placeholder="Buscar por EPI ou solicitante..."
                   aria-label="Buscar solicitações">
        </label>

        <select class="table-filter" name="status" aria-label="Filtrar por status">
            <option value="">Todos os status</option>
            <?php foreach (status_solicitacao() as $statusItem): ?>
                <option value="<?= h($statusItem) ?>" <?= $filtros['status'] === $statusItem ? 'selected' : '' ?>>
                    <?= h($statusItem) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select class="table-filter" name="prioridade" aria-label="Filtrar por prioridade">
            <option value="">Todas as prioridades</option>
            <?php foreach (prioridades_solicitacao() as $prioridadeItem): ?>
                <option value="<?= h($prioridadeItem) ?>" <?= $filtros['prioridade'] === $prioridadeItem ? 'selected' : '' ?>>
                    <?= h($prioridadeItem) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="botao botao-sec botao-sm"><?= icone('busca', 15) ?> Filtrar</button>
        <a class="botao botao-ghost botao-sm" href="solicitacoes.php">Limpar</a>
    </form>

    <div class="table-wrap">
        <table class="data-table" data-table>
            <thead>
                <tr>
                    <th data-sort="texto">EPI</th>
                    <th data-sort="texto">Solicitante</th>
                    <th data-sort="num">Pedido</th>
                    <th data-sort="num">Estoque</th>
                    <th data-sort="texto">Prioridade</th>
                    <th data-sort="texto">Status</th>
                    <th data-sort="texto">Aberta em</th>
                    <th data-sort="texto">Atendimento</th>
                    <th class="center">Ações</th>
                </tr>
            </thead>

            <tbody>
                <?php if (!$linhas): ?>
                    <tr>
                        <td colspan="9">
                            <div class="empty-state">
                                <span class="empty-icon"><?= icone('solicitacoes', 24) ?></span>
                                <strong>Nenhuma solicitação encontrada</strong>
                                <p>
                                    <?= $podeCriar
                                        ? 'Quando o estoque estiver baixo, envie uma solicitação de reposição.'
                                        : 'O almoxarifado ainda não enviou solicitações de reposição.' ?>
                                </p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($linhas as $solicitacao): ?>
                        <?php
                        $aberta = in_array($solicitacao['status'], ['Aberta', 'Em análise'], true);
                        $propria = (int)($solicitacao['id_solicitante'] ?? 0) === usuario_id();
                        ?>
                        <tr>
                            <td>
                                <div class="cell-user">
                                    <span class="avatar avatar-azul"><?= icone('epis', 16) ?></span>
                                    <span>
                                        <strong><?= h($solicitacao['epi']) ?></strong>
                                        <small>CA <?= h($solicitacao['ca'] ?: '—') ?></small>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <strong><?= h($solicitacao['solicitante_nome']) ?></strong>
                                <small class="cell-muted">
                                    <?= h($solicitacao['solicitante_perfil']) ?>
                                </small>
                            </td>
                            <td class="num">
                                <strong><?= (int)$solicitacao['quantidade_solicitada'] ?> un.</strong>
                            </td>
                            <td class="num">
                                <?= (int)$solicitacao['estoque_atual'] ?> un.
                                <small class="cell-muted">
                                    no pedido: <?= (int)$solicitacao['quantidade_estoque'] ?>
                                </small>
                            </td>
                            <td>
                                <span class="status <?= solicitacao_classe_prioridade($solicitacao['prioridade']) ?>">
                                    <?= h($solicitacao['prioridade']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="status <?= solicitacao_classe_status($solicitacao['status']) ?>">
                                    <?= h($solicitacao['status']) ?>
                                </span>
                            </td>
                            <td><?= h(data_br($solicitacao['criado_em'], true)) ?></td>
                            <td>
                                <?php if (!empty($solicitacao['atendido_por_nome'])): ?>
                                    <strong><?= h($solicitacao['atendido_por_nome']) ?></strong>
                                    <small class="cell-muted">
                                        <?= h(data_br($solicitacao['atendido_em'], true)) ?>
                                    </small>
                                <?php else: ?>
                                    <span class="cell-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="acoes">
                                    <?php if ($podeGerir): ?>
                                        <a class="botao botao-sec botao-sm"
                                           href="solicitacoes.php?id=<?= (int)$solicitacao['id'] ?>#analisar">
                                            <?= icone($aberta ? 'editar' : 'olho', 15) ?>
                                            <?= $aberta ? 'Analisar' : 'Ver' ?>
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($aberta && ($propria || $podeGerir)): ?>
                                        <form method="POST" data-confirm="Cancelar a solicitação #<?= (int)$solicitacao['id'] ?>?">
                                            <?= csrf_campo() ?>
                                            <input type="hidden" name="acao" value="cancelar">
                                            <input type="hidden" name="id" value="<?= (int)$solicitacao['id'] ?>">
                                            <button type="submit" class="botao botao-perigo botao-sm">
                                                <?= icone('x', 15) ?> Cancelar
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <p class="ajuda" style="margin-top:12px">
        São exibidos os 300 registros mais recentes. Ao atender um pedido, marque a opção de entrada
        automática para atualizar o estoque.
    </p>
</div>

<script>
(function () {
    var select = document.querySelector('[data-solicitacao-epi]');
    var campo = document.getElementById('quantidade');
    var dica = document.getElementById('quantidade-sugerida');
    var prioridade = document.getElementById('prioridade');

    if (!select || !campo) return;

    function atualizar() {
        var opt = select.options[select.selectedIndex];
        if (!opt || !opt.value) {
            if (dica) dica.textContent = '';
            return;
        }

        var estoque = parseInt(opt.getAttribute('data-estoque') || '0', 10);
        var minimo = parseInt(opt.getAttribute('data-minimo') || '0', 10);
        var sugestao = Math.max(minimo - estoque, 1);

        campo.value = sugestao;

        if (dica) {
            dica.textContent = 'Sugestão: ' + sugestao + ' unidade(s) para atingir o mínimo de ' + minimo + '.';
        }

        if (prioridade) {
            if (estoque <= 0) {
                prioridade.value = 'Urgente';
            } else if (estoque <= (minimo / 2)) {
                prioridade.value = 'Alta';
            } else {
                prioridade.value = 'Média';
            }
        }
    }

    select.addEventListener('change', atualizar);
    atualizar();
})();
</script>

<?php rodape(); ?>
