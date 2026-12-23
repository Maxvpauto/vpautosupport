<?php

declare(strict_types=1);

namespace GlpiPlugin\Vpautosupport;

final class Reminder
{
    public static function enqueue(\Ticket $ticket): int
    {
        global $CFG_GLPI, $DB;
        if (empty($CFG_GLPI['use_notifications']) || empty($CFG_GLPI['notifications_mailing'])) {
            return 0;
        }
        $id = (int) $ticket->getID();
        $entity = (int) $ticket->fields['entities_id'];
        $mode = \Notification_NotificationTemplate::MODE_MAIL;
        $event = 'vpautosupport_reminder';
        $target = (new \NotificationTargetTicket($entity, $event, $ticket))
            ->setMode($mode)->setEvent(\NotificationEventMailing::class)->setAllowResponse(false);
        // Aucun destinataire implicite, aucun modèle de notification associé à cet événement.
        $target->target = [];
        $target->data['notifications_id'] = 0;
        $actors = $DB->request([
            'SELECT' => ['users_id', 'alternative_email'], 'FROM' => \Ticket_User::getTable(),
            'WHERE' => ['tickets_id' => $id, 'type' => \CommonITILActor::REQUESTER,
                'use_notification' => 1, 'users_id' => ['>', 0]],
            'ORDER' => 'id ASC',
        ]);
        $allowed = [];
        foreach ($actors as $actor) {
            $uid = (int) $actor['users_id'];
            $email = trim((string) $actor['alternative_email']);
            if ($email === '' || !\NotificationMailing::isUserAddressValid($email)) {
                $email = trim((string) \UserEmail::getDefaultForUser($uid));
            }
            if ($email === '' || !\NotificationMailing::isUserAddressValid($email)) {
                continue;
            }
            $email = \Toolbox::strtolower($email);
            $allowed[$uid][$email] = true;
            $target->addToRecipientsList(['users_id' => $uid, 'email' => $email]);
        }
        // Ne retenir que les demandeurs, même si d’autres extensions ajoutent des destinataires.
        $recipients = [];
        foreach ($target->getTargets() as $row) {
            $email = (string) ($row['email'] ?? '');
            if (isset($allowed[(int) ($row['users_id'] ?? 0)][$email])) {
                $recipients[$email] = $row;
            }
        }
        if (!$recipients) {
            return 0;
        }
        $sender = $target->getSender();
        $base = rtrim(trim((string) $target->getUrlBase()), '/');
        if (empty($sender['email']) || !\NotificationMailing::isUserAddressValid($sender['email'])
            || !filter_var($base, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $base)) {
            throw new \RuntimeException('Vérifiez l’expéditeur et l’URL de base de GLPI.');
        }
        $url = $base . '/plugins/vpautosupport/front/index.php#ticket-' . $id;
        $body = "Bonjour,\n\nVotre ticket n°{$id} est indiqué comme résolu.\n\n"
            . "Si tout fonctionne, cliquez sur « Valider la résolution » et notez la qualité et la vitesse de résolution.\n"
            . "Si le problème persiste, refusez la résolution depuis votre ticket et précisez ce qui bloque.\n\n"
            . "Sans refus, GLPI clôturera automatiquement le ticket sept jours après sa résolution. "
            . "Si vous avez déjà répondu, ignorez ce rappel.\n\nOuvrir mon ticket\n{$url}\n\nL’équipe support VPauto";
        $seen = [];
        foreach ($recipients as $recipient) {
            $uid = (int) ($recipient['users_id'] ?? 0);
            if ($uid <= 0 || isset($seen[$uid])) {
                continue;
            }
            $queued = (new \QueuedNotification())->add([
                'itemtype' => \Ticket::class, 'items_id' => $id, 'entities_id' => $entity,
                'notificationtemplates_id' => 0, 'mode' => $mode, 'event' => $event,
                'sender' => $sender['email'], 'sendername' => (string) ($sender['name'] ?? ''),
                'recipient' => $recipient['email'], 'recipientname' => (string) ($recipient['username'] ?? ''),
                'name' => "[Support VPauto #{$id}] Votre problème est-il résolu ?",
                'body_text' => $body, 'attach_documents' => \NotificationSetting::ATTACH_NO_DOCUMENT,
                'headers' => ['Auto-Submitted' => 'auto-generated', 'X-Auto-Response-Suppress' => 'All'],
            ]);
            if (!$queued) {
                throw new \RuntimeException('Impossible de mettre la relance en file.');
            }
            $seen[$uid] = true;
        }
        return count($seen);
    }
}
