# Sincronização do rebuild com o legado — 2026-10-05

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
