# Integrações e back office — entrega do rebuild

Data: 2026-10-07. Implementação na `main`, com commits locais. Referência: itens 22–31 da auditoria de funcionalidades ocultas de 2026-10-06.

## Funcionalidades entregues

| ID | Funcionalidade | Onde acessar / comportamento |
| --- | --- | --- |
| 22 | Tracking categories do Xero | Tela Xero: consultar categorias/opções e enviar o tracking nas linhas dos documentos. |
| 23 | Sincronização de contatos | Integrações: configurar sincronização automática ao salvar; contato: sincronizar manualmente; back office, editar dealer: sincronização em lote. |
| 24 | Compra de veículo no Xero | Detalhes do veículo: preparar bill de compra com fornecedor, valores e snapshot financeiro, usando o fluxo de envio Xero. |
| 25 | PDFs originais do Xero | Download de invoices/credit notes a partir de documentos e histórico Xero, inclusive vínculos importados sem tentativa local registrada. |
| 26 | API externa do dealer | Integrações → Dealer API: chave exibida uma vez, escopos, IPs permitidos e histórico de acessos. POST `/api` mantém o envelope de consulta legado; GET `/api/v1/{resource}` oferece consultas paginadas. |
| 27 | DocuSign | Integrações: conectar conta por dealer. Venda: assinatura SIMI; job card: assinatura de invoice emitida. Histórico, atualização de estado, reconciliação de envio incerto e PDF concluído. |
| 28 | APR e fatores | Back office → Catalogue: cadastro/edição/arquivamento de APR e fatores de financiamento para 3, 4 e 5 anos. |
| 29 | Catálogo de veículos | Back office → Catalogue: makes/models, combustíveis, carrocerias e correspondências Motorcheck. Opções arquivadas deixam de ser oferecidas em novos cadastros. |
| 30 | Importação de dealer | Back office → Dealer imports: upload ZIP contendo JSON H2O V3, validação e preview, confirmação de execução em fila, histórico e remapeamento dos IDs para o dealer de destino. |
| 31 | Gowan | Integrações → Gowan: configurar dealer/franquias, gerar CSVs de clientes, peças, mão de obra e horas por período, consultar histórico, baixar e enviar por SFTP. Agendamento opcional e reprocessamento histórico. |

O item 32 (Stripe) foi excluído por solicitação do usuário em 2026-10-07. Não existem telas, rotas, configurações ou serviços de cobrança Stripe neste lote. A migração de limpeza removeu as cinco tabelas novas de cobrança que não tinham atividade. Os planos e assinaturas locais continuam disponíveis no back office. O campo histórico `dealers.stripe_id` permanece como metadado do schema legado, sem consumidor de cobrança.

## Configuração e ativação

### Xero

Usa a conexão OAuth e o mapeamento de contas existentes por dealer. Confirmar tracking, fornecedores e contatos antes de enviar documentos. A sincronização de contatos é configurável; uma falha externa fica registrada para acompanhamento, sem impedir o salvamento local do contato.

### DocuSign

Configurar `DOCUSIGN_CLIENT_ID`, `DOCUSIGN_CLIENT_SECRET`, `DOCUSIGN_ENVIRONMENT` e `DOCUSIGN_REDIRECT_URI`. O callback é `/app/integrations/docusign/callback`; cada dealer concede acesso explicitamente. Consulte [os detalhes do DocuSign](rebuild-docusign-2026-10-06.md).

### API

Habilitar apenas os escopos necessários e gerar a chave no painel. A rotação revoga a chave anterior e seus links de fotos. Estoque divulgado contém apenas veículos anunciados; dados de contatos exigem seu próprio escopo. A API é de consulta, com paginação, limite de requisições e acesso restrito ao dealer da chave.

### Gowan

Configurar código/nome do dealer e revisar o mapeamento de códigos de peças para franquias. O envio requer as variáveis `GOWAN_SFTP_*`, incluindo o fingerprint da chave do servidor. Os arquivos são privados; downloads e envios exigem permissão e dealer correspondente.

Geração automática e SFTP são opções separadas, desativadas por padrão. A agenda roda às 01:15 no fuso configurado: clientes do dia anterior; no domingo, peças/mão de obra/horas da segunda ao sábado anteriores. O reprocessamento usa o intervalo informado. A geração usa snapshots financeiros emitidos quando disponíveis, créditos com sinal negativo e apontamentos do técnico que efetivamente registrou as horas.

### Importação

O pacote deve seguir os módulos H2O V3 reconhecidos pelo preview. A execução exige destino sem dados operacionais conflitantes e ocorre em transação. Usuários importados não recebem credenciais antigas; imagens não são baixadas de URLs do pacote e caminhos externos de logo são ignorados. Revisar o preview e validar os dados do dealer após a conclusão.

### Runtime local

Migrações de compra Xero, catálogo/importação, API/Gowan e DocuSign aplicadas, assim como a remoção das tabelas Stripe sem atividade. O serviço `integrations-worker` usa a fila `integrations-long`, com timeout próprio para imports/exports. Os serviços `queue` e `scheduler` também estão ativos.

## Verificação

Os testes usam SQLite em memória e respostas HTTP/SFTP simuladas; não foram enviados documentos, assinaturas ou cobranças reais. A revisão incluiu isolamento entre dealers, downloads privados, rotação de chaves, retries sem duplicação, snapshots financeiros e importação transacional.

Gates finais aprovados: suíte completa com 451 testes e 4.428 assertions (SQLite em memória), checagem TypeScript, build de produção, Pint e git diff --check. Login local respondeu HTTP 200. Nenhuma validação com credenciais reais de DocuSign ou SFTP foi executada; a ativação operacional depende das configurações acima.

Dependências atualizadas: adapter SFTP e correções de segurança de Laravel, CommonMark e Flysystem. O audit do Composer após a atualização não encontrou advisories.
