<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212001000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Configuração de emissão automática de notas pelo PDV (ligada/desligada e modelo para balcão).';
    }

    public function up(Schema $schema): void
    {
        // Desligado por padrão: vendas são só gravadas até a emissão ser habilitada.
        $this->addSql('ALTER TABLE estabelecimento_configuracao ADD emitir_nfe_pdv TINYINT(1) NOT NULL DEFAULT 0, ADD modelo_nota_pdv SMALLINT NOT NULL DEFAULT 65');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE estabelecimento_configuracao DROP emitir_nfe_pdv, DROP modelo_nota_pdv');
    }
}
