# Support VPauto pour GLPI

L’extension réunit la création d’une demande et le suivi des tickets du collaborateur. Elle utilise la session et les droits de GLPI. Aucun service applicatif annexe.

## 1.1.0 · Version de recette

Dans **Mes tickets**, une affectation individuelle est prioritaire. Si aucune personne n’est affectée, la liste et la fiche affichent la ou les équipes. En l’absence d’affectation, cette mention est masquée. Utiliser **Actualiser** ou revenir sur **Mes tickets** pour reprendre les données GLPI. Les règles d’anonymisation de l’entité s’appliquent.

Sur un ticket **Résolu**, **Valider la résolution** ouvre deux échelles de 1 à 5. Les deux notes sont obligatoires pour le demandeur. Le commentaire est facultatif et réservé à la page de satisfaction. **Mon problème persiste** rouvre le ticket avec un message visible dans les échanges. Un technicien autorisé peut clôturer depuis GLPI sans avis.

## Consulter les résultats

1. Dans GLPI classique, choisir le profil **Technicien**, **Admin** ou **Super-Admin** puis sélectionner l’entité.
2. Ouvrir **Assistance → Satisfaction VPauto**. Après la mise à jour, se reconnecter si le menu est resté en cache.
3. Choisir les dates de clôture et, si nécessaire, la catégorie, le technicien ou l’équipe. Cliquer sur **Appliquer**.

Le menu et la page vérifient le profil actif et les droits. Le portail demandeur ne propose ni lien ni données statistiques, même pour un administrateur. Les profils autorisés sont définis dans `vpautosupport/src/Statistics.php` par nom exact, sans distinction de casse. Les noms personnalisés sont refusés par défaut.

Le périmètre couvre les tickets actuellement clos, accessibles dans l’entité active, depuis l’installation de la 1.1.0. Les filtres d’affectation utilisent les acteurs actuels. Chaque ticket compte une seule fois. La participation correspond aux avis reçus sur les tickets clos de la sélection. Les clôtures sans avis ne diminuent aucune des deux moyennes. La note de vitesse représente le ressenti du demandeur. Les trente avis les plus récents de la sélection apparaissent sous les indicateurs.

## Mise à jour depuis la 1.0.0

Faire d’abord la recette sur une copie de GLPI 11.0.8, sans expédition de courriels. Sauvegarder la base, les fichiers, la configuration, les clés et le répertoire du plugin hors de la racine web. Conserver la version 1.0.0 disponible ci-dessous. Ne jamais déposer la racine du dépôt, ses tests ou son dossier GitHub dans le répertoire des extensions.

1. Télécharger [l’archive de recette contrôlée](https://github.com/Maxvpauto/vpautosupport/archive/812cfbe3185e82fe380e7b95504f260855f1e5e5.zip) et extraire uniquement le sous-dossier `vpautosupport/` contenant `setup.php`. Depuis un répertoire temporaire vide, hors du site, utiliser les commandes suivantes.

```bash
set -eu
rev=812cfbe3185e82fe380e7b95504f260855f1e5e5
curl -fL "https://github.com/Maxvpauto/vpautosupport/archive/$rev.zip" -o vpauto-source.zip
printf '%s  %s\n' 'bba3932b2fc885005f7da93b5cf0d868f5d2395ff4bbed74e8d9e90ec2322571' vpauto-source.zip | sha256sum --check -
unzip -q vpauto-source.zip '*/vpautosupport/*'
test -f "vpautosupport-$rev/vpautosupport/setup.php"
```

2. Dans **Configuration → Plugins → Installé**, désactiver **Support VPauto** sans le désinstaller.
3. Faire remplacer le dossier `plugins/vpautosupport` par le nouveau dossier, avec les mêmes droits. Conserver la copie précédente hors du site.
4. Dans **Configuration → Plugins → Installé**, mettre à jour **Support VPauto**, puis l’activer. Vérifier la version 1.1.0. Les commandes équivalentes après remplacement sont à exécuter depuis la racine GLPI, avec le compte système de GLPI.

```bash
php bin/console plugin:install --username=glpi vpautosupport -n
php bin/console plugin:activate vpautosupport -n
php bin/console plugin:list --path
```

Remplacer `glpi` par un administrateur GLPI existant si nécessaire. Pour les vérifications, consulter **Configuration → Plugins → Installé → Support VPauto → configuration**. Réaliser les essais avec un profil demandeur puis un profil technicien.

## Relance, clôture et retour arrière

Dans **Configuration → Actions automatiques**, rechercher **VpautoResolve**. Seules les nouvelles transitions vers Résolu suivies par la version 1.1.0 sont inscrites dans la table des cycles. Les tickets déjà résolus à l’installation restent hors du traitement automatique. Une nouvelle résolution après réouverture lance un nouveau cycle.

- À J+5, si les notifications sont actives, le plugin prépare un seul rappel en file pour chaque demandeur individuel éligible. Contrôler aussi le traitement GLPI de la file de notifications.
- Au premier passage à partir de J+7, le plugin clôture les tickets toujours résolus sans refus, sans créer de note. En mode GLPI interne, la fréquence dépend de l’activité du site. Pour un déclenchement régulier, vérifier avec l’infrastructure le planificateur GLPI en mode CLI avant de choisir ce mode.
- Conserver la clôture automatique native de l’entité sur **Jamais** pour éviter un traitement concurrent ou rétroactif. Aucune modification du réglage global n’est faite par le plugin.
- Pour interrompre uniquement les traitements programmés, désactiver **VpautoResolve**. Vérifier les messages déjà placés en file. Pour revenir à la version précédente, désactiver le plugin, restaurer le dossier sauvegardé, réinstaller et réactiver la version 1.0.0. Les changements de statut déjà effectués restent dans GLPI. La désinstallation de la 1.1.0 conserve les avis et supprime les cycles en cours.

## Version stable 1.0.0


- Testée sur GLPI 11.0.8 et PHP 8.2.33.
- Un formulaire, des champs adaptés au logiciel et quatre niveaux d’urgence.
- Un espace pour suivre les demandes, répondre et ajouter une pièce jointe.
- Code PHP, JavaScript et CSS livré dans l’archive. Aucun service applicatif annexe.

### Télécharger et vérifier la 1.0.0

Utilisez les deux fichiers de la [version 1.0.0](https://github.com/Maxvpauto/vpautosupport/releases/tag/v1.0.0). Le fichier installable s’appelle `vpautosupport-1.0.0.zip`.

```bash
curl -fL -O https://github.com/Maxvpauto/vpautosupport/releases/download/v1.0.0/vpautosupport-1.0.0.zip
printf '%s  %s\n' 'e14c805bd0d8581547190c65c41b53fc12312f60f68477066b478bcf4cb68f9f' 'vpautosupport-1.0.0.zip' | sha256sum --check -
```

### Installer la 1.0.0

Sauvegardez la base, la configuration, les clés et les fichiers de GLPI. Après vérification de l’empreinte, décompressez l’archive hors du site puis placez le dossier `vpautosupport` dans le répertoire `plugins` de GLPI. Évitez d’écraser une installation existante.

Dans Configuration → Plugins, installez et activez Support VPauto. Vérifiez les correspondances dans la configuration du plugin pour chaque entité avant ouverture. Le catalogue est propre à VPauto. Pour revenir au fonctionnement initial, désactivez l’extension. Les tickets restent dans GLPI.

## Licence

Le code est distribué sous GPL-3.0-or-later. Les logos et marques restent la propriété de leurs titulaires.

