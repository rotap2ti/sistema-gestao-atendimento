# Checklist de validação em WordPress real (0.16.0)

Os testes automatizados rodaram com stubs do WordPress sobre MariaDB. Os itens abaixo ainda precisam ser conferidos num ambiente real (use um site de homologação).

## Instalação
1. Requisitos: WordPress 6.0+ (spec pede 7+), PHP 8.2+, MySQL 8 ou MariaDB. Envie a pasta para `wp-content/plugins/` e ative.
2. Confirme as 19 tabelas `wp_rpsga_*` (schema 1.9.0) e os papéis/capabilities no menu "Atendimento".
3. Ative `WP_DEBUG` e `WP_DEBUG_LOG`: nenhum aviso/erro deve aparecer ao navegar por todos os menus.
4. Desativar o plugin mantém os dados; excluir pelo WordPress NÃO apaga tabelas (só com a opção explícita de remoção total).

## Fluxo principal
- Criar unidade → departamento → guichê → categoria → atendente (escopo restrito).
- Emitir senha (painel, totem `[rpsga_totem]`, consulta `[rpsga_consulta_senha]`).
- Atendente `[rpsga_atendente]`: chamar, rechamar, iniciar, finalizar, transferir, ausência; com 2+ guichês simultâneos.
- Painel `[rpsga_painel]` em TV: chamada, som/voz, mídia da Biblioteca de Mídia, reconexão após queda de rede.
- Dashboard `[rpsga_dashboard]`, relatórios e exportações CSV/Excel/PDF (conferir que não saem dados pessoais desnecessários).
- Testar em Elementor e Gutenberg (shortcode em bloco/widget) e com cache de página ativo (as rotas REST não podem ser cacheadas).

## Itens que dependem de ambiente
- **Tempo real:** o servidor WebSocket opcional (`npm`, `ws-server.js`) atrás de proxy HTTPS; sem ele o painel usa polling.
- **WP-Cron:** em hospedagem com cron desativado, agende `wp-cron.php` no cron do servidor (manutenção diária, Telegram, backups).
- **Telegram:** token do @BotFather, HTTPS válido, "Registrar webhook" e teste `/start` com uma senha do dia.
- **Impressora térmica:** ESC/POS direto exige Chrome/Edge em HTTPS e WebSerial/WebUSB; testar 58 e 80 mm, charset (ASCII/CP860/CP858), corte e QR. Sem impressora, o modo navegador continua funcionando.
- **Backup/restauração:** criar, baixar, restaurar em site de teste (mesmo schema) e conferir que auditoria e segredos atuais são preservados.
- **Permissões:** com usuário restrito a uma unidade, tentar acessar por URL direta dados de outra unidade (deve ser negado e auditado).
- **Desempenho:** emitir/chamar com carga real; ajustar índices se necessário.

## Limites conhecidos
- Sem agendamento público pelo cliente e sem agendamentos nos relatórios exportáveis.
- Com envelhecimento nas regras de fila, a posição exibida é estimada.

## Etapa 10 (associados, Telegram, alerta)
- Instalar `longman/telegram-bot` em `wp-content/plugins/vendor` e conferir a linha de status em Configurações → Telegram. **A biblioteca real não pôde ser instalada nos testes**: validar `Request::send`, `setWebhook` e `deleteMessage` com ela.
- Cadastrar associados; testar duplicidade de nº/CPF/telefone/Telegram; conferir que o banco não mostra CPF em claro.
- No bot: `/vincular`, `/checkin` (escolhas por botão), `/nome`, aviso de chamada; trocar de aparelho avisa o antigo.
- Atendente: "Meu Telegram" → `/atendente CODIGO` → `/guiche`, `/chamar`… com usuário restrito a uma unidade (não deve operar guichê de outra).
- Totem: "Sou associado", CPF errado repetido (bloqueio por IP), emissão com e sem preferência de nome.
- Painel: ouvir a campainha em cada estilo no volume real do ambiente; checar o piscar de tela e a voz feminina depois do alerta.
