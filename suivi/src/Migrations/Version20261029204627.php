<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261029204627 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP TABLE mise_al_heure');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TABLE mise_al_heure (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, horodatage DATETIME NOT NULL, ecart_avant INTEGER NOT NULL, ecart_apres INTEGER DEFAULT NULL, decalage INTEGER DEFAULT NULL)');
        $this->addSql('CREATE INDEX IDX_746BFC69BCF025BC ON mise_al_heure (horodatage)');
    }
}
