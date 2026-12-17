<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000700 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cofre do certificado A1 cifrado por estabelecimento, credenciais CSC cifradas e numeração de NF-e por modelo (55/65).';
    }

    public function up(Schema $schema): void
    {
        // Conteúdo do PFX e senha ficam cifrados (AES-256-GCM). A chave não fica no banco.
        $this->addSql("CREATE TABLE estabelecimento_certificado (
            estabelecimento_id INT NOT NULL,
            cnpj VARCHAR(14) DEFAULT NULL,
            titular VARCHAR(160) NOT NULL,
            valido_ate DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
            impressao_digital VARCHAR(64) NOT NULL,
            conteudo_cifrado BLOB NOT NULL,
            versao_chave SMALLINT NOT NULL DEFAULT 1,
            atualizado_em DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
            atualizado_por INT DEFAULT NULL,
            PRIMARY KEY(estabelecimento_id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql('ALTER TABLE estabelecimento_configuracao ADD csc_id VARCHAR(10) DEFAULT NULL, ADD csc_cifrado BLOB DEFAULT NULL');

        // Numeração é única por modelo: NF-e e NFC-e têm sequências próprias.
        $this->addSql('ALTER TABLE documento_fiscal DROP INDEX UNIQ_FISCAL_NUMERO, ADD UNIQUE INDEX UNIQ_FISCAL_NUMERO (estabelecimento_id, modelo, serie, numero)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE documento_fiscal DROP INDEX UNIQ_FISCAL_NUMERO, ADD UNIQUE INDEX UNIQ_FISCAL_NUMERO (estabelecimento_id, serie, numero)');
        $this->addSql('ALTER TABLE estabelecimento_configuracao DROP csc_id, DROP csc_cifrado');
        $this->addSql('DROP TABLE estabelecimento_certificado');
    }
}
