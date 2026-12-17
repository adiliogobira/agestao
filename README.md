# AG Gestão Comercial — MVP técnico

Base de aplicação para PHP 8.4, Symfony 7, Doctrine ORM, MySQL e Twig/Bootstrap 5.

## Instalação
1. Crie um projeto Symfony 7 (`symfony new ag-gestao-comercial --webapp`).
2. Copie o conteúdo deste pacote para a raiz do projeto, preservando os diretórios.
3. Ajuste `DATABASE_URL` no `.env.local`.
4. Execute `composer install` e `php bin/console doctrine:migrations:migrate`.
5. Configure o servidor web apontando o document root para `public/`.

Este pacote é uma base de implementação do MVP e não substitui a configuração do projeto Symfony criado pelo Composer. Revise os parâmetros de segurança, regras fiscais e dados do estabelecimento antes de uso comercial.

## Decisões
- Monólito modular; tenant por `estabelecimento_id`.
- Upload privado em `var/private`; nunca publicar certificados em `public/`.
- Certificados armazenados fora do webroot; em produção, criptografar segredos e restringir permissões.
- XML gerado pelo adaptador de demonstração é rascunho não autorizado.
- Venda e pagamentos devem ser confirmados em transação.
- Não há testes automatizados neste pacote, conforme solicitado.

## Front-end (Bootstrap 5 + jQuery + AJAX)
- Layout em `templates/base.html.twig`, navegação em `templates/partials/_nav.html.twig` e área de feedback em `templates/partials/_feedback.html.twig`.
- Estáticos próprios em `public/static/ag/` (`css/ag.css`, `js/ag.js`, `js/pdv.js`). Não passam pelo AssetMapper.
- Bootstrap 5.3.3, Bootstrap Icons, jQuery 3.7.1 e Inter via CDN.
- Formulários com `data-ajax` são enviados por jQuery. Sucesso mostra toast; erro abre o modal `#agErrorModal`.
- Os controllers usam `App\Module\Shared\Http\AjaxResponder`: quando a requisição vem por XHR, respondem JSON (`{ok, message, errors, redirect?}`). Sem XHR, o fluxo tradicional com redirect continua funcionando.
- Eventos úteis: `ag:success` e `ag:error` disparados no formulário.
- `data-table-filter="#id-da-tabela"` filtra linhas `tr[data-search]`.
- Login continua em POST tradicional, porque o firewall do Symfony trata o redirecionamento.
