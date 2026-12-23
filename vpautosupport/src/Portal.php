<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace GlpiPlugin\Vpautosupport;

use Glpi\Urgency;

use RuntimeException;
use Session;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Ticket;

final class Portal
{
    private const PREFIX = '/plugins/vpautosupport';
    private const HEADERS = [
        'Cache-Control' => 'private, no-store, max-age=0',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'same-origin',
        'Content-Security-Policy' => "default-src 'self'; base-uri 'none'; frame-ancestors 'self'; form-action 'self'; object-src 'none'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; font-src 'self' data:",
    ];

    public static function getMenuContent(): array
    {
        return [
            'title' => 'Support VPauto', 'icon' => 'ti ti-headset',
            'page' => self::PREFIX . '/front/index.php',
        ];
    }

    private static function activeEntity(): int
    {
        $entity = (int) Session::getActiveEntity();
        if ($entity < 0 || !Session::haveAccessToEntity($entity)) {
            throw new SubmissionError('Sélectionnez une entité GLPI active.');
        }
        return $entity;
    }

    public static function page(): Response
    {
        global $CFG_GLPI;
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            return new Response('', 405, ['Allow' => 'GET']);
        }
        if (!Ticket::canView() && !Ticket::canCreate()) {
            return new Response('Accès aux tickets non autorisé.', 403, self::HEADERS);
        }
        $base = rtrim($CFG_GLPI['root_doc'], '/');
        $root = $base . self::PREFIX;
        $first = trim((string) ($_SESSION['glpifirstname'] ?? '')) ?: (string) $_SESSION['glpiname'];
        $last = (string) ($_SESSION['glpirealname'] ?? '');
        $config = [
            'endpoint' => $root . '/front/api.php',
            'nativeURL' => $base . (Session::getCurrentInterface() === 'helpdesk' ? '/Helpdesk' : '/front/central.php'),
            'documentBase' => $base . '/front/document.send.php',
            'firstName' => $first,
            'initials' => mb_strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1)),
            'csrf' => Session::getNewCSRFToken(true),
            'maxBytes' => Attachments::limit(),
            'urgencies' => array_values(array_intersect([2,3,4,5], array_keys(Urgency::getEnabledUrgencyValuesForDropdown()))),
            'canCreate' => Ticket::canCreate(),
        ];
        $html = file_get_contents(dirname(__DIR__) . '/templates/portal.html');
        return new Response(strtr($html, [
            '@@ROOT@@' => htmlspecialchars($root, ENT_QUOTES, 'UTF-8'),
            '@@CONFIG@@' => htmlspecialchars(json_encode($config, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'),
        ]), 200, self::HEADERS);
    }

    private static function id(array $params): int
    {
        $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            throw new SubmissionError('Numéro de ticket invalide.');
        }
        return $id;
    }

    private static function send(array $payload, int $status = 200): JsonResponse
    {
        $response = new JsonResponse(null, $status, self::HEADERS);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_INVALID_UTF8_SUBSTITUTE);
        return $response->setData(['ok' => $status === 200, 'csrf' => Session::getNewCSRFToken(true)] + $payload);
    }

    public static function api(): Response
    {
        $support = new Support();
        $uploads = new Attachments();
        $method = $_SERVER['REQUEST_METHOD'];
        try {
            if ($method === 'GET') {
                return match ($_GET['action'] ?? '') {
                    'list' => self::send(['tickets' => $support->listMine()]),
                    'detail' => self::send(['ticket' => $support->detail(self::id($_GET))]),
                    default => self::send(['error' => 'Lecture inconnue.'], 400),
                };
            }
            if ($method !== 'POST') {
                return self::send(['error' => 'Opération non autorisée.'], 405);
            }
            // Le noyau GLPI a déjà vérifié le jeton à usage unique du formulaire.
            $action = $_POST['action'] ?? '';
            $allowed = match ($action) {
                'create' => ['category', 'detail', 'extra', 'subject', 'description', 'urgency'],
                'reply' => ['id', 'text'],
                'approve' => ['id', 'revision', 'solutionId', 'quality', 'speed', 'comment'],
                'refuse' => ['id', 'revision', 'solutionId', 'comment'],
                default => throw new SubmissionError('Action inconnue.'),
            };
            if (array_diff(array_keys($_POST), $allowed, ['action', '_glpi_csrf_token'])) {
                throw new SubmissionError('Champs inattendus. Rechargez le formulaire.');
            }
            if (in_array($action, ['approve', 'refuse'], true)) {
                if ($_FILES) {
                    throw new SubmissionError('Aucune pièce jointe attendue.');
                }
                return self::send($support->respond(self::id($_POST), $action, $_POST));
            }
            $followup = null;
            if ($action === 'create') {
                $values = (new Catalog(self::activeEntity()))->normalize($_POST);
                $files = $uploads->prepare($_FILES);
                $id = $support->create($values + ['files' => $files]);
            } else {
                $id = self::id($_POST);
                $text = Catalog::field($_POST, 'text', 10000, true, true);
                $files = $uploads->prepare($_FILES);
                $followup = $support->reply($id, $text, $files);
            }
            $payload = ['id' => $id];
            if ($files) {
                try {
                    $verified = $support->hasAllAttachments($id, $followup, $files);
                } catch (Throwable $e) {
                    $verified = false;
                    self::logException($e);
                }
                if (!$verified) {
                    $payload['warning'] = 'Envoi enregistré. Vérifiez les pièces jointes dans le ticket avant de renvoyer un fichier manquant.';
                }
            }
            return self::send($payload);
        } catch (Throwable $e) {
            if ($e instanceof SubmissionError || ($e instanceof RuntimeException && $e->getCode() === Support::ERROR_CODE)) {
                return self::send(['error' => $e->getMessage()], 422);
            }
            self::logException($e);
            return self::send(['error' => 'Opération non confirmée. Consultez vos tickets avant de réessayer.'], 500);
        } finally {
            $uploads->cleanup();
        }
    }

    private static function logException(Throwable $e): void
    {
        error_log('[vpautosupport] ' . get_class($e) . ' ' . basename($e->getFile()) . ' L' . $e->getLine());
    }
}
