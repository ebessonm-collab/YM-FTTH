<?php

namespace App\Support;

class PermissionCatalog
{
    public const PROFILE_READ_SELF = 'profile.read.self';

    public const PROFILE_UPDATE_SELF = 'profile.update.self';

    public const TESTS_CREATE_SELF = 'tests.create.self';

    public const TESTS_READ_SELF = 'tests.read.self';

    public const TESTS_READ_ZONE = 'tests.read.zone';

    public const DIAGNOSIS_READ_ZONE = 'diagnosis.read.zone';

    public const DIAGNOSIS_READ_ALL = 'diagnosis.read.all';

    public const DIAGNOSIS_SETTINGS_MANAGE = 'diagnosis.settings.manage';

    public const TEST_SERVERS_MANAGE = 'test_servers.manage';

    public const REPORTS_CREATE_SELF = 'reports.create.self';

    public const REPORTS_READ_SELF = 'reports.read.self';

    public const REPORTS_READ_ZONE = 'reports.read.zone';

    public const REPORTS_READ_ALL = 'reports.read.all';

    public const REPORTS_QUALIFY = 'reports.qualify';

    public const ALERTS_READ = 'alerts.read';

    public const ALERTS_READ_ZONE = 'alerts.read.zone';

    public const ALERTS_READ_ALL = 'alerts.read.all';

    public const ALERTS_CONFIRM = 'alerts.confirm';

    public const ALERTS_REJECT = 'alerts.reject';

    public const INCIDENTS_READ = 'incidents.read';

    public const INCIDENTS_READ_ALL = 'incidents.read.all';

    public const INCIDENTS_CREATE_MANUAL = 'incidents.create.manual';

    public const INCIDENTS_CREATE_FROM_ALERT = 'incidents.create.from_alert';

    public const INCIDENTS_ASSIGN = 'incidents.assign';

    public const INCIDENTS_PUBLISH = 'incidents.publish';

    public const INCIDENTS_TRANSITION = 'incidents.transition';

    public const INCIDENTS_COMMENT = 'incidents.comment';

    public const INCIDENTS_LINK_REPORT = 'incidents.link_report';

    public const INCIDENTS_READ_PUBLISHED_ZONE = 'incidents.read.published.zone';

    public const OPERATOR_ACCESS = 'operator.access';

    public const USERS_MANAGE = 'users.manage';

    public const ZONES_MANAGE = 'zones.manage';

    public const AUDIT_READ = 'audit.read';

    public const ROLES_READ = 'roles.read';

    /**
     * @return array<string, string>
     */
    public static function permissions(): array
    {
        return [
            self::PROFILE_READ_SELF => 'Lire son profil',
            self::PROFILE_UPDATE_SELF => 'Mettre à jour son profil',
            self::TESTS_CREATE_SELF => 'Créer ses sessions de test',
            self::TESTS_READ_SELF => 'Lire ses sessions de test',
            self::TESTS_READ_ZONE => 'Lire les tests de son périmètre géographique',
            self::DIAGNOSIS_READ_ZONE => 'Lire les diagnostics de son périmètre géographique',
            self::DIAGNOSIS_READ_ALL => 'Lire les diagnostics de toutes les zones',
            self::DIAGNOSIS_SETTINGS_MANAGE => 'Gérer les paramètres de diagnostic',
            self::TEST_SERVERS_MANAGE => 'Gérer les serveurs de mesure',
            self::REPORTS_CREATE_SELF => 'Créer ses signalements',
            self::REPORTS_READ_SELF => 'Lire ses signalements',
            self::REPORTS_READ_ZONE => 'Lire les signalements de son périmètre géographique',
            self::REPORTS_READ_ALL => 'Lire les signalements de toutes les zones',
            self::REPORTS_QUALIFY => 'Qualifier un signalement',
            self::ALERTS_READ => 'Lire les alertes',
            self::ALERTS_READ_ZONE => 'Lire les alertes de son périmètre géographique',
            self::ALERTS_READ_ALL => 'Lire les alertes de toutes les zones',
            self::ALERTS_CONFIRM => 'Confirmer une alerte',
            self::ALERTS_REJECT => 'Rejeter une alerte',
            self::INCIDENTS_READ => 'Lire les incidents opérateur',
            self::INCIDENTS_READ_ALL => 'Lire les incidents de toutes les zones',
            self::INCIDENTS_CREATE_MANUAL => 'Créer un incident manuellement',
            self::INCIDENTS_CREATE_FROM_ALERT => 'Transformer une alerte en incident',
            self::INCIDENTS_ASSIGN => 'Affecter un incident',
            self::INCIDENTS_PUBLISH => 'Publier ou dépublier un incident',
            self::INCIDENTS_TRANSITION => 'Changer le statut d\'un incident',
            self::INCIDENTS_COMMENT => 'Commenter un incident',
            self::INCIDENTS_LINK_REPORT => 'Rattacher un signalement à un incident',
            self::INCIDENTS_READ_PUBLISHED_ZONE => 'Lire les incidents publiés de sa zone',
            self::OPERATOR_ACCESS => 'Accéder au dashboard opérateur',
            self::USERS_MANAGE => 'Gérer les utilisateurs',
            self::ZONES_MANAGE => 'Gérer les zones',
            self::AUDIT_READ => 'Lire le journal d\'audit',
            self::ROLES_READ => 'Lire les rôles',
        ];
    }

