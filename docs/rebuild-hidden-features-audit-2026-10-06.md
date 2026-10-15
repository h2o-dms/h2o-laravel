# Inventário de funcionalidades do legado no rebuild

Auditoria inicial: **06/10/2026**. Estado atualizado em **15/10/2026**, na `main` local, incluindo a sincronização com o legado até `58b94af3`.

## Resumo atual

| Situação dos 32 itens inventariados | Quantidade |
| --- | ---: |
| Implementados no escopo das entregas abaixo | 31 |
| Removido do escopo por solicitação do usuário — Stripe | 1 |
| Implementação pendente entre esses 32 itens | 0 |

**Implementado** significa que existe fluxo funcional no código local, com os acessos e limites documentados. A homologação com dados, contas externas e operação dos dealers continua na lista de validação abaixo. A contagem abrange as 32 lacunas identificadas em 06/10; os casos U1/U2 e a equivalência completa do sistema têm avaliação própria.

Em 15/10 foi feita nova comparação com `origin/dev` do GitHub, no intervalo `e0fbaa7b..58b94af3`; veja a [sincronização atual](rebuild-legacy-sync-2026-10-05.md). Não houve acesso à produção ou ao testing. O registro da auditoria inicial está preservado ao final, identificado como histórico.

## Novidades sincronizadas em 15/10

A [entrega de sincronização](rebuild-legacy-sync-2026-10-05.md) acrescenta importação de contatos do Xero, distribuição de overheads entre veículos, acessórios completos na venda/invoice/SIMI/Xero, agrupamento e alerta de chat, busca de merge e links entre parts invoices e créditos. Corrige também margens e abatimento de créditos no dashboard clássico, além dos avisos de job cards. Esses ajustes posteriores não alteram a contagem dos 32 itens originais.

## Entregas de referência

- **A — Clientes, vendas e oficina (06/10):** [itens 01–12 e 14, incluindo correções posteriores de merge e templates](rebuild-client-sales-workshop-2026-10-06.md).
- **B — Integrações e back office (07/10):** [itens 22–31 e remoção do Stripe](rebuild-integrations-backoffice-2026-10-07.md).
- **C — Complementos restantes (14/10):** [itens 13, 15–17 e 19–21](rebuild-remaining-features-2026-10-14.md).
- **SC — Stock Check (07/10):** [item 18, regras, arquivos, botões e diferenças mantidas](rebuild-stock-check-parity-2026-10-07.md).

## Inventário atualizado

Os acessos abaixo dependem das permissões do usuário e das opções habilitadas para o dealer.

| ID | Funcionalidade | Estado | Acesso e alcance entregue | Referência |
| --- | --- | --- | --- | --- |
| 01 | Mesclar contatos | Implementado | Ficha do contato → Merge duplicate contact; selecionado é o principal e mantém seu Xero ID ou herda o da origem quando vazio. | A |
| 02 | Ficha completa do contato | Implementado | Notas, veículos, vínculos, histórico navegável de vendas/compras/job cards e garantia na ficha. | A |
| 03 | Vincular matrícula/veículo ao cliente | Implementado | Ficha do contato e formulário de job card; criar, editar, arquivar e reassociar veículos, inclusive fora do estoque. | A |
| 04 | Email manual e histórico | Implementado | Email & sent history nas fichas de contatos, leads e usuários; compositor rico e anexos adicionados em 14/10. | A |
| 05 | Email de invoices e créditos | Implementado | Email invoice nas fichas/documentos de veículos, peças, compras e serviços, com PDF anexado. | A |
| 06 | PDF de invoices e download em lote | Implementado | Invoice PDF nas fichas; Invoices permite selecionar até 50 documentos para PDF único. | A |
| 07 | Templates de job cards | Implementado | Criar/editar/desativar e aplicar templates; Save as template no formulário, junto de Parts and labour, inclusive durante a criação. | A |
| 08 | Corrigir horas apontadas | Implementado | Job card administration → Technician time; adicionar/corrigir/remover intervalos concluídos com motivo e histórico. | A |
| 09 | Arrastar agendamentos | Implementado | Scheduler; alterar técnico/dia/horário preservando duração e revisar antes de salvar. | A |
| 10 | Arquivar/restaurar job cards | Implementado | Ficha do job card e listagens Current/Archived; documentos e histórico preservados. | A |
| 11 | Estatísticas pessoais | Implementado | My profile, por período; estatísticas técnicas dependem de Technician profile data do dealer. | A |
| 12 | Categorias de trabalho/fechamento | Implementado | Work categories, closed pipelines no formulário/fechamento e indicador no dashboard; obrigatório somente ao fechar quando habilitado. | A |
| 13 | Aprovar quotes antigos de peças | Implementado | Sell Parts → abrir quote → Approve quote; mantém registro/data/preços e baixa estoque uma vez ao emitir invoice. | C |
| 14 | Recebimentos em reserva/venda | Implementado | Venda → Deposits; múltiplos recibos com banco/data/valor, histórico e envio Xero por recibo. | A |
| 15 | Formulário VRT17 | Implementado | Report Stock Number History → VRT17; TAN/período, preview, formulário PDF com anexos e Excel de cinco abas. | C |
| 16 | Windscreen com financiamento/foto | Implementado | Veículo → windscreen portrait/landscape; APR/entrada/parcelas e foto no portrait. | C |
| 17 | Excel das listagens | Implementado | Download Excel em Current Stock, Sold Stock, Contacts, Job Cards, Parts e abas de Invoices; filtros, ordenação e colunas da View nas telas configuráveis. | C |
| 18 | Stock Check com Excel | Implementado | Stock Check; entrada CSV/XLS/XLSX, classificação por lender, Update Stock Balances, Download Excel e Download PDF. | SC |
| 19 | Configurações Dashboard 2.0 | Implementado | Dashboard 2.0 → Dashboard settings; categorias retail/reconditioning, custos excluídos e finance subsidy por dealer. | C |
| 20 | Histórico de categorias de veículos | Implementado | Vehicle Categories → editar → View change history; autor/data/valores anteriores e novos, logs nativos/importados. | C |
| 21 | Grupos de campos personalizados | Implementado | Custom Fields → Manage groups; criar, renomear, ativar/inativar sem alterar valores existentes dos campos. | C |
| 22 | Tracking categories do Xero | Implementado | Tela Xero; consulta de categorias/opções e tracking nas linhas enviadas. | B |
| 23 | Sincronizar contatos Xero | Implementado | Contato, Integrations e edição do dealer no back office; sincronização manual, automática configurável e em lote. | B |
| 24 | Compras de veículos no Xero | Implementado | Veículo → bill de fornecedor, snapshot financeiro, envio/reenvio e vínculo remoto. | B |
| 25 | PDF original do Xero | Implementado | Documentos/histórico Xero; download da invoice/credit note remota, incluindo vínculos importados. | B |
| 26 | API externa por dealer | Implementado | Integrations → Dealer API; chave, escopos, IPs e histórico, API de consulta legada e paginada. | B |
| 27 | DocuSign | Implementado | Integrations → conectar conta; assinatura SIMI e invoice de job card, histórico, reconciliação e PDF concluído. | B |
| 28 | APR e fatores | Implementado | Back office → Catalogue; APR e fatores para 3, 4 e 5 anos, edição/arquivamento. | B |
| 29 | Catálogo de veículos | Implementado | Back office → Catalogue; makes/models, combustíveis, carrocerias e correspondências Motorcheck. | B |
| 30 | Importação de dealer | Implementado | Back office → Dealer imports; pacote ZIP/JSON H2O V3, preview, validação, execução em fila e histórico. | B |
| 31 | Exportações Gowan | Implementado | Integrations → Gowan; geração/download de CSV, SFTP, agendamento opcional e reprocessamento. Uso e configuração de cada dealer precisam de homologação. | B |
| 32 | Cobrança Stripe | Removido do escopo | Removido em 07/10 a pedido do usuário; planos e assinaturas locais do back office permanecem. | B |

