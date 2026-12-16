<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261029222804 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE jour ADD COLUMN vis_totale DOUBLE PRECISION DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE jour ADD COLUMN vis_allumage DOUBLE PRECISION DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE jour ADD COLUMN vis_combustion DOUBLE PRECISION DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE jour ADD COLUMN vis_fin_combustion DOUBLE PRECISION DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE jour ADD COLUMN degres_heures DOUBLE PRECISION DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TEMPORARY TABLE __temp__jour AS SELECT date, minutes, temperature_exterieure_moyenne, temperature_exterieure_min, temperature_exterieure_max, temperature_chaudiere_moyenne, demarrages, minutes_allumage, minutes_combustion, minutes_fin_combustion, minutes_pompes_circuits, minutes_pompe_ecs FROM jour');
        $this->addSql('DROP TABLE jour');
        $this->addSql('CREATE TABLE jour (date VARCHAR(10) NOT NULL, minutes INTEGER NOT NULL, temperature_exterieure_moyenne DOUBLE PRECISION DEFAULT NULL, temperature_exterieure_min DOUBLE PRECISION DEFAULT NULL, temperature_exterieure_max DOUBLE PRECISION DEFAULT NULL, temperature_chaudiere_moyenne DOUBLE PRECISION DEFAULT NULL, demarrages INTEGER NOT NULL, minutes_allumage INTEGER NOT NULL, minutes_combustion INTEGER NOT NULL, minutes_fin_combustion INTEGER NOT NULL, minutes_pompes_circuits INTEGER NOT NULL, minutes_pompe_ecs INTEGER NOT NULL, PRIMARY KEY (date))');
        $this->addSql('INSERT INTO jour (date, minutes, temperature_exterieure_moyenne, temperature_exterieure_min, temperature_exterieure_max, temperature_chaudiere_moyenne, demarrages, minutes_allumage, minutes_combustion, minutes_fin_combustion, minutes_pompes_circuits, minutes_pompe_ecs) SELECT date, minutes, temperature_exterieure_moyenne, temperature_exterieure_min, temperature_exterieure_max, temperature_chaudiere_moyenne, demarrages, minutes_allumage, minutes_combustion, minutes_fin_combustion, minutes_pompes_circuits, minutes_pompe_ecs FROM __temp__jour');
        $this->addSql('DROP TABLE __temp__jour');
    }
}
