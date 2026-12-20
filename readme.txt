=== Sistema de Gestão de Atendimento ===
Contributors: rpsga
Requires at least: 6.0
Requires PHP: 8.2
Stable tag: 0.14.0
License: GPLv2 or later

Gestão de atendimento, senhas, filas, guichês, totens e painéis eletrônicos.

== Description ==
Etapas 1 a 6: núcleo, cadastros, emissão de senhas, filas, totem [rpsga_totem], painel do atendente [rpsga_atendente], painel eletrônico [rpsga_painel], dashboard [rpsga_dashboard], relatórios com exportação (CSV, Excel, PDF), auditoria com filtros e consulta pública de senha [rpsga_consulta_senha].

== Relatórios e dashboard ==
* Gestão de Atendimento > Relatórios: filtros por período, unidade, departamento, atendente, guichê, categoria e situação; indicadores, tempos médios, produtividade, horários de pico e listagem detalhada. Exporta CSV (um por seção), Excel (todas as abas) e PDF. As exportações não incluem nome do atendido nem observações e ficam registradas na Auditoria.
* Espera = emissão até a primeira chamada; duração = início ao fim (somente concluídos). Detalhes na tela, em "Como os números são calculados".
* Dashboard (admin e [rpsga_dashboard]): indicadores do dia com atualização por jQuery AJAX a cada `dashboard_refresh_s` segundos (padrão 2); tabelas e gráficos a cada 5 ciclos. Respeita unidade/departamento do usuário.
* [rpsga_consulta_senha unidade="ID ou slug"]: o cliente informa o código e vê situação, posição e guichê. Só senhas de hoje, sem dado pessoal, com limite de 30 consultas por 5 minutos por IP.
* Limite de exportação: 50.000 senhas (filtro `rpsga_export_max_rows`); o PDF traz no máximo 1.500 linhas detalhadas e avisa quando corta.
* Excel exige a extensão ZIP do PHP (padrão na maioria das hospedagens).

== Painel eletrônico ==
1. Gestão de Atendimento > Painéis eletrônicos: cadastre o painel (unidade e, opcionalmente, departamento).
2. Cada painel tem um endereço próprio (abra em tela cheia na TV) e um shortcode `[rpsga_painel painel="CHAVE"]` ou `[rpsga_painel unidade="1" departamento="1"]`.
3. Vídeos e imagens: Vídeos e mídias (Biblioteca de Mídia). Faixa de mensagens: Mensagens institucionais. Cores, voz e tempos: Configurações.
4. Navegadores só liberam áudio após um clique: na primeira abertura, clique em "Ativar áudio e tela cheia".
5. A chave do painel funciona como senha de acesso ao endereço público; não a divulgue. O painel só mostra senha, guichê, departamento e horário (primeiro nome apenas se habilitado).