## Complementos posteriores à auditoria

Estes recursos ampliam ou corrigem os módulos acima; não aumentam a contagem original de 32 itens.

| Complemento | Estado e referência |
| --- | --- |
| WIP, Views e busca de itens nos templates de job cards | [Implementado; catálogo não é carregado inteiro em cada linha](rebuild-job-card-listing-2026-10-12.md). |
| Closed pipeline e atendimento de primeiro cliente/veículo | [Closed pipeline](rebuild-job-card-closed-pipeline-2026-10-12.md) e [Motorcheck/criação de cliente/vínculo no job card](rebuild-job-card-first-visit-2026-10-12.md) implementados. |
| Atividade dos usuários por dealer | [Back office → Dealer → User activity](rebuild-dealer-user-activity-2026-10-12.md); contagens operacionais e erros de requests, com limites de atribuição histórica documentados. |
| Ícones do sistema e dealer | [Back office → Branding e Dealer Info](rebuild-navigation-icons-2026-10-13.md). |
| SMTP e nome do remetente | [Configuração central e seleção de nome de usuário/dealer](rebuild-email-sender-names-2026-10-14.md). |
| Editor rico e anexos nos emails | [Correspondência, estimativas e SIMI](rebuild-rich-email-attachments-2026-10-14.md). |
| Ordenação por headings | [ASC/DESC nas listagens, antes da paginação](rebuild-list-heading-sorting-2026-10-14.md). |
| Dashboard clássico | [Informações e agrupamentos do dashboard legado migrados](rebuild-dashboard-parity-2026-10-07.md); reconciliação final segue pendente. |
| Sumários de reports de oficina | [Correções de paridade e critérios dos indicadores](rebuild-workshop-report-parity-2026-10-08.md); ampliar o aceite para outros dealers/períodos. |

## Limites e diferenças documentadas

- **Excel das listagens (17):** exporta o conjunto filtrado completo, com ordenação e View; não foi adicionada seleção individual de linhas ao export Excel. Invoices usa as colunas da aba e Job Cards inclui WIP. Limite de 50.000 registros ou 200.000 células, conforme as colunas, com pedido de filtros menores quando excedido.
- **Stock Check (18):** exportações têm limites próprios (Excel 5.000 linhas; PDF 2.000), diferentes do Excel das listagens. Saldo zero é aplicado; dados ambíguos ou prévias desatualizadas impedem atualização. Ver documento SC para as demais diferenças.
- **VRT17 (15):** exige TAN para PDF e usa o template legado. Totais são preenchidos na primeira coluna de classificação, conforme a implementação legada; não distribui automaticamente entre todas as classes do formulário.
- **Windscreen (16):** fotos dependem de arquivos válidos do uploader ou de `legacy_uploads`/`LEGACY_UPLOADS_PATH` no dealer/veículo correspondente.
- **Email (04/05):** anexos enviados pelo usuário têm limite de 10 arquivos/10 MB; o histórico guarda metadados, sem criar arquivo permanente para baixar novamente os anexos enviados.
- **Integrações (22–27/31):** implementação e testes simulados não demonstram ativação de contas reais. DocuSign/SFTP exigem configuração própria; validar consentimento, mapeamentos e comportamento externo por dealer.
- **Importação administrativa (30):** aceita o pacote H2O V3 reconhecido pelo preview; imagens de URLs externas não são baixadas e o destino precisa estar livre de dados operacionais conflitantes.

## Casos fora dos 32 itens: uso a confirmar

| ID | Caso | Situação atual | Próxima decisão |
| --- | --- | --- | --- |
| U1 | Cadastro antigo separado de ausências por intervalo | O bloco Absences do legado estava comentado. O rebuild oferece Available/Unavailable/Holiday em Technician Hours. | Confirmar se existe outro fluxo ativo que precise do cadastro antigo separado. |
| U2 | Criação automática de dealer por pedidos do site H2O | `new_dealer_requests` é importado e possui modelo; não foi encontrado consumidor/agendamento equivalente a `plugins/gowan/checknewdealer.php`. | Confirmar se o site ainda gera esses pedidos e se o script está em uso; implementar o consumidor caso esse fluxo seja necessário. |

