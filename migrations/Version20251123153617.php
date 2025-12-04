<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20251123153617 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE album ADD COLUMN created_at DATETIME DEFAULT NULL');
        $this->addSql('UPDATE album SET created_at = datetime("now") WHERE created_at IS NULL');
        $this->addSql('CREATE TEMPORARY TABLE __temp__album AS SELECT id, genre_id, user_id, title, artist, track_list, cover_image, created_at FROM album');
        $this->addSql('DROP TABLE album');
        $this->addSql('CREATE TABLE album (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, genre_id INTEGER NOT NULL, user_id INTEGER NOT NULL, title VARCHAR(255) NOT NULL, artist VARCHAR(255) NOT NULL, track_list CLOB NOT NULL, cover_image VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, CONSTRAINT FK_39986E434296D31F FOREIGN KEY (genre_id) REFERENCES genre (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_39986E43A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO album (id, genre_id, user_id, title, artist, track_list, cover_image, created_at) SELECT id, genre_id, user_id, title, artist, track_list, cover_image, created_at FROM __temp__album');
        $this->addSql('DROP TABLE __temp__album');
        $this->addSql('CREATE INDEX IDX_39986E434296D31F ON album (genre_id)');
        $this->addSql('CREATE INDEX IDX_39986E43A76ED395 ON album (user_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TEMPORARY TABLE __temp__album AS SELECT id, genre_id, user_id, title, artist, track_list, cover_image FROM album');
        $this->addSql('DROP TABLE album');
        $this->addSql('CREATE TABLE album (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, genre_id INTEGER NOT NULL, user_id INTEGER NOT NULL, title VARCHAR(255) NOT NULL, artist VARCHAR(255) NOT NULL, track_list CLOB NOT NULL, cover_image VARCHAR(255) DEFAULT NULL, CONSTRAINT FK_39986E434296D31F FOREIGN KEY (genre_id) REFERENCES genre (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_39986E43A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO album (id, genre_id, user_id, title, artist, track_list, cover_image) SELECT id, genre_id, user_id, title, artist, track_list, cover_image FROM __temp__album');
        $this->addSql('DROP TABLE __temp__album');
        $this->addSql('CREATE INDEX IDX_39986E434296D31F ON album (genre_id)');
        $this->addSql('CREATE INDEX IDX_39986E43A76ED395 ON album (user_id)');
    }
}
