# Sincronização do rebuild com o legado

## Atualização de 15/10/2026

### Referência da comparação

- Última análise Git registrada: legado `e0fbaa7b06e47581e0e5bcec72c3f0f8a2f15a7d`, de 05/10.
- `git fetch origin` consultou o GitHub. Nova referência: `origin/dev` em **`58b94af3d2e5d48cf70dd232cf70bc054794c51b`**, PR #327, de 14/10.
- Delta completo: **80 arquivos, 1.815 inserções e 769 remoções**. Inclui commits anteriores incorporados por merges; foram comparados os arquivos finais, além do log.
- Rebuild no início: `main` em `599d0e9`. O checkout legado foi preservado em `beaa315d`; as novidades foram lidas diretamente de `origin/dev`.
- Esta referência `58b94af3` substitui `e0fbaa7b` para a próxima comparação. As seções de 05/10 abaixo são histórico.

### Implementação e equivalências conferidas

| Alterações no legado | Resultado no rebuild |
| --- | --- |
| Importar contatos do Xero; completar first/last names ausentes | Novo botão **Import contacts from Xero**, em **Back office → Dealer → Xero contacts**. Importa páginas de 100 contatos ativos e mostra criados, vinculados, atualizados, ignorados e falhas. Identifica pelo ContactID, referências H2O/CINCH ou email com nome compatível; bloqueia identidade ambígua, links conflitantes, arquivados, referências de outro dealer e sincronização incerta. Nomes ausentes derivam de Name. Preserva GDPR, comunicações, custom fields e vínculos existentes. Repetição atualiza o mesmo registro, sem enviar de volta contatos inalterados. |
| **Add to Vehicle(s) & Save** em overheads; debounce e responsividade | Opção **Add overhead to vehicle costs** na criação da invoice. Escolha de veículo por busca limitada, custo, valor ex VAT e VAT por linha. Os valores devem reconciliar em centavos tanto ex VAT quanto incl VAT. Invoice e custos são gravados na mesma transação. VAT fracionário e data da overhead são preservados. Falha desfaz o conjunto; credit notes não recebem novas alocações. |
| Acessórios a partir de peças aplicadas ao veículo | Seção **Accessories** em criar/editar vehicle sale. Lista peças de job cards fechados do veículo, sem warranty partner; usa preço de catálogo ex VAT e VAT retail como defaults. Quantidade, preço e VAT são revisáveis. Rejeita linha duplicada ou de outro veículo/dealer; nome e partId vêm do servidor. Usa o campo existente `sale_accessories`. |
| Acessórios em invoice, email, SIMI e Xero | Acessórios entram no preview, totals, venda e invoice canônica, com quantidade e preço unitário. Linhas da invoice preservam a conta Xero da peça ou o código de parts do dealer. Exportação Xero e email reutilizam esse documento; SIMI inclui quantidade e texto ajustado à largura. Não há nova baixa de estoque, já consumido pelo job card. Crédito usa o snapshot da invoice. |
| Counter parts: créditos e quotes; margem com lineTotal | Dashboard clássico agora abate credit notes e suas quantidades, exclui quotes e calcula as margens de oficina/counter sobre valores das linhas, mantendo o escopo de peças ativas do legado. Dashboard 2.0, P&L e reports já utilizavam os valores gravados e créditos. |
| Merge: transação, vínculos, Xero, autocomplete por nome completo | Transferência transacional, destino principal, herança de Xero e erros visíveis já existiam. Busca foi ampliada para nome completo, empresa, endereço e telefones; limitada a 10 resultados, com debounce e cancelamento de requisições antigas. |
| Parts sale / credit note: headings e links entre documentos | Tipos de documento já eram distintos. Adicionados avisos e links para todos os créditos da invoice e para a invoice de origem do crédito, limitados ao mesmo dealer. |
| Chat: agrupar mensagens e sinalizar aba inativa; reduzir polling | Mensagens consecutivas do mesmo autor em até três minutos são agrupadas visualmente. Nova mensagem sinaliza o título da aba inativa; foco restaura o título. Rebuild mantém Echo/Reverb para atualizações, sem portar os endpoints PHP de polling. Corrigidos estado de erro e respostas atrasadas ao trocar de conversa. |
| Job card: técnico não selecionado e arquivo grande | Regra de atribuir técnico já existia no servidor; agora o erro aparece na consulta. Upload de documentos alinhado ao limite de 40 MB, com validação no navegador e no servidor e mensagem explícita. |
| Busca global inclui leads e navegação por teclado | Já coberto por GlobalSearch: leads, limites por grupo, autorização, ArrowUp/ArrowDown/Enter/Escape, debounce e AbortController. |
| VAT fallback, data duplicada, comparação “previous period” | Fallback percentual em Tax Audit, intervalos de datas e nomenclatura da comparação já estavam cobertos pelos componentes/consultas do rebuild. |
| Atalho vehicle → job card; listagem técnica duplicada; password de novo usuário | Atalho usa ID e escopo do dealer; listagem Vue tem um único loop; password temporário já usa flash. Equivalências mantidas. |
| Modais de email, placeholders duplicados, preços de parts, sticky headings e download de invoices | Fluxos Vue usam estado por componente e callbacks de sucesso/erro; não repetem handlers globais do legado. Preço de edição já vem do registro. Downloads exigem autenticação e dealer. Mudanças literais de jQuery/includes/variáveis globais não são aplicáveis. |
| Remoção de verificações antigas de salesperson | Rebuild mantém normalização compatível do papel histórico para os papéis operacionais atuais, sem remover acesso de usuários importados. |

