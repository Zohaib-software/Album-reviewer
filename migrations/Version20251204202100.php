<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251204202100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__request_logs AS SELECT id, user_id, method, endpoint, ip_address, status_code, response_time, created_at, user_agent FROM request_logs');
        $this->addSql('DROP TABLE request_logs');
        $this->addSql('CREATE TABLE request_logs (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, user_id INTEGER DEFAULT NULL, method VARCHAR(10) NOT NULL, endpoint VARCHAR(500) NOT NULL, ip_address VARCHAR(45) NOT NULL, status_code INTEGER NOT NULL, response_time INTEGER NOT NULL, created_at DATETIME NOT NULL --(DC2Type:datetime_immutable)
        , user_agent CLOB DEFAULT NULL, CONSTRAINT FK_8F28E1A6A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO request_logs (id, user_id, method, endpoint, ip_address, status_code, response_time, created_at, user_agent) SELECT id, user_id, method, endpoint, ip_address, status_code, response_time, created_at, user_agent FROM __temp__request_logs');
        $this->addSql('DROP TABLE __temp__request_logs');
        $this->addSql('CREATE INDEX idx_method ON request_logs (method)');
        $this->addSql('CREATE INDEX idx_status_code ON request_logs (status_code)');
        $this->addSql('CREATE INDEX idx_ip_address ON request_logs (ip_address)');
        $this->addSql('CREATE INDEX idx_created_at ON request_logs (created_at)');
        $this->addSql('CREATE INDEX IDX_8F28E1A6A76ED395 ON request_logs (user_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE request_logs ADD COLUMN request_size INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE request_logs ADD COLUMN response_size INTEGER DEFAULT NULL');
    }
}
