<?php

return [
    /*
     * Activation volontaire du planificateur automatique.
     * false par défaut, y compris si CORRELATION_SCHEDULER_ENABLED est absent.
     * L'exécution manuelle de correlation:evaluate n'est pas concernée.
     */
    'scheduler_enabled' => filter_var(
        env('CORRELATION_SCHEDULER_ENABLED', false),
        FILTER_VALIDATE_BOOLEAN,
    ),
];
