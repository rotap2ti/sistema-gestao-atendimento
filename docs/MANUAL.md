# Sistema de Gestão de Atendimento (RPSGA) — Manual

## Requisitos
WordPress 7+, PHP 8.2+, MySQL 8 ou MariaDB (InnoDB). Extensões: json, mbstring; recomendadas: sodium ou openssl (segredos), zlib (backup compactado), zip (exportação XLSX).

## Instalação
1. Envie a pasta `sistema-gestao-atendimento` para `wp-content/plugins` (ou instale o ZIP) e ative.
2. A ativação cria as tabelas `wp_rpsga_*`, perfis e configurações padrão.
3. Em **Gestão de Atendimento**: cadastre Unidades → Departamentos (prefixo da senha) → Guichês → Painéis.
4. Em **Atendentes e permissões**, atribua perfil e escopo (unidades/departamentos/guichês) a cada usuário.

## Perfis
Administrador geral (`rpsga_manage_all`), Admin de unidade, Gerente, Supervisor, Atendente, Totem, Visualizador. Usuários restritos só veem e alteram dados das suas unidades; tentativas fora do escopo são negadas e auditadas.

## Shortcodes
`[rpsga_totem]` autoatendimento · `[rpsga_atendente]` painel do atendente · `[rpsga_painel]` painel eletrônico · `[rpsga_consulta_senha]` consulta pública · `[rpsga_dashboard]` dashboard. Também há a página de painel por chave (`?rpsga_panel=CHAVE`) para TVs.

## Operação diária
Emitir senha (totem ou tela Senhas) → atendente chama → inicia → finaliza / não compareceu / transfere (dentro da unidade). O painel mostra as chamadas e toca voz/alerta (o navegador exige um clique inicial para áudio).

## Impressão da senha
- **Navegador (padrão):** abre a janela de impressão; para impressão sem diálogo, abra o totem no Chrome com `--kiosk-printing`.
- **ESC/POS direto:** em Configurações → Atendimento escolha "ESC/POS direto", a largura do papel e os caracteres (ASCII funciona em qualquer impressora; CP860 mostra acentos se a impressora suportar). No totem toque em "Conectar impressora" uma vez (USB ou serial; Chrome/Edge, site em HTTPS); nas vezes seguintes ele reconecta sozinho. Se falhar, imprime pelo navegador.
- **Reimpressão:** Senhas → Reimprimir (página 80 mm). O link com `format=bin` baixa os bytes ESC/POS para um agente local.

## Senhas agendadas
1. Em **Agendamentos**, escolha unidade/departamento, categoria, data, horário e (opcional) nome; ao salvar aparece o código de 8 caracteres para entregar à pessoa.
2. No dia, a pessoa digita o código no totem ("Tenho agendamento") ou a equipe usa "Confirmar chegada". Isso emite a senha normal e a coloca na fila (com a prioridade mínima configurada, se houver).
3. Chegar antes/depois da janela é recusado (configurável); o supervisor pode "forçar". Pendentes de dias anteriores viram "não compareceu" automaticamente.
Configurações: Atendimento → intervalo, vagas por horário, antecedência, tolerância, prioridade, botão no totem.

## Relatórios
Filtros por período, unidade, departamento, categoria, atendente, guichê e situação; exportação CSV, XLSX e PDF (limite de 50.000 linhas; PDF detalhado até 1.500). As exportações não incluem dados pessoais desnecessários.

## Segurança e LGPD
Segredos criptografados; auditoria somente inserção; nome do cliente só é coletado/exibido se habilitado nas configurações; consulta pública limitada por IP; backup contém dados pessoais — proteja e descarte.

## Backup e restauração
Menu **Backup e restauração**: criar, baixar, excluir, restaurar (digitar RESTAURAR). Automático diário opcional em Configurações → Técnicas. Restaurar de grandes volumes pode levar dezenas de segundos (≈30 s para 300 mil senhas nos testes); o host precisa permitir `set_time_limit`. Backup e restauração exigem o mesmo schema do plugin.
Em servidores Nginx, o `.htaccess` da pasta não vale: bloqueie `wp-content/uploads/rpsga-backups` na configuração do servidor (os nomes são aleatórios como proteção adicional).

## Avisos por Telegram (opcional)
1. Crie um bot no @BotFather e informe o token e o usuário do bot em Configurações → Técnicas (o site precisa estar em HTTPS).
2. Clique em "Registrar webhook no Telegram". A situação passa a "ativo".
3. Na consulta de senha, quem tem senha ativa vê "Receber avisos no Telegram". O bot avisa quando faltarem N senhas e quando for chamado. `/parar` cancela.
Os avisos saem pelo WP-Cron: em sites de pouco tráfego configure um cron real do servidor chamando `wp-cron.php` a cada minuto.

## Desativar e desinstalar
Desativar preserva tudo. Excluir o plugin só apaga dados se "Remover todos os dados ao desinstalar" tiver sido ligada com a confirmação REMOVER. Faça um backup antes.

