<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261031161111 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE livraison (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, date DATE NOT NULL, masse_kg INTEGER NOT NULL, prix_tonne_centimes INTEGER NOT NULL, frais_centimes INTEGER NOT NULL, reste_kg INTEGER DEFAULT NULL, commentaire CLOB DEFAULT NULL)');
        $this->addSql('CREATE INDEX IDX_A60C9F1FAA9E377A ON livraison (date)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE livraison');
    }
}
