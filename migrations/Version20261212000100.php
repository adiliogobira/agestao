<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Gestão de usuários por estabelecimento e ativação de contas por link de uso único.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE usuario
            ADD status_usuario VARCHAR(30) NOT NULL DEFAULT 'ACTIVE',
            ADD activation_token_hash CHAR(64) DEFAULT NULL,
            ADD activation_expires_at DATETIME DEFAULT NULL,
            ADD ativado_em DATETIME DEFAULT NULL,
            ADD INDEX IDX_USUARIO_TENANT_STATUS (estabelecimento_id, status_usuario),
            ADD UNIQUE INDEX UNIQ_USUARIO_ACTIVATION_TOKEN (activation_token_hash)");

        // Usuários já existentes continuam com o estado individual ativo.
        // A coluna `ativo` permanece reservada ao bloqueio/liberação financeira do estabelecimento.
        $this->addSql("UPDATE usuario SET status_usuario = 'ACTIVE' WHERE status_usuario IS NULL OR status_usuario = ''");

        // Garante um administrador inicial por estabelecimento legado, sem substituir um admin já existente.
        $this->addSql("UPDATE usuario u
            INNER JOIN (SELECT estabelecimento_id, MIN(id) AS primeiro_id FROM usuario GROUP BY estabelecimento_id) p
                ON p.primeiro_id = u.id
            LEFT JOIN usuario admin_existente
                ON admin_existente.estabelecimento_id = u.estabelecimento_id
               AND JSON_CONTAINS(admin_existente.roles, JSON_QUOTE('ROLE_ADMIN'))
            SET u.roles = JSON_ARRAY('ROLE_ADMIN')
            WHERE admin_existente.id IS NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE usuario DROP INDEX IDX_USUARIO_TENANT_STATUS, DROP INDEX UNIQ_USUARIO_ACTIVATION_TOKEN, DROP status_usuario, DROP activation_token_hash, DROP activation_expires_at, DROP ativado_em');
    }
}
