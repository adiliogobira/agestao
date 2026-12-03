# AG Platform — faturamento e invoices

Este complemento foi construído com base no ZIP enviado pelo usuário:
- Symfony 7.4
- Doctrine DBAL/ORM
- Twig + Bootstrap 5.3
- jQuery e padrão `form[data-ajax]` / `AjaxResponder`
- usuários de estabelecimento identificados por `usuario.estabelecimento_id`

## Arquivos
- `src/Module/Platform/Controller/BillingController.php`
- `src/Module/Platform/Controller/InvoiceController.php`
- `templates/platform/base.html.twig`
- `templates/platform/billing/index.html.twig`
- `templates/platform/billing/edit.html.twig`
- `templates/platform/invoice/index.html.twig`
- `migrations/Version20261202000200.php`

## Instalação
Copie `src/`, `templates/` e `migrations/` para a raiz do projeto, preservando a estrutura.
Mescle manualmente o snippet de segurança. Não substitua seu `security.yaml`.

Antes de executar:
1. Garanta que o firewall `platform` usa um provider independente para PlatformUser.
2. Garanta que a rota `platform_login` e `platform_logout` estejam implementadas.
3. Configure `MAILER_DSN` em `.env.local`.
4. Execute `php bin/console cache:clear`.
5. Execute `php bin/console doctrine:migrations:status`.
6. Faça backup e execute `php bin/console doctrine:migrations:migrate`.

## Limitações explícitas desta entrega
- A tabela de configuração é criada por estabelecimento identificado a partir de `usuario.estabelecimento_id`.
- A tela de faturamento configura valor, plano, vencimento, e-mail, trial e status.
- A tela de invoices lista cobranças existentes e envia lembrete por e-mail com registro de tentativa.
- A migration não gera invoices automaticamente.
- Não existe nesta entrega integração com gateway, tokenização de cartão, cobrança recorrente real,
  webhook, conciliação bancária nem suspensão automática. Esses recursos precisam ser implementados
  no adaptador do gateway escolhido. Não armazene dados de cartão no banco do AG.
- O status da invoice deve ser atualizado somente após confirmação autenticada do gateway.
- O template de notificação é um lembrete, não contém link de pagamento, porque ainda não há URL
  de checkout/link de fatura do provedor.
- O menu da área platform tem saída apontando para `app_logout` como fallback visual; configure
  `platform_logout` como ação de logout no seu firewall e ajuste o link do menu para ele.

## Observação de segurança
Os controllers estão protegidos por `ROLE_SUPER_ADMIN`, mas a autenticação só ficará completa
quando o provider/firewall/entidade PlatformUser e suas rotas de login forem configurados.
Não libere `/platform` ao firewall operacional.
