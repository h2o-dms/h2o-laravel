# Funcionalidades restantes - entrega de 14/10/2026

Implementadas na main local, reutilizando consultas, politicas, calculos e componentes existentes. Sem dependencias ou migrations novas.

| Item | Onde acessar | Comportamento |
| --- | --- | --- |
| Aprovar quotes de pecas | Sell Parts > abrir quote > Approve quote | Mantem registro, data, itens e precos acordados. Emite invoice, verifica tolerancia de estoque e baixa uma unica vez, em transacao. |
| Excel de listagens | Download Excel em Current Stock, Sold Stock, Contacts, Job Cards, Parts e abas de Invoices | Exporta todos os resultados filtrados na ordenacao aplicada; listagens com View usam suas colunas, inclusive campos personalizados. |
| Configuracoes Dashboard 2.0 | Dashboard 2.0 > Dashboard settings | Categorias de retail/reconditioning, custos excluidos e finance subsidy por dealer. Preserva outras configuracoes existentes. |
| VRT17 | Reports > Stock Number History > VRT17 | Periodo e TAN, preview dos quatro grupos, formulario legado preenchido com anexos e Excel com cinco abas. Usa as regras do report selecionado. |
| Windscreen | Current Stock > vehicle > windscreen portrait/landscape | Financiamento a partir do APR/deposito configurado; foto no portrait, mantendo os dados do veiculo e dealer. |
| Historico de categorias | Vehicle Categories > editar > View change history | Autor, data e alteracoes antes/depois; suporta logs nativos e importados. |
| Grupos de campos | Custom Fields > Manage groups | Criacao, renomeacao e ativacao/desativacao independente. Renomeia o agrupamento dos campos sem alterar os valores ja salvos. |

## Limites operacionais

- Excel gera XLSX real, com textos explicitamente tratados como texto (inclusive formulas digitadas por usuarios) e valores financeiros numericos. Limite de 50.000 registros ou 200.000 celulas, conforme as colunas, para caber no limite PHP de 512 MB. Solicita filtros menores quando excedido; nao trunca silenciosamente.
- Invoices usa as colunas de sua aba. Job Cards inclui WIP antes das colunas da View, como na tela.
- VRT17 exige TAN para PDF e usa o mesmo template do legado. O formulario distribui os totais na primeira coluna de classificacao, seguindo a implementacao legada. Nao faz envio externo.
- Fotos do windscreen sao arquivos validos do uploader ou de legacy_uploads, dentro do dealer/vehicle. A disponibilidade dos arquivos legados depende do caminho LEGACY_UPLOADS_PATH existente; nao faz download de URLs arbitrarias.
- Grupos inativos permanecem nos campos existentes e nao podem ser selecionados para novos campos.

## Verificacao

- 83 testes passaram, com 1593 assertions, isolados em SQLite em memoria; banco local e producao preservados.
- Cobertura de aprovacao duplicada/rollback/estoque, permissoes e isolamento por dealer, View personalizada, filtros e ordenacao completos, textos/formulas e creditos negativos no Excel, VRT17 com filtros salvos e foto/financiamento nos PDFs.
- Typecheck, build Vite, Pint e diff check.
- PDFs extraidos e renderizados para verificar alinhamento e paginas.
- Banco local Kevin Egan Cars, julho/2026: abertura 148 + recebidos 27 - entregues 35 = fechamento 140 no VRT17.
