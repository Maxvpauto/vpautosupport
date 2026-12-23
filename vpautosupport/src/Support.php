<?php

declare(strict_types=1);

namespace GlpiPlugin\Vpautosupport;

use CommonITILActor;
use Document;
use Document_Item;
use Glpi\DBAL\QuerySubQuery;
use Glpi\RichText\RichText;
use Glpi\Urgency;
use ITILCategory;
use ITILFollowup;
use ITILSolution;
use RequestType;
use RuntimeException;
use Session;
use Ticket;
use Ticket_User;

/** Opérations du demandeur connecté. Les tableaux retournés contiennent du texte brut. */
final class Support
{
    /** Seuls ces messages fonctionnels peuvent être affichés par le contrôleur. */
    public const ERROR_CODE = 45100;

    /** @var array<string, string> Empreintes GLPI de cet envoi, avant déplacement. */
    private array $expectedFiles = [];

    public function listMine(): array
    {
        $uid = $this->userId();
        $entities = array_values(Session::getActiveEntities());
        if (!$entities || !Ticket::canView()) {
            return [];
        }

        // L'appartenance à un groupe, le rôle d'observateur ou les droits de
        // technicien ne suffisent jamais à inclure un ticket dans cet espace.
        $rows = (new Ticket())->find([
            'id' => new QuerySubQuery([
                'SELECT' => 'tickets_id',
                'FROM' => Ticket_User::getTable(),
                'WHERE' => ['users_id' => $uid, 'type' => CommonITILActor::REQUESTER],
            ]),
            'is_deleted' => 0,
            'entities_id' => $entities,
        ], ['date_mod DESC', 'id DESC'], 200);

        $visible = [];
        foreach ($rows as $row) {
            $ticket = new Ticket();
            $ticket->fields = $row;
            $ticket->post_getFromDB();
            if ($ticket->can((int) $row['id'], \READ)) {
                $visible[] = $row + ['_resolution' => Resolution::metadata($ticket)];
            }
        }
        return $this->summaries($visible);
    }

    public function detail(int $id): array
    {
        $uid = $this->userId();
        $ticket = $this->myTicket($id, $uid);
        $detail = $this->summaries([$ticket->fields])[0] + Resolution::metadata($ticket);
        $detail['canReply'] = $this->canReply($ticket, $uid);
        $first = $this->message($ticket, $ticket->fields, (int) $ticket->fields['users_id_recipient'], $uid);

        // Seuls les identifiants des messages réellement visibles serviront à
        // chercher les pièces jointes. Aucun historique, tâche ou note interne.
        $parents = [Ticket::class => [$id]];
        $messages = [];
        foreach ([ITILFollowup::class, ITILSolution::class] as $class) {
            if (!$class::canView()) {
                continue;
            }
            $where = ['itemtype' => Ticket::class, 'items_id' => $id];
            if ($class === ITILFollowup::class) {
                $where['is_private'] = 0;
            }
            foreach ((new $class())->find($where, ['date_creation ASC', 'id ASC']) as $row) {
                $item = new $class();
                $item->setParentItem($ticket);
                $item->fields = $row;
                $item->post_getFromDB();
                $itemId = (int) $row['id'];
                if (!empty($row['is_private']) || !$item->can($itemId, \READ)) {
                    continue;
                }
                $parents[$class][] = $itemId;
                $messages[$class . '_' . $itemId] = $this->message($ticket, $row, (int) $row['users_id'], $uid);
            }
        }
        uasort($messages, static fn(array $a, array $b): int => strcmp($a['date'], $b['date']));
        $messages = [Ticket::class . '_' . $id => $first] + $messages;
        foreach ($this->visibleFiles($ticket, $parents) as $key => $doc) {
            if (isset($messages[$key])) {
                $messages[$key]['files'][] = [
                    'id' => (int) $doc->getID(),
                    'name' => basename(str_replace('\\', '/', $doc->fields['filename'])),
                ];
            }
        }
        $detail['messages'] = array_values($messages);
        return $detail;
    }

