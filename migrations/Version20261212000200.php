<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cadastro completo de clientes: RG, data de nascimento, aceite de e-mails fiscais e CPF único por estabelecimento.';
    }

    public function up(Schema $schema): void
    {
        $duplicados = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM (SELECT 1 FROM cliente GROUP BY estabelecimento_id, cpf HAVING COUNT(*) > 1) d'
        );
        $this->abortIf(
            $duplicados > 0,
            'Existem CPFs repetidos na tabela cliente dentro do mesmo estabelecimento. Corrija-os antes de aplicar esta migration.'
        );

        // Colunas novas ficam NULL para clientes antigos: a obrigatoriedade é aplicada no cadastro/edição.
        $this->addSql("ALTER TABLE cliente
            ADD rg VARCHAR(20) DEFAULT NULL,
            ADD data_nascimento DATE DEFAULT NULL,
            ADD receber_email TINYINT(1) NOT NULL DEFAULT 1,
            ADD UNIQUE INDEX UNIQ_CLIENTE_TENANT_CPF (estabelecimento_id, cpf)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE cliente DROP INDEX UNIQ_CLIENTE_TENANT_CPF, DROP rg, DROP data_nascimento, DROP receber_email');
    }
}
