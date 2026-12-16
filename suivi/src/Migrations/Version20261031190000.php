<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261031190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX UNIQ_A60C9F1FAA9E377AE0EE009E7088C973916FFD0 ON livraison (date, masse_kg, prix_tonne_centimes, frais_centimes)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_A60C9F1FAA9E377AE0EE009E7088C973916FFD0');
    }
}
