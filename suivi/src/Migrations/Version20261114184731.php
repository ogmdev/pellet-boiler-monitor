<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261114184731 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Contrôles du silo ; démarrages et dépression par cycle ; circuits, plages horaires, trous de mesures et dépression par jour';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE controle_silo (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, date DATE NOT NULL, reste_kg INTEGER NOT NULL, commentaire CLOB DEFAULT NULL)');
        $this->addSql('CREATE INDEX IDX_48B0852EAA9E377A ON controle_silo (date)');
        $this->addSql('ALTER TABLE cycle ADD COLUMN demarrages INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE cycle ADD COLUMN depression_combustion DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE cycle ADD COLUMN consigne_depression_combustion DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE jour ADD COLUMN depression_combustion DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE jour ADD COLUMN consigne_depression_combustion DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE jour ADD COLUMN circuits CLOB DEFAULT NULL');
        $this->addSql('ALTER TABLE jour ADD COLUMN plages CLOB DEFAULT NULL');
        $this->addSql('ALTER TABLE jour ADD COLUMN trous CLOB DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE controle_silo');
        $this->addSql('CREATE TEMPORARY TABLE __temp__cycle AS SELECT id, debut, fin, minutes_allumage, minutes_combustion, minutes_fin_combustion, temperature_chaudiere_debut, temperature_chaudiere_fin, temperature_flamme_max FROM cycle');
        $this->addSql('DROP TABLE cycle');
        $this->addSql('CREATE TABLE cycle (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, debut DATETIME NOT NULL, fin DATETIME NOT NULL, minutes_allumage INTEGER NOT NULL, minutes_combustion INTEGER NOT NULL, minutes_fin_combustion INTEGER NOT NULL, temperature_chaudiere_debut DOUBLE PRECISION DEFAULT NULL, temperature_chaudiere_fin DOUBLE PRECISION DEFAULT NULL, temperature_flamme_max DOUBLE PRECISION DEFAULT NULL)');
        $this->addSql('INSERT INTO cycle (id, debut, fin, minutes_allumage, minutes_combustion, minutes_fin_combustion, temperature_chaudiere_debut, temperature_chaudiere_fin, temperature_flamme_max) SELECT id, debut, fin, minutes_allumage, minutes_combustion, minutes_fin_combustion, temperature_chaudiere_debut, temperature_chaudiere_fin, temperature_flamme_max FROM __temp__cycle');
        $this->addSql('DROP TABLE __temp__cycle');
        $this->addSql('CREATE INDEX IDX_B086D193E81B0679 ON cycle (debut)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__jour AS SELECT date, minutes, temperature_exterieure_moyenne, temperature_exterieure_min, temperature_exterieure_max, temperature_chaudiere_moyenne, demarrages, minutes_allumage, minutes_combustion, minutes_fin_combustion, minutes_pompes_circuits, minutes_pompe_ecs, vis_totale, vis_allumage, vis_combustion, vis_fin_combustion, degres_heures, charges_ecs, demarrages_ecs, temperature_ecs_min, temperature_ecs_max FROM jour');
        $this->addSql('DROP TABLE jour');
        $this->addSql('CREATE TABLE jour (date VARCHAR(10) NOT NULL, minutes INTEGER NOT NULL, temperature_exterieure_moyenne DOUBLE PRECISION DEFAULT NULL, temperature_exterieure_min DOUBLE PRECISION DEFAULT NULL, temperature_exterieure_max DOUBLE PRECISION DEFAULT NULL, temperature_chaudiere_moyenne DOUBLE PRECISION DEFAULT NULL, demarrages INTEGER NOT NULL, minutes_allumage INTEGER NOT NULL, minutes_combustion INTEGER NOT NULL, minutes_fin_combustion INTEGER NOT NULL, minutes_pompes_circuits INTEGER NOT NULL, minutes_pompe_ecs INTEGER NOT NULL, vis_totale DOUBLE PRECISION DEFAULT 0 NOT NULL, vis_allumage DOUBLE PRECISION DEFAULT 0 NOT NULL, vis_combustion DOUBLE PRECISION DEFAULT 0 NOT NULL, vis_fin_combustion DOUBLE PRECISION DEFAULT 0 NOT NULL, degres_heures DOUBLE PRECISION DEFAULT NULL, charges_ecs INTEGER DEFAULT NULL, demarrages_ecs INTEGER DEFAULT NULL, temperature_ecs_min DOUBLE PRECISION DEFAULT NULL, temperature_ecs_max DOUBLE PRECISION DEFAULT NULL, PRIMARY KEY (date))');
        $this->addSql('INSERT INTO jour (date, minutes, temperature_exterieure_moyenne, temperature_exterieure_min, temperature_exterieure_max, temperature_chaudiere_moyenne, demarrages, minutes_allumage, minutes_combustion, minutes_fin_combustion, minutes_pompes_circuits, minutes_pompe_ecs, vis_totale, vis_allumage, vis_combustion, vis_fin_combustion, degres_heures, charges_ecs, demarrages_ecs, temperature_ecs_min, temperature_ecs_max) SELECT date, minutes, temperature_exterieure_moyenne, temperature_exterieure_min, temperature_exterieure_max, temperature_chaudiere_moyenne, demarrages, minutes_allumage, minutes_combustion, minutes_fin_combustion, minutes_pompes_circuits, minutes_pompe_ecs, vis_totale, vis_allumage, vis_combustion, vis_fin_combustion, degres_heures, charges_ecs, demarrages_ecs, temperature_ecs_min, temperature_ecs_max FROM __temp__jour');
        $this->addSql('DROP TABLE __temp__jour');
    }
}
