<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201000100 extends AbstractMigration
{
    public function getDescription(): string { return 'Estrutura inicial do MVP AG Gestão Comercial'; }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE usuario (id INT AUTO_INCREMENT NOT NULL, estabelecimento_id INT NOT NULL, email VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL, roles JSON NOT NULL, nome VARCHAR(120) NOT NULL, UNIQUE INDEX UNIQ_USUARIO_EMAIL (email), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql("CREATE TABLE categoria (id INT AUTO_INCREMENT NOT NULL, estabelecimento_id INT NOT NULL, nome VARCHAR(100) NOT NULL, ativo TINYINT(1) NOT NULL, INDEX IDX_CATEGORIA_TENANT (estabelecimento_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql("CREATE TABLE produto (id INT AUTO_INCREMENT NOT NULL, estabelecimento_id INT NOT NULL, categoria_id INT DEFAULT NULL, nome VARCHAR(160) NOT NULL, sku VARCHAR(60) DEFAULT NULL, ean VARCHAR(14) DEFAULT NULL, preco NUMERIC(12, 2) NOT NULL, custo NUMERIC(12, 2) NOT NULL, aliquota NUMERIC(7, 4) NOT NULL, estoque NUMERIC(12, 3) NOT NULL, cfop VARCHAR(30) DEFAULT NULL, ativo TINYINT(1) NOT NULL, INDEX IDX_PRODUTO_TENANT (estabelecimento_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql("CREATE TABLE cliente (id INT AUTO_INCREMENT NOT NULL, estabelecimento_id INT NOT NULL, nome VARCHAR(160) NOT NULL, cpf VARCHAR(14) NOT NULL, telefone VARCHAR(30) DEFAULT NULL, email VARCHAR(180) DEFAULT NULL, password_hash VARCHAR(255) DEFAULT NULL, ativo TINYINT(1) NOT NULL, INDEX IDX_CLIENTE_TENANT (estabelecimento_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql("CREATE TABLE cliente_endereco (id INT AUTO_INCREMENT NOT NULL, cliente_id INT NOT NULL, tipo VARCHAR(30) NOT NULL, logradouro VARCHAR(160) NOT NULL, numero VARCHAR(20) NOT NULL, complemento VARCHAR(100) DEFAULT NULL, bairro VARCHAR(100) NOT NULL, cidade VARCHAR(100) NOT NULL, uf VARCHAR(2) NOT NULL, cep VARCHAR(9) NOT NULL, INDEX IDX_ENDERECO_CLIENTE (cliente_id), PRIMARY KEY(id), CONSTRAINT FK_ENDERECO_CLIENTE FOREIGN KEY (cliente_id) REFERENCES cliente (id) ON DELETE CASCADE) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql("CREATE TABLE estabelecimento_configuracao (estabelecimento_id INT NOT NULL, aliquota_global NUMERIC(7, 4) DEFAULT NULL, cnpj VARCHAR(18) DEFAULT NULL, razao_social VARCHAR(160) DEFAULT NULL, email_contabilidade VARCHAR(180) DEFAULT NULL, PRIMARY KEY(estabelecimento_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql("CREATE TABLE venda (id INT AUTO_INCREMENT NOT NULL, estabelecimento_id INT NOT NULL, numero VARCHAR(30) NOT NULL, criada_em DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', status VARCHAR(20) NOT NULL, subtotal NUMERIC(12, 2) NOT NULL, desconto NUMERIC(12, 2) NOT NULL, total NUMERIC(12, 2) NOT NULL, cliente_id INT DEFAULT NULL, usuario_id INT NOT NULL, UNIQUE INDEX UNIQ_VENDA_NUMERO (numero), INDEX IDX_VENDA_TENANT_DATA (estabelecimento_id, criada_em), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql("CREATE TABLE venda_item (id INT AUTO_INCREMENT NOT NULL, venda_id INT NOT NULL, produto_id INT NOT NULL, descricao VARCHAR(160) NOT NULL, quantidade NUMERIC(12, 3) NOT NULL, preco_unitario NUMERIC(12, 2) NOT NULL, total NUMERIC(12, 2) NOT NULL, INDEX IDX_ITEM_VENDA (venda_id), PRIMARY KEY(id), CONSTRAINT FK_ITEM_VENDA FOREIGN KEY (venda_id) REFERENCES venda (id) ON DELETE CASCADE) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql("CREATE TABLE venda_pagamento (id INT AUTO_INCREMENT NOT NULL, venda_id INT NOT NULL, forma VARCHAR(20) NOT NULL, valor NUMERIC(12, 2) NOT NULL, status VARCHAR(30) NOT NULL, INDEX IDX_PAGAMENTO_VENDA (venda_id), PRIMARY KEY(id), CONSTRAINT FK_PAGAMENTO_VENDA FOREIGN KEY (venda_id) REFERENCES venda (id) ON DELETE CASCADE) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql("CREATE TABLE caixa_movimentacao (id INT AUTO_INCREMENT NOT NULL, estabelecimento_id INT NOT NULL, ocorrida_em DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', tipo VARCHAR(20) NOT NULL, origem VARCHAR(30) NOT NULL, valor NUMERIC(12, 2) NOT NULL, descricao VARCHAR(255) NOT NULL, venda_id INT DEFAULT NULL, INDEX IDX_CAIXA_TENANT_DATA (estabelecimento_id, ocorrida_em), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql("CREATE TABLE documento_fiscal (id INT AUTO_INCREMENT NOT NULL, estabelecimento_id INT NOT NULL, venda_id INT DEFAULT NULL, modelo VARCHAR(10) NOT NULL, status VARCHAR(30) NOT NULL, xml_path VARCHAR(255) DEFAULT NULL, chave VARCHAR(100) DEFAULT NULL, criado_em DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX IDX_FISCAL_TENANT (estabelecimento_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
    }
    public function down(Schema $schema): void
    {
        foreach (['documento_fiscal','caixa_movimentacao','venda_pagamento','venda_item','venda','estabelecimento_configuracao','cliente_endereco','cliente','produto','categoria','usuario'] as $table) $this->addSql('DROP TABLE '.$table);
    }
}
