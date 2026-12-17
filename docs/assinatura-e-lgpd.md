# Assinatura (Mercado Pago) e LGPD

## Fluxo da assinatura

| Situação | O que acontece |
|---|---|
| Visitante | Vê os planos (tabela `plano`) na landing e acessa a plataforma pelo login. |
| Estabelecimento novo | Nasce com `status_acesso = PENDING_PAYMENT`: o login fica bloqueado até o pagamento. |
| Escolhe o plano | Cobrança recebe `plano_id` e `valor_mensal` do plano escolhido. |
| Paga com cartão | Checkout transparente (Card Payment Brick) gera um token; o sistema cria a assinatura recorrente mensal no Mercado Pago. Cada cobrança aprovada (webhook `payment`) estende o período. |
| Paga com PIX | O sistema gera a fatura do mês e a cobrança PIX; a tela mostra QR Code e copia-e-cola e atualiza sozinha quando o pagamento for aprovado. |
| Período vence | Dentro da tolerância (`BILLING_TOLERANCIA_DIAS`) fica em atraso. Depois, o acesso é suspenso (`status_acesso = SUSPENDED`) e o login é bloqueado. |
| Renovação com acesso bloqueado | Em `/renovar`, o usuário comprova e-mail e senha (sem abrir sessão de login) e acessa só a tela de assinatura. |

O bloqueio está no `EstablishmentUserChecker`: login só entra com `status_acesso = ACTIVE`.

## Configurar o Mercado Pago

1. No painel de desenvolvedores, pegue o **Access Token** e a **Public Key** (use as credenciais de teste primeiro).
2. Em **Webhooks**, cadastre a URL `APP_PUBLIC_URL/webhooks/mercadopago` e marque os eventos `payment` e `subscription_preapproval`.
3. Copie o **segredo de assinatura** do webhook para `MERCADOPAGO_WEBHOOK_SECRET`.
4. Configure as variáveis no `.env` (ver `.env.example`).

## Rotina diária

Agende a varredura de vencimentos (cron, uma vez por dia):

```bash
php bin/console app:billing:verificar
```

Ela suspende acessos vencidos além da tolerância e marca faturas abertas vencidas como `OVERDUE`.

## LGPD

- **Aceite de termo:** usuário logado sem aceite da versão atual é levado a `/lgpd/aceitar` antes de usar o painel. Trocar `LGPD_VERSAO` pede novo aceite a todos.
- **Painel LGPD** (menu): exportar os dados de um cliente em JSON, anonimizar, e ver o registro de ações.
- **Anonimização:** remove nome, CPF (substituído por marcador único), RG, data de nascimento, contatos, senha e endereços do cliente. Nas vendas, o nome vira "Cliente anonimizado". Documentos fiscais já autorizados e a escrituração são mantidos pelo prazo legal de guarda.
- **Política de privacidade:** `/privacidade`, com o e-mail do DPO (`LGPD_DPO_EMAIL`).
- **Contato:** o formulário exige consentimento explícito e guarda o aceite.

## Limites e pontos para revisar

- **PIX recorrente automático (Pix Automático) não está implementado.** O PIX é cobrado mês a mês; a renovação depende do pagamento de cada fatura. Verifique se a sua conta tem o Pix Automático disponível antes de oferecê-lo.
- **Brick de cartão e API de assinatura** foram escritos conforme a documentação pública do Mercado Pago, mas não foram testados contra a API real. Teste com as credenciais de teste antes de cobrar.
- **Assinatura da notificação:** a validação usa o cabeçalho `x-signature` com `x-request-id`. Sem o segredo configurado, o webhook recusa tudo, de propósito.
- **Reativação:** um pagamento aprovado reativa o estabelecimento inteiro, o mesmo comportamento da confirmação manual já existente.
- **Sem limite de tentativas em `/renovar`:** vale colocar limitação de requisições antes de publicar.
- **Texto jurídico:** a política de privacidade e o termo são modelos. Antes do uso comercial, revise com profissional jurídico e defina o prazo de guarda dos documentos.
- **Planos:** a landing mostra o que está na tabela `plano`. O cadastro de planos ainda é feito direto no banco.
