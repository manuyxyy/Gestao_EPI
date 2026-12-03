<?php
/**
 * Assistente de suporte rápido do EpiSafe.
 *
 * É carregado pelo layout nas telas internas. O botão flutuante abre um painel
 * maior que o chat do painel de acessibilidade e responde às dúvidas mais
 * comuns, com atalhos para as páginas permitidas ao perfil.
 */

function bot_suporte(): string
{
    return <<<'HTML'
<button type="button" class="suporte-bot-btn" id="suporte-bot-btn"
        aria-label="Abrir assistente de suporte" aria-expanded="false"
        aria-controls="suporte-bot-painel" title="Assistente de suporte">
    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor"
         stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
        <path d="M21 11.5a8.4 8.4 0 0 1-8.5 8.5 8.8 8.8 0 0 1-3.9-.9L3 21l1.9-5.6a8.4 8.4 0 1 1 16.1-3.9z"/>
        <path d="M8 10h.01M12 10h.01M16 10h.01"/>
    </svg>
    <span class="suporte-bot-btn-texto">Suporte</span>
</button>

<section class="suporte-bot-painel" id="suporte-bot-painel"
         role="dialog" aria-labelledby="suporte-bot-titulo" hidden>
    <header class="suporte-bot-head">
        <div>
            <h2 id="suporte-bot-titulo">Assistente de suporte</h2>
            <p>Respostas rápidas e atalhos do EpiSafe.</p>
        </div>
        <button type="button" class="suporte-bot-fechar" id="suporte-bot-fechar"
                aria-label="Fechar assistente de suporte">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false">
                <path d="M18 6 6 18 M6 6l12 12"/>
            </svg>
        </button>
    </header>

    <div class="suporte-bot-log" id="suporte-bot-log" role="log" aria-live="polite"
         aria-relevant="additions">
        <div class="suporte-bot-msg bot">
            <strong>Assistente</strong>
            <span>Olá! Posso ajudar com estoque, solicitações de reposição, entregas, histórico,
                relatórios, acessibilidade e acesso ao sistema.</span>
        </div>
    </div>

    <div class="suporte-bot-sugestoes" role="group" aria-label="Perguntas rápidas">
        <button type="button" data-bot-pergunta="Como solicitar reposição de um EPI?">Solicitar reposição</button>
        <button type="button" data-bot-pergunta="Onde vejo o histórico de ações?">Histórico</button>
        <button type="button" data-bot-pergunta="Como registrar uma entrega?">Entregas</button>
        <button type="button" data-bot-pergunta="Como está o estoque?">Estoque</button>
        <button type="button" data-bot-pergunta="Quero falar com o suporte">Falar com suporte</button>
    </div>

    <form class="suporte-bot-form" id="suporte-bot-form">
        <label class="sr-only" for="suporte-bot-input">Escreva sua pergunta para o assistente</label>
        <input id="suporte-bot-input" type="text" placeholder="Digite sua dúvida..."
               autocomplete="off" maxlength="500">
        <button type="submit" aria-label="Enviar pergunta">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                <path d="M22 2 11 13 M22 2l-7 20-4-9-9-4 20-7z"/>
            </svg>
        </button>
    </form>

    <footer class="suporte-bot-footer">
        Precisa de atendimento humano? <a href="suporte.php">Abrir a página de Suporte</a>
    </footer>
</section>
HTML;
}
