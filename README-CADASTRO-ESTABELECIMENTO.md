# Cadastro de estabelecimento e primeira fatura

## Fluxo implementado
1. `GET/POST /cadastro`: formulário público com dados do estabelecimento e do usuário administrador.
2. O cadastro cria `estabelecimento`, `usuario` inativo, configuração fiscal básica, configuração de cobrança e primeira invoice `OPEN` dentro de uma transação.
3. O sistema envia por e-mail os dados da fatura e registra a tentativa em `platform_invoice_notification`.
4. O usuário operacional é recusado pelo `EstablishmentUserChecker` enquanto `usuario.ativo = 0`.
5. O SUPER_ADMIN pode confirmar o recebimento real na tela de invoices. A confirmação altera a invoice para `PAID`, ativa a assinatura e ativa os usuários do estabelecimento.

## Instalação
Faça backup do banco e copie os diretórios/arquivos do ZIP para o projeto, preservando a estrutura. Depois configure `.env.local`:

```dotenv
MAILER_DSN=smtp://...
PLATFORM_MONTHLY_PRICE=VALOR_MENSAL_REAL
PLATFORM_PAYMENT_INSTRUCTIONS="Chave PIX ou instrução/link real de pagamento"
PLATFORM_MAILER_FROM="endereco-remetente-validado@seudominio.com.br"
```

Configure também o `DATABASE_URL` e `APP_SECRET` já utilizados no projeto.

Execute:

```bash
php bin/console doctrine:migrations:status
php bin/console doctrine:migrations:migrate
php bin/console cache:clear
php bin/console debug:router | grep -E 'cadastro|platform_invoice'
```

O valor `PLATFORM_MONTHLY_PRICE` precisa ser maior que zero. O cadastro fica indisponível se estiver `0.00`, para evitar emitir faturas com valor incorreto.

## Limite importante desta versão
A fatura é criada e enviada por e-mail, mas o projeto fornecido não contém integração com gateway. A confirmação do pagamento nesta entrega é manual pelo SUPER_ADMIN, após conferir o recebimento no banco/conta. Não é um webhook e não representa conciliação automática. Para cobrança online/recorrente e confirmação automática, é necessário escolher e integrar o provedor (por exemplo, Asaas ou Mercado Pago), com checkout, identificador de cobrança, webhook autenticado, idempotência e conciliação. Não liberar acesso com base em retorno do navegador ou em clique do cliente.

O acesso do estabelecimento começa bloqueado. A confirmação manual de invoice ativa todos os usuários daquele estabelecimento.