A validação de PIN do timer no legado estava comentada. O cadastro de PIN existe no rebuild; autenticação de timer por PIN não foi incluída como recurso ativo a migrar.

## Pendências atuais de homologação e operação

| Prioridade | Trabalho | Critério de conclusão |
| --- | --- | --- |
| 1 | Paridade financeira em MySQL | Mesmos dealers/períodos em Profit & Loss, dashboards, reports, VAT, estoque, invoices e créditos; divergências explicadas ou corrigidas. |
| 2 | Aceite dos fluxos completos | Cadastro/compra → custos/oficina → venda/invoice → crédito, peças, contatos, quotes e emails/anexos; usuários operacionais confirmam o resultado. |
| 3 | Regressão completa e desempenho | Suíte completa no estado atual, verificações de operações em MySQL, permissões/isolamento, listagens grandes, Views, filtros e exports. |
| 4 | Integrações e tarefas agendadas | Homologar Xero, Motorcheck, SMTP/IMAP, DocuSign, API e Gowan em ambiente de teste; conferir filas, agenda, falhas e reenvios. |
| 5 | Ensaio de migração final | Dump recente em banco isolado, contagens/valores conciliados, fotos/documentos disponíveis e revisão dos 123 casos históricos com referências ausentes registrados no dump de 08/10. |
| 6 | Preparação para piloto | Backup e restauração ensaiados, acompanhamento de erros, configurações de produção e plano de retorno ao legado para piloto com um dealer. |

## Evidências de validação disponíveis

- Entrega C (`8e50f6c`, 14/10): **83 testes direcionados, 1.593 assertions**, SQLite em memória; typecheck, build, Pint e diff check aprovados. A suíte completa do estado atual permanece como trabalho de homologação; esses 83 testes não foram apresentados como suíte completa.
- VRT17 local, Kevin Egan Cars, julho/2026: **148 + 27 - 35 = 140** veículos. PDFs renderizados e conferidos; novas rotas, botão de aprovação de quote e Excel com dados locais verificados. Não houve aprovação de quote real nessa validação.
- Entrega B: [451 testes / 4.428 assertions no estado de 07/10](rebuild-integrations-backoffice-2026-10-07.md), com integrações simuladas; resultado histórico, anterior às mudanças posteriores.
- Stock Check: [14 testes no lote de 07/10](rebuild-stock-check-parity-2026-10-07.md), com XLS/XLSX gerados em teste; conferir arquivos reais de lenders e fluxo visual.
- [Dump de 08/10](rebuild-production-dump-refresh-2026-10-08.md): importação/recálculo e recuperação documentados; os 123 casos históricos foram preservados. O número precisa ser reconferido na migração final.
- Esta atualização altera somente documentação. A revisão verifica referências e consistência do inventário; não executa novos envios externos ou novas operações no banco.

## Registro histórico da auditoria inicial

<details>
<summary>Auditoria de 06/10/2026 — estados anteriores às entregas, preservados para rastreabilidade</summary>

# Auditoria de funcionalidades ocultas do legado

Data: 2026-10-06. Escopo: funcionalidades do DMS, ações internas das telas, configurações por dealer, integrações e back office.

Atualizacao: os itens 01 a 12 e 14 foram implementados na main local. Consulte [a entrega de clientes, vendas e oficina](rebuild-client-sales-workshop-2026-10-06.md). As situacoes abaixo registram o estado anterior a essa entrega.

Atualização em 2026-10-07: itens 22–31 implementados na main local; ver [integrações e back office](rebuild-integrations-backoffice-2026-10-07.md). Stripe (item 32) excluído por solicitação do usuário. As situações originais abaixo são o registro da auditoria anterior à implementação.

## Base e método

- Legado local: `C:\projects\cinch_git\app.cinch.ie`, branch `dev`, commit `e0fbaa7b` (2026-10-05).
- Rebuild local: `C:\projects\cinch_git\app.cinch.ie-laravel`, branch `main`, commit `69a114e` (2026-10-06).
- Inventário de 361 endpoints PHP em `plugins/dealer/ajax` e 27 em `plugins/dealer/admin/ajax`, além das seções, templates, JavaScript de telas, API, administração global e scripts Gowan. Comparação com rotas, controllers, serviços, modelos, telas e tarefas agendadas do rebuild.
- Auditoria estática do código local. Não houve consulta a produção/testing, sincronização do GitHub, envio de emails, chamadas de integrações ou alteração de dados. Presença de código não prova uso atual de um recurso por um dealer.
- “Ausente”: não foi localizado fluxo funcional correspondente no rebuild. Modelo/tabela importado, sozinho, não caracteriza implementação.
- “Parcial”: o módulo ou um fluxo equivalente já existe, mas o complemento descrito falta. Não significa refazer o módulo inteiro.
- A lista é um inventário de lacunas encontradas, não uma garantia de equivalência de todos os valores, layouts, permissões e combinações de dados em execução.

## Lista para decisão

