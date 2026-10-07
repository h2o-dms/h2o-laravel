# Atualização local com o dump de produção

Data: 2026-10-07. Projeto: `C:\projects\cinch_git\app.cinch.ie-laravel`, branch `main`.

## Fonte e execução

- Arquivo original: `C:\Users\debor\dump-cinch_db-202610071109.sql`, 386.649.691 bytes, concluído em 2026-10-07 11:10:18.
- SHA256: `D733E90B78288587AF719CA59AD485572226AC12494F89BF4A4F7AD87AF355C2`.
- O original foi preservado. Uma cópia para MySQL 8.4 adaptou somente o default de `sys_dealer_vat_types.vatCostCategories`: `DEFAULT '{}'` para `DEFAULT ('{}')`.
- A fonte foi carregada em `cinch_refresh_20261007`. O importador converteu 91 tabelas, 980 colunas e 1.149.866 registros em `h2o_refresh_20261007`, verificando as contagens antes da limpeza.
- Uma nova migração permite `emails.send_at` nulo, preservando o default de data atual. O importador a executa antes de copiar os dados. As 94 datas zeradas do dump foram normalizadas para NULL.
- Todas as migrações atuais foram aplicadas. A limpeza existente removeu 718 veículos sem dealer válido; a migração de parts também removeu uma venda com dealer 0. Essas diferenças foram conferidas com a origem e registradas nos relatórios privados.
- Com o ambiente em manutenção e os workers pausados, as tabelas foram trocadas em um único `RENAME TABLE`, promovendo os bancos validados a `h2o` e `cinch_legacy`. As referências de chaves estrangeiras permanecem dentro de seus respectivos bancos.
- As configurações temporárias de gravação utilizadas durante o recálculo foram restauradas: `innodb_flush_log_at_trx_commit=1`, `sync_binlog=1`.

## Contagens finais do rebuild

| Dados | Antes | Depois |
| --- | ---: | ---: |
| Dealers | 104 | 107 |
| Usuários, incluindo administradores importados | 437 | 467 |
| Contatos | 29.470 | 29.794 |
| Veículos, após limpeza | 17.953 | 18.225 |
| Vendas | 15.665 | 15.945 |
| Job cards | 76.781 | 77.818 |
| Peças | 21.277 | 21.548 |
| Vendas de peças | 3.506 | 3.649 |
| Compras de peças | 4.233 | 4.430 |
| Quotes | 35 | 42 |
| Documentos financeiros | 7.745 | 8.087 |

A venda mais recente tem data `2026-10-07 10:25:11`, igual à origem. O recálculo processou 15.779 vendas, com zero falhas. Permanecem 123 casos históricos sem referência: 122 sem VAT e um sem veículo. Os registros de venda foram mantidos; esses casos não receberam cálculo financeiro.

## Ambiente e verificação

- 97 configurações ativas de integração importadas foram desativadas na cópia Laravel local (Motorcheck, Xero e IMAP), mantendo os dados históricos e mapeamentos. O banco bruto `cinch_legacy` conserva a fonte importada.
- O mailer local permanece `log`; a tabela de configuração central de email está vazia. Não houve envio de email nem uso dos serviços externos durante a validação.
- As duas filas estavam vazias e foram limpas para a troca; caches foram invalidados. App, queue, integrations-worker, scheduler e reverb foram reiniciados.
- Login HTTP: 200. Nove páginas autenticadas retornaram 200: dashboard, contato, veículo, venda, job card, profit/loss, parts sales, parts purchases e invoices. As verificações foram feitas pelo kernel Laravel com requisições Inertia e bloqueio de chamadas HTTP externas; não representam revisão visual no navegador.
- Pint passou nos dois arquivos PHP alterados; `git diff --check` passou. O importador foi validado com este dump no MySQL real do Docker local.
- Logs, mapa, limpeza, contagens e smoke tests: `storage/app/refresh-20261007/`, ignorado pelo Git.

## Recuperação

- Backup SQL comprimido, com `h2o` e `cinch_legacy` anteriores: `C:\projects\cinch_git\backups\refresh-20261007\local-before-refresh.sql.gz`. Integridade gzip e marcador final do dump verificados.
- Backup Redis: `C:\projects\cinch_git\backups\refresh-20261007\redis-before-refresh.rdb`.
- Bancos anteriores também preservados no MySQL local: `h2o_before_refresh_20261007` (130 tabelas) e `cinch_before_refresh_20261007` (93 tabelas).
- Uma recuperação deve pausar o ambiente e os workers, preservar qualquer trabalho novo e restaurar ambos os bancos anteriores. O backup SQL contém as instruções de criação/seleção dos bancos originais.

O banco de produção não foi acessado. Esta atualização substituiu os dados de desenvolvimento pelos dados do dump; o trabalho anterior permanece nos backups.