    /**
     * L'entité, la catégorie et le type sont déterminés par le serveur.
     * Les fichiers proviennent exclusivement de la préparation par Attachments.
     */
    public function create(array $request): int
    {
        $uid = $this->userId();
        $entity = $request['entity'] ?? null;
        $type = $request['type'] ?? null;
        $category = $request['category'] ?? null;
        $urgency = $request['urgency'] ?? null;
        $title = is_string($request['subject'] ?? null) ? trim($request['subject']) : '';
        if (!is_int($entity) || !Session::haveAccessToEntity($entity) || !Ticket::canCreate()) {
            throw new RuntimeException('Vous ne pouvez pas créer de ticket dans cette entité.', self::ERROR_CODE);
        }
        if ($title === '' || mb_strlen($title, 'UTF-8') > 255 || preg_match('/[\x00-\x1f]/', $title)) {
            throw new RuntimeException('Renseignez un titre sur une ligne de 255 caractères maximum.', self::ERROR_CODE);
        }
        if (!is_int($urgency) || !isset(Urgency::getEnabledUrgencyValuesForDropdown()[$urgency])) {
            throw new RuntimeException('Ce niveau d’urgence est indisponible dans GLPI.', self::ERROR_CODE);
        }
        if (!in_array($type, [Ticket::INCIDENT_TYPE, Ticket::DEMAND_TYPE], true)) {
            throw new RuntimeException('Ce type de ticket est indisponible.', self::ERROR_CODE);
        }
        $this->checkCategory($category, $entity, $type);

        // Ne pas importer les autres clés de la requête. GLPI calcule la priorité
        // et applique ses propres règles métier et notifications.
        $input = [
            'name' => $title,
            'content' => $this->html($request['description'] ?? null),
            'entities_id' => $entity,
            'itilcategories_id' => $category ?? 0,
            'urgency' => $urgency,
            'type' => $type,
            '_users_id_requester' => $uid,
        ] + $this->fileInput($request['files'] ?? []);

        $ticket = new Ticket();
        if (!$ticket->can(-1, \CREATE, $input)) {
            throw new RuntimeException('Vous ne pouvez pas créer ce ticket.', self::ERROR_CODE);
        }
        $input = $ticket->enforceReadonlyFields($input, true);
        if (
            (int) ($input['entities_id'] ?? -1) !== $entity
            || ($input['_users_id_requester'] ?? null) !== $uid
            || !empty($input['_actors'])
        ) {
            throw new RuntimeException('Le modèle GLPI ne permet pas de créer ce ticket pour votre compte.', self::ERROR_CODE);
        }
        $id = (int) $ticket->add($input);
        if ($id <= 0) {
            throw new RuntimeException('GLPI n’a pas pu créer le ticket. Vérifiez les champs obligatoires.', self::ERROR_CODE);
        }
        return $id;
    }

    public function reply(int $id, string $text, array $files = []): int
    {
        $uid = $this->userId();
        $ticket = $this->myTicket($id, $uid);
        $input = $this->followupInput($ticket, $uid) + [
            'content' => $this->html($text),
            'requesttypes_id' => RequestType::getDefault('followup'),
        ] + $this->fileInput($files);

        $followup = new ITILFollowup();
        $followup->setParentItem($ticket);
        if (
            in_array($ticket->fields['status'], Ticket::getClosedStatusArray())
            || !$followup->can(-1, \CREATE, $input)
            || ($files && !$ticket->canAddItem(Document::class))
        ) {
            throw new RuntimeException('Vous ne pouvez pas ajouter cette réponse à ce ticket.', self::ERROR_CODE);
        }
        $followupId = (int) $followup->add($input);
        if ($followupId <= 0) {
            throw new RuntimeException('GLPI n’a pas pu enregistrer votre réponse.', self::ERROR_CODE);
        }
        return $followupId;
    }