| ID | Funcionalidade | Situação |
| --- | --- | --- |
| 01 | Mesclar contatos | Ausente |
| 02 | Ficha completa do contato | Parcial |
| 03 | Vincular matrícula/veículo ao cliente | Ausente |
| 04 | Enviar email manual e consultar histórico | Ausente |
| 05 | Enviar invoices/credit notes por email | Parcial |
| 06 | PDF de invoices e download em lote | Parcial |
| 07 | Criar e reutilizar templates de job cards | Parcial |
| 08 | Corrigir horas apontadas | Parcial |
| 09 | Arrastar agendamentos no scheduler | Parcial |
| 10 | Arquivar e restaurar job cards | Ausente |
| 11 | Estatísticas pessoais no perfil | Parcial |
| 12 | Configurar categorias de trabalho/fechamento | Parcial |
| 13 | Aprovar quotes antigos de parts | Parcial |
| 14 | Recebimentos dentro da reserva/venda | Parcial |
| 15 | Formulário VRT17 | Ausente |
| 16 | Windscreen com financiamento e foto | Parcial |
| 17 | Exportar listagens em Excel | Parcial |
| 18 | Stock Check com arquivos Excel | Parcial |
| 19 | Configurações do Dashboard 2 por dealer | Parcial |
| 20 | Consultar log de categorias de veículos | Parcial |
| 21 | Gerenciar grupos de custom fields | Parcial |
| 22 | Tracking categories do Xero | Ausente |
| 23 | Criar/atualizar e sincronizar contatos no Xero | Parcial |
| 24 | Enviar compras de veículos ao Xero | Parcial |
| 25 | Baixar documento PDF do Xero | Ausente |
| 26 | API externa por dealer | Ausente |
| 27 | Assinaturas DocuSign | Ausente |
| 28 | Administrar APR e fatores de financiamento | Parcial |
| 29 | Administrar modelos, combustíveis e carrocerias | Parcial |
| 30 | Importar dealer pelo back office | Parcial |
| 31 | Exportações Gowan | Ausente; uso a confirmar |
| 32 | Cobrança de assinatura via Stripe | Parcial |

## Evidências e alcance de cada lacuna

### 01 — Mesclar contatos

**Situação:** Ausente.

Unir cadastros duplicados e transferir vínculos de vendas, job cards, veículos e transações de parts.

- Legado: [plugins/dealer/ajax/contacts/merge.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/contacts/merge.php).
- Rebuild comparado: [app/Http/Controllers/App/ContactController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/ContactController.php).

### 02 — Ficha completa do contato

**Situação:** Parcial.

Notas do contato e consulta dos veículos associados, com dados de venda/garantia. O rebuild mostra cadastro, contagens e depósitos; falta esse histórico navegável.

- Legado: [site/themes/cinch.ie/contacts/contact.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/contacts/contact.php), [site/themes/cinch.ie/vehicles/contact-side.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/vehicles/contact-side.php).
- Rebuild comparado: [app/Http/Controllers/App/ContactController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/ContactController.php), [app/Contacts/ContactData.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Contacts/ContactData.php).

### 03 — Vincular matrícula/veículo ao cliente

**Situação:** Ausente.

Criar, alterar e remover associação de matrícula ao contato, inclusive carros de oficina fora do current stock. Vincular um contato ao job card já existe; a associação reutilizável em links falta.

- Legado: [plugins/dealer/ajax/links/save.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/links/save.php), [plugins/dealer/ajax/links/delete.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/links/delete.php), [site/themes/cinch.ie/job-cards/job-card.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/job-cards/job-card.php).
- Rebuild comparado: [app/Models/Link.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Models/Link.php), [app/Models/Contact.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Models/Contact.php), [app/JobCards/SaveJobCard.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/JobCards/SaveJobCard.php).

### 04 — Enviar email manual e consultar histórico

**Situação:** Ausente.

Escrever email para contato/lead/usuário, usar templates, CC/reply-to e consultar envios registrados. Templates, IMAP e emails de automações já existem; falta o compositor e histórico nessas fichas.

- Legado: [plugins/dealer/ajax/email/sendEmail.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/email/sendEmail.php), [site/themes/cinch.ie/contacts/contact.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/contacts/contact.php).
- Rebuild comparado: [routes/app.php](C:/projects/cinch_git/app.cinch.ie-laravel/routes/app.php), [app/Http/Controllers/App/LeadController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/LeadController.php), [app/Http/Controllers/App/ContactController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/ContactController.php).

### 05 — Enviar invoices/credit notes por email

**Situação:** Parcial.

Envio de invoices de veículos, parts e serviço, e créditos, com destinatário e template. O rebuild envia SIMI e estimativa de reparo; isso não cobre o envio das invoices finais.

- Legado: [plugins/dealer/ajax/sales/email-invoice.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/sales/email-invoice.php), [plugins/dealer/ajax/parts/email-invoice.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/parts/email-invoice.php), [plugins/dealer/ajax/job-cards/email-invoice.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/job-cards/email-invoice.php).
- Rebuild comparado: [app/Http/Controllers/App/VehicleSaleDocumentController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/VehicleSaleDocumentController.php), [app/Http/Controllers/App/JobCardController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/JobCardController.php), [routes/app.php](C:/projects/cinch_git/app.cinch.ie-laravel/routes/app.php).

### 06 — PDF de invoices e download em lote

**Situação:** Parcial.

PDF comercial das invoices de veículos/parts e créditos, e seleção de múltiplas invoices para um PDF único. Já há sales sheet, SIMI, windscreen, impressão de job card e quote; a tela de financial documents é uma consulta de valores.

- Legado: [plugins/dealer/ajax/invoices/render-invoice.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/invoices/render-invoice.php), [plugins/dealer/ajax/invoices/download.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/invoices/download.php), [site/themes/cinch.ie/invoices/search.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/invoices/search.php).
- Rebuild comparado: [app/Http/Controllers/App/FinancialDocumentController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/FinancialDocumentController.php), [app/Documents](C:/projects/cinch_git/app.cinch.ie-laravel/app/Documents), [resources/js/Pages/App/FinancialDocuments/Show.vue](C:/projects/cinch_git/app.cinch.ie-laravel/resources/js/Pages/App/FinancialDocuments/Show.vue).

### 07 — Criar e reutilizar templates de job cards

**Situação:** Parcial.

Salvar um job card como template e carregar linhas/faults em outro. O rebuild importa os templates e os usa em automações, mas falta a interface para criar/remover e aplicar manualmente.

- Legado: [plugins/dealer/ajax/templates/save.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/templates/save.php), [plugins/dealer/js/dealer.js](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/js/dealer.js).
- Rebuild comparado: [app/Automations/CreateJobCardFromTemplate.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Automations/CreateJobCardFromTemplate.php), [app/Automations/AutomationCatalog.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Automations/AutomationCatalog.php), [app/Models/JobCardTemplate.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Models/JobCardTemplate.php).

### 08 — Corrigir horas apontadas

**Situação:** Parcial.