== WebSocket (opcional) ==
O painel atualiza por polling (padrão: 2 s). Para atualização instantânea, rode docs/ws-server.js (Node.js + `npm install ws`) com RPSGA_WS_SECRET, e preencha em Configurações > Técnicas: URL do WebSocket (wss://...), URL de publicação (https://.../publish) e o mesmo segredo. Se o servidor cair, os painéis voltam ao polling sozinhos.

== Installation ==
1. Envie a pasta para wp-content/plugins/ ou instale o ZIP em Plugins > Adicionar novo.
2. Ative o plugin.
3. Acesse Gestão de Atendimento > Configurações.

== Changelog ==
= 0.14.0 =
* Associados: novo cadastro (menu Associados) com nº de associado (único, obrigatório), nome completo, endereço, CPF (único, obrigatório, validado), telefone (único, opcional) e ID do Telegram (único, opcional). CPF, endereço, telefone e Telegram ficam criptografados; a unicidade usa hash HMAC com índice UNIQUE. O painel mostra só o primeiro nome (se o associado permitir) e a senha; a lista do admin mascara o CPF; a auditoria nunca grava esses valores. Desativar, desvincular Telegram e excluir (somente administrador geral).
* Telegram com a biblioteca longman/telegram-bot (instalada em wp-content/plugins/vendor, caminho filtrável; sem a biblioteca, o cliente HTTP embutido continua funcionando).
* Associado no Telegram: /vincular (nº + CPF, com limite de tentativas; a mensagem com o CPF é apagada), /checkin (escolhe atendimento e retira a senha), /nome (exibir ou não o primeiro nome no painel), /minhasenha. Recebe o aviso quando a senha é chamada e "faltam N".
* Guichê no Telegram: o atendente gera um código em "Meu Telegram" (uso único, 10 min) e envia /atendente CODIGO; depois /guiche, /chamar, /rechamar, /iniciar, /finalizar, /ausente, /atual, /fila, /sair — mesmas permissões e escopo do painel web, com auditoria em nome do atendente.
* Totem: botão "Sou associado" (nº + CPF em teclado na tela); a senha sai com o nome do cadastro conforme a preferência do associado e o aviso vai ao Telegram vinculado. Um associado só pode ter uma senha ativa por dia.
* Painel: alerta sonoro de atenção (campainha "ding-dong", três toques, sirene ou bipe), volume e repetições configuráveis, com a voz falando depois da campainha e a borda da tela piscando como reforço visual. Várias chamadas no mesmo instante tocam uma campainha só.
* Schema 1.7.0: tabela rpsga_members e coluna rpsga_tickets.member_id. Backups de versões anteriores não restauram.

= 0.13.0 =
* Totem: nova tela "Qual é o seu nome?" com teclado na tela (letras, acentos, espaço, apagar, limpar), opcional ("Continuar sem nome"), com aviso de privacidade conforme o que o painel faz com o nome e retorno automático por inatividade (90 s). O nome é limpo no servidor (só letras, espaço, hífen, apóstrofo e ponto; até 60 caracteres; vira "Nome Próprio" se vier todo em maiúsculas/minúsculas). Padrão para instalações novas: perguntar o nome ligado (em instalações existentes, ative em Configurações → Atendimento).
* Painel: fala o primeiro nome do cliente ("Atenção! Carla, senha A 0 3 1. Dirija-se ao Guichê 05."), com modelo próprio ({nome}, {senha}, {guiche}). Falar o nome é independente de exibi-lo; o nome só sai do servidor para o painel quando uma das duas opções está ligada, e só o primeiro nome.
* Voz feminina: nova opção "Tipo de voz" (padrão feminina). O navegador do painel escolhe, nesta ordem: voz com o nome exato configurado; "Google português do Brasil" e vozes femininas conhecidas (Francisca, Luciana, Maria, etc.); qualquer voz do idioma. Vozes masculinas conhecidas são evitadas. A voz depende do navegador/sistema do computador do painel (use Chrome para ter a voz do Google).
* Sem alteração de schema (1.6.0).

= 0.12.0 =
* Regras avançadas de filas por departamento (Filas → Editar regras, permissão de gerente de unidade): ordem "prioridade primeiro" (padrão), "ordem de chegada (FIFO)" ou "proporção N:1" (a cada N prioritárias, uma comum), com "envelhecimento" opcional (senha esperando além de X minutos passa à frente).
* A regra vale na chamada real (guichê/agente), na lista de espera exibida, na posição da consulta pública e no aviso "faltam N" do Telegram; um teste compara a ordem exibida com a ordem real de chamada.
* Concorrência: o contador da proporção fica em `rpsga_queues` com bloqueio de linha; vários guichês chamando ao mesmo tempo não repetem senha nem quebram a proporção. Sem regra personalizada, o caminho de chamada anterior é usado sem alteração.
* Auditoria (`queue_rules_updated`, antes/depois), nonce, capability e escopo de unidade/departamento.
* Schema 1.6.0: `rpsga_queues` ganha `streak`, `streak_date` e índice único por departamento. Backups do schema 1.5.0 não restauram nesta versão.
* Limites: com envelhecimento ativo, a posição exibida é uma estimativa que muda com o tempo.

= 0.11.0 =
* Senhas agendadas: menu "Agendamentos" para agendar data/horário por unidade, departamento e categoria (intervalo e vagas por horário configuráveis, sem datas passadas, limite de 1 ano). Cada agendamento recebe um código de 8 caracteres.
* Chegada: confirmação no balcão (painel) ou no totem ("Tenho agendamento"), dentro da janela configurável (antecedência e tolerância de atraso); supervisores podem forçar. A confirmação emite a senha real, com prioridade mínima opcional. Corrida entre confirmações é atômica (só uma senha por agendamento).
* Pendentes de dias anteriores viram "não compareceu" na manutenção diária; indicadores do dia (chegaram, faltas, cancelados, chegada média).
* Segurança: escopo de unidade/departamento, nonce e capability em todas as ações, limite por IP para códigos errados no totem, auditoria de todas as mudanças.
* Schema 1.5.0: tabela `rpsga_appointments` (entra no backup/desinstalação). Backups da versão anterior (schema 1.4.0) não restauram nesta.
* Ainda não há agendamento público pelo cliente nem integração dos agendamentos nos relatórios exportáveis.

= 0.10.0 =
* Impressão térmica: modo "ESC/POS direto" no totem (WebSerial/WebUSB, Chrome/Edge em HTTPS) além da janela de impressão do navegador. O servidor gera os bytes (58/80 mm, ASCII/CP860/CP858, corte, QR Code opcional da consulta); o navegador pede a impressora uma vez e depois reconecta sozinho. Se a impressora falhar, o totem avisa e imprime pelo navegador.
* Reimpressão no painel (Senhas → Reimprimir): página 80 mm ou arquivo .bin ESC/POS para agentes locais; respeita escopo de unidade/departamento e é auditada (`ticket_reprinted`).
* O comprovante nunca leva nome do cliente nem token; texto do usuário é filtrado contra comandos ESC/GS.
* Configurações novas (aba Atendimento): modo, largura, caracteres, corte, URL do QR, velocidade serial. Novo tipo de campo "select" com validação.

= 0.9.0 =
* Avisos por Telegram (opcional): a consulta de senha mostra "Receber avisos no Telegram"; o bot avisa quando faltam N senhas (configurável) e quando a senha é chamada ou rechamada. Mensagens só com código, guichê e posição. Webhook protegido por segredo (comparação segura, limite por IP), chat_id criptografado, vínculo só da senha do dia (limpo na manutenção diária), máximo de 3 aparelhos por senha, comando /parar. Envio fora da requisição do atendente (WP-Cron). Botão "Registrar webhook" em Configurações → Técnicas.
* Schema 1.4.0: tabela `rpsga_telegram_links`. Backups feitos na versão anterior (schema 1.3.1) não podem ser restaurados nesta; gere um novo backup após atualizar.
* Consulta pública só inclui `telegram_url` quando o recurso está ativo.

= 0.8.0 =
* Backup e restauração (menu "Backup e restauração", somente administrador geral): arquivo NDJSON compactado com verificação de integridade (SHA-256 e contagens), validado por inteiro antes de restaurar, backup de segurança automático antes de restaurar e restauração em transação (falhou = nada muda). Tokens/segredos não entram no backup e são mantidos na restauração; a auditoria nunca é sobrescrita; um backup nunca liga a remoção de dados na desinstalação.
* Backup automático diário opcional (WP-Cron) com retenção configurável; pasta protegida com nome de arquivo aleatório; download somente por rotina autenticada com nonce; tudo auditado.
* Desinstalação: a opção "remover dados ao desinstalar" agora só liga com a confirmação digitada (REMOVER). Sem a opção, excluir o plugin preserva todos os dados.
* Documentação: docs/MANUAL.md (instalação, perfis, shortcodes, operação, backup, desinstalação, limites conhecidos).

= 0.7.0 =
* Segurança (Etapa 7): usuários restritos a unidade só criam/editam/excluem/bloqueiam registros da própria unidade (departamentos, guichês, painéis, mídias, mensagens); tentativas fora do escopo são negadas e registradas na auditoria (`scope_denied`). Listas e seletores mostram só o permitido.
* Token do Telegram e segredo do WebSocket passam a ser guardados criptografados (libsodium ou AES-256-GCM, chave derivada dos salts do WordPress). A tela de configurações nunca exibe o valor; em branco mantém, "Remover" apaga. Atenção: trocar os salts do wp-config invalida os segredos salvos (digite-os novamente).
* Limite por IP para chaves de painel inválidas (30 em 5 min, depois 429) e limite compartilhado `RPSGA_Throttle` na consulta pública. Usa REMOTE_ADDR; atrás de NAT/proxy o limite vale para o IP visto pelo servidor.
* Auditoria passa a mascarar `panel_key`, tokens e senhas. Registros antigos podem conter a chave de painel (tabela somente inserção).
* HTML de cabeçalho/texto institucional/boas-vindas filtrado também na saída (wp_kses_post).
* Schema 1.3.1: criptografa segredos legados em texto puro.

= 0.6.0 =
* Dashboard completo (cards, rosca de situação, senhas por hora, filas por departamento, atendentes em tempo real) e shortcode [rpsga_dashboard].
* Relatórios com filtros e exportação CSV/Excel/PDF (sem bibliotecas externas); auditoria com filtros e escopo por unidade; consulta pública [rpsga_consulta_senha].
* Escopo por unidade/departamento aplicado em Senhas, Filas, Relatórios, Dashboard e Auditoria; emissão e cancelamento de senha validam o escopo no servidor.
* Schema 1.3.0: attendances.department_id (com preenchimento dos registros antigos), índice (ticket_date, unit_id, status) em rpsga_tickets e (unit_id, created_at) em rpsga_audit.
* Substituído admin/js/dashboard.js e a ação AJAX rpsga_dashboard_stats por assets/js/dashboard.js e rpsga_dashboard_data.

= 0.5.0 =
* Painel eletrônico (layout 15/75/10, relógio, vídeos que pausam/retomam do ponto exato, chamadas em destaque, histórico, faixa de mensagens, voz, polling e WebSocket opcional).
* Cadastros de painéis, vídeos/mídias e mensagens; configuração de voz com taxa decimal.
* Schema 1.2.0: índice (unit_id, called_at) em rpsga_calls (feed do painel de ~47 ms para <1 ms com 300 mil chamadas).

= 0.4.0 =
* Totem e painel do atendente (REST + shortcodes), chamada transacional com SKIP LOCKED, rechamar, iniciar, finalizar, ausência, cancelar e transferir.
* Vínculo usuário-unidade-departamento-guichê (Atendentes e permissões).
* Schema 1.1.0: queue_department_id (fila atual) separado do departamento de origem.

= 0.3.0 =
* Unidades, departamentos, guichês, categorias; emissão transacional de senhas; filas.

= 0.2.0 =
* Núcleo: ativação, schema (15 tabelas), roles/capabilities, configurações, auditoria, dashboard base.