    /**
     * À appeler sur la même instance juste après create() ou reply().
     * Le ticket est déjà enregistré. Un échec doit seulement donner un avertissement.
     */
    public function hasAllAttachments(int $ticketId, ?int $followupId, array $files): bool
    {
        if ($files === []) {
            return true;
        }
        try {
            $ticket = $this->myTicket($ticketId, $this->userId());
            $parents = [Ticket::class => [$ticketId]];
            if ($followupId !== null) {
                $followup = new ITILFollowup();
                $followup->setParentItem($ticket);
                if (
                    $followupId <= 0
                    || !$followup->getFromDB($followupId)
                    || $followup->fields['itemtype'] !== Ticket::class
                    || (int) $followup->fields['items_id'] !== $ticketId
                    || !empty($followup->fields['is_private'])
                    || !$followup->can($followupId, \READ)
                ) {
                    return false;
                }
                $parents = [ITILFollowup::class => [$followupId]];
            }
            $present = [];
            foreach ($this->visibleFiles($ticket, $parents) as $doc) {
                $present[$doc->fields['sha1sum']] = true;
            }
            // GLPI peut réutiliser un même document sous un autre nom.
            foreach ($files['_filename'] ?? [] as $name) {
                if (!isset($this->expectedFiles[$name], $present[$this->expectedFiles[$name]])) {
                    return false;
                }
            }
            return isset($files['_filename']);
        } catch (\Throwable) {
            return false;
        }
    }

    public function respond(int $id, string $action, array $input): array
    {
        $uid = $this->userId();
        $this->myTicket($id, $uid);
        return Resolution::respond($id, $action, $input,
            fn() => $this->myTicket($id, $uid),
            fn(string $text) => $this->html($text)
        );
    }

    private function userId(): int
    {
        $uid = (int) Session::getLoginUserID();
        if ($uid < 1 || Session::isCron() || Session::isInventory()) {
            throw new RuntimeException('Reconnectez-vous à GLPI pour accéder à vos tickets.', self::ERROR_CODE);
        }
        return $uid;
    }

    private function myTicket(int $id, int $uid): Ticket
    {
        $ticket = new Ticket();
        if (
            $id <= 0
            || !$ticket->getFromDB($id)
            || $ticket->isDeleted()
            || !Session::haveAccessToEntity($ticket->getEntityID())
            || !$ticket->isUser(CommonITILActor::REQUESTER, $uid)
            || !$ticket->can($id, \READ)
        ) {
            throw new RuntimeException('Ce ticket est introuvable ou inaccessible.', self::ERROR_CODE);
        }
        return $ticket;
    }

    private function followupInput(Ticket $ticket, int $uid): array
    {
        return [
            'itemtype' => Ticket::class,
            'items_id' => $ticket->getID(),
            'users_id' => $uid,
            'is_private' => 0,
        ];
    }

    private function canReply(Ticket $ticket, int $uid): bool
    {
        $input = $this->followupInput($ticket, $uid);
        $followup = new ITILFollowup();
        $followup->setParentItem($ticket);
        return !in_array($ticket->fields['status'], Ticket::getClosedStatusArray())
            && $followup->can(-1, \CREATE, $input);
    }

    private function checkCategory(mixed $id, int $entity, int $type): void
    {
        if ($id === null) {
            return;
        }
        $category = new ITILCategory();
        $flag = $type === Ticket::INCIDENT_TYPE ? 'is_incident' : 'is_request';
        if (
            !is_int($id) || $id <= 0
            || !$category->getFromDB($id)
            || !$category->isAccessibleFromEntities([$entity])
            || empty($category->fields[$flag])
        ) {
            throw new RuntimeException('La catégorie configurée est indisponible pour ce ticket.', self::ERROR_CODE);
        }
    }

