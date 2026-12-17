<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000900 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Recursos por plano (catálogo fixo no código), limite de usuários e remoção do texto livre de recursos.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE plano_recurso (
            plano_id INT NOT NULL,
            codigo VARCHAR(40) NOT NULL,
            PRIMARY KEY(plano_id, codigo),
            CONSTRAINT FK_PLANO_RECURSO_PLANO FOREIGN KEY (plano_id) REFERENCES plano (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql('ALTER TABLE plano ADD limite_usuarios INT DEFAULT NULL');

        // Base: todos os planos
        $base = ['pdv', 'produtos', 'estoque', 'categorias', 'clientes', 'rel_vendas', 'rel_caixa'];
        // Prata e Ouro
        $intermediario = ['pdv_pagamento_multiplo', 'cliente_entrega', 'nota_email', 'nfe', 'nfce'];
        // Ouro
        $avancado = ['ncm', 'suporte_prioritario'];

        foreach ($base as $codigo) {
            $this->addSql("INSERT INTO plano_recurso (plano_id, codigo) SELECT id, '{$codigo}' FROM plano WHERE nome IN ('Bronze', 'Prata', 'Ouro')");
        }
        foreach ($intermediario as $codigo) {
            $this->addSql("INSERT INTO plano_recurso (plano_id, codigo) SELECT id, '{$codigo}' FROM plano WHERE nome IN ('Prata', 'Ouro')");
        }
        foreach ($avancado as $codigo) {
            $this->addSql("INSERT INTO plano_recurso (plano_id, codigo) SELECT id, '{$codigo}' FROM plano WHERE nome = 'Ouro'");
        }

        $this->addSql("UPDATE plano SET limite_usuarios = 1 WHERE nome = 'Bronze'");
        $this->addSql("UPDATE plano SET limite_usuarios = 5 WHERE nome = 'Prata'");
        // Ouro fica NULL = usuários ilimitados

        $this->addSql('ALTER TABLE plano DROP recursos');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plano ADD recursos TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE plano DROP limite_usuarios');
        $this->addSql('DROP TABLE plano_recurso');
    }
}
