<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260324160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add MusicBrainz release group id and first release date to album';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE album ADD musicbrainz_release_group_id VARCHAR(36) DEFAULT NULL');
        $this->addSql('ALTER TABLE album ADD musicbrainz_first_release_date VARCHAR(64) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE album DROP COLUMN musicbrainz_release_group_id');
        $this->addSql('ALTER TABLE album DROP COLUMN musicbrainz_first_release_date');
    }
}
