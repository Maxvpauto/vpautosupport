#!/bin/bash
set -euo pipefail
cd /var/www/html/glpi
glpi() { runuser -u www-data -- php bin/console "$@" -n --lang=en_GB; }
p=plugins/vpautosupport
test -f "$p/setup.php" && test ! -L "$p" || exit 1
glpi plugin:list --path | grep -E 'vpautosupport.*1\.0\.0.*Enabled'

b=$(mktemp -d /var/backups/vpautosupport-1.0.0-XXXXXXXX)
echo "Sauvegarde du plugin : $b"
url=https://github.com/Maxvpauto/vpautosupport/releases/download/v1.1.0
curl -fSL --retry 3 "$url/vpautosupport-1.1.0.zip" -o "$b/plugin.zip"
echo "fe581389180ad84de7b8e7f5a03fa303c5df768544dc79837256734a83cd3a46  $b/plugin.zip" | sha256sum -c -
unzip -q "$b/plugin.zip" -d "$b/new"
test -f "$b/new/vpautosupport/setup.php"
chown -R --reference="$p" "$b/new/vpautosupport"
chmod -R u=rwX,go=rX "$b/new/vpautosupport"
cp -a "$p" "$b/original"

retour() {
  trap - ERR
  if test -d "$b/ancien"; then
    if test -d "$p"; then
      glpi plugin:deactivate vpautosupport || true
      mv "$p" "$b/echec"
    fi
    mv "$b/ancien" "$p"
    glpi plugin:install --force vpautosupport
  fi
  glpi plugin:activate vpautosupport
  glpi plugin:list | grep vpautosupport
  exit 1
}
glpi plugin:deactivate vpautosupport
trap retour ERR
mv "$p" "$b/ancien"
mv "$b/new/vpautosupport" "$p"
glpi plugin:install vpautosupport
glpi plugin:activate vpautosupport
glpi plugin:list --path | grep -E 'vpautosupport.*1\.1\.0.*Enabled'
trap - ERR
echo "Mise à jour réussie. Sauvegarde : $b"
