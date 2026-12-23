# Arquitetura — Sistema de Gestão de Atendimento (RPSGA)

## 1. Princípios

- Plugin WordPress nativo; sem aplicação externa.
- Tabelas próprias (`$wpdb->prefix . 'rpsga_*'`), criadas/atualizadas com `dbDelta()`.
- Autenticação nativa do WP; permissões via roles/capabilities próprias (`rpsga_*`).
- Classes com prefixo `RPSGA_`, autoload por mapeamento `RPSGA_Foo_Bar` -> `includes/class-foo-bar.php`.
- Nada de dados fictícios em produção. Os registros iniciais (categorias padrão e configurações) são dados de configuração, não de operação.
- Desativar preserva dados; desinstalar só remove se a opção `rpsga_remove_data_on_uninstall` estiver ativa (confirmação explícita nas Configurações).

## 2. Camadas

| Camada | Classes | Responsabilidade |
|---|---|---|
| Bootstrap | `sistema-gestao-atendimento.php` | Constantes, autoload, requisitos, hooks de ativação |
| Ciclo de vida | `RPSGA_Activator`, `RPSGA_Deactivator` | Requisitos, tabelas, roles, defaults |
| Dados | `RPSGA_Database` | Schema (dbDelta), versionamento, migrações |
| Domínio | `RPSGA_Tickets`, `RPSGA_Queues`, `RPSGA_Attendance`, `RPSGA_Units`, `RPSGA_Departments`, `RPSGA_Counters`, `RPSGA_Panels` | Regras de negócio (Etapas 3–5) |
| Segurança | `RPSGA_Permissions`, `RPSGA_Auth`, `RPSGA_Audit` | Capabilities, escopo por unidade, trilha de auditoria |
| Infra | `RPSGA_Settings`, `RPSGA_Logger`, `RPSGA_Media` | Configuração, logs técnicos, mídia |
| Apresentação | `RPSGA_Admin`, `RPSGA_API`, shortcodes | Admin WP, REST, interfaces públicas |

## 3. Banco de dados (versão 1.0.0)

Tabelas: `rpsga_units`, `rpsga_departments`, `rpsga_counters` (guichês), `rpsga_categories`, `rpsga_tickets`, `rpsga_queues`, `rpsga_attendances`, `rpsga_calls`, `rpsga_panels`, `rpsga_media`, `rpsga_messages`, `rpsga_settings`, `rpsga_audit`, `rpsga_telegram_logs`, e `rpsga_sequences` (contador atômico de numeração, necessária para evitar duplicidade).

Observações:
- Chaves estrangeiras não são declaradas via `dbDelta()` (limitação conhecida e instável); integridade referencial é garantida na camada de domínio e por índices.
- Versão do schema em `rpsga_db_version`; `RPSGA_Database::maybe_upgrade()` roda em `plugins_loaded`.

## 4. Concorrência (a implementar na Etapa 3/4)

- **Emissão de senha:** transação InnoDB; `SELECT ... FOR UPDATE` na linha de `rpsga_sequences` (chave única unidade+departamento+categoria+data), incrementa e insere a senha na mesma transação. `UNIQUE KEY` em `rpsga_tickets` como segunda barreira.
- **Chamada de próxima senha:** transação; `SELECT ... WHERE status='waiting' ORDER BY prioridade, emissão LIMIT 1 FOR UPDATE SKIP LOCKED` (MySQL 8+/MariaDB 10.6+), com fallback para `FOR UPDATE` simples.

## 5. Tempo real

- Preferencial: WebSocket de serviço externo opcional (URL configurável). 
- Fallback: polling via REST (`/wp-json/rpsga/v1/...`) com intervalo configurável; o painel funciona só com polling.
- Endpoint público do painel retorna apenas dados mínimos e nunca dados administrativos.

## 6. Permissões

Capabilities: `rpsga_manage_all`, `rpsga_manage_unit`, `rpsga_manage_queue`, `rpsga_attend`, `rpsga_issue_ticket`, `rpsga_view_dashboard`, `rpsga_view_reports`, `rpsga_view_audit`, `rpsga_manage_settings`.

Perfis: Administrador geral, Administrador de unidade, Gerente, Supervisor, Atendente, Operador de totem, Visualizador. O role `administrator` do WP recebe todas as capabilities.

## 7. Roteiro

1. Planejamento (este documento) ✔
2. Núcleo (bootstrap, banco, permissões, configurações, auditoria, admin base) ✔
3. Unidades, departamentos, guichês, categorias, emissão e filas ✔
4. Atendente, totem, chamadas, transferências ✔
5. Painel eletrônico ✔ (feed público por chave, polling + WebSocket opcional)
6. Dashboard, relatórios, exportações, auditoria com filtros, consulta pública ✔
7. Segurança e testes
8. Entrega

## 8. Painel eletrônico (Etapa 5)