    /** Un seul chargement groupé, limité aux tickets visibles du demandeur. */
    private function technicians(array $rows): array
    {
        global $DB;
        $entities = array_column($rows, 'entities_id', 'id');
        if (!$entities) {
            return [];
        }
        $people = $DB->request([
            'SELECT' => ['a.tickets_id', 'a.users_id', 'u.firstname', 'u.realname'],
            'FROM' => 'glpi_tickets_users AS a',
            'INNER JOIN' => ['glpi_users AS u' => ['ON' => ['u' => 'id', 'a' => 'users_id']]],
            'WHERE' => ['a.type' => CommonITILActor::ASSIGN, 'a.tickets_id' => array_keys($entities),
                'u.is_deleted' => 0, 'u.id' => ['>', 0]],
            'ORDER' => ['a.tickets_id ASC', 'a.id ASC'],
        ]);
        $byTicket = $names = [];
        foreach ($people as $person) {
            $id = (int) $person['tickets_id'];
            $uid = (int) $person['users_id'];
            $entity = (int) $entities[$id];
            if (!isset($names[$entity][$uid])) {
                $alias = \User::getAnonymizedNameForUser($uid, $entity);
                $full = trim((string) $person['firstname'] . ' ' . (string) $person['realname']);
                $label = trim($alias ?? $full);
                $names[$entity][$uid] = $label !== '' && !str_contains($label, '@') ? $label : 'Support IT';
            }
            $name = $names[$entity][$uid];
            if (!in_array($name, $byTicket[$id] ?? [], true)) {
                $byTicket[$id][] = $name;
            }
        }
        return $byTicket;
    }

    /** Les équipes ne sont lues que pour les tickets sans technicien. */
    private function teams(array $rows, array $technicians): array
    {
        global $DB;
        $entities = array_diff_key(array_column($rows, 'entities_id', 'id'), $technicians);
        if (!$entities) {
            return [];
        }
        $groups = $DB->request([
            'SELECT' => ['a.tickets_id', 'g.name'],
            'FROM' => 'glpi_groups_tickets AS a',
            'INNER JOIN' => ['glpi_groups AS g' => ['ON' => ['g' => 'id', 'a' => 'groups_id']]],
            'WHERE' => ['a.type' => CommonITILActor::ASSIGN, 'a.tickets_id' => array_keys($entities),
                'g.id' => ['>', 0]],
            'ORDER' => ['a.tickets_id ASC', 'a.id ASC'],
        ]);
        $byTicket = [];
        foreach ($groups as $group) {
            $id = (int) $group['tickets_id'];
            $name = trim(\Group::getAnonymizedName((int) $entities[$id]) ?? (string) $group['name']);
            if ($name !== '' && !in_array($name, $byTicket[$id] ?? [], true)) {
                $byTicket[$id][] = $name;
            }
        }
        return $byTicket;
    }

    private function summaries(array $rows): array
    {
        $technicians = $this->technicians($rows);
        $teams = $this->teams($rows, $technicians);
        $ids = array_values(array_unique(array_filter(array_column($rows, 'itilcategories_id'))));
        $categories = $ids ? (new ITILCategory())->find(['id' => $ids]) : [];
        $result = [];
        foreach ($rows as $row) {
            $categoryId = (int) $row['itilcategories_id'];
            $entity = (int) $row['entities_id'];
            $label = '';
            if (isset($categories[$categoryId])) {
                $category = new ITILCategory();
                $category->fields = $categories[$categoryId];
                if ($category->isAccessibleFromEntities([$entity])) {
                    $label = (string) $category->fields['name'];
                }
            }
            $result[] = [
                'id' => (int) $row['id'],
                'subject' => (string) $row['name'],
                'status' => (int) $row['status'],
                'technicians' => $technicians[(int) $row['id']] ?? [],
                'teams' => $teams[(int) $row['id']] ?? [],
                'urgency' => (int) $row['urgency'],
                'category' => $categoryId,
                'categoryName' => $label,
                'created' => (string) ($row['date'] ?? $row['date_creation'] ?? ''),
                'modified' => (string) ($row['date_mod'] ?? $row['date'] ?? ''),
                'entity' => $entity,
            ] + ($row['_resolution'] ?? []);
        }
        return $result;
    }

