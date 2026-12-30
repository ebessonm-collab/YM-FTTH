-- Base séparée pour les tests automatisés. Aucune donnée Moov Africa.
CREATE DATABASE moov_connect_test OWNER moov;
\c moov_connect_test
CREATE EXTENSION IF NOT EXISTS postgis;
CREATE EXTENSION IF NOT EXISTS postgis_topology;
