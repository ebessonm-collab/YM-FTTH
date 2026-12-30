<?php

namespace App\Modules\Reports;

class ReportCatalog
{
    public const DISCLAIMER = 'Déclaration de l\'abonné. Ce n\'est pas une panne confirmée de Moov Africa.';

    public const UNASSIGNED_NOTICE = 'Votre signalement est enregistré. Il n\'est pas encore rattaché à une zone. L\'équipe habilitée pourra l\'affecter.';

    public const ASSIGNED_NOTICE = 'Votre signalement a été rattaché à une zone.';

    /** @var list<string> */
    public const CATEGORIES = [
        'debit_faible',
        'latence',
        'wifi',
        'coupures_ressenties',
        'autre',
    ];

    /** @var list<string> */
    public const OPEN_STATUSES = [
        'nouveau',
        'en_attente_de_qualification',
        'en_cours_analyse',
        'en_investigation',
    ];

    /** @var list<string> */
    public const CLOSED_STATUSES = [
        'resolu',
        'rejete',
        'cloture',
    ];

    /** @var list<string> */
    public const PRIORITIES = ['basse', 'normale', 'haute'];

    public static function subscriberLabel(string $status): string
    {
        return match ($status) {
            'nouveau', 'en_attente_de_qualification' => 'En attente de qualification',
            'en_cours_analyse' => 'En cours d\'analyse',
            'en_investigation' => 'En investigation',
            'resolu' => 'Traitement terminé',
            'rejete' => 'Signalement rejeté',
            'cloture' => 'Clôturé',
            default => 'Statut en cours',
        };
    }

    public static function suggestedCategory(?string $conclusionCode): string
    {
        return match ($conclusionCode) {
            'degradation_probable_wifi' => 'wifi',
            'degradation_probable_connexion' => 'debit_faible',
            'latence_anormale' => 'latence',
            default => 'autre',
        };
    }

    /**
     * @return array<string, list<string>>
     */
    public static function operatorTransitions(): array
    {
        return [
            'en_attente_de_qualification' => ['en_cours_analyse'],
            'en_cours_analyse' => ['en_investigation', 'resolu', 'rejete'],
            'en_investigation' => ['resolu', 'rejete'],
            'resolu' => ['cloture'],
            'rejete' => ['cloture'],
        ];
    }
}
