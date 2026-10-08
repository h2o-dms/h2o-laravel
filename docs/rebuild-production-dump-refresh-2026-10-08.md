# Atualização local com o dump de produção de 2026-10-08

Projeto: `C:\projects\cinch_git\app.cinch.ie-laravel`, branch `main`.

## Importação e validação

- Fonte: `C:\Users\debor\dump-cinch_db-202610081449.sql`, 387.611.283 bytes.
- SHA256: `6B54C0D28548783D735CB5EFE1BFD795FD97904512C9E87121DCF357B0441794`.
- O original foi preservado. A cópia de trabalho adaptou apenas o default longtext de `vatCostCategories` para a sintaxe de expressão do MySQL 8.
- Bancos temporários: `cinch_refresh_20261008` e `h2o_refresh_20261008`.
- Foram convertidas 91 tabelas, 980 colunas e 1.151.884 registros. As contagens de importação conferiram antes da limpeza de órfãos e da aplicação das migrações atuais.
- O importador passou a usar `RENAME COLUMN` para colunas com `DEFAULT_GENERATED`, preservando as expressões originais em vez de reconstruí-las como literais. A preparação do esquema foi executada com sucesso neste dump real no MySQL 8.4; Pint e `git diff --check` passaram.
- A limpeza removeu 718 veículos sem dealer válido e uma venda de peças sem dealer; outros órfãos históricos estão detalhados no relatório privado.
- Recálculo: 15.796 vendas, zero falhas. Permanecem 123 casos históricos sem referência (122 sem tipo de VAT e um sem veículo); os registros foram mantidos.
- As datas das 3.665 vendas de peças foram conferidas contra os timestamps de origem convertidos para Europe/Dublin. Também foram verificadas as referências de chaves estrangeiras dentro do banco temporário e a normalização de 110 datas de email zeradas.
- A venda mais recente tem data `2026-10-08 14:47:25`, igual à origem.

| Dados | Antes | Depois |
| --- | ---: | ---: |
| Dealers | 107 | 107 |
| Usuários | 467 | 467 |
| Contatos | 29.794 | 29.826 |
| Veículos | 18.225 | 18.283 |
| Vendas | 15.945 | 15.962 |
| Job cards | 77.818 | 77.886 |
| Peças | 21.548 | 21.568 |
| Vendas de peças | 3.649 | 3.665 |
| Compras de peças | 4.430 | 4.454 |
| Quotes | 42 | 42 |
| Documentos financeiros | 8.087 | 8.127 |

## Troca e recuperação

- Com o ambiente em manutenção e os workers pausados, um único `RENAME TABLE` promoveu ambos os bancos para `h2o` e `cinch_legacy` (446 movimentações). As referências de chaves estrangeiras foram verificadas após a troca.
- Bancos anteriores preservados: `h2o_before_refresh_20261008` e `cinch_before_refresh_20261008`.
- Backup SQL comprimido: `C:\projects\cinch_git\backups\refresh-20261008\local-before-refresh.sql.gz` (92.617.437 bytes), integridade gzip verificada.
- Backup Redis: `C:\projects\cinch_git\backups\refresh-20261008\redis-before-refresh.rdb`.
- A recuperação deve pausar os serviços, preservar qualquer trabalho novo e restaurar os dois bancos e, quando necessário, o Redis.
- As configurações temporárias de desempenho do MySQL foram restauradas: `innodb_flush_log_at_trx_commit=1`, `sync_binlog=1`.
- 97 configurações ativas de Motorcheck, Xero e IMAP foram desativadas somente na cópia Laravel local. O banco bruto conserva a origem; o mailer local permanece `log`.
- Logs, mapas, validações, limpeza e smoke tests: `storage/app/refresh-20261008/`, ignorado pelo Git.

A atualização substituiu os dados locais pelos dados do dump. O banco de produção não foi acessado.

## Testes do ambiente

As contagens do banco ativo conferiram com o banco validado. As 11 telas autenticadas retornaram HTTP 200 antes e depois da troca: dashboard, contato, veículo, venda, job card, Profit & Loss, vendas e compras de peças, invoices, dashboard 2.0 e report 918. Os testes usaram o kernel Laravel com bloqueio de chamadas HTTP externas e mail fake; não constituem revisão visual no navegador. App, queues, scheduler e Reverb foram reiniciados. Todos os serviços estão ativos. O login servido pelo nginx também retornou HTTP 200.