Adicionar/editar/remover apontamentos, corrigindo técnico, início e fim. Start/pause/complete do técnico já existe; falta a manutenção administrativa dos registros.

- Legado: [plugins/dealer/ajax/schedule/update_timing.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/schedule/update_timing.php), [plugins/dealer/ajax/schedule/delete_timing.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/schedule/delete_timing.php), [site/themes/cinch.ie/schedule/side.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/schedule/side.php).
- Rebuild comparado: [app/Http/Controllers/App/TechnicianJobCardTimerController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/TechnicianJobCardTimerController.php), [app/JobCards/TechnicianTimerManager.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/JobCards/TechnicianTimerManager.php).

### 09 — Arrastar agendamentos no scheduler

**Situação:** Parcial.

Mover agendamento visualmente entre horários/técnicos. O rebuild permite dia/semana/mês e edição por formulário, mas não o drag and drop do scheduler legado.

- Legado: [plugins/dealer/js/schedule.js](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/js/schedule.js).
- Rebuild comparado: [resources/js/Pages/App/Scheduler/Index.vue](C:/projects/cinch_git/app.cinch.ie-laravel/resources/js/Pages/App/Scheduler/Index.vue), [app/Scheduler/SaveScheduleEntry.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Scheduler/SaveScheduleEntry.php).

### 10 — Arquivar e restaurar job cards

**Situação:** Ausente.

Retirar job cards da operação/listagem e restaurá-los, preservando histórico e documentos. Fechar ou creditar um job card são ações diferentes e já existem.

- Legado: [plugins/dealer/ajax/job-cards/archive.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/job-cards/archive.php), [plugins/dealer/ajax/job-cards/restore.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/job-cards/restore.php).
- Rebuild comparado: [app/Http/Controllers/App/JobCardController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/JobCardController.php), [app/JobCards/JobCardLifecycle.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/JobCards/JobCardLifecycle.php).

### 11 — Estatísticas pessoais no perfil

**Situação:** Parcial.

Técnico: horas, utilização, produtividade e oportunidade perdida; vendedor: unidades, lucro, dias em stock e finance penetration, por período. Métricas semelhantes existem no dashboard/reports; falta a apresentação pessoal no perfil.

- Legado: [site/themes/cinch.ie/profile/stats.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/profile/stats.php), [site/themes/cinch.ie/profile.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/profile.php).
- Rebuild comparado: [app/Http/Controllers/App/ProfileController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/ProfileController.php), [app/Analytics/DealerPerformanceMetrics.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Analytics/DealerPerformanceMetrics.php), [app/Reports/SpecialReportData.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Reports/SpecialReportData.php).

### 12 — Configurar categorias de trabalho/fechamento

**Situação:** Parcial.

Gerenciar categorias de pipelines para job cards abertos/fechados e obrigatoriedade. O toggle closed pipelines já existe; o rebuild usa categorias canônicas e mantém pipelines de operação, sem a gestão completa das categorias do legado.

- Legado: [site/themes/cinch.ie/pipelines-categories/edit.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/pipelines-categories/edit.php), [plugins/dealer/ajax/pipelines-categories/save.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/pipelines-categories/save.php).
- Rebuild comparado: [app/Models/JobCardWorkCategory.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Models/JobCardWorkCategory.php), [app/Http/Controllers/App/JobCardPipelineController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/JobCardPipelineController.php), [app/JobCards/JobCardLifecycle.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/JobCards/JobCardLifecycle.php).

### 13 — Aprovar quotes antigos de parts

**Situação:** Parcial.

O legado cria quote de parts sem baixar estoque e aprova depois. O rebuild converte lead quotes em parts invoices, mas os parts quotes importados não têm ação própria de aprovação/conversão.

- Legado: [plugins/dealer/ajax/parts/sell.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/parts/sell.php), [plugins/dealer/ajax/invoices/approveQuote.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/invoices/approveQuote.php).
- Rebuild comparado: [app/Parts/Sales/PartSaleDocumentType.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Parts/Sales/PartSaleDocumentType.php), [app/Http/Controllers/App/PartSaleController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/PartSaleController.php), [app/Quotes/ConvertQuote.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Quotes/ConvertQuote.php).

### 14 — Recebimentos dentro da reserva/venda

**Situação:** Parcial.

Registrar múltiplos depósitos recebidos na venda, com banco/data/valor e envio por linha ao Xero. O rebuild recebe depósitos na ficha do contato e preserva dados importados da venda; falta o fluxo integrado nessa tela. Pedidos de depósito de quotes já existem.

- Legado: [plugins/dealer/ajax/sales/deposit-xero.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/sales/deposit-xero.php), [site/themes/cinch.ie/book.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/book.php), [site/themes/cinch.ie/sell.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/sell.php).
- Rebuild comparado: [app/Http/Controllers/App/ContactDepositController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/ContactDepositController.php), [app/Sales/SaveVehicleSale.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Sales/SaveVehicleSale.php), [resources/js/Pages/App/VehicleSales/Form.vue](C:/projects/cinch_git/app.cinch.ie-laravel/resources/js/Pages/App/VehicleSales/Form.vue).

### 15 — Formulário VRT17

**Situação:** Ausente.

PDF VRT17 com TAN, período, estoque inicial/compras/vendas/final e anexos, mais exportação específica. O relatório Stock Number History já existe e fornece parte dos dados; falta o documento específico.

- Legado: [plugins/dealer/ajax/print/vrt17.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/print/vrt17.php), [plugins/dealer/ajax/vrt17/export.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/vrt17/export.php), [site/themes/cinch.ie/vrt17.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/vrt17.php).
- Rebuild comparado: [app/Reports/ReportSection.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Reports/ReportSection.php), [app/Http/Controllers/App/ReportController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/ReportController.php), [app/Documents](C:/projects/cinch_git/app.cinch.ie-laravel/app/Documents).

### 16 — Windscreen com financiamento e foto

**Situação:** Parcial.

