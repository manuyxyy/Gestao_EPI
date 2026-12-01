<?php
/**
 * Etapa 2 do cadastro: confirmação dos dados (sem código e sem autorização).
 *
 * A conta foi criada como Inativa em cadastro.php. Aqui a pessoa confere os
 * dados informados e confirma para liberar o acesso e entrar no sistema.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/acessibilidade.php';

if (usuario_logado()) {
    redirecionar(pagina_inicial());
}

$pendente = $_SESSION['cadastro_pendente'] ?? null;

if (!is_array($pendente) || empty($pendente['id']) || empty($pendente['email'])) {
    flash('aviso', 'Crie sua conta antes de confirmar o cadastro.');
    redirecionar('cadastro.php');
}

$usuarioId = (int)$pendente['id'];
$email     = mb_strtolower(trim((string)$pendente['email']));
$nomePendente = trim((string)($pendente['nome'] ?? ''));

global $pdo;
$stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ? LIMIT 1");
$stmt->execute([$usuarioId]);
$conta = $stmt->fetch();

if (!$conta || mb_strtolower((string)$conta['email']) !== $email) {
    unset($_SESSION['cadastro_pendente']);
    flash('erro', 'Não foi possível localizar a conta recém-criada. Crie o cadastro novamente.');
    redirecionar('cadastro.php');
}

if (status_ativo($conta['status'] ?? 'Inativo')) {
    unset($_SESSION['cadastro_pendente']);
    flash('sucesso', 'Esta conta já está ativa. Entre no sistema.');
    redirecionar('index.php');
}

$perfil = normalizar_perfil($conta['tipo_acesso'] ?? $conta['funcao'] ?? ($pendente['perfil'] ?? null));
$rotulo = rotulo_perfil($perfil);
$nome   = $nomePendente !== '' ? $nomePendente : (string)$conta['nome'];
$erro   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar()) {
        $erro = 'Sessão expirada. Atualize a página e tente novamente.';
    } else {
        $acao = (string)($_POST['acao'] ?? 'confirmar');

        if ($acao === 'confirmar') {
            $verificar = $pdo->prepare("SELECT * FROM usuarios WHERE id = ? AND status <> 'Ativo' LIMIT 1");
            $verificar->execute([$usuarioId]);
            $liberar = $verificar->fetch();

            if (!$liberar) {
                unset($_SESSION['cadastro_pendente']);
                flash('sucesso', 'Conta já confirmada. Entre no sistema.');
                redirecionar('index.php');
            }

            $ativar = $pdo->prepare("UPDATE usuarios SET status = 'Ativo' WHERE id = ?");
            $ativar->execute([$usuarioId]);
            $liberar['status'] = 'Ativo';

            unset($_SESSION['cadastro_pendente']);
            iniciar_sessao_usuario($liberar);
            flash('sucesso', 'Conta criada com sucesso! Bem-vindo(a) ao EpiSafe.');
            redirecionar(pagina_inicial());
        } elseif ($acao === 'cancelar') {
            $remover = $pdo->prepare("DELETE FROM usuarios WHERE id = ? AND status <> 'Ativo'");
            $remover->execute([$usuarioId]);

            unset($_SESSION['cadastro_pendente']);
            flash('aviso', 'Cadastro cancelado. Nenhuma conta foi ativada.');
            redirecionar('index.php');
        } else {
            $erro = 'Ação desconhecida.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR" class="acess-alto-contraste acess-sem-movimento">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#05070a">
    <link rel="icon" type="image/svg+xml" href="assets/logo-episafe.svg">
    <link rel="apple-touch-icon" href="assets/logo-episafe.svg">
    <meta name="description" content="Confirme os dados para concluir a criação da conta no EpiSafe.">
    <title>Confirmar cadastro | EpiSafe</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@500;600;700&family=Public+Sans:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="index.css">
    <script><?= acessibilidade_script_inicial() ?></script>
    <link rel="stylesheet" href="acessibilidade.css">
    <script src="acessibilidade.js" defer></script>
</head>
<body class="home-body">

<?= ferramentas_acessibilidade() ?>
<a class="skip-link" href="#form-confirmacao">Pular para a confirmação do cadastro</a>

<main class="login-page">
    <div class="login-card cadastro-card">
        <header class="login-head">
            <a class="login-logo" href="index.php" aria-label="EpiSafe — página inicial">
                <span class="login-logo-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3z"/>
                        <path d="M9 12l2 2 4-4"/>
                    </svg>
                </span>
                <span>Epi<span>Safe</span></span>
            </a>
            <h1>Confirmar cadastro</h1>
            <p>Etapa 2 de 2: confira os dados abaixo para ativar sua conta.</p>
        </header>

        <?php foreach (consumir_flashes() as $f): ?>
            <div class="login-alert <?= h($f['tipo'] === 'erro' ? 'error' : ($f['tipo'] === 'sucesso' ? 'success' : 'info')) ?>" role="status">
                <span><?= h($f['mensagem']) ?></span>
            </div>
        <?php endforeach; ?>

        <div class="autorizacao-resumo">
            <dl>
                <dt>Nome</dt>
                <dd><?= h($nome) ?></dd>
                <dt>E-mail</dt>
                <dd><?= h($email) ?></dd>
                <dt>Área</dt>
                <dd><?= h($rotulo) ?></dd>
                <dt>Situação</dt>
                <dd><strong>Aguardando confirmação</strong></dd>
            </dl>
        </div>

        <?php if ($erro !== ''): ?>
            <div class="login-alert error" role="alert">
                <span><?= h($erro) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="cadastro_confirmacao.php" class="login-form cadastro-form" id="form-confirmacao">
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="confirmar">

            <button type="submit" class="btn-login">
                Confirmar e entrar
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M5 12h14"/><path d="M13 6l6 6-6 6"/>
                </svg>
            </button>
        </form>

        <form method="POST" action="cadastro_confirmacao.php" class="login-form" style="margin-top:12px">
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="cancelar">
            <button type="submit" class="btn-login"
                    style="background:#fff;color:#8f241d;border-color:#e3aaa5"
                    data-confirm="Cancelar este cadastro? A conta não será ativada.">
                Cancelar cadastro
            </button>
        </form>

        <p class="login-foot">
            Precisa corrigir seus dados?
            <a class="login-link" href="cadastro.php?perfil=<?= h(mb_strtolower($perfil)) ?>">Voltar ao cadastro</a>
            · <a class="login-link" href="index.php">Entrar</a>
        </p>

        <div class="login-security">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor"
                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
            </svg>
            <span>Conexão protegida · senhas criptografadas</span>
        </div>
    </div>
</main>

<script>
(function () {
    'use strict';
    document.querySelectorAll('[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (evento) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                evento.preventDefault();
            }
        });
    });
})();
</script>
</body>
</html>