    private function message(Ticket $ticket, array $row, int $authorId, int $uid): array
    {
        $mine = $authorId === $uid;
        $otherRequester = $authorId > 0 && !$mine && $ticket->isUser(CommonITILActor::REQUESTER, $authorId);
        return [
            'text' => trim(RichText::getTextFromHtml(
                (string) $row['content'],
                compact: true,
                preserve_case: true
            )),
            'date' => (string) ($row['date'] ?? $row['date_creation'] ?? ''),
            'mine' => $mine,
            'author' => $mine ? 'Vous' : ($otherRequester ? 'Autre demandeur' : 'Support IT'),
            'files' => [],
        ];
    }

    /** @return \Generator<string, Document> */
    private function visibleFiles(Ticket $ticket, array $parents): \Generator
    {
        $links = [];
        foreach ($parents as $type => $ids) {
            $links[] = ['itemtype' => $type, 'items_id' => $ids];
        }
        $context = ['itemtype' => Ticket::class, 'items_id' => $ticket->getID()];
        foreach ((new Document_Item())->find(['OR' => $links], ['id ASC']) as $link) {
            $key = $link['itemtype'] . '_' . $link['items_id'];
            $id = (int) $link['documents_id'];
            $doc = new Document();
            if (
                !$doc->getFromDB($id)
                || $doc->isDeleted()
                || !empty($doc->fields['is_blacklisted'])
                || empty($doc->fields['filename'])
                || empty($doc->fields['filepath'])
                || !$doc->isAccessibleFromEntities([$ticket->getEntityID()])
                || !$doc->canViewFile($context)
            ) {
                continue;
            }
            yield $key => $doc;
        }
    }

    private function html(mixed $text): string
    {
        if (!is_string($text) || trim($text) === '' || str_contains($text, "\0")) {
            throw new RuntimeException('Saisissez un message.', self::ERROR_CODE);
        }
        $escaped = htmlspecialchars(trim($text), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        return '<p>' . nl2br($escaped, false) . '</p>';
    }

    /** Uniquement les fichiers mis en attente par Attachments dans GLPI_TMP_DIR. */
    private function fileInput(mixed $files): array
    {
        if ($files === []) {
            return [];
        }
        $this->expectedFiles = [];
        $error = 'Une pièce jointe est invalide ou a expiré. Ajoutez-la de nouveau.';
        foreach (['_filename', '_prefix_filename', '_tag_filename'] as $key) {
            if (!is_array($files[$key] ?? null) || !array_is_list($files[$key])) {
                throw new RuntimeException($error, self::ERROR_CODE);
            }
        }
        $names = $files['_filename'];
        $prefixes = $files['_prefix_filename'];
        $tags = $files['_tag_filename'];
        if (count($prefixes) !== count($names) || count($tags) !== count($names)) {
            throw new RuntimeException($error, self::ERROR_CODE);
        }
        foreach ($names as $i => $name) {
            $prefix = $prefixes[$i];
            if (
                !is_string($prefix) || !preg_match('/^vpa_[0-9a-f]{32}_$/D', $prefix)
                || !is_string($name) || !str_starts_with($name, $prefix) || $name === $prefix
                || preg_match('~[\\\\/:\x00-\x1f]~', $name)
                || $tags[$i] !== ''
                || is_link(\GLPI_TMP_DIR . '/' . $name)
                || !is_file(\GLPI_TMP_DIR . '/' . $name)
            ) {
                throw new RuntimeException($error, self::ERROR_CODE);
            }
            // Même empreinte de déduplication que Document::getFromDBbyContent().
            $hash = sha1_file(\GLPI_TMP_DIR . '/' . $name);
            if ($hash === false) {
                throw new RuntimeException($error, self::ERROR_CODE);
            }
            $this->expectedFiles[$name] = $hash;
        }
        return ['_filename' => $names, '_prefix_filename' => $prefixes, '_tag_filename' => $tags];
    }
}
