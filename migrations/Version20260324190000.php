<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260324190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add MusicBrainz recording id and artist display for standalone tracks';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE track ADD musicbrainz_recording_id VARCHAR(36) DEFAULT NULL');
        $this->addSql('ALTER TABLE track ADD artist_display VARCHAR(255) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_track_musicbrainz_recording ON track (musicbrainz_recording_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_track_musicbrainz_recording');
        $this->addSql('ALTER TABLE track DROP COLUMN musicbrainz_recording_id');
        $this->addSql('ALTER TABLE track DROP COLUMN artist_display');
    }
}
