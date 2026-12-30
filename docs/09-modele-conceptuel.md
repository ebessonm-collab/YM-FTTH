# Modèle conceptuel de données — Moov Connect AI

**Phase :** préparation Phase 4  
**Statut :** `network_measurements` stocke `http_response_time_variation_*` à la place de `jitter_*`. `wifi_measurements` stocke RSSI, vitesse de liaison, fréquence, bande, état de connexion, statut et provenance. SSID et BSSID ne sont pas persistés. Le diagnostic n'est pas encore écrit.

## 1. Principes

- Clés primaires cohérentes, UUID recommandé pour les objets métier.
- Provenance obligatoire : `source`, `is_simulated`, horodatage, serveur, version des règles.
- Pas d'adresse exacte par défaut.
- Signalement, alerte et incident restent distincts.
- Les comptes de démonstration portent `account_kind = demo`.

## 2. Entités

| Entité | Rôle |
| --- | --- |
| users | Comptes |
| roles / permissions | Autorisation |
| user_profiles | Profil abonné |
| devices | Appareils |
| geographic_zones | Zones, géométrie PostGIS |
| test_servers | Serveurs de mesure |
| test_sessions | Sessions de diagnostic |
| network_measurements | Mesures réseau |
| wifi_measurements | Mesures Wi-Fi autorisées |
| diagnosis_runs / diagnosis_findings | Exécutions et hypothèses |
| recommendations | Recommandations |
| user_reports | Signalements |
| alerts / alert_evidence | Alertes et justificatifs |
| incidents / incident_events | Incidents qualifiés et historique |
| incident_alerts / incident_reports | Relations |
| model_versions | Versions de modèles |
| diagnosis_feedback | Retours |
| audit_logs | Journal d'audit |
| notifications | Notifications in-app |

## 3. Diagramme conceptuel

```mermaid
erDiagram
  users ||--o{ user_profiles : possede
  users ||--o{ devices : utilise
  users ||--o{ test_sessions : lance
  users ||--o{ user_reports : declare
  users }o--o{ roles : porte
  roles }o--o{ permissions : autorise
  geographic_zones ||--o{ test_sessions : situe
  geographic_zones ||--o{ alerts : concerne
  test_servers ||--o{ test_sessions : recoit
  test_sessions ||--o{ network_measurements : produit
  test_sessions ||--o{ wifi_measurements : produit
  test_sessions ||--o{ diagnosis_runs : declenche
  diagnosis_runs ||--o{ diagnosis_findings : contient
  diagnosis_runs ||--o{ recommendations : propose
  diagnosis_runs ||--o{ diagnosis_feedback : recoit
  user_reports }o--o| test_sessions : peut_associer
  alerts ||--o{ alert_evidence : justifie
  alerts }o--o{ incidents : alimente
  user_reports }o--o{ incidents : alimente
  incidents ||--o{ incident_events : historise
  users ||--o{ audit_logs : agit
```

## 4. Ce que la Phase 2 persiste vraiment

- tables techniques Laravel et Sanctum ;
- `users.account_kind`, `users.status` ;
- `roles`, `permissions`, pivots ;
- `user_profiles`, `user_consents`, `devices` ;
- `geographic_zones` avec géométrie PostGIS ;
- `audit_logs` ;
- tables métier suivantes déjà créées pour les relations : tests, diagnostics, signalements, alertes, incidents, notifications.

Les comptes et zones seedés sont fictifs. Aucune donnée Moov Africa n'est seedée. Les clés `users.id` restent des entiers Laravel ; les objets métier utilisent des UUID.