Parcelas/APR/entrada na ficha de para-brisa e foto no formato portrait. O PDF nas duas orientações e o cálculo de financiamento no Uploader já existem; falta incluir essas informações no documento.

- Legado: [plugins/dealer/ajax/print/windscreen.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/print/windscreen.php), [plugins/dealer/ajax/print/portrait-windscreen.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/print/portrait-windscreen.php).
- Rebuild comparado: [app/Documents/VehicleWindscreenPdf.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Documents/VehicleWindscreenPdf.php), [resources/views/vehicles/windscreen.blade.php](C:/projects/cinch_git/app.cinch.ie-laravel/resources/views/vehicles/windscreen.blade.php), [app/Vehicles/VehicleAdvertFinance.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Vehicles/VehicleAdvertFinance.php).

### 17 — Exportar listagens em Excel

**Situação:** Parcial.

Exportação direta das listagens de current stock, sold stock, contatos, job cards, catálogo de parts e invoices, respeitando seleção/filtros/colunas conforme cada tela. O rebuild exporta reports e profit/loss em CSV; não possui todos os atalhos/XLSX equivalentes.

- Legado: [plugins/dealer/ajax/vehicles/export.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/vehicles/export.php), [plugins/dealer/ajax/contacts/export.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/contacts/export.php), [plugins/dealer/ajax/job-cards/export.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/job-cards/export.php), [plugins/dealer/ajax/invoices/export.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/invoices/export.php), [plugins/dealer/ajax/sold-cars/export.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/sold-cars/export.php), [plugins/dealer/ajax/parts/export.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/parts/export.php).
- Rebuild comparado: [routes/app.php](C:/projects/cinch_git/app.cinch.ie-laravel/routes/app.php), [app/Http/Controllers/App/ReportController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/ReportController.php), [app/Http/Controllers/App/ProfitLossController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/ProfitLossController.php).

### 18 — Stock Check com arquivos Excel

**Situação:** Parcial.

Receber planilhas de lenders .xlsx/.xls e baixar conciliação .xlsx. Comparação de múltiplos lenders e aplicação de saldos já estão disponíveis, usando CSV.

- Legado: [site/themes/cinch.ie/stock-check/stock-check.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/stock-check/stock-check.php).
- Rebuild comparado: [app/Http/Controllers/App/StockCheckController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/StockCheckController.php), [app/StockChecks/ReconcileStock.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/StockChecks/ReconcileStock.php).

### 19 — Configurações do Dashboard 2 por dealer

**Situação:** Parcial.

Escolher categorias retail, custos excluídos do lucro, inclusão de finance subsidy e categorias de reconditioning. O rebuild importa e lê parte dessas configurações, mas não oferece a tela para alterá-las; o recorte específico de reconditioning também precisa de paridade.

- Legado: [site/themes/cinch.ie/dashboard2.0/settings.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/dashboard2.0/settings.php), [site/themes/cinch.ie/dashboard2.0.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/dashboard2.0.php).
- Rebuild comparado: [app/Analytics/DealerPerformanceMetrics.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Analytics/DealerPerformanceMetrics.php), [app/Analytics/DashboardOptions.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Analytics/DashboardOptions.php), [app/Http/Controllers/App/PerformanceDashboardController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/PerformanceDashboardController.php).

### 20 — Consultar log de categorias de veículos

**Situação:** Parcial.

Visualizar quem alterou uma categoria e quais valores foram alterados. O rebuild já grava VehicleTypeLog, mas falta a consulta na interface.

- Legado: [plugins/dealer/ajax/vehicle-types/log.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/vehicle-types/log.php), [site/themes/cinch.ie/vehicle-types/search.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/vehicle-types/search.php).
- Rebuild comparado: [app/Http/Controllers/App/VehicleCategoryController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/VehicleCategoryController.php), [resources/js/Pages/App/VehicleCategories/Form.vue](C:/projects/cinch_git/app.cinch.ie-laravel/resources/js/Pages/App/VehicleCategories/Form.vue).

### 21 — Gerenciar grupos de custom fields

**Situação:** Parcial.

Renomear/ativar/inativar grupos de campos personalizados como cadastro próprio. O rebuild cria categorias automaticamente ao salvar campos e permite usá-las; falta a gestão independente dos grupos.

- Legado: [plugins/dealer/ajax/custom-categories/save.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/custom-categories/save.php), [site/themes/cinch.ie/custom-categories/edit.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/custom-categories/edit.php).
- Rebuild comparado: [app/Http/Controllers/App/CustomFieldController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/CustomFieldController.php), [app/Models/CustomCategory.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Models/CustomCategory.php).

### 22 — Tracking categories do Xero

**Situação:** Ausente.

Selecionar categorias/opções de tracking e enviá-las nas linhas de invoices de veículos, parts e job cards.

- Legado: [plugins/dealer/ajax/xero/tracking-categories.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/xero/tracking-categories.php), [plugins/dealer/ajax/xero/tracking.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/xero/tracking.php), [plugins/dealer/ajax/vehicles/xero.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/vehicles/xero.php), [plugins/dealer/ajax/parts/xero.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/parts/xero.php), [plugins/dealer/ajax/job-cards/xero.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/job-cards/xero.php).
- Rebuild comparado: [app/Integrations/XeroDocumentPayload.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Integrations/XeroDocumentPayload.php), [app/Integrations/XeroAccountingClient.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Integrations/XeroAccountingClient.php).

### 23 — Criar/atualizar e sincronizar contatos no Xero

**Situação:** Parcial.

Sincronizar contato ao salvar e executar sincronização em lote por dealer pelo back office. Buscar e vincular a um contato Xero existente já está implementado.

- Legado: [plugins/dealer/ajax/contacts/save.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/contacts/save.php), [plugins/dealer/admin/ajax/xero-contacts-sync/run.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/admin/ajax/xero-contacts-sync/run.php), [plugins/dealer/admin/xero-contacts-sync.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/admin/xero-contacts-sync.php).
- Rebuild comparado: [app/Http/Controllers/App/ContactController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/ContactController.php), [app/Http/Controllers/App/XeroSyncController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/XeroSyncController.php), [app/Integrations/XeroDocumentPayload.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Integrations/XeroDocumentPayload.php).

