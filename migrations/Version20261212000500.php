<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Produto com campos fiscais da NF-e (NCM, CEST, origem, CST/CSOSN, alíquotas IPI/PIS/COFINS, unidade, ANVISA) e tabela de NCM por estabelecimento.';
    }

    public function up(Schema $schema): void
    {
        // Novas colunas têm padrão, então produtos existentes continuam válidos no banco.
        // NCM, CFOP e situação ICMS ficam nulos até o produto ser editado: o cadastro passa a exigi-los.
        $this->addSql("ALTER TABLE produto
            ADD unidade VARCHAR(6) NOT NULL DEFAULT 'UN',
            ADD registro_anvisa VARCHAR(30) DEFAULT NULL,
            ADD ncm VARCHAR(8) DEFAULT NULL,
            ADD cest VARCHAR(7) DEFAULT NULL,
            ADD origem SMALLINT NOT NULL DEFAULT 0,
            ADD cst_icms VARCHAR(2) DEFAULT NULL,
            ADD csosn VARCHAR(3) DEFAULT NULL,
            ADD aliquota_icms NUMERIC(7, 4) NOT NULL DEFAULT 0,
            ADD cst_ipi VARCHAR(2) DEFAULT NULL,
            ADD aliquota_ipi NUMERIC(7, 4) NOT NULL DEFAULT 0,
            ADD cst_pis VARCHAR(2) DEFAULT NULL,
            ADD aliquota_pis NUMERIC(7, 4) NOT NULL DEFAULT 0,
            ADD cst_cofins VARCHAR(2) DEFAULT NULL,
            ADD aliquota_cofins NUMERIC(7, 4) NOT NULL DEFAULT 0,
            ADD INDEX IDX_PRODUTO_NCM (estabelecimento_id, ncm)");

        $this->addSql("CREATE TABLE fiscal_ncm (
            id INT AUTO_INCREMENT NOT NULL,
            estabelecimento_id INT NOT NULL,
            codigo VARCHAR(8) NOT NULL,
            descricao VARCHAR(255) NOT NULL,
            cest VARCHAR(7) DEFAULT NULL,
            cfop_padrao VARCHAR(4) DEFAULT NULL,
            situacao_icms VARCHAR(3) NOT NULL,
            aliquota_icms NUMERIC(7, 4) NOT NULL DEFAULT 0,
            cst_ipi VARCHAR(2) DEFAULT NULL,
            aliquota_ipi NUMERIC(7, 4) NOT NULL DEFAULT 0,
            cst_pis VARCHAR(2) DEFAULT NULL,
            aliquota_pis NUMERIC(7, 4) NOT NULL DEFAULT 0,
            cst_cofins VARCHAR(2) DEFAULT NULL,
            aliquota_cofins NUMERIC(7, 4) NOT NULL DEFAULT 0,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            INDEX IDX_NCM_TENANT (estabelecimento_id),
            UNIQUE INDEX UNIQ_NCM_TENANT_CODIGO (estabelecimento_id, codigo),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE fiscal_ncm');
        $this->addSql('ALTER TABLE produto DROP INDEX IDX_PRODUTO_NCM, DROP unidade, DROP registro_anvisa, DROP ncm, DROP cest, DROP origem, DROP cst_icms, DROP csosn, DROP aliquota_icms, DROP cst_ipi, DROP aliquota_ipi, DROP cst_pis, DROP aliquota_pis, DROP cst_cofins, DROP aliquota_cofins');
    }
}