### Validação

- Suíte PHP completa: **561 testes, 6.410 assertions**, em SQLite em memória; sem usar o MySQL de operação como banco de testes.
- Regressão direcionada inicial: **50 testes, 718 assertions** para dashboard, overheads, venda e Xero. Verificação final do importador após agrupar a leitura dos contatos por página: **18 testes e 220 assertions**; revisão final das margens do dashboard: **6 testes e 105 assertions**.
- Build frontend concluído. Typecheck e Pint conferidos na revisão final.
- MySQL local: consultas novas de acessórios e dashboard executadas por leitura; o snapshot atual não contém vendas com `sale_accessories` preenchido.
- Revisão das telas locais por sessão diagnóstica temporária; overheads verificado em desktop e celular, sem overflow horizontal. Chat conferido no celular com três mensagens simuladas no navegador e dois grupos visuais, sem marcar mensagens reais como lidas. Rotas de Xero contacts e edição de venda responderam HTTP 200. Nenhuma importação Xero, invoice/credit note, envio de email ou mensagem real executada na revisão.
- Não há nova migration ou dependência nesta entrega. Não foi reimportado um dump nem alterados registros de negócio no MySQL. APIs Xero são simuladas nos testes; homologação em organização de teste continua necessária.

## Histórico da sincronização de 05/10/2026

## Baseline Git