### 24 — Enviar compras de veículos ao Xero

**Situação:** Parcial.

Gerar purchase bill do veículo e persistir vínculo remoto. O rebuild envia financial documents emitidos; falta o documento/fluxo correspondente à compra do veículo. Compras de parts já possuem documentos.

- Legado: [plugins/dealer/ajax/vehicles/xero.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/vehicles/xero.php).
- Rebuild comparado: [app/Integrations/XeroDocumentPayload.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Integrations/XeroDocumentPayload.php), [app/FinancialDocuments/FinancialDocumentData.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/FinancialDocuments/FinancialDocumentData.php), [app/Http/Controllers/App/VehicleController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/VehicleController.php).

### 25 — Baixar documento PDF do Xero

**Situação:** Ausente.

Obter a invoice/credit note original no Xero, especialmente na venda de parts, usando o vínculo remoto. Exibir estado e referência Xero já existe.

- Legado: [plugins/dealer/ajax/xero/download-invoice.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/xero/download-invoice.php).
- Rebuild comparado: [app/Http/Controllers/App/XeroSyncController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/XeroSyncController.php), [app/Integrations/XeroAccountingClient.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Integrations/XeroAccountingClient.php).

### 26 — API externa por dealer

**Situação:** Ausente.

Endpoint para consumidores externos consultarem veículos anunciados, contatos/clientes/fornecedores, VAT, listas de stock e modelos, com configuração de acesso por dealer. Website Details e Uploader tratam os dados, mas não substituem a API.

- Legado: [plugins/dealer/sections/api.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/sections/api.php), [plugins/dealer/classes/api.class.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/classes/api.class.php), [site/themes/cinch.ie/integrations.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/integrations.php).
- Rebuild comparado: [routes/app.php](C:/projects/cinch_git/app.cinch.ie-laravel/routes/app.php), [routes/web.php](C:/projects/cinch_git/app.cinch.ie-laravel/routes/web.php), [app/Http/Controllers/App/IntegrationController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/IntegrationController.php).

### 27 — Assinaturas DocuSign

**Situação:** Ausente.

Conectar/desconectar conta por dealer e enviar SIMI e invoice de job card para assinatura. Há chamadas e botões ativos no legado; email/PDF SIMI já existe no rebuild, assinatura não.

- Legado: [plugins/dealer/sections/docusign.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/sections/docusign.php), [plugins/dealer/ajax/vehicles/send-simi.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/vehicles/send-simi.php), [plugins/dealer/ajax/job-cards/email-invoice.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/job-cards/email-invoice.php), [site/themes/cinch.ie/integrations.php](C:/projects/cinch_git/app.cinch.ie/site/themes/cinch.ie/integrations.php).
- Rebuild comparado: [app/Http/Controllers/App/IntegrationController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/IntegrationController.php), [app/Http/Controllers/App/VehicleSaleDocumentController.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Http/Controllers/App/VehicleSaleDocumentController.php), [routes/app.php](C:/projects/cinch_git/app.cinch.ie-laravel/routes/app.php).

### 28 — Administrar APR e fatores de financiamento

**Situação:** Parcial.

Adicionar/remover APR e fatores por prazo no back office. O rebuild importa e utiliza o catálogo no Uploader/quotes, mas não possui o cadastro administrativo.

- Legado: [system/admin/aprs.php](C:/projects/cinch_git/app.cinch.ie/system/admin/aprs.php), [plugins/dealer/admin/ajax/aprs/save.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/admin/ajax/aprs/save.php), [plugins/dealer/admin/ajax/aprs/delete.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/admin/ajax/aprs/delete.php).
- Rebuild comparado: [app/Models/Apr.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Models/Apr.php), [app/Vehicles/VehicleAdvertFinance.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Vehicles/VehicleAdvertFinance.php), [routes/admin.php](C:/projects/cinch_git/app.cinch.ie-laravel/routes/admin.php).

### 29 — Administrar modelos, combustíveis e carrocerias

**Situação:** Parcial.

Manter Makes & Models e Fuel & Body Types, incluindo correspondência Motorcheck. As opções importadas são consumidas pelo rebuild, sem tela administrativa equivalente.

- Legado: [system/admin/models.php](C:/projects/cinch_git/app.cinch.ie/system/admin/models.php), [system/admin/fuels.php](C:/projects/cinch_git/app.cinch.ie/system/admin/fuels.php), [plugins/dealer/admin/ajax/models/save.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/admin/ajax/models/save.php).
- Rebuild comparado: [app/Models/VehicleModel.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Models/VehicleModel.php), [app/Vehicles/VehicleOptions.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Vehicles/VehicleOptions.php), [routes/admin.php](C:/projects/cinch_git/app.cinch.ie-laravel/routes/admin.php).

### 30 — Importar dealer pelo back office

**Situação:** Parcial.

Wizard/upload de pacotes H2O V3 e etapas de importação de contatos, stock, parts, job cards, custos, finance e cadastros. O rebuild tem importação técnica por comando; falta a experiência administrativa e a confirmação de compatibilidade com esses pacotes.

- Legado: [plugins/dealer/admin/import.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/admin/import.php), [plugins/dealer/admin/ajax/import](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/admin/ajax/import), [plugins/dealer/admin/ajax/dealers/import.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/admin/ajax/dealers/import.php).
- Rebuild comparado: [app/Console/Commands/ImportLegacyDatabase.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Console/Commands/ImportLegacyDatabase.php), [routes/admin.php](C:/projects/cinch_git/app.cinch.ie-laravel/routes/admin.php).

### 31 — Exportações Gowan

**Situação:** Ausente; uso a confirmar.

Exports de clientes/consentimentos, parts, labour e apontamentos, envio SFTP e reprocessamento histórico. Scripts são específicos, inclusive para dealer 11; a agenda/uso em produção não está demonstrada pelo checkout.

