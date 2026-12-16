<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261028223613 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE cycle (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, debut DATETIME NOT NULL, fin DATETIME NOT NULL, minutes_allumage INTEGER NOT NULL, minutes_combustion INTEGER NOT NULL, minutes_fin_combustion INTEGER NOT NULL, temperature_chaudiere_debut DOUBLE PRECISION DEFAULT NULL, temperature_chaudiere_fin DOUBLE PRECISION DEFAULT NULL, temperature_flamme_max DOUBLE PRECISION DEFAULT NULL)');
        $this->addSql('CREATE INDEX IDX_B086D193E81B0679 ON cycle (debut)');
        $this->addSql('CREATE TABLE fichier_journal (nom VARCHAR(64) NOT NULL, taille INTEGER NOT NULL, empreinte VARCHAR(64) NOT NULL, lignes INTEGER NOT NULL, importe_le DATETIME NOT NULL, PRIMARY KEY (nom))');
        $this->addSql('CREATE TABLE jour (date VARCHAR(10) NOT NULL, minutes INTEGER NOT NULL, temperature_exterieure_moyenne DOUBLE PRECISION DEFAULT NULL, temperature_exterieure_min DOUBLE PRECISION DEFAULT NULL, temperature_exterieure_max DOUBLE PRECISION DEFAULT NULL, temperature_chaudiere_moyenne DOUBLE PRECISION DEFAULT NULL, demarrages INTEGER NOT NULL, minutes_allumage INTEGER NOT NULL, minutes_combustion INTEGER NOT NULL, minutes_fin_combustion INTEGER NOT NULL, minutes_pompes_circuits INTEGER NOT NULL, minutes_pompe_ecs INTEGER NOT NULL, PRIMARY KEY (date))');
        $this->addSql('CREATE TABLE mesure (horodatage DATETIME NOT NULL, statut SMALLINT NOT NULL, temperature_exterieure DOUBLE PRECISION DEFAULT NULL, temperature_chaudiere DOUBLE PRECISION DEFAULT NULL, consigne_chaudiere DOUBLE PRECISION DEFAULT NULL, demande_bruleur BOOLEAN NOT NULL, temperature_flamme DOUBLE PRECISION DEFAULT NULL, consigne_flamme DOUBLE PRECISION DEFAULT NULL, depart1 DOUBLE PRECISION DEFAULT NULL, consigne_depart1 DOUBLE PRECISION DEFAULT NULL, consigne_ambiance1 DOUBLE PRECISION DEFAULT NULL, pompe1 BOOLEAN NOT NULL, depart2 DOUBLE PRECISION DEFAULT NULL, consigne_depart2 DOUBLE PRECISION DEFAULT NULL, consigne_ambiance2 DOUBLE PRECISION DEFAULT NULL, pompe2 BOOLEAN NOT NULL, ecs DOUBLE PRECISION DEFAULT NULL, consigne_ecs DOUBLE PRECISION DEFAULT NULL, pompe_ecs BOOLEAN NOT NULL, pompe_charge BOOLEAN NOT NULL, vis DOUBLE PRECISION DEFAULT NULL, pause_vis DOUBLE PRECISION DEFAULT NULL, ventilateur DOUBLE PRECISION DEFAULT NULL, extracteur DOUBLE PRECISION DEFAULT NULL, depression DOUBLE PRECISION DEFAULT NULL, consigne_depression DOUBLE PRECISION DEFAULT NULL, aspiration BOOLEAN NOT NULL, allumeur BOOLEAN NOT NULL, PRIMARY KEY (horodatage))');
        $this->addSql('CREATE TABLE reglage (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, date_effet DATETIME NOT NULL, libelle VARCHAR(255) NOT NULL, variable VARCHAR(255) DEFAULT NULL, ancienne_valeur VARCHAR(100) DEFAULT NULL, nouvelle_valeur VARCHAR(100) DEFAULT NULL, source VARCHAR(20) NOT NULL, commentaire CLOB DEFAULT NULL)');
        $this->addSql('CREATE INDEX IDX_BA31AAD330F5D226 ON reglage (date_effet)');
        $this->addSql('CREATE TABLE releve (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, horodatage DATETIME NOT NULL, valeurs CLOB NOT NULL)');
        $this->addSql('CREATE INDEX IDX_DDABFF83BCF025BC ON releve (horodatage)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE cycle');
        $this->addSql('DROP TABLE fichier_journal');
        $this->addSql('DROP TABLE jour');
        $this->addSql('DROP TABLE mesure');
        $this->addSql('DROP TABLE reglage');
        $this->addSql('DROP TABLE releve');
    }
}
