<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace GlpiPlugin\Vpautosupport;

use Entity;
use Glpi\Urgency;

use ITILCategory;
use Session;
use Ticket;

/** Traduit les choix utilisateur en catégories existantes dans l'entité active. */
final class Catalog
{
    private readonly array $data;
    private readonly int $defaultType;

    public function __construct(private readonly int $entity)
    {
        $this->data = require dirname(__DIR__) . '/data/catalog.php';
        $this->defaultType = (int) Entity::getUsedConfig('tickettype', $entity, '', Ticket::INCIDENT_TYPE);
    }

    public static function field(array $input, string $key, int $max, bool $required = true, bool $multiline = false): string
    {
        $raw = $input[$key] ?? '';
        if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8')
            || preg_match($multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F]/' : '/[\x00-\x1F]/', $raw)
            || mb_strlen($raw) > $max || ($required && trim($raw) === '')) {
            throw new SubmissionError('Vérifiez les champs obligatoires et la longueur du texte.');
        }
        return trim($raw);
    }

    public function normalize(array $input): array
    {
        $index = self::field($input, 'category', 2);
        $detail = self::field($input, 'detail', 120, false);
        $extra = self::field($input, 'extra', 254, false);
        $urgency = self::field($input, 'urgency', 1);
        $subject = self::field($input, 'subject', 150);
        $body = self::field($input, 'description', 10000, true, true);
        $names = array_keys($this->data['routes']);
        if (!isset($names[$index])) {
            throw new SubmissionError('Choisissez une rubrique.');
        }
        if (!in_array($urgency, ['2','3','4','5'], true)
            || !isset(Urgency::getEnabledUrgencyValuesForDropdown()[(int) $urgency])) {
            throw new SubmissionError('Ce niveau d’urgence est désactivé dans GLPI.');
        }
        $app = $names[$index];
        $routes = $this->data['routes'][$app];
        $i = (int) $index;
        $line = "Rubrique : $app";
        if ($i === 0) {
            if (!in_array($detail, $this->data['topics'], true)) {
                throw new SubmissionError('Indiquez le sujet Swift concerné.');
            }
            // La qualification anomalie ou évolution revient au technicien.
            $path = 'ERP > ERP - Assistance';
        } else {
            $pos = array_search($detail, array_column($routes, 0), true);
            if ($pos === false) {
                throw new SubmissionError('Choisissez une précision disponible pour cette rubrique.');
            }
            $path = $routes[$pos][1];
        }
        if ($detail !== '') {
            $line .= " · $detail";
        }
        if ($extra !== '') {
            if ($i === 0) {
                $line .= "\nImmatriculation, dossier ou e-mail : $extra";
            } elseif (in_array($i, [2, 5, 13, 14, 15], true) && filter_var($extra, FILTER_VALIDATE_EMAIL)) {
                $line .= "\nE-mail client : $extra";
            } else {
                throw new SubmissionError('Vérifiez l’adresse e-mail du client.');
            }
        }
        return [
            'subject' => $subject,
            'description' => $line . "\n\n" . $body,
            'urgency' => (int) $urgency,
            'entity' => $this->entity,
        ] + $this->resolve($path);
    }

    public function resolve(string $path): array
    {
        $type = $this->defaultType === Ticket::DEMAND_TYPE ? Ticket::DEMAND_TYPE : Ticket::INCIDENT_TYPE;
        if ($path === '') {
            return ['category' => null, 'type' => $type];
        }
        $parts = explode(' > ', $path);
        $name = end($parts);
        $valid = [];
        foreach ((new ITILCategory())->find(['name' => $name]) as $row) {
            $item = new ITILCategory();
            $item->fields = $row;
            if ($row['name'] !== $name || !$item->isAccessibleFromEntities([$this->entity])) {
                continue;
            }
            if (count($parts) > 1 && $row['completename'] !== $path) {
                continue;
            }
            if (empty($row['is_helpdeskvisible']) || (empty($row['is_incident']) && empty($row['is_request']))) {
                continue;
            }
            $valid[] = $row;
        }
        if (count($valid) !== 1) {
            throw new SubmissionError('Le support doit vérifier la correspondance de cette rubrique dans GLPI. Utilisez l’accès GLPI classique.');
        }
        $row = $valid[0];
        if (empty($row['is_incident'])) {
            $type = Ticket::DEMAND_TYPE;
        } elseif (empty($row['is_request'])) {
            $type = Ticket::INCIDENT_TYPE;
        }
        return ['category' => (int) $row['id'], 'type' => $type];
    }

    /** Diagnostic sans création de ticket ni modification de données. */
    public function diagnostic(): array
    {
        $report = [];
        foreach ($this->data['routes'] as $name => $routes) {
            foreach ($routes as [$detail, $path]) {
                try {
                    $match = $this->resolve($path);
                    $result = $match['category'] === null ? 'Sans catégorie' : '#' . $match['category'];
                    $result .= $match['type'] === Ticket::DEMAND_TYPE ? ' · Demande' : ' · Incident';
                } catch (SubmissionError $e) {
                    $result = 'À vérifier · absente, masquée, non applicable ou ambiguë';
                }
                $report[] = [$name, $detail, $path, $result];
            }
        }
        return $report;
    }
}
