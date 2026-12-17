<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202000400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cadastro público de estabelecimentos, status de ativação e bloqueio até pagamento da primeira fatura.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE estabelecimento (
            id INT AUTO_INCREMENT NOT NULL,
            tipo_pessoa VARCHAR(10) NOT NULL DEFAULT 'PJ',
            documento VARCHAR(18) NOT NULL,
            razao_social VARCHAR(180) NOT NULL,
            nome_fantasia VARCHAR(160) DEFAULT NULL,
            telefone VARCHAR(30) NOT NULL,
            email VARCHAR(180) NOT NULL,
            cep VARCHAR(9) NOT NULL,
            logradouro VARCHAR(160) NOT NULL,
            numero VARCHAR(20) NOT NULL,
            complemento VARCHAR(100) DEFAULT NULL,
            bairro VARCHAR(100) NOT NULL,
            cidade VARCHAR(100) NOT NULL,
            uf CHAR(2) NOT NULL,
            status_acesso VARCHAR(30) NOT NULL DEFAULT 'PENDING_PAYMENT',
            criado_em DATETIME NOT NULL,
            UNIQUE INDEX UNIQ_ESTABELECIMENTO_DOCUMENTO (documento),
            INDEX IDX_ESTABELECIMENTO_STATUS (status_acesso),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE=InnoDB");

        $this->addSql("ALTER TABLE usuario ADD ativo TINYINT(1) NOT NULL DEFAULT 1");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE usuario DROP ativo');
        $this->addSql('DROP TABLE estabelecimento');
    }
}
