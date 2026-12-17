<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Dados do emitente para NF-e e campos de controle da nota (número, série, ambiente, protocolo, mensagem).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE estabelecimento_configuracao
            ADD inscricao_estadual VARCHAR(14) DEFAULT NULL,
            ADD regime_tributario SMALLINT DEFAULT NULL,
            ADD logradouro VARCHAR(160) DEFAULT NULL,
            ADD numero_endereco VARCHAR(20) DEFAULT NULL,
            ADD complemento_endereco VARCHAR(100) DEFAULT NULL,
            ADD bairro VARCHAR(100) DEFAULT NULL,
            ADD cidade VARCHAR(100) DEFAULT NULL,
            ADD uf VARCHAR(2) DEFAULT NULL,
            ADD cep VARCHAR(8) DEFAULT NULL,
            ADD codigo_municipio VARCHAR(7) DEFAULT NULL");

        // Número único por estabelecimento e série. NULL (nota ainda não numerada) pode repetir.
        $this->addSql("ALTER TABLE documento_fiscal
            ADD numero INT DEFAULT NULL,
            ADD serie INT NOT NULL DEFAULT 1,
            ADD ambiente SMALLINT NOT NULL DEFAULT 2,
            ADD protocolo VARCHAR(30) DEFAULT NULL,
            ADD mensagem VARCHAR(500) DEFAULT NULL,
            ADD emitido_em DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
            ADD INDEX IDX_FISCAL_VENDA (venda_id),
            ADD UNIQUE INDEX UNIQ_FISCAL_NUMERO (estabelecimento_id, serie, numero)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE documento_fiscal DROP INDEX UNIQ_FISCAL_NUMERO, DROP INDEX IDX_FISCAL_VENDA, DROP numero, DROP serie, DROP ambiente, DROP protocolo, DROP mensagem, DROP emitido_em');
        $this->addSql('ALTER TABLE estabelecimento_configuracao DROP inscricao_estadual, DROP regime_tributario, DROP logradouro, DROP numero_endereco, DROP complemento_endereco, DROP bairro, DROP cidade, DROP uf, DROP cep, DROP codigo_municipio');
    }
}
