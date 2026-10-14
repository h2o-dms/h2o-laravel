# Rebuild: clientes, vendas e oficina

Entrega local na main, em 2026-10-06. Escopo: itens 01 a 12 e 14 da auditoria de funcionalidades ocultas.

## Onde usar

| Item | Entrega | Acesso |
| --- | --- | --- |
| 01 | Mesclagem de contatos duplicados, preenchimento de dados ausentes e transferência de relacionamentos | Ficha do contato, seção Merge duplicate contact |
| 02 | Notas, histórico navegável de vendas/compras/job cards, veículos vendidos e informações de garantia | Ficha do contato |
| 03 | Criar, editar, arquivar e reassociar matrícula/veículo, inclusive veículos fora do estoque; reutilizar dados no job card | Ficha do contato; criação/edição de job card após selecionar cliente |
| 04 | Compositor manual, templates, CC, reply-to e histórico de envios para contatos, leads e usuários | Email & sent history nas respectivas fichas; usuários exigem administração do dealer |
| 05 | Email de invoices e créditos de veículos, peças, compras e serviços, com PDF anexado | Ação Email invoice nas fichas e nos financial documents |
| 06 | PDF comercial individual e PDF único de múltiplas invoices/créditos | Ação Invoice PDF; seleção de até 50 documentos na listagem Invoices |
| 07 | Criar/editar/desativar templates, salvar as linhas/falhas durante a criação do job card e aplicar templates em outro | Job cards > Templates; administração da ficha; formulário de job card > Parts and labour > Save as template |
| 08 | Adicionar/corrigir/remover intervalos concluídos, inclusive corrigir técnico, com motivo e histórico | Job card administration > Technician time |
| 09 | Arrastar agendamento entre técnicos; dias na visão semanal; horários na visão diária; revisar antes de salvar | Scheduler |
| 10 | Arquivar/restaurar job cards sem apagar histórico ou documentos | Ficha e listagens Current/Archived job cards |
| 11 | Estatísticas pessoais por período, limitadas ao próprio usuário | My profile; técnico depende da opção Technician profile data nas configurações do dealer |
| 12 | Categorias por dealer para trabalhos abertos/fechados, obrigatoriedade no fechamento e agrupamento no closed pipeline | Job cards > Work categories; fechamento do job card; dashboard |
| 14 | Múltiplos recebimentos em reserva/venda, com banco, data e valor; histórico e exportação Xero por recibo | Ficha da venda > Deposits |

## Regras preservadas

