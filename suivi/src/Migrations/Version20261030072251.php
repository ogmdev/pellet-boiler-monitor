<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261030072251 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP TABLE charge_ecs');
        $this->addSql('CREATE TABLE charge_ecs (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, demande DATETIME NOT NULL, debut DATETIME NOT NULL, fin DATETIME NOT NULL, minutes INTEGER NOT NULL, temperature_ecs_debut DOUBLE PRECISION DEFAULT NULL, temperature_ecs_fin DOUBLE PRECISION DEFAULT NULL, temperature_chaudiere_debut DOUBLE PRECISION DEFAULT NULL, temperature_chaudiere_min DOUBLE PRECISION DEFAULT NULL, phase_debut VARCHAR(12) NOT NULL, demarrages INTEGER NOT NULL)');
        $this->addSql('CREATE INDEX IDX_47DA5C9CE81B0679 ON charge_ecs (debut)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__jour AS SELECT date, minutes, temperature_exterieure_moyenne, temperature_exterieure_min, temperature_exterieure_max, temperature_chaudiere_moyenne, demarrages, minutes_allumage, minutes_combustion, minutes_fin_combustion, minutes_pompes_circuits, minutes_pompe_ecs, vis_totale, vis_allumage, vis_combustion, vis_fin_combustion, degres_heures, charges_ecs, demarrages_ecs, temperature_ecs_min, temperature_ecs_max FROM jour');
        $this->addSql('DROP TABLE jour');
        $this->addSql('CREATE TABLE jour (date VARCHAR(10) NOT NULL, minutes INTEGER NOT NULL, temperature_exterieure_moyenne DOUBLE PRECISION DEFAULT NULL, temperature_exterieure_min DOUBLE PRECISION DEFAULT NULL, temperature_exterieure_max DOUBLE PRECISION DEFAULT NULL, temperature_chaudiere_moyenne DOUBLE PRECISION DEFAULT NULL, demarrages INTEGER NOT NULL, minutes_allumage INTEGER NOT NULL, minutes_combustion INTEGER NOT NULL, minutes_fin_combustion INTEGER NOT NULL, minutes_pompes_circuits INTEGER NOT NULL, minutes_pompe_ecs INTEGER NOT NULL, vis_totale DOUBLE PRECISION DEFAULT 0 NOT NULL, vis_allumage DOUBLE PRECISION DEFAULT 0 NOT NULL, vis_combustion DOUBLE PRECISION DEFAULT 0 NOT NULL, vis_fin_combustion DOUBLE PRECISION DEFAULT 0 NOT NULL, degres_heures DOUBLE PRECISION DEFAULT NULL, charges_ecs INTEGER DEFAULT NULL, demarrages_ecs INTEGER DEFAULT NULL, temperature_ecs_min DOUBLE PRECISION DEFAULT NULL, temperature_ecs_max DOUBLE PRECISION DEFAULT NULL, PRIMARY KEY (date))');
        $this->addSql('INSERT INTO jour (date, minutes, temperature_exterieure_moyenne, temperature_exterieure_min, temperature_exterieure_max, temperature_chaudiere_moyenne, demarrages, minutes_allumage, minutes_combustion, minutes_fin_combustion, minutes_pompes_circuits, minutes_pompe_ecs, vis_totale, vis_allumage, vis_combustion, vis_fin_combustion, degres_heures, charges_ecs, demarrages_ecs, temperature_ecs_min, temperature_ecs_max) SELECT date, minutes, temperature_exterieure_moyenne, temperature_exterieure_min, temperature_exterieure_max, temperature_chaudiere_moyenne, demarrages, minutes_allumage, minutes_combustion, minutes_fin_combustion, minutes_pompes_circuits, minutes_pompe_ecs, vis_totale, vis_allumage, vis_combustion, vis_fin_combustion, degres_heures, NULL, NULL, temperature_ecs_min, temperature_ecs_max FROM __temp__jour');
        $this->addSql('DROP TABLE __temp__jour');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TEMPORARY TABLE __temp__charge_ecs AS SELECT id, debut, fin, minutes, temperature_ecs_debut, temperature_ecs_fin, temperature_chaudiere_debut, temperature_chaudiere_min, phase_debut, demarrages FROM charge_ecs');
        $this->addSql('DROP TABLE charge_ecs');
        $this->addSql('CREATE TABLE charge_ecs (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, debut DATETIME NOT NULL, fin DATETIME NOT NULL, minutes INTEGER NOT NULL, temperature_ecs_debut DOUBLE PRECISION DEFAULT NULL, temperature_ecs_fin DOUBLE PRECISION DEFAULT NULL, temperature_chaudiere_debut DOUBLE PRECISION DEFAULT NULL, temperature_chaudiere_min DOUBLE PRECISION DEFAULT NULL, phase_debut VARCHAR(12) NOT NULL, demarrages INTEGER NOT NULL)');
        $this->addSql('INSERT INTO charge_ecs (id, debut, fin, minutes, temperature_ecs_debut, temperature_ecs_fin, temperature_chaudiere_debut, temperature_chaudiere_min, phase_debut, demarrages) SELECT id, debut, fin, minutes, temperature_ecs_debut, temperature_ecs_fin, temperature_chaudiere_debut, temperature_chaudiere_min, phase_debut, demarrages FROM __temp__charge_ecs');
        $this->addSql('DROP TABLE __temp__charge_ecs');
        $this->addSql('CREATE INDEX IDX_47DA5C9CE81B0679 ON charge_ecs (debut)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__jour AS SELECT date, minutes, temperature_exterieure_moyenne, temperature_exterieure_min, temperature_exterieure_max, temperature_chaudiere_moyenne, demarrages, minutes_allumage, minutes_combustion, minutes_fin_combustion, minutes_pompes_circuits, minutes_pompe_ecs, vis_totale, vis_allumage, vis_combustion, vis_fin_combustion, degres_heures, charges_ecs, demarrages_ecs, temperature_ecs_min, temperature_ecs_max FROM jour');
        $this->addSql('DROP TABLE jour');
        $this->addSql('CREATE TABLE jour (date VARCHAR(10) NOT NULL, minutes INTEGER NOT NULL, temperature_exterieure_moyenne DOUBLE PRECISION DEFAULT NULL, temperature_exterieure_min DOUBLE PRECISION DEFAULT NULL, temperature_exterieure_max DOUBLE PRECISION DEFAULT NULL, temperature_chaudiere_moyenne DOUBLE PRECISION DEFAULT NULL, demarrages INTEGER NOT NULL, minutes_allumage INTEGER NOT NULL, minutes_combustion INTEGER NOT NULL, minutes_fin_combustion INTEGER NOT NULL, minutes_pompes_circuits INTEGER NOT NULL, minutes_pompe_ecs INTEGER NOT NULL, vis_totale DOUBLE PRECISION DEFAULT 0 NOT NULL, vis_allumage DOUBLE PRECISION DEFAULT 0 NOT NULL, vis_combustion DOUBLE PRECISION DEFAULT 0 NOT NULL, vis_fin_combustion DOUBLE PRECISION DEFAULT 0 NOT NULL, degres_heures DOUBLE PRECISION DEFAULT NULL, charges_ecs INTEGER DEFAULT 0 NOT NULL, demarrages_ecs INTEGER DEFAULT 0 NOT NULL, temperature_ecs_min DOUBLE PRECISION DEFAULT NULL, temperature_ecs_max DOUBLE PRECISION DEFAULT NULL, PRIMARY KEY (date))');
        $this->addSql('INSERT INTO jour (date, minutes, temperature_exterieure_moyenne, temperature_exterieure_min, temperature_exterieure_max, temperature_chaudiere_moyenne, demarrages, minutes_allumage, minutes_combustion, minutes_fin_combustion, minutes_pompes_circuits, minutes_pompe_ecs, vis_totale, vis_allumage, vis_combustion, vis_fin_combustion, degres_heures, charges_ecs, demarrages_ecs, temperature_ecs_min, temperature_ecs_max) SELECT date, minutes, temperature_exterieure_moyenne, temperature_exterieure_min, temperature_exterieure_max, temperature_chaudiere_moyenne, demarrages, minutes_allumage, minutes_combustion, minutes_fin_combustion, minutes_pompes_circuits, minutes_pompe_ecs, vis_totale, vis_allumage, vis_combustion, vis_fin_combustion, degres_heures, COALESCE(charges_ecs, 0), COALESCE(demarrages_ecs, 0), temperature_ecs_min, temperature_ecs_max FROM __temp__jour');
        $this->addSql('DROP TABLE __temp__jour');
    }
}
