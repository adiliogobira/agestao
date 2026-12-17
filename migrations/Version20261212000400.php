<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Liga movimentações do caixa à venda que as originou, para os relatórios exibirem o cliente.';
    }

    public function up(Schema $schema): void
    {
        $orfas = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM caixa_movimentacao m LEFT JOIN venda v ON v.id = m.venda_id WHERE m.venda_id IS NOT NULL AND v.id IS NULL'
        );
        $this->abortIf($orfas > 0, 'Existem movimentações de caixa apontando para vendas inexistentes. Corrija-as antes de aplicar esta migration.');

        // Backfill: movimentações de vendas antigas são identificadas pela descrição "Recebimento venda <numero>".
        $this->addSql("UPDATE caixa_movimentacao m
            INNER JOIN venda v ON m.descricao = CONCAT('Recebimento venda ', v.numero) AND m.estabelecimento_id = v.estabelecimento_id
            SET m.venda_id = v.id
            WHERE m.venda_id IS NULL");

        $this->addSql('ALTER TABLE caixa_movimentacao ADD INDEX IDX_CAIXA_VENDA (venda_id), ADD CONSTRAINT FK_CAIXA_VENDA FOREIGN KEY (venda_id) REFERENCES venda (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE caixa_movimentacao DROP FOREIGN KEY FK_CAIXA_VENDA, DROP INDEX IDX_CAIXA_VENDA');
    }
}