- Página própria em `/?rpsga_panel=CHAVE` (sem cabeçalho/rodapé/CSS do tema), também embutível por `[rpsga_painel]` (iframe em tela cheia).
- Rotas públicas somente-leitura: `GET /wp-json/rpsga/v1/panel/{chave}/config` e `/feed`. A chave aleatória (32 caracteres) é a credencial do painel. Respostas com `Cache-Control: no-store`.
- O feed devolve apenas: id, senha, guichê, departamento, hora e (se habilitado) primeiro nome.
- Tempo real: `RPSGA_Realtime` avisa um servidor WebSocket externo (opcional); o aviso não carrega dados pessoais e o painel consulta o feed ao recebê-lo. Sem WebSocket, polling configurável.
- Índice `unit_time (unit_id, called_at)` em `rpsga_calls` para o feed (schema 1.2.0).

## 9. Relatórios, dashboard e exportações (Etapa 6)

- `RPSGA_Reports` é o único lugar com SQL de indicadores. `normalize_filters()` valida datas (máx. 366 dias), situação e aplica o escopo do usuário (`RPSGA_Auth::effective_unit_ids()` e departamentos restritos); as consultas só aceitam filtros já normalizados. Unidade pedida fora do escopo resulta em conjunto vazio, nunca em "todas".
- Definições: período = data de emissão; espera = emissão até a 1ª chamada; duração = início→fim de atendimentos concluídos; filtro de departamento = fila atual da senha (nível senha) e `attendances.department_id` (nível atendimento); atendente/guichê restringem às senhas que passaram por eles.
- `RPSGA_Dashboard`: `admin-ajax` `rpsga_dashboard_data` com `part=cards` (a cada ciclo) e `part=tables` (a cada 5). Dados entram no DOM por `.text()`. Medido com 300 mil senhas: consultas do dia entre 1 e 20 ms.
- Exportação: `RPSGA_Export` monta tabelas; `RPSGA_Export_Csv` (BOM, `;`, neutraliza `= + - @`), `RPSGA_Export_Xlsx` (ZipArchive, abas em fluxo, texto como `inlineStr`) e `RPSGA_Export_Pdf` (PDF 1.4, Helvetica WinAnsi, cabeçalho repetido por página). Handler `admin-post.php?action=rpsga_report_export` com nonce + `rpsga_view_reports` + registro em auditoria.
- `RPSGA_Lookup`: rota pública `rpsga/v1/ticket/lookup` (só leitura, limite por IP via transient).
- Schema 1.3.0 — ver readme.txt.

## 10. Segurança (Etapa 7)

- `RPSGA_Crud::SCOPE` (self|column|panel|none) + `can_manage/can_view/can_add/scope_options`: toda gravação/ação do CRUD genérico confere o escopo do usuário no servidor (não só na interface); negações geram `scope_denied` na auditoria.
- `RPSGA_Crypto`: segredos com prefixo `enc:v1:`; `RPSGA_Settings` tipo `secret` (nunca ecoado, nunca auditado).
- `RPSGA_Throttle`: janela fixa por IP (REMOTE_ADDR) via transients; usado na consulta de senha e em chaves de painel inválidas.
- Rotas REST públicas: apenas consulta de senha e feed/config de painel (chave de 32 caracteres, somente leitura). Demais rotas exigem login + capability.

## 11. Backup, restauração e desinstalação (Etapa 8)

- `RPSGA_Backup`: `create(kind)`, `validate(path)`, `restore(path)`, `files()`, `delete()`, `prune()`, `cron()`. Formato NDJSON em ZIP (DEFLATE nível 9): cabeçalho, registros `{"t":tabela,"r":linha}`, rodapé com contagens e SHA-256. A leitura também aceita os formatos JSONL e JSONL.GZ anteriores.
- Restauração exige o mesmo `RPSGA_DB_VERSION`, recusa colunas/tabelas desconhecidas, cria backup `-pre`, executa `DELETE`+`INSERT` em lote dentro de transação (InnoDB) e faz `ROLLBACK` em qualquer erro. Auditoria não é tocada. Segredos e `remove_data_on_uninstall` atuais são preservados.
- Escopos de usuário (`rpsga_units/departments/counters`) entram no backup e são reaplicados só a usuários existentes. Papéis do WordPress não são copiados.
- Pasta: `uploads/rpsga-backups` (filtro `rpsga_backup_dir`) com `index.php`, `.htaccess` e `web.config` de bloqueio, nomes aleatórios e acesso só via `admin-post` (nonce + `rpsga_manage_all`).
- Cron: `rpsga_daily_maintenance` (agendado em `RPSGA_Backup::init()`, removido na desativação).
- Desinstalação: `uninstall.php` só apaga se `remove_data_on_uninstall=1`, que só é aceito com a confirmação digitada.

## 12. Telegram (Etapa 9)

