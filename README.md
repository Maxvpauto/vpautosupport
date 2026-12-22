# Support VPauto pour GLPI

L’extension réunit la création d’une demande et le suivi des tickets du collaborateur dans une seule interface. Elle réutilise la session et les droits de GLPI.

## Version 1.0.0

- Testée sur GLPI 11.0.8 et PHP 8.2.33.
- Un formulaire, des champs adaptés au logiciel et quatre niveaux d’urgence.
- Un espace pour suivre les demandes, répondre et ajouter une pièce jointe.
- Code PHP, JavaScript et CSS livré dans l’archive. Aucun service applicatif annexe.

## Télécharger et vérifier

Utilisez les deux fichiers de la [version 1.0.0](https://github.com/Maxvpauto/vpautosupport/releases/tag/v1.0.0). Le fichier installable s’appelle `vpautosupport-1.0.0.zip`.

```bash
curl -fL -O https://github.com/Maxvpauto/vpautosupport/releases/download/v1.0.0/vpautosupport-1.0.0.zip
printf '%s  %s\n' 'e14c805bd0d8581547190c65c41b53fc12312f60f68477066b478bcf4cb68f9f' 'vpautosupport-1.0.0.zip' | sha256sum --check -
```

## Installer

Sauvegardez la base, la configuration, les clés et les fichiers de GLPI. Après vérification de l’empreinte, décompressez l’archive hors du site puis placez le dossier `vpautosupport` dans le répertoire `plugins` de GLPI. Évitez d’écraser une installation existante.

Dans Configuration → Plugins, installez et activez Support VPauto. Vérifiez les correspondances dans la configuration du plugin pour chaque entité avant ouverture. Le catalogue est propre à VPauto. Pour revenir au fonctionnement initial, désactivez l’extension. Les tickets restent dans GLPI.

## Licence

Le code est distribué sous GPL-3.0-or-later. Les logos et marques restent la propriété de leurs titulaires.

