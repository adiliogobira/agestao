<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cria configuração de faturamento por estabelecimento, invoices e histórico de notificações.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE platform_establishment_billing (
            estabelecimento_id INT NOT NULL,
            plano VARCHAR(80) NOT NULL,
            valor_mensal NUMERIC(12, 2) NOT NULL DEFAULT 0,
            dia_vencimento SMALLINT NOT NULL DEFAULT 10,
            email_cobranca VARCHAR(180) NOT NULL,
            trial_ate DATE DEFAULT NULL,
            status_assinatura VARCHAR(20) NOT NULL DEFAULT 'TRIAL',
            gateway VARCHAR(40) DEFAULT NULL,
            gateway_customer_id VARCHAR(120) DEFAULT NULL,
            gateway_subscription_id VARCHAR(120) DEFAULT NULL,
            atualizado_em DATETIME NOT NULL,
            PRIMARY KEY(estabelecimento_id),
            INDEX IDX_PLATFORM_BILLING_STATUS (status_assinatura)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE=InnoDB");

        $this->addSql("CREATE TABLE platform_invoice (
            id INT AUTO_INCREMENT NOT NULL,
            estabelecimento_id INT NOT NULL,
            referencia VARCHAR(120) NOT NULL,
            valor NUMERIC(12, 2) NOT NULL,
            vencimento_em DATE NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'OPEN',
            gateway_invoice_id VARCHAR(120) DEFAULT NULL,
            pago_em DATETIME DEFAULT NULL,
            criado_em DATETIME NOT NULL,
            INDEX IDX_PLATFORM_INVOICE_TENANT (estabelecimento_id),
            INDEX IDX_PLATFORM_INVOICE_STATUS_DUE (status, vencimento_em),
            UNIQUE INDEX UNIQ_PLATFORM_GATEWAY_INVOICE (gateway_invoice_id),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE=InnoDB");

        $this->addSql("CREATE TABLE platform_invoice_notification (
            id INT AUTO_INCREMENT NOT NULL,
            invoice_id INT NOT NULL,
            destinatario VARCHAR(180) NOT NULL,
            canal VARCHAR(20) NOT NULL,
            enviado_em DATETIME NOT NULL,
            resultado VARCHAR(20) NOT NULL,
            INDEX IDX_PLATFORM_NOTIFY_INVOICE (invoice_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_PLATFORM_NOTIFY_INVOICE FOREIGN KEY (invoice_id) REFERENCES platform_invoice (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE=InnoDB");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE platform_invoice_notification');
        $this->addSql('DROP TABLE platform_invoice');
        $this->addSql('DROP TABLE platform_establishment_billing');
    }
}
