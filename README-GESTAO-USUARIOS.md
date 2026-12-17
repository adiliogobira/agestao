# Gestão de usuários do estabelecimento

## Funcionalidades
- Listagem, cadastro e edição de usuários restritos ao estabelecimento do administrador autenticado.
- Perfis: Administrador, Gerente, Operador de caixa e Usuário.
- Novos usuários são criados como `PENDING_ACTIVATION` e recebem link manual de ativação exibido ao administrador.
- Link de ativação contém token aleatório de 256 bits; somente o SHA-256 é persistido; validade de 48 horas; uso único.
- O colaborador define sua senha (mínimo 12 caracteres) no próprio link.
- O administrador pode desativar/reativar usuários e gerar novo link para convites pendentes.
- A coluna `usuario.ativo` continua representando a liberação financeira do estabelecimento. `status_usuario` representa a situação individual da conta.

## Aplicação
Faça backup do banco e publique os arquivos mantendo a estrutura. Depois execute:

```bash
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console cache:clear --env=prod
php bin/console debug:router | grep '^user_'
```

A área fica disponível em `/usuarios` para usuários com `ROLE_ADMIN`.

## Observações
- Não há envio de e-mail nesta versão. O administrador deve copiar e entregar o link pessoal por canal seguro.
- O endereço gerado utiliza o host da requisição. Em produção, acesse o sistema pelo domínio HTTPS definitivo antes de gerar o convite.
- A ativação individual não libera um estabelecimento bloqueado financeiramente. Essa regra permanece separada e continua sob controle do faturamento da plataforma.
