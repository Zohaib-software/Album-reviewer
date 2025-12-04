<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251130034602 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        // First, add genre_id column as nullable
        $this->addSql('ALTER TABLE track ADD COLUMN genre_id INTEGER DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_D6E3F8A64296D31F ON track (genre_id)');
        
        // Set genre_id from album's genre for existing tracks
        $this->addSql('UPDATE track SET genre_id = (SELECT genre_id FROM album WHERE album.id = track.album_id) WHERE genre_id IS NULL');
        
        // Now make it NOT NULL and add foreign key constraint
        $this->addSql('CREATE TEMPORARY TABLE __temp__track AS SELECT id, album_id, genre_id, title, track_number, duration, created_at FROM track');
        $this->addSql('DROP TABLE track');
        $this->addSql('CREATE TABLE track (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, album_id INTEGER NOT NULL, genre_id INTEGER NOT NULL, title VARCHAR(255) NOT NULL, track_number INTEGER NOT NULL, duration VARCHAR(10) DEFAULT NULL, created_at DATETIME NOT NULL --(DC2Type:datetime_immutable)
        , CONSTRAINT FK_D6E3F8A61137ABCF FOREIGN KEY (album_id) REFERENCES album (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_D6E3F8A64296D31F FOREIGN KEY (genre_id) REFERENCES genre (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO track (id, album_id, genre_id, title, track_number, duration, created_at) SELECT id, album_id, genre_id, title, track_number, duration, created_at FROM __temp__track');
        $this->addSql('DROP TABLE __temp__track');
        $this->addSql('CREATE INDEX IDX_D6E3F8A61137ABCF ON track (album_id)');
        $this->addSql('CREATE INDEX IDX_D6E3F8A64296D31F ON track (genre_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__track AS SELECT id, album_id, title, track_number, duration, created_at FROM track');
        $this->addSql('DROP TABLE track');
        $this->addSql('CREATE TABLE track (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, album_id INTEGER NOT NULL, title VARCHAR(255) NOT NULL, track_number INTEGER NOT NULL, duration VARCHAR(10) DEFAULT NULL, created_at DATETIME NOT NULL --(DC2Type:datetime_immutable)
        , CONSTRAINT FK_D6E3F8A61137ABCF FOREIGN KEY (album_id) REFERENCES album (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO track (id, album_id, title, track_number, duration, created_at) SELECT id, album_id, title, track_number, duration, created_at FROM __temp__track');
        $this->addSql('DROP TABLE __temp__track');
        $this->addSql('CREATE INDEX IDX_D6E3F8A61137ABCF ON track (album_id)');
    }
}
