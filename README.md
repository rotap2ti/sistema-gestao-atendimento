# Sistema de Gestão de Atendimento (RPSGA)

Plugin WordPress para gestão de atendimento presencial: emissão de senhas, filas, guichês, totem de autoatendimento, painel eletrônico de chamadas (com voz e alerta sonoro), agendamentos, cadastro de associados, atendimento pelo Telegram, relatórios, auditoria e recursos de LGPD.

- **Versão:** 0.16.0 (schema do banco 1.9.0)
- **Requisitos:** WordPress 6.0+ (alvo do projeto: 7+), PHP 8.2+, MySQL 8 ou MariaDB
- **Licença:** GPLv2 ou posterior
- **Idioma:** português do Brasil (textos prontos para tradução, text domain `rpsga`)

> **Status dos testes.** Todos os testes automatizados rodaram com simulações do WordPress sobre um banco MariaDB de teste. O plugin **ainda não foi validado em um WordPress real, na API real do Telegram, com a biblioteca `longman/telegram-bot` real nem em impressora térmica real**. Use `docs/CHECKLIST_VALIDACAO.md` antes de ir para produção.

---

## Sumário

1. [Recursos](#recursos)
2. [Instalação](#instalação)
3. [Primeiros passos](#primeiros-passos)
4. [Shortcodes](#shortcodes)
5. [Menus e permissões](#menus-e-permissões)
6. [Filas e regras de chamada](#filas-e-regras-de-chamada)
7. [Totem de autoatendimento](#totem-de-autoatendimento)
8. [Painel eletrônico, voz e alerta sonoro](#painel-eletrônico-voz-e-alerta-sonoro)
9. [Associados](#associados)
10. [Telegram](#telegram)
11. [Agendamentos](#agendamentos)
12. [Impressão térmica](#impressão-térmica)
13. [Relatórios, auditoria e dashboard](#relatórios-auditoria-e-dashboard)
14. [Segurança e LGPD](#segurança-e-lgpd)
15. [Backup, desativação e desinstalação](#backup-desativação-e-desinstalação)
16. [Tempo real (WebSocket opcional)](#tempo-real-websocket-opcional)
17. [Banco de dados](#banco-de-dados)
18. [API REST](#api-rest)
19. [Ganchos para desenvolvedores](#ganchos-para-desenvolvedores)
20. [Estrutura de arquivos](#estrutura-de-arquivos)
21. [Testes](#testes)
22. [Limitações e pendências](#limitações-e-pendências)
23. [Documentação complementar](#documentação-complementar)

---

## Recursos

| Área | O que faz |
|---|---|
| Cadastros | Unidades, departamentos, guichês, categorias (com prioridade), atendentes e permissões por unidade/departamento |
| Senhas | Emissão pelo totem, pelo admin, por agendamento ou pelo Telegram; numeração por departamento com reinício diário; consulta pública |
| Filas | Ordem por prioridade, FIFO ou proporção N:1, com "envelhecimento" opcional; chamada concorrente segura entre guichês |
| Atendente | Chamar, rechamar, iniciar, finalizar, transferir, ausência, cancelar, anotações — pelo painel web e pelo Telegram |
| Totem | Tela de autoatendimento com teclado na tela, nome opcional, identificação de associado, check-in de agendamento e impressão |
| Painel | Chamada em destaque, vídeos/mídias, histórico, mensagens, voz feminina, campainha e flash de atenção |
| Associados | Cadastro com CPF validado, dados criptografados e unicidade garantida |
| Telegram | Check-in do associado, aviso de chamada, comandos do guichê (via `longman/telegram-bot`) |
| Agendamentos | Horários por departamento, capacidade por faixa, check-in no totem |
| Impressão | Cupom pelo navegador (80 mm) ou ESC/POS direto (WebSerial/WebUSB) |
| Relatórios | Filtros, CSV/Excel/PDF com escopo por permissão e sem dados pessoais desnecessários |
| Auditoria | Registro protegido contra alteração |
| Operação | Backup com verificação de integridade, restauração com cópia de segurança, desinstalação segura |

## Instalação

1. Copie a pasta `sistema-gestao-atendimento` para `wp-content/plugins/` (ou envie o `.zip` em *Plugins → Adicionar novo → Enviar plugin*).
2. Ative o plugin. As tabelas `wp_rpsga_*` são criadas com `dbDelta()` e os papéis/capacidades são registrados.
3. Em *Atendimento → Configurações*, informe os dados da instituição.

### Biblioteca do Telegram (opcional, recomendada)

O Telegram funciona sem dependências, usando o cliente HTTP do WordPress. Para usar a biblioteca `longman/telegram-bot`, instale-a na pasta compartilhada de `vendor` dos plugins:

```bash
cd wp-content/plugins
composer require longman/telegram-bot
```

O plugin procura, nesta ordem, `wp-content/plugins/vendor/autoload.php` e `vendor/autoload.php` dentro do próprio plugin; o caminho pode ser alterado com o filtro `rpsga_telegram_autoload_paths`. O autoload só é carregado se as classes ainda não existirem, para não colidir com outro plugin que use a mesma biblioteca ou o Guzzle (mantenha a mesma versão em todos). A tela de configurações informa se a biblioteca foi encontrada.

### Servidor de tempo real (opcional)

Veja [Tempo real](#tempo-real-websocket-opcional).

## Primeiros passos

1. **Unidades** → crie ao menos uma (somente administrador geral).
2. **Departamentos** → crie os departamentos da unidade (prefixo do código da senha, ex.: `A`).
3. **Categorias** → defina os tipos de atendimento e a prioridade de cada um (ex.: Normal 0, Preferencial 1).
4. **Guichês** → cadastre os guichês e os departamentos que cada um atende.
5. **Atendentes e permissões** → atribua usuários às unidades e aos papéis.
6. **Painéis eletrônicos** → crie um painel, copie o shortcode ou a URL pública e abra na TV.
7. Crie páginas com os shortcodes do totem, do atendente e da consulta.

## Shortcodes

| Shortcode | Uso | Quem acessa |
|---|---|---|
| `[rpsga_totem]` | Totem de autoatendimento | Usuário logado com permissão de emissão (ex.: conta "Totem") |
| `[rpsga_atendente]` | Painel do atendente (chamar, atender, transferir) | Atendentes |
| `[rpsga_painel painel="CHAVE"]` (ou `unidade="ID"` / `departamento="ID"`) | Painel eletrônico de chamadas | Público, por chave do painel |
| `[rpsga_consulta_senha]` | Cliente consulta a posição da senha | Público (com limite de tentativas) |
| `[rpsga_dashboard]` | Indicadores em tempo real | Quem tem permissão de ver o dashboard |

Os scripts e estilos só são carregados nas páginas que usam o shortcode. Compatível com Gutenberg (bloco Shortcode) e Elementor (widget Shortcode).

## Menus e permissões

Menu **Atendimento** no admin:

| Menu | Capacidade |
|---|---|
| Dashboard | `rpsga_view_dashboard` |
| Unidades | `rpsga_manage_all` |
| Departamentos, Guichês, Categorias, Painéis, Mídias, Mensagens | `rpsga_manage_unit` |
| Senhas | `rpsga_issue_ticket` |
| Filas | `rpsga_manage_queue` (editar regras: `rpsga_manage_unit`) |
| Agendamentos | `rpsga_issue_ticket` |
| Associados | `rpsga_manage_queue` (exclusão: `rpsga_manage_all`) |
| Meu Telegram | `rpsga_attend` |
| Atendentes e permissões, Backup e restauração | `rpsga_manage_all` |
| Relatórios | `rpsga_view_reports` |
| Auditoria | `rpsga_view_audit` |
| Configurações | `rpsga_manage_settings` |

O escopo por unidade e departamento vale em todas as telas, nos relatórios, nas exportações e na API: um usuário restrito não vê nem altera dados de outras unidades, mesmo forjando IDs na requisição.

## Filas e regras de chamada

Cada departamento pode ter uma regra própria em *Filas → Editar regras*:

- **Prioridade primeiro** (padrão): maior prioridade, depois a mais antiga.
- **FIFO**: apenas ordem de chegada.
- **Proporção N:1**: a cada N prioritárias chamadas em sequência, a próxima é comum (se houver). O contador é por departamento e reinicia por dia.
- **Envelhecimento (minutos)**: senha esperando além do limite passa à frente.

A regra vale na chamada real, na lista de espera, na posição exibida ao cliente e no aviso "faltam N" do Telegram. Sem regra personalizada, é usado o caminho de chamada original. A chamada trava a linha do guichê e usa `FOR UPDATE SKIP LOCKED`, de modo que vários guichês chamando ao mesmo tempo não repetem senha.

## Totem de autoatendimento

- Escolha de unidade → departamento → categoria, com botões grandes e retorno automático por inatividade.
- **Nome opcional** com teclado na tela (letras, acentos, espaço), aviso de privacidade conforme o que o painel faz com o nome, e botão "Continuar sem nome".
- **Sou associado**: nº de associado + CPF (teclado na tela). O servidor devolve um token de 5 minutos (o CPF não é reenviado). A senha sai com o nome do cadastro, conforme a preferência do associado, e o aviso de chamada vai ao Telegram vinculado. Um associado só pode ter uma senha ativa por dia.
- **Tenho agendamento**: código de 8 caracteres confirma a chegada e emite a senha.
- Impressão do cupom (navegador ou ESC/POS direto).

## Painel eletrônico, voz e alerta sonoro

- Chamada em destaque (senha, guichê, departamento), histórico, vídeos/mídias da Biblioteca de Mídia, faixa de mensagens e tema configurável. Opções por painel herdam as configurações globais.
- **Voz:** usa a síntese de voz do navegador do computador do painel. Opção **Tipo de voz = feminina** (padrão) prefere, nesta ordem: a voz com o nome configurado; a "Google português do Brasil" ou vozes femininas conhecidas (Francisca, Luciana, Maria…); qualquer voz do idioma. Vozes masculinas conhecidas são evitadas. No Chrome costuma existir a voz do Google; em outros navegadores será a melhor voz instalada.
- **Nome falado:** "Atenção! Carla, senha A 0 3 1. Dirija-se ao Guichê 05." Modelo próprio com `{nome}`, `{senha}`, `{guiche}`, `{departamento}`. Falar o nome é independente de exibi-lo; só o primeiro nome sai do servidor.
- **Alerta sonoro de atenção:** campainha "ding-dong" (padrão), três toques, sirene ou bipe; volume e repetições (1–3). A voz começa depois da campainha. Várias chamadas simultâneas tocam uma campainha só e as vozes seguem em ordem.
- **Reforço visual:** a borda da tela pisca a cada chamada (desligável; respeita `prefers-reduced-motion`).
- O navegador exige um toque na página do painel ao abri-lo para liberar o áudio.

## Associados

Cadastro em *Atendimento → Associados*:

| Campo | Regra |
|---|---|
| Nº de associado | Obrigatório, único (letras, números, `. - /`, até 30) |
| Nome completo | Obrigatório. No painel aparece só o primeiro nome, e só se o associado permitir |
| Endereço | Opcional |
| CPF | Obrigatório, único, com validação dos dígitos |
| Telefone | Opcional, único (DDD + número) |
| ID do Telegram | Opcional, único (numérico) |

CPF, endereço, telefone e ID do Telegram são **criptografados** no banco; a unicidade usa um **hash HMAC** (índice `UNIQUE`), que também resiste a cadastros simultâneos. A lista mostra o CPF mascarado; a auditoria registra só o nº de associado e os *nomes* dos campos alterados. É possível desativar, desvincular o Telegram e (somente administrador geral) excluir definitivamente.

> Os dados criptografados dependem das chaves do `wp-config.php`. Ao migrar para um site com chaves diferentes, eles deixam de ser legíveis e precisam ser recadastrados.

## Telegram

Configure em *Configurações → Telegram*: token do bot (@BotFather), usuário do bot e quantidade de avisos antecipados. O endereço do webhook é `POST /wp-json/rpsga/v1/telegram/webhook` (exige HTTPS válido), protegido por segredo no cabeçalho `X-Telegram-Bot-Api-Secret-Token`, com limite de requisições. Use "Registrar webhook" na tela de configurações.

### Cliente (senha pública)

Na consulta de senha, o botão "Receber avisos no Telegram" liga o chat à senha do dia (até 3 chats por senha) e envia "faltam N" e a chamada. `/parar` cancela.

### Associado

| Comando | Função |
|---|---|
| `/vincular NUMERO CPF` | Vincula o Telegram ao cadastro (limite de tentativas; a mensagem com o CPF é apagada) |
| `/checkin` | Escolhe o atendimento por botões e retira a senha |
| `/nome` | Define se o primeiro nome aparece no painel |
| `/minhasenha` | Mostra situação e posição |
| `/desvincular` | Remove o Telegram do cadastro |

O associado **só faz check-in, escolhe exibir o nome e recebe a senha e os avisos**: não cancela nem chama senha. O check-in pelo Telegram é remoto e pode ser desativado em *Configurações → Atendimento*.

### Guichê (atendente)

1. *Atendimento → Meu Telegram → Gerar código* (uso único, 10 minutos).
2. No bot: `/atendente CODIGO`.
3. Comandos: `/guiche`, `/chamar`, `/rechamar`, `/iniciar`, `/finalizar`, `/ausente`, `/atual`, `/fila`, `/sair`.

Os comandos executam **como o usuário do WordPress vinculado**, com as mesmas permissões e escopo do painel web; a auditoria registra o atendente. Quem perde a permissão deixa de operar pelo bot. Apenas conversas privadas são aceitas. O Telegram do atendente deve ser protegido (senha/biometria).

### Privacidade no Telegram

`chat_id` guardado criptografado (com hash para busca), token e segredos nunca gravados em texto puro nem em log, mensagens sem CPF e sem sobrenome, limpeza diária dos vínculos antigos.

## Agendamentos

*Atendimento → Agendamentos*: horário por departamento (intervalo configurável), capacidade por faixa (concorrência segura), código de 8 caracteres, cancelamento, falta e check-in manual. No totem, o cliente digita o código dentro da janela permitida (antecedência e tolerância configuráveis) e a senha sai com a prioridade mínima definida. Agendamentos não confirmados viram "perdidos" na rotina diária.

## Impressão térmica

- **Navegador:** cupom de 80 mm pela impressão do navegador, também disponível como "Reimprimir" no admin.
- **ESC/POS direto:** envia bytes à impressora por **WebSerial** ou **WebUSB** (Chrome/Edge, HTTPS). Larguras 32/42/48 colunas, charsets ASCII/CP860/CP858, corte, QR com o link de consulta, código grande. Sem suporte ou com falha, volta automaticamente ao modo navegador.
- O cupom não leva nome do cliente nem token.

## Relatórios, auditoria e dashboard

- **Relatórios** com filtros por período, unidade, departamento, guichê, atendente, categoria e status; exportação CSV, Excel e PDF respeitando permissões e **sem dados pessoais desnecessários**.
- **Dashboard** `[rpsga_dashboard]` e tela no admin: senhas emitidas, aguardando, em atendimento, tempos médios, por departamento e por atendente.
- **Auditoria** com filtros; os registros não podem ser editados nem apagados pela interface e ficam fora das restaurações de backup.

## Segurança e LGPD

- Nonces e verificação de capacidade em todas as ações; saneamento de entrada, escape de saída e `$wpdb->prepare()` nas consultas.
- Limites de tentativas (`RPSGA_Throttle`) por IP ou por chat: consulta pública, check-in, identificação de associado, vínculo de Telegram.
- Segredos (token do Telegram, segredo do WebSocket e do webhook) criptografados (`enc:v1:`), nunca exibidos nem logados; campo em branco mantém o valor atual.
- Dados pessoais de associados criptografados; exportações e painel expõem o mínimo (primeiro nome e senha).
- Eliminação de dados: exclusão de associado e opção de remoção total na desinstalação (com confirmação explícita).
- Revisão estática feita: toda leitura de `$_GET/$_POST` é saneada; as consultas com variável usam `prepare` ou valores internos validados.

## Backup, desativação e desinstalação

- **Backup** em *Backup e restauração*: arquivo NDJSON compactado com SHA-256, guardado em pasta protegida (`.htaccess` + `index.php`, nome aleatório), com rotina diária e retenção configurável. Download com nonce.
- **Restauração:** valida o arquivo inteiro antes, exige o mesmo schema (`RPSGA_DB_VERSION`), faz um backup de segurança `-pre`, restaura em transação, preserva segredos atuais e a opção de remoção, e nunca toca na auditoria.
- **Desativar** não apaga nada. **Excluir o plugin** não remove tabelas, a menos que o administrador tenha ligado a remoção total e confirmado explicitamente.

## Tempo real (WebSocket opcional)

Sem configuração, o painel consulta o feed por *polling*. Para atualização imediata, rode o serviço opcional `docs/ws-server.js` (Node.js, pacote `ws`) atrás de proxy HTTPS:

```bash
RPSGA_WS_SECRET='mesmo-segredo-das-configuracoes' PORT=8090 node ws-server.js
```

Informe a URL e o segredo em *Configurações*. O aviso enviado pelo WordPress não carrega dado pessoal; o painel consulta o feed ao recebê-lo.

## Banco de dados

Tabelas (prefixo do WordPress + `rpsga_`): `units`, `departments`, `counters`, `categories`, `sequences`, `tickets`, `queues`, `attendances`, `calls`, `panels`, `media`, `messages`, `settings`, `audit`, `telegram_logs`, `telegram_links`, `appointments`, `members`, `member_attendance`. Criadas e atualizadas com `dbDelta()`; a versão do schema fica em `RPSGA_DB_VERSION` (atual: **1.9.0**).

| Schema | Mudança |
|---|---|
| 1.5.0 | `rpsga_appointments` |
| 1.6.0 | `rpsga_queues`: `streak`, `streak_date`, índice único por departamento |
| 1.7.0 | `rpsga_members`; `rpsga_tickets.member_id` |
| 1.8.0 | `rpsga_member_attendance` para presença mensal de associados |
| 1.9.0 | Namespace de tabelas e integrações renomeado de SGA para RPSGA, com migração de dados |

## API REST

Namespace `rpsga/v1` (nonce do WordPress; rotas públicas têm limite de tentativas):

| Rota | Método | Função |
|---|---|---|
| `/totem/options` | GET | Opções do totem |
| `/totem/issue` | POST | Emite senha (aceita `member_token`) |
| `/totem/member` | POST | Identifica associado (nº + CPF) |
| `/totem/checkin` | POST | Check-in por código de agendamento |
| `/attendant/context`, `/attendant/state` | GET | Contexto e estado do atendente |
| `/attendant/{call-next,recall,start,finish,no-show,cancel,transfer,notes}` | POST | Ações do atendimento |
| `/panel/{chave}/config`, `/panel/{chave}/feed` | GET | Configuração e feed do painel (chave de 32 caracteres) |
| `/ticket/lookup` | POST | Consulta pública de senha |
| `/telegram/webhook` | POST | Webhook do bot (segredo no cabeçalho) |

## Ganchos para desenvolvedores

| Filtro | Uso |
|---|---|
| `rpsga_telegram_autoload_paths` | Caminhos do `autoload.php` da biblioteca do Telegram |
| `rpsga_telegram_request` | Intercepta chamadas à Bot API (testes/proxy) |

Constantes: `RPSGA_VERSION`, `RPSGA_DB_VERSION`, `RPSGA_PATH`, `RPSGA_URL`. Classes carregadas pelo autoloader (`RPSGA_Foo_Bar` → `includes/class-foo-bar.php`).

## Estrutura de arquivos

```
sistema-gestao-atendimento/
├── sistema-gestao-atendimento.php   # cabeçalho, constantes, autoloader, ativação
├── uninstall.php                     # desinstalação segura
├── readme.txt                        # formato WordPress.org (changelog)
├── README.md                         # este arquivo
├── includes/                         # classes (banco, filas, atendimento, API, Telegram, associados…)
├── admin/views/                      # telas do admin
├── public/{js,css}/                  # totem, painel, atendente, consulta
├── assets/                           # Bootstrap, sons, imagens
├── templates/                        # painel e dashboard
├── languages/                        # traduções
└── docs/                             # MANUAL, ARQUITETURA, CHECKLIST_VALIDACAO, ws-server.js
```

## Testes

Os testes foram feitos fora do repositório (simulações de WordPress sobre MariaDB, jsdom para o JavaScript, processos paralelos para concorrência). Última rodada, toda aprovada:

| Suíte | Resultado |
|---|---|
| Fluxo principal, painel PHP, telas | 43, 39, 43 |
| Etapa 6 (relatórios/dashboard/consulta) | 72 |
| Segurança: segredos, throttle, escopo, forja | 18, 9, 19, 19 |
| Backup, desinstalação, remoção total | 31, 6, 6 |
| Regras de fila (incl. ordem exibida = ordem chamada) | 25 |
| Telegram, impressão, agendamentos | 38, 22, 34 |
| Nome e voz | 23 |
| Associados, bot, adaptador, totem+associado | 58, 50, 10, 21 |
| Concorrência (cadastro, chamada, agendamento) e backup de associados | 7 |
| JavaScript: painel, totem, WebSocket | 85, 43, 14 |

## Limitações e pendências

- Não validado em WordPress real, na API real do Telegram, com a biblioteca `longman/telegram-bot` real nem em impressora térmica real.
- Check-in remoto pelo Telegram não confirma presença física.
- Quem souber o nº de associado e o CPF de outra pessoa pode vincular o próprio Telegram ao cadastro dela (o aparelho antigo é avisado).
- Com envelhecimento, a posição exibida é uma estimativa.
- A voz depende do navegador e do sistema do painel; a "Google português do Brasil" não é garantida.
- Pendentes: importação de associados por CSV, agendamento público pelo cliente, agendamentos nos relatórios exportáveis.

## Documentação complementar

- [`docs/MANUAL.md`](docs/MANUAL.md) — manual de uso e configuração
- [`docs/ARQUITETURA.md`](docs/ARQUITETURA.md) — decisões de arquitetura por etapa
- [`docs/CHECKLIST_VALIDACAO.md`](docs/CHECKLIST_VALIDACAO.md) — roteiro para validar em ambiente real
- [`readme.txt`](readme.txt) — changelog completo
