# Registro histórico: próximos passos do rebuild em 29/09/2026

**Atualização em 14/10/2026:** consulte o [inventário atual e as pendências de homologação/operação](rebuild-hidden-features-audit-2026-10-06.md). DocuSign, SIMI e os demais itens entregues posteriormente estão implementados no escopo documentado. O plano e os estados abaixo registram a análise de setembro; não representam pendências atuais.

Data da verificacao: 2026-09-29.

Atualização posterior: [sincronização do legado em 2026-10-05](rebuild-legacy-sync-2026-10-05.md), com baseline `e0fbaa7b` e implementação dos fluxos de quotes e créditos de parts.

## Baseline verificado

- Legado: `Dmac-Media/app.cinch.ie`, branch `dev`, commit `c12b99cb` (merge do PR #320 em 2026-09-28). O PR #319 tambem entrou em 2026-09-28; os PRs #314, #315, #317 e #318 entraram em 2026-09-25. A branch padrao do GitHub e `main`, atualmente em `7d9cb7ec` (PR #316, 2026-09-25). Os PRs #317 a #320 estao em `dev`, ainda nao em `main`.
- Rebuild: `h2o-dms/h2o-laravel`, `origin/main` em `fad040c` (2026-09-15). O checkout local esta em `5f4fec4`, um commit a frente, com 52 arquivos rastreados modificados e 10 entradas novas. Essas alteracoes locais devem ser revisadas e preservadas antes de qualquer integracao.
- Checkout existente nesta maquina: `C:\projects\cinch_git\app.cinch.ie-laravel`. O caminho `C:\projects\cinch\_git\app.cinch.ie-laravel` informado no pedido nao existe aqui.
- Os estudos em `ROADMAP.md` e `docs/final-rebuild-study-2026-08-05.md` sao anteriores a implementacao atual e nao devem servir como inventario de funcionalidades concluidas.

## Mudancas recentes e estado do Laravel

| Fluxo | Mudanca confirmada no legado | Estado observado no rebuild | Proxima acao |
| --- | --- | --- | --- |
| Cadastro de dealer e VAT | PRs #318 e #320: novas categorias/stock inicial e mais atributos e taxas VAT padrao, inclusive overheads, servico e vinculo a veiculos. | Esta branch cria 11 taxas, uma lista de stock e tres categorias. A importacao em MySQL preservou as taxas dos dealers 11 e 14, e a inicializacao de um dealer novo passou em transacao MySQL revertida. | Repetir a reconciliacao com um snapshot atualizado do legado e confirmar os presets via fluxo HTTP de administracao em MySQL. |
| Dashboard 2.0 e metas | PRs #318 e #319: tolerancia visual de metas, comparacao com periodo anterior/ano anterior, closed pipeline, warranty exposure e ajustes de filtros. | Esta branch concluiu metas, comparacao, agrupamento de closed pipeline pela categoria de fechamento e estimativa de warranty exposure com custos historicos. Os dois novos indicadores possuem testes de agregacao, periodo e isolamento por dealer. | Reconciliar os valores e denominadores com uma amostra fixa do legado em MySQL, inclusive categorias e garantias renovadas para a mesma matricula. |
| Parts e relatorios | PR #320: depreciacao considera quantidade em stock, duas casas decimais e nomes novos para os indicadores. PRs anteriores ajustam VAT de overheads e relatorios fiscais. | `ReportRunner` ja calcula depreciacao; a paridade dos totais e rotulos com o legado ainda precisa de reconciliacao. | Montar casos com stock zero, quantidades maiores que um e periodos de depreciacao; comparar totais de dashboard e relatorio. |
| Quotes | PR #320: linha `freetype` nao exige vinculo com custo. | `SaveQuote` e o formulario Vue ja aceitam `freetype` sem `item_id`. | Tratar como regressao: confirmar salvamento, edicao e documento emitido, sem abrir uma nova implementacao. |
| Warranty e invoices | PR #319: parceiro de warranty pode ser usado sem Xero; ajustes na invoice de job card. | O Laravel possui parceiro de warranty e fechamento de job card; a equivalencia de invoice sem Xero requer verificacao. | Testar emissao para dealer sem Xero e reconciliar destinatario, VAT, linhas e documento final. |
| Integracoes | PR #310 (2026-09-18): DocuSign e envio SIMI no legado. | Nao foi localizada implementacao correspondente em `app`, `routes` ou `resources/js` do rebuild. | Registrar contrato, credenciais, erros e prioridade de release; implementar apos os fluxos financeiros essenciais. |

## Sequencia recomendada

1. **Estabilizar o checkout Laravel.** Revisar as 62 entradas locais, separar trabalho funcional do arquivo temporario `storage/framework/lsp-*.php`, executar testes e typecheck, e registrar um baseline reproduzivel. Nao fazer `reset`, `clean` ou `pull` sobre esse checkout.
2. **Fechar paridade de cadastro e VAT.** Tratar o delta dos PRs #318/#320 primeiro, pois novos dealers e documentos posteriores dependem das taxas e flags iniciais. Aceite: novo dealer com presets equivalentes ao legado; dealers existentes intocados; testes de criacao e importacao.
3. **Reconciliar dashboard e metas.** A comparacao anterior/ano anterior, closed pipeline e warranty exposure estao implementados localmente. Aceite pendente: mesmos valores, filtros e unidades em ambos os sistemas para uma amostra de dealers; nenhuma mistura entre Dashboard 1 e Dashboard 2.
4. **Reconciliar documentos e relatorios.** Validar quote `freetype`, warranty sem Xero, depreciacao de parts e VAT/overheads. Aceite: casos de teste com valores e PDFs/exports comparaveis ao legado.
5. **Planejar integracoes restantes.** Criar tarefas separadas para DocuSign e SIMI com contratos e dependencia de credenciais; confirmar se ambas sao exigidas no primeiro release.

## Validacao de saida

- Baseline local em 2026-09-29: 299 testes PHP e 2.681 assertions passaram. Apos VAT e comparacao do Dashboard 2.0, 303 testes e 2.729 assertions passaram. Apos closed pipeline e warranty exposure, 305 testes e 2.784 assertions passaram; `npm run typecheck`, `npm run build` e `git diff --check` passaram. Com Docker disponivel, o rebuild MySQL concluiu em banco isolado, incluindo as 91 tabelas mapeadas e migracoes; veja [a reconciliacao MySQL](rebuild-mysql-validation-2026-09-29.md). O snapshot do legado e anterior aos PRs recentes, e 123 vendas ficaram sem recálculo financeiro por referencias ausentes.
- Rodar a suite PHP completa, `npm run typecheck` e `npm run build` sobre o estado consolidado.
- Reexecutar importacao em banco descartavel e reconciliar contagens/valores de VAT, stock, vendas, invoices e reports para pelo menos dois dealers.
- Cobrir isolamento entre dealers e permissao dos fluxos novos.
- Comparar uma amostra fixa do legado no commit `c12b99cb` com o Laravel antes de considerar o modulo concluido.

Referencias: [PR #320](https://github.com/Dmac-Media/app.cinch.ie/pull/320), [PR #319](https://github.com/Dmac-Media/app.cinch.ie/pull/319), [PR #318](https://github.com/Dmac-Media/app.cinch.ie/pull/318), [PR #310](https://github.com/Dmac-Media/app.cinch.ie/pull/310).
