/**
 * EpiSafe — assistente de suporte rápido.
 *
 * Painel flutuante com respostas prontas e atalhos para as páginas que o
 * perfil do usuário pode acessar. Não substitui a página de Suporte.
 */
(function () {
    'use strict';

    var botao = document.getElementById('suporte-bot-btn');
    var painel = document.getElementById('suporte-bot-painel');
    var fechar = document.getElementById('suporte-bot-fechar');
    var log = document.getElementById('suporte-bot-log');
    var form = document.getElementById('suporte-bot-form');
    var input = document.getElementById('suporte-bot-input');

    if (!botao || !painel || !log) {
        return;
    }

    function abrir() {
        painel.hidden = false;
        botao.setAttribute('aria-expanded', 'true');
        if (input) {
            window.setTimeout(function () { input.focus(); }, 30);
        }
    }

    function fecharPainel() {
        painel.hidden = true;
        botao.setAttribute('aria-expanded', 'false');
        botao.focus();
    }

    botao.addEventListener('click', function () {
        if (painel.hidden) {
            abrir();
        } else {
            fecharPainel();
        }
    });

    if (fechar) {
        fechar.addEventListener('click', fecharPainel);
    }

    document.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape' && !painel.hidden) {
            fecharPainel();
        }
    });

    if (form && input) {
        form.addEventListener('submit', function (evento) {
            evento.preventDefault();
            var texto = input.value.trim();
            if (!texto) {
                return;
            }
            input.value = '';
            enviar(texto);
            input.focus();
        });
    }

    painel.querySelectorAll('[data-bot-pergunta]').forEach(function (item) {
        item.addEventListener('click', function () {
            enviar(item.getAttribute('data-bot-pergunta') || '');
            if (input) {
                input.focus();
            }
        });
    });

    function enviar(texto) {
        if (!texto) {
            return;
        }

        adicionar(texto, 'voce');

        var resposta = responder(texto);
        var mensagem = adicionar(resposta.texto, 'bot');

        (resposta.acoes || []).forEach(function (acao) {
            var link = document.createElement('a');
            link.href = acao.href;
            link.textContent = acao.rotulo;
            mensagem.appendChild(link);
        });
    }

    function adicionar(texto, quem) {
        var item = document.createElement('div');
        item.className = 'suporte-bot-msg ' + (quem === 'voce' ? 'voce' : 'bot');

        var rotulo = document.createElement('strong');
        rotulo.textContent = quem === 'voce' ? 'Você' : 'Assistente';

        var corpo = document.createElement('span');
        corpo.textContent = texto;

        item.appendChild(rotulo);
        item.appendChild(corpo);
        log.appendChild(item);
        log.scrollTop = log.scrollHeight;

        return item;
    }

    function normalizar(texto) {
        var valor = String(texto || '').toLowerCase();
        return valor.normalize
            ? valor.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            : valor;
    }

    function tem(texto, termos) {
        return termos.some(function (termo) {
            return texto.indexOf(termo) !== -1;
        });
    }

    function paginaAtual() {
        var titulo = document.querySelector('main h1');
        return titulo ? titulo.textContent.trim() : document.title;
    }

    function linkPara(arquivo, rotulo) {
        var caminho = arquivo.split('?')[0];
        if (location.pathname.indexOf(caminho) !== -1) {
            return null;
        }

        var existe = document.querySelector('a[href="' + arquivo + '"]');
        if (!existe) {
            return null;
        }

        return { href: arquivo, rotulo: rotulo };
    }

    function juntar(acoes) {
        return acoes.filter(function (acao) { return acao !== null; });
    }

    function responder(texto) {
        var pergunta = normalizar(texto);
        var acoes = [];

        if (tem(pergunta, ['solicit', 'reposic', 'reposição', 'repor', 'comprar', 'compra', 'falta',
                           'acabou', 'zerado', 'estoque baixo'])) {
            acoes = juntar([
                linkPara('solicitacoes.php', 'Abrir solicitações'),
                linkPara('estoque.php', 'Ver estoque')
            ]);
            return {
                texto: 'Na tela de Solicitações você registra a necessidade de reposição de um EPI. '
                    + 'O almoxarifado informa o item, a quantidade e a prioridade; o gestor recebe '
                    + 'o pedido e atualiza o status (Em análise, Atendida ou Recusada). '
                    + 'Itens zerados ou no estoque mínimo aparecem primeiro.',
                acoes: acoes
            };
        }

        if (tem(pergunta, ['historico', 'histórico', 'auditoria', 'quem fez', 'quem alterou',
                           'registro de acoes', 'registro de ações'])) {
            acoes = juntar([linkPara('historico.php', 'Abrir histórico')]);
            return {
                texto: 'O Histórico de ações mostra quem adicionou, atualizou ou excluiu registros '
                    + 'no sistema, com nome, e-mail, perfil, data/hora e descrição da ação. '
                    + 'Está disponível para administradores e gestores.',
                acoes: acoes
            };
        }

        if (tem(pergunta, ['entrega', 'entregar'])) {
            acoes = juntar([linkPara('entregas.php', 'Abrir entregas')]);
            return {
                texto: 'Em Entregas você seleciona o funcionário, o EPI, a quantidade e a data. '
                    + 'O sistema baixa o estoque automaticamente ao salvar.',
                acoes: acoes
            };
        }

        if (tem(pergunta, ['devoluc', 'devolver'])) {
            acoes = juntar([linkPara('devolucoes.php', 'Abrir devoluções')]);
            return {
                texto: 'Em Devoluções informe a entrega original, a quantidade e o estado do EPI. '
                    + 'Equipamentos em bom estado voltam ao estoque.',
                acoes: acoes
            };
        }

        if (tem(pergunta, ['estoque', 'quantidade', 'minimo', 'mínimo', 'movimentac', 'entrada', 'saida'])) {
            acoes = juntar([
                linkPara('estoque.php', 'Abrir estoque'),
                linkPara('solicitacoes.php', 'Solicitações')
            ]);
            return {
                texto: 'Em Estoque você consulta as quantidades, o mínimo de cada EPI e registra '
                    + 'entradas ou saídas manuais. Quando o saldo fica no mínimo ou abaixo, '
                    + 'use Solicitações para pedir a reposição.',
                acoes: acoes
            };
        }

        if (tem(pergunta, ['epi', 'equipamento', 'cadastr', 'validade', 'ca'])) {
            acoes = juntar([
                linkPara('epis.php', 'Abrir EPIs'),
                linkPara('validade.php', 'Validade dos CAs')
            ]);
            return {
                texto: 'Em EPIs você cadastra o equipamento, o CA e a validade. Em Validade dos CAs '
                    + 'acompanha os certificados vencidos ou próximos do vencimento.',
                acoes: acoes
            };
        }

        if (tem(pergunta, ['relatorio', 'relatório', 'grafico', 'gráfico', 'indicador', 'imprimir'])) {
            acoes = juntar([linkPara('relatorios.php', 'Abrir relatórios')]);
            return {
                texto: 'Relatórios reúne gráficos e indicadores de entregas, devoluções, estoque e '
                    + 'validade. Use o botão de impressão no topo para imprimir ou salvar em PDF.',
                acoes: acoes
            };
        }

        if (tem(pergunta, ['funcionari', 'colaborador'])) {
            acoes = juntar([linkPara('funcionarios.php', 'Abrir funcionários')]);
            return {
                texto: 'Em Funcionários ficam as pessoas que recebem EPIs. O cadastro é restrito ao '
                    + 'administrador.',
                acoes: acoes
            };
        }

        if (tem(pergunta, ['usuario', 'usuário', 'perfil', 'senha', 'meus dados'])) {
            acoes = juntar([
                linkPara('perfil.php', 'Abrir meu perfil'),
                linkPara('usuarios.php', 'Gerenciar usuários')
            ]);
            return {
                texto: 'Em Meu perfil você atualiza seus dados e troca a senha. A gestão de contas e '
                    + 'permissões fica em Usuários, disponível para administradores.',
                acoes: acoes
            };
        }

        if (tem(pergunta, ['acessibilidade', 'contraste', 'zoom', 'texto', 'fonte',
                           'voz', 'ler', 'leitura', 'atalho', 'teclado'])) {
            return {
                texto: 'O botão Acessibilidade fica no canto inferior direito. Nele você aumenta o '
                    + 'texto (A-/A+), ativa alto contraste, sublinha links, reduz animações e usa a '
                    + 'leitura em voz alta. Atalhos: Alt+A abre o painel e Alt+L lê ou para a leitura.',
                acoes: []
            };
        }

        if (tem(pergunta, ['entrar', 'login', 'acessar', 'acesso', 'bloquead', 'sair'])) {
            acoes = juntar([linkPara('index.php', 'Ir para o login')]);
            return {
                texto: 'Para entrar, informe e-mail e senha na tela inicial. Se a conta estiver '
                    + 'bloqueada ou a senha tiver sido esquecida, peça ao administrador para '
                    + 'redefinir o acesso. Para sair, use o menu do usuário no topo.',
                acoes: acoes
            };
        }

        if (tem(pergunta, ['suporte', 'ajuda', 'duvida', 'dúvida', 'problema', 'contato', 'humano'])) {
            acoes = juntar([linkPara('suporte.php', 'Abrir suporte')]);
            return {
                texto: 'A página de Suporte traz e-mail, telefone, horário de atendimento e perguntas '
                    + 'frequentes. Ao abrir um chamado, informe seu nome, perfil e a página onde '
                    + 'aconteceu o problema.',
                acoes: acoes
            };
        }

        if (tem(pergunta, ['menu', 'navegar', 'pagina', 'página', 'onde estou'])) {
            return {
                texto: 'Você está em ' + paginaAtual() + '. Use o menu lateral para acessar as páginas '
                    + 'do seu perfil. O botão de menu aparece no topo em telas pequenas.',
                acoes: []
            };
        }

        return {
            texto: 'Posso ajudar com: solicitações de reposição, histórico de ações, estoque, '
                + 'entregas, devoluções, EPIs, relatórios, perfil, acessibilidade e acesso ao sistema. '
                + 'Escolha uma sugestão ou escreva sua dúvida com outras palavras.',
            acoes: []
        };
    }
})();
