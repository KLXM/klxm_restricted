<?php

declare(strict_types=1);

namespace KLXM\Restricted\Cronjob;

use KLXM\Restricted\Media\RequestPrivacy;
use rex_cronjob;

/** Anfragen und Freitext-Angaben nach der Frist aus den Einstellungen anonymisieren (DSGVO) */
class AnonymizeRequestsCronjob extends rex_cronjob
{
    public function execute()
    {
        $days = RequestPrivacy::retentionDays();
        if ($days <= 0) {
            $this->setMessage('Anonymisierung ist ausgeschaltet (Frist 0).');

            return true;
        }
        $r = RequestPrivacy::anonymize($days);
        $this->setMessage(sprintf('Anonymisiert: %d Anfrage(n), %d Tabellen-Einträge, %d Statistik-Angabe(n) – Frist %d Tage.', $r['requests'], $r['inquiries'], $r['survey'], $days));

        return true;
    }

    public function getTypeName()
    {
        return 'KLXM Restricted: Anfragen anonymisieren';
    }

    public function getParamFields()
    {
        return [];
    }
}