- `RPSGA_Telegram`: webhook `POST rpsga/v1/telegram/webhook` (cabeçalho `X-Telegram-Bot-Api-Secret-Token` = `telegram_webhook_secret`, comparado com `hash_equals`; 30 falhas/5 min por IP → 429). Só processa conversas privadas; comandos `/start <código>` e `/parar`.
- Código do link: `T<id>-<HMAC 12 hex>` (HMAC com `wp_salt`); permite apenas vincular um chat à senha do dia e não revela nada além da consulta pública.
- Tabela `rpsga_telegram_links` (ticket_id, hash do chat, chat_id criptografado, flag de aviso "faltam N"). `rpsga_telegram_logs` registra tipo/estado do envio sem token e com o chat apenas em hash truncado.
- `RPSGA_Attendance::call_next/recall` chamam `RPSGA_Telegram::after_call()`, que agenda `rpsga_telegram_dispatch` (WP-Cron); o envio nunca bloqueia o atendente nem derruba a chamada.
- Rede isolada no método `api()` (filtro `rpsga_telegram_request` para simulação). `register_webhook()` gera o segredo e chama `setWebhook`.

## 13. Impressão (Etapa 9.1)

- `RPSGA_Receipt::build()` é a fonte única do comprovante (sem nome/token). `RPSGA_Escpos::encode()` gera ESC/POS (ESC @, ESC t, GS !, GS ( k, GS V); texto é saneado (controles removidos, transliteração ASCII ou iconv CP860/CP858).
- `totem/issue` devolve o comprovante e, no modo ESC/POS, `escpos` em base64; `totem/options` informa `print_mode` e `serial_baud`. `totem.js` fala com a impressora via WebSerial/WebUSB com fallback ao navegador.
- Reimpressão: `admin-post rpsga_ticket_reprint` (nonce, `rpsga_issue_ticket`, escopo de unidade/departamento, auditoria).

## 14. Agendamentos (Etapa 9.2)

- Tabela `rpsga_appointments` (código único de 8 caracteres sem ambíguos, status scheduled|checked_in|cancelled|no_show, `ticket_id` ao confirmar). `RPSGA_Appointments`: `create` (valida data/intervalo/limite; serializa por departamento com `FOR UPDATE` para respeitar as vagas sob concorrência), `check_in` (janela de chegada; `UPDATE ... WHERE status='scheduled'` reserva atomicamente antes de emitir a senha e reverte se a emissão falhar), `cancel`, `mark_no_show`, `mark_missed` (cron diário) e `stats`.
- `RPSGA_Tickets::issue(..., $priority_floor)` permite prioridade mínima sem tocar a categoria.
- Rotas/handlers: `POST totem/checkin` (limite de 15 falhas/5 min por IP), `admin-post rpsga_appointment_save|rpsga_appointment_action` (nonce, capability `rpsga_manage_queue`/`rpsga_issue_ticket`, escopo de unidade e departamento).

## 15. Regras avançadas de filas (Etapa 9.3)

- `rpsga_queues` (uma linha por departamento, índice único `dept_unique`): `rules` JSON (`mode` priority_first|fifo|ratio, `ratio` 1–10, `aging_minutes` 0–480), `status`, `streak`/`streak_date` (contador da proporção, reinicia a cada dia).
- `RPSGA_Queue_Rules::any_custom()` decide o caminho em `RPSGA_Attendance::call_next`: sem regra ativa, o SQL original (`RPSGA_Queues::ORDER`) permanece intacto; com regra, `pick()` trava as linhas de `rpsga_queues` em ordem crescente de departamento (sem deadlock), ranqueia candidatos por (envelhecida, forçada, prioridade, chegada), trava a vencedora com `FOR UPDATE SKIP LOCKED` e registra o contador na mesma transação.
- `ordered()` simula em PHP a ordem real de chamada e alimenta `RPSGA_Queues::waiting()`, a posição em `RPSGA_Lookup` e `RPSGA_Telegram::notify_ahead` via `ahead_of()`. Teste de propriedade: ordem exibida = ordem chamada em 40 cenários aleatórios.
- Edição: `admin-post rpsga_queue_rules_save` (nonce por departamento, `rpsga_manage_unit`, escopo, auditoria `queue_rules_updated`).

## 16. Associados e Telegram (Etapa 10)

- `rpsga_members`: CPF/endereço/telefone/Telegram cifrados (`RPSGA_Crypto`), unicidade por HMAC (`cpf_hash`, `phone_hash`, `telegram_hash`, UNIQUE; NULL repetido permitido). `rpsga_tickets.member_id` liga a senha ao associado. `RPSGA_Members::authenticate` (nº + CPF, limite por IP ou por chat, mesma mensagem para qualquer falha). Token de totem HMAC de 5 min.
- `RPSGA_Telegram_Lib`: adaptador da biblioteca longman/telegram-bot (autoload compartilhado, fallback HTTP). `RPSGA_Telegram::api()` usa a biblioteca quando disponível.
- `RPSGA_Telegram_Bot`: roteador (somente chats privados; limite por chat; callbacks validados por regex): associado (`/vincular`, `/checkin`, `/nome`, `/minhasenha`) e atendente. `RPSGA_Telegram_Staff`: vínculo por código de uso único (transient com hash) e execução dos comandos COMO o usuário (wp_set_current_user + RPSGA_Auth/RPSGA_Attendance).
- `RPSGA_Throttle` aceita identificador alternativo ao IP (hash do chat).
- Painel: `playAlert()` (Web Audio, estilos e repetições), `announceAll()` (uma campainha por lote, depois as vozes), flash CSS.