- Legado: [plugins/gowan/gowan-export.php](C:/projects/cinch_git/app.cinch.ie/plugins/gowan/gowan-export.php), [plugins/gowan/gowan-weekly.php](C:/projects/cinch_git/app.cinch.ie/plugins/gowan/gowan-weekly.php), [plugins/gowan/gowan-labour.php](C:/projects/cinch_git/app.cinch.ie/plugins/gowan/gowan-labour.php), [plugins/gowan/gowan-timelog.php](C:/projects/cinch_git/app.cinch.ie/plugins/gowan/gowan-timelog.php), [plugins/gowan/gowan-historical.php](C:/projects/cinch_git/app.cinch.ie/plugins/gowan/gowan-historical.php).
- Rebuild comparado: [routes/console.php](C:/projects/cinch_git/app.cinch.ie-laravel/routes/console.php), [app/Console/Commands](C:/projects/cinch_git/app.cinch.ie-laravel/app/Console/Commands), [app/Integrations](C:/projects/cinch_git/app.cinch.ie-laravel/app/Integrations).

### 32 — Cobrança de assinatura via Stripe

**Situação:** Parcial.

Cadastrar método de pagamento, selecionar/trocar plano e criar/atualizar assinatura no Stripe. Cadastro local de planos/assinaturas no admin já existe; falta a cobrança integrada e autosserviço do dealer.

- Legado: [plugins/dealer/ajax/dealer/add-payment-method.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/dealer/add-payment-method.php), [plugins/dealer/ajax/dealer/select-plan.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/dealer/select-plan.php), [plugins/dealer/ajax/dealer/change-plan.php](C:/projects/cinch_git/app.cinch.ie/plugins/dealer/ajax/dealer/change-plan.php).
- Rebuild comparado: [app/Admin/DealerSubscriptionManager.php](C:/projects/cinch_git/app.cinch.ie-laravel/app/Admin/DealerSubscriptionManager.php), [routes/admin.php](C:/projects/cinch_git/app.cinch.ie-laravel/routes/admin.php), [routes/app.php](C:/projects/cinch_git/app.cinch.ie-laravel/routes/app.php).

## Código antigo ou uso operacional a confirmar

Estes dois casos não entram na contagem de 32 lacunas:

- **U1 — Ausências por intervalo, como cadastro separado:** há tabela/modelo e endpoints de salvar/remover ausências no legado, mas o bloco “Absences” em `site/themes/cinch.ie/users/edit.php` está comentado. A disponibilidade/férias/indisponibilidade por dia já existe no rebuild em Technician Hours. Confirmar se algum outro fluxo ativo usa o cadastro antigo antes de restaurá-lo.
- **U2 — Criação automática de dealer a partir de pedidos do site H2O:** `plugins/gowan/checknewdealer.php` lê pedidos pendentes e chama o cadastro administrativo. O rebuild importa `new_dealer_requests`, mas não foi localizado consumidor agendado. Confirmar se o site ainda produz esses pedidos e se o script é executado antes de incluir esse fluxo.

A opção de PIN também aparece no legado, mas a validação de PIN de `schedule/startstop.php` está comentada. Não foi contabilizada como autenticação funcional a migrar. O cadastro de PIN já existe no rebuild.

## Recursos já encontrados no rebuild

Não são pendências de implementação integral:

- Uploader: anúncio, fotos, imagem principal/ordem e opções de financiamento.
- Website Details: preços, descrição, características e destaques.
- Current stock e sold stock; detalhes do veículo dentro da venda; intervalo de datas do sold stock.
- SIMI: flag por dealer, PDF e envio por email; sales sheet e seleção de template por dealer.
- Closed pipelines: flag por dealer e cálculo do indicador; ver ID 12 para gestão de categorias.
- Lead quotes: tipos sales/service, cópia, trade-in, conversão em venda/job card/parts, documentos e pedidos de depósito.
- Parts sales/purchases, créditos parciais, devolução ao estoque e preview de compra CSV; ver ID 13 para quotes antigos de parts.
- Job cards: linhas, inspeção, documentos, envio ao técnico, timer start/pause/complete, aprovação, fechamento e crédito; estimativa e seu email.
- Cadastros de VAT, substituição de taxa com migração de defaults de parts/custos, presets por dealer.
- Workshop hours, breaks e Technician Hours com Available/Unavailable/Holiday e propagação de horários.
- Dashboards, metas, comparação de períodos, profit/loss, depreciação de parts e warranty exposure.
- Reports configuráveis, CSV e impressão; stock check por CSV.
- Views, custom fields, custos, payment partners, teclados e listas de stock.
- Motorcheck, IMAP, automações de stock/workshop, reminders, notificações e conversas com anexos.
- Xero: OAuth, mapeamento de contas, busca/vínculo de contato, envio de documentos e depósito do contato, inspeção de tentativas e estado remoto.
- Admin: dealers, planos, configuração de email e impersonation.

Esses recursos podem precisar de reconciliação funcional/visual com dados reais. Isso é um trabalho de validação separado das funcionalidades ausentes desta lista.

## Como escolher relevância

- **Fluxos cotidianos:** 01–10, 13–14, 17–18.
- **Gestão e análise:** 11–12, 19–21.
- **Documentos específicos:** 15–16 e 27, conforme uso de VRT17, financiamento e assinatura.
- **Integração contábil:** 22–25, conforme uso do Xero.
- **Publicação de estoque e configuração de catálogo:** 26, 28–29.
- **Onboarding, grupo/fabricante e receita da plataforma:** 30–32; U2 somente após confirmar uso.

Para definir um primeiro lote, avaliar 02/03 (histórico do cliente), 05/06 (documentos finais), 07/08 (operação da oficina), 14 (recebimentos) e 19 (configurações de indicadores). Se o site consumir a API do legado, 26 passa a ser dependência para a troca do sistema. Gowan, DocuSign, VRT17 e Stripe dependem de confirmar quais dealers/fluxos os utilizam.

Durante a auditoria inicial não houve implementação. As entregas posteriores estão registradas nas atualizações e relatórios vinculados no início deste documento.


</details>