- Última análise documentada: `docs/rebuild-next-steps-2026-09-29.md`, legado `dev` em `c12b99cb` (PR #320).
- Após `git fetch origin`, o checkout do legado e `origin/dev` estão em `e0fbaa7b06e47581e0e5bcec72c3f0f8a2f15a7d` (PR #323).
- Delta analisado: `c12b99cb..e0fbaa7b`, incluindo os PRs #321, #322 e #323: 24 arquivos, 1.038 inserções e 366 remoções.
- `origin/main` do legado continua em `7d9cb7ec`, de 2026-09-25. As novidades desta análise estão em `dev`.
- Rebuild antes desta atualização: `main` local em `34b8b846fb6cba443f352e634659e9f0d7a171a8`; `origin/main` em `cf7223841c2e00fcabb3d57ff798e4c3360e811a`.
- Checkout usado: `C:\projects\cinch_git\app.cinch.ie-laravel`. Trabalho e commits somente na `main` local, sem push.

## Alterações implementadas

| Mudança no legado | Atualização no Laravel |
| --- | --- |
| Quotes de venda e serviço | Tipo na criação, filtro na listagem e identificação na consulta. Tipo preservado em edições e novas versões. Linhas novas de venda usam stock/cost/freetype; serviço usa part/cost/freetype. Linhas históricas de outros tipos são preservadas ao editar uma quote existente. |
| Conversão em vehicle sale | Seleção do veículo da quote, salesperson e VAT de venda. Transferência dos valores cotados, add-ons, nota, APR e trade-in. Venda criada em `awaiting invoice`, seguindo o fluxo de aprovação/emissão do rebuild. |
| Depósitos e custos da quote | Depósitos solicitados são exibidos como **não recebidos**, separados das charges. A solicitação na quote não comprova recebimento. Add-ons admitem VAT zero. Editar a venda preserva as solicitações e a ilustração APR transferidas. |
| Trade-in na quote e na venda | Cadastro completo, consulta Motorcheck com integração existente, allowance negativo sem VAT/discount, exibição na quote e no documento. Na conversão, cria o veículo pelo fluxo de trade-in existente, com tipo e purchase VAT escolhidos pelo operador. Validação de estoque impede duplicar um veículo ativo com a mesma matrícula/VIN. |
| Conversão em job card | Linhas part/cost e descontos transferidos; partes usam VAT de serviço. Freetype permanece somente na quote. Matrícula obrigatória no rebuild. Estoque é consumido pelo fluxo posterior do job card. |
| Conversão em parts invoice | Transfere somente as partes, com código/descrições do catálogo, preços e descontos. Emite documento pelo serviço existente e baixa estoque. Freetype/cost permanece somente na quote. |
| Vincular lead ao contato | Busca de contatos ativos do mesmo dealer, vínculo com contato existente ou conversão pelo serviço de leads. Snapshots da quote preservados. |
| Validar quote convertida | Verifica existência, dealer e estado do destino. Uma conversão ativa bloqueia alteração/reconversão. Cancelar venda limpa o vínculo; referências a destinos inválidos não bloqueiam a quote. Links respeitam a permissão de consulta do destino. |
| Nova versão de quote | Copia tipo, trade-in, linhas e anexos para arquivos independentes. Limpa conversão/envio/impressão, incrementa versão sob lock e mantém a original. |
| Créditos de parts com linhas editáveis | Quantidade e preço editáveis até o saldo e preço originais. Impede linhas duplicadas, crédito excedente e crédito entre dealers. Taxas, descontos e descrições são da invoice original. Reposição corresponde à quantidade selecionada. Créditos pelo preço original conservam os centavos da invoice, inclusive o ajuste residual na última devolução. |
| Warranty expiry ausente | Campo destacado com mensagem no formulário de vehicle sale. A data permanece opcional na API do rebuild para aceitar drafts e registros históricos. |

### Equivalências já existentes

- Numeração de invoices: `DealerDocumentNumber` mantém sequência por dealer sob lock e os serviços de emissão calculam o número no servidor.
- Job cards fechados: `SaveJobCard` rejeita alteração de documento fechado; a tela oferece somente ações permitidas. `JobCardData` entrega a porcentagem de VAT armazenada na linha, mesmo sem ID de taxa.
- Quotes: criação já redireciona à consulta; escolha de stock já preenche os detalhes. A nota usa um único campo, sem botão para duplicar uma nota existente.
- Supplier: os formulários Vue mantêm sua seleção por instância; não existe o callback global de criação de supplier que o legado precisou limpar.
- Conversas: autenticação e unread são tratados por middleware Laravel e broadcasts autenticados; o layout não chama o endpoint PHP de polling do legado. Ajustes de `session_start`, includes e mensagens de erro desse endpoint não se aplicam literalmente ao rebuild.

## Validação

- Testes direcionados de conversão, parts e job cards: 26 testes e 232 assertions passaram antes dos últimos ajustes de validação de allowance.
- Suíte PHP completa: **324 testes e 3.070 assertions passaram**. A expectativa antiga de que `accounts` não podia editar quotes foi atualizada para a permissão ampliada deste fluxo; autorização para emitir o destino continua separada.
- `npm run typecheck`, `npm run build`, Pint (28 arquivos PHP) e `git diff --check` passaram.
- MySQL local: confirmação de leitura de que `quotes` contém `type`, `converted_type`, `converted_id`, `trade_in` e `vehicle_extras` contém os campos de road tax/tax class.
- HTTP local: `GET http://localhost:8081/login` e `/@vite/client` responderam 200. Fluxos autenticados não foram verificados visualmente nesta execução.
- Testes automatizados usam SQLite em memória, separados do banco local MySQL.

### Ajuste do ambiente local

A inspeção encontrou `public/hot` apontando para `http://10.62.74.200:8081`, configurado no `.env`; esse endereço não respondeu, embora os assets pelo proxy de `localhost:8081` estivessem disponíveis. Foram ajustados somente `APP_URL`, `DOCKER_APP_HOST` e `VITE_HMR_HOST` do `.env` local para localhost. Os serviços app, Vite, Reverb, queue e scheduler foram recriados sem executar migrations ou reimportar dados. O Vite agora anuncia `http://localhost:8081` e os serviços estão em execução. O `.env` e os artefatos de build continuam fora do Git.

## Dados e próximos passos

O schema/importador dos quatro campos novos de quotes foi preparado no commit anterior `34b8b84`. Não há migration adicional para este delta funcional.

O banco `cinch_legacy` disponível no Docker ainda contém o snapshot anterior aos campos novos e às quotes recentes. Esta atualização cobre código e comportamento; não representa uma importação de dados atuais do legado.

1. Obter um snapshot recente e reimportar em banco descartável; reconciliar `quoteType`, `quoteConvertType`, `quoteConvertId` e `quoteTradeIn`, incluindo referências para sales/job cards/parts invoices.
2. Comparar uma amostra fixa de dealers com o legado: charges, VAT de serviço/retail, allowance, depósitos e créditos parciais, com documentos finais.
3. Validar visualmente os novos formulários com uma sessão autenticada no ambiente local.

Esta análise passa a usar `e0fbaa7b` como baseline para a próxima comparação do legado.

## Primeira entrega das funcionalidades pendentes — 2026-10-05

### Depósitos de contatos

- A consulta do contato agora oferece **Deposit receipts**: registro do valor recebido, nota, código contábil e conta bancária; histórico paginado com total, operador, data e referência/status do Xero.
- Regras conferidas em `plugins/dealer/ajax/contact-deposits/save.php`, `side.php` e `xero.php` do legado. O código contábil padrão vem de `intXeroContactDepositsCode` do dealer.
- O recebimento exige contato ativo, valor positivo com até duas casas decimais e permissão de acesso a contatos. Dealer, operador, data e status são definidos no servidor.
- Reenvios com o mesmo UUID e conteúdo retornam o recibo original; alteração do conteúdo com o mesmo UUID é rejeitada. Lock do dealer e índice único impedem duplicação concorrente.
- A migration `2026_10_05_010000_prepare_contact_deposit_receipts` foi aplicada no MySQL local: nota ampliada para 50 caracteres e UUID opcional para preservar registros importados. O rollback preserva o tamanho da nota.
- Estes registros permanecem separados dos saldos das invoices e dos depósitos solicitados em quotes. A sincronização/envio ao Xero e a alocação de recebimentos a invoices ainda não foram implementados.

### Importação CSV de parts purchases

- Em **Parts purchases → Buy parts**, o operador pode selecionar um CSV, revisar a prévia e adicionar suas linhas à invoice antes de postar.
- Formato compatível com o legado: `Part number,Description,Quantity,Unit price,Extended price`. **Unit price é o preço de venda ex VAT**; o custo unitário da compra é `Extended price / Quantity`.
- Suporte a descrições entre aspas, vírgulas/quebras de linha dentro da descrição, separador vírgula ou ponto e vírgula, BOM UTF-8 e texto Windows-1252. Limites: 2 MB e 250 linhas por compra.
- A prévia não altera o banco. Erros por linha, códigos ativos ambíguos e preços diferentes para o mesmo código impedem aplicação pela interface. Diferenças decorrentes do arredondamento do custo para centavos ficam visíveis.
- VAT da compra e VAT retail/service de novas peças são revisáveis na prévia. As taxas padrão usam os presets do dealer; os fallbacks seguem o legado: 23% retail e 13,5% service.
- Novas peças, alterações do preço de catálogo, documento financeiro, sequência e movimentos de estoque são gravados na transação da compra. Falhas desfazem o conjunto. Uma peça criada entre a prévia e a postagem é reutilizada pelo código do mesmo dealer.
- Credit notes continuam vinculadas à invoice de origem e não aceitam criação de peças nem atualização do preço de catálogo.
- Respostas de erro para requisições que solicitam JSON agora respeitam `expectsJson()`, permitindo exibir erros de upload/validação na prévia.

### Validação desta entrega

- 14 testes novos, 185 assertions: recebimento, reenvio, dados inválidos, contato arquivado, paginação/total, dados históricos do Xero, isolamento por dealer, CSV, arredondamento, permissões e rollback.
- Suíte PHP completa: **338 testes e 3.255 assertions passaram**, em SQLite em memória.
- `npm run typecheck`, `npm run build`, Pint (18 arquivos PHP) e `git diff --check` passaram.
- MySQL local: confirmados `note varchar(50)`, `request_uuid char(36)` e índice único `contact_deposit_receipt_request`. Login HTTP respondeu 200. Não foi feita importação do snapshot nem postagem de documentos de teste no banco local.
- A interface autenticada ainda precisa da validação visual com uma sessão de operador.

### Próximas funcionalidades do legado

1. Xero transacional: recibos de depósitos, invoices, credit notes e pagamentos, com reenvio seguro, estados de sincronização e tratamento de erros.
2. Stock Check: conferência de estoque financiado pelo CSV de chassis do lender.
3. Merge de contatos, incluindo preservação e transferência dos vínculos e dos depósitos.
4. Documentos VRT17 e windscreen, e fluxo de assinatura DocuSign.
5. Cobrança e gestão de planos/cartões pelo Stripe.

A reconciliação com snapshot recente e a comparação visual com o legado continuam necessárias antes da troca de sistema.

## Segunda entrega das funcionalidades pendentes — 2026-10-05

### Stock Check

- Acesso pelo menu **Manage → Stock Check**, para administradores do dealer.
- Conferência por CSV de um ou vários lenders, com aliases dos nomes das stock lists. Chassis/VIN normalizados; estoque considerado: `stock`, `awaiting approval` e `booked`, conforme o legado.
- Prévia distingue correspondências, lender incorreto, veículos ausentes do estoque, estoque sem arquivo de lender e chassis/balances ambíguos. Filtros e exportação CSV da conferência estão disponíveis.
- A atualização de `stocking_balance` exige seleção explícita dos veículos e saldo no CSV. Zero é um saldo válido. Duplicidades conflitantes impedem aplicação; nenhuma linha é selecionada automaticamente.
- Prévia privada por dealer/operador, válida por uma hora. A aplicação verifica mudanças de status, chassis, categoria e saldo, sob transação e lock; um conflito desfaz o lote inteiro. Outros dados do veículo permanecem preservados.
- CSV aceita vírgula/ponto e vírgula, BOM UTF-8, descrições entre aspas e Windows-1252. Limites: 10 arquivos, 2 MB e 5.000 chassis únicos por arquivo. Não há conversão de moeda. Excel de entrada/saída do legado ainda não foi implementado.

### Xero transacional

- Contatos: busca na organização Xero conectada e vínculo de ContactID validado na API, disponível na consulta do contato para administradores.
- Recibos de depósitos: exportação manual como `RECEIVE-OVERPAYMENT`, sem VAT, usando a conta bancária do recibo ou `intXeroContactDepositsBankCode`, e seu código contábil.
- Documentos financeiros: exportação manual de invoices e credit notes **posted**, receivable e payable, pela consulta do documento. Contato vinculado, contas ativas e taxas Xero compatíveis com o VAT são obrigatórios. Valores descontados/arredondados vêm do snapshot emitido, reconciliados antes do envio.
- Consulta manual do status, pagamentos e saldos no Xero. Estes dados ficam no registro de sincronização; não alteram os totais financeiros emitidos no rebuild.
- **Manage → Xero exports** apresenta exportações e tentativas, com links para o documento/contato, erro, ID remoto e verificação de um registro pela API.
- Cada envio conserva payload, organização e chave de idempotência. Timeout ou resposta sem confirmação deixam resultado `unknown`; reenvio nesse estado reutiliza o conteúdo/chave originais. Após cinco minutos, o envio é bloqueado e exige verificação do ID remoto para evitar criar outra cópia. A [janela documentada de idempotência do Xero](https://developer.xero.com/documentation/guides/idempotent-requests/idempotency/) é de seis minutos; o limite local é conservador.
- Erro de validação confirmado permite corrigir contas/taxas e gerar uma nova tentativa. Verificação do registro confere tipo, contato, data, referência, conta bancária ou numeração/moeda, status e totais antes de vincular.
- Refresh tokens permanecem criptografados e sua rotação é serializada. Desconexão ou troca de organização impede envio pela conexão anterior. Autorização e isolamento por dealer são aplicados no servidor.
- Migration `2026_10_05_020000_create_xero_syncs` aplicada no MySQL local: tabelas de exportações/tentativas e índice único por dealer/tipo/origem. Nenhum lançamento foi enviado à conta real do Xero nesta execução.

### Validação desta entrega

- 18 testes novos e 146 assertions: conferência, atualização seletiva e saldo zero, mudanças após prévia, duplicidades, permissões/isolamento; payloads Xero, refresh de tokens, timeout, reenvio, rejeição, verificação e consulta de pagamentos.
- Suíte PHP completa: **356 testes e 3.401 assertions passaram**, com SQLite em memória. Após os ajustes finais de revisão, os 11 testes de Xero foram executados novamente.
- Typecheck, build frontend, Pint e `git diff --check` passaram.
- Confirmadas por leitura as duas novas tabelas e o índice único no MySQL local. Login HTTP respondeu 200. Sem importação de snapshot ou documentos de teste no MySQL local.
- API Xero simulada nos testes; o fluxo com uma organização real e a revisão visual autenticada continuam pendentes.

### Escopo ainda pendente

1. Xero: postagem/alocação de pagamentos e depósitos em invoices, alocação de credit notes, tracking categories e validação em organização de teste. Registros antigos já vinculados ao Xero não são reenviados por este fluxo. Compras de veículos precisam de documento financeiro canônico antes de exportação.
2. Merge de contatos, preservando vínculos e depósitos.
3. VRT17, windscreen e DocuSign.
4. Planos, cartões e cobrança pelo Stripe.
5. Snapshot recente, reconciliação por dealer e validação visual dos fluxos antes da troca de sistema.

## Website Details no veículo — 2026-10-05

- Adicionada a seção **Website Details** ao veículo em current stock e ao registro de estoque apresentado na consulta de vehicle sale, inclusive veículos vendidos.
- Conteúdo conferido em `site/themes/cinch.ie/vehicles/vehicle.php` e `vehicles/api/edit.php` do legado: preço incluindo VAT, margem, histórico de preço atual/anterior/original com datas, derivative, engine CC, body type, fuel type, descrição e features.
- Especificações do website vêm de `vehicle_api`, com fallback para os dados do veículo. Descrição HTML histórica é exibida como texto seguro, mantendo parágrafos e preservando o HTML armazenado quando o operador edita outros campos.
- Edição própria para os dados do anúncio, com catálogo de features do legado e até cinco **Exciting Features** selecionadas entre as features do veículo. IDs numéricos desconhecidos já importados continuam disponíveis e preserváveis. Outros metadados de API, preços de compra e dados de estoque não são alterados por esse formulário.
- **Update Retail Price** altera somente `sticker_price`, sem sobrescrever `inc_vat_price_api`. Mudanças ficam em `vehicle_logs` no formato usado pelo legado/relatórios, com operador, data e valores anterior/novo. Criação e edição pelo formulário completo do veículo também registram esse histórico. Preço inalterado não cria log repetido; zero é válido.
- Histórico usa somente logs do mesmo dealer e do veículo, ordenados por data/ID, conservando as regras do legado para preços não zero e preço original sem evento de criação.
- Margem segue a fórmula de exibição do legado, incluindo os custos por categoria e peças de Internal Work, com fator 1,23. Disponível somente para administradores, super admins e sales managers. É uma informação de consulta e não recalcula invoices emitidas.
- **Portrait PDF** e **Landscape PDF** geram price hanger/showroom display A4, com dealer, preços, especificações e até cinco features. Layout próprio do rebuild; foto e ilustrações de financiamento dos PDFs antigos continuam fora desta entrega. Usa o diretório gravável `storage/framework/cache/mpdf`.
- Edição segue a permissão atual de atualização de veículos e é bloqueada para vendidos/arquivados. Consulta e PDFs são restritos ao dealer no servidor. Validação respeita os limites das colunas importadas, inclusive o JSON de especificações de 400 caracteres.
- Nenhuma migration adicional: campos e tabela de logs já presentes no MySQL local.

### Validação

- 40 testes direcionados passaram (628 assertions) para gestão de veículos, workflow de venda e Website Details. Sete testes novos cobrem dados importados, histórico, preservação de metadados, VAT price separado, preços/features inválidos, margem por função, leitura do vendido, PDFs e isolamento por dealer.
- Suíte completa: **363 testes e 3.575 assertions passaram**, em SQLite em memória. Ajustes finais de validação do JSON e registro do preço pelo formulário completo foram conferidos novamente em 8 testes (182 assertions).
- Typecheck, build, Pint e `git diff --check` passaram. O build inclui a seção nova e o tratamento de datas inválidas nos logs históricos.
- MySQL local: leitura dos campos/tabela existentes e geração de um PDF de um veículo real confirmadas, sem alterar dados de negócio. A interface autenticada ainda precisa de revisão visual pelo operador.

## Uploader — 2026-10-06

- Adicionado **Manage → Uploader**, em `/app/manage/uploader`, com pesquisa por marca/modelo/matrícula/stock number, ordenação, paginação e filtros **All / Advertised / Not Advertised**. Inclui veículos em estoque, aguardando invoice ou aprovação, sem arquivados ou vendidos.
- Edição de anúncio reúne fotos, dados do veículo, localização de chaves, vendedor, opção Advertise, Website Details e financiamento. Valida dealer, chassis duplicado, posição de chave ocupada e limites das colunas; preserva outros metadados importados. Os papéis do Uploader legado podem editar este módulo; o formulário financeiro geral mantém suas próprias permissões. Margem continua limitada a sales manager e administradores.
- Upload múltiplo de JPEG/PNG/WebP (5 MB por arquivo, 20 por envio, 100 por veículo), imagem principal, ordenação por arrastar ou botões e exclusão individual/todas com confirmação. Arquivos novos ficam no storage privado por dealer/veículo e são entregues por rota autenticada. Revisão da lista bloqueia mudanças feitas sobre fotos desatualizadas; falhas de upload limpam os arquivos novos.
- Referências de imagens importadas são preservadas. URLs HTTP(S) são exibidas diretamente, sem download pelo servidor; nomes locais são lidos no disco `legacy_uploads`, dentro de `sys_dealers/{dealer}/cars/{vehicle}`. Remover uma foto importada desassocia a referência no rebuild e preserva o arquivo de origem. Arquivos novos do rebuild são apagados ao remover a foto.
- Imagem principal atualizada também é resolvida na consulta/listagem de estoque e na seleção/consulta de veículos em leads.
- Finance deposit e seleção de APR usam `finance_option_api`. O catálogo APR é global, como no legado. Prestações de 3/4/5 anos seguem `(retail_price - deposit) / 1000 × fator configurado`; entrada não pode superar o preço. Não altera invoices, financiamento da venda ou pagamentos. Website Details reutiliza a mesma gravação e histórico de preço já implementados.
- Nenhuma migration adicional e nenhum envio a serviços externos de publicação. PDFs de windscreen mantêm o escopo documentado na entrega anterior.

### Validação

- Oito testes novos cobrem filtros, funções permitidas, bloqueio de vendidos/arquivados, isolamento por dealer, financiamento, preservação dos dados financeiros, upload/ordenação/exclusão, fotos importadas, limite de fotos e alterações concorrentes.
- Suíte PHP completa: **372 testes e 3.749 assertions passaram**, com SQLite em memória. Ajustes finais de Uploader e leads passaram novamente em **20 testes e 253 assertions**. Typecheck, build frontend, Pint e `git diff --check` passaram.
- MySQL local: listagem e edição conferidas por leitura com usuário/dealer existentes, retornando 233 veículos elegíveis e seis opções de APR, sem alterar registros de negócio.
- Revisão visual autenticada pendente: o navegador integrado abriu `/login` e não apresentou sessão autenticada.
