<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261029202506 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mise_al_heure ADD COLUMN decalage INTEGER DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TEMPORARY TABLE __temp__mise_al_heure AS SELECT id, horodatage, ecart_avant, ecart_apres FROM mise_al_heure');
        $this->addSql('DROP TABLE mise_al_heure');
        $this->addSql('CREATE TABLE mise_al_heure (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, horodatage DATETIME NOT NULL, ecart_avant INTEGER NOT NULL, ecart_apres INTEGER DEFAULT NULL)');
        $this->addSql('INSERT INTO mise_al_heure (id, horodatage, ecart_avant, ecart_apres) SELECT id, horodatage, ecart_avant, ecart_apres FROM __temp__mise_al_heure');
        $this->addSql('DROP TABLE __temp__mise_al_heure');
        $this->addSql('CREATE INDEX IDX_746BFC69BCF025BC ON mise_al_heure (horodatage)');
    }
}
