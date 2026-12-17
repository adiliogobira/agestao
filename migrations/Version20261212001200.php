<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212001200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Consumo interno de colaboradores: tipo de operação em vendas, valor original nos itens, colaboradores, acertos financeiros, pagamentos e movimentação de estoque.';
    }

    public function up(Schema $schema): void
    {
        // Registros existentes continuam válidos: tudo que já existe é VENDA e não tem valor original.
        $this->addSql("ALTER TABLE estabelecimento_configuracao
            ADD consumo_interno_habilitado TINYINT(1) NOT NULL DEFAULT 0,
            ADD consumo_politica SMALLINT NOT NULL DEFAULT 1,
            ADD consumo_desconto_percentual NUMERIC(5, 2) NOT NULL DEFAULT 0");

        $this->addSql("ALTER TABLE venda
            ADD tipo_operacao VARCHAR(20) NOT NULL DEFAULT 'VENDA',
            ADD INDEX IDX_VENDA_TIPO (estabelecimento_id, tipo_operacao, criada_em)");

        $this->addSql('ALTER TABLE venda_item ADD preco_original NUMERIC(12, 2) DEFAULT NULL');

        $this->addSql("CREATE TABLE colaborador_consumo (
            id INT AUTO_INCREMENT NOT NULL,
            estabelecimento_id INT NOT NULL,
            nome VARCHAR(120) NOT NULL,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            data_cadastro DATETIME NOT NULL,
            data_atualizacao DATETIME NOT NULL,
            INDEX IDX_COLAB_TENANT (estabelecimento_id, ativo),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE consumo_interno (
            id INT AUTO_INCREMENT NOT NULL,
            estabelecimento_id INT NOT NULL,
            venda_id INT NOT NULL,
            colaborador_id INT NOT NULL,
            politica SMALLINT NOT NULL,
            valor_original NUMERIC(12, 2) NOT NULL,
            desconto NUMERIC(12, 2) NOT NULL DEFAULT 0,
            subsidio NUMERIC(12, 2) NOT NULL DEFAULT 0,
            valor_devido NUMERIC(12, 2) NOT NULL,
            valor_pago NUMERIC(12, 2) NOT NULL DEFAULT 0,
            saldo_pendente NUMERIC(12, 2) NOT NULL,
            situacao VARCHAR(30) NOT NULL,
            observacao VARCHAR(500) DEFAULT NULL,
            criado_por INT NOT NULL,
            criado_em DATETIME NOT NULL,
            atualizado_em DATETIME NOT NULL,
            cancelado_em DATETIME DEFAULT NULL,
            cancelado_por INT DEFAULT NULL,
            UNIQUE INDEX UNIQ_CONSUMO_VENDA (venda_id),
            INDEX IDX_CONSUMO_TENANT (estabelecimento_id, criado_em),
            INDEX IDX_CONSUMO_COLAB (estabelecimento_id, colaborador_id, situacao),
            CONSTRAINT FK_CONSUMO_VENDA FOREIGN KEY (venda_id) REFERENCES venda (id) ON DELETE RESTRICT,
            CONSTRAINT FK_CONSUMO_COLAB FOREIGN KEY (colaborador_id) REFERENCES colaborador_consumo (id) ON DELETE RESTRICT,
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE consumo_pagamento (
            id INT AUTO_INCREMENT NOT NULL,
            estabelecimento_id INT NOT NULL,
            consumo_id INT NOT NULL,
            valor NUMERIC(12, 2) NOT NULL,
            forma VARCHAR(20) NOT NULL,
            data_pagamento DATETIME NOT NULL,
            observacao VARCHAR(500) DEFAULT NULL,
            registrado_por INT NOT NULL,
            caixa_movimentacao_id INT DEFAULT NULL,
            estornado_em DATETIME DEFAULT NULL,
            estornado_por INT DEFAULT NULL,
            criado_em DATETIME NOT NULL,
            INDEX IDX_CONSUMO_PAG (consumo_id),
            INDEX IDX_CONSUMO_PAG_TENANT (estabelecimento_id),
            CONSTRAINT FK_CONSUMO_PAG FOREIGN KEY (consumo_id) REFERENCES consumo_interno (id) ON DELETE RESTRICT,
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        // Movimentação de estoque: não existia no projeto; criada aqui para registrar toda baixa e estorno.
        $this->addSql("CREATE TABLE estoque_movimentacao (
            id INT AUTO_INCREMENT NOT NULL,
            estabelecimento_id INT NOT NULL,
            produto_id INT NOT NULL,
            tipo VARCHAR(40) NOT NULL,
            quantidade NUMERIC(12, 3) NOT NULL,
            saldo_anterior NUMERIC(12, 3) NOT NULL,
            saldo_posterior NUMERIC(12, 3) NOT NULL,
            origem_tipo VARCHAR(30) DEFAULT NULL,
            origem_id INT DEFAULT NULL,
            usuario_id INT DEFAULT NULL,
            criado_em DATETIME NOT NULL,
            INDEX IDX_ESTMOV_PRODUTO (estabelecimento_id, produto_id, criado_em),
            INDEX IDX_ESTMOV_ORIGEM (origem_tipo, origem_id),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE estoque_movimentacao');
        $this->addSql('DROP TABLE consumo_pagamento');
        $this->addSql('DROP TABLE consumo_interno');
        $this->addSql('DROP TABLE colaborador_consumo');
        $this->addSql('ALTER TABLE venda_item DROP preco_original');
        $this->addSql('ALTER TABLE venda DROP INDEX IDX_VENDA_TIPO, DROP tipo_operacao');
        $this->addSql('ALTER TABLE estabelecimento_configuracao DROP consumo_interno_habilitado, DROP consumo_politica, DROP consumo_desconto_percentual');
    }
}
