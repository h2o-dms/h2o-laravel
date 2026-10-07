# Stock Check — comparação com o legado

Data: 2026-10-07. Rebuild na `main` local.

## Fonte da comparação

- Legado: `plugins/dealer/ajax/manage/stock-check.php`, `site/themes/cinch.ie/stock-check/stock-check.php`, `plugins/dealer/ajax/stock-check/save.php` e `plugins/dealer/classes/dealers.class.php`.
- Rebuild: `app/Http/Controllers/App/StockCheckController.php`, `app/StockChecks`, `resources/js/Pages/App/StockChecks/Index.vue` e `tests/Feature/StockCheckTest.php`.

A implementação anterior não era equivalente: faltavam entrada XLS/XLSX, exportação Excel/PDF, resumo inicial por stock list, sugestões de lender, notas, ordem por cor e atualização de todos os saldos disponíveis com um botão.

## Fluxo e regras conferidos

| Etapa | Regra do legado e alinhamento no rebuild |
| --- | --- |
| Permissões | Administrador ou super admin do dealer. |
| Estoque | Apenas `stock`, `awaiting approval`, `booked`; veículos inicialmente em ordem decrescente de ID. |
| Resumo inicial | Total do estoque e contagem por stock list; categoria vazia aparece como `None`. |
| Arquivos | CSV, XLS, XLSX; Excel utiliza a primeira worksheet e os valores salvos, sem recalcular fórmulas. |
| Lender | Sugestões das stock lists, preenchimento sugerido pelo nome do arquivo, vários arquivos por lender e aliases em `Also covers`. |
| Colunas | Primeiro chassis/VIN/identification; descrição/model; invoice/registration e fallback acceptance. `Utilised` tem prioridade para saldo. Outros nomes de saldo aceitos anteriormente continuam disponíveis como fallback. |
| Chassis | Estoque normalizado para maiúsculas/alfanumérico. Na planilha, extrair VIN de 17 posições quando presente, depois normalizar. Linhas sem chassis são ignoradas. Duplicados iguais usam a primeira linha. |
| Verde | Chassis presente no arquivo do lender correto ou de um alias. Esse lender tem prioridade mesmo se outro arquivo também contiver o chassis. |
| Laranja | Chassis encontrado em outro lender; ou stock list coberta por um upload, mas chassis ausente desse upload. |
| Azul | Nenhum lender encontrado; inclusive estoque sem chassis, mesmo que sua stock list tenha upload. |
| Vermelho | Linha do arquivo sem correspondente no estoque atual. Veículos vendidos não pertencem ao estoque atual. |
| Ordem e filtros | Vermelho, laranja, verde, azul; ordem original preservada dentro de cada grupo. Filtros de cores podem ser combinados. |
| Resultados | Descrição do lender tem prioridade; matrícula do estoque tem prioridade; notas explicam cada classificação. |
| Exportação | Excel e PDF seguem os filtros visíveis. Excel inclui Days In Stock, Odometer e Colour; PDF é A4 landscape com cores e notas. CSV adicional continua disponível. |
| Botões | `Run Reconciliation`, `Download Excel`, `Download PDF` e `Update Stock Balances` ficam visíveis desde a abertura, na seção Reconcile. Downloads e atualização ficam desabilitados até existir uma reconciliação válida; atualizar também exige saldo elegível. |
| Atualização | `Update Stock Balances` usa todos os veículos elegíveis, independentemente do filtro. Inclui correspondências laranja com saldo; não é limitado aos verdes. A seleção individual continua disponível. Retorno conta apenas saldos efetivamente alterados. |

## Diferenças mantidas conscientemente

Não foram reproduzidos comportamentos problemáticos do endpoint antigo:

- Saldo zero é aplicado corretamente; o legado pulava a string `0` em sua verificação de valor vazio.
- Chassis duplicados no estoque ou saldos conflitantes impedem atualização ambígua. As quatro cores continuam indicando a classificação; a ambiguidade aparece separadamente como aviso.
- Conflito de saldo para o mesmo chassis dentro de um arquivo rejeita esse arquivo. Não é escolhido silenciosamente um saldo conflitante.
- Prévia privada por dealer/operador, com validade de uma hora. Status, chassis, categoria e saldo são conferidos em transação antes de atualizar; qualquer mudança invalida todo o lote.
- Uma prévia aplicada não pode ser reaplicada; seus relatórios continuam disponíveis durante a validade do cache.
- Linhas vermelhas não atualizam registros vendidos ou fora do estoque atual, mesmo que o chassis exista em outra situação. O endpoint antigo buscava chassis em qualquer status durante o save.
- Atualização pede confirmação e altera somente `stocking_balance`. Nenhum valor de compra, invoice ou snapshot financeiro é alterado.
- Valores de saldo devem ser não negativos e representar até duas casas decimais, sem conversão de moeda. Fórmulas não são executadas; exportação XLSX escreve texto como texto, preservando matrículas com zeros iniciais.
- Limites do rebuild: 10 arquivos, 2 MB por arquivo, 5.000 veículos por arquivo; XLS/XLSX até 256 colunas. XLSX expandido até 32 MB e 1.024 entradas. Exportação Excel até 5.000 linhas e PDF até 2.000; para volumes maiores, filtrar ou baixar CSV.

## Validação

Testes automatizados cobrem as quatro classificações, notas, ordenação, aliases, prioridade do lender, estoque vazio de chassis, status incluídos/excluídos, isolamento por dealer/operador, saldo zero, atualização em lote, contador de alterações, concorrência por prévia desatualizada, arquivos XLS/XLSX reais gerados em teste, primeira worksheet, formatação de saldo, resultado em cache de fórmula sem recálculo e exportações Excel/PDF filtradas.

Resultados dos gates: 14 testes do Stock Check aprovados; TypeScript, build de produção, Pint, `git diff --check` e Composer audit aprovados. A geração de PDF também foi conferida com o usuário `www-data` do container, validando o diretório temporário utilizado pela aplicação web.

Não foram alterados saldos no MySQL local. O teste usa SQLite em memória. A conferência visual autenticada ficou pendente porque a ferramenta de navegador falhou na inicialização (`failed to write kernel assets`). Arquivos reais de lenders não foram fornecidos nesta solicitação.

Leitura de XLS/XLSX usa PhpSpreadsheet instalado pelo Composer. Referência: [documentação oficial de leitura](https://phpspreadsheet.readthedocs.io/en/latest/topics/reading-files/).