- Dados separados por dealer e ações limitadas pelas permissões operacionais existentes. Templates, apontamentos e arquivamento exigem gerente de oficina ou administrador; categorias usam a permissão de atualização do dealer.
- Mesclagem mantém o contato selecionado como principal, arquiva o contato da página atual e impede restauração automática. Não altera nomes, endereços, preços ou valores fiscais nos snapshots de documentos emitidos, nem substitui o consentimento do contato mantido. O principal mantém seu Xero ID; se estiver vazio, herda o da origem. IDs diferentes não bloqueiam a mesclagem; os IDs anteriores e o mantido ficam registrados na nota de auditoria.
- Reassociação de matrícula exige confirmação explícita e conserva o vínculo anterior no histórico.
- Pedidos repetidos de email e recebimento usam UUID para evitar duplicação. Entrega de email não confirmada permanece registrada e não é reenviada automaticamente.
- Templates apenas preenchem faults/linhas; consumo de peças continua no fechamento normal do job card. Desativar remove o template das opções de aplicação e preserva seu cadastro.
- Intervalos sobrepostos, futuros, superiores a 24 horas e alterações de timers ainda em execução são rejeitados. Corrigir duração do mesmo técnico preserva seu estado de conclusão.
- Arquivamento bloqueia edição operacional e exige timers parados. Histórico financeiro continua consultável. Scheduler e área técnica excluem job cards arquivados.
- Reagendamento preserva duração/detalhes e rejeita formulário com horário original desatualizado.
- Categoria de fechamento só é solicitada quando Closed pipelines está habilitado para o dealer. Categorias personalizadas abertas têm um comportamento de cobrança explícito. Categorias usadas por trabalhos fechados não podem mudar de significado fiscal/workflow.
- PDFs priorizam snapshots canônicos. Documentos legados sem snapshot usam os dados importados, sem recalcular ou gravar valores. Configuração de logo/rodapé é reutilizada. Invoices com VAT por margem não discriminam o VAT da margem; regra de apresentação conferida na [Revenue](https://www.revenue.ie/en/vat/vat-records-invoices-credit-notes/invoices/information-required-vat-invoice.aspx).
- Recebimentos antigos com depositId são consultados somente quando pertencem ao dealer e ao cliente da venda, sem reatribuir registros importados. Registrar recebimento não altera o total da invoice.

## Validação

- Suite completa: 392 testes, 3967 assertions, antes da inclusão do acesso ao compositor de usuários; esse complemento foi verificado separadamente junto com os fluxos de correspondência.
- Novos testes verificam isolamento de dealer, permissões, snapshots, reassociação, email/PDF, idempotência, recebimentos legados, timers, templates, arquivamento, scheduler, categorias e estatísticas pessoais.
- Typecheck, build de produção e formatação PHP verificados no Docker.
- Migrações aditivas aplicadas ao MySQL local. O importador já executa as migrações de aplicação após a carga do legado, incluindo estas novas migrações.
- PDFs gerados com dados importados locais de venda 20833, job card, venda de peças e compra de peças. Ficha do contato e histórico de depósitos consultados. Nenhum email ou envio Xero real foi disparado na validação.

## Próximas decisões

Na entrega de 06/10, os demais itens ficaram para os lotes seguintes. Foram implementados posteriormente: [integrações e back office](rebuild-integrations-backoffice-2026-10-07.md), [Stock Check](rebuild-stock-check-parity-2026-10-07.md) e [complementos de 14/10](rebuild-remaining-features-2026-10-14.md). Consulte o [inventário atualizado](rebuild-hidden-features-audit-2026-10-06.md) para o estado atual e as pendências de homologação.

## Correção do merge de contatos

- Conferido o fluxo em `plugins/dealer/ajax/contacts/merge.php` e na ficha de contato do legado: o selecionado é o principal; o contato atual é desativado. O legado não transfere o campo Xero e não rejeita IDs diferentes.
- Removido o bloqueio de IDs Xero diferentes. O selecionado mantém seu ID ou herda o da origem quando não tem um. A nota registra os dois IDs anteriores e o ID final.
- A confirmação identifica o contato mantido, o arquivado e o ID Xero final. Erros de validação aparecem dentro do modal. Após sucesso, a ficha e os formulários são atualizados para o contato selecionado.
- O HTTP 302 permanece como redirecionamento normal do POST. Não indica, sozinho, sucesso ou falha; erros de validação são retornados na ficha pelo Inertia.
- Validação desta correção: 27 testes de clientes/vendas e integração Xero, 259 assertions; typecheck, build e Pint aprovados. Nenhum contato real foi mesclado na validação.

## Salvar template durante a criação do job card

- No formulário de criação/edição, “Save as template” fica à direita de “Parts and labour”, junto de “Apply job card template”. Também aparece quando ainda não existem templates.
- O modal solicita o título e salva as linhas e falhas atuais, seguindo o fluxo do legado. O salvamento mantém os dados e a posição do formulário; o novo template aparece nas opções de aplicação.
- A ação não exige cliente, veículo ou agendamento preenchidos, nem cria o job card ou movimenta estoque. A validação do template aparece no modal, separada dos erros do job card. Mantém as permissões existentes de gerente de oficina/administrador para salvar templates.
- Validação: 11 testes de oficina, 170 assertions; typecheck, build e Pint aprovados.
