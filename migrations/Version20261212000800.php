<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Planos cadastrados no banco, período pago e status do Mercado Pago na assinatura, consentimento LGPD, registro de ações e mensagens de contato.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE plano (
            id INT AUTO_INCREMENT NOT NULL,
            nome VARCHAR(80) NOT NULL,
            descricao VARCHAR(500) DEFAULT NULL,
            recursos TEXT DEFAULT NULL COMMENT 'Um recurso por linha',
            valor_mensal NUMERIC(12, 2) NOT NULL,
            destaque TINYINT(1) NOT NULL DEFAULT 0,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            ordem SMALLINT NOT NULL DEFAULT 0,
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        // Planos de exemplo. Ajuste nomes, valores e recursos direto na tabela ou por um cadastro futuro.
        $this->addSql("INSERT INTO plano (nome, descricao, recursos, valor_mensal, destaque, ativo, ordem) VALUES
            ('Bronze', 'Para pequenos estabelecimentos começando a organizar as vendas.', 'PDV com cadastro de produtos\nControle de estoque\nCadastro de clientes\nRelatórios de vendas e caixa\nUm usuário', 99.90, 0, 1, 1),
            ('Prata', 'Para lojas com equipe e emissão fiscal.', 'Tudo do Bronze\nAté 5 usuários\nEmissão de NF-e e NFC-e (homologação)\nEntrega com endereço do cliente\nNota por e-mail', 199.90, 1, 1, 2),
            ('Ouro', 'Para operações maiores e com mais controle.', 'Tudo do Prata\nUsuários ilimitados\nNCM e alíquotas por estabelecimento\nSuporte prioritário', 349.90, 0, 1, 3)");

        $this->addSql('ALTER TABLE platform_establishment_billing
            ADD plano_id INT DEFAULT NULL,
            ADD periodo_ate DATE DEFAULT NULL,
            ADD mp_status VARCHAR(30) DEFAULT NULL,
            ADD INDEX IDX_BILLING_PLANO (plano_id)');
        $this->addSql('UPDATE platform_establishment_billing b INNER JOIN plano p ON p.nome = b.plano SET b.plano_id = p.id');

        $this->addSql("CREATE TABLE lgpd_consentimento (
            id INT AUTO_INCREMENT NOT NULL,
            usuario_id INT NOT NULL,
            versao VARCHAR(20) NOT NULL,
            aceito_em DATETIME NOT NULL,
            UNIQUE INDEX UNIQ_LGPD_USUARIO_VERSAO (usuario_id, versao),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE lgpd_registro (
            id INT AUTO_INCREMENT NOT NULL,
            estabelecimento_id INT NOT NULL,
            usuario_id INT DEFAULT NULL,
            acao VARCHAR(40) NOT NULL,
            alvo_tipo VARCHAR(40) DEFAULT NULL,
            alvo_id INT DEFAULT NULL,
            criado_em DATETIME NOT NULL,
            INDEX IDX_LGPD_REG_TENANT (estabelecimento_id, criado_em),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE contato_mensagem (
            id INT AUTO_INCREMENT NOT NULL,
            nome VARCHAR(120) NOT NULL,
            email VARCHAR(180) NOT NULL,
            telefone VARCHAR(30) DEFAULT NULL,
            mensagem TEXT NOT NULL,
            consentimento TINYINT(1) NOT NULL DEFAULT 0,
            criado_em DATETIME NOT NULL,
            INDEX IDX_CONTATO_DATA (criado_em),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE contato_mensagem');
        $this->addSql('DROP TABLE lgpd_registro');
        $this->addSql('DROP TABLE lgpd_consentimento');
        $this->addSql('ALTER TABLE platform_establishment_billing DROP INDEX IDX_BILLING_PLANO, DROP plano_id, DROP periodo_ate, DROP mp_status');
        $this->addSql('DROP TABLE plano');
    }
}