    /**
     * @return array<string, array{label: string, permissions: list<string>}>
     */
    public static function roles(): array
    {
        $all = array_keys(self::permissions());

        return [
            'subscriber' => [
                'label' => 'Abonné',
                'permissions' => [
                    self::PROFILE_READ_SELF,
                    self::PROFILE_UPDATE_SELF,
                    self::TESTS_CREATE_SELF,
                    self::TESTS_READ_SELF,
                    self::REPORTS_CREATE_SELF,
                    self::REPORTS_READ_SELF,
                    self::INCIDENTS_READ_PUBLISHED_ZONE,
                ],
            ],
            'support_agent' => [
                'label' => 'Agent support',
                'permissions' => [
                    self::OPERATOR_ACCESS,
                    self::PROFILE_READ_SELF,
                    self::REPORTS_READ_ZONE,
                    self::REPORTS_QUALIFY,
                    self::TESTS_READ_ZONE,
                    self::INCIDENTS_READ,
                    self::INCIDENTS_COMMENT,
                    self::DIAGNOSIS_READ_ZONE,
                    self::ALERTS_READ,
                    self::ALERTS_READ_ZONE,
                    self::ALERTS_CONFIRM,
                    self::ALERTS_REJECT,
                ],
            ],
            'analyst' => [
                'label' => 'Analyste réseau',
                'permissions' => [
                    self::OPERATOR_ACCESS,
                    self::PROFILE_READ_SELF,
                    self::REPORTS_READ_ZONE,
                    self::TESTS_READ_ZONE,
                    self::DIAGNOSIS_READ_ZONE,
                    self::ALERTS_READ,
                    self::ALERTS_READ_ZONE,
                    self::INCIDENTS_READ,
                    self::INCIDENTS_COMMENT,
                ],
            ],
            'supervisor' => [
                'label' => 'Superviseur',
                'permissions' => [
                    self::OPERATOR_ACCESS,
                    self::PROFILE_READ_SELF,
                    self::REPORTS_READ_ZONE,
                    self::REPORTS_QUALIFY,
                    self::TESTS_READ_ZONE,
                    self::ALERTS_READ,
                    self::ALERTS_READ_ZONE,
                    self::ALERTS_CONFIRM,
                    self::ALERTS_REJECT,
                    self::INCIDENTS_READ,
                    self::INCIDENTS_CREATE_MANUAL,
                    self::INCIDENTS_CREATE_FROM_ALERT,
                    self::INCIDENTS_ASSIGN,
                    self::INCIDENTS_PUBLISH,
                    self::INCIDENTS_TRANSITION,
                    self::INCIDENTS_COMMENT,
                    self::INCIDENTS_LINK_REPORT,
                    self::DIAGNOSIS_READ_ZONE,
                ],
            ],
            'administrator' => [
                'label' => 'Administrateur',
                'permissions' => $all,
            ],
        ];
    }
}
