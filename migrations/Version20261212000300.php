<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vincula cliente à venda do PDV, com dados copiados, envio de nota por e-mail e endereço de entrega.';
    }

    public function up(Schema $schema): void
    {
        $orfas = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM venda v LEFT JOIN cliente c ON c.id = v.cliente_id WHERE v.cliente_id IS NOT NULL AND c.id IS NULL'
        );
        $this->abortIf(
            $orfas > 0,
            'Existem vendas com cliente_id apontando para clientes inexistentes. Corrija-as antes de aplicar esta migration.'
        );

        $this->addSql("ALTER TABLE venda
            ADD cliente_nome VARCHAR(160) DEFAULT NULL,
            ADD cliente_cpf VARCHAR(14) DEFAULT NULL,
            ADD cliente_email VARCHAR(180) DEFAULT NULL,
            ADD enviar_nota_email TINYINT(1) NOT NULL DEFAULT 0,
            ADD tipo_atendimento VARCHAR(20) NOT NULL DEFAULT 'BALCAO',
            ADD INDEX IDX_VENDA_CLIENTE (cliente_id),
            ADD CONSTRAINT FK_VENDA_CLIENTE FOREIGN KEY (cliente_id) REFERENCES cliente (id) ON DELETE SET NULL");

        $this->addSql("CREATE TABLE venda_entrega (
            id INT AUTO_INCREMENT NOT NULL,
            venda_id INT NOT NULL,
            cep VARCHAR(9) NOT NULL,
            logradouro VARCHAR(160) NOT NULL,
            numero VARCHAR(20) NOT NULL,
            complemento VARCHAR(100) DEFAULT NULL,
            bairro VARCHAR(100) NOT NULL,
            cidade VARCHAR(100) NOT NULL,
            uf VARCHAR(2) NOT NULL,
            INDEX IDX_ENTREGA_VENDA (venda_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_ENTREGA_VENDA FOREIGN KEY (venda_id) REFERENCES venda (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE venda_entrega');
        $this->addSql('ALTER TABLE venda DROP FOREIGN KEY FK_VENDA_CLIENTE, DROP INDEX IDX_VENDA_CLIENTE, DROP cliente_nome, DROP cliente_cpf, DROP cliente_email, DROP enviar_nota_email, DROP tipo_atendimento');
    }
}
