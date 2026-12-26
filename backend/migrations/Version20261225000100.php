<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store flights, cities, airlines, aircraft capacities and sales rules.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE city (
                id UUID PRIMARY KEY CHECK (id::text ~ '^.{8}-.{4}-4.{3}-[89ab]'),
                name VARCHAR(255) NOT NULL,
                zone VARCHAR(255) NOT NULL
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE airline (
                id UUID PRIMARY KEY CHECK (id::text ~ '^.{8}-.{4}-4.{3}-[89ab]'),
                name VARCHAR(255) NOT NULL
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE aircraft_model (
                id UUID PRIMARY KEY CHECK (id::text ~ '^.{8}-.{4}-4.{3}-[89ab]'),
                name VARCHAR(255) NOT NULL
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE capacity (
                model_id UUID NOT NULL REFERENCES aircraft_model (id) ON DELETE CASCADE,
                service_class VARCHAR(255) NOT NULL CHECK (service_class IN ('economy', 'business')),
                seats INT NOT NULL CHECK (seats > 0),
                PRIMARY KEY (model_id, service_class)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE sales_policy (
                id INT PRIMARY KEY CHECK (id = 1),
                open_days INT NOT NULL,
                close_minutes INT NOT NULL,
                seat_minutes INT NOT NULL
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE air_flight (
                id UUID PRIMARY KEY CHECK (id::text ~ '^.{8}-.{4}-4.{3}-[89ab]'),
                from_id UUID NOT NULL REFERENCES city (id),
                to_id UUID NOT NULL REFERENCES city (id),
                airline_id UUID NOT NULL REFERENCES airline (id),
                model_id UUID NOT NULL REFERENCES aircraft_model (id),
                departure_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                arrival_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                prices JSONB NOT NULL CHECK (jsonb_typeof(prices) = 'object'),
                open_days INT NOT NULL,
                close_minutes INT NOT NULL,
                seat_minutes INT NOT NULL,
                version INT NOT NULL DEFAULT 1,
                CHECK (from_id <> to_id),
                CHECK (arrival_at > departure_at),
                CHECK (EXTRACT(SECOND FROM arrival_at - departure_at) = 0)
            )
            SQL);
        $this->addSql('CREATE INDEX IDX_651278D978CED90B ON air_flight (from_id)');
        $this->addSql('CREATE INDEX IDX_651278D930354A65 ON air_flight (to_id)');
        $this->addSql('CREATE INDEX IDX_651278D9130D0C16 ON air_flight (airline_id)');
        $this->addSql('CREATE INDEX IDX_651278D97975B7E7 ON air_flight (model_id)');
        $this->addSql('CREATE INDEX IDX_B5E8B1747975B7E7 ON capacity (model_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE air_flight');
        $this->addSql('DROP TABLE sales_policy');
        $this->addSql('DROP TABLE capacity');
        $this->addSql('DROP TABLE aircraft_model');
        $this->addSql('DROP TABLE airline');
        $this->addSql('DROP TABLE city');
    }
}