## Limites conhecidos
- Validado com testes automatizados em ambiente simulado; **não foi testado em um WordPress real** (dbDelta, TinyMCE, Biblioteca de Mídia, login no shortcode).
- Limite por IP usa `REMOTE_ADDR` (atrás de proxy/NAT configure o IP real no servidor).
- Trocar os salts do `wp-config.php` invalida os segredos salvos.
- Registros de auditoria anteriores à 0.7.0 podem conter a chave de painel.
- A integração com o Telegram foi testada com a rede simulada; não foi testada com a API real do Telegram.
- A impressão ESC/POS foi testada com impressora simulada (bytes e fluxo do navegador); **não foi testada em impressora térmica real**.
- Agendamentos: criados pela equipe (não há agendamento público pelo cliente); não entram nos relatórios exportáveis.
- Regras avançadas de filas: veja a seção "Regras de fila" abaixo.
- Backups só são restaurados na mesma versão de schema (atual: 1.9.0).


## Regras de fila (por departamento)

Menu **Filas → Editar regras** (exige gerenciar a unidade). Cada departamento tem uma regra:

- **Prioridade primeiro** (padrão): maior prioridade, depois a mais antiga.
- **FIFO**: só ordem de chegada, ignorando prioridade.
- **Proporção N:1**: a cada N senhas prioritárias chamadas em sequência, a próxima é comum (se houver). O contador é por departamento e reinicia a cada dia ou ao salvar a regra.
- **Envelhecimento (minutos)**: senha esperando mais que o limite passa à frente das demais (0 = desligado).

A regra vale para a chamada nos guichês, para a lista de espera, para a posição na consulta pública e para o aviso do Telegram. Desmarcar "ativa" volta ao padrão sem perder a configuração. Guichê que atende vários departamentos escolhe pelo critério (envelhecida, forçada pela proporção, prioridade, chegada). Com envelhecimento, a posição exibida é uma estimativa.


## Nome do cliente no totem e voz do painel

- **Configurações → Atendimento:** "Perguntar o nome no totem". O cliente digita no teclado da tela ou segue sem nome.
- **Configurações → Painel:** "Exibir nome do atendido no painel" mostra o primeiro nome na tela.
- **Configurações → Áudio:** "Falar o primeiro nome do cliente" usa a mensagem "com nome" quando há nome e a mensagem simples quando não há. "Tipo de voz" = Feminina prefere a "Google português do Brasil".
- A voz é do navegador do computador do painel: no Chrome costuma existir "Google português do Brasil" (precisa de internet em alguns sistemas); em outros navegadores/sistemas será a melhor voz feminina instalada. Para fixar uma voz, copie o nome exato dela em "Voz preferida". Clique uma vez na página do painel ao abri-lo (regra do navegador para liberar o áudio).
- Privacidade (LGPD): o nome é opcional, só o primeiro nome vai ao painel, e o totem avisa o cliente. Mantenha a justificativa de uso documentada.


## Associados, Telegram e guichê

### Cadastro (menu Associados)
Campos: nº de associado*, nome completo*, endereço, CPF*, telefone, ID do Telegram (*obrigatórios). Nº, CPF, telefone e Telegram não podem repetir. A busca aceita nome, nº, CPF, telefone ou ID do Telegram. Dados pessoais ficam criptografados (chaves derivadas do `wp-config.php`): ao migrar o site para outro com chaves diferentes, os dados criptografados e os vínculos de Telegram não poderão ser lidos — recadastre-os. Exclusão definitiva só para o administrador geral.

### Instalando a biblioteca do Telegram
```
cd wp-content/plugins
composer require longman/telegram-bot
```
O plugin procura `wp-content/plugins/vendor/autoload.php` (ou `vendor/` dentro do próprio plugin; use o filtro `rpsga_telegram_autoload_paths` para outro caminho). Em Configurações → Telegram aparece se foi encontrada. Se outro plugin já carregou o Guzzle/Longman em versão diferente, use a mesma versão em todos.

### Associado no bot
`/vincular NUMERO CPF` (uma vez) → `/checkin` (escolhe o atendimento e recebe a senha) → aviso quando chamado. `/nome` define se o primeiro nome aparece no painel; `/minhasenha` mostra a posição. O associado só faz check-in: não cancela nem chama senha. Aviso: o check-in pelo Telegram é remoto (não há como confirmar que a pessoa está no local); desative em Configurações → Atendimento se isso não for desejado.

### Atendente no bot
Menu **Meu Telegram** → "Gerar código" → no bot: `/atendente CODIGO`. Depois: `/guiche`, `/chamar`, `/rechamar`, `/iniciar`, `/finalizar`, `/ausente`, `/atual`, `/fila`, `/sair`. Quem perde a permissão de atendimento deixa de operar pelo bot. Proteja o Telegram do atendente com senha/biometria; `/sair` ou "Desvincular" cortam o acesso.

### Totem e alerta sonoro
No totem, "Sou associado" pede nº e CPF (teclado na tela). Em Configurações → Áudio: estilo (campainha, três toques, sirene, bipe), volume, repetições (1–3) e piscar a tela. O navegador exige um toque na página do painel ao abri-lo para liberar o som.
