# Validacao MySQL do rebuild

Data: 2026-09-29. Ambiente: MySQL 8.4 do Docker Compose local. Fonte: `cinch_legacy`; destino isolado: `h2o_rebuild_verify_20260929`. O banco de desenvolvimento `h2o` nao foi alterado.

## Execucao

- `legacy:import --dry-run` identificou 91 tabelas mapeadas e 1.124.755 linhas no snapshot.
- `legacy:import` com as migracoes geradas anteriormente falhou na coluna `users.chat_email_notifications`: a importacao copiava usuarios antes da migracao aditiva. A regeneracao feita por `legacy:rebuild` incluiu a coluna na migracao base; a migracao aditiva agora verifica se ela ja existe.
- `legacy:rebuild --source=cinch_legacy --target=h2o_rebuild_verify_20260929` concluiu: contagens das 91 tabelas iguais antes da limpeza, chaves estrangeiras aplicadas e todas as migracoes de aplicacao executadas.
- O comando direto `legacy:import` foi repetido em um segundo banco isolado apos a correcao e tambem concluiu, com as mesmas contagens e o mesmo resultado financeiro. Esse segundo banco foi removido apos a verificacao.
- O recalculo financeiro concluiu 15.498 vendas, pulou 122 por VAT ausente e uma por veiculo ausente, sem falhas de processamento. Esses 123 casos exigem avaliacao de dados antes de uma liberacao.
- A suite PHP no container passou com SQLite em memoria: 305 testes e 2.784 assertions. O comando de teste precisa das variaveis `DB_CONNECTION=sqlite` e `DB_DATABASE=:memory:` para substituir o MySQL injetado pelo Compose.
- Em uma transacao MySQL revertida ao fim, as mesmas operacoes de inicializacao usadas no cadastro criaram 11 taxas VAT, uma lista `Sample` e tres categorias de veiculo. A contagem de dealers permaneceu em 104 e nenhum cadastro de teste foi persistido.

## Amostra por dealer

As contagens abaixo sao iguais na origem e no destino depois da limpeza para os dois dealers escolhidos.

| Tabela | Dealer 11 | Dealer 14 |
| --- | ---: | ---: |
| Vendas | 4.604 | 6.439 |
| Veiculos | 5.108 | 6.747 |
| Tipos de VAT | 32 | 14 |
| Job cards | 46.059 | 29.378 |
| Custos aplicados | 38.857 | 8.381 |
| Vendas de pecas | 3.217 | 0 |
| Relatorios | 116 | 19 |

Na base inteira, os 104 dealers, 788 tipos de VAT e 15.663 registros de venda permanecem iguais. A limpeza removeu 713 veiculos com `dealer_id` sem correspondente, de 18.666 importados inicialmente; o relatorio de limpeza registra essas exclusoes. Portanto, contagem final global de veiculos: 17.953.

## Dashboard 2.0: agosto de 2026

- Vendas no periodo: 72 para o dealer 11 e 105 para o dealer 14, iguais ao legado.
- Job cards fechados com valor positivo: 441 para o dealer 11 e 315 para o dealer 14, iguais ao legado. Pecas e recondicionamento do agrupamento tambem bateram.
- Horas e labour do agrupamento ficaram maiores no Laravel: dealer 11, 590,9 h e 48.997,81 contra 586,2 h e 48.589,09 no legado; dealer 14, 2.147 h e 98.456,38 contra 2.138 h e 98.240,33. A origem possui respectivamente 4 e 7 linhas com `lineType` vazio, que a normalizacao do rebuild classificou como custo. Essas linhas explicam integralmente a diferenca.
- Warranty do dealer 11: 137 garantias ativas, distribuidas em 21 (0 a 3 meses), 24 (3 a 6 meses) e 92 (mais de 6 meses), igual ao legado. O custo historico dos job cards e 17.029,05. O legado divide por 95 garantias vencidas, incluindo uma com data `0000-00-00`; o rebuild normaliza essa data invalida para `NULL` e divide por 94. Exposicao estimada: 24.557,68 no legado e 24.818,93 no rebuild. A diferenca e de saneamento de dados, nao de contagem das garantias ativas.

## Limites e proximas verificacoes

O snapshot tem venda mais recente em 2026-09-11. Ele nao contem os dados necessarios para confirmar o efeito dos PRs do legado de 25 a 28 de setembro. E necessario atualizar a copia de `cinch_legacy` e repetir a reconciliacao antes de fechar a paridade.

Decidir e registrar a regra de negocio para datas de warranty invalidas e linhas de servico sem tipo; depois avaliar os 123 registros sem referencia financeira. Manter o banco temporario separado ate a revisao terminar.
